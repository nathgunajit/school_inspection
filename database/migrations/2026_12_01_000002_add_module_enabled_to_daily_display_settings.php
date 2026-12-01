<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** 01-12-2026: State Admin master switch for the whole Today's Schools module (read from the state row only). */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('daily_display_settings', function (Blueprint $table) {
            $table->boolean('module_enabled')->default(true)->after('enabled');
        });
    }

    public function down(): void
    {
        Schema::table('daily_display_settings', function (Blueprint $table) {
            $table->dropColumn('module_enabled');
        });
    }
};
