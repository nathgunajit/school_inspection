<?php

namespace App\Services;

use App\Models\Inspection;
use App\Models\InfraSurvey;
use App\Questionnaire\InspectionValidator;
use App\Questionnaire\QuestionnaireDefinition as Q;
use Illuminate\Support\Facades\DB;

/**
 * 14-12-2026 (V17 item 6, "Auto Populated the infra_surveys table to School inspections Form Question"): a new
 * inspection takes the school's Infrastructure Survey answers (infra_surveys, imported by `infra:import`) for the
 * 18 questions the document maps.
 *
 * User decision: the last inspection comes first. InspectionPrefill runs before this, and the survey fills only the
 * mapped questions that are still empty (on a school's first inspection, all of them). The codes filled are kept
 * in inspections.infra_filled, so the wizard marks them "From Infrastructure Survey".
 * Only a brand-new draft is filled. The survey is read, never changed. It is not an inspection, so
 * InspectionVisibility does not apply.
 */
class InfraSurveyPrefill
{
    /** Question code => infra_surveys column (V17 table). */
    public const MAP = [
        'CND_32' => 'existing_classrooms',
        'CND_03' => 'girls_toilet',
        'CND_05' => 'boys_toilet',
        'CND_28' => 'cwsn_toilet',
        'CND_31' => 'solar',
        'CND_08' => 'electricity',
        'CND_35' => 'library_room',
        'CND_36' => 'library_corner',
        'CND_37' => 'integrated_science_lab',
        'CND_38' => 'biology_lab',
        'CND_39' => 'chemistry_lab',
        'CND_40' => 'physics_lab',
        'CND_07' => 'drinking_water',
        'CND_02' => 'boundary_wall',
        'CND_34' => 'ramp',
        'CND_30' => 'kitchen_shed',
        'CND_27' => 'boundary_wall_type',
        'TSI_03' => 'furniture_count',
    ];

    /** The survey's boundary wall types that match a form option; anything else ("Others") is not filled. */
    public const WALL_TYPES = ['fully covered' => 'full_covered', 'full covered' => 'full_covered', 'partially covered' => 'partially_covered'];

    /** @return int number of answers filled from the survey */
    public function apply(Inspection $new): int
    {
        $survey = InfraSurvey::where('school_id', $new->school_id)->first();
        if (! $survey) {
            return 0;
        }

        return DB::transaction(function () use ($new, $survey) {
            $answers = $new->answers()->get()->keyBy('question_code');
            $map = $answers->map(fn ($a) => $a->value)->all(); // fresh from the database (InspectionPrefill just wrote some)
            $filled = [];

            // CND_27 last: it is asked only when the boundary wall (CND_02, maybe just filled) is Yes
            foreach (self::MAP as $code => $col) {
                $q = Q::find($code);
                if (! $q || ! empty($q['hidden']) || $answers->has($code)) {
                    continue;
                }
                $value = $this->value($code, $survey->{$col});
                if ($value === null) {
                    continue;
                }
                $map[$code] = $value;
                if (! InspectionValidator::visible($q, $map) || ! InspectionValidator::enabled($q, $map)) {
                    unset($map[$code]);
                    continue;
                }
                $new->answers()->create(['step' => $q['step'], 'question_code' => $code, 'value' => $value]);
                $filled[] = $code;
            }

            if ($filled) {
                $new->forceFill(['infra_filled' => $filled])->save();
                AuditLogger::log('inspection_infra_prefilled', $new, ['udise' => $survey->udise_code, 'answers' => count($filled), 'codes' => $filled]);
            }

            return count($filled);
        });
    }

    /** The survey value as the form stores it, or null when it has none (or none that fits). */
    private function value(string $code, mixed $raw): mixed
    {
        if ($raw === null || $raw === '') {
            return null;
        }
        $q = Q::find($code);
        if ($code === 'CND_27') {
            return self::WALL_TYPES[strtolower(trim((string) $raw))] ?? null;
        }
        if (($q['type'] ?? null) === 'number') {
            return is_numeric($raw) && (int) $raw >= 0 ? (int) $raw : null;
        }

        return $raw ? 'yes' : 'no';
    }
}
