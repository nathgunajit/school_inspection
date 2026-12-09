<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * 08-12-2026 (user request): the districts' Infrastructure Survey of 43,686 schools
 * (Documents/43686 Nos Schools Data from District of Infrastructure Survey.xlsx) in its own tables:
 * one row per school (infra_surveys) and one row per photograph link (infra_survey_photos).
 * Filled by `php artisan infra:import` (App\Services\InfraSurveyImporter). Separate from the inspections.
 */
return new class extends Migration
{
    public const YES_NO = ['girls_toilet', 'boys_toilet', 'cwsn_toilet', 'solar', 'electricity', 'library_room', 'library_corner',
        'integrated_science_lab', 'biology_lab', 'chemistry_lab', 'physics_lab', 'drinking_water', 'boundary_wall', 'ramp', 'kitchen_shed'];

    public function up(): void
    {
        Schema::create('infra_surveys', function (Blueprint $table) {
            $table->id();
            $table->string('udise_code', 20)->unique();
            $table->foreignId('school_id')->nullable()->constrained('schools')->nullOnDelete();
            $table->string('district', 100)->nullable();
            $table->string('block', 100)->nullable();
            $table->string('cluster', 150)->nullable();
            $table->string('school_name', 255)->nullable();
            $table->string('school_type', 60)->nullable();
            $table->string('class_up_to', 60)->nullable();
            $table->unsignedSmallInteger('existing_classrooms')->nullable(); // the number read from the cell
            $table->string('existing_classrooms_text', 120)->nullable(); // the cell as written ("5 nos")
            foreach (self::YES_NO as $col) {
                $table->boolean($col)->nullable();
            }
            $table->string('boundary_wall_type', 60)->nullable();
            $table->string('boundary_wall_length_with_playground', 60)->nullable();
            $table->string('boundary_wall_length_without_playground', 60)->nullable();
            $table->unsignedInteger('furniture_count')->nullable(); // the number read from the cell (pairs / sets)
            $table->string('furniture_text', 120)->nullable(); // the cell as written ("10 pairs 2 seater")
            $table->text('infra_remarks')->nullable();
            $table->text('remarks')->nullable();
            $table->unsignedInteger('source_row')->nullable();
            $table->timestamp('imported_at')->nullable();
            $table->timestamps();
            $table->index('district');
        });

        Schema::create('infra_survey_photos', function (Blueprint $table) {
            $table->id();
            $table->foreignId('infra_survey_id')->constrained('infra_surveys')->cascadeOnDelete();
            $table->string('category', 40);
            $table->string('url', 500);
            $table->unsignedTinyInteger('sort')->default(1);
            $table->timestamps();
            $table->unique(['infra_survey_id', 'category', 'url'], 'infra_photo_unique');
            $table->index('category');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('infra_survey_photos');
        Schema::dropIfExists('infra_surveys');
    }
};
