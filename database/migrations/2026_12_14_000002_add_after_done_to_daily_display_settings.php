<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * 14-12-2026 (round 23, user request "Today's School List: once completed, Stop or Continue option"): what happens when
 * every school on an officer's list is done. continue (default, the behaviour since 10-12-2026) = the next schools are
 * added (DailySchoolListService::topUp()); stop = the list ends for the day. CHECK on MySQL / MariaDB only.
 */
return new class extends Migration
{
    private const CHECK = 'chk_daily_settings_after_done';

    public function up(): void
    {
        if (! Schema::hasColumn('daily_display_settings', 'after_done')) {
            Schema::table('daily_display_settings', function (Blueprint $t) {
                $t->string('after_done', 10)->default('continue')->after('carry_forward');
            });
        }
        if (in_array(DB::getDriverName(), ['mysql', 'mariadb'], true) && ! $this->exists()) {
            DB::statement('ALTER TABLE `daily_display_settings` ADD CONSTRAINT `'.self::CHECK."` CHECK (`after_done` IN ('stop','continue'))");
        }
    }

    public function down(): void
    {
        if (in_array(DB::getDriverName(), ['mysql', 'mariadb'], true) && $this->exists()) {
            DB::statement('ALTER TABLE `daily_display_settings` DROP CONSTRAINT `'.self::CHECK.'`');
        }
        if (Schema::hasColumn('daily_display_settings', 'after_done')) {
            Schema::table('daily_display_settings', fn (Blueprint $t) => $t->dropColumn('after_done'));
        }
    }

    private function exists(): bool
    {
        return DB::table('information_schema.TABLE_CONSTRAINTS')->where('CONSTRAINT_SCHEMA', DB::getDatabaseName())
            ->where('TABLE_NAME', 'daily_display_settings')->where('CONSTRAINT_NAME', self::CHECK)->exists();
    }
};
