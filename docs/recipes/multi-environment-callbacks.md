# Multi-environment callbacks

Many providers register a single callback URL per account, and that URL is usually your production address. Staging and local environments then cannot receive callbacks. This page describes a safe design for relaying callbacks to lower environments, and the mistake to avoid.

> [!IMPORTANT]
> This is a pattern, not shipped code. The package does not include a relay. Review any implementation with your own security process.

## The problem

You start a transaction from staging. The person approves it. The provider sends the callback to the one URL it knows, which is production. Production has no record of the transaction, so it answers `404`, and staging never learns the outcome.

You have three ordinary options:

- Use polling in lower environments, when the driver supports it. This avoids the problem. TCC cannot poll.
- Ask the provider whether it can register more than one URL, for example one per environment.
- Relay the callback from production to the environment that owns the transaction. This page covers this option.

## A safe relay design

The core idea: production verifies the callback fully, then forwards the original signed proof. The lower environment verifies it again. No shared secret ever stands in for the provider's signature.

### Roles

| Piece | Where | Job |
|-------|-------|-----|
| Relay-start endpoint | Production | Starts a transaction for a lower environment and records which environment owns it. |
| Routing table | Production | Maps a transaction ID to a lower environment and its relay URL. |
| Forwarder | Production | After full verification, sends the original token to the owning environment. |
| Relay receiver | Each lower environment | Accepts forwarded callbacks and verifies them again. |
| Relay secret | One per lower environment | Used only for routing. It is never proof that a person approved anything. |

### The flow

1. A lower environment calls the **relay-start endpoint** on production. The call is authenticated with that environment's relay secret, and it is rate limited.
2. Production starts the transaction with `Nafath::start()` using its own credentials, so production has a stored transaction it can verify callbacks against. It records the environment in the routing table and returns the transaction ID, the random number, and the deadline.
3. The lower environment records the transaction in its own store, so that it can bind a forwarded callback to the person and service.
4. The person approves in the Nafath app. The provider sends the callback to production.
5. Production **verifies the callback fully** with the normal pipeline: the provider's key, the signature, and the binding to the person, service, and transaction.
6. If production's processor reports a status change, production **forwards the original signed token** to the owning environment's relay URL, as read from the routing table, not from the callback.
7. The lower environment **verifies the signature again** with the same public key, binds the callback to its own stored transaction, and then completes it. Its normal events fire.

### What to forward

Forward the token, and nothing from the provider's request.

- Send the original signed `response` token in the same JSON shape the provider uses, so the receiver can run the normal pipeline.
- **Do not forward provider headers.** In particular, the provider's callback key is a production secret and must not leave production.
- Authenticate the forwarded request with the lower environment's relay secret, placed where the receiving driver expects its callback key. In the lower environment, configure that secret as the value of the driver's `callback.api_key`. The lower environment's `jwt` factor still checks the provider's signature, using the same public key. The relay secret gets the request to the right door. The signature is the proof.
- Take the destination from your routing table. Never take a URL from the callback body, which would let an attacker steer your server to any address.

### Rules to keep

| Rule | Reason |
|------|--------|
| Production verifies before it forwards. | Otherwise production relays forgeries. |
| Each lower environment checks the signature itself. | A compromised relay or secret cannot create approvals. |
| Each environment has its own relay secret. | A leak in staging does not affect development or production. |
| Relay secrets prove routing only. | Approval is proven by the provider's signature and the stored binding. |
| Production never accepts relay-authenticated callbacks for its own transactions. | See below. |
| The relay-start endpoint requires authentication and rate limiting. | It starts real prompts on real phones. |
| The routing table has a fixed list of allowed destination URLs. | It prevents the relay from being aimed at arbitrary hosts. |

## The classic mistake

A common shortcut is to give lower environments and production one shared relay secret, then let production accept the secret as authentication for a callback. If production also skips checking the signature on relayed requests, then anyone who holds the secret can send a callback that says "completed" for any transaction, and production will believe it. The relay becomes a way to forge a login.

The design above avoids it:

- Production never treats a relay secret as authentication for its own transactions. Its callback route requires the provider's key and signature, as for any callback.
- The signature is verified on every hop. The secret decides only where a request goes.
- The lower environment's secret works only on that environment, and still requires a valid signature.

If you find that a request can complete a transaction using only a shared secret, you have this bug.

## A sketch of the forwarder

This is an outline, not a drop-in. It assumes `RelayRoute` is your own model, filled by the relay-start endpoint.

```php
use Illuminate\Support\Facades\Http;
use MohamadZatar\Nafath\Core\Enum\NafathStatus;
use MohamadZatar\Nafath\Laravel\Http\CallbackRequestFactory;

// In your production callback handling, after the package has processed the callback.
$callback = CallbackRequestFactory::fromLaravel($request);
$outcome = app(\MohamadZatar\Nafath\Core\Callback\CallbackProcessor::class)->process('tcc', $callback);

if ($outcome->transitionedTo === null) {
    return response($outcome->ackBody, 200); // duplicate, or still waiting: nothing to forward
}

$route = RelayRoute::query()->where('trans_id', $outcome->transId)->first();

if ($route !== null) {
    Http::timeout(5)
        ->withHeaders(['Authorization' => 'apikey '.$route->relay_secret])
        ->withBody($callback->rawBody, 'application/json') // the original token, unchanged
        ->post($route->relay_url);                          // from your table, not from the request
}

return response($outcome->ackBody, 200);
```

In practice, do the forward from a queued job, retry it, and make the receiver idempotent. The package already ignores a repeated callback for a final transaction. If you queue the body, remember it contains a signed token, and treat queue storage as sensitive. In production, a transaction that production started for itself has no route and is not forwarded.

Because the sketch calls the processor itself, it also takes over the work of `CallbackHandler`. For production's own transactions (those with no route), fire the package's events with `MohamadZatar\Nafath\Laravel\Support\TerminalEvents::dispatch('tcc', $outcome->transId, $outcome->transitionedTo, $outcome->identity)`, and dispatch `ConfirmNafathCallback` when `$outcome->deferred` is true. Do not fire production events for relayed transactions. Also, route the provider's URL to your own controller for production, and do not also register the package's route for the same driver.

## Checklist

- [ ] Production verifies the signature and binding before forwarding.
- [ ] Only the original token is forwarded, never provider headers.
- [ ] Each lower environment has its own relay secret.
- [ ] Lower environments verify the signature again with the same public key.
- [ ] Production does not accept a relay secret for its own transactions.
- [ ] The relay-start endpoint is authenticated and rate limited.
- [ ] Destinations come from a fixed routing table.
- [ ] Relay secrets and keys are stored outside source control.

## Next steps

- [Callbacks and security](../callbacks-and-security.md)
- [TCC provider page](../providers/tcc.md)
- [Getting credentials](../getting-credentials.md)
- [Testing](../testing.md)
