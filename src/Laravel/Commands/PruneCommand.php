<?php

declare(strict_types=1);

namespace MohamadZatar\Nafath\Laravel\Commands;

use Carbon\CarbonImmutable;
use Illuminate\Console\Command;
use MohamadZatar\Nafath\Core\Enum\NafathStatus;
use MohamadZatar\Nafath\Core\Support\Cast;
use MohamadZatar\Nafath\Laravel\Models\NafathTransaction;

final class PruneCommand extends Command
{
    protected $signature = 'nafath:prune {--subject-type=} {--subject-id=}';

    protected $description = 'Prune old Nafath transactions and support PDPL erasure requests';

    public function handle(): int
    {
        $type = $this->option('subject-type');
        $id = $this->option('subject-id');

        if (($type === null) !== ($id === null)) {
            $this->error('Pass both --subject-type and --subject-id to erase a subject\'s transactions.');

            return self::FAILURE;
        }

        // PDPL erasure: forget everything for one subject.
        if ($type !== null && $id !== null) {
            $deleted = Cast::int(NafathTransaction::query()
                ->where('subject_type', Cast::string($this->option('subject-type')))
                ->where('subject_id', Cast::string($this->option('subject-id')))
                ->delete());

            $this->info("Erased {$deleted} transaction(s) for the given subject.");

            return self::SUCCESS;
        }

        $rawTtlDays = Cast::int(config('nafath.storage.raw_response_ttl_days', 7), 7);
        $pruneDays = Cast::int(config('nafath.storage.prune_after_days', 30), 30);

        $terminal = NafathStatus::terminalValues();

        // Strip the raw payload from settled transactions first.
        $scrubbed = Cast::int(NafathTransaction::query()
            ->whereIn('status', $terminal)
            ->whereNotNull('raw_response')
            ->where('completed_at', '<', CarbonImmutable::now('UTC')->subDays($rawTtlDays))
            ->update(['raw_response' => null]));

        // Then delete audit rows past the retention window.
        $cutoff = CarbonImmutable::now('UTC')->subDays($pruneDays);
        $deleted = Cast::int(NafathTransaction::query()
            ->where(function ($query) use ($cutoff): void {
                $query->where('completed_at', '<', $cutoff)
                    ->orWhere(function ($q) use ($cutoff): void {
                        $q->whereNull('completed_at')->where('created_at', '<', $cutoff);
                    });
            })
            ->delete());

        $this->info("Scrubbed raw payloads from {$scrubbed} transaction(s); deleted {$deleted} expired record(s).");

        return self::SUCCESS;
    }
}
