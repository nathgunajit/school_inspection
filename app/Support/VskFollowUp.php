<?php

namespace App\Support;

use App\Questionnaire\QuestionnaireDefinition as Q;

/**
 * 09-12-2026: the questions a VSK user may add a follow-up detail to: those the CRCC answered with a "bad" tone
 * (No, Unsatisfactory, Not available, ...; QuestionnaireDefinition::tone()), in questionnaire order.
 */
class VskFollowUp
{
    /** @return array<string, array{label:string, answer:string, step:int}> code => question */
    public static function questions(array $answers): array
    {
        $out = [];
        foreach (Q::all() as $code => $q) {
            $v = $answers[$code] ?? null;
            if (! empty($q['hidden']) || ! is_scalar($v) || Q::tone($v) !== 'tone-bad') {
                continue;
            }
            $out[$code] = ['label' => $q['label'], 'answer' => Q::optionLabel($code, $v), 'step' => (int) $q['step']];
        }

        return $out;
    }
}
