<?php

namespace App\Verification;

/**
 * 10-12-2026 (user request "VSK: video call on one side, a query form on the other during the inspection on the video
 * call"; choice: a fixed question checklist): the questions the VSK user asks the CRCC on every call, answered Yes / No /
 * N/A with a short remark, saved with the call (vsk_calls.checklist: {"CQ_01": {"a": "yes", "r": "…"}}).
 * The codes are stable like question codes: never rename or reuse one; add new ones at the end.
 */
final class CallChecklist
{
    public const QUESTIONS = [
        'CQ_01' => ['Is the Head Teacher present?', 'bi-person-badge'],
        'CQ_02' => ['Are the teachers present as per the register?', 'bi-people'],
        'CQ_03' => ['Are the classes running now?', 'bi-easel'],
        'CQ_04' => ['Is the students\' attendance as per the register?', 'bi-card-checklist'],
        'CQ_05' => ['Is the Mid-day Meal being served / prepared?', 'bi-egg-fried'],
        'CQ_06' => ['Are the toilets clean and usable?', 'bi-droplet-half'],
        'CQ_07' => ['Is drinking water available?', 'bi-cup-straw'],
        'CQ_08' => ['Is TLM being used in the class?', 'bi-palette'],
        // 15-12-2026 (round 34, user request "more relevant questions for the video call: classroom, subject lesson,
        // academic, classroom activity, TLM used"): appended, shown in GROUPS
        'CQ_09' => ['Is the classroom clean, airy and well lit?', 'bi-lightbulb'],
        'CQ_10' => ['Are the students seated properly (benches / mats)?', 'bi-grid-3x3-gap'],
        'CQ_11' => ['Is the blackboard / whiteboard being used?', 'bi-easel2'],
        'CQ_12' => ['Are the students attentive and disciplined?', 'bi-emoji-smile'],
        'CQ_13' => ['Is the subject taught as per the class routine?', 'bi-calendar-check'],
        'CQ_14' => ['Has the teacher prepared a lesson plan / teacher diary?', 'bi-journal-text'],
        'CQ_15' => ['Is the lesson being taught as per the syllabus?', 'bi-book'],
        'CQ_16' => ['Does the teacher explain clearly and ask the students questions?', 'bi-chat-left-text'],
        'CQ_17' => ['Is the lesson on track with the Academic Calendar?', 'bi-calendar2-week'],
        'CQ_18' => ['Are the notebooks / homework checked by the teacher?', 'bi-journal-check'],
        'CQ_19' => ['Is a unit test / assessment held as scheduled?', 'bi-clipboard-check'],
        'CQ_20' => ['Can the students read and do simple sums at their class level (FLN)?', 'bi-book-half'],
        'CQ_21' => ['Is there an activity-based / group activity in the class?', 'bi-people-fill'],
        'CQ_22' => ['Do the students answer and take part in the activity?', 'bi-hand-index-thumb'],
        'CQ_23' => ['Do CWSN / weaker students get extra support?', 'bi-universal-access'],
        'CQ_24' => ['Is TLM displayed in the classroom (charts, models, print-rich walls)?', 'bi-easel3'],
        'CQ_25' => ['Is teacher-made / low-cost TLM in use?', 'bi-tools'],
        'CQ_26' => ['Is the TLM kit / ECCE material available and used?', 'bi-box-seam'],
    ];

    /** 15-12-2026 (round 34): the checklist in groups (key => [title, icon, codes]); a code in no group falls into the last one. */
    public const GROUPS = [
        'school' => ['School & attendance', 'bi-building', ['CQ_01', 'CQ_02', 'CQ_03', 'CQ_04', 'CQ_05', 'CQ_06', 'CQ_07']],
        'classroom' => ['Classroom', 'bi-door-open', ['CQ_09', 'CQ_10', 'CQ_11', 'CQ_12']],
        'lesson' => ['Subject & lesson', 'bi-book', ['CQ_13', 'CQ_14', 'CQ_15', 'CQ_16']],
        'academic' => ['Academic', 'bi-mortarboard', ['CQ_17', 'CQ_18', 'CQ_19', 'CQ_20']],
        'activity' => ['Classroom activity', 'bi-people-fill', ['CQ_21', 'CQ_22', 'CQ_23']],
        'tlm' => ['TLM used', 'bi-palette', ['CQ_08', 'CQ_24', 'CQ_25', 'CQ_26']],
    ];

    /**
     * The groups with their questions in order: key => [title, icon, [code => [question, icon]]]. Every code of QUESTIONS
     * appears once; one in no group is added to the last group.
     *
     * @return array<string, array{0: string, 1: string, 2: array<string, array{0: string, 1: string}>}>
     */
    public static function grouped(): array
    {
        $out = [];
        $seen = [];
        foreach (self::GROUPS as $key => [$title, $icon, $codes]) {
            $qs = [];
            foreach ($codes as $c) {
                if (isset(self::QUESTIONS[$c]) && ! isset($seen[$c])) {
                    $qs[$c] = self::QUESTIONS[$c];
                    $seen[$c] = true;
                }
            }
            $out[$key] = [$title, $icon, $qs];
        }
        if ($rest = array_diff_key(self::QUESTIONS, $seen)) {
            $out[array_key_last($out)][2] += $rest;
        }

        return $out;
    }

    public const ANSWERS = ['yes' => 'Yes', 'no' => 'No', 'na' => 'N/A'];

    public const REMARK_MAX = 300;

    /**
     * Keep the known codes and answers only; a remark is trimmed and cut to REMARK_MAX. Unanswered questions without a
     * remark are dropped.
     *
     * @return array<string, array{a: ?string, r: string}>
     */
    public static function clean(mixed $input): array
    {
        $out = [];
        if (! is_array($input)) {
            return $out;
        }
        foreach (self::QUESTIONS as $code => $_) {
            $row = $input[$code] ?? null;
            if (! is_array($row)) {
                continue;
            }
            $a = is_string($row['a'] ?? null) && isset(self::ANSWERS[$row['a']]) ? $row['a'] : null;
            $r = is_string($row['r'] ?? null) ? mb_substr(trim($row['r']), 0, self::REMARK_MAX) : '';
            if ($a !== null || $r !== '') {
                $out[$code] = ['a' => $a, 'r' => $r];
            }
        }

        return $out;
    }

    /** @return array<string, int> counts per answer (yes / no / na), only those above zero */
    public static function counts(?array $saved): array
    {
        $n = array_fill_keys(array_keys(self::ANSWERS), 0);
        foreach (self::clean($saved ?? []) as $row) {
            if ($row['a']) {
                $n[$row['a']]++;
            }
        }

        return array_filter($n);
    }

    /** "6 Yes · 1 No · 1 N/A", or '' when nothing is answered. */
    public static function summary(?array $saved): string
    {
        return collect(self::counts($saved))->map(fn ($n, $a) => $n.' '.self::ANSWERS[$a])->implode(' · ');
    }
}
