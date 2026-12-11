<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;

/**
 * 11-12-2026 (round 13, user request "Verify inspection: one side the video frame within the website, the other side the
 * questions"; choice: switch the server): meet.ffmuc.net refuses framing (X-Frame-Options SAMEORIGIN), so the call always
 * opened in a window. https://meet.element.io allows framing and needs no host sign-in (checked 11-12-2026). A saved
 * ffmuc (or empty) server moves to it; a server the State Admin chose is left alone.
 */
return new class extends Migration
{
    public function up(): void
    {
        DB::table('video_call_settings')
            ->where(fn ($q) => $q->whereIn('jitsi_base', ['https://meet.ffmuc.net', 'https://meet.ffmuc.net/', ''])->orWhereNull('jitsi_base'))
            ->update(['jitsi_base' => 'https://meet.element.io', 'jitsi_embeddable' => true, 'jitsi_checked_at' => now(), 'updated_at' => now()]);
        Cache::forget('video-call-setting.v1');
    }

    public function down(): void
    {
        DB::table('video_call_settings')->where('jitsi_base', 'https://meet.element.io')
            ->update(['jitsi_base' => 'https://meet.ffmuc.net', 'jitsi_embeddable' => false, 'jitsi_checked_at' => now(), 'updated_at' => now()]);
        Cache::forget('video-call-setting.v1');
    }
};
