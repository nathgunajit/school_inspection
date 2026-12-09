<?php

namespace App\Console\Commands;

use App\Services\InfraSurveyImporter;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;

/**
 * 08-12-2026: imports the districts' Infrastructure Survey Excel into infra_surveys / infra_survey_photos.
 *   php -d memory_limit=1024M artisan infra:import                 (default file in Documents/)
 *   php artisan infra:import path/to/file.xlsx --fresh --force     (empty both tables first)
 * Re-runnable: schools are matched by UDISE and updated; their photo links are replaced.
 */
class ImportInfraSurvey extends Command
{
    public const DEFAULT_FILE = 'Documents/43686 Nos Schools Data from District of Infrastructure Survey.xlsx';

    protected $signature = 'infra:import {file? : The .xlsx file (default: '.self::DEFAULT_FILE.')}
                            {--fresh : Empty infra_surveys and infra_survey_photos first}
                            {--force : Do not ask before --fresh}';

    protected $description = 'Import the districts\' Infrastructure Survey (schools + photo links) from Excel';

    public function handle(InfraSurveyImporter $importer): int
    {
        $file = $this->argument('file') ?: base_path(self::DEFAULT_FILE);
        if (! is_file($file)) {
            $this->error("File not found: $file");

            return self::FAILURE;
        }
        if ($this->option('fresh')) {
            if (! $this->option('force') && ! $this->confirm('Delete every Infrastructure Survey row and photo link first?')) {
                return self::FAILURE;
            }
            DB::transaction(function () {
                DB::table('infra_survey_photos')->delete();
                DB::table('infra_surveys')->delete();
            });
            $this->line('Infrastructure Survey tables emptied.');
        }

        @set_time_limit(0);
        $this->info('Reading '.basename($file).' …');
        $started = microtime(true);
        try {
            $sum = $importer->import($file, function (array $s) {
                $this->output->write("\r  ".number_format($s['saved']).' schools, '.number_format($s['photos']).' photo links …');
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
            ['Photo links', number_format($sum['photos'])],
            ['Blank rows skipped', number_format($sum['skipped'])],
        ]);
        if ($sum['unread']) {
            $this->warn('Cells not understood (saved empty): '.collect($sum['unread'])->map(fn ($n, $f) => "$f $n")->implode(', '));
        }
        $this->info(sprintf('Done in %.0f s.', microtime(true) - $started));

        return self::SUCCESS;
    }
}
