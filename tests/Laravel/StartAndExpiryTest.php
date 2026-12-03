<?php

declare(strict_types=1);

use Illuminate\Support\Facades\Event;
use MohamadZatar\Nafath\Core\Contracts\TransactionRepository;
use MohamadZatar\Nafath\Core\Dto\NafathRequest;
use MohamadZatar\Nafath\Core\Dto\NafathTransaction as TransactionDto;
use MohamadZatar\Nafath\Core\Enum\NafathStatus;
use MohamadZatar\Nafath\Core\Enum\ProviderError;
use MohamadZatar\Nafath\Core\Exception\NafathException;
use MohamadZatar\Nafath\Core\Exception\ProviderException;
use MohamadZatar\Nafath\Core\Nafath;
use MohamadZatar\Nafath\Laravel\Events\NafathVerificationExpired;
use MohamadZatar\Nafath\Laravel\Facades\Nafath as NafathFacade;
use MohamadZatar\Nafath\Laravel\Models\NafathTransaction;

it('starts, records and finds a transaction through the facade', function (): void {
    $tx = NafathFacade::start(new NafathRequest('1000000001', 'Login'), subjectType: 'users', subjectId: 7);

    $stored = NafathFacade::find($tx->transId);

    expect($stored)->not->toBeNull()
        ->and($stored->status)->toBe(NafathStatus::Waiting)
        ->and($stored->service)->toBe('Login')
        ->and($stored->subjectId)->toBe('7')
        ->and($tx->expiresAt)->not->toBeNull();
});

it('records nothing when the provider refuses', function (): void {
    app(Nafath::class)->driver('fake')->willRefuseRequests(ProviderError::ActiveTransaction);

    expect(fn () => NafathFacade::start('1000000001'))->toThrow(ProviderException::class)
        ->and(NafathTransaction::query()->count())->toBe(0);
});

it('refuses to record the same transaction twice', function (): void {
    $repo = app(TransactionRepository::class);
    $tx = new TransactionDto('tx-dup', '11', NafathStatus::Waiting);
    $repo->create('fake', $tx, '1000000001');

    expect(fn () => $repo->create('fake', $tx, '1000000001'))->toThrow(NafathException::class);
});

it('expires overdue transactions once and fires the expired event once', function (): void {
    Event::fake([NafathVerificationExpired::class]);
    $overdue = NafathFacade::start('1000000001');
    $live = NafathFacade::start('1000000002');
    NafathTransaction::query()->where('trans_id', $overdue->transId)->update(['expires_at' => now()->subMinute()]);

    $this->artisan('nafath:expire')->assertSuccessful();
    $this->artisan('nafath:expire')->assertSuccessful();

    expect(NafathTransaction::query()->where('trans_id', $overdue->transId)->value('status'))->toBe('EXPIRED')
        ->and(NafathTransaction::query()->where('trans_id', $live->transId)->value('status'))->toBe('WAITING');
    Event::assertDispatchedTimes(NafathVerificationExpired::class, 1);
});

it('shows an overdue transaction as expired before the sweep runs', function (): void {
    $tx = NafathFacade::start('1000000001');
    NafathTransaction::query()->where('trans_id', $tx->transId)->update(['expires_at' => now()->subSecond()]);

    expect(NafathFacade::find($tx->transId)?->effectiveStatus())->toBe(NafathStatus::Expired);
});
