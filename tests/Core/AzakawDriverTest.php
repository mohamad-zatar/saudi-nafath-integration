<?php

declare(strict_types=1);

use MohamadZatar\Nafath\Core\Dto\NafathRequest;
use MohamadZatar\Nafath\Core\Dto\StatusQuery;
use MohamadZatar\Nafath\Core\Dto\VerifiedCallback;
use MohamadZatar\Nafath\Core\Enum\Capability;
use MohamadZatar\Nafath\Core\Enum\NafathStatus;
use MohamadZatar\Nafath\Core\Enum\ProviderError;
use MohamadZatar\Nafath\Core\Exception\ProviderException;
use MohamadZatar\Nafath\Core\Exception\ValidationException;

it('unwraps the result envelope on request and sends the bearer token', function (): void {
    $client = (new FakeHttpClient)->queueJson(['result' => ['transId' => 'tx-123', 'random' => '27'], 'statusCode' => 200]);

    $tx = azakawDriver($client)->request(new NafathRequest('1000000001'));

    expect($tx->transId)->toBe('tx-123')
        ->and($tx->random)->toBe('27')
        ->and($tx->status)->toBe(NafathStatus::Waiting)
        ->and((string) $client->received[0]->getUri())->toBe('https://api.azakaw.test/ExtNafath/request')
        ->and($client->received[0]->getHeaderLine('Authorization'))->toBe('Bearer test-bearer')
        ->and($client->lastJson())->toBe(['nationalId' => '1000000001']);
});

it('sends transId, random and national ID to the status endpoint', function (): void {
    $client = (new FakeHttpClient)->queueJson(['result' => ['status' => 'COMPLETED']]);

    $tx = azakawDriver($client)->status(new StatusQuery('tx-123', '27', '1000000001'));

    expect($tx->status)->toBe(NafathStatus::Completed)
        ->and($client->lastJson())->toBe(['transId' => 'tx-123', 'random' => '27', 'nationalId' => '1000000001']);
});

it('requires the national ID to query status', function (): void {
    expect(fn () => azakawDriver(new FakeHttpClient)->status(new StatusQuery('tx-123', '27')))->toThrow(ValidationException::class);
});

it('maps the details endpoint onto the identity', function (): void {
    $client = (new FakeHttpClient)->queueJson(['result' => [
        'idNumber' => '1000000001', 'englishFirstName' => 'Given', 'englishSecondName' => 'Father',
        'englishThirdName' => 'Grand', 'englishLastName' => 'Family', 'dateOfBirthG' => '1990-01-01',
        'nationalityDesc' => 'Saudi',
    ]]);

    $identity = azakawDriver($client)->details(new StatusQuery('tx/1'));

    expect((string) $client->received[0]->getUri())->toBe('https://api.azakaw.test/ExtNafath/details/tx%2F1')
        ->and($identity->fullNameEn())->toBe('Given Father Grand Family')
        ->and($identity->nationalityEn)->toBe('Saudi');
});

it('turns HTTP 429 into a retryable rate-limit error', function (): void {
    $client = (new FakeHttpClient)->queueStatus(429);

    expect(fn () => azakawDriver($client)->request(new NafathRequest('1000000001')))
        ->toThrow(fn (ProviderException $e) => expect($e->error)->toBe(ProviderError::RateLimited));
});

it('confirms every callback by polling and requires the webhook key', function (): void {
    $driver = azakawDriver(new FakeHttpClient);

    expect($driver->callbackPolicy()->requiredFactors)->toBe(['api_key'])
        ->and($driver->callbackPolicy()->confirmStatus)->toBeTrue()
        ->and($driver->supports(Capability::Polling))->toBeTrue()
        ->and($driver->supports(Capability::StatusRequiresNationalId))->toBeTrue();
});

it('parses either casing of the callback body', function (): void {
    $result = azakawDriver(new FakeHttpClient)->parseCallback(
        new VerifiedCallback(callbackRequest(['TransId' => 'tx-5', 'Status' => 'REJECTED']), [], ['api_key'])
    );

    expect($result->transId)->toBe('tx-5')->and($result->status)->toBe(NafathStatus::Rejected);
});
