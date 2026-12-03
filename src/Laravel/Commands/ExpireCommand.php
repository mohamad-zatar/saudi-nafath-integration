<?php

declare(strict_types=1);

namespace MohamadZatar\Nafath\Laravel\Commands;

use Illuminate\Console\Command;
use MohamadZatar\Nafath\Core\Enum\NafathStatus;
use MohamadZatar\Nafath\Core\Nafath;
use MohamadZatar\Nafath\Core\Support\Cast;
use MohamadZatar\Nafath\Laravel\Support\TerminalEvents;

/**
 * Expires waiting transactions whose deadline has passed and fires
 * NafathVerificationExpired for each. Scheduled every minute by default, because some
 * providers send nothing when a request times out or the wrong number is picked.
 */
final class ExpireCommand extends Command
{
    protected $signature = 'nafath:expire {--limit=500 : Maximum transactions to expire in one run}';

    protected $description = 'Expire overdue Nafath transactions';

    public function handle(Nafath $nafath): int
    {
        $expired = $nafath->expireOverdue(max(1, Cast::int($this->option('limit'), 500)));

        foreach ($expired as $tx) {
            TerminalEvents::dispatch($tx->driver, $tx->transId, NafathStatus::Expired);
        }

        $this->info(sprintf('Expired %d transaction(s).', count($expired)));

        return self::SUCCESS;
    }
}
