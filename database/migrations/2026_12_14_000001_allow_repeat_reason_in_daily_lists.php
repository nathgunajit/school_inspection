<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * 14-12-2026 (VSK round 22, user request "Today school list not auto generated"): the Today's Schools reason "repeat"
 * (10-12-2026: the next schools once every school of the day is done, DailySchoolListService::topUp(); since round 22 also
 * a list where no school qualified, addAuto()) was missing from the CHECK constraint chk_daily_lists_values
 * (2026_12_04_000001), so MySQL / MariaDB refused those rows and the lists stayed empty. The constraint is made again
 * with "repeat". MySQL / MariaDB only (SQLite has no such constraint); safe to run again.
 */
return new class extends Migration
{
    private const NAME = 'chk_daily_lists_values';

    private function sql(array $reasons): string
    {
        $in = fn (string $c, array $v, bool $null = false) => ($null ? "(`$c` IS NULL OR " : '(')."`$c` IN ('".implode("','", $v)."'))";

        return $in('status', ['pending', 'visited', 'skipped', 'carried']).' AND '.$in('source', ['auto', 'carried', 'manual'])
            .' AND '.$in('reason', $reasons, true);
    }

    private const REASONS = ['not_inspected', 'low_rating', 'issue', 'less_visited', 'random', 'carried', 'carried_skipped', 'manual'];

    public function up(): void
    {
        $this->replace([...self::REASONS, 'repeat']);
    }

    public function down(): void
    {
        $this->replace(self::REASONS);
    }

    private function replace(array $reasons): void
    {
        if (! in_array(DB::getDriverName(), ['mysql', 'mariadb'], true) || ! Schema::hasTable('daily_school_lists')) {
            return;
        }
        if ($this->exists()) {
            DB::statement('ALTER TABLE `daily_school_lists` DROP CONSTRAINT `'.self::NAME.'`');
        }
        $sql = $this->sql($reasons);
        if (DB::table('daily_school_lists')->whereRaw("NOT ($sql)")->exists()) {
            fwrite(STDERR, '  ! CHECK '.self::NAME." not added: existing rows break it ($sql).\n");

            return;
        }
        DB::statement('ALTER TABLE `daily_school_lists` ADD CONSTRAINT `'.self::NAME."` CHECK ($sql)");
    }

    private function exists(): bool
    {
        return DB::table('information_schema.TABLE_CONSTRAINTS')->where('CONSTRAINT_SCHEMA', DB::getDatabaseName())
            ->where('TABLE_NAME', 'daily_school_lists')->where('CONSTRAINT_NAME', self::NAME)->exists();
    }
};
