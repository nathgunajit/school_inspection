<?php

namespace App\Verification;

use App\Models\Inspection;
use App\Models\InspectionAbsentTeacher;
use App\Models\InspectionClassroomObservation;
use App\Models\TlmItem;
use App\Questionnaire\QuestionnaireDefinition as Q;

/**
 * 09-12-2026 (user request "inspection verification form against the inspection filled, remarks; add questions like if
 * TLM used, which TLM"): what a VSK user verifies on a CRCC's submitted inspection.
 *
 *  - sections(): the filed inspection, section by section (the report's sources): every answered question of the shown
 *    steps, the totals, each absent teacher, each classroom observation and each photo. Item keys are question codes or
 *    row keys (absent:{row_uid}, class:{row_uid}, photo:{evidence_uid}, total:{name}); each gets Correct / Not correct /
 *    Not checked, and Not correct asks the right value and a remark.
 *  - EXTRA: questions the VSK asks the CRCC on the call (codes VER_xx are stable: never renamed or reused, like
 *    question codes, domain rule 3).
 *
 * The inspection is never changed (domain rule 4): everything lives in inspection_verifications / _items.
 */
class VerificationDefinition
{
    public const STATUSES = ['correct' => 'Correct', 'incorrect' => 'Not correct', 'not_checked' => 'Not checked'];

    public const RESULTS = [
        'verified' => 'Verified',
        'verified_with_corrections' => 'Verified with corrections',
        'not_verified' => 'Not verified',
    ];

    public const RESULT_ICONS = ['verified' => 'bi-patch-check-fill', 'verified_with_corrections' => 'bi-patch-exclamation-fill', 'not_verified' => 'bi-x-octagon-fill'];

    public const VALUE_MAX = 500;

    public const REMARK_MAX = 1000;

    private const YN = ['yes' => 'Yes', 'no' => 'No'];

    /**
     * Extra verification questions. type radio | multi | text | textarea | date; show_if [code, [values]] shows the
     * question (and makes it required when 'required' is set) only for those answers; 'tlm' => true takes the options
     * from the TLM Master.
     */
    public static function extra(): array
    {
        return [
            'VER_01' => ['label' => 'Was the CRCC at the school during the video call?', 'type' => 'radio', 'options' => self::YN, 'required' => true],
            'VER_02' => ['label' => 'Were the school building, a classroom and the children shown on camera?', 'type' => 'radio',
                'options' => ['yes' => 'Yes', 'partly' => 'Partly', 'no' => 'No'], 'required' => true],
            'VER_03' => ['label' => 'Did the teachers use TLM (Teaching Learning Material) in the classes observed?', 'type' => 'radio', 'options' => self::YN, 'required' => true],
            'VER_04' => ['label' => 'Which TLM was used?', 'type' => 'multi', 'tlm' => true, 'show_if' => ['VER_03', ['yes']],
                'hint' => 'Tick every item the CRCC confirms, or write it below.'],
            'VER_05' => ['label' => 'Other TLM used (not in the list)', 'type' => 'text', 'show_if' => ['VER_03', ['yes']]],
            'VER_06' => ['label' => 'How was the TLM used?', 'type' => 'radio', 'show_if' => ['VER_03', ['yes']], 'required' => true,
                'options' => ['teacher_demo' => 'Shown / demonstrated by the teacher', 'children_used' => 'Children used it themselves', 'displayed' => 'Only displayed in the room']],
            'VER_07' => ['label' => 'Was the Mid-Day Meal served on the inspection day?', 'type' => 'radio', 'options' => self::YN + ['na' => 'Not applicable'], 'required' => true],
            'VER_13' => ['label' => 'Reason the Mid-Day Meal was not served', 'type' => 'text', 'show_if' => ['VER_07', ['no']], 'required' => true],
            'VER_08' => ['label' => "Did the CRCC check the teachers' attendance register?", 'type' => 'radio', 'options' => self::YN, 'required' => true],
            'VER_09' => ['label' => "Does the students' attendance register match the number present?", 'type' => 'radio',
                'options' => self::YN + ['not_checked' => 'Not checked'], 'required' => true],
            'VER_10' => ['label' => 'Are the photos of this school, taken on the inspection day?', 'type' => 'radio', 'options' => self::YN + ['not_sure' => 'Not sure'], 'required' => true],
            'VER_11' => ['label' => 'Action agreed with the CRCC', 'type' => 'textarea'],
            'VER_12' => ['label' => 'Follow up by', 'type' => 'date'],
        ];
    }

    /** TLM Master options for VER_04 (the school category's FLN + ECCE items): id => label. */
    public static function tlmOptions(Inspection $i): array
    {
        return TlmItem::offeredFor($i->school?->category_id)->mapWithKeys(fn (TlmItem $t) => [(string) $t->id => $t->fullLabel()])->all();
    }

    /**
     * The filed inspection as sections of checkable items.
     * Needs answers, absentTeachers, classroomObservations.tlmItems, evidence.category loaded.
     *
     * @return array<string, array{title:string, icon:string, items: array<string, array{label:string, filed:string, options?:array, number?:bool, photo?:\App\Models\InspectionEvidence}>}>
     */
    public static function sections(Inspection $i): array
    {
        $answers = $i->answerMap();
        $remarks = $i->remarksMap();
        $steps = Q::steps();
        $out = [];

        foreach ([1, 2, 6] as $step) {
            if (! isset($steps[$step])) {
                continue;
            }
            $items = [];
            foreach (Q::questions()[$step] ?? [] as $q) {
                $v = $answers[$q['code']] ?? null;
                if (! empty($q['hidden']) || $v === null || $v === '' || $v === [] || ($q['type'] ?? '') === 'multi') {
                    continue;
                }
                $filed = Q::optionLabel($q['code'], $v);
                if (filled($remarks[$q['code']] ?? null)) {
                    $filed .= ' · '.$remarks[$q['code']];
                }
                // options: Not correct offers the question's answers; numbers a number box
                $items[$q['code']] = ['label' => $q['label'], 'filed' => $filed, 'options' => array_values($q['options'] ?? []), 'number' => ($q['type'] ?? '') === 'number'];
            }
            if ($step === 2) {
                $items = self::withTotals($items, $answers);
            }
            if ($items) {
                $out['step'.$step] = ['title' => $steps[$step]['title'], 'icon' => $steps[$step]['icon'], 'items' => $items];
            }
        }

        if (isset($steps[3])) {
            $items = [];
            foreach ($i->absentTeachers as $t) {
                $items['absent:'.$t->row_uid] = ['label' => 'Absent teacher: '.$t->teacher_name,
                    'filed' => collect([InspectionAbsentTeacher::TYPES[$t->teacher_type] ?? $t->teacher_type,
                        InspectionAbsentTeacher::REASONS[$t->reason] ?? InspectionAbsentTeacher::STATUSES[$t->status] ?? $t->reason, $t->remarks])->filter()->implode(' · ')];
            }
            $out['step3'] = ['title' => $steps[3]['title'], 'icon' => $steps[3]['icon'],
                'items' => $items ?: ['absent:none' => ['label' => 'Absent teachers', 'filed' => 'None (all teachers present)']]];
        }

        if (isset($steps[4])) {
            $items = [];
            foreach ($i->classroomObservations as $c) {
                $items['class:'.$c->row_uid] = [
                    'label' => (InspectionClassroomObservation::CLASSES[$c->class] ?? $c->class).' · '.$c->subject.($c->teacher_name ? ' · '.$c->teacher_name : ''),
                    'filed' => 'TLM: '.$c->tlmText().' · Participation: '.$c->participationLabel().($c->remarks ? ' · '.$c->remarks : ''),
                ];
            }
            if ($items) {
                $out['step4'] = ['title' => $steps[4]['title'], 'icon' => $steps[4]['icon'], 'items' => $items];
            }
        }

        if (isset($steps[7])) {
            $items = [];
            // uploaded photos, from the loaded evidence (the report page loads evidence.category)
            $photos = $i->evidence->filter(fn ($e) => $e->kind === 'photo' && $e->status === \App\Enums\EvidenceStatus::Uploaded)->sortBy('id');
            foreach ($photos as $p) {
                $dist = $p->hasLocation() ? $i->distanceFromSchool($p->latitude, $p->longitude) : null;
                $items['photo:'.$p->evidence_uid] = [
                    'label' => $p->caption ?: ($p->category?->label ?? 'Photo'),
                    'filed' => collect([$p->taken_at?->format('d M Y, h:i A'), $p->source === 'gallery' ? 'From gallery' : 'Camera',
                        $p->hasLocation() ? ($dist !== null ? ($dist < 1000 ? $dist.' m' : round($dist / 1000, 1).' km').' from school' : 'Geo-tagged') : 'No location'])->filter()->implode(' · '),
                    'photo' => $p,
                ];
            }
            if ($items) {
                $out['step7'] = ['title' => $steps[7]['title'], 'icon' => $steps[7]['icon'], 'items' => $items];
            }
        }

        return $out;
    }

    /** Step 2 with the two totals the report shows (Total students after TSI_02, Total teachers before TSI_04). */
    private static function withTotals(array $items, array $a): array
    {
        $n = fn (string $c) => is_numeric($a[$c] ?? null) ? (int) $a[$c] : 0;
        $out = [];
        foreach ($items as $k => $it) {
            if ($k === 'TSI_04') {
                $out['total:teachers'] = ['label' => 'Total teachers', 'filed' => (string) ($n('TSI_04') + $n('TSI_05') + $n('TSI_06') + $n('TSI_07') + $n('TSI_08')), 'number' => true];
            }
            $out[$k] = $it;
            if ($k === 'TSI_02') {
                $out['total:students'] = ['label' => 'Total students', 'filed' => (string) ($n('TSI_01') + $n('TSI_02')), 'number' => true];
            }
        }

        return $out;
    }

    /** Every checkable item key, in order. */
    public static function itemKeys(array $sections): array
    {
        return collect($sections)->flatMap(fn ($s) => array_keys($s['items']))->values()->all();
    }

    /** Whether an extra question is shown for these extra answers. */
    public static function shown(array $q, array $extra): bool
    {
        if (empty($q['show_if'])) {
            return true;
        }
        [$code, $values] = $q['show_if'];

        return in_array($extra[$code] ?? null, $values, true);
    }

    /**
     * Messages for a submit: every item checked, Not correct needs a remark, required extra questions answered, a
     * result (Verified only without Not correct items) and an overall remark unless Verified.
     *
     * @param  array<string, array{status?:?string, value?:?string, remark?:?string}>  $items
     * @param  array<string, mixed>  $extra
     * @return array<string, string> field => message
     */
    public static function submitErrors(array $sections, array $items, array $extra, ?string $result, ?string $overall): array
    {
        $err = [];
        $labels = collect($sections)->flatMap(fn ($s) => collect($s['items'])->map(fn ($it) => $it['label']))->all();
        $missing = 0;
        $incorrect = 0;
        foreach (self::itemKeys($sections) as $k) {
            $st = $items[$k]['status'] ?? null;
            if (! isset(self::STATUSES[$st])) {
                $missing++;
                $err['item.'.$k.'.status'] ??= 'Choose Correct, Not correct or Not checked.';
            } elseif ($st === 'incorrect') {
                $incorrect++;
                if (blank($items[$k]['remark'] ?? null)) {
                    $err['item.'.$k.'.remark'] = 'Write what is not correct for "'.mb_strimwidth($labels[$k] ?? $k, 0, 60, '…').'".';
                }
            }
        }
        if ($missing) {
            $err['items'] = $missing.' item(s) still need Correct, Not correct or Not checked.';
        }
        foreach (self::extra() as $code => $q) {
            if (! empty($q['required']) && self::shown($q, $extra) && blank($extra[$code] ?? null)) {
                $err['extra.'.$code] = 'Answer: '.$q['label'];
            }
        }
        if (($extra['VER_03'] ?? null) === 'yes' && blank($extra['VER_04'] ?? null) && blank($extra['VER_05'] ?? null)) {
            $err['extra.VER_04'] = 'Tick the TLM used, or write it under "Other TLM used".';
        }
        if (! isset(self::RESULTS[$result])) {
            $err['result'] = 'Choose the result of the verification.';
        } elseif ($result === 'verified' && $incorrect) {
            $err['result'] = 'Some items are Not correct: choose "Verified with corrections" or "Not verified".';
        }
        if ($result && $result !== 'verified' && blank($overall)) {
            $err['overall_remark'] = 'Write the overall remark.';
        }

        return $err;
    }
}
