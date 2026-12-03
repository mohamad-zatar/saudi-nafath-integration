<?php

declare(strict_types=1);

use Illuminate\Support\Facades\Event;
use Illuminate\Testing\TestResponse;
use MohamadZatar\Nafath\Core\Dto\NafathRequest;
use MohamadZatar\Nafath\Core\Nafath;
use MohamadZatar\Nafath\Laravel\Events\NafathVerificationCompleted;
use MohamadZatar\Nafath\Laravel\Events\NafathVerificationExpired;
use MohamadZatar\Nafath\Laravel\Events\NafathVerificationRejected;
use MohamadZatar\Nafath\Laravel\Models\NafathTransaction;

/*
 * End-to-end TCC flow: start() records the transaction, then the callback route must
 * see both the echoed API key and a token signed by the configured key, for the same
 * person and service, before exactly one event fires.
 */

beforeEach(function (): void {
    config()->set('nafath.drivers.tcc', tccConfig());
    $this->http = (new FakeHttpClient)->queueJson(['transId' => 'tx-tcc', 'random' => '27']);
    $this->useHttpClient($this->http);
});

function startTcc(string $service = 'Login', string $id = '1000000001'): void
{
    app(Nafath::class)->start(new NafathRequest($id, $service, '198.51.100.7'), 'tcc', 'users', 42);
}

function tccCallback(array $claims, array $headers = ['Authorization' => 'apikey callback-test-key'], string $key = 'provider'): TestResponse
{
    $token = signedToken(array_merge(['transId' => 'tx-tcc', 'status' => 'COMPLETED', 'PersonId' => 1000000001, 'ServiceName' => 'Login'], $claims), $key);
    $server = [];
    foreach ($headers as $name => $value) {
        $server['HTTP_'.strtoupper(str_replace('-', '_', $name))] = $value;
    }

    return test()->call('POST', 'nafath/callback/tcc', [], [], [], $server + ['CONTENT_TYPE' => 'application/json'], json_encode(['response' => $token]));
}

it('records the transaction with a deadline from the service window', function (): void {
    startTcc();

    $row = NafathTransaction::query()->where('trans_id', 'tx-tcc')->firstOrFail();

    expect($row->service)->toBe('Login')
        ->and($row->status)->toBe('WAITING')
        ->and($row->getAttribute('subject_type'))->toBe('users')
        ->and((string) $row->getAttribute('subject_id'))->toBe('42')
        ->and(abs($row->expires_at->getTimestamp() - (time() + 60 + 15)))->toBeLessThan(5);
});

it('completes once and fires the completed event for a valid callback', function (): void {
    Event::fake([NafathVerificationCompleted::class]);
    startTcc();

    tccCallback([])->assertOk();
    tccCallback([])->assertOk();

    expect(NafathTransaction::query()->where('trans_id', 'tx-tcc')->value('status'))->toBe('COMPLETED');
    Event::assertDispatchedTimes(NafathVerificationCompleted::class, 1);
});

it('hands identity claims to the completed event for OpenBankAccount', function (): void {
    Event::fake([NafathVerificationCompleted::class]);
    startTcc('OpenBankAccount');

    tccCallback(['ServiceName' => 'OpenBankAccount', 'id' => 1000000001, 'full_name#en' => 'Given Family'])->assertOk();

    Event::assertDispatched(NafathVerificationCompleted::class, fn ($e) => $e->identity?->fullNameEn() === 'Given Family');
});

it('fires the rejected event when the user declines', function (): void {
    Event::fake([NafathVerificationRejected::class]);
    startTcc();

    tccCallback(['status' => 'REJECTED'])->assertOk();

    Event::assertDispatchedTimes(NafathVerificationRejected::class, 1);
});

it('rejects a callback without the API key', function (): void {
    Event::fake([NafathVerificationCompleted::class]);
    startTcc();

    tccCallback([], [])->assertStatus(401);
    tccCallback([], ['Authorization' => 'apikey wrong'])->assertStatus(401);

    expect(NafathTransaction::query()->where('trans_id', 'tx-tcc')->value('status'))->toBe('WAITING');
    Event::assertNotDispatched(NafathVerificationCompleted::class);
});

it('rejects a callback with a valid API key but a forged token', function (): void {
    Event::fake([NafathVerificationCompleted::class]);
    startTcc();

    tccCallback([], key: 'attacker')->assertStatus(401);

    Event::assertNotDispatched(NafathVerificationCompleted::class);
});

it('rejects a signed callback for a different person or service', function (): void {
    Event::fake([NafathVerificationCompleted::class]);
    startTcc();

    tccCallback(['PersonId' => 1000000009])->assertStatus(401);
    tccCallback(['ServiceName' => 'OpenBankAccount'])->assertStatus(401);

    Event::assertNotDispatched(NafathVerificationCompleted::class);
});

it('expires instead of completing when the callback arrives after the deadline', function (): void {
    Event::fake([NafathVerificationCompleted::class, NafathVerificationExpired::class]);
    startTcc();
    NafathTransaction::query()->where('trans_id', 'tx-tcc')->update(['expires_at' => now()->subSecond()]);

    tccCallback([])->assertOk();

    expect(NafathTransaction::query()->where('trans_id', 'tx-tcc')->value('status'))->toBe('EXPIRED');
    Event::assertNotDispatched(NafathVerificationCompleted::class);
    Event::assertDispatchedTimes(NafathVerificationExpired::class, 1);
});

it('returns 404 for a transaction this application never started', function (): void {
    tccCallback(['transId' => 'unknown'])->assertNotFound();
});

it('only accepts POST to enabled drivers', function (): void {
    startTcc();
    config()->set('nafath.routes.drivers', ['fake']);

    tccCallback([])->assertNotFound();
    $this->get('nafath/callback/tcc')->assertStatus(405);
});

it('excludes CSRF protection from the callback route', function (): void {
    $excluded = app('router')->getRoutes()->getByName('nafath.callback')->excludedMiddleware();

    expect($excluded)->toContain('Illuminate\\Foundation\\Http\\Middleware\\ValidateCsrfToken');
});
