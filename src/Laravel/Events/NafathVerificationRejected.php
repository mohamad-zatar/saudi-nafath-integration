<?php

declare(strict_types=1);

namespace MohamadZatar\Nafath\Laravel\Events;

use Illuminate\Foundation\Events\Dispatchable;
use Illuminate\Queue\SerializesModels;
use MohamadZatar\Nafath\Core\Dto\NafathIdentity;
use MohamadZatar\Nafath\Laravel\Models\NafathTransaction;

/**
 * Dispatched when a transaction is confirmed REJECTED by the user.
 */
final class NafathVerificationRejected
{
    use Dispatchable;
    use SerializesModels;

    public function __construct(
        public readonly NafathTransaction $transaction,
        public readonly ?NafathIdentity $identity = null,
    ) {}
}
