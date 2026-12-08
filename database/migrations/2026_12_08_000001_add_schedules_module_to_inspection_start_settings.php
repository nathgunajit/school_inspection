<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * 08-12-2026 (user request): the Inspection Schedules module is hidden from every user by default; the State Admin
 * turns it on or off (Settings Overview). Stored on the single inspection_start_settings row.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('inspection_start_settings', function (Blueprint $table) {
            $table->boolean('schedules_enabled')->default(false)->after('cross_level');
        });
    }

    public function down(): void
    {
        Schema::table('inspection_start_settings', function (Blueprint $table) {
            $table->dropColumn('schedules_enabled');
        });
    }
};
