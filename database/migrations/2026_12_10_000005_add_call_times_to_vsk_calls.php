<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * 10-12-2026 (user request "how much time spent on the call, also for the report"): when each side first joined, when
 * the call started (both joined), when it ended, and the time on the call in seconds. All nullable (calls made before
 * have none); NOT NULL timestamps are avoided on purpose (no MySQL "on update").
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('vsk_calls', function (Blueprint $t) {
            $t->dateTime('vsk_joined_at')->nullable()->after('reminded_at');
            $t->dateTime('crcc_joined_at')->nullable()->after('vsk_joined_at');
            $t->dateTime('started_at')->nullable()->after('crcc_joined_at');
            $t->dateTime('ended_at')->nullable()->after('started_at');
            $t->unsignedInteger('duration_seconds')->nullable()->after('ended_at');
        });
    }

    public function down(): void
    {
        Schema::table('vsk_calls', function (Blueprint $t) {
            $t->dropColumn(['vsk_joined_at', 'crcc_joined_at', 'started_at', 'ended_at', 'duration_seconds']);
        });
    }
};
