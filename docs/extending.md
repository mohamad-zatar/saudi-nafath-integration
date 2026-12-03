# Extending

You can add support for another provider by writing a driver, and you can add another way to authenticate callbacks by writing a verifier. This page covers both, and the shared contract test that every driver should pass.

## Writing a driver

A driver absorbs every provider difference: endpoints, status vocabulary, error codes, and callback format. Applications then work against one surface. A driver implements `MohamadZatar\Nafath\Core\Contracts\Driver`:

| Method | Responsibility |
|--------|----------------|
| `request(NafathRequest): NafathTransaction` | Send the prompt. Return the transaction ID and random number with status `Waiting`. Never retried. |
| `status(StatusQuery): NafathTransaction` | Return the current status, or throw `UnsupportedCapabilityException` if the provider has no status endpoint. |
| `details(StatusQuery): NafathIdentity` | Return identity details, or throw `UnsupportedCapabilityException`. |
| `parseCallback(VerifiedCallback): CallbackResult` | Read an authenticated callback. Called only after every required factor passed. |
| `callbackPolicy(): CallbackPolicy` | Declare the factors and confirmation mode. |
| `service(string): Service` | Resolve a service and its window, or throw `ValidationException`. |
| `supports(Capability): bool` | Declare capabilities. |
| `name(): string` | A stable lower-case name matching `^[a-z0-9_-]+$`. |
| `isExperimental(): bool` | `true` if the configuration may change in a minor release. |

### Extend AbstractHttpDriver

For a JSON REST gateway, extend `AbstractHttpDriver`. It gives you:

- `postJson()` and `get()`, which send requests through a retrying client and decode the response,
- `assertSuccessful()`, which you can override to detect error envelopes, for example errors sent with HTTP 200,
- `requiredConfig()`, `configString()`, and `str()` helpers,
- a service catalogue with per-service overrides from config.

Override `defaultServices()` to list your services, and `acceptsUnknownServices()` to choose whether other names are allowed. The `isExperimental()` method returns `false` by default.

```php
<?php

namespace App\Nafath;

use MohamadZatar\Nafath\Core\Dto\CallbackPolicy;
use MohamadZatar\Nafath\Core\Dto\CallbackResult;
use MohamadZatar\Nafath\Core\Dto\NafathIdentity;
use MohamadZatar\Nafath\Core\Dto\NafathRequest;
use MohamadZatar\Nafath\Core\Dto\NafathTransaction;
use MohamadZatar\Nafath\Core\Dto\Service;
use MohamadZatar\Nafath\Core\Dto\StatusQuery;
use MohamadZatar\Nafath\Core\Dto\VerifiedCallback;
use MohamadZatar\Nafath\Core\Drivers\AbstractHttpDriver;
use MohamadZatar\Nafath\Core\Enum\Capability;
use MohamadZatar\Nafath\Core\Enum\NafathStatus;
use MohamadZatar\Nafath\Core\Enum\ProviderError;
use MohamadZatar\Nafath\Core\Exception\ProviderException;
use MohamadZatar\Nafath\Core\Exception\UnsupportedCapabilityException;
use Psr\Http\Message\ResponseInterface;

final class ExampleDriver extends AbstractHttpDriver
{
    public function request(NafathRequest $request): NafathTransaction
    {
        $body = $this->postJson('request', rtrim($this->requiredConfig('base_url', 'EXAMPLE_BASE_URL'), '/').'/verify', [
            'id' => $request->nationalId,
        ], ['Authorization' => 'Bearer '.$this->requiredConfig('token', 'EXAMPLE_TOKEN')]);

        $transId = self::str($body, 'transId');

        if ($transId === null) {
            throw ProviderException::from($this->name(), ProviderError::Unknown, null, 'No transId in the response.');
        }

        return new NafathTransaction($transId, self::str($body, 'random'), NafathStatus::Waiting, service: $request->service);
    }

    public function status(StatusQuery $query): NafathTransaction
    {
        $body = $this->get('status', rtrim($this->requiredConfig('base_url', 'EXAMPLE_BASE_URL'), '/').'/status/'.rawurlencode($query->transId), [
            'Authorization' => 'Bearer '.$this->requiredConfig('token', 'EXAMPLE_TOKEN'),
        ]);

        return new NafathTransaction(
            $query->transId,
            $query->random,
            NafathStatus::fromProvider((string) ($body['status'] ?? 'ERROR')),
            raw: $body,
        );
    }

    public function details(StatusQuery $query): NafathIdentity
    {
        throw UnsupportedCapabilityException::for($this->name(), Capability::Details);
    }

    public function parseCallback(VerifiedCallback $callback): CallbackResult
    {
        $payload = $callback->body();

        return new CallbackResult(
            transId: (string) ($payload['transId'] ?? ''),
            status: NafathStatus::fromProvider((string) ($payload['status'] ?? 'ERROR')),
        );
    }

    public function callbackPolicy(): CallbackPolicy
    {
        // Unsigned callbacks: require a key, and confirm every outcome with the provider.
        return new CallbackPolicy(['api_key'], confirmStatus: true);
    }

    public function supports(Capability $capability): bool
    {
        return match ($capability) {
            Capability::Polling, Capability::Callback => true,
            default => false,
        };
    }

    public function name(): string
    {
        return 'example';
    }

    protected function assertSuccessful(ResponseInterface $response, array $body): void
    {
        if (isset($body['error_code'])) {
            throw ProviderException::from($this->name(), ProviderError::Unknown, (string) $body['error_code'], $body['message'] ?? null);
        }

        parent::assertSuccessful($response, $body);
    }
}
```

### Callback policy rules

`callbackPolicy()` returns a `CallbackPolicy` with a list of required factor names and a `confirmStatus` flag. Follow these rules:

1. **A driver that cannot poll must require the `jwt` factor.** If callbacks are not confirmed with the provider, the signature is the only proof. A driver with `confirmStatus: false` and no `jwt` factor fails the contract test.
2. **A driver that confirms callbacks must be able to poll.** With `confirmStatus: true`, the processor calls your `status()` method. The driver must report `Capability::Polling`, or the processor throws a `ConfigurationException`.
3. **Return identity and binding fields from `parseCallback()`.** Set `nationalId`, `service`, and `random` in `CallbackResult` when the callback contains them. The processor checks each against the stored transaction.
4. **Never trust claims that did not pass authentication.** `VerifiedCallback::hasSignedClaims()` tells you whether a verified token was present. Read outcomes from `$callback->claims`, not from the raw body, when the policy relies on a signature.

### The service catalogue

Services declare name, window, and flags. Build them as `Service` objects:

```php
protected function defaultServices(): array
{
    return [
        'Login' => new Service('Login', 60),
        'Transfer' => new Service('Transfer', null, biometric: true),
    ];
}
```

A `null` window makes the library use `default_timeout` and then `transaction.default_timeout_seconds`. Users can override any service under `drivers.<name>.services`. Return `false` from `acceptsUnknownServices()` to reject unknown names with a `ValidationException` before any HTTP call.

### Error mapping

Map provider failures to `ProviderException::from($driver, $error, $providerCode, $providerMessage)`. Choose the closest `ProviderError`, keep the provider's code in `providerCode`, and inspect the body even when the HTTP status is 200. See [Errors](errors.md). Use `AuthenticationException::rejected($driver)` for 401 and 403, which the base class already does.

### Register the driver

Register a factory with `DriverManager::extend()`, and add a matching block under `drivers`. The block's `driver` key is the type name you register.

```php
use MohamadZatar\Nafath\Core\DriverManager;

app(DriverManager::class)->extend('example', function (array $config): ExampleDriver {
    return new ExampleDriver(
        $config,
        new \GuzzleHttp\Client(['timeout' => 15, 'http_errors' => false]),
        new \GuzzleHttp\Psr7\HttpFactory,
        new \GuzzleHttp\Psr7\HttpFactory,
    );
});
```

```php
// config/nafath.php
'drivers' => [
    'example' => [
        'driver' => 'example',
        'base_url' => env('EXAMPLE_BASE_URL'),
        'token' => env('EXAMPLE_TOKEN'),
        'callback' => ['api_key' => ['header' => 'apiKey', 'value' => env('EXAMPLE_WEBHOOK_KEY')]],
    ],
],
```

Do this in a service provider's `boot()` method. The factory receives the driver's config block and must build its own HTTP client. A custom driver does not get the built-in retry, rate limiting, and secret masking unless you wrap the client yourself. To receive callbacks, add the driver name to `routes.drivers`.

## Adding a callback factor

A factor is a class that implements `MohamadZatar\Nafath\Core\Contracts\CallbackVerifier`. It throws `CallbackVerificationException` when the callback fails, and returns `null`, or an array of claims if it verified a signed token.

```php
<?php

namespace App\Nafath;

use MohamadZatar\Nafath\Core\Contracts\CallbackVerifier;
use MohamadZatar\Nafath\Core\Dto\CallbackRequest;
use MohamadZatar\Nafath\Core\Exception\CallbackVerificationException;

final class TimestampedHmacVerifier implements CallbackVerifier
{
    public function verify(CallbackRequest $request, array $config): ?array
    {
        $secret = $config['secret'] ?? null;

        if (! is_string($secret) || $secret === '') {
            throw CallbackVerificationException::reason('the timestamped_hmac factor has no secret configured.');
        }

        $timestamp = $request->header('X-Timestamp');
        $signature = $request->header('X-Signature');

        if ($timestamp === null || $signature === null || abs(time() - (int) $timestamp) > 300) {
            throw CallbackVerificationException::reason('missing or stale timestamp.');
        }

        $expected = hash_hmac('sha256', $timestamp.'.'.$request->rawBody, $secret);

        if (! hash_equals($expected, $signature)) {
            throw CallbackVerificationException::reason('signature mismatch.');
        }

        return null;
    }
}
```

Register it on the shared `VerifierFactory`, then list it in a driver's `callback.factors`:

```php
use MohamadZatar\Nafath\Core\Callback\VerifierFactory;

app(VerifierFactory::class)->extend('timestamped_hmac', fn () => new \App\Nafath\TimestampedHmacVerifier);
```

```php
'callback' => [
    'factors' => ['timestamped_hmac'],
    'timestamped_hmac' => ['secret' => env('EXAMPLE_HMAC_SECRET')],
],
```

Rules for a good factor:

- Fail closed. If the configuration is missing, throw.
- Compare secrets with `hash_equals()`.
- Use `$request->rawBody` for signatures. Do not decode and re-encode it.
- Keep reasons short and free of secrets. They are logged.
- Remember that a factor can only add checks. It cannot replace the ones a driver requires.

## The shared contract test

`tests/Core/DriverContractTest.php` holds the invariants that every driver must meet. It runs against a dataset of drivers. To check yours, add it to the `drivers` dataset in that file.

| Invariant | Meaning |
|-----------|---------|
| A callback that is not confirmed needs a signed token | If `confirmStatus` is `false`, `requiredFactors` must contain `jwt`. |
| Confirmation needs polling | If `confirmStatus` is `true`, the driver must support `Capability::Polling`. |
| The `Login` service resolves | `service('Login')` returns a service named `Login`. |
| The name is stable | `name()` matches `^[a-z0-9_-]+$`. |

If you contribute a driver to the project, include tests that use a fake PSR-18 client and cover request, status, error mapping, and callback parsing. See `tests/Core/TccDriverTest.php` and `tests/Core/AzakawDriverTest.php`.

## Next steps

- [Callbacks and security](callbacks-and-security.md)
- [Errors](errors.md)
- [Testing](testing.md)
- [Configuration](configuration.md)
