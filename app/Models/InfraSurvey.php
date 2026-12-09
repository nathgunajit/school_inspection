<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/**
 * 08-12-2026: one school's answers in the districts' Infrastructure Survey (43,686 schools), imported from
 * Documents/43686 Nos Schools Data from District of Infrastructure Survey.xlsx by `php artisan infra:import`.
 * Photographs are links (Google Drive) in infra_survey_photos. Not part of the inspections.
 */
class InfraSurvey extends Model
{
    /** Yes / No answers (nullable booleans). */
    public const YES_NO = ['girls_toilet', 'boys_toilet', 'cwsn_toilet', 'solar', 'electricity', 'library_room', 'library_corner',
        'integrated_science_lab', 'biology_lab', 'chemistry_lab', 'physics_lab', 'drinking_water', 'boundary_wall', 'ramp', 'kitchen_shed'];

    /** Photo categories (infra_survey_photos.category) with their labels. */
    public const PHOTO_CATEGORIES = [
        'classrooms' => 'Classrooms', 'girls_toilet' => 'Girls toilet', 'boys_toilet' => 'Boys toilet', 'cwsn_toilet' => 'CWSN toilet with ramp',
        'solar' => 'Solar panel', 'electricity' => 'Electricity', 'library_room' => 'Library room', 'library_corner' => 'Library corner',
        'integrated_science_lab' => 'Integrated science lab', 'biology_lab' => 'Biology lab', 'chemistry_lab' => 'Chemistry lab',
        'physics_lab' => 'Physics lab', 'drinking_water' => 'Drinking water', 'boundary_wall' => 'Boundary wall', 'ramp' => 'Ramp',
        'furniture' => 'Furniture', 'campus' => 'School campus', 'kitchen_shed' => 'Kitchen shed',
    ];

    protected $guarded = ['id'];

    protected $casts = ['imported_at' => 'datetime', 'existing_classrooms' => 'integer', 'furniture_count' => 'integer']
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

    public function photos()
    {
        return $this->hasMany(InfraSurveyPhoto::class)->orderBy('category')->orderBy('sort');
    }
}
