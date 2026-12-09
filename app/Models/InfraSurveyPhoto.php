<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/** 08-12-2026: one photograph link (Google Drive) of an Infrastructure Survey school, by category (InfraSurvey::PHOTO_CATEGORIES). */
class InfraSurveyPhoto extends Model
{
    protected $fillable = ['infra_survey_id', 'category', 'url', 'sort'];

    public function survey()
    {
        return $this->belongsTo(InfraSurvey::class, 'infra_survey_id');
    }

    public function getCategoryLabelAttribute(): string
    {
        return InfraSurvey::PHOTO_CATEGORIES[$this->category] ?? $this->category;
    }
}
