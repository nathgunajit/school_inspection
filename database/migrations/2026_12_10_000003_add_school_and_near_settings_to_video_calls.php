<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * 10-12-2026 (user request "VSK: schedule with the CRCC's Today's Schools; the school inspection not mandatory"):
 *  - vsk_calls.school_id: the school the call is about (the inspection's school, or a school of the CRCC's Today's
 *    Schools list, or none for a general call); filled from the inspection for existing calls.
 *  - video_call_settings.near_highlight / near_radius_m: the call button is highlighted when the CRCC is online and
 *    within this many metres of the call's school (or a school of their list today). Default on, 100 m.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('vsk_calls', function (Blueprint $t) {
            $t->foreignId('school_id')->nullable()->after('inspection_id')->constrained('schools')->nullOnDelete();
        });
        DB::table('vsk_calls')->whereNotNull('inspection_id')->orderBy('id')->get(['id', 'inspection_id'])
            ->each(fn ($c) => DB::table('vsk_calls')->where('id', $c->id)
                ->update(['school_id' => DB::table('inspections')->where('id', $c->inspection_id)->value('school_id')]));

        Schema::table('video_call_settings', function (Blueprint $t) {
            $t->boolean('near_highlight')->default(true)->after('start_audio_only');
            $t->unsignedSmallInteger('near_radius_m')->default(100)->after('near_highlight');
        });
    }

    public function down(): void
    {
        Schema::table('video_call_settings', fn (Blueprint $t) => $t->dropColumn(['near_highlight', 'near_radius_m']));
        Schema::table('vsk_calls', function (Blueprint $t) {
            $t->dropConstrainedForeignId('school_id');
        });
    }
};
