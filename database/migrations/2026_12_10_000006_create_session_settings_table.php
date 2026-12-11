<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * 10-12-2026 (user request "no activity: auto logout, database updated, all users"; "real-time video call during the
 * time slot (10-1)"; "the CRCC's location during the office time"): one settings row (Admin Settings → Session & Office
 * Hours, App\Models\SessionSetting): sign out after N minutes without activity, and the office hours in which video
 * calls are made and the CRCC's location is shared.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('session_settings', function (Blueprint $t) {
            $t->id();
            $t->boolean('idle_logout')->default(true);
            $t->unsignedSmallInteger('idle_minutes')->default(30);
            $t->boolean('office_hours')->default(true);
            $t->string('office_start', 5)->default('10:00'); // HH:MM, Asia/Kolkata
            $t->string('office_end', 5)->default('17:00');
            $t->boolean('location_prompt')->default(true); // ask the CRCC for the location at sign-in (office hours)
            $t->foreignId('updated_by')->nullable()->constrained('users')->nullOnDelete();
            $t->timestamps();
        });
        DB::table('session_settings')->insert(['created_at' => now(), 'updated_at' => now()]);
    }

    public function down(): void
    {
        Schema::dropIfExists('session_settings');
    }
};
