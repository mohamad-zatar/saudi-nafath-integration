<?php

declare(strict_types=1);

use MohamadZatar\Nafath\Core\Contracts\TransactionRepository;
use MohamadZatar\Nafath\Core\Dto\NafathTransaction;
use MohamadZatar\Nafath\Core\Enum\NafathStatus;
use MohamadZatar\Nafath\Laravel\Models\NafathTransaction as Model;
use MohamadZatar\Nafath\Laravel\Repositories\EloquentTransactionRepository;

beforeEach(function (): void {
    $this->repo = $this->app->make(TransactionRepository::class);
});

function storeWaiting(TransactionRepository $repo, string $transId = 'tx-1', array $raw = []): void
{
    $repo->create('fake', new NafathTransaction($transId, '27', NafathStatus::Waiting, null, $raw, 'Login'), '1000000001');
}

it('stores and reads back a transaction with a decrypted national id', function (): void {
    storeWaiting($this->repo);

    $stored = $this->repo->find('fake', 'tx-1');

    expect($stored)->not->toBeNull()
        ->and($stored->random)->toBe('27')
        ->and($stored->service)->toBe('Login')
        ->and($stored->nationalId)->toBe('1000000001')
        ->and($stored->status)->toBe(NafathStatus::Waiting);
});

it('never persists the national id in plaintext', function (): void {
    storeWaiting($this->repo);

    $row = Model::query()->where('trans_id', 'tx-1')->firstOrFail();

    expect($row->getRawOriginal('national_id_encrypted'))->not->toContain('1000000001')
        ->and($row->getRawOriginal('national_id_hash'))->not->toContain('1000000001')
        ->and($row->toArray())->not->toHaveKeys(['national_id_encrypted', 'national_id_hash', 'random', 'raw_response']);
});

it('keeps only the hash when retain_national_id is off, and still binds callbacks', function (): void {
    $repo = new EloquentTransactionRepository(['retain_national_id' => false, 'hash_key' => 'k']);
    $repo->create('fake', new NafathTransaction('tx-h', '1', NafathStatus::Waiting), '1000000001');

    $stored = $repo->find('fake', 'tx-h');

    expect($stored->nationalId)->toBeNull()
        ->and($repo->nationalIdMatches($stored, '1000000001'))->toBeTrue()
        ->and($repo->nationalIdMatches($stored, '1000000002'))->toBeFalse();
});

it('transitions to terminal exactly once', function (): void {
    storeWaiting($this->repo);

    expect($this->repo->transitionIfNotTerminal('fake', 'tx-1', NafathStatus::Completed))->toBeTrue()
        ->and($this->repo->transitionIfNotTerminal('fake', 'tx-1', NafathStatus::Rejected))->toBeFalse()
        ->and($this->repo->find('fake', 'tx-1')->status)->toBe(NafathStatus::Completed);
});

it('redacts identity fields from the stored raw payload', function (): void {
    storeWaiting($this->repo, 'tx-2', ['idNumber' => '1000000001', 'status' => 'WAITING']);

    $raw = Model::query()->where('trans_id', 'tx-2')->firstOrFail()->getAttribute('raw_response');

    expect($raw['idNumber'])->toBe('[REDACTED]')->and($raw['status'])->toBe('WAITING');
});
