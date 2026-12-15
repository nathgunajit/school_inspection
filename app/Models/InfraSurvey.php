<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/**
 * 08-12-2026: one school's answers in the districts' Infrastructure Survey (43,686 schools), imported from
 * Documents/43686 Nos Schools Data from District of Infrastructure Survey.xlsx by `php artisan infra:import`.
 * Not part of the inspections. 14-12-2026 (round 31): the photo links (infra_survey_photos) were removed.
 */
class InfraSurvey extends Model
{
    /** Yes / No answers (nullable booleans). */
    public const YES_NO = ['girls_toilet', 'boys_toilet', 'cwsn_toilet', 'solar', 'electricity', 'library_room', 'library_corner',
        'integrated_science_lab', 'biology_lab', 'chemistry_lab', 'physics_lab', 'drinking_water', 'boundary_wall', 'ramp', 'kitchen_shed'];

    protected $guarded = ['id'];

    protected $casts = ['imported_at' => 'datetime', 'existing_classrooms' => 'integer', 'furniture_count' => 'integer', 'upper_class' => 'integer'] // 14-12-2026 (round 26): upper_class 1–12, lac_name (final file)
        + ['girls_toilet' => 'boolean', 'boys_toilet' => 'boolean', 'cwsn_toilet' => 'boolean', 'solar' => 'boolean', 'electricity' => 'boolean',
            'library_room' => 'boolean', 'library_corner' => 'boolean', 'integrated_science_lab' => 'boolean', 'biology_lab' => 'boolean',
            'chemistry_lab' => 'boolean', 'physics_lab' => 'boolean', 'drinking_water' => 'boolean', 'boundary_wall' => 'boolean',
            'ramp' => 'boolean', 'kitchen_shed' => 'boolean'];

    public function school()
    {
        return $this->belongsTo(School::class);
    }

    /** 08-12-2026: master IDs from the matched school (show them with ->label); the survey's own names stay in district / block / cluster. */
    public function district()
    {
        return $this->belongsTo(District::class);
    }

    public function block()
    {
        return $this->belongsTo(Block::class);
    }

    public function cluster()
    {
        return $this->belongsTo(Cluster::class);
    }
}
