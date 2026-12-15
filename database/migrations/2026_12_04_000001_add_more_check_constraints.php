<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;

/**
 * 04-12-2026 (user request "database level validation for all database"): CHECK constraints on the main tables, beside
 * the form / server validation. Same pattern as 2026_11_26_000007: MySQL 8.0.16+ / MariaDB 10.2+ only (SQLite, used by
 * the tests, cannot add a CHECK to an existing table); existing rows are counted first and a rule they break is skipped
 * and reported (never fails the deploy); a constraint that already exists is left alone, so it can be run again.
 * The value lists are the code's own (enums / model constants); checked against the local data on 04-12-2026.
 */
return new class extends Migration
{
    /** [table, constraint name, SQL condition] */
    private function checks(): array
    {
        $in = fn (string $c, array $v, bool $null = false) => ($null ? "(`$c` IS NULL OR " : '(')."`$c` IN ('".implode("','", $v)."'))";
        $lat = fn (string $c) => "(`$c` IS NULL OR `$c` BETWEEN -90 AND 90)";
        $lng = fn (string $c) => "(`$c` IS NULL OR `$c` BETWEEN -180 AND 180)";
        $place = fn () => $lat('latitude').' AND '.$lng('longitude');

        return [
            // masters
            ['schools', 'chk_schools_udise', "`udise_code` REGEXP '^[0-9]{11}$'"],
            ['schools', 'chk_schools_location', $place()],
            ['districts', 'chk_districts_location', $place()],
            ['blocks', 'chk_blocks_location', $place()],
            ['clusters', 'chk_clusters_location', $place()],
            // inspections
            ['inspections', 'chk_inspections_officer_level', $in('officer_level', ['state_admin', 'state', 'district', 'block', 'cluster'], true)],
            // ratings (derived data)
            ['inspection_ratings', 'chk_ratings_scores', '(`score_percent` IS NULL OR `score_percent` BETWEEN 0 AND 100) AND `obtained` >= 0 AND `applicable` >= 0 AND `obtained` <= `applicable` + 0.01'],
            ['rating_criteria', 'chk_rating_criteria', $in('kind', ['answer', 'metric']).' AND `weight` BETWEEN 0 AND 100'],
            // schedules (New Module 2)
            ['inspection_schedules', 'chk_schedules_status', $in('status', ['draft', 'submitted', 'rejected', 'published', 'completed', 'cancelled'])],
            ['inspection_schedules', 'chk_schedules_distance', '(`total_distance_km` IS NULL OR `total_distance_km` >= 0)'],
            ['inspection_schedule_items', 'chk_schedule_items_status', $in('status', ['planned', 'inspected', 'skipped'])],
            // Today's Schools
            ['daily_school_lists', 'chk_daily_lists_values', $in('status', ['pending', 'visited', 'skipped', 'carried']).' AND '.$in('source', ['auto', 'carried', 'manual'])
                .' AND '.$in('reason', ['not_inspected', 'low_rating', 'issue', 'less_visited', 'random', 'carried', 'carried_skipped', 'manual', 'repeat'], true)], // 'repeat': 14-12-2026 (2026_12_14_000001)
            ['daily_display_settings', 'chk_daily_settings', $in('selection', ['priority', 'random']).' AND `daily_limit` >= 1 AND (`low_rating_below` IS NULL OR `low_rating_below` BETWEEN 0 AND 100)'],
            // settings
            ['inspection_start_settings', 'chk_start_repeat_window', $in('repeat_window', ['month', 'week', 'day', 'none'])],
            ['school_display_settings', 'chk_display_radius', '(`radius_m` IS NULL OR `radius_m` BETWEEN 50 AND 5000)'],
            // notices, holidays, logs, imports
            ['notices', 'chk_notices_status', $in('status', ['published', 'withdrawn'])],
            ['holidays', 'chk_holidays_type', $in('type', ['gazetted', 'restricted', 'half'])],
            ['user_login_logs', 'chk_login_logs_status', $in('status', ['success', 'failed', 'locked', 'denied'])],
            ['import_batches', 'chk_import_batches_status', $in('status', ['checking', 'checked', 'check_failed', 'queued', 'importing', 'done', 'failed'])],
        ];
    }

    private function supported(): bool
    {
        return in_array(DB::getDriverName(), ['mysql', 'mariadb'], true);
    }

    public function up(): void
    {
        if (! $this->supported()) {
            return;
        }
        foreach ($this->checks() as [$table, $name, $sql]) {
            if (! \Illuminate\Support\Facades\Schema::hasTable($table) || $this->exists($table, $name)) {
                continue;
            }
            try {
                $bad = DB::table($table)->whereRaw("NOT ($sql)")->count();
            } catch (\Throwable $e) { // a column this database does not have
                $this->warn("CHECK $name skipped: ".$e->getMessage());

                continue;
            }
            if ($bad > 0) {
                $this->warn("CHECK $name skipped: $bad existing row(s) in $table break it ($sql). Correct them and run this migration again.");

                continue;
            }
            DB::statement("ALTER TABLE `$table` ADD CONSTRAINT `$name` CHECK ($sql)");
        }
    }

    public function down(): void
    {
        if (! $this->supported()) {
            return;
        }
        foreach ($this->checks() as [$table, $name]) {
            if (\Illuminate\Support\Facades\Schema::hasTable($table) && $this->exists($table, $name)) {
                DB::statement("ALTER TABLE `$table` DROP CONSTRAINT `$name`");
            }
        }
    }

    private function warn(string $msg): void
    {
        Log::warning($msg);
        fwrite(STDERR, "  ! $msg\n");
    }

    private function exists(string $table, string $name): bool
    {
        return DB::table('information_schema.TABLE_CONSTRAINTS')
            ->where('CONSTRAINT_SCHEMA', DB::getDatabaseName())->where('TABLE_NAME', $table)
            ->where('CONSTRAINT_NAME', $name)->where('CONSTRAINT_TYPE', 'CHECK')->exists();
    }
};
