<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * 09-12-2026 (user request "CRCC video call for inspection-wise verification: select the school's inspection first, during
 * inspection or after inspection"): a call booked about an inspection says when it is held: during (the CRCC's open draft)
 * or after (the submitted inspection). Null = a call not tied to an inspection.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('vsk_calls', function (Blueprint $t) {
            $t->string('stage', 10)->nullable()->after('inspection_id'); // during | after
        });
        if (in_array(DB::getDriverName(), ['mysql', 'mariadb'], true)) {
            DB::statement("ALTER TABLE `vsk_calls` ADD CONSTRAINT `chk_vsk_calls_stage` CHECK (`stage` IS NULL OR `stage` IN ('during','after'))");
        }
    }

    public function down(): void
    {
        if (in_array(DB::getDriverName(), ['mysql', 'mariadb'], true)) {
            DB::statement('ALTER TABLE `vsk_calls` DROP CHECK `chk_vsk_calls_stage`');
        }
        Schema::table('vsk_calls', fn (Blueprint $t) => $t->dropColumn('stage'));
    }
};
