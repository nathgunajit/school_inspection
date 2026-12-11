<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * 11-12-2026 (round 14, user request "VSK: the follow-up after the inspection and other school visits in the same design,
 * classroom observation, more questions"): the Call room asks the Verify questions (VER_xx) and the classes observed;
 * saved with the call: {"extra": {"VER_37": "yes", ...}, "obs": [{"uid": "...", "class": "2", ...}]}. The CQ_xx answers stay
 * in vsk_calls.checklist. Nullable, a dateTime (no MySQL "on update").
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('vsk_calls', function (Blueprint $t) {
            $t->json('answers')->nullable()->after('checklist_at');
            $t->dateTime('answers_at')->nullable()->after('answers');
        });
    }

    public function down(): void
    {
        Schema::table('vsk_calls', function (Blueprint $t) {
            $t->dropColumn(['answers', 'answers_at']);
        });
    }
};
