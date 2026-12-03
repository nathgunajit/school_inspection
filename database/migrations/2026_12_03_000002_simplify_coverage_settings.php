<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/**
 * 03-12-2026: Coverage Settings keep only the visit verification radius (state row). District settings are removed and
 * the state row's period / cycle go back to the fixed defaults (monthly / quarterly), which the report now always uses.
 * The period_type / custom_* / inspection_cycle columns stay but are no longer read.
 */
return new class extends Migration
{
    public function up(): void
    {
        DB::table('coverage_settings')->whereNotNull('district_id')->delete();
        DB::table('coverage_settings')->whereNull('district_id')->update([
            'period_type' => config('inspection.coverage.period_type', 'monthly'),
            'custom_from' => null,
            'custom_to' => null,
            'inspection_cycle' => config('inspection.coverage.inspection_cycle', 'quarterly'),
        ]);
    }

    public function down(): void
    {
        // the removed district settings cannot be restored
    }
};
