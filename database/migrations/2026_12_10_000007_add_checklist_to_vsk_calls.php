<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * 10-12-2026 (user request "VSK: video call on one side, a query form on the other during the inspection"): the fixed
 * call checklist (App\Verification\CallChecklist, CQ_xx codes) the VSK user fills during the call, and when it was last
 * saved. Nullable, a dateTime (no MySQL "on update").
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('vsk_calls', function (Blueprint $t) {
            $t->json('checklist')->nullable()->after('duration_seconds');
            $t->dateTime('checklist_at')->nullable()->after('checklist');
        });
    }

    public function down(): void
    {
        Schema::table('vsk_calls', function (Blueprint $t) {
            $t->dropColumn(['checklist', 'checklist_at']);
        });
    }
};
