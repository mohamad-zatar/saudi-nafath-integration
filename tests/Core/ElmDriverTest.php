<?php

declare(strict_types=1);

use MohamadZatar\Nafath\Core\Dto\NafathRequest;
use MohamadZatar\Nafath\Core\Dto\StatusQuery;
use MohamadZatar\Nafath\Core\Enum\NafathStatus;

it('sends the APP-ID header and mapped field names', function (): void {
    $client = (new FakeHttpClient)->queueJson(['txnId' => 'tx-1', 'random' => '33']);

    $tx = elmDriver($client, ['app_key' => 'k', 'field_map' => ['trans_id' => 'txnId']])
        ->request(new NafathRequest('1000000001', 'Login'));

    expect((string) $client->received[0]->getUri())->toBe('https://nafath.api.elm.sa/api/v1/mfa/request')
        ->and($client->received[0]->getHeaderLine('APP-ID'))->toBe('test-app')
        ->and($client->received[0]->getHeaderLine('APP-KEY'))->toBe('k')
        ->and($client->lastJson())->toBe(['nationalId' => '1000000001', 'service' => 'Login'])
        ->and($tx->transId)->toBe('tx-1');
});

it('queries status with the transaction id, not the national ID in its place', function (): void {
    $client = (new FakeHttpClient)->queueJson(['status' => 'COMPLETED']);

    $tx = elmDriver($client)->status(new StatusQuery('tx-1', '33', '1000000001'));

    expect($client->lastJson())->toBe(['transId' => 'tx-1', 'random' => '33', 'nationalId' => '1000000001'])
        ->and($tx->status)->toBe(NafathStatus::Completed);
});

it('passes the national ID and transaction to the info endpoint', function (): void {
    $client = (new FakeHttpClient)->queueJson(['idNumber' => '1000000001']);

    elmDriver($client)->details(new StatusQuery('tx-1', '33', '1000000001'));

    expect((string) $client->received[0]->getUri())
        ->toBe('https://nafath.api.elm.sa/api/v1/mfa/request/info?nationalId=1000000001&transId=tx-1&random=33');
});

it('is experimental and confirms callbacks by polling', function (): void {
    $driver = elmDriver(new FakeHttpClient);

    expect($driver->isExperimental())->toBeTrue()
        ->and($driver->callbackPolicy()->confirmStatus)->toBeTrue();
});
