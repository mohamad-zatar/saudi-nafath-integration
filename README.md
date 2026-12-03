# Saudi Nafath Integration

<p align="center">
  <strong>A PHP SDK and Laravel bridge for Nafath (نفاذ) identity verification.</strong><br>
  One API across TCC, azakaw and the Elm route, with signed-callback verification built in.
</p>

<p align="center">
  <a href="https://github.com/mohamad-zatar/saudi-nafath-integration/actions/workflows/tests.yml"><img src="https://github.com/mohamad-zatar/saudi-nafath-integration/actions/workflows/tests.yml/badge.svg" alt="Tests"></a>
  <a href="https://packagist.org/packages/mohamad-zatar/saudi-nafath-integration"><img src="https://img.shields.io/packagist/v/mohamad-zatar/saudi-nafath-integration.svg" alt="Latest Version"></a>
  <a href="https://packagist.org/packages/mohamad-zatar/saudi-nafath-integration"><img src="https://img.shields.io/packagist/php-v/mohamad-zatar/saudi-nafath-integration.svg" alt="PHP Version"></a>
  <a href="LICENSE"><img src="https://img.shields.io/badge/license-MIT-blue.svg" alt="License"></a>
</p>

<p align="center"><a href="README.ar.md">العربية</a> · <a href="docs/README.md">Documentation</a></p>

> [!NOTE]
> This is an independent open-source project. It is not affiliated with, endorsed by, or supported by the National Information Center (NIC), SDAIA, Elm, TCC, azakaw, or any other provider. Nafath is a trademark of its respective owner. You need your own agreement and credentials with a provider; see [Getting credentials](docs/getting-credentials.md).

## Why this package

There is no single public Nafath API. Service providers reach Nafath through the Elm route or through an aggregator, and each one differs in endpoints, error codes, status words and, most importantly, in how its callbacks must be authenticated. Getting that last part wrong lets anyone who can reach your callback URL fake a successful verification.

This package gives you one interface for all of them and makes the secure path the only path:

- **One API, several providers.** `tcc`, `azakaw`, `elm` and a `fake` driver for tests. Switching provider is a configuration change.
- **Callbacks that cannot be forged.** Each driver declares the checks its callbacks need. For TCC that is the echoed API key **and** an RS256 signature, bound to the person, service and transaction. Configuration can add checks but never remove them. There is no "skip verification" switch.
- **Correct timeouts.** Providers such as TCC send nothing when a request times out, so the SDK records a server-side deadline from each service's window and expires transactions itself.
- **Typed provider errors.** "A request is already active", "too many requests" and other gateway codes become a `ProviderException` you can act on, including errors that arrive with HTTP 200.
- **PDPL-aware storage.** National IDs are stored as a keyed hash, the ID itself only encrypted and only when a provider needs it, and identity data is never persisted.
- **Framework-agnostic core.** `MohamadZatar\Nafath\Core` depends only on PSR interfaces. The Laravel bridge adds a facade, migration, callback route, events, scheduled jobs and Artisan commands.

## Provider support

| Driver | Status | Outcome delivered by | Callback authentication | Identity data |
|---|---|---|---|---|
| `tcc` | Stable | Signed callback | API key + RS256 signature + binding | In the callback (OpenBankAccount) |
| `azakaw` | Stable | Callback, confirmed by polling | Webhook key; outcome re-read from the API | Details endpoint |
| `elm` | Experimental | Callback, confirmed by polling | Outcome re-read from the API | Info endpoint |
| `fake` | For tests | Scripted | None (refused in production) | Scripted |

See [Providers](docs/providers/README.md) for details and how to choose.

## Requirements

- PHP 8.2 or later
- Laravel 12 or 13 for the bridge (the core needs no framework)
- A Nafath service-provider agreement and credentials with one of the providers
- An outbound IP address allowlisted by your provider; gateways are IP-restricted and are often reachable only from servers in Saudi Arabia

## Installation

```bash
composer require mohamad-zatar/saudi-nafath-integration
```

Publish the configuration and the migration, then migrate:

```bash
php artisan vendor:publish --tag=nafath-config
php artisan vendor:publish --tag=nafath-migrations
php artisan migrate
```

## Quick start (Laravel, TCC)

**1. Configure** your credentials in `.env`:

```dotenv
NAFATH_DRIVER=tcc
NAFATH_TCC_ENV=preproduction
NAFATH_TCC_API_KEY=your-outbound-api-key
NAFATH_TCC_CALLBACK_API_KEY=the-key-tcc-echoes-in-callbacks
NAFATH_TCC_PUBLIC_KEY_PATH=/secure/path/tcc-callback-public.pem
NAFATH_TCC_JWT_ISSUER=issuer-value-from-your-provider
NAFATH_TCC_JWT_AUDIENCE=audience-value-from-your-provider
NAFATH_ROUTES_ENABLED=true
NAFATH_HASH_KEY=a-long-random-secret
```

Register `https://your-domain.example/nafath/callback/tcc` as your callback URL with TCC, then check the setup:

```bash
php artisan nafath:doctor
```

**2. Start a verification** and show the number to the user:

```php
use MohamadZatar\Nafath\Core\Dto\NafathRequest;
use MohamadZatar\Nafath\Core\Exception\ProviderException;
use MohamadZatar\Nafath\Laravel\Facades\Nafath;

try {
    $tx = Nafath::start(
        new NafathRequest($request->input('national_id'), 'Login', $request->ip()),
        subjectType: $user->getMorphClass(),
        subjectId: $user->getKey(),
    );
} catch (ProviderException $e) {
    // e.g. $e->error === ProviderError::ActiveTransaction: a request is already pending.
}

return response()->json([
    'trans_id' => $tx->transId,
    'random' => $tx->random,          // the user picks this number in the Nafath app
    'expires_at' => $tx->expiresAt?->format(DATE_ATOM),
]);
```

**3. React to the outcome.** The callback route verifies the callback and fires exactly one event:

```php
use Illuminate\Support\Facades\Event;
use MohamadZatar\Nafath\Laravel\Events\NafathVerificationCompleted;

Event::listen(function (NafathVerificationCompleted $event) {
    $user = $event->transaction->subject;   // the model you passed to start()
    $user->markIdentityVerified();          // your own logic
});
```

`NafathVerificationRejected`, `NafathVerificationExpired` and `NafathVerificationErrored` cover the other outcomes.

**4. Run the scheduler.** It expires unanswered requests every minute and prunes old records daily:

```bash
php artisan schedule:work   # or your usual cron entry for schedule:run
```

To show progress in your UI, read the recorded state with `Nafath::find($transId)?->effectiveStatus()`.

## Documentation

| | |
|---|---|
| [Getting started](docs/getting-started.md) | Installation, first flow, usage without Laravel |
| [Getting credentials](docs/getting-credentials.md) | How onboarding with a provider works |
| [Concepts](docs/concepts.md) | Transactions, the random number, services and windows |
| [Configuration](docs/configuration.md) | Every option and environment variable |
| [Callbacks and security](docs/callbacks-and-security.md) | How callbacks are authenticated and why |
| [Errors](docs/errors.md) | Exceptions and provider error codes |
| [Data protection](docs/data-protection.md) | What is stored, retention and erasure |
| [Testing](docs/testing.md) | The fake driver and testing signed callbacks |
| [Extending](docs/extending.md) | Writing a driver for another provider |
| [Troubleshooting](docs/troubleshooting.md) | Common problems and fixes |
| [Recipes](docs/README.md#recipes) | Log in with Nafath, KYC, multiple environments |

## Contributing

Contributions are welcome, especially drivers for other providers. Read [CONTRIBUTING.md](CONTRIBUTING.md) first.

## Security

Please report vulnerabilities privately as described in [SECURITY.md](SECURITY.md).

## License

Released under the [MIT License](LICENSE).
