<?php

namespace Tests\Feature;

use App\Enums\InspectionStatus;
use App\Enums\UserLevel;
use App\Models\InfraSurvey;
use App\Models\Inspection;
use App\Models\School;
use App\Questionnaire\InspectionValidator as V;
use App\Questionnaire\QuestionnaireDefinition as Q;
use App\Services\InfraSurveyPrefill;
use Tests\TestCase;

/**
 * 14-12-2026 (round 24, Modification of the Application V17): Infrastructure Survey answers fill a new inspection
 * (after the last inspection), CND_33 is no longer asked, the Excel / PDF buttons (<x-download-btn>), the white top
 * bar, and the simpler report filters that apply on change.
 */
class RoundTwentyFourTest extends TestCase
{
    private function survey(School $school, array $attrs = []): InfraSurvey
    {
        return InfraSurvey::create($attrs + [
            'udise_code' => $school->udise_code, 'school_id' => $school->id,
            'existing_classrooms' => 7, 'furniture_count' => 40,
            'girls_toilet' => true, 'boys_toilet' => false, 'cwsn_toilet' => true, 'solar' => false, 'electricity' => true,
            'library_room' => true, 'library_corner' => false, 'integrated_science_lab' => false, 'biology_lab' => null,
            'chemistry_lab' => false, 'physics_lab' => false, 'drinking_water' => true, 'boundary_wall' => true, 'ramp' => true,
            'kitchen_shed' => true, 'boundary_wall_type' => 'Partially Covered',
        ]);
    }

    public function test_a_first_inspection_is_filled_from_the_infrastructure_survey(): void
    {
        $officer = $this->officer(UserLevel::Cluster);
        $school = $this->schoolIn($officer->currentJurisdiction->cluster);
        $this->survey($school);

        $i = $this->startInspection($officer, $school);
        $map = $i->answerMap();
        $this->assertSame(7, $map['CND_32']);
        $this->assertSame(40, $map['TSI_03']);
        $this->assertSame('yes', $map['CND_03']);
        $this->assertSame('no', $map['CND_05']);
        $this->assertSame('yes', $map['CND_02']);
        $this->assertSame('partially_covered', $map['CND_27']);
        $this->assertArrayNotHasKey('CND_38', $map, 'a blank survey answer is not filled');
        $this->assertArrayNotHasKey('CND_33', $map);
        $this->assertCount(17, $i->infra_filled);
        $this->assertContains('TSI_03', $i->infra_filled);
        $this->assertDatabaseHas('audit_logs', ['action' => 'inspection_infra_prefilled', 'auditable_id' => $i->id]);

        $this->get(route('inspections.step', [$i, 1]))->assertOk()
            ->assertSee('Some answers come from the Infrastructure Survey')->assertSee('From Infrastructure Survey');
        $this->get(route('inspections.step', [$i, 2]))->assertSee('From Infrastructure Survey');
        $this->get(route('inspections.step', [$i, 6]))->assertDontSee('Some answers come from the Infrastructure Survey');
    }

    public function test_other_wall_types_and_no_wall_are_not_filled(): void
    {
        $officer = $this->officer(UserLevel::Cluster);
        $school = $this->schoolIn($officer->currentJurisdiction->cluster);
        $this->survey($school, ['boundary_wall_type' => 'Others']);
        $this->assertArrayNotHasKey('CND_27', $this->startInspection($officer, $school)->answerMap());

        $other = $this->officer(UserLevel::Block, $officer->currentJurisdiction->cluster);
        InfraSurvey::where('school_id', $school->id)->update(['boundary_wall' => false, 'boundary_wall_type' => 'Fully Covered']);
        $map = $this->startInspection($other, $school)->answerMap();
        $this->assertSame('no', $map['CND_02']);
        $this->assertArrayNotHasKey('CND_27', $map, 'no wall: the type is not asked');
    }

    public function test_the_last_inspection_wins_and_the_survey_fills_only_the_gaps(): void
    {
        $officer = $this->officer(UserLevel::Cluster);
        $school = $this->schoolIn($officer->currentJurisdiction->cluster);
        $first = $this->startInspection($officer, $school);
        $this->postJson(route('inspections.answers', $first), ['code' => 'CND_03', 'value' => 'no'])->assertOk();
        $this->postJson(route('inspections.answers', $first), ['code' => 'CND_32', 'value' => 3])->assertOk();
        $first->forceFill(['status' => InspectionStatus::Submitted, 'submitted_at' => now()->subMonth(),
            'inspection_date' => now()->subMonth()->toDateString(), 'inspection_no' => 'TEST/'.$first->id])->save();

        $this->survey($school);
        $next = $this->startInspection($officer, $school);
        $this->assertSame($first->id, $next->prefilled_from_id);
        $map = $next->answerMap();
        $this->assertSame('no', $map['CND_03'], 'the last inspection wins');
        $this->assertSame(3, $map['CND_32']);
        $this->assertSame('no', $map['CND_05'], 'an empty question comes from the survey');
        $this->assertNotContains('CND_03', $next->infra_filled);
        $this->assertContains('CND_05', $next->infra_filled);
    }

    public function test_no_survey_changes_nothing(): void
    {
        $officer = $this->officer(UserLevel::Cluster);
        $i = $this->startInspection($officer, $this->schoolIn($officer->currentJurisdiction->cluster));
        $this->assertNull($i->infra_filled);
        $this->assertSame(0, app(InfraSurveyPrefill::class)->apply($i));
    }

    public function test_furniture_question_is_no_longer_asked(): void
    {
        $q = Q::find('CND_33');
        $this->assertTrue($q['hidden']);
        $this->assertFalse(V::visible($q, []));

        $officer = $this->officer(UserLevel::Cluster);
        $i = $this->startInspection($officer, $this->schoolIn($officer->currentJurisdiction->cluster));
        $this->get(route('inspections.step', [$i, 1]))->assertOk()->assertDontSee('Total furniture / desk-benches available');
    }

    public function test_reports_have_the_new_download_buttons_and_simple_filters(): void
    {
        $admin = $this->admin();
        $this->actingAs($admin);

        foreach (['reports.coverage', 'reports.ratings', 'reports.ranking', 'reports.vsk-calls'] as $r) {
            $html = $this->get(route($r))->assertOk()->getContent();
            $this->assertStringContainsString('btn btn-dl is-excel', $html, $r);
            $this->assertStringContainsString('btn btn-dl is-pdf', $html, $r);
            $this->assertStringContainsString('report-clean', $html, $r);
        }
        $this->get(route('reports.network'))->assertOk()->assertSee('btn btn-dl is-pdf', false)
            ->assertDontSee('Use the remarks to arrange connectivity');

        $rating = $this->get(route('reports.ratings'))->getContent();
        $this->assertStringContainsString('name="category_id[]"', $rating); // round 39: back, as a multi-select
        $this->assertStringNotContainsString('name="version"', $rating);
        $this->assertStringContainsString('data-cascade-child="#r-b"', $rating); // round 39: lists refill on the page

        $this->assertStringNotContainsString('id="cv-sort"', $this->get(route('reports.coverage'))->getContent());

        $calls = $this->get(route('reports.vsk-calls'))->getContent();
        $this->assertStringNotContainsString('name="crcc"', $calls);
        $this->assertStringNotContainsString('id="vf_v"', $calls);
        // round 39: filters apply only on Apply
        $this->assertStringNotContainsString('data-autosubmit', $calls);
        $this->assertStringNotContainsString('btn-filter visually-hidden', $calls);

        // the removed filters still work from a link, and a partial load answers
        $this->get(route('reports.ratings', ['category_id' => \App\Models\MasterValue::where('type', 'category')->value('id'), 'version' => 1]), ['X-Filter-Partial' => '1'])->assertOk();
    }

    public function test_the_top_bar_buttons_are_the_new_component(): void
    {
        $officer = $this->officer(UserLevel::Cluster);
        $this->actingAs($officer);
        $html = $this->get(route('schools.mine'))->assertOk()->getContent();
        $this->assertStringContainsString('btn btn-dl is-excel', $html);
        $this->assertStringContainsString('bi-file-earmark-pdf-fill', $html);
        $this->assertStringNotContainsString('btn-soft-danger d-none d-sm-inline-flex', $html);
    }
}
