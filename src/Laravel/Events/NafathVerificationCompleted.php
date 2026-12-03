<?php

declare(strict_types=1);

namespace MohamadZatar\Nafath\Laravel\Events;

use Illuminate\Foundation\Events\Dispatchable;
use Illuminate\Queue\SerializesModels;
use MohamadZatar\Nafath\Core\Dto\NafathIdentity;
use MohamadZatar\Nafath\Laravel\Models\NafathTransaction;

/**
 * Dispatched exactly once when a transaction is confirmed COMPLETED.
 *
 * This is the only event that proves the person approved the request in the Nafath
 * app: it fires after authentication, binding and the atomic status change. Link the
 * identity or open a session here. $identity is set when the provider returned
 * identity claims with the outcome (e.g. TCC's OpenBankAccount).
 *
 * Handle $identity in a synchronous listener: a queued listener serializes it into
 * your queue storage.
 */
final class NafathVerificationCompleted
{
    use Dispatchable;
    use SerializesModels;

    public function __construct(
        public readonly NafathTransaction $transaction,
        public readonly ?NafathIdentity $identity = null,
    ) {}
}
