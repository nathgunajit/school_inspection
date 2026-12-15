<?php

namespace App\Console\Commands;

use App\Services\InfraSchoolStatus;
use Illuminate\Console\Command;

/**
 * 14-12-2026 (round 28): School Master status from the Infrastructure Survey.
 *   php artisan schools:status-from-infra --dry-run   (counts only)
 *   php artisan schools:status-from-infra --force     (no question)
 * Schools in infra_surveys are active, KGBV / Residential schools inactive (round 28b), the rest closed.
 */
class SyncSchoolStatusFromInfra extends Command
{
    protected $signature = 'schools:status-from-infra {--dry-run : Show the counts, change nothing} {--force : Do not ask first}';

    protected $description = 'Schools in the Infrastructure Survey active, KGBV / Residential inactive, the rest closed';

    public function handle(InfraSchoolStatus $status): int
    {
        $sum = $status->sync(true);
        $this->table(['Item', 'Count'], [
            ['Schools in the survey (active)', number_format($sum['survey'])],
            ['Schools to make active', number_format($sum['to_active'])],
            ['KGBV / Residential schools to make inactive', number_format($sum['to_inactive'])],
            ['Schools to close', number_format($sum['to_closed'])],
        ]);
        $changes = $sum['to_active'] + $sum['to_inactive'] + $sum['to_closed'];
        if ($this->option('dry-run') || $changes === 0) {
            $this->line($this->option('dry-run') ? 'Dry run: nothing changed.' : 'Nothing to change.');

            return self::SUCCESS;
        }
        if (! $this->option('force') && ! $this->confirm("Change the status of $changes schools?")) {
            return self::FAILURE;
        }
        $done = $status->sync();
        $this->info("Active {$done['to_active']}, inactive {$done['to_inactive']}, closed {$done['to_closed']} schools changed.");

        return self::SUCCESS;
    }
}
