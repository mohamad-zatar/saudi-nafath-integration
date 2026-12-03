<?php

declare(strict_types=1);

use MohamadZatar\Nafath\Core\Dto\NafathRequest;
use MohamadZatar\Nafath\Core\Dto\StatusQuery;
use MohamadZatar\Nafath\Core\Enum\NafathStatus;
use MohamadZatar\Nafath\Core\Enum\ProviderError;
use MohamadZatar\Nafath\Core\Exception\ProviderException;

it('records requests and asserts on them', function (): void {
    $fake = nafathFakeDriver();
    $fake->request(new NafathRequest('1000000001', 'OpenBankAccount'));

    $fake->assertRequested('1000000001');
    $fake->assertRequested('1000000001', 'OpenBankAccount');

    expect(fn () => $fake->assertRequested('1000000009'))->toThrow(RuntimeException::class)
        ->and(fn () => $fake->assertNothingRequested())->toThrow(RuntimeException::class);
});

it('issues a distinct transaction per request', function (): void {
    $fake = nafathFakeDriver();

    expect($fake->request(new NafathRequest('1000000001'))->transId)
        ->not->toBe($fake->request(new NafathRequest('1000000001'))->transId);
});

it('returns the scripted status', function (): void {
    $fake = nafathFakeDriver()->willReject();

    expect($fake->status(new StatusQuery('tx'))->status)->toBe(NafathStatus::Rejected)
        ->and($fake->willStayWaiting()->status(new StatusQuery('tx'))->status)->toBe(NafathStatus::Waiting);
});

it('can refuse requests like a provider would', function (): void {
    $fake = nafathFakeDriver()->willRefuseRequests(ProviderError::ActiveTransaction);

    expect(fn () => $fake->request(new NafathRequest('1000000001')))
        ->toThrow(fn (ProviderException $e) => expect($e->error)->toBe(ProviderError::ActiveTransaction));
});

it('builds the callback a provider would send', function (): void {
    $request = nafathFakeDriver()->callbackFor('tx-1');

    expect($request->json())->toBe(['transId' => 'tx-1', 'status' => 'COMPLETED']);
});
