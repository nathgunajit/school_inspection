<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * 09-12-2026 (user request "low bandwidth not working properly, waiting time high; default low bandwidth"): one row set by
 * the State Admin on Admin Settings → Video Call Settings. The Jitsi server (a server without host sign-in, so nobody
 * waits), the platform chosen first, and the low-bandwidth settings put into every Jitsi link (App\Support\JitsiConfig).
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('video_call_settings', function (Blueprint $t) {
            $t->id();
            $t->string('jitsi_base', 200);
            $t->string('default_platform', 10)->default('jitsi'); // jitsi | meet
            $t->boolean('low_bandwidth')->default(true);
            $t->unsignedSmallInteger('max_height')->default(240);   // 180 | 240 | 360
            $t->boolean('start_audio_only')->default(false);
            $t->foreignId('updated_by')->nullable()->constrained('users')->nullOnDelete();
            $t->timestamps();
        });
        if (in_array(DB::getDriverName(), ['mysql', 'mariadb'], true)) {
            DB::statement("ALTER TABLE `video_call_settings` ADD CONSTRAINT `chk_vcs_platform` CHECK (`default_platform` IN ('jitsi','meet'))");
            DB::statement('ALTER TABLE `video_call_settings` ADD CONSTRAINT `chk_vcs_height` CHECK (`max_height` IN (180,240,360))');
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('video_call_settings');
    }
};
