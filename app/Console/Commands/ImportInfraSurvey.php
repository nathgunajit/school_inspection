<?php

namespace App\Console\Commands;

use App\Services\InfraSurveyImporter;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;

/**
 * 08-12-2026: imports the districts' Infrastructure Survey Excel into infra_surveys (14-12-2026, round 31: no photo links).
 *   php -d memory_limit=1024M artisan infra:import                 (default file in Documents/)
 *   php artisan infra:import path/to/file.xlsx --fresh --force     (empty the table first)
 * Re-runnable: schools are matched by UDISE and updated.
 */
class ImportInfraSurvey extends Command
{
    // 14-12-2026 (round 26): the final file (with LAC); the 08-12-2026 file was 'Documents/43686 Nos Schools Data from District of Infrastructure Survey.xlsx'
    public const DEFAULT_FILE = 'Documents/Final_Survey_of_Infrastructre_of_Schools_Under_Samagra_Shiksha_and_PMSHRI_Scheme_with_LAC.xlsx';

    protected $signature = 'infra:import {file? : The .xlsx file (default: '.self::DEFAULT_FILE.')}
                            {--fresh : Empty infra_surveys first}
                            {--force : Do not ask before --fresh}';

    protected $description = 'Import the districts\' Infrastructure Survey (schools) from Excel';

    public function handle(InfraSurveyImporter $importer): int
    {
        $file = $this->argument('file') ?: base_path(self::DEFAULT_FILE);
        if (! is_file($file)) {
            $this->error("File not found: $file");

            return self::FAILURE;
        }
        if ($this->option('fresh')) {
            if (! $this->option('force') && ! $this->confirm('Delete every Infrastructure Survey row first?')) {
                return self::FAILURE;
            }
            DB::table('infra_surveys')->delete();
            $this->line('Infrastructure Survey table emptied.');
        }

        @set_time_limit(0);
        $this->info('Reading '.basename($file).' …');
        $started = microtime(true);
        try {
            $sum = $importer->import($file, function (array $s) {
                $this->output->write("\r  ".number_format($s['saved']).' schools …');
            });
        } catch (\RuntimeException $e) {
            $this->newLine();
            $this->error($e->getMessage());

            return self::FAILURE;
        }
        $this->newLine();
        $this->table(['Item', 'Count'], [
            ['Data rows read', number_format($sum['rows'])],
            ['Schools saved (new / updated)', number_format($sum['saved']).' ('.number_format($sum['added']).' / '.number_format($sum['updated']).')'],
            ['Matched to the School Master', number_format($sum['matched'])],
            ['Not in the School Master', number_format($sum['unmatched'])],
            ['Area names differing from the master (district / block / cluster)', implode(' / ', array_map('number_format', $sum['area_differs']))],
            ['Upper class read (of rows)', number_format($sum['upper_class']).' of '.number_format($sum['rows'])],
            ['Blank rows skipped', number_format($sum['skipped'])],
        ]);
        if ($sum['unread']) {
            $this->warn('Cells not understood (saved empty): '.collect($sum['unread'])->map(fn ($n, $f) => "$f $n")->implode(', '));
        }
        $this->info(sprintf('Done in %.0f s.', microtime(true) - $started));

        return self::SUCCESS;
    }
}
