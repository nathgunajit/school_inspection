<?php

namespace Tests\Feature;

use App\Enums\UserLevel;
use App\Models\Inspection;
use App\Questionnaire\InspectionValidator as V;
use App\Questionnaire\QuestionnaireDefinition as Q;
use Tests\TestCase;

/** 08-12-2026: School Condition items from Documents/School Condition.xlsx added to step 1 (CND_27–CND_40). */
class SchoolConditionQuestionsTest extends TestCase
{
    private const NEW = [
        'CND_27' => 'Type of Boundary Wall', 'CND_28' => 'CWSN Toilet available', 'CND_29' => 'Playground available on the school premises',
        'CND_30' => 'Kitchen Shed available', 'CND_31' => 'Solar Power available', 'CND_32' => 'Number of existing classrooms',
        'CND_33' => 'Total furniture / desk-benches available', 'CND_34' => 'Ramp available', 'CND_35' => 'Library Room available',
        'CND_36' => 'Library Corner available', 'CND_37' => 'Integrated Science Lab available', 'CND_38' => 'Biology Lab available',
        'CND_39' => 'Chemistry Lab available', 'CND_40' => 'Physics Lab available',
    ];

    private function draft(): Inspection
    {
        $officer = $this->officer(UserLevel::Cluster);
        $i = $this->startInspection($officer, $this->schoolIn($officer->currentJurisdiction->cluster));
        $this->actingAs($officer);

        return $i;
    }

    private function answer(Inspection $i, string $code, mixed $value)
    {
        return $this->postJson(route('inspections.answers', $i), ['code' => $code, 'value' => $value]);
    }

    private function missing(Inspection $i): array
    {
        return collect((new V($i->fresh()))->progress()['missing'][1] ?? [])->pluck('code')->all();
    }

    public function test_every_excel_item_is_a_step_one_question(): void
    {
        foreach (self::NEW as $code => $label) {
            $q = Q::find($code);
            $this->assertNotNull($q, $code);
            $this->assertSame(1, $q['step'], $code);
            $this->assertSame($label, $q['label'], $code);
        }
        $this->assertSame('number', Q::find('CND_32')['type']);
        $this->assertSame(['yes', 'no', 'na'], array_keys(Q::find('CND_38')['options']));
        $this->assertSame(['full_covered', 'partially_covered'], array_keys(Q::find('CND_27')['options']));
    }

    public function test_new_questions_are_required_and_follow_their_parents(): void
    {
        $i = $this->draft();
        $missing = $this->missing($i);
        // 14-12-2026 (V17): CND_33 (furniture) is hidden and no longer asked
        $this->assertNotContains('CND_33', $missing);
        foreach (['CND_28', 'CND_29', 'CND_30', 'CND_31', 'CND_32', 'CND_34', 'CND_35', 'CND_36', 'CND_37', 'CND_38', 'CND_39', 'CND_40'] as $code) {
            $this->assertContains($code, $missing, "$code is required");
        }
        // Boundary wall type only with a boundary wall
        $this->assertNotContains('CND_27', $missing);
        $this->answer($i, 'CND_02', 'yes')->assertOk();
        $this->assertContains('CND_27', $this->missing($i));
        $this->answer($i, 'CND_27', 'partially_covered')->assertOk();
        $this->assertNotContains('CND_27', $this->missing($i));

        // Ramp with Rails (CND_16) only when there is a ramp
        $this->answer($i, 'CND_34', 'no')->assertOk();
        $this->assertNotContains('CND_16', $this->missing($i));
        $this->answer($i, 'CND_34', 'yes')->assertOk();
        $this->assertContains('CND_16', $this->missing($i));
    }

    public function test_labs_take_not_applicable_and_counts_are_whole_numbers(): void
    {
        $i = $this->draft();
        $this->answer($i, 'CND_39', 'na')->assertOk();
        $this->answer($i, 'CND_28', 'na')->assertStatus(422); // only the labs have Not Applicable
        $this->answer($i, 'CND_32', -4)->assertStatus(422);
        $this->answer($i, 'CND_32', '2.5')->assertStatus(422);
        $this->answer($i, 'CND_32', 8)->assertOk();
        $this->assertSame(8, $i->fresh()->answerMap()['CND_32']);
    }

    public function test_step_one_and_the_blank_form_show_the_new_questions(): void
    {
        $i = $this->draft();
        $res = $this->get(route('inspections.step', [$i, 1]))->assertOk()
            ->assertSeeInOrder(['Boundary Wall', 'Functional Toilet for Girls', 'CWSN Toilet available', 'Playground available', 'Solar Power available',
                'Number of existing classrooms', 'Ramp available', 'Ramp with Rails', 'Library &amp; science labs', 'Physics Lab available'], false);
        // 09-12-2026: Type of Boundary Wall sits in the answer column like its neighbours
        $this->assertMatchesRegularExpression('/<div class="q-block q-inline[^"]*"\s+id="q-CND_27"/', $res->getContent());

        $school = \App\Models\School::with(['district', 'block', 'cluster'])->find($i->school_id);
        $questions = array_map(fn ($qs) => array_values(array_filter($qs, fn ($q) => empty($q['hidden']))), Q::questions());
        $blank = view('inspections.blank-form', ['school' => $school, 'steps' => Q::steps(), 'questions' => $questions,
            'logos' => ['assam' => null, 'ssa' => null], 'photoLabels' => ['Front view']])->render();
        foreach (self::NEW as $code => $label) {
            if ($code === 'CND_33') { // 14-12-2026 (V17): hidden, not on the paper form
                $this->assertStringNotContainsString(e($label), $blank);
                continue;
            }
            $this->assertStringContainsString(e($label), $blank, $label);
        }
    }
}
