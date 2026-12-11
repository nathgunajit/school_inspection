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

    /**
     * 09-12-2026: the classroom monitoring answers (items mon:{uid} / tlm:{uid}): uid => [rating, remark, tlm (ids) or null
     * when never saved].
     *
     * @return array<string, array{rating:?string, remark:?string, tlm:?array<int,int>}>
     */
    public function classAnswers(): array
    {
        $out = [];
        foreach ($this->items->whereNull('status') as $it) {
            if (str_starts_with($it->item_key, 'mon:')) {
                $uid = substr($it->item_key, 4);
                $out[$uid] = ['rating' => $it->value, 'remark' => $it->remark] + ($out[$uid] ?? ['tlm' => null]);
            } elseif (str_starts_with($it->item_key, 'tlm:')) {
                $uid = substr($it->item_key, 4);
                $out[$uid] = ['tlm' => array_map('intval', json_decode((string) $it->value, true) ?: [])] + ($out[$uid] ?? ['rating' => null, 'remark' => null]);
            }
        }

        return $out;
    }

    /**
     * 10-12-2026: the class monitoring rows (items cls:{uid}, in saved order): uid => row (VD::blankRow() keys).
     *
     * @return array<string, array>
     */
    public function monitorRows(): array
    {
        $out = [];
        foreach ($this->items->sortBy('id') as $it) {
            if ($it->status === null && str_starts_with($it->item_key, VD::MONITOR_PREFIX)) {
                $row = json_decode((string) $it->value, true);
                $out[substr($it->item_key, strlen(VD::MONITOR_PREFIX))] = (is_array($row) ? $row : []) + VD::blankRow();
            }
        }

        return $out;
    }

    /**
     * 11-12-2026 (round 14): the per-class observation rows (items obs:{uid}, in saved order): uid => row (VD::blankObs() keys).
     *
     * @return array<string, array>
     */
    public function obsRows(): array
    {
        $out = [];
        foreach ($this->items->sortBy('id') as $it) {
            if ($it->status === null && str_starts_with($it->item_key, VD::OBS_PREFIX)) {
                $row = json_decode((string) $it->value, true);
                $uid = substr($it->item_key, strlen(VD::OBS_PREFIX));
                $out[$uid] = ['uid' => $uid] + (is_array($row) ? $row : []) + VD::blankObs();
            }
        }

        return $out;
    }

    /** 10-12-2026: whether this verification has the item checks of the older form (shown only then). */
    public function hasLegacyChecks(): bool
    {
        return $this->items->contains(fn ($it) => $it->status !== null);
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
