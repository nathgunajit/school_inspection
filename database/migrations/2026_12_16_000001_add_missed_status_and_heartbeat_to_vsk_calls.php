<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * 16-12-2026 (round 56, VIDEO_CALL_TEST_REPORT fixes):
 *  - status 'missed': a call still open OVERDUE_MINUTES after its time is closed as Missed (VskCall::closeMissed()), so it
 *    no longer sits in Upcoming and cannot be joined days later. The MySQL CHECK is re-created with it.
 *  - heartbeat_at: the Call room posts a heartbeat every 60 s while the call is on; a browser that vanished without
 *    saying "left" is counted only up to its last heartbeat (VskCall::stopClock()). Nullable dateTime (no "on update").
 */
return new class extends Migration
{
    private function mysql(): bool
    {
        return in_array(DB::getDriverName(), ['mysql', 'mariadb'], true);
    }

    public function up(): void
    {
        Schema::table('vsk_calls', function (Blueprint $t) {
            $t->dateTime('heartbeat_at')->nullable()->after('duration_seconds');
        });
        if ($this->mysql()) {
            DB::statement('ALTER TABLE `vsk_calls` DROP CONSTRAINT `chk_vsk_calls_status`');
            DB::statement("ALTER TABLE `vsk_calls` ADD CONSTRAINT `chk_vsk_calls_status` CHECK (`status` IN ('scheduled','completed','cancelled','missed'))");
        }
    }

    public function down(): void
    {
        if ($this->mysql()) {
            DB::table('vsk_calls')->where('status', 'missed')->update(['status' => 'cancelled']);
            DB::statement('ALTER TABLE `vsk_calls` DROP CONSTRAINT `chk_vsk_calls_status`');
            DB::statement("ALTER TABLE `vsk_calls` ADD CONSTRAINT `chk_vsk_calls_status` CHECK (`status` IN ('scheduled','completed','cancelled'))");
        }
        Schema::table('vsk_calls', fn (Blueprint $t) => $t->dropColumn('heartbeat_at'));
    }
};
