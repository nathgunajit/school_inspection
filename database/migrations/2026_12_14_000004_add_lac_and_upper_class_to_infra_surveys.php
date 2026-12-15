<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * 14-12-2026 (round 26, user request "import the Final Survey ... with LAC; School Having Class-Up-To not added"): the
 * final Infrastructure Survey file has a "LAC Name" column (lac_name), and the upper class is read as a number 1–12
 * from the Class-Up-To cell (upper_class; class_up_to keeps the cell as written). InfraSurveyImporter fills both.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('infra_surveys', function (Blueprint $table) {
            $table->string('lac_name', 100)->nullable()->after('cluster');
            $table->unsignedTinyInteger('upper_class')->nullable()->after('class_up_to');
            $table->index('lac_name');
        });
    }

    public function down(): void
    {
        Schema::table('infra_surveys', function (Blueprint $table) {
            $table->dropIndex(['lac_name']);
            $table->dropColumn(['lac_name', 'upper_class']);
        });
    }
};
