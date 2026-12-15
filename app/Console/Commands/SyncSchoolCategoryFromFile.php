<?php

namespace App\Console\Commands;

use App\Services\SchoolCategoryFromFile;
use Illuminate\Console\Command;
use RuntimeException;

/**
 * 14-12-2026 (round 29): School Master category from a UDISE list.
 *   php artisan schools:category-from-file --dry-run   (counts only)
 *   php artisan schools:category-from-file [file] --force
 */
class SyncSchoolCategoryFromFile extends Command
{
    protected $signature = 'schools:category-from-file {file=Documents/Assam_Schools_UDISE_Lat_Long.xlsx} {--dry-run : Show the counts, change nothing} {--force : Do not ask first}';

    protected $description = 'Update the School Master category from an Excel file (UDISE+ Code, School Category)';

    public function handle(SchoolCategoryFromFile $service): int
    {
        $file = $this->argument('file');
        $path = is_file($file) ? $file : base_path($file);
        try {
            $sum = $service->sync($path, true);
        } catch (RuntimeException $e) {
            $this->error($e->getMessage());

            return self::FAILURE;
        }
        $this->table(['Item', 'Count'], [
            ['Schools in the file', number_format($sum['rows'])],
            ['Found in the School Master', number_format($sum['matched'])],
            ['Category already the same', number_format($sum['unchanged'])],
            ['Category to change', number_format($sum['to_change'])],
            ['Not in the School Master (skipped)', number_format($sum['not_in_db'])],
            ['Unknown category (skipped)', number_format($sum['unknown'])],
        ]);
        foreach ($sum['by_category'] as $label => $n) {
            $this->line("  $label: $n");
        }
        if ($this->option('dry-run') || $sum['to_change'] === 0) {
            $this->line($this->option('dry-run') ? 'Dry run: nothing changed.' : 'Nothing to change.');

            return self::SUCCESS;
        }
        if (! $this->option('force') && ! $this->confirm("Change the category of {$sum['to_change']} schools?")) {
            return self::FAILURE;
        }
        $done = $service->sync($path);
        $this->info("Category changed for {$done['to_change']} schools.");

        return self::SUCCESS;
    }
}
