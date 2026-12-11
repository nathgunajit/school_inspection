<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * 10-12-2026 (user request "VSK Desk Today's Schools: Active / Inactive on the school within 200 m"): the near-the-school
 * radius default goes from 100 to 200 m. A setting still on the old default (100) moves to 200; a radius the State Admin
 * chose otherwise is kept.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('video_call_settings', fn (Blueprint $t) => $t->unsignedSmallInteger('near_radius_m')->default(200)->change());
        DB::table('video_call_settings')->where('near_radius_m', 100)->update(['near_radius_m' => 200]);
        Cache::forget(\App\Models\VideoCallSetting::CACHE_KEY);
    }

    public function down(): void
    {
        Schema::table('video_call_settings', fn (Blueprint $t) => $t->unsignedSmallInteger('near_radius_m')->default(100)->change());
    }
};
