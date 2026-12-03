<?php

declare(strict_types=1);

namespace MohamadZatar\Nafath\Laravel\Support;

use MohamadZatar\Nafath\Core\Dto\NafathIdentity;
use MohamadZatar\Nafath\Core\Enum\NafathStatus;
use MohamadZatar\Nafath\Laravel\Events\NafathVerificationCompleted;
use MohamadZatar\Nafath\Laravel\Events\NafathVerificationErrored;
use MohamadZatar\Nafath\Laravel\Events\NafathVerificationExpired;
use MohamadZatar\Nafath\Laravel\Events\NafathVerificationRejected;
use MohamadZatar\Nafath\Laravel\Models\NafathTransaction;

/**
 * Dispatches the event for a status change that the caller has already won atomically.
 */
final class TerminalEvents
{
    public static function dispatch(string $driver, string $transId, NafathStatus $status, ?NafathIdentity $identity = null): void
    {
        /** @var NafathTransaction|null $model */
        $model = NafathTransaction::query()->where('driver', $driver)->where('trans_id', $transId)->first();

        if ($model === null) {
            return;
        }

        match ($status) {
            NafathStatus::Completed => event(new NafathVerificationCompleted($model, $identity)),
            NafathStatus::Rejected => event(new NafathVerificationRejected($model)),
            NafathStatus::Expired => event(new NafathVerificationExpired($model)),
            NafathStatus::Error => event(new NafathVerificationErrored($model)),
            NafathStatus::Waiting => null,
        };
    }
}
