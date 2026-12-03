<?php

declare(strict_types=1);

namespace MohamadZatar\Nafath\Laravel\Commands;

use Illuminate\Console\Command;
use MohamadZatar\Nafath\Core\Exception\UnsupportedCapabilityException;
use MohamadZatar\Nafath\Core\Nafath;
use MohamadZatar\Nafath\Core\Support\Cast;

final class AwaitCommand extends Command
{
    protected $signature = 'nafath:await {transId} {--driver=}';

    protected $description = 'Poll a recorded Nafath transaction until it reaches a final status';

    public function handle(Nafath $nafath): int
    {
        $driverName = is_string($this->option('driver')) && $this->option('driver') !== ''
            ? $this->option('driver')
            : $nafath->manager()->defaultDriver();
        $transId = Cast::string($this->argument('transId'));
        $stored = $nafath->find($transId, $driverName);

        try {
            $tx = $nafath->await($transId, $stored?->random, $stored?->nationalId, $driverName);
        } catch (UnsupportedCapabilityException $e) {
            $this->error($e->getMessage().' This provider reports outcomes by callback only.');

            return self::FAILURE;
        }

        $this->info('Final status: '.$tx->status->value);

        return $tx->status->isTerminal() ? self::SUCCESS : self::FAILURE;
    }
}
