# Callbacks and security

A callback is an HTTP request that a provider sends to your server to report the outcome of a transaction. Because the result of a callback can log someone in, this library treats every callback as hostile until proven otherwise. This page describes the threat model, what each driver requires, and the exact steps the library runs.

## The threat model

Your callback URL is public. Anyone on the internet can send a POST to it. The rule that shapes the whole design is:

> A forged callback must not log anyone in.

An attacker may try to:

- Send a fake "completed" message for a transaction they started with someone else's ID.
- Replay a genuine callback for a different transaction.
- Use a genuine callback for one person or service as proof for another.
- Reuse a valid token after the transaction has expired.
- Find out which transactions or drivers exist by reading error messages.

The library defends against each of these with authentication, binding, a deadline, and an atomic state change.

## Callback policy per driver

Every driver declares a `CallbackPolicy`. It lists the authentication factors that must all pass and says whether the outcome is read from the callback or re-read from the provider.

| Driver | Required factors | Where the outcome comes from | Binding checks |
|--------|------------------|------------------------------|----------------|
| `tcc` | `api_key` and `jwt` (RS256 signature) | The signed token | Person (`PersonId`), service (`ServiceName`), and transaction (`transId`) |
| `azakaw` | `api_key` (webhook key) | Re-read from the status endpoint | Random number, when present |
| `elm` | None required by the driver | Re-read from the status endpoint | None in the callback itself |
| `fake` | None | Re-read from the scripted status | None. Refused in production. |

How to read this table:

- **TCC** callbacks carry a signed token. The library needs both the echoed API key and a valid signature. The signed claims decide the outcome.
- **azakaw** and **Elm** callbacks are unsigned. The library treats them only as a trigger and discards the status the callback claims. It asks the provider's status endpoint for the real outcome. A forged "completed" message therefore cannot complete anything.
- **Elm** requires no factor from the driver, because there is nothing in the callback that could be trusted. Add a factor of your own, such as `ip_allowlist`, to limit who can trigger a status check. See [Elm](providers/elm.md).

### Configuration can add factors, never remove them

Factors come from two places. The driver requires some in code. You can add more with `callback.factors`:

```php
'callback' => [
    'api_key' => [/* ... */],
    'jwt' => [/* ... */],
    'factors' => ['ip_allowlist'],
    'ip_allowlist' => ['allow' => ['203.0.113.0/24']],
],
```

The factors that run are the union of the two lists. An empty `factors` list does not weaken TCC: `api_key` and `jwt` still run. If a factor is missing its configuration, for example an empty `api_key.value`, it fails closed and every callback is rejected.

The available factors are `api_key`, `jwt`, `shared_secret`, `basic`, and `ip_allowlist`. Their keys are in [Configuration](configuration.md#factor-blocks). You can add your own, as described in [Extending](extending.md).

### There is no "none" or "trust" switch

There is deliberately no setting that turns authentication off or accepts callbacks on trust. A driver with no signed token expresses that fact by confirming every outcome with the provider instead. If you want to loosen a check to get past a problem, fix the configuration. See [Troubleshooting](troubleshooting.md).

## The seven processing steps

`CallbackProcessor::process()` turns a callback into at most one trusted status change. In order:

1. **Authenticate.** Run every factor the driver requires, plus any you configured. Any failure rejects the callback.
2. **Locate.** Find the transaction. It must have been started by this application with `Nafath::start()`. A callback for an unknown transaction is rejected.
3. **Idempotency.** If the transaction is already final, acknowledge the callback and do nothing. Redelivered callbacks are safe.
4. **Bind.** Check that the person, the service, and the random number in the callback match what the transaction was started with. A genuine callback for someone else's transaction fails here.
5. **Deadline.** If the transaction is past its deadline, the callback only expires it. It never completes it.
6. **Confirm.** For providers with unsigned callbacks, read the outcome from the provider's status endpoint and ignore the callback's own status. If the provider cannot be reached, the callback is deferred. The default is to queue a retry job. Set `callback.on_confirmation_failure` to `reject` to return an error and let the provider redeliver instead.
7. **Transition atomically.** Move the transaction to its final status with a single conditional update. If two deliveries arrive together, exactly one wins and only that one produces an event.

## Only one event proves approval

`NafathVerificationCompleted` is the only signal that a person approved a request. It fires after authentication, binding, and the atomic change, and it fires once per transaction. Do not treat the arrival of a callback, a `200` response, or a record in `WAITING` as proof of anything.

Do not mint a session from the callback request itself. The callback comes from the provider, not from the person's browser. Record the approval when the event fires and let the browser claim it. See [Log in with Nafath](recipes/login-with-nafath.md).

## What the route returns

The callback route answers with a bare status and an empty body. It never explains why.

| Response | Meaning |
|----------|---------|
| `200` | The callback was accepted. The body is the driver's acknowledgement (`ack_body` for TCC). |
| `401` | Authentication or binding failed. |
| `404` | The driver is not listed in `routes.drivers`, or the transaction is unknown. |
| `405` | The request was not a POST. |

The reason for a `401` is written to your log without the request body, so an attacker learns nothing from the response, and you still can debug. The `404` for an unknown transaction is only reached after authentication, so an unauthenticated caller cannot use it to probe for transaction IDs.

## Route rules

- The route is `POST /{prefix}/callback/{driver}`. It is POST-only.
- Only drivers listed in `routes.drivers` are accepted. A caller cannot choose a driver you never configured.
- CSRF verification is disabled for the route, since the provider cannot send a CSRF token.
- The route is off until you set `NAFATH_ROUTES_ENABLED=true`.

## Keys, algorithm, issuer, and audience

For signed callbacks:

- The public key and the algorithm come from your configuration, never from the token. A token cannot pick its own algorithm.
- Only asymmetric algorithms are accepted (`RS256`, `PS256`, `ES256`, `EdDSA`, and similar). Algorithms such as `HS256` are refused, which rules out algorithm-confusion attacks.
- Set `issuer` and `audience` to the values your provider issued. When they are set, the token must match exactly. When they are not set, a token signed by the right key for another client would be accepted, and `nafath:doctor` warns you about it.
- `leeway` (default 60 seconds) allows for clock drift when checking `exp`, `nbf`, and `iat`. Keep your server clocks synchronized.

## Using the processor outside Laravel

`CallbackProcessor` has no framework dependency. Build a `CallbackRequest` from your own request object, call `process()`, and map the exceptions to status codes.

```php
use MohamadZatar\Nafath\Core\Callback\CallbackProcessor;
use MohamadZatar\Nafath\Core\Dto\CallbackRequest;
use MohamadZatar\Nafath\Core\Enum\NafathStatus;
use MohamadZatar\Nafath\Core\Exception\CallbackVerificationException;
use MohamadZatar\Nafath\Core\Exception\TransactionNotFoundException;

$processor = new CallbackProcessor($nafath, $repository);

$request = new CallbackRequest(
    method: 'POST',
    query: [],
    headers: $lowerCasedHeaders,   // keys must be lower-cased
    rawBody: $rawBodyString,       // the exact bytes received; never re-encode
    ip: $clientIp,
);

try {
    $outcome = $processor->process('tcc', $request);
} catch (TransactionNotFoundException) {
    return respond(404, '');
} catch (CallbackVerificationException $e) {
    $logger->warning('Nafath callback rejected', ['reason' => $e->getMessage()]);

    return respond(401, '');
}

if ($outcome->transitionedTo === NafathStatus::Completed) {
    // Runs once. $outcome->identity is set for providers that send identity claims.
}

if ($outcome->deferred) {
    // The provider could not be reached to confirm. Retry later, for example by
    // calling $nafath->status() for this transaction from a queue worker.
}

return respond(200, $outcome->ackBody);
```

Note the following:

- Act only when `$outcome->transitionedTo` is set. It is non-null for the single call that moved the transaction into its final status.
- Provider outages while confirming raise `TransportException` only when `callback.on_confirmation_failure` is `reject`. Otherwise the outcome is marked `deferred`. In Laravel, the bridge queues a job for you. Outside Laravel, you retry.
- Pass the raw body, not a decoded and re-encoded copy. Signature and HMAC checks depend on the original bytes.
- Resolve the client IP carefully. If you use `ip_allowlist` behind a proxy, take the address from a header only when the request came from a proxy you trust.
- Do not log `rawBody` or any token.

## Security checklist

- [ ] `nafath:doctor` reports no blocking problems.
- [ ] `issuer` and `audience` are set for signed callbacks.
- [ ] The callback key is set to the value your provider sends, and both keys are stored outside source control.
- [ ] `routes.drivers` lists only the drivers you use.
- [ ] You act on `NafathVerificationCompleted` and nothing else.
- [ ] Your application never creates a session from the callback request.
- [ ] Callback bodies and tokens are never logged.
- [ ] The `fake` driver is not enabled in production.

## Next steps

- [Errors](errors.md)
- [Troubleshooting](troubleshooting.md) for 401 and 404 responses
- [Extending](extending.md) to add a callback factor
- [Testing](testing.md) to test signed callbacks
