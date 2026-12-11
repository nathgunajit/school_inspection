<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * 09-12-2026 (user request "video frame within the web application: the form on one side, the video call on the other"):
 * whether the Jitsi server lets the call show inside the verify form (X-Frame-Options / CSP frame-ancestors, checked by
 * App\Support\FrameCheck when Video Call Settings is saved). Null = not checked or unreachable (treated as no).
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('video_call_settings', function (Blueprint $t) {
            $t->boolean('jitsi_embeddable')->nullable()->after('jitsi_base');
            $t->timestamp('jitsi_checked_at')->nullable()->after('jitsi_embeddable');
        });
    }

    public function down(): void
    {
        Schema::table('video_call_settings', fn (Blueprint $t) => $t->dropColumn(['jitsi_embeddable', 'jitsi_checked_at']));
    }
};
