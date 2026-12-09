<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/** 09-12-2026: one checked item (status correct | incorrect | not_checked) or one extra-question answer (status null). */
class InspectionVerificationItem extends Model
{
    public $timestamps = false;

    protected $fillable = ['verification_id', 'item_key', 'status', 'value', 'remark'];

    public function verification() { return $this->belongsTo(InspectionVerification::class, 'verification_id'); }
}
