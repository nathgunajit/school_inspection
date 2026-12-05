<?php

namespace App\Models;

use App\Models\Concerns\HasEncryptedRouteKey;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;

/** Class Room Performance rows (questionnaire v2, step 4). */
class InspectionClassroomObservation extends Model
{
    use HasEncryptedRouteKey;

    public const CLASSES = ['I' => 'Class I', 'II' => 'Class II', 'III' => 'Class III', 'IV' => 'Class IV', 'V' => 'Class V', 'VI' => 'Class VI',
        'VII' => 'Class VII', 'VIII' => 'Class VIII', 'IX' => 'Class IX', 'X' => 'Class X', 'XI' => 'Class XI', 'XII' => 'Class XII'];

    /** 05-12-2026 (user request "Use of TLM by teacher only Class 1 to 5"): TLM / ECCE is asked only for these classes. */
    public const TLM_CLASSES = ['I', 'II', 'III', 'IV', 'V'];

    /**
     * 05-12-2026 (user request "School category wise display the class"): the classes each school category has
     * (master_values type `category` code => [first, last] key of CLASSES). Any other code, or no category, = every class.
     */
    public const CATEGORY_CLASSES = [
        'primary' => ['I', 'V'], 'primary_upper' => ['I', 'VIII'], 'upper_primary' => ['VI', 'VIII'],
        'secondary_full' => ['I', 'X'], 'secondary' => ['VI', 'X'], 'secondary_only' => ['IX', 'X'],
        'pr_to_hsec' => ['I', 'XII'], 'upr_to_hsec' => ['VI', 'XII'], 'sec_hsec' => ['IX', 'XII'], 'higher_secondary' => ['XI', 'XII'],
    ];

    /** @return array<string, string> the CLASSES the school's category has (key => label), in order */
    public static function classesFor(?School $school): array
    {
        $code = $school?->category_id
            ? \App\Support\RequestMemo::remember('category-code.'.$school->category_id, fn () => MasterValue::whereKey($school->category_id)->value('code'))
            : null;
        if (! $code || ! isset(self::CATEGORY_CLASSES[$code])) {
            return self::CLASSES;
        }
        $keys = array_keys(self::CLASSES);
        [$from, $to] = self::CATEGORY_CLASSES[$code];
        $slice = array_slice($keys, array_search($from, $keys, true), array_search($to, $keys, true) - array_search($from, $keys, true) + 1);

        return array_intersect_key(self::CLASSES, array_flip($slice));
    }

    /** "Class I – Class V" for a class list (messages, hints). */
    public static function rangeLabel(array $classes): string
    {
        $labels = array_values($classes);

        return count($labels) > 1 ? $labels[0].' – '.end($labels) : ($labels[0] ?? '');
    }

    public const PARTICIPATION =['satisfactory' => 'Satisfactory', 'not_satisfactory' => 'Not Satisfactory'];

    protected $fillable = ['inspection_id', 'row_uid', 'teacher_name', 'class', 'subject', 'tlm_used', 'participation', 'remarks'];

    protected $casts = ['tlm_used' => 'boolean'];

    /** FLN TLM items used (ticked when tlm_used = yes), from the TLM master. */
    public function tlmItems(): BelongsToMany
    {
        return $this->belongsToMany(TlmItem::class, 'inspection_classroom_tlm', 'classroom_observation_id', 'tlm_item_id')->orderBy('sort')->orderBy('name');
    }

    public static function tlmAllowed(?string $class): bool
    {
        return in_array($class, self::TLM_CLASSES, true);
    }

    /** "Yes: Karjyapatra (Literacy), HPC" / "Yes" / "No" for reports. */
    public function tlmText(): string
    {
        if (! $this->tlm_used) {
            return self::tlmAllowed($this->class) ? 'No' : 'Not applicable (Class 1–5 only)';
        }
        $names = $this->tlmItems->map->fullLabel()->all();

        return $names ? 'Yes: '.implode(', ', $names) : 'Yes';
    }

    /**
     * TLM ticks split by list (FLN, then ECCE; only lists with ticks), for the coloured groups on step 4, the report and the PDF.
     * Items read "name · code" without the "ECCE · " prefix: the group says which list.
     *
     * @return array<int, array{list:string, short:string, label:string, items:array<int,string>}>
     */
    public function tlmGroups(): array
    {
        if (! $this->tlm_used) {
            return [];
        }
        $out = [];
        foreach (array_keys(TlmItem::LISTS) as $key) {
            $mine = $this->tlmItems->filter(fn (TlmItem $t) => ($t->list ?: 'fln') === $key);
            if ($mine->isEmpty()) {
                continue;
            }
            $first = $mine->first();
            $out[] = ['list' => $key, 'short' => $first->listShort(), 'label' => $first->listLabel(),
                'items' => $mine->map(fn (TlmItem $t) => $t->name.($t->code ? ' · '.$t->code : ''))->values()->all()];
        }

        return $out;
    }

    /** "Yes · FLN 2 · ECCE 1" / "Yes" / "No". */
    public function tlmSummary(): string
    {
        if (! $this->tlm_used) {
            return 'No';
        }

        return collect($this->tlmGroups())->map(fn ($g) => $g['short'].' '.count($g['items']))->prepend('Yes')->implode(' · ');
    }

    public function participationLabel(): string
    {
        return self::PARTICIPATION[$this->participation] ?? $this->participation;
    }

    public function toClientArray(): array
    {
        return [
            'id' => $this->id,
            'teacher_name' => $this->teacher_name,
            'class' => self::CLASSES[$this->class] ?? $this->class,
            'subject' => $this->subject,
            'tlm' => $this->tlmSummary(),
            'tlm_items' => $this->tlmItems->map->fullLabel()->values()->all(),
            'tlm_groups' => $this->tlmGroups(),
            'participation' => $this->participationLabel(),
            'remarks' => $this->remarks,
            'tlm_ok' => (bool) $this->tlm_used,
            'participation_ok' => $this->participation === 'satisfactory',
            'values' => ['teacher_name' => $this->teacher_name, 'class' => $this->class, 'subject' => $this->subject,
                'tlm_used' => $this->tlm_used ? 'yes' : 'no', 'tlm_items' => $this->tlmItems->pluck('id')->all(), 'participation' => $this->participation, 'remarks' => $this->remarks],
            'update_url' => route('inspections.classrooms.update', [Inspection::routeKeyFor($this->inspection_id), $this]),
            'delete_url' => route('inspections.classrooms.destroy', [Inspection::routeKeyFor($this->inspection_id), $this]),
        ];
    }
}
