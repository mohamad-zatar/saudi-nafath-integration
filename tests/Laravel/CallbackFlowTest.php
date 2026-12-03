<?php

declare(strict_types=1);

use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Queue;
use Illuminate\Testing\TestResponse;
use MohamadZatar\Nafath\Core\Nafath;
use MohamadZatar\Nafath\Laravel\Events\NafathVerificationCompleted;
use MohamadZatar\Nafath\Laravel\Events\NafathVerificationRejected;
use MohamadZatar\Nafath\Laravel\Jobs\ConfirmNafathCallback;
use MohamadZatar\Nafath\Laravel\Models\NafathTransaction;

/*
 * Providers whose callbacks are unsigned: the callback only triggers a status check,
 * and its own claimed status is never trusted.
 */

beforeEach(function (): void {
    $this->nafath = app(Nafath::class);
    $this->fake = $this->nafath->driver('fake');
});

function postFakeCallback(string $transId, string $claimedStatus = 'COMPLETED'): TestResponse
{
    return test()->call('POST', 'nafath/callback/fake', [], [], [], ['CONTENT_TYPE' => 'application/json'], json_encode(['transId' => $transId, 'status' => $claimedStatus]));
}

it('uses the provider status, not the status claimed in the callback', function (): void {
    Event::fake([NafathVerificationCompleted::class, NafathVerificationRejected::class]);
    $tx = $this->nafath->start('1000000001');
    $this->fake->willReject();

    postFakeCallback($tx->transId, 'COMPLETED')->assertOk();

    expect(NafathTransaction::query()->where('trans_id', $tx->transId)->value('status'))->toBe('REJECTED');
    Event::assertNotDispatched(NafathVerificationCompleted::class);
    Event::assertDispatchedTimes(NafathVerificationRejected::class, 1);
});

it('leaves the transaction waiting while the provider is still waiting', function (): void {
    $tx = $this->nafath->start('1000000001');
    $this->fake->willStayWaiting();

    postFakeCallback($tx->transId)->assertOk();

    expect(NafathTransaction::query()->where('trans_id', $tx->transId)->value('status'))->toBe('WAITING');
});

it('defers confirmation when the provider cannot be reached', function (): void {
    Queue::fake();
    $tx = $this->nafath->start('1000000001');
    $this->fake->willThrowTransportErrorOnStatus();

    postFakeCallback($tx->transId)->assertOk();

    Queue::assertPushed(ConfirmNafathCallback::class, fn ($job) => $job->transId === $tx->transId);
    expect(NafathTransaction::query()->where('trans_id', $tx->transId)->value('status'))->toBe('WAITING');
});

it('requires the webhook key for azakaw callbacks', function (): void {
    config()->set('nafath.drivers.azakaw.callback.api_key.value', 'hook-key');

    $this->call('POST', 'nafath/callback/azakaw', [], [], [], ['CONTENT_TYPE' => 'application/json'], '{"transId":"tx","status":"COMPLETED"}')
        ->assertStatus(401);
});
