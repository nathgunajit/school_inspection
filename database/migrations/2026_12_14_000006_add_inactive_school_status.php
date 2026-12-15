<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * 14-12-2026 (round 28b, user request): a third school status, "inactive" (the KGBV / Residential schools, which are not
 * in the Infrastructure Survey). Only active schools are listed, counted or inspected.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('schools', fn (Blueprint $t) => $t->enum('status', ['active', 'inactive', 'closed'])->default('active')->change());
    }

    public function down(): void
    {
        \Illuminate\Support\Facades\DB::table('schools')->where('status', 'inactive')->update(['status' => 'closed']);
        Schema::table('schools', fn (Blueprint $t) => $t->enum('status', ['active', 'closed'])->default('active')->change());
    }
};
