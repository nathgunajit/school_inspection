<?php

namespace App\Models;

use App\Models\Concerns\HasEncryptedRouteKey;
use App\Verification\VerificationDefinition as VD;
use Illuminate\Database\Eloquent\Model;

/**
 * 09-12-2026: a VSK user's verification of a CRCC's submitted inspection (draft, then submitted): item checks, the extra
 * verification questions (VER_xx, items with a null status) and an overall result. The inspection is never changed.
 */
class InspectionVerification extends Model
{
    use HasEncryptedRouteKey;

    public const DRAFT = 'draft';

    public const SUBMITTED = 'submitted';

    protected $fillable = ['inspection_id', 'user_id', 'vsk_call_id', 'status', 'result', 'overall_remark',
        'correct_count', 'incorrect_count', 'unchecked_count', 'submitted_at'];

    protected function casts(): array
    {
        return ['submitted_at' => 'datetime'];
    }

    public function inspection() { return $this->belongsTo(Inspection::class); }

    public function author() { return $this->belongsTo(User::class, 'user_id'); }

    public function call() { return $this->belongsTo(VskCall::class, 'vsk_call_id'); }

    public function items() { return $this->hasMany(InspectionVerificationItem::class, 'verification_id'); }

    public function isSubmitted(): bool
    {
        return $this->status === self::SUBMITTED;
    }

    public function resultLabel(): string
    {
        return VD::RESULTS[$this->result] ?? 'In progress';
    }

    public function resultIcon(): string
    {
        return VD::RESULT_ICONS[$this->result] ?? 'bi-hourglass-split';
    }

    /** Item checks keyed by item key (status not null). */
    public function checks(): array
    {
        return $this->items->whereNotNull('status')->keyBy('item_key')->all();
    }

    /** Extra question answers: code => value (multi answers decoded to a list). */
    public function extraAnswers(): array
    {
        $extra = VD::extra();

        return $this->items->whereNull('status')->filter(fn ($it) => isset($extra[$it->item_key]))
            ->mapWithKeys(fn ($it) => [$it->item_key => ($extra[$it->item_key]['type'] === 'multi' ? (json_decode((string) $it->value, true) ?: []) : $it->value)])
            ->all();
    }
}
