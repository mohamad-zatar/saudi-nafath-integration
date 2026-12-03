<?php

declare(strict_types=1);

namespace MohamadZatar\Nafath\Laravel\Jobs;

use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Queue\SerializesModels;
use MohamadZatar\Nafath\Core\Contracts\TransactionRepository;
use MohamadZatar\Nafath\Core\Dto\StatusQuery;
use MohamadZatar\Nafath\Core\Enum\Capability;
use MohamadZatar\Nafath\Core\Enum\NafathStatus;
use MohamadZatar\Nafath\Core\Nafath;
use MohamadZatar\Nafath\Laravel\Support\TerminalEvents;

/**
 * Retries confirming a callback's outcome when the provider's status endpoint was
 * unreachable at delivery time. No event fires until the provider is actually reached;
 * a transaction that passes its deadline meanwhile is left to the expiry sweep.
 */
final class ConfirmNafathCallback implements ShouldQueue
{
    use Dispatchable;
    use InteractsWithQueue;
    use Queueable;
    use SerializesModels;

    public int $tries = 5;

    public function __construct(
        public readonly string $driver,
        public readonly string $transId,
    ) {}

    public function backoff(): int
    {
        return 15;
    }

    public function handle(Nafath $nafath, TransactionRepository $repository): void
    {
        $driver = $nafath->driver($this->driver);
        $stored = $repository->find($this->driver, $this->transId);

        if ($stored === null || $stored->status->isTerminal() || $stored->isExpired() || ! $driver->supports(Capability::Polling)) {
            return;
        }

        $status = $driver->status(new StatusQuery($this->transId, $stored->random, $stored->nationalId))->status;

        if ($status === NafathStatus::Waiting) {
            $this->release($this->backoff());

            return;
        }

        if ($repository->transitionIfNotTerminal($this->driver, $this->transId, $status)) {
            TerminalEvents::dispatch($this->driver, $this->transId, $status);
        }
    }
}
