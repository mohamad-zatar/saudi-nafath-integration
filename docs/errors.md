# Errors

Every exception the SDK throws extends `NafathException`, so a single `catch` covers the library, and narrower `catch` blocks let you react to specific problems. This page lists the exceptions, the normalized provider error categories, and how TCC error codes map onto them.

## Exception hierarchy

All classes are in the `MohamadZatar\Nafath\Core\Exception` namespace.

```text
NafathException (extends RuntimeException)
├── ValidationException
├── ConfigurationException
├── ProviderException
├── AuthenticationException
├── TransportException
├── CallbackVerificationException
├── TransactionNotFoundException
└── UnsupportedCapabilityException
```

| Exception | Thrown when | What to do |
|-----------|-------------|------------|
| `ValidationException` | Input is rejected locally, before any provider call: an ID that is not 10 digits, a malformed IP address, or a service the driver does not offer. The azakaw driver also throws it when status is queried without a national ID. | Fix the input. Show a validation message. |
| `ConfigurationException` | The configuration is incomplete or unsafe: a missing key, an unknown driver, the `fake` driver in production, or a missing `firebase/php-jwt`. | Fix the configuration. Run `nafath:doctor`. |
| `ProviderException` | The provider accepted the call but refused the operation with a business error. | Branch on `$e->error`. See below. |
| `AuthenticationException` | The provider answered HTTP 401 or 403 to your credentials. | Check the API key, token, or app ID. Alert your team. |
| `TransportException` | The network failed, the response was not valid JSON, or the provider returned another HTTP error. | Retry later if the call is safe to retry. |
| `CallbackVerificationException` | A callback failed authentication or binding. | The route turns it into a `401`. |
| `TransactionNotFoundException` | A callback refers to a transaction this application never started. | The route turns it into a `404`. |
| `UnsupportedCapabilityException` | You called something the driver cannot do, such as `status()` on TCC. | Check `$driver->supports(...)` first. |

`NafathException` also carries a redaction-safe context bag, available through `$e->context()`. Secrets are masked in transport error messages.

## ProviderException

`ProviderException` has these public properties:

| Property | Meaning |
|----------|---------|
| `driver` | The driver name, such as `tcc`. |
| `error` | A `ProviderError` case. Branch on this. |
| `providerCode` | The provider's own code, such as `400-N100`. Keep it for logs and support tickets. |
| `providerMessage` | The provider's message, when it sent one. |
| `trace` | The provider's trace identifier, when it sent one. |

`isRetryable()` returns `true` when repeating the call later can reasonably succeed.

### ProviderError categories

`ProviderError` is an enum. The suggested messages below are plain wording you can show to people. Do not show the provider's own message or code to end users.

| Case | Meaning | Retryable | Suggested message |
|------|---------|:---------:|-------------------|
| `ActiveTransaction` | A request for this ID is already pending in the Nafath app. | Yes | "A verification request is already waiting on your phone. Please approve it, or try again in a minute." |
| `RateLimited` | The provider is throttling your client. | Yes | "Too many attempts. Please try again shortly." |
| `Expired` | The transaction has expired at the provider. | No | "This request has expired. Please start again." |
| `Unauthorized` | The provider rejected your client credentials. | No | "Verification is temporarily unavailable." Alert your team: this is your configuration. |
| `InvalidRequest` | The request was rejected as malformed. | No | "We could not process this request. Please check the ID number and try again." |
| `UnknownTransaction` | The provider does not know this transaction ID. | No | "This request could not be found. Please start again." |
| `DataUnavailable` | The provider has no data for this person or transaction. | No | "We could not retrieve this information." |
| `Unavailable` | The provider or an upstream service timed out or is unreachable. | Yes | "The verification service is busy. Please try again shortly." |
| `Unknown` | The driver could not categorize the error. | No | "Something went wrong. Please try again later." |

`ProviderError::description()` returns a short technical phrase for logs. It is not meant for end users.

## How TCC error codes map

TCC reports business errors as a small JSON object with a `status` code such as `400-N100`, a `message`, and sometimes a `trace`. Gateways like this can return such an error with HTTP 200, so the driver reads the body and does not trust the status line alone.

When the body is an error, the driver throws a `ProviderException` with the code in `providerCode`. The mapping is:

| TCC code | `ProviderError` | What it usually means |
|----------|-----------------|-----------------------|
| `400-N100` | `ActiveTransaction` | The person already has a live request. |
| `400-N021` | `RateLimited` | You are sending requests too fast. |
| `400-N069` | `Expired` | The request timed out before an answer. |
| `400-N005` | `Unauthorized` | The gateway refused the authorization it received. |
| `400-N006` | `DataUnavailable` | There is no data to return for this person. |
| `400-N007`, `400-N008` | `InvalidRequest` | A request value was rejected. |
| `400-N014` | `UnknownTransaction` | The transaction ID is not recognized. |
| `400-N109` | `Unavailable` | An upstream dependency did not answer in time. |
| `400-N999` | `Unknown` | A general failure with no further category. |
| `404-C001`, `405-C001`, `415-C001` | `InvalidRequest` | The HTTP request itself was refused: path, method, or content type. |
| `400-C002` to `400-C008`, `500-C001` | `InvalidRequest` | The request body or headers were refused. |
| `500-S911` | `Unavailable` | A server-side service problem. |
| `500-S999` | `DataUnavailable` | A server-side failure to produce the data. |

The descriptions are written from the code names and behavior, not from the provider's document. Ask TCC for the authoritative list.

For a code that is not in the table, the driver looks at the message text for phrases about an active transaction, too many requests, expiry, or an authorization failure. Otherwise, a code that starts with `5` becomes `Unavailable`, and anything else becomes `Unknown`.

A TCC response that has neither an error code nor the expected `transId` and `random` fields raises `ProviderError::Unknown`.

## Example controller

Import the library's `ValidationException` under an alias so it does not clash with Laravel's.

```php
<?php

use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use MohamadZatar\Nafath\Core\Dto\NafathRequest;
use MohamadZatar\Nafath\Core\Enum\ProviderError;
use MohamadZatar\Nafath\Core\Exception\ConfigurationException;
use MohamadZatar\Nafath\Core\Exception\NafathException;
use MohamadZatar\Nafath\Core\Exception\ProviderException;
use MohamadZatar\Nafath\Core\Exception\TransportException;
use MohamadZatar\Nafath\Core\Exception\ValidationException as NafathValidationException;
use MohamadZatar\Nafath\Laravel\Facades\Nafath;

public function start(Request $request): JsonResponse
{
    $nationalId = (string) $request->input('national_id');

    try {
        $tx = Nafath::start(new NafathRequest($nationalId, 'Login', $request->ip()));
    } catch (NafathValidationException) {
        return response()->json(['message' => 'Enter a valid 10-digit ID number.'], 422);
    } catch (ProviderException $e) {
        logger()->warning('Nafath refused a request', [
            'driver' => $e->driver,
            'error' => $e->error->value,
            'provider_code' => $e->providerCode,
        ]);

        return match ($e->error) {
            ProviderError::ActiveTransaction => response()->json(['message' => 'A request is already waiting on your phone.'], 409),
            ProviderError::RateLimited, ProviderError::Unavailable => response()->json(['message' => 'Please try again shortly.'], 503),
            default => response()->json(['message' => 'Verification is unavailable right now.'], 502),
        };
    } catch (TransportException) {
        return response()->json(['message' => 'Verification is unavailable right now.'], 503);
    } catch (ConfigurationException $e) {
        report($e); // a problem on your side; do not show details

        return response()->json(['message' => 'Verification is unavailable right now.'], 500);
    } catch (NafathException $e) {
        report($e);

        return response()->json(['message' => 'Verification is unavailable right now.'], 500);
    }

    return response()->json([
        'trans_id' => $tx->transId,
        'random' => $tx->random,
        'expires_at' => $tx->expiresAt?->format(DATE_ATOM),
    ]);
}
```

`AuthenticationException` falls into the final `NafathException` block. Handle it separately if you want a distinct alert.

> [!NOTE]
> `Nafath::start()` does not retry the provider call. A `TransportException` on `start()` can mean the request reached the provider and a prompt was sent. If the person reports a prompt, they can answer it, but your application has no record of it. Ask them to wait for it to expire and then try again.

## Next steps

- [Callbacks and security](callbacks-and-security.md) for callback errors
- [TCC provider page](providers/tcc.md)
- [Troubleshooting](troubleshooting.md)
- [Extending](extending.md) to map errors in your own driver
