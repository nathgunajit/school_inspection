<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * 09-12-2026 (user request "VSK user can be assigned multiple districts"): the districts a VSK user covers. The VSK
 * user's current user_jurisdictions row keeps one of them (the first), so labels and transfers keep working; scoping
 * uses this list plus that row (User::vskDistrictIds()). Existing VSK users get their current district here.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('vsk_districts', function (Blueprint $t) {
            $t->id();
            $t->foreignId('user_id')->constrained('users')->cascadeOnDelete();
            $t->foreignId('district_id')->constrained('districts')->restrictOnDelete();
            $t->foreignId('assigned_by')->nullable()->constrained('users')->nullOnDelete();
            $t->timestamps();
            $t->unique(['user_id', 'district_id']);
            $t->index('district_id');
        });

        $now = now();
        $rows = DB::table('users')->join('user_jurisdictions', 'user_jurisdictions.user_id', '=', 'users.id')
            ->where('users.level', 'vsk')->whereNull('user_jurisdictions.end_date')->whereNotNull('user_jurisdictions.district_id')
            ->get(['users.id as user_id', 'user_jurisdictions.district_id']);
        foreach ($rows as $r) {
            DB::table('vsk_districts')->insertOrIgnore(['user_id' => $r->user_id, 'district_id' => $r->district_id, 'created_at' => $now, 'updated_at' => $now]);
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('vsk_districts');
    }
};
