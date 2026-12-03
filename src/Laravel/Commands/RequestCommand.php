<?php

declare(strict_types=1);

namespace MohamadZatar\Nafath\Laravel\Commands;

use Illuminate\Console\Command;
use MohamadZatar\Nafath\Core\Dto\NafathRequest;
use MohamadZatar\Nafath\Core\Exception\NafathException;
use MohamadZatar\Nafath\Core\Nafath;
use MohamadZatar\Nafath\Core\Support\Cast;

final class RequestCommand extends Command
{
    protected $signature = 'nafath:request
        {nationalId : The national ID or iqama number}
        {--service=Login : The provider service name (case-sensitive)}
        {--driver= : Use a driver other than the default}';

    protected $description = 'Start and record a Nafath verification (sends a real prompt to the phone)';

    public function handle(Nafath $nafath): int
    {
        $driver = is_string($this->option('driver')) && $this->option('driver') !== '' ? $this->option('driver') : null;

        try {
            $tx = $nafath->start(
                new NafathRequest(Cast::string($this->argument('nationalId')), Cast::string($this->option('service'), 'Login')),
                $driver,
            );
        } catch (NafathException $e) {
            $this->error($e->getMessage());

            return self::FAILURE;
        }

        $this->info(sprintf('Transaction started. transId=%s random=%s', $tx->transId, $tx->random ?? '-'));

        if ($tx->expiresAt !== null) {
            $this->line('Expires at '.$tx->expiresAt->format(\DateTimeInterface::ATOM));
        }

        $this->line('Ask the user to pick this number in the Nafath app.');

        return self::SUCCESS;
    }
}
