<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * 14-12-2026 (V17 item 6, "Auto Populated the infra_surveys table to School inspections Form Question"): the question
 * codes a new inspection took from the school's Infrastructure Survey (App\Services\InfraSurveyPrefill), so the wizard
 * can mark them "From Infrastructure Survey". Null = nothing came from the survey.
 */
return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasColumn('inspections', 'infra_filled')) {
            Schema::table('inspections', function (Blueprint $t) {
                $t->json('infra_filled')->nullable()->after('prefilled_from_id');
            });
        }
    }

    public function down(): void
    {
        if (Schema::hasColumn('inspections', 'infra_filled')) {
            Schema::table('inspections', fn (Blueprint $t) => $t->dropColumn('infra_filled'));
        }
    }
};
