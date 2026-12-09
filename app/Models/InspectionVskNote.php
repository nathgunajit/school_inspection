<?php

namespace App\Models;

use App\Models\Concerns\HasEncryptedRouteKey;
use Illuminate\Database\Eloquent\Model;

/**
 * 09-12-2026: a VSK follow-up note on a submitted inspection: a general remark (question_code null) or the detail of a
 * question the CRCC answered No. The inspection's own answers and remarks are never changed (domain rule 4).
 */
class InspectionVskNote extends Model
{
    use HasEncryptedRouteKey;

    public const BODY_MAX = 2000;

    protected $fillable = ['inspection_id', 'user_id', 'vsk_call_id', 'question_code', 'body'];

    public function inspection() { return $this->belongsTo(Inspection::class); }

    public function author() { return $this->belongsTo(User::class, 'user_id'); }

    public function call() { return $this->belongsTo(VskCall::class, 'vsk_call_id'); }
}
