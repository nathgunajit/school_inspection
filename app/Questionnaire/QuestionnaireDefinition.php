<?php

namespace App\Questionnaire;

/**
 * The predefined inspection questionnaire, Version 2
 * (source: Documents/Modification of the ApplicationV1.docx; supersedes the PRD 8.3 v1 form).
 *
 * Question codes are permanent identifiers: never rename or reuse them.
 * v1 codes (GOV_*, CON_*, ATT_*, CLS_*, FIN_*) belong to legacy inspections and must not be reused.
 *
 * Question keys:
 *  code, label, type (radio|multi|select|text|textarea|number|date),
 *  options [value => label], required (bool),
 *  show_if [code, [values]], enable_if [code, [values]] (shown but disabled otherwise), required_if [code, [values]], required_unless [code, [values]],
 *  remarks_if [values] (remarks box shown; required unless remarks_optional), photo 'required'|'optional'|['required_if' => [values]], photo_category,
 *  document ['required_if' => [values], 'pdf_only' => bool, 'label' => string] (a document evidence row with this question_code, 28-11-2026)
 *
 * Steps 3–5 and 7 are repeating sections / evidence handled outside the question list.
 */
class QuestionnaireDefinition
{
    public const VERSION = 2;

    private const YN = ['yes' => 'Yes', 'no' => 'No'];
    private const SU = ['satisfactory' => 'Satisfactory', 'unsatisfactory' => 'Unsatisfactory'];

    /**
     * 08-12-2026 (user request "Fund Details hide in the inspection form and remove"): steps left out of the form,
     * the reports, the PDF and the blank form. Step keys are NOT renumbered (answers store their step number), so the
     * form has a gap: use 'no' (1, 2, 3…) to show a step number and nextStep() / prevStep() / lastStep() to move.
     * Stored fund rows (inspection_fund_positions) are kept, just not shown.
     */
    public const HIDDEN_STEPS = [5];

    /** The steps of the form, keyed by step number, each with 'no' = its position as shown to the officer. */
    public static function steps(): array
    {
        static $steps;
        if ($steps) {
            return $steps;
        }
        $all = [
            1 => ['key' => 'condition', 'title' => 'Condition of the School', 'short' => 'Condition', 'tab' => 'School Condition', 'icon' => 'bi-building'],
            2 => ['key' => 'strength', 'title' => "Teacher's & Student's Information", 'short' => 'Strength', 'tab' => 'Students & Teachers', 'icon' => 'bi-people'],
            3 => ['key' => 'absentee', 'title' => 'Teachers Absentee Form', 'short' => 'Absentee', 'tab' => 'Absent Teachers', 'icon' => 'bi-person-x'],
            4 => ['key' => 'classroom', 'title' => 'Class Room Performance', 'short' => 'Classroom', 'tab' => 'Classroom Observation', 'icon' => 'bi-easel'],
            5 => ['key' => 'fund', 'title' => 'Fund Received & Expenditure', 'short' => 'Fund', 'tab' => 'Fund Details', 'icon' => 'bi-cash-coin'], // hidden (HIDDEN_STEPS)
            6 => ['key' => 'governance', 'title' => 'School Governance', 'short' => 'Governance', 'tab' => 'School Governance', 'icon' => 'bi-diagram-3'],
            7 => ['key' => 'photos', 'title' => 'Photographs of School', 'short' => 'Photos', 'tab' => 'Photographs', 'icon' => 'bi-camera'],
        ];
        $steps = [];
        $no = 0;
        foreach ($all as $n => $s) {
            if (! in_array($n, self::HIDDEN_STEPS, true)) {
                $steps[$n] = $s + ['no' => ++$no];
            }
        }

        return $steps;
    }

    /** The last step of the form (Photographs). */
    public static function lastStep(): int
    {
        return array_key_last(self::steps());
    }

    /** The step after $step, or null after the last one. */
    public static function nextStep(int $step): ?int
    {
        $keys = array_keys(self::steps());
        $i = array_search($step, $keys, true);

        return $i === false ? null : ($keys[$i + 1] ?? null);
    }

    /** The step before $step, or null before the first one. */
    public static function prevStep(int $step): ?int
    {
        $keys = array_keys(self::steps());
        $i = array_search($step, $keys, true);

        return $i === false || $i === 0 ? null : $keys[$i - 1];
    }

    /** @return array<int, array<int, array>> step => questions */
    public static function questions(): array
    {
        static $cache;
        if ($cache) {
            return $cache;
        }

        $yn = fn (string $code, string $label, array $extra = []) => ['code' => $code, 'label' => $label, 'type' => 'radio', 'required' => true, 'options' => self::YN] + $extra;
        // 08-12-2026: Yes / No / Not Applicable (the labs of School Condition)
        $yna = fn (string $code, string $label) => ['code' => $code, 'label' => $label, 'type' => 'radio', 'required' => true, 'options' => self::YN + ['na' => 'Not Applicable']];
        $su = fn (string $code, string $label) => ['code' => $code, 'label' => $label, 'type' => 'radio', 'required' => true, 'options' => self::SU];
        $num = fn (string $code, string $label) => ['code' => $code, 'label' => $label, 'type' => 'number', 'required' => true];
        // Modification V9: optional count, shown as 0 and stored as 0 at submit when left blank
        $num0 = fn (string $code, string $label) => ['code' => $code, 'label' => $label, 'type' => 'number', 'required' => false, 'default' => 0, 'hint' => 'Enter 0 if none'];
        $reason = fn (string $code, string $label, string $parent) => ['code' => $code, 'label' => $label, 'type' => 'textarea',
            'show_if' => [$parent, ['no']], 'required_if' => [$parent, ['no']]];

        return $cache = [
            1 => [
                // Modification V9: no longer asked (hidden, not required). Codes kept so earlier answers stay readable.
                ['code' => 'BAS_PERSON_NAME', 'label' => 'Name of the person met at the school', 'type' => 'text', 'hidden' => true],
                ['code' => 'BAS_PERSON_DESIG', 'label' => 'Designation of the person met', 'type' => 'text', 'hidden' => true],
                // Modification V11 item 2: optional; Yes opens a remarks box (reports.network). Never pre-filled.
                // 25-11-2026: the remark is optional too (remarks_optional).
                // 28-11-2026: asked first, when the form starts; Yes adds the Declaration section at the end of the form (NET_02, step 7).
                ['code' => 'NET_01', 'label' => "Is there any internet or network connectivity issue in the school's area?", 'type' => 'radio', 'required' => false,
                    'options' => self::YN, 'remarks_if' => ['yes'], 'remarks_optional' => true,
                    'hint' => 'Tick Yes if the school has no internet / network now. You will then make a declaration at the end of the form.'],
                ['code' => 'CND_01', 'label' => 'Type of School Building', 'type' => 'radio', 'required' => true,
                    'options' => ['pucca' => 'Pucca', 'semi_pucca' => 'Semi Pucca', 'others' => 'Others']],
                $yn('CND_02', 'Boundary Wall'),
                // 08-12-2026 (Documents/School Condition.xlsx, codes CND_27–CND_40): items missing from the form, each at its place
                ['code' => 'CND_27', 'label' => 'Type of Boundary Wall', 'type' => 'radio',
                    'options' => ['full_covered' => 'Full covered', 'partially_covered' => 'Partially covered'],
                    // 09-12-2026: beside the question like its neighbours ("Partially covered" is past the 16-character inline limit)
                    'inline' => true,
                    'show_if' => ['CND_02', ['yes']], 'required_if' => ['CND_02', ['yes']]],
                $yn('CND_03', 'Functional Toilet for Girls'),
                $yn('CND_04', 'Running Water Facility in Girls Toilet'),
                $yn('CND_05', 'Functional Toilet for Boys'),
                $yn('CND_06', 'Running Water Facility in Boys Toilet'),
                $yn('CND_28', 'CWSN Toilet available'),
                $yn('CND_07', 'Safe Drinking Water Facility'),
                $yn('CND_29', 'Playground available on the school premises'),
                $yn('CND_30', 'Kitchen Shed available'),
                $yn('CND_08', 'Electricity'),
                $yn('CND_09', 'External Electrification'),
                $yn('CND_10', 'Internal Electrification'),
                $yn('CND_31', 'Solar Power available'),
                $num('CND_32', 'Number of existing classrooms'),
                // 14-12-2026 (V17 item 4, "Remove this – Total furniture / desk-benches available"): no longer asked (hidden,
                // not required). The code is kept so earlier answers stay readable; the furniture count now comes from
                // Seating Arrangement (TSI_03), which the Infrastructure Survey fills (InfraSurveyPrefill).
                ['code' => 'CND_33', 'label' => 'Total furniture / desk-benches available', 'type' => 'number', 'hidden' => true],
                $yn('CND_11', 'Adequate Number of Classrooms'),
                $yn('CND_12', 'Requirement of ACR (Additional Classroom)'),
                $yn('CND_13', 'Land Availability'),
                $yn('CND_14', 'Classrooms having Black Board'),
                $yn('CND_15', 'School Sign Board'),
                $yn('CND_34', 'Ramp available'),
                // 08-12-2026: asked when there is a ramp (was always asked)
                $yn('CND_16', 'Does the School have Ramp with Rails', ['enable_if' => ['CND_34', ['yes']], 'required' => false, 'required_if' => ['CND_34', ['yes']]]),
                $yn('CND_17', 'Internet Facility'),
                $yn('CND_18', 'Internet is Functional', ['enable_if' => ['CND_17', ['yes']], 'required' => false, 'required_if' => ['CND_17', ['yes']]]),
                $yn('CND_19', 'ICT Lab'),
                $yn('CND_20', 'ICT Lab is Functional', ['enable_if' => ['CND_19', ['yes']], 'required' => false, 'required_if' => ['CND_19', ['yes']]]),
                $yn('CND_21', 'Vocational Education'),
                $yn('CND_22', 'Smart Classroom'),
                $yn('CND_23', 'Tele Education'),
                $yn('CND_24', 'Does the School have Tinkering Lab'),
                ['code' => 'CND_25', 'label' => 'Implementing Agency of Tinkering Lab', 'type' => 'radio',
                    'options' => ['niti_aayog' => 'NITI Aayog', 'samagra_shiksha' => 'Samagra Shiksha', 'na' => 'Not Applicable'],
                    'show_if' => ['CND_24', ['yes']], 'required_if' => ['CND_24', ['yes']]],
                ['code' => 'CND_26', 'label' => 'Tinkering Lab is Functional', 'type' => 'radio',
                    'options' => ['yes' => 'Yes', 'no' => 'No', 'na' => 'Not Applicable'],
                    'show_if' => ['CND_24', ['yes']], 'required_if' => ['CND_24', ['yes']]],
                $yn('CND_35', 'Library Room available'),
                $yn('CND_36', 'Library Corner available'),
                // labs: every school answers; Not Applicable for schools without the classes (08-12-2026, user decision)
                $yna('CND_37', 'Integrated Science Lab available'),
                $yna('CND_38', 'Biology Lab available'),
                $yna('CND_39', 'Chemistry Lab available'),
                $yna('CND_40', 'Physics Lab available'),
            ],

            2 => [
                $num('TSI_01', 'Number of Students Present'),
                $num('TSI_02', 'Number of Students Absent'),
                $num('TSI_03', 'Seating Arrangement of the Students (number of benches/desks)'),
                $num('TSI_04', 'Number of Regular Teachers'),
                $num0('TSI_05', 'Number of Contractual Teachers'),
                $num0('TSI_06', 'Number of SSA Teachers'),
                $num0('TSI_07', 'Total Number of Provincialised Tutors'),
                $num0('TSI_08', 'Total Number of Tutors Newly Accorded'),
                $num('TSI_09', 'Number of Tutors/Teachers Present on the day of Inspection'),
                $num0('TSI_10', 'Number of Male Trained Teachers'),
                $num0('TSI_11', 'Number of Male Untrained Teachers'),
                $num0('TSI_12', 'Number of Female Trained Teachers'),
                $num0('TSI_13', 'Number of Female Untrained Teachers'),
                // V10 totals, rolled back on 21-11-2026: no longer asked (hidden, no default). Codes kept so answers saved meanwhile stay readable.
                ['code' => 'TSI_14', 'label' => 'Total Number of Trained Teachers', 'type' => 'number', 'hidden' => true],
                ['code' => 'TSI_15', 'label' => 'Total Number of Untrained Teachers', 'type' => 'number', 'hidden' => true],
            ],

            // Step 3 follows step 2: absent = Total teachers - Present (TSI_09); that many absent rows are required, none when 0 (InspectionValidator).
            // ABS_00 ("all teachers present" tick) is no longer asked since 21-11-2026; kept hidden so older drafts / reports stay readable.
            3 => [
                ['code' => 'ABS_00', 'label' => 'No absent teacher today (all teachers present)', 'type' => 'multi',
                    'options' => ['yes' => 'All teachers present'], 'hidden' => true],
            ],
            4 => [],
            5 => [],

            6 => [
                ['code' => 'GOVR_01', 'label' => 'Method of Teaching', 'type' => 'radio', 'required' => true,
                    'options' => ['conventional' => 'Conventional', 'non_conventional' => 'Non-Conventional']],
                $yn('GOVR_02', 'SMDC/SMC Formed'),
                $reason('GOVR_03', 'Reason for not forming SMDC/SMC', 'GOVR_02'),
                $yn('GOVR_04', 'Monthly Sitting of SMC/SMDC', ['show_if' => ['GOVR_02', ['yes']], 'required' => false, 'required_if' => ['GOVR_02', ['yes']]]),
                $yn('GOVR_05', 'Morning Assembly'),
                $yn('GOVR_06', 'Free Text Book Received'),
                $reason('GOVR_07', 'Reason for not receiving Free Text Books', 'GOVR_06'),
                $yn('GOVR_08', 'Free Uniform Received'),
                $reason('GOVR_09', 'Reason for not receiving Free Uniform', 'GOVR_08'),
                $su('GOVR_10', 'School Cleanliness'),
                $yn('GOVR_11', 'Organic Kitchen Garden'),
                $yn('GOVR_12', 'Mid-Day Meal on regular basis'),
                $reason('GOVR_13', 'If irregular or not provided, state the reason with due specification', 'GOVR_12'),
                $yn('GOVR_14', 'Separate & Hygienic Kitchen is available'),
                $yn('GOVR_15', 'Hygienic uniform worn by the Cook-cum-Helper'),
                $yn('GOVR_16', 'Regular Health Check-up of Students'),
                $yn('GOVR_17', 'Health Check-up of Cook-cum-Helper'),
                $yn('GOVR_18', 'Fire Extinguisher is available'),
                $yn('GOVR_19', 'Availability of Sports Items'),
                $su('GOVR_20', 'Record Keeping System of the School'),
                $su('GOVR_21', 'Administration'),
                $su('GOVR_22', 'Attendance'),
                $su('GOVR_23', 'Accounting System'),
                $su('GOVR_24', 'TLM'),
            ],

            // 28-11-2026: Declaration section at the end (shown only when NET_01 = Yes): the officer ticks the declaration and
            // attaches the declaration form signed by the Block / District officer as a PDF (document evidence, question_code NET_02).
            // Never pre-filled. Rendered after the photographs (step.blade.php), not with the photo questions.
            7 => [
                ['code' => 'NET_02', 'label' => 'Declaration: there was no internet / network at the school during this inspection; the details in this form are true, and the declaration signed by the Block / District officer is attached',
                    'type' => 'multi', 'options' => ['agree' => 'I declare'],
                    'show_if' => ['NET_01', ['yes']], 'required_if' => ['NET_01', ['yes']],
                    'document' => ['required_if' => ['agree'], 'pdf_only' => true, 'label' => 'Signed declaration (PDF)', 'signature_check' => true], // 05-12-2026: signature checked + no reused file
                    'hint' => 'Download the declaration form (it holds everything you entered), get it signed by the Block / District officer, then attach the scanned PDF'],
            ],
        ];
    }

    /** Flat map code => question (with 'step'). */
    public static function all(): array
    {
        static $flat;
        if ($flat) {
            return $flat;
        }
        $flat = [];
        foreach (self::questions() as $step => $qs) {
            foreach ($qs as $q) {
                $flat[$q['code']] = $q + ['step' => $step];
            }
        }

        return $flat;
    }

    public static function find(string $code): ?array
    {
        return self::all()[$code] ?? null;
    }

    public static function optionLabel(string $code, mixed $value): string
    {
        $q = self::find($code);
        if ($value === null || $value === '' || $value === []) {
            return '—';
        }
        if (! empty($q['options'])) {
            return collect((array) $value)->map(fn ($v) => $q['options'][$v] ?? $v)->implode(', ');
        }

        return is_array($value) ? implode(', ', $value) : (string) $value;
    }

    /**
     * Presentation only, shared by the wizard and the paper form (23-11-2026), so both follow the same questions.
     * Short guidance per step.
     */
    public const STEP_INTROS = [
        1 => 'Check the school building and facilities.',
        2 => 'Enter today\'s numbers. Use − / + or type the figure. Leave 0 where there are none.',
        3 => 'Add the details of each teacher absent today. The number comes from step 2 (Total teachers − Present).',
        4 => 'Observe at least one class and record how it was taught.',
        5 => 'Optional: choose a year, then enter amounts in lakh (e.g. .2 = 0.20).',
        6 => 'Record how the school is run, then add up to three suggestions.',
        7 => 'Take or upload the four required photographs.',
    ];

    /** Paper form wording where the app guidance does not fit paper (else STEP_INTROS is printed). */
    public const PAPER_INTROS = [
        2 => 'Write today\'s numbers in the boxes. Write 0 where there are none. The shaded boxes are totals: add them up and write the result.',
        3 => 'Absent teachers = Total teachers − Teachers present (section 2). Write one row per absent teacher; tick the type and write the reason code.',
        4 => 'Record at least one classroom. Tick the boxes; if TLM was used, write the FLN and / or ECCE TLM items.',
        5 => 'Optional. Amounts in lakh (e.g. 1.25 = ₹1,25,000). One block per financial year.',
        7 => 'Photos are taken in the app (camera or gallery). Tick each one once taken:',
    ];

    /** Group headings shown before a question code: code => [title, Bootstrap icon]. */
    public const GROUPS = [
        'CND_01' => ['Building & basic facilities', 'bi-building'],
        'CND_08' => ['Electricity & classrooms', 'bi-lightning-charge'],
        'CND_17' => ['Digital learning & labs', 'bi-pc-display'],
        'CND_35' => ['Library & science labs', 'bi-book'], // 08-12-2026
        'NET_01' => ['Network at the school', 'bi-wifi-off'], // V11
        'TSI_01' => ['Students', 'bi-backpack'],
        'TSI_04' => ['Teachers & tutors', 'bi-person-workspace'],
        'TSI_10' => ['Trained / untrained teachers', 'bi-mortarboard'],
        'GOVR_01' => ['Teaching & SMC', 'bi-people'],
        'GOVR_05' => ['Assembly & entitlements', 'bi-book'],
        'GOVR_10' => ['Cleanliness, MDM & health', 'bi-heart-pulse'],
        'GOVR_18' => ['Safety & sports', 'bi-shield-check'],
        'GOVR_20' => ['Records & administration', 'bi-folder2-open'],
    ];

    /**
     * Step 2 automatic totals (display only, nothing is stored), placed by question code:
     * `before` a code or `after` it. The wizard shows them live; the paper form prints a box to calculate and write.
     * Each item: key, label, formula, and `cells` (sub-totals written separately).
     */
    public const CALC_BOXES = [
        ['after' => 'TSI_02', 'key' => 'students', 'label' => 'Total students', 'formula' => 'Present + Absent'],
        ['before' => 'TSI_04', 'key' => 'teachers', 'label' => 'Total teachers', 'formula' => 'Regular + Contractual + SSA + Provincialised + Newly accorded tutors', 'highlight' => true],
        ['after' => 'TSI_13', 'key' => 'breakdown', 'label' => 'Total trained / untrained teachers', 'formula' => 'must be equal to Total teachers', 'cells' => [
            'trained' => ['Total trained', 'Male trained + Female trained'],
            'untrained' => ['Total untrained', 'Male untrained + Female untrained'],
            'male' => ['Total male', 'Male trained + Male untrained'],
            'female' => ['Total female', 'Female trained + Female untrained'],
        ]],
        ['after' => 'TSI_13', 'key' => 'absent', 'label' => 'Teachers absent today', 'formula' => 'Total teachers − Present · details of each absent teacher in step / section 3', 'highlight' => true],
    ];

    /** CALC_BOXES placed `before` / `after` a question code. */
    public static function calcBoxes(string $position, string $code): array
    {
        return array_values(array_filter(self::CALC_BOXES, fn ($b) => ($b[$position] ?? null) === $code));
    }

    /** Step 2 codes that make up Total teachers (regular, contractual, SSA, provincialised, newly accorded). */
    public const TEACHER_TOTAL_CODES = ['TSI_04', 'TSI_05', 'TSI_06', 'TSI_07', 'TSI_08'];

    /** Step 2 breakdown: male trained, male untrained, female trained, female untrained. */
    public const TEACHER_BREAKDOWN_CODES = ['TSI_10', 'TSI_11', 'TSI_12', 'TSI_13'];

    /** V10 totals (total trained, total untrained), rolled back on 21-11-2026: hidden, read only for answers saved meanwhile. */
    public const TOTALS_ONLY_CODES = ['TSI_14', 'TSI_15'];

    /** Codes whose blank answer counts as a default value (Modification V9: TSI_05..TSI_13 = 0). */
    public static function defaults(): array
    {
        return collect(self::all())->filter(fn ($q) => array_key_exists('default', $q))->map(fn ($q) => $q['default'])->all();
    }

    /** Answers with the blank default codes filled in. */
    public static function withDefaults(array $answers): array
    {
        foreach (self::defaults() as $code => $default) {
            if (! isset($answers[$code]) || $answers[$code] === '') {
                $answers[$code] = $default;
            }
        }

        return $answers;
    }

    /** Teaching staff total from step 2 (regular + contractual + SSA + tutors); blank optional codes count as 0. */
    public static function totalTeachers(array $answers): ?int
    {
        $answers = self::withDefaults($answers);
        $vals = array_map(fn ($c) => $answers[$c] ?? null, self::TEACHER_TOTAL_CODES);
        if (in_array(null, $vals, true) || in_array('', $vals, true)) {
            return null;
        }

        return array_sum(array_map('intval', $vals));
    }

    /**
     * True for an inspection answered while V10's totals were asked (21-11-2026, rolled back the same day):
     * it has TSI_14 / TSI_15 and no male / female count above 0 (a submit stores blank TSI_10..13 as 0).
     */
    public static function totalsOnlyBreakdown(array $answers): bool
    {
        $has = fn ($c) => isset($answers[$c]) && $answers[$c] !== '' && $answers[$c] !== null;
        if (! $has('TSI_14') && ! $has('TSI_15')) {
            return false;
        }
        foreach (self::TEACHER_BREAKDOWN_CODES as $c) {
            if ($has($c) && (int) $answers[$c] !== 0) {
                return false;
            }
        }

        return true;
    }

    /** Step 2 breakdown codes shown on the report: the male / female split, or the V10 totals for such an inspection. */
    public static function shownBreakdownCodes(array $answers): array
    {
        return self::totalsOnlyBreakdown($answers) ? self::TOTALS_ONLY_CODES : self::TEACHER_BREAKDOWN_CODES;
    }

    /**
     * Trained / untrained and male / female sums of the step 2 breakdown (blank = 0, TSI_10..13 default to 0).
     * Both pairs add up the same four numbers, so `sum` must not be more than Total teachers.
     * `split` is false only for a V10 totals-only inspection (TSI_14 / TSI_15): male / female are then null.
     *
     * @return array{trained:int, untrained:int, male:?int, female:?int, sum:int, split:bool}|null
     */
    public static function teacherBreakdown(array $answers): ?array
    {
        if (self::totalsOnlyBreakdown($answers)) {
            $t = is_numeric($answers['TSI_14'] ?? null) ? (int) $answers['TSI_14'] : 0;
            $u = is_numeric($answers['TSI_15'] ?? null) ? (int) $answers['TSI_15'] : 0;

            return ['trained' => $t, 'untrained' => $u, 'male' => null, 'female' => null, 'sum' => $t + $u, 'split' => false];
        }

        $answers = self::withDefaults($answers); // blank trained / untrained counts are 0
        $v = [];
        foreach (self::TEACHER_BREAKDOWN_CODES as $c) {
            $x = $answers[$c] ?? null;
            if ($x === null || $x === '' || ! is_numeric($x)) {
                return null;
            }
            $v[$c] = (int) $x;
        }

        return [
            'trained' => $v['TSI_10'] + $v['TSI_12'],
            'untrained' => $v['TSI_11'] + $v['TSI_13'],
            'male' => $v['TSI_10'] + $v['TSI_11'],
            'female' => $v['TSI_12'] + $v['TSI_13'],
            'sum' => array_sum($v),
            'split' => true,
        ];
    }

    /** Total students = present (TSI_01) + absent (TSI_02); null until both are entered. */
    public static function totalStudents(array $answers): ?int
    {
        $p = $answers['TSI_01'] ?? null;
        $a = $answers['TSI_02'] ?? null;

        return ($p === null || $p === '' || $a === null || $a === '') ? null : (int) $p + (int) $a;
    }

    /** Colour tone of a choice answer: tone-good / tone-mid / tone-bad (presentation only). */
    public static function tone(mixed $value): string
    {
        return match (true) {
            in_array($value, ['unsatisfactory', 'not_available', 'not_received', 'not_held', 'no', 'poor', 'expired', 'inadequate'], true) => 'tone-bad',
            in_array($value, ['satisfactory', 'some', 'irregular', 'partly', 'needs_improvement', 'not_in_use', 'cook_absent'], true) => 'tone-mid',
            in_array($value, ['good', 'very_good', 'yes', 'all', 'monthly', 'daily', 'valid', 'adequate', 'in_use'], true) => 'tone-good',
            default => '',
        };
    }
}
