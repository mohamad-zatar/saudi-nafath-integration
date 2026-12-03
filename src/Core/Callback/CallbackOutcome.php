<?php

declare(strict_types=1);

namespace MohamadZatar\Nafath\Core\Callback;

use MohamadZatar\Nafath\Core\Dto\NafathIdentity;
use MohamadZatar\Nafath\Core\Dto\StoredTransaction;
use MohamadZatar\Nafath\Core\Enum\NafathStatus;

/**
 * What processing a callback did.
 *
 * $transitionedTo is set only for the single caller that moved the transaction into a
 * new terminal status; fire your side effects (log the user in, mark them verified) on
 * it and nothing else. $deferred means the provider could not be reached to confirm
 * the outcome and confirmation must be retried later.
 */
final class CallbackOutcome
{
    public function __construct(
        public readonly string $transId,
        public readonly string $ackBody,
        public readonly StoredTransaction $transaction,
        public readonly ?NafathStatus $transitionedTo = null,
        public readonly ?NafathIdentity $identity = null,
        public readonly bool $deferred = false,
    ) {}
}
