<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * 14-12-2026 (round 28, user request): each Infrastructure Survey photo row carries its school's UDISE code,
 * copied from the parent infra_surveys row (InfraSurveyImporter fills it on every import).
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('infra_survey_photos', function (Blueprint $table) {
            $table->string('udise_code', 20)->nullable()->after('infra_survey_id');
            $table->index('udise_code');
        });

        if (DB::getDriverName() === 'mysql' || DB::getDriverName() === 'mariadb') {
            DB::statement('UPDATE infra_survey_photos p JOIN infra_surveys s ON s.id = p.infra_survey_id SET p.udise_code = s.udise_code');
        } else {
            DB::statement('UPDATE infra_survey_photos SET udise_code = (SELECT s.udise_code FROM infra_surveys s WHERE s.id = infra_survey_photos.infra_survey_id)');
        }
    }

    public function down(): void
    {
        Schema::table('infra_survey_photos', function (Blueprint $table) {
            $table->dropIndex(['udise_code']);
            $table->dropColumn('udise_code');
        });
    }
};
