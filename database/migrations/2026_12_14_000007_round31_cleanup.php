<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * 14-12-2026 (round 31, user request "optimise the code and database; not used database remove; unnecessary indexing
 * remove; unnecessary / duplicated State Admin settings remove; unnecessary modules remove").
 *
 * Tables dropped:
 *  - inspection_schedule_items, inspection_schedules: the Inspection Schedules module (New Module 2) was removed;
 *  - infra_survey_photos: 786k Google Drive links (≈445 MB with indexes) that no screen read;
 *  - coverage_settings: no page set it since 03-12-2026 (the report periods live in CoverageReportService).
 * Columns dropped:
 *  - daily_display_settings.weekly_off / skip_window: duplicates of the Holiday Calendar weekly off days and the
 *    Inspection Rules block period (unused since 03-12-2026);
 *  - notice_reads.acknowledged_at: notices are read only (opening = read);
 *  - video_call_settings.near_highlight / near_radius_m / start_audio_only: the call highlight uses the Inspection Rules
 *    distance; "Start with camera off" was removed;
 *  - inspection_start_settings.schedules_enabled: the module switch went with the module.
 * Indexes dropped (no query filters on them; see Product Details/DB_INDEXING.md):
 *  - schools.area_type; the single district_id / block_id / cluster_id indexes on MySQL (the *_status_name_idx composites
 *    start with the same column and serve the foreign keys);
 *  - infra_surveys.district and infra_surveys.lac_name (the survey's own names; no screen reads them).
 *
 * down() puts the columns and indexes back (empty / defaults). The rows of the dropped tables are not restored.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::dropIfExists('inspection_schedule_items');
        Schema::dropIfExists('inspection_schedules');
        Schema::dropIfExists('infra_survey_photos');
        Schema::dropIfExists('coverage_settings');

        $this->dropColumns('daily_display_settings', ['weekly_off', 'skip_window']);
        $this->dropColumns('notice_reads', ['acknowledged_at']);
        $this->dropColumns('video_call_settings', ['near_highlight', 'near_radius_m', 'start_audio_only']);
        $this->dropColumns('inspection_start_settings', ['schedules_enabled']);

        $this->dropIndex('schools', 'schools_area_type_index');
        $this->dropIndex('infra_surveys', 'infra_surveys_district_index');
        $this->dropIndex('infra_surveys', 'infra_surveys_lac_name_index');
        if (in_array(DB::getDriverName(), ['mysql', 'mariadb'], true)) {
            // only when the composite that serves the foreign key exists (MySQL refuses otherwise)
            foreach (['district', 'block', 'cluster'] as $col) {
                if (Schema::hasIndex('schools', "schools_{$col}_status_name_idx")) {
                    $this->dropIndex('schools', "schools_{$col}_id_foreign");
                }
            }
        }
    }

    public function down(): void
    {
        Schema::table('daily_display_settings', function (Blueprint $t) {
            $t->json('weekly_off')->nullable();
            $t->string('skip_window', 10)->default('month');
        });
        Schema::table('notice_reads', fn (Blueprint $t) => $t->timestamp('acknowledged_at')->nullable());
        Schema::table('video_call_settings', function (Blueprint $t) {
            $t->boolean('near_highlight')->default(true);
            $t->unsignedSmallInteger('near_radius_m')->nullable();
            $t->boolean('start_audio_only')->default(false);
        });
        Schema::table('inspection_start_settings', fn (Blueprint $t) => $t->boolean('schedules_enabled')->default(false));
        Schema::table('schools', fn (Blueprint $t) => $t->index('area_type'));
        Schema::table('infra_surveys', function (Blueprint $t) {
            $t->index('district');
            $t->index('lac_name');
        });
    }

    private function dropColumns(string $table, array $columns): void
    {
        $columns = array_values(array_filter($columns, fn ($c) => Schema::hasColumn($table, $c)));
        if ($columns) {
            Schema::table($table, fn (Blueprint $t) => $t->dropColumn($columns));
        }
    }

    private function dropIndex(string $table, string $index): void
    {
        if (Schema::hasIndex($table, $index)) {
            Schema::table($table, fn (Blueprint $t) => $t->dropIndex($index));
        }
    }
};
