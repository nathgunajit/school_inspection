<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * 03-12-2026: one state-wide setting for the weekly off days (Holiday Calendar, State Admin). It starts from the Today's
 * Schools state default (what lists, plans and alerts used), else config('inspection.holidays.weekly_off').
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('calendar_settings', function (Blueprint $table) {
            $table->id();
            $table->json('weekly_off');
            $table->foreignId('updated_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
        });

        $days = null;
        if (Schema::hasTable('daily_display_settings')) {
            $raw = DB::table('daily_display_settings')->whereNull('district_id')->value('weekly_off');
            $days = $raw === null ? null : json_decode($raw, true);
        }
        $days = is_array($days) ? $days : (array) config('inspection.holidays.weekly_off', [0]);
        DB::table('calendar_settings')->insert([
            'weekly_off' => json_encode(array_values(array_unique(array_map('intval', $days)))),
            'created_at' => now(), 'updated_at' => now(),
        ]);
    }

    public function down(): void
    {
        Schema::dropIfExists('calendar_settings');
    }
};
