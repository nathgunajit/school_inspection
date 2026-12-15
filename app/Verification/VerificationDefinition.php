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
 *
 * 10-12-2026: for a few hours new verifications were class monitoring only (MONITOR_PREFIX rows, below); rolled back the
 * same day: sections(), extra() and classrooms() are the form again; the cls: rows saved meanwhile are only shown.
 */
class VerificationDefinition
{
    /**
     * 10-12-2026 (round 6, user request "verify inspection: everything but the question section removed; the video call
     * verifies the school"): the form asks only the VER_xx questions and the result. The item checks and class ratings
     * are no longer asked or saved; rows saved before stay and are shown read only (verifications/show).
     */
    public static function questionsOnly(): bool
    {
        return (bool) config('inspection.verify_questions_only', true); // tests of the older item checks switch it off
    }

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

    /** 09-12-2026: VER_14 answers (stable keys). */
    public const SATISFACTION = ['satisfactory' => 'Satisfactory', 'needs_improvement' => 'Needs improvement', 'not_satisfactory' => 'Not satisfactory'];

    /**
     * 09-12-2026 (user request "review the CRCC's form on the call: satisfactory / not satisfactory, TLM list and ECCE list,
     * class room properly monitored as in the inspection"): each classroom observation of step 4 is rated by the VSK.
     * Stored as items with a null status (like the extra answers), keys stable like VER_xx:
     *   mon:{row_uid}  value = rating (CLASS_RATINGS), remark = remark / recommendation
     *   tlm:{row_uid}  value = JSON list of the TLM Master ids (FLN + ECCE) the VSK saw used
     */
    public const CLASS_RATINGS = ['satisfactory' => 'Satisfactory', 'not_satisfactory' => 'Not satisfactory'];

    /**
     * The classes to monitor (needs classroomObservations.tlmItems and school loaded).
     *
     * @return array<string, array{label:string, class:string, subject:string, teacher:?string, participation:string,
     *   participation_ok:bool, tlm_asked:bool, filed:array<int,int>, filed_text:string, remarks:?string,
     *   lists: array<string, array{label:string, short:string, icon:string, items: array<int,string>}>}>
     */
    public static function classrooms(Inspection $i): array
    {
        $offered = $i->classroomObservations->isEmpty() ? collect() : TlmItem::offeredFor($i->school?->category_id);
        $out = [];
        foreach ($i->classroomObservations as $c) {
            $asked = InspectionClassroomObservation::tlmAllowed($c->class);
            $lists = [];
            if ($asked) {
                foreach (TlmItem::LISTS as $key => $label) {
                    $mine = $offered->filter(fn (TlmItem $t) => ($t->list ?: 'fln') === $key && ($t->class === null || $t->class === $c->class))
                        ->merge($c->tlmItems->filter(fn (TlmItem $t) => ($t->list ?: 'fln') === $key)) // a filed item no longer offered stays listed
                        ->unique('id');
                    if ($mine->isNotEmpty()) {
                        $lists[$key] = ['label' => $label, 'short' => strtoupper($key), 'icon' => self::LIST_ICONS[$key] ?? 'bi-box',
                            'items' => $mine->mapWithKeys(fn (TlmItem $t) => [$t->id => $t->name.($t->code ? ' · '.$t->code : '')])->all()];
                    }
                }
            }
            $out[$c->row_uid] = [
                'label' => (InspectionClassroomObservation::CLASSES[$c->class] ?? $c->class).' · '.$c->subject,
                'class' => InspectionClassroomObservation::CLASSES[$c->class] ?? (string) $c->class,
                'subject' => (string) $c->subject,
                'teacher' => $c->teacher_name,
                'participation' => $c->participationLabel(),
                'participation_ok' => $c->participation === 'satisfactory',
                'tlm_asked' => $asked,
                'filed' => $c->tlm_used ? $c->tlmItems->pluck('id')->map(fn ($id) => (int) $id)->all() : [],
                'filed_text' => $c->tlmSummary(),
                'remarks' => $c->remarks,
                'lists' => $lists,
            ];
        }

        return $out;
    }

    public const LIST_ICONS = ['fln' => 'bi-book-half', 'ecce' => 'bi-balloon-heart'];

    /*
     * 10-12-2026 (user request "VSK inspection form: remove the questions for the inspection; add class monitoring,
     * subject, lesson, academic calendar, using any TLM and others for recommend"): the verification is class monitoring
     * only. The VSK adds a row per class watched on the call (the CRCC's filed classes are the starting rows). Each row is
     * one item cls:{row_uid} (status null, the row as JSON in value; the key is stable like VER_xx). The item checks,
     * the VER_xx questions and the mon: / tlm: ratings above stay only to show verifications saved before.
     * Later that day (user request "on VSK review the previous questions also, roll back") the form went back to the
     * item checks, VER_xx questions and class ratings; cls: rows saved meanwhile are only shown (monitorRows()).
     */
    public const MONITOR_PREFIX = 'cls:';

    public const CALENDAR = ['yes' => 'Yes', 'partly' => 'Partly', 'no' => 'No'];

    /** An empty monitoring row. */
    public static function blankRow(): array
    {
        return ['class' => null, 'subject' => null, 'lesson' => null, 'calendar' => null, 'tlm_used' => null, 'tlm' => [], 'tlm_other' => null, 'recommend' => null];
    }

    /** A row as one line of text (PDF, report): "Class II · Maths · Lesson: Numbers". */
    public static function rowTitle(array $r): string
    {
        return collect([InspectionClassroomObservation::CLASSES[$r['class'] ?? ''] ?? null, $r['subject'] ?? null])->filter()->implode(' · ') ?: 'Class';
    }

    /** The TLM of a row as text (names from $tlm = tlmOptions(), plus the other TLM). */
    public static function rowTlm(array $r, array $tlm): string
    {
        if (($r['tlm_used'] ?? null) !== 'yes') {
            return ($r['tlm_used'] ?? null) === 'no' ? 'No TLM used' : '—';
        }

        return collect($r['tlm'] ?? [])->map(fn ($id) => $tlm[(string) $id] ?? null)->filter()->push($r['tlm_other'] ?? null)->filter()->implode(', ') ?: 'Yes';
    }

    /** Every TLM id offered on a class card (the only ids a tlm:{uid} answer may keep). */
    public static function classTlmIds(array $class): array
    {
        return collect($class['lists'])->flatMap(fn ($l) => array_keys($l['items']))->map(fn ($id) => (int) $id)->all();
    }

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
            'VER_10' => ['label' => 'Are the photos of this school, taken on the inspection day?', 'type' => 'radio', 'options' => self::YN + ['not_sure' => 'Not sure'], 'required' => true, 'verify_only' => true],
            // 09-12-2026 (user request "satisfactory form fill"): the VSK's overall view of the inspection
            // 10-12-2026 (round 11, user request "Overall, is the inspection satisfactory?: a different colour, highlighted")
            'VER_14' => ['label' => 'Overall, is the inspection satisfactory?', 'type' => 'radio', 'required' => true,
                'options' => self::SATISFACTION, 'highlight' => true, 'verify_only' => true],
            // 10-12-2026 (round 10, user request "add questions on classroom monitoring, subject, academic calendar, lesson
            // plan and others recommended for school video verification"): new codes, never reused
            'VER_15' => ['label' => 'Was a class being taught shown on the call?', 'type' => 'radio', 'options' => self::YN, 'required' => true],
            // 11-12-2026 (round 14): VER_16–VER_19 are asked per class now (the obs: rows below), 'retired': no longer
            // asked, read or required; answers saved before still show. The codes are never reused.
            'VER_16' => ['label' => 'Class observed', 'type' => 'multi', 'show_if' => ['VER_15', ['yes']], 'retired' => true,
                'options' => ['pp' => 'Pre-primary'] + collect(range(1, 12))->mapWithKeys(fn ($n) => [(string) $n => 'Class '.$n])->all()],
            'VER_17' => ['label' => 'Subject being taught', 'type' => 'multi', 'show_if' => ['VER_15', ['yes']], 'retired' => true,
                'options' => self::SUBJECTS],
            'VER_18' => ['label' => "Did the teacher have a lesson plan / teacher's diary for today?", 'type' => 'radio', 'options' => self::YN,
                'show_if' => ['VER_15', ['yes']], 'required' => true, 'retired' => true],
            'VER_19' => ['label' => 'Were the children taking part (answering, writing, reading)?', 'type' => 'radio', 'show_if' => ['VER_15', ['yes']], 'required' => true, 'retired' => true,
                'options' => ['most' => 'Most children', 'some' => 'Some', 'few' => 'Few']],
            'VER_20' => ['label' => 'Is the lesson as per the academic calendar?', 'type' => 'radio', 'options' => self::YN + ['not_sure' => 'Not sure'], 'required' => true],
            'VER_21' => ['label' => 'Is the academic calendar / class timetable displayed?', 'type' => 'radio', 'options' => self::YN, 'required' => true],
            'VER_22' => ['label' => 'Were usable toilets (girls / boys) shown?', 'type' => 'radio', 'options' => ['yes' => 'Yes', 'partly' => 'Partly', 'no' => 'No'], 'required' => true],
            'VER_23' => ['label' => 'Was safe drinking water shown?', 'type' => 'radio', 'options' => self::YN, 'required' => true],
            'VER_24' => ['label' => 'Was the classroom clean, with enough light and seating?', 'type' => 'radio', 'options' => ['yes' => 'Yes', 'partly' => 'Partly', 'no' => 'No']],
            'VER_11' => ['label' => 'Action agreed with the CRCC', 'type' => 'textarea'],
            'VER_12' => ['label' => 'Follow up by', 'type' => 'date'],
            // 11-12-2026 (round 13, user request "some more questions during the video call verification, as an expert
            // education specialist would recommend"): new codes, never reused; optional
            'VER_25' => ['label' => 'Can the children read a short text at their class level? (ask one child to read)', 'type' => 'radio', 'options' => self::YPN_NA],
            'VER_26' => ['label' => 'Can the children do a simple sum at their class level? (ask one child)', 'type' => 'radio', 'options' => self::YPN_NA],
            'VER_27' => ['label' => "Did the teacher check the children's understanding (questions, oral or written check)?", 'type' => 'radio', 'options' => self::YPN_NA],
            'VER_28' => ['label' => 'Is the teaching activity-based / child-centred, not only lecture?', 'type' => 'radio', 'options' => self::YPN_NA],
            'VER_29' => ['label' => "Are the children's notebooks / workbooks checked by the teacher?", 'type' => 'radio', 'options' => self::YPN_NA],
            'VER_30' => ['label' => 'Is remedial or group work done for the children who lag behind?', 'type' => 'radio', 'options' => self::YPN_NA],
            'VER_31' => ['label' => "Is the classroom print-rich (charts, children's work displayed)?", 'type' => 'radio', 'options' => self::YPN_NA],
            'VER_32' => ['label' => 'Is there support / suitable seating for children with special needs (CWSN)?', 'type' => 'radio', 'options' => self::YPN_NA],
            'VER_33' => ['label' => 'Is the school safe for children (boundary wall, first-aid kit, safe building)?', 'type' => 'radio', 'options' => self::YPN_NA],
            'VER_34' => ['label' => 'Was the School Management Committee (SMC) meeting held this month (minutes shown)?', 'type' => 'radio', 'options' => self::YPN_NA],
            'VER_35' => ['label' => 'Key areas to improve', 'type' => 'multi', 'options' => ['fln' => 'Reading & maths (FLN)', 'pedagogy' => 'Teaching method',
                'tlm' => 'TLM use', 'attendance' => 'Attendance', 'mdm' => 'Mid-Day Meal', 'infra' => 'Infrastructure', 'records' => 'Registers & records', 'smc' => 'SMC / community']],
            'VER_36' => ['label' => 'Expert recommendation to the school', 'type' => 'textarea'],
            // 11-12-2026 (round 14, user request "follow up after the inspection and other school visits, same design, some
            // more questions"; choices: teachers & attendance, student learning, MDM & hygiene, follow-up of the last visit)
            'VER_37' => ['label' => 'Are the teachers present as per the posts sanctioned (teacher register shown)?', 'type' => 'radio', 'options' => self::YPN_NA],
            'VER_38' => ['label' => 'Did the school start on time (assembly, first period)?', 'type' => 'radio', 'options' => self::YPN_NA],
            'VER_39' => ['label' => 'Children present today', 'type' => 'radio', 'options' => ['high' => '75% or more', 'mid' => '50–75%', 'low' => 'Below 50%']],
            'VER_40' => ['label' => 'Did a child read / solve a sum on camera when asked?', 'type' => 'radio', 'options' => self::YPN_NA],
            'VER_41' => ['label' => 'Are the FLN workbooks used and checked?', 'type' => 'radio', 'options' => self::YPN_NA],
            'VER_42' => ['label' => 'Is there a plan for the weak children (Gunotsav / assessment follow-up)?', 'type' => 'radio', 'options' => self::YPN_NA],
            'VER_43' => ['label' => 'Is the meal as per the weekly menu, of good quality?', 'type' => 'radio', 'options' => self::YPN_NA],
            'VER_44' => ['label' => 'Is the kitchen clean and the food covered?', 'type' => 'radio', 'options' => self::YPN_NA],
            'VER_45' => ['label' => 'Do the children wash hands with soap before the meal?', 'type' => 'radio', 'options' => self::YPN_NA],
            'VER_46' => ['label' => 'Were the actions agreed on the last call / inspection done?', 'type' => 'radio', 'options' => self::YPN_NA],
            'VER_47' => ['label' => 'What is still pending?', 'type' => 'textarea', 'show_if' => ['VER_46', ['partly', 'no']]],
        ] + self::checklistQuestions();
    }

    /** 10-12-2026 (round 10): VER_17's subjects; 11-12-2026 (round 14) also the per-class subject (stable keys). */
    public const SUBJECTS = ['assamese' => 'Assamese', 'english' => 'English', 'maths' => 'Mathematics', 'evs' => 'EVS', 'science' => 'Science',
        'social' => 'Social Science', 'hindi' => 'Hindi', 'bodo' => 'Bodo', 'bengali' => 'Bengali', 'other' => 'Other'];

    /** The questions asked now (not retired); $forCall leaves out those about the filed inspection (verify_only). */
    public static function asked(bool $forCall = false): array
    {
        return array_filter(self::extra(), fn ($q) => empty($q['retired']) && ! ($forCall && ! empty($q['verify_only'])));
    }

    /**
     * 11-12-2026 (round 14, user request "classroom observation"; choice: a block per class): each class seen on the call is
     * one row: an item obs:{uid} of a verification (status null, the row as JSON in value) or one entry of
     * vsk_calls.answers['obs']. Field keys and answer keys are stable like VER_xx.
     */
    public const OBS_PREFIX = 'obs:';

    public const OBS_MAX = 10;

    public const OBS_REMARK_MAX = 300;

    /** field => [label, options] (the radio fields of a class row, in order) */
    public const OBS_FIELDS = [
        'teacher' => ['Teacher present', ['yes' => 'Yes', 'no' => 'No']],
        'lesson_plan' => ['Lesson plan / diary', ['yes' => 'Yes', 'partly' => 'Partly', 'no' => 'No']],
        'participation' => ['Children taking part', ['most' => 'Most', 'some' => 'Some', 'few' => 'Few']],
        'tlm' => ['TLM used', ['yes' => 'Yes', 'no' => 'No']],
        'learning' => ['Learning checked', ['yes' => 'Yes', 'partly' => 'Partly', 'no' => 'No']],
    ];

    /** Class keys for a row: Pre-primary, Class 1–12 (as VER_16). */
    public static function obsClasses(): array
    {
        return ['pp' => 'Pre-primary'] + collect(range(1, 12))->mapWithKeys(fn ($n) => [(string) $n => 'Class '.$n])->all();
    }

    /** An empty class row. */
    public static function blankObs(): array
    {
        return ['uid' => null, 'class' => null, 'subject' => null] + array_fill_keys(array_keys(self::OBS_FIELDS), null) + ['remark' => null];
    }

    /**
     * The posted class rows, cleaned: a valid uid (a new one when missing), known values only, empty rows dropped, at most
     * OBS_MAX rows. Keyed by uid, in the posted order.
     *
     * @return array<string, array>
     */
    public static function cleanObs(mixed $in): array
    {
        $out = [];
        if (! is_array($in)) {
            return $out;
        }
        $classes = self::obsClasses();
        foreach ($in as $row) {
            if (! is_array($row) || count($out) >= self::OBS_MAX) {
                continue;
            }
            $pick = fn ($v, array $opts) => is_string($v) && isset($opts[$v]) ? $v : null;
            $r = ['class' => $pick($row['class'] ?? null, $classes), 'subject' => $pick($row['subject'] ?? null, self::SUBJECTS)];
            foreach (self::OBS_FIELDS as $f => [, $opts]) {
                $r[$f] = $pick($row[$f] ?? null, $opts);
            }
            $remark = is_string($row['remark'] ?? null) ? trim($row['remark']) : '';
            $r['remark'] = $remark === '' ? null : mb_substr($remark, 0, self::OBS_REMARK_MAX);
            if (! array_filter($r, fn ($v) => $v !== null)) {
                continue; // an empty row
            }
            $uid = is_string($row['uid'] ?? null) && preg_match('/^[A-Za-z0-9-]{8,40}$/', $row['uid']) ? $row['uid'] : (string) \Illuminate\Support\Str::uuid();
            $out[$uid] = ['uid' => $uid] + $r;
        }

        return $out;
    }

    /** "Class II · Mathematics" for a class row. */
    public static function obsTitle(array $r): string
    {
        return collect([self::obsClasses()[$r['class'] ?? ''] ?? null, self::SUBJECTS[$r['subject'] ?? ''] ?? null])->filter()->implode(' · ') ?: 'Class';
    }

    /**
     * The posted extra answers, cleaned (only the given questions, only allowed values; a hidden question keeps no answer).
     * Shared by the Verify form and the Call room.
     */
    public static function readExtra(mixed $raw, array $tlm, array $questions): array
    {
        $raw = is_array($raw) ? $raw : [];
        $clean = fn ($s, int $max) => ($s = trim((string) $s)) === '' ? null : mb_substr($s, 0, $max);
        $extra = [];
        foreach ($questions as $code => $q) {
            $val = $raw[$code] ?? null;
            $extra[$code] = match ($q['type']) {
                'radio' => is_string($val) && isset($q['options'][$val]) ? $val : null,
                // 10-12-2026 (round 10): a multi with its own options, else the TLM Master (VER_04)
                'multi' => array_values(array_intersect(array_map('strval', (array) $val), array_map('strval', array_keys($q['options'] ?? $tlm)))),
                'date' => is_string($val) && preg_match('/^\d{4}-\d{2}-\d{2}$/', $val) && strtotime($val) ? $val : null,
                'textarea' => $clean(is_string($val) ? $val : null, self::REMARK_MAX),
                default => $clean(is_string($val) ? $val : null, self::VALUE_MAX),
            };
        }
        foreach ($questions as $code => $q) {
            if (! self::shown($q, $extra)) {
                $extra[$code] = null; // a hidden question keeps no answer
            }
        }

        return $extra;
    }

    /**
     * 11-12-2026 (round 14, "Follow-up of last visit"): what was agreed last time with this CRCC about this school: the
     * latest submitted verification's "Action agreed" (VER_11) for the school, else the outcome of the last completed call
     * with the CRCC about it. $exceptCall / $exceptVerification leave out the one being filled. One or two small queries.
     *
     * @return array{text: string, when: \Carbon\CarbonInterface|null, from: string}|null
     */
    public static function lastAgreed(?int $schoolId, int $crccId, ?int $exceptCall = null, ?int $exceptVerification = null): ?array
    {
        if ($schoolId) {
            $row = \Illuminate\Support\Facades\DB::table('inspection_verification_items as vi')
                ->join('inspection_verifications as v', 'v.id', '=', 'vi.verification_id')
                ->join('inspections as i', 'i.id', '=', 'v.inspection_id')
                ->where('i.school_id', $schoolId)->where('v.status', \App\Models\InspectionVerification::SUBMITTED)
                ->where('vi.item_key', 'VER_11')->whereNotNull('vi.value')
                ->when($exceptVerification, fn ($q) => $q->where('v.id', '!=', $exceptVerification))
                ->orderByDesc('v.submitted_at')->orderByDesc('v.id')
                ->first(['vi.value', 'v.submitted_at']);
            if ($row && filled($row->value)) {
                return ['text' => (string) $row->value, 'when' => $row->submitted_at ? \Illuminate\Support\Carbon::parse($row->submitted_at) : null, 'from' => 'verification'];
            }
        }
        $call = \App\Models\VskCall::query()->where('crcc_user_id', $crccId)->where('status', \App\Models\VskCall::COMPLETED)
            ->whereNotNull('outcome')->where('outcome', '!=', '')
            ->when($schoolId, fn ($q) => $q->where(fn ($w) => $w->where('school_id', $schoolId)
                ->orWhereIn('inspection_id', \App\Models\Inspection::query()->select('id')->where('school_id', $schoolId))))
            ->when($exceptCall, fn ($q) => $q->where('id', '!=', $exceptCall))
            ->orderByDesc('scheduled_at')->orderByDesc('id')->first(['id', 'outcome', 'scheduled_at']);

        return $call ? ['text' => (string) $call->outcome, 'when' => $call->scheduled_at, 'from' => 'call'] : null;
    }

    /** 11-12-2026 (round 13): Yes / Partly / No / N/A (the expert questions). */
    private const YPN_NA = ['yes' => 'Yes', 'partly' => 'Partly', 'no' => 'No', 'na' => 'N/A'];

    /**
     * 11-12-2026 (round 13, user request "Verify: the previous questions also, Yes / No / NA colourful"; choice: the Call room
     * checklist): CQ_01–CQ_08 of App\Verification\CallChecklist asked on the Verify page too (same stable codes, Yes / No /
     * N/A, optional). A new verification starts with the answers given in the Call room on the linked call.
     */
    public static function checklistQuestions(): array
    {
        return collect(CallChecklist::QUESTIONS)->map(fn ($q) => ['label' => $q[0], 'icon' => $q[1], 'type' => 'radio', 'options' => CallChecklist::ANSWERS])->all();
    }

    /**
     * 11-12-2026 (round 13, user request "Yes / No / NA colourful so that it is easy to understand"): the colour of an
     * answer chip by meaning: t-ok green, t-bad red, t-warn amber, t-na grey; '' for a neutral option.
     */
    public static function tone(string $option): string
    {
        return match ($option) {
            'yes', 'most', 'satisfactory', 'children_used', 'high' => 't-ok',
            'no', 'few', 'not_satisfactory', 'low' => 't-bad',
            'partly', 'some', 'not_sure', 'needs_improvement', 'mid' => 't-warn',
            'na', 'not_checked' => 't-na',
            default => '',
        };
    }

    /**
     * 10-12-2026 (round 10, user request "simple direct form, no Next"): the questions on one page in groups (title, icon,
     * codes); a code in no group falls into the last one.
     */
    public const GROUPS = [
        // 11-12-2026 (round 13): the Call room checklist first, then the expert groups
        'checklist' => ['Call checklist', 'bi-list-check', ['CQ_01', 'CQ_02', 'CQ_03', 'CQ_04', 'CQ_05', 'CQ_06', 'CQ_07', 'CQ_08']],
        'call' => ['On the call', 'bi-camera-video-fill', ['VER_01', 'VER_02']],
        // 11-12-2026 (round 14): teachers & attendance, MDM & hygiene and the follow-up of the last visit
        'teachers' => ['Teachers & attendance', 'bi-person-workspace', ['VER_37', 'VER_38', 'VER_39']],
        'class' => ['Classroom & teaching', 'bi-easel2-fill', ['VER_15', 'VER_16', 'VER_17', 'VER_18', 'VER_19', 'VER_28', 'VER_29', 'VER_30', 'VER_31']],
        'fln' => ['Learning levels (FLN)', 'bi-book-half', ['VER_25', 'VER_26', 'VER_27', 'VER_40', 'VER_41', 'VER_42']],
        'tlm' => ['Teaching material (TLM)', 'bi-palette-fill', ['VER_03', 'VER_04', 'VER_05', 'VER_06']],
        'academic' => ['Academic calendar', 'bi-calendar2-week-fill', ['VER_20', 'VER_21']],
        'facilities' => ['School facilities', 'bi-building-fill', ['VER_22', 'VER_23', 'VER_24']],
        'mdm' => ['Mid-Day Meal & hygiene', 'bi-egg-fried', ['VER_07', 'VER_13', 'VER_43', 'VER_44', 'VER_45']],
        'records' => ['Registers & photos', 'bi-journal-check', ['VER_08', 'VER_09', 'VER_10']],
        'safety' => ['Safety, inclusion & community', 'bi-shield-check', ['VER_32', 'VER_33', 'VER_34']],
        'followup' => ['Follow-up of last visit', 'bi-arrow-repeat', ['VER_46', 'VER_47']],
        'overall' => ['Overall', 'bi-patch-check-fill', ['VER_14', 'VER_35', 'VER_36', 'VER_11', 'VER_12']],
    ];

    /**
     * @param  array<string, array>|null  $questions  the questions to group (default: all, retired included, for showing)
     * @return array<string, array{title: string, icon: string, questions: array<string, array>}> the extra questions by group
     */
    public static function groupedExtra(?array $questions = null): array
    {
        $all = $questions ?? self::extra();
        $out = [];
        foreach (self::GROUPS as $k => [$title, $icon, $codes]) {
            if ($k === 'checklist') { // 15-12-2026 (round 34): every Call room question, in its groups' order
                $codes = collect(CallChecklist::grouped())->flatMap(fn ($g) => array_keys($g[2]))->all();
            }
            $out[$k] =['title' => $title, 'icon' => $icon, 'questions' => array_intersect_key($all, array_flip($codes))];
            // keep the GROUPS order inside a group
            $out[$k]['questions'] = array_replace(array_intersect_key(array_flip($codes), $out[$k]['questions']), $out[$k]['questions']);
            $all = array_diff_key($all, $out[$k]['questions']);
        }
        $out['overall']['questions'] += $all;

        return $out;
    }

    /** TLM Master options for VER_04 (the school category's FLN + ECCE items): id => label. */
    public static function tlmOptions(Inspection $i): array
    {
        return self::tlmOptionsFor($i->school?->category_id);
    }

    /** 11-12-2026 (round 14): the same for a school category (the Call room's school). */
    public static function tlmOptionsFor(?int $categoryId): array
    {
        return TlmItem::offeredFor($categoryId)->mapWithKeys(fn (TlmItem $t) => [(string) $t->id => $t->fullLabel()])->all();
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
    public static function submitErrors(array $sections, array $items, array $extra, ?string $result, ?string $overall, array $classes = [], array $classAnswers = []): array
    {
        $err = [];
        // 09-12-2026: every class rated; Not satisfactory needs a remark / recommendation
        $unrated = 0;
        foreach ($classes as $uid => $c) {
            $r = $classAnswers[$uid]['rating'] ?? null;
            if (! isset(self::CLASS_RATINGS[$r])) {
                $unrated++;
                $err['class.'.$uid.'.rating'] = 'Choose Satisfactory or Not satisfactory.';
            } elseif ($r === 'not_satisfactory' && blank($classAnswers[$uid]['remark'] ?? null)) {
                $err['class.'.$uid.'.remark'] = 'Write the remark / recommendation for '.$c['label'].'.';
            }
        }
        if ($unrated) {
            $err['classes'] = 'Rate every class: Satisfactory or Not satisfactory ('.$unrated.' left).';
        }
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
        foreach (self::asked() as $code => $q) {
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
