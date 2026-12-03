# Getting started

This page takes you from an empty Laravel project to a working Nafath verification: install the package, configure a provider, start a transaction, receive the callback, and react to the result. A plain-PHP section at the end shows the same pieces wired by hand.

## Requirements

- PHP 8.2 or later.
- Laravel 12 or 13 for the bridge in `src/Laravel`. Laravel 10 and 11 are end-of-life and not tested. The core in `src/Core` has no framework dependency.
- A PSR-18 HTTP client and PSR-17 factories. Laravel projects already have Guzzle, and the bridge uses it.
- Credentials from a provider. The library cannot issue them. See [Getting credentials](getting-credentials.md).
- Outbound access that the provider accepts. Providers normally allowlist the source IP addresses of your servers, and some only accept traffic from hosts inside Saudi Arabia. Ask your provider for its rule before you deploy. A server that is not allowlisted usually shows up as timeouts, not as an error message.
- A public HTTPS callback URL if you use a provider that sends callbacks (TCC does).

## Installation

```bash
composer require mohamad-zatar/saudi-nafath-integration
```

If Composer asks whether to allow the `php-http/discovery` plugin, answer yes. The core uses it to find a PSR-18 client and PSR-17 factories when you do not supply them. In Laravel you can also allow it ahead of time:

```bash
composer config allow-plugins.php-http/discovery true
```

The service provider and the `Nafath` facade alias are registered automatically through package discovery.

### Publish the configuration

```bash
php artisan vendor:publish --tag=nafath-config
```

This creates `config/nafath.php`. Every key is described in [Configuration](configuration.md).

### Run the migration

The package loads its migration automatically, so this is enough:

```bash
php artisan migrate
```

If you want your own copy of the migration, for example to change the table or a column type, publish it first. The published file keeps the same name, so it is not run twice.

```bash
php artisan vendor:publish --tag=nafath-migrations
```

> [!NOTE]
> `subject_id` is a string column, so integer, UUID and ULID keys all work without changing the migration.

## Environment variables

Choose one driver and set its variables. This example uses TCC:

```dotenv
NAFATH_DRIVER=tcc
NAFATH_TCC_ENV=preproduction
NAFATH_TCC_API_KEY=your-outbound-api-key
NAFATH_TCC_CALLBACK_API_KEY=the-key-tcc-echoes-on-callbacks
NAFATH_TCC_PUBLIC_KEY_PATH=/path/to/tcc-public-key.pem
NAFATH_TCC_JWT_ISSUER=issuer-value-from-your-provider
NAFATH_TCC_JWT_AUDIENCE=audience-value-from-your-provider

NAFATH_ROUTES_ENABLED=true
NAFATH_HASH_KEY=a-long-random-secret
```

The values on the right are placeholders. Use the ones your provider gives you. For azakaw and Elm variables, see the [provider pages](providers/README.md).

Set `NAFATH_HASH_KEY` to a dedicated secret. If you leave it empty, the library falls back to `APP_KEY`. See [Data protection](data-protection.md).

## Check your setup

```bash
php artisan nafath:doctor
```

`nafath:doctor` inspects your configuration and makes no network calls. It reports blocking problems, such as a missing API key, a missing public key, an empty IP allowlist, or a callback route that does not accept your driver. It also prints warnings, for example when `NAFATH_HASH_KEY` is empty or the issuer and audience are not set. Pass `--driver=azakaw` to check a driver other than the default.

## Your first flow

A complete flow has four parts: start a transaction, show the random number, receive the callback, and act on the result.

### 1. Start a transaction

Call `Nafath::start()` from a controller. It sends the request to the provider, works out a server-side deadline, and records the transaction so the callback can be matched to it.

```php
<?php

namespace App\Http\Controllers;

use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use MohamadZatar\Nafath\Core\Dto\NafathRequest;
use MohamadZatar\Nafath\Core\Exception\NafathException;
use MohamadZatar\Nafath\Core\Exception\ProviderException;
use MohamadZatar\Nafath\Laravel\Facades\Nafath;

class NafathVerificationController extends Controller
{
    public function start(Request $request): JsonResponse
    {
        $data = $request->validate(['national_id' => ['required', 'digits:10']]);

        try {
            $tx = Nafath::start(
                new NafathRequest($data['national_id'], 'Login', $request->ip()),
                subjectType: 'users',
                subjectId: $request->user()->id,
            );
        } catch (ProviderException $e) {
            return response()->json(['message' => 'Could not start verification. Please try again.'], $e->isRetryable() ? 429 : 422);
        } catch (NafathException $e) {
            report($e);

            return response()->json(['message' => 'Verification is temporarily unavailable.'], 503);
        }

        return response()->json([
            'trans_id' => $tx->transId,
            'random' => $tx->random,
            'expires_at' => $tx->expiresAt?->format(DATE_ATOM),
        ]);
    }
}
```

Points to note:

- `NafathRequest` takes the national ID or iqama number (exactly 10 digits), the service name (default `Login`), and optionally the end user's IP address. The IP is the person's, not your server's.
- `subjectType` and `subjectId` are optional. They let you find the person again from the completion event.
- Show `random` to the person. They must pick this number inside the Nafath app.
- Render the countdown from `expires_at`, not from the device clock.

See [Errors](errors.md) for every exception you can handle.

### 2. Enable the callback route

The callback route is off by default. You turned it on with `NAFATH_ROUTES_ENABLED=true`. It registers:

```text
POST /nafath/callback/{driver}
```

List every driver you receive callbacks for in `config/nafath.php`:

```php
'routes' => [
    'enabled' => env('NAFATH_ROUTES_ENABLED', false),
    'prefix' => 'nafath',
    'middleware' => ['api'],
    'drivers' => ['tcc'],
],
```

Register the full URL, `https://your-domain.example/nafath/callback/tcc`, with your provider. The route is POST-only, excluded from CSRF protection, and answers `404` for any driver not listed in `routes.drivers`. See [Callbacks and security](callbacks-and-security.md).

### 3. Listen for the result

The package dispatches one event per final outcome. Only `NafathVerificationCompleted` proves that the person approved the request, and it fires once.

| Event | When it fires |
|-------|---------------|
| `NafathVerificationCompleted` | The person approved. Carries the transaction and, for some providers, identity claims. |
| `NafathVerificationRejected` | The person declined in the app. |
| `NafathVerificationExpired` | The transaction passed its deadline without an outcome. |
| `NafathVerificationErrored` | The provider reported an error status. |

Register a listener in `AppServiceProvider::boot()`:

```php
use Illuminate\Support\Facades\Event;
use MohamadZatar\Nafath\Laravel\Events\NafathVerificationCompleted;

public function boot(): void
{
    Event::listen(NafathVerificationCompleted::class, function (NafathVerificationCompleted $event): void {
        $tx = $event->transaction; // Eloquent model: trans_id, driver, service, subject_type, subject_id

        if ($tx->subject_type === 'users') {
            \App\Models\User::whereKey($tx->subject_id)->update(['nafath_verified_at' => now()]);
        }
    });
}
```

> [!IMPORTANT]
> Do not log a person in from the callback request. The callback arrives from the provider, not from the person's browser. Use the event to record the approval, then let the browser claim it. The [login recipe](recipes/login-with-nafath.md) shows how.

### 4. Run the scheduler

Some providers send nothing when a request times out or the wrong number is picked. The library therefore expires transactions locally. Two commands do the housekeeping, and the package schedules them for you (`schedule` is `true` by default):

| Command | Frequency | Purpose |
|---------|-----------|---------|
| `nafath:expire` | Every minute, without overlap | Marks overdue waiting transactions as expired and fires `NafathVerificationExpired`. |
| `nafath:prune` | Daily | Removes raw payloads and old rows according to your retention settings. |

Make sure the Laravel scheduler itself is running on your server:

```bash
* * * * * cd /path/to/your/app && php artisan schedule:run >> /dev/null 2>&1
```

If you set `schedule` to `false`, run both commands yourself.

## Artisan commands

| Command | Purpose |
|---------|---------|
| `nafath:request {nationalId} {--service=Login} {--driver=}` | Starts and records a transaction. This sends a real prompt to the person's phone. |
| `nafath:status {transId} {--driver=}` | Shows the recorded status and, if the driver can poll, the provider's status. |
| `nafath:await {transId} {--driver=}` | Polls until the transaction reaches a final status. Fails for drivers that cannot poll. |
| `nafath:expire {--limit=500}` | Expires overdue transactions. |
| `nafath:prune {--subject-type=} {--subject-id=}` | Retention cleanup, or erasure for one subject. |
| `nafath:doctor {--driver=}` | Checks configuration. No network calls. |

## Using the SDK without Laravel

The core needs four things: a `DriverManager`, a `Nafath` instance, a `TransactionRepository` that you write, and a `CallbackProcessor` for incoming callbacks.

### Wire the objects

```php
<?php

use MohamadZatar\Nafath\Core\Callback\CallbackProcessor;
use MohamadZatar\Nafath\Core\DriverManager;
use MohamadZatar\Nafath\Core\Nafath;

$config = [
    'default' => 'tcc',
    'drivers' => [
        'tcc' => [
            'driver' => 'tcc',
            'environment' => 'preproduction',
            'api_key' => getenv('NAFATH_TCC_API_KEY'),
            'callback' => [
                'api_key' => [
                    'header' => 'Authorization',
                    'scheme' => 'apikey',
                    'value' => getenv('NAFATH_TCC_CALLBACK_API_KEY'),
                ],
                'jwt' => [
                    'algorithm' => 'RS256',
                    'public_key_path' => getenv('NAFATH_TCC_PUBLIC_KEY_PATH'),
                    'issuer' => getenv('NAFATH_TCC_JWT_ISSUER'),
                    'audience' => getenv('NAFATH_TCC_JWT_AUDIENCE'),
                ],
            ],
        ],
    ],
    'transaction' => ['grace_seconds' => 15, 'default_timeout_seconds' => 180],
    'http' => ['retry' => ['status' => ['attempts' => 3]]],
];

$manager = new DriverManager(
    config: $config,
    environment: 'production',        // use 'production' so the fake driver is refused
    client: $psr18Client,             // optional; discovered when null
    logger: $psr3Logger,              // optional; defaults to a null logger
);

$repository = new PdoTransactionRepository($pdo, getenv('NAFATH_HASH_KEY'));
$nafath = new Nafath($manager, $repository);
$processor = new CallbackProcessor($nafath, $repository);
```

The `$config` array has the same shape as `config/nafath.php`. See [Configuration](configuration.md). Drivers are validated when first used, not when the manager is built.

### Write a repository

The repository stores transactions. It must keep a keyed hash of the national ID, and it must make the status change atomic. This version uses PDO and does not keep the national ID itself, which is enough for TCC. azakaw needs the ID to query status, so store it encrypted if you use azakaw.

```php
<?php

use MohamadZatar\Nafath\Core\Contracts\TransactionRepository;
use MohamadZatar\Nafath\Core\Dto\NafathTransaction;
use MohamadZatar\Nafath\Core\Dto\StoredTransaction;
use MohamadZatar\Nafath\Core\Enum\NafathStatus;
use MohamadZatar\Nafath\Core\Exception\NafathException;

final class PdoTransactionRepository implements TransactionRepository
{
    public function __construct(private PDO $pdo, private string $hashKey) {}

    public function create(
        string $driver,
        NafathTransaction $tx,
        string $nationalId,
        ?string $subjectType = null,
        ?string $subjectId = null,
    ): StoredTransaction {
        $stmt = $this->pdo->prepare(
            'INSERT INTO nafath_transactions
             (driver, trans_id, service, random, national_id_hash, status, subject_type, subject_id, expires_at)
             VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?)'
        );

        try {
            $stmt->execute([
                $driver, $tx->transId, $tx->service, $tx->random, $this->hash($nationalId),
                $tx->status->value, $subjectType, $subjectId,
                $tx->expiresAt?->setTimezone(new DateTimeZone('UTC'))->format('Y-m-d H:i:s'),
            ]);
        } catch (PDOException $e) {
            throw new NafathException('This transaction is already recorded.', 0, $e);
        }

        return $this->find($driver, $tx->transId) ?? throw new NafathException('Could not read the transaction back.');
    }

    public function find(string $driver, string $transId): ?StoredTransaction
    {
        $stmt = $this->pdo->prepare('SELECT * FROM nafath_transactions WHERE driver = ? AND trans_id = ?');
        $stmt->execute([$driver, $transId]);
        $row = $stmt->fetch(PDO::FETCH_ASSOC);

        return $row === false ? null : $this->toStored($row);
    }

    public function transitionIfNotTerminal(string $driver, string $transId, NafathStatus $to): bool
    {
        $terminal = NafathStatus::terminalValues();
        $marks = implode(',', array_fill(0, count($terminal), '?'));

        $stmt = $this->pdo->prepare(
            "UPDATE nafath_transactions SET status = ? WHERE driver = ? AND trans_id = ? AND status NOT IN ($marks)"
        );
        $stmt->execute([$to->value, $driver, $transId, ...$terminal]);

        return $stmt->rowCount() === 1; // exactly one caller wins
    }

    public function nationalIdMatches(StoredTransaction $tx, string $nationalId): bool
    {
        return $tx->nationalIdHash !== null && hash_equals($tx->nationalIdHash, $this->hash($nationalId));
    }

    public function overdue(DateTimeImmutable $now, int $limit = 500): array
    {
        $terminal = NafathStatus::terminalValues();
        $marks = implode(',', array_fill(0, count($terminal), '?'));

        $stmt = $this->pdo->prepare(
            "SELECT * FROM nafath_transactions
             WHERE status NOT IN ($marks) AND expires_at IS NOT NULL AND expires_at <= ?
             ORDER BY expires_at LIMIT " . max(1, $limit)
        );
        $stmt->execute([...$terminal, $now->setTimezone(new DateTimeZone('UTC'))->format('Y-m-d H:i:s')]);

        return array_map($this->toStored(...), $stmt->fetchAll(PDO::FETCH_ASSOC));
    }

    private function toStored(array $row): StoredTransaction
    {
        return new StoredTransaction(
            driver: $row['driver'],
            transId: $row['trans_id'],
            random: $row['random'],
            status: NafathStatus::from($row['status']),
            nationalId: null,
            expiresAt: $row['expires_at'] ? new DateTimeImmutable($row['expires_at'], new DateTimeZone('UTC')) : null,
            service: $row['service'],
            nationalIdHash: $row['national_id_hash'],
            subjectType: $row['subject_type'],
            subjectId: $row['subject_id'],
        );
    }

    private function hash(string $nationalId): string
    {
        return hash_hmac('sha256', $nationalId, $this->hashKey);
    }
}
```

The table needs the columns used above, with a unique index on `(driver, trans_id)`. Without that unique index, `create()` cannot fail on a duplicate, which the contract requires.

### Start a transaction and handle a callback

```php
use MohamadZatar\Nafath\Core\Dto\NafathRequest;

$tx = $nafath->start(new NafathRequest('1000000001', 'Login', $endUserIp), subjectType: 'users', subjectId: '42');
// Return $tx->transId, $tx->random and $tx->expiresAt to the browser.
```

In the script that handles `POST /nafath/callback/tcc`:

```php
use MohamadZatar\Nafath\Core\Dto\CallbackRequest;
use MohamadZatar\Nafath\Core\Exception\CallbackVerificationException;
use MohamadZatar\Nafath\Core\Exception\TransactionNotFoundException;

$headers = [];
foreach (getallheaders() as $name => $value) {
    $headers[strtolower($name)] = $value; // header names must be lower-cased
}

$request = new CallbackRequest(
    method: 'POST',
    query: $_GET,
    headers: $headers,
    rawBody: file_get_contents('php://input'), // the untouched bytes
    ip: $_SERVER['REMOTE_ADDR'] ?? '',
);

try {
    $outcome = $processor->process('tcc', $request);
} catch (TransactionNotFoundException) {
    http_response_code(404);
    exit;
} catch (CallbackVerificationException) {
    http_response_code(401);
    exit;
}

if ($outcome->transitionedTo === \MohamadZatar\Nafath\Core\Enum\NafathStatus::Completed) {
    // The person approved. This branch runs once per transaction.
}

http_response_code(200);
echo $outcome->ackBody;
```

Outside Laravel there is no scheduler. Run `$nafath->expireOverdue()` every minute from cron and handle the transactions it returns. See [Callbacks and security](callbacks-and-security.md#using-the-processor-outside-laravel).

## Next steps

- [Getting credentials](getting-credentials.md) if you do not have provider access yet
- [Concepts](concepts.md) for the lifecycle and statuses
- [Callbacks and security](callbacks-and-security.md) before going live
- [Log in with Nafath](recipes/login-with-nafath.md) for a complete login pattern
- [Testing](testing.md) to try the flow with the `fake` driver
