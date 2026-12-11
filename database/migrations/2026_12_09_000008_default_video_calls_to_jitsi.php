<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;

/**
 * 09-12-2026 (user request "Default set Jitsi"): the saved Video Call Settings row had Google Meet chosen first; Jitsi is
 * the platform chosen first again ("Video call now" is one tap, no link to paste). The State Admin can still change it.
 */
return new class extends Migration
{
    public function up(): void
    {
        DB::table('video_call_settings')->update(['default_platform' => 'jitsi']);
        Cache::forget('video-call-setting.v1');
    }

    public function down(): void
    {
        // the earlier choice is not kept
    }
};
