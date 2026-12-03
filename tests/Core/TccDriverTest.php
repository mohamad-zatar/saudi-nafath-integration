<?php

declare(strict_types=1);

use MohamadZatar\Nafath\Core\Dto\NafathRequest;
use MohamadZatar\Nafath\Core\Dto\StatusQuery;
use MohamadZatar\Nafath\Core\Dto\VerifiedCallback;
use MohamadZatar\Nafath\Core\Enum\Capability;
use MohamadZatar\Nafath\Core\Enum\NafathStatus;
use MohamadZatar\Nafath\Core\Enum\ProviderError;
use MohamadZatar\Nafath\Core\Exception\AuthenticationException;
use MohamadZatar\Nafath\Core\Exception\CallbackVerificationException;
use MohamadZatar\Nafath\Core\Exception\ConfigurationException;
use MohamadZatar\Nafath\Core\Exception\ProviderException;
use MohamadZatar\Nafath\Core\Exception\UnsupportedCapabilityException;
use MohamadZatar\Nafath\Core\Exception\ValidationException;

it('sends the documented authorize request', function (): void {
    $client = (new FakeHttpClient)->queueJson(['transId' => 'tx-1', 'random' => '27']);

    $tx = tccDriver($client)->request(new NafathRequest('1000000001', 'Login', '198.51.100.7'));
    $sent = $client->received[0];

    expect((string) $sent->getUri())->toBe('https://pre-api.tcc-ltd.sa/nafath-app/api/v1/client/authorize/')
        ->and($sent->getMethod())->toBe('POST')
        ->and($sent->getHeaderLine('Authorization'))->toBe('apikey outbound-test-key')
        ->and($sent->getHeaderLine('X-USER-IP'))->toBe('198.51.100.7')
        ->and($client->lastJson())->toBe(['id' => '1000000001', 'action' => 'SpRequest', 'service' => 'Login'])
        ->and($tx->transId)->toBe('tx-1')
        ->and($tx->random)->toBe('27')
        ->and($tx->status)->toBe(NafathStatus::Waiting)
        ->and($tx->service)->toBe('Login');
});

it('targets production, or an explicit base URL, from config', function (): void {
    $client = (new FakeHttpClient)->queueJson(['transId' => 'a', 'random' => '1'])->queueJson(['transId' => 'b', 'random' => '2']);

    tccDriver($client, ['environment' => 'production'])->request(new NafathRequest('1000000001'));
    tccDriver($client, ['base_url' => 'https://gateway.example.test/nafath'])->request(new NafathRequest('1000000001'));

    expect((string) $client->received[0]->getUri())->toBe('https://api.tcc-ltd.sa/nafath-app/api/v1/client/authorize/')
        ->and((string) $client->received[1]->getUri())->toBe('https://gateway.example.test/nafath/api/v1/client/authorize/');
});

it('omits the end-user IP header when none is given or it is disabled', function (): void {
    $client = (new FakeHttpClient)->queueJson(['transId' => 'a', 'random' => '1'])->queueJson(['transId' => 'b', 'random' => '2']);

    tccDriver($client)->request(new NafathRequest('1000000001'));
    tccDriver($client, ['send_end_user_ip' => false])->request(new NafathRequest('1000000001', 'Login', '198.51.100.7'));

    expect($client->received[0]->hasHeader('X-USER-IP'))->toBeFalse()
        ->and($client->received[1]->hasHeader('X-USER-IP'))->toBeFalse();
});

it('rejects an unknown service before calling the gateway', function (): void {
    $client = new FakeHttpClient;

    expect(fn () => tccDriver($client)->request(new NafathRequest('1000000001', 'login')))
        ->toThrow(ValidationException::class);
    expect($client->received)->toBe([]);
});

it('detects an error envelope delivered with HTTP 200', function (): void {
    $client = (new FakeHttpClient)->queueJson([
        'status' => '400-N100',
        'message' => 'NAFATH: THERE IS AN ACTIVE TRANSACTION',
        'trace' => 'trace-1',
    ]);

    try {
        tccDriver($client)->request(new NafathRequest('1000000001'));
        $this->fail('Expected a ProviderException.');
    } catch (ProviderException $e) {
        expect($e->error)->toBe(ProviderError::ActiveTransaction)
            ->and($e->providerCode)->toBe('400-N100')
            ->and($e->trace)->toBe('trace-1')
            ->and($e->isRetryable())->toBeTrue();
    }
});

it('maps error envelopes on HTTP error statuses too', function (): void {
    $client = (new FakeHttpClient)->queueJson(['status' => '400-N021', 'message' => 'NAFATH: TOO MANY HTTP REQUESTS'], 400);

    expect(fn () => tccDriver($client)->request(new NafathRequest('1000000001')))
        ->toThrow(fn (ProviderException $e) => expect($e->error)->toBe(ProviderError::RateLimited));
});

it('raises an authentication error for HTTP 401 without an envelope', function (): void {
    $client = (new FakeHttpClient)->queueStatus(401);

    expect(fn () => tccDriver($client)->request(new NafathRequest('1000000001')))->toThrow(AuthenticationException::class);
});

it('refuses a success response without transId and random', function (): void {
    $client = (new FakeHttpClient)->queueJson(['transId' => 'tx-1']);

    expect(fn () => tccDriver($client)->request(new NafathRequest('1000000001')))->toThrow(ProviderException::class);
});

it('requires an outbound API key', function (): void {
    expect(fn () => tccDriver(new FakeHttpClient, ['api_key' => null])->request(new NafathRequest('1000000001')))
        ->toThrow(ConfigurationException::class);
});

it('publishes service windows and accepts overrides', function (): void {
    $driver = tccDriver(new FakeHttpClient, ['services' => ['Login' => ['timeout' => 90], 'BrandNewService' => ['biometric' => true]]]);

    expect($driver->service('OpenBankAccount')->timeoutSeconds)->toBe(180)
        ->and($driver->service('OpenBankAccount')->returnsIdentity)->toBeTrue()
        ->and($driver->service('Login')->timeoutSeconds)->toBe(90)
        ->and($driver->service('BrandNewService')->biometric)->toBeTrue()
        ->and(tccDriver(new FakeHttpClient)->service('Login')->timeoutSeconds)->toBe(60);
});

it('has no status or details endpoint', function (): void {
    $driver = tccDriver(new FakeHttpClient);

    expect($driver->supports(Capability::Polling))->toBeFalse()
        ->and($driver->supports(Capability::IdentityInCallback))->toBeTrue()
        ->and($driver->isExperimental())->toBeFalse()
        ->and(fn () => $driver->status(new StatusQuery('tx')))->toThrow(UnsupportedCapabilityException::class)
        ->and(fn () => $driver->details(new StatusQuery('tx')))->toThrow(UnsupportedCapabilityException::class);
});

it('requires both the API key and a signed token for callbacks', function (): void {
    $policy = tccDriver(new FakeHttpClient)->callbackPolicy();

    expect($policy->requiredFactors)->toBe(['api_key', 'jwt'])
        ->and($policy->confirmStatus)->toBeFalse();
});

it('refuses to parse a callback without verified claims', function (): void {
    $verified = new VerifiedCallback(callbackRequest(['transId' => 'tx-1', 'status' => 'COMPLETED']), [], ['api_key']);

    expect(fn () => tccDriver(new FakeHttpClient)->parseCallback($verified))->toThrow(CallbackVerificationException::class);
});

it('reads the outcome, person and service from verified claims', function (): void {
    $verified = new VerifiedCallback(callbackRequest([]), [
        'status' => 'REJECTED',
        'transId' => 'tx-9',
        'PersonId' => 1000000001,
        'ServiceName' => 'Login',
    ], ['api_key', 'jwt']);

    $result = tccDriver(new FakeHttpClient)->parseCallback($verified);

    expect($result->transId)->toBe('tx-9')
        ->and($result->status)->toBe(NafathStatus::Rejected)
        ->and($result->nationalId)->toBe('1000000001')
        ->and($result->service)->toBe('Login')
        ->and($result->identity)->toBeNull()
        ->and($result->raw)->toBe([]);
});

it('maps identity claims returned with OpenBankAccount', function (): void {
    $verified = new VerifiedCallback(callbackRequest([]), [
        'status' => 'COMPLETED',
        'transId' => 'tx-9',
        'PersonId' => 2000000002,
        'ServiceName' => 'OpenBankAccount',
        'id' => 2000000002,
        'first_name#ar' => 'اسم',
        'first_name#en' => 'Given',
        'family_name#en' => 'Family',
        'full_name#ar' => 'الاسم الكامل',
        'dob#g' => '1990-01-01',
        'dob#h' => 14100101,
        'gender' => 'M',
        'nationality' => 101,
        'id_version' => 3,
    ], ['api_key', 'jwt']);

    $identity = tccDriver(new FakeHttpClient)->parseCallback($verified)->identity;

    expect($identity)->not->toBeNull()
        ->and($identity->idNumber)->toBe('2000000002')
        ->and($identity->idType()->value)->toBe('resident')
        ->and($identity->firstNameAr)->toBe('اسم')
        ->and($identity->fullNameEn())->toBe('Given Family')
        ->and($identity->fullNameAr())->toBe('الاسم الكامل')
        ->and($identity->dateOfBirthHijri)->toBe('14100101')
        ->and($identity->nationalityCode)->toBe('101')
        ->and($identity->idVersion)->toBe('3');
});
