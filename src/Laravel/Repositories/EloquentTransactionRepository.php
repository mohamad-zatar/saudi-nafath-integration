<?php

declare(strict_types=1);

namespace MohamadZatar\Nafath\Laravel\Repositories;

use Carbon\CarbonImmutable;
use DateTimeImmutable;
use Illuminate\Database\QueryException;
use Illuminate\Support\Str;
use MohamadZatar\Nafath\Core\Contracts\TransactionRepository;
use MohamadZatar\Nafath\Core\Dto\NafathTransaction as NafathTransactionDto;
use MohamadZatar\Nafath\Core\Dto\StoredTransaction;
use MohamadZatar\Nafath\Core\Enum\NafathStatus;
use MohamadZatar\Nafath\Core\Exception\NafathException;
use MohamadZatar\Nafath\Core\Support\Cast;
use MohamadZatar\Nafath\Core\Support\Redactor;
use MohamadZatar\Nafath\Laravel\Models\NafathTransaction;

/**
 * Eloquent-backed transaction storage.
 *
 * Stores a keyed HMAC of the national ID (always, for binding callbacks to the person)
 * and, only when retain_national_id is true, the ID itself encrypted (for providers
 * whose status endpoint needs it). The provider payload is redacted before storage.
 */
final class EloquentTransactionRepository implements TransactionRepository
{
    /**
     * @param  array<string, mixed>  $config  the resolved nafath.storage config
     */
    public function __construct(private readonly array $config) {}

    public function create(
        string $driver,
        NafathTransactionDto $tx,
        string $nationalId,
        ?string $subjectType = null,
        ?string $subjectId = null,
    ): StoredTransaction {
        $now = CarbonImmutable::now('UTC');
        $expiresAt = $tx->expiresAt !== null ? CarbonImmutable::instance(\DateTime::createFromInterface($tx->expiresAt)) : null;
        $retain = (bool) ($this->config['retain_national_id'] ?? true);

        /** @var list<string> $redactKeys */
        $redactKeys = (array) ($this->config['redact'] ?? []);

        try {
            NafathTransaction::query()->create([
                'uuid' => (string) Str::uuid(),
                'driver' => $driver,
                'trans_id' => $tx->transId,
                'service' => $tx->service,
                'random' => $tx->random,
                'national_id_hash' => $this->hash($nationalId),
                'national_id_encrypted' => $retain ? $nationalId : null,
                'hash_version' => Cast::int($this->config['hash_version'] ?? 1, 1),
                'status' => $tx->status->value,
                'subject_type' => $subjectType,
                'subject_id' => $subjectId,
                'requested_at' => $now,
                'expires_at' => $expiresAt,
                'raw_response' => Redactor::redact($tx->raw, $redactKeys),
            ]);
        } catch (QueryException $e) {
            $state = $e->errorInfo[0] ?? null;

            if (! is_scalar($state) || ! in_array((string) $state, ['23000', '23505'], true)) {
                throw $e;
            }

            throw new NafathException(sprintf('A Nafath transaction "%s" for driver "%s" is already recorded.', $tx->transId, $driver), 0, $e);
        }

        return $this->find($driver, $tx->transId)
            ?? throw new NafathException('The Nafath transaction could not be read back after it was recorded.');
    }

    public function find(string $driver, string $transId): ?StoredTransaction
    {
        /** @var NafathTransaction|null $model */
        $model = NafathTransaction::query()->where('driver', $driver)->where('trans_id', $transId)->first();

        return $model === null ? null : $this->toStored($model);
    }

    public function transitionIfNotTerminal(string $driver, string $transId, NafathStatus $to): bool
    {
        $now = CarbonImmutable::now('UTC');

        $affected = NafathTransaction::query()
            ->where('driver', $driver)
            ->where('trans_id', $transId)
            ->whereNotIn('status', NafathStatus::terminalValues())
            ->update([
                'status' => $to->value,
                'completed_at' => $to->isTerminal() ? $now : null,
                'updated_at' => $now,
            ]);

        return $affected === 1;
    }

    public function nationalIdMatches(StoredTransaction $tx, string $nationalId): bool
    {
        return $tx->nationalIdHash !== null && hash_equals($tx->nationalIdHash, $this->hash($nationalId));
    }

    public function overdue(DateTimeImmutable $now, int $limit = 500): array
    {
        $models = NafathTransaction::query()
            ->whereNotIn('status', NafathStatus::terminalValues())
            ->whereNotNull('expires_at')
            ->where('expires_at', '<=', CarbonImmutable::instance(\DateTime::createFromInterface($now)))
            ->orderBy('expires_at')
            ->limit(max(1, $limit))
            ->get();

        $stored = [];
        foreach ($models as $model) {
            /** @var NafathTransaction $model */
            $stored[] = $this->toStored($model);
        }

        return $stored;
    }

    private function toStored(NafathTransaction $model): StoredTransaction
    {
        $expiresAt = $model->getAttribute('expires_at');
        $nationalId = $model->getAttribute('national_id_encrypted');
        $subjectId = $model->getAttribute('subject_id');

        /** @var array<string, mixed> $raw */
        $raw = (array) ($model->getAttribute('raw_response') ?? []);

        return new StoredTransaction(
            driver: $model->driver,
            transId: $model->trans_id,
            random: $model->random,
            status: NafathStatus::from($model->status),
            nationalId: is_string($nationalId) && $nationalId !== '' ? $nationalId : null,
            expiresAt: $expiresAt instanceof \DateTimeInterface ? DateTimeImmutable::createFromInterface($expiresAt) : null,
            raw: $raw,
            service: $model->service,
            nationalIdHash: Cast::nullableString($model->getAttribute('national_id_hash')),
            subjectType: Cast::nullableString($model->getAttribute('subject_type')),
            subjectId: is_scalar($subjectId) ? (string) $subjectId : null,
        );
    }

    private function hash(string $nationalId): string
    {
        $key = $this->config['hash_key'] ?? null;

        if (! is_string($key) || $key === '') {
            $key = Cast::string(config('app.key'));
        }

        return hash_hmac('sha256', $nationalId, $key);
    }
}
