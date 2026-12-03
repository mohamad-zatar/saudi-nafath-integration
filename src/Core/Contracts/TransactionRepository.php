<?php

declare(strict_types=1);

namespace MohamadZatar\Nafath\Core\Contracts;

use MohamadZatar\Nafath\Core\Dto\NafathTransaction;
use MohamadZatar\Nafath\Core\Dto\StoredTransaction;
use MohamadZatar\Nafath\Core\Enum\NafathStatus;
use MohamadZatar\Nafath\Core\Exception\NafathException;

/**
 * Persistence for Nafath transactions.
 *
 * The Laravel bridge ships an Eloquent implementation; other hosts provide their own.
 * Implementations store a keyed hash of the national ID (always) and may store the ID
 * itself encrypted (only when it is needed to query status).
 */
interface TransactionRepository
{
    /**
     * Record a newly started transaction. Must fail if the transaction already exists.
     *
     * @throws NafathException when a transaction with the same driver and transId exists.
     */
    public function create(
        string $driver,
        NafathTransaction $tx,
        string $nationalId,
        ?string $subjectType = null,
        ?string $subjectId = null,
    ): StoredTransaction;

    public function find(string $driver, string $transId): ?StoredTransaction;

    /**
     * Atomically move a transaction to a new status only if it is not already terminal.
     * Returns true when exactly one row changed, so callers can fire side effects once.
     */
    public function transitionIfNotTerminal(string $driver, string $transId, NafathStatus $to): bool;

    /**
     * Whether $nationalId is the ID the stored transaction was started for (constant time).
     */
    public function nationalIdMatches(StoredTransaction $tx, string $nationalId): bool;

    /**
     * Non-terminal transactions whose deadline has passed, oldest first.
     *
     * @return list<StoredTransaction>
     */
    public function overdue(\DateTimeImmutable $now, int $limit = 500): array;
}
