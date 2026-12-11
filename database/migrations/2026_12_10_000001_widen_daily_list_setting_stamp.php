<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * 10-12-2026 (fix: Today's Schools not refreshed for CRCCs): a list made ahead (next-day notice) is stamped
 * listStamp().':pre' (45 characters) so the officer's first view that day refreshes it. The column was varchar(40)
 * and the row is written with INSERT IGNORE, so MySQL cut the stamp silently and ':pre' was lost: the list stayed as
 * made the evening before. Widen the column (DailySchoolListService::STAMP_MAX) and mark the lists made ahead for
 * today and later again, so they are brought up to date on the next view.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('daily_school_list_days', function (Blueprint $table) {
            $table->string('setting_stamp', 64)->nullable()->change();
        });

        $today = now()->toDateString();
        DB::table('daily_school_list_days')->where('list_date', '>=', $today)->whereNull('locked_at')->whereNotNull('setting_stamp')
            ->get(['id', 'list_date', 'setting_stamp', 'created_at'])
            ->filter(fn ($m) => strlen($m->setting_stamp) === 40 && ! str_contains($m->setting_stamp, ':')
                && $m->created_at !== null && substr((string) $m->created_at, 0, 10) < substr((string) $m->list_date, 0, 10)) // made ahead
            ->each(fn ($m) => DB::table('daily_school_list_days')->where('id', $m->id)->update(['setting_stamp' => $m->setting_stamp.':pre']));
    }

    public function down(): void
    {
        // the stamps are left as they are (a longer one simply refreshes the list once on the next view)
    }
};
