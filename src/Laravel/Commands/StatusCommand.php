<?php

declare(strict_types=1);

namespace MohamadZatar\Nafath\Laravel\Commands;

use Illuminate\Console\Command;
use MohamadZatar\Nafath\Core\Dto\StatusQuery;
use MohamadZatar\Nafath\Core\Enum\Capability;
use MohamadZatar\Nafath\Core\Nafath;
use MohamadZatar\Nafath\Core\Support\Cast;

final class StatusCommand extends Command
{
    protected $signature = 'nafath:status {transId} {--driver=}';

    protected $description = 'Show the status of a recorded Nafath transaction (and the provider status, if it can be polled)';

    public function handle(Nafath $nafath): int
    {
        $driverName = is_string($this->option('driver')) && $this->option('driver') !== ''
            ? $this->option('driver')
            : $nafath->manager()->defaultDriver();
        $transId = Cast::string($this->argument('transId'));

        $stored = $nafath->find($transId, $driverName);

        if ($stored === null) {
            $this->error('No recorded transaction with that transId for driver "'.$driverName.'".');

            return self::FAILURE;
        }

        $this->info('Recorded status: '.$stored->effectiveStatus()->value);

        $driver = $nafath->driver($driverName);
        if ($driver->supports(Capability::Polling)) {
            $fresh = $driver->status(new StatusQuery($transId, $stored->random, $stored->nationalId));
            $this->info('Provider status: '.$fresh->status->value);
        }

        return self::SUCCESS;
    }
}
