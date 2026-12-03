# Testing

The `fake` driver lets you test your integration without a provider account, network access, or a phone. It is deterministic, records what your code asks for, and follows the same callback pipeline as real drivers. This page shows how to use it, how to test your event listeners, and how to test signed callbacks with a key pair you create yourself.

## The fake driver

Select it in your test environment:

```dotenv
NAFATH_DRIVER=fake
```

Or in a test:

```php
config()->set('nafath.default', 'fake');
config()->set('nafath.routes.drivers', ['fake']);
```

Get the instance from the container. The same instance serves every call in the test:

```php
use MohamadZatar\Nafath\Core\Nafath;

$fake = app(Nafath::class)->driver('fake');
```

### Scripting the outcome

By default the fake driver completes. Script a different result before your code runs:

| Method | Effect |
|--------|--------|
| `willComplete(?NafathIdentity $identity = null)` | The next outcome is `COMPLETED`. Optionally supplies the identity that `details()` and the completion event carry. |
| `willReject()` | The outcome is `REJECTED`. |
| `willExpire()` | The outcome is `EXPIRED`. |
| `willStayWaiting()` | The outcome stays `WAITING`. |
| `willFail(NafathStatus $status = NafathStatus::Error)` | The outcome is the status you pass. |
| `willRefuseRequests(ProviderError $error)` | `request()` throws a `ProviderException` with that category. |
| `willThrowTransportErrorOnStatus()` | `status()` throws a `TransportException`, to test deferred confirmation. |
| `withTimeout(int $seconds)` | Sets the service window, which sets the transaction deadline. Default 60. |

All of them return the driver, so you can chain them.

### Asserting what was requested

| Method | Effect |
|--------|--------|
| `assertRequested(string $nationalId, ?string $service = null)` | Throws a `RuntimeException` unless a matching request was recorded. |
| `assertNothingRequested()` | Throws unless no request was recorded. |
| `recordedRequests()` | The list of `NafathRequest` objects. |
| `recordedStatusCalls()` | The transaction IDs passed to `status()`. |

### Building a callback

`callbackFor($transId)` returns the `CallbackRequest` the fake provider would send. It needs no authentication, and its status is ignored: the outcome is read from your script, as with a provider whose callbacks are confirmed by polling.

```php
$outcome = app(\MohamadZatar\Nafath\Core\Callback\CallbackProcessor::class)
    ->process('fake', $fake->callbackFor($tx->transId));
```

Or post to the route:

```php
$this->postJson('nafath/callback/fake', ['transId' => $tx->transId, 'status' => 'COMPLETED'])->assertOk();
```

### A complete test

```php
use Illuminate\Support\Facades\Event;
use MohamadZatar\Nafath\Core\Nafath;
use MohamadZatar\Nafath\Laravel\Events\NafathVerificationCompleted;

it('verifies a person', function (): void {
    Event::fake([NafathVerificationCompleted::class]);

    $fake = app(Nafath::class)->driver('fake')->willComplete();

    $tx = app(Nafath::class)->start('1000000001', subjectType: 'users', subjectId: 42);
    $fake->assertRequested('1000000001', 'Login');

    $this->postJson('nafath/callback/fake', ['transId' => $tx->transId])->assertOk();

    Event::assertDispatchedTimes(NafathVerificationCompleted::class, 1);
});
```

### Production safety

The `fake` driver refuses to resolve when the application environment is `production`. It throws a `ConfigurationException`. You can override this with `NAFATH_ALLOW_FAKE_IN_PRODUCTION=true`, but only do that for a deliberate demonstration environment. Never use it for a real login: the fake driver approves anyone.

## Testing your listeners

You can test a listener on its own, by calling it with an event, or through the pipeline, as above.

For a direct test, create the Eloquent model that the event carries:

```php
use MohamadZatar\Nafath\Laravel\Events\NafathVerificationCompleted;
use MohamadZatar\Nafath\Laravel\Models\NafathTransaction;

$model = NafathTransaction::query()->create([
    'uuid' => (string) \Illuminate\Support\Str::uuid(),
    'driver' => 'fake',
    'trans_id' => 'fake-test-1',
    'status' => 'COMPLETED',
    'national_id_hash' => str_repeat('a', 64),
    'subject_type' => 'users',
    'subject_id' => 42,
]);

event(new NafathVerificationCompleted($model));
```

To test code that reads identity, pass a `NafathIdentity` as the second argument:

```php
use MohamadZatar\Nafath\Core\Dto\NafathIdentity;

event(new NafathVerificationCompleted($model, new NafathIdentity(
    idNumber: '1000000001',
    fullNameEn: 'Test Person',
)));
```

Use obviously synthetic data. Never put real national IDs in tests or fixtures.

## Testing signed callbacks

To test the TCC path, you need a key pair. Create your own for tests. Never use a provider's keys in tests or commit any key to your repository.

```php
use Firebase\JWT\JWT;
use Illuminate\Support\Facades\Event;
use MohamadZatar\Nafath\Core\Contracts\TransactionRepository;
use MohamadZatar\Nafath\Core\Dto\NafathTransaction as TransactionDto;
use MohamadZatar\Nafath\Core\Enum\NafathStatus;
use MohamadZatar\Nafath\Laravel\Events\NafathVerificationCompleted;

function testKeyPair(): array
{
    $resource = openssl_pkey_new(['private_key_bits' => 2048, 'private_key_type' => OPENSSL_KEYTYPE_RSA]);
    openssl_pkey_export($resource, $private);

    return [$private, openssl_pkey_get_details($resource)['key']];
}

it('completes on a correctly signed TCC callback', function (): void {
    [$private, $public] = testKeyPair();

    config()->set('nafath.drivers.tcc', [
        'driver' => 'tcc',
        'api_key' => 'test-outbound-key',
        'callback' => [
            'api_key' => ['header' => 'Authorization', 'scheme' => 'apikey', 'value' => 'test-callback-key'],
            'jwt' => [
                'algorithm' => 'RS256',
                'public_key' => $public,
                'issuer' => 'test-issuer',
                'audience' => 'test-audience',
            ],
        ],
    ]);
    config()->set('nafath.routes.drivers', ['tcc']);

    Event::fake([NafathVerificationCompleted::class]);

    app(TransactionRepository::class)->create(
        'tcc',
        new TransactionDto('tx-1', '27', NafathStatus::Waiting, new DateTimeImmutable('+2 minutes'), [], 'Login'),
        '1000000001',
    );

    $token = JWT::encode([
        'iss' => 'test-issuer',
        'aud' => 'test-audience',
        'exp' => time() + 300,
        'transId' => 'tx-1',
        'status' => 'COMPLETED',
        'PersonId' => '1000000001',
        'ServiceName' => 'Login',
    ], $private, 'RS256');

    $this->postJson('nafath/callback/tcc', ['response' => $token], ['Authorization' => 'apikey test-callback-key'])
        ->assertOk();

    Event::assertDispatchedTimes(NafathVerificationCompleted::class, 1);
});
```

Add negative tests as well. A callback should fail with `401` when:

- the `Authorization` header is missing or wrong,
- the token is signed with a different key (generate a second pair),
- `PersonId` or `ServiceName` differs from the stored transaction,
- the token has expired.

And it should return `404` for an unknown `transId`. Together these show that a forged callback cannot complete a transaction.

> [!NOTE]
> Tests that call the provider through the real drivers should inject a fake PSR-18 client into `DriverManager` rather than reach the network. The constructor accepts a client as its third argument.

## Next steps

- [Callbacks and security](callbacks-and-security.md)
- [Extending](extending.md) for the shared driver contract test
- [Getting started](getting-started.md)
