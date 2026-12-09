<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * 09-12-2026 (user request "also using Google Meet; notification and highlight"): a call runs in a Jitsi room (made by
 * the app) or in a Google Meet whose link the booker pastes; reminded_at marks the 15-minute reminder (vsk-calls:remind).
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('vsk_calls', function (Blueprint $t) {
            $t->string('platform', 10)->default('jitsi')->after('room'); // jitsi | meet
            $t->string('meet_url', 200)->nullable()->after('platform');
            $t->dateTime('reminded_at')->nullable()->after('cancelled_at');
        });
        if (in_array(DB::getDriverName(), ['mysql', 'mariadb'], true)) {
            DB::statement("ALTER TABLE `vsk_calls` ADD CONSTRAINT `chk_vsk_calls_platform` CHECK (`platform` IN ('jitsi','meet'))");
        }
    }

    public function down(): void
    {
        if (in_array(DB::getDriverName(), ['mysql', 'mariadb'], true)) {
            DB::statement('ALTER TABLE `vsk_calls` DROP CHECK `chk_vsk_calls_platform`');
        }
        Schema::table('vsk_calls', fn (Blueprint $t) => $t->dropColumn(['platform', 'meet_url', 'reminded_at']));
    }
};
