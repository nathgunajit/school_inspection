<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * 03-12-2026: School Display Settings (State Admin, one row): whether a school opens on Find School and an inspection
 * starts only near the school (radius_check), and that radius in metres. Before, the radius came from the Coverage
 * settings (verify_radius_m), which are now for the coverage report only. The row starts from the current state
 * Coverage radius so nothing changes on deploy.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('school_display_settings', function (Blueprint $table) {
            $table->id();
            $table->boolean('radius_check')->default(true);
            $table->unsignedInteger('radius_m')->default(500);
            $table->foreignId('updated_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
        });

        $radius = Schema::hasTable('coverage_settings')
            ? (int) DB::table('coverage_settings')->whereNull('district_id')->value('verify_radius_m')
            : 0;
        DB::table('school_display_settings')->insert([
            'radius_check' => true,
            'radius_m' => $radius >= 50 ? min($radius, 5000) : 500,
            'created_at' => now(), 'updated_at' => now(),
        ]);
    }

    public function down(): void
    {
        Schema::dropIfExists('school_display_settings');
    }
};
