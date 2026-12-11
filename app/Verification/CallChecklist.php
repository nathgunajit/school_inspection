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
    ];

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
