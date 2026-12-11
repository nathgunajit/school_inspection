<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * 09-12-2026 (user request "Google Meet link created automatically and sent"): the Google account the State Admin
 * connects on Video Call Settings (OAuth client, refresh token, both encrypted) and, per call, the Meet space made for it.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('video_call_settings', function (Blueprint $table) {
            $table->string('google_client_id', 200)->nullable();
            $table->text('google_client_secret')->nullable();   // encrypted cast
            $table->text('google_refresh_token')->nullable();   // encrypted cast
            $table->string('google_account', 200)->nullable();  // the connected account's email (shown on the page)
            $table->timestamp('google_connected_at')->nullable();
        });
        Schema::table('vsk_calls', function (Blueprint $table) {
            $table->string('google_space', 100)->nullable();    // Meet REST API space name ("spaces/abc"), made automatically
        });
    }

    public function down(): void
    {
        Schema::table('vsk_calls', fn (Blueprint $table) => $table->dropColumn('google_space'));
        Schema::table('video_call_settings', fn (Blueprint $table) => $table->dropColumn(['google_client_id', 'google_client_secret',
            'google_refresh_token', 'google_account', 'google_connected_at']));
    }
};
