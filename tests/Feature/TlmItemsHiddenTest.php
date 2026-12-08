<?php

namespace Tests\Feature;

use App\Enums\UserLevel;
use App\Models\Inspection;
use App\Models\InspectionClassroomObservation;
use App\Models\TlmItem;
use Tests\TestCase;

/**
 * 08-12-2026 (user request "TLM List hide from this form"): the FLN / ECCE TLM item list is off by default
 * (config inspection.tlm_items, TLM_ITEMS). Only "Use of TLM / ECCE" (Yes / No) is asked and shown.
 */
class TlmItemsHiddenTest extends TestCase
{
    private function draft(): Inspection
    {
        $officer = $this->officer(UserLevel::Cluster);
        $i = $this->startInspection($officer, $this->schoolIn($officer->currentJurisdiction->cluster));
        $this->actingAs($officer);

        return $i;
    }

    private function classroom(Inspection $i, array $over = [])
    {
        return $this->postJson(route('inspections.classrooms.store', $i), $over + [
            'teacher_name' => 'B. Devi', 'class' => 'I', 'subject' => 'Mathematics', 'tlm_used' => 'yes', 'participation' => 'satisfactory',
        ]);
    }

    public function test_the_list_is_off_by_default(): void
    {
        $this->assertFalse(TlmItem::asked());
    }

    public function test_step_four_asks_only_yes_or_no(): void
    {
        $i = $this->draft();
        $html = $this->get(route('inspections.step', [$i, 4]))->assertOk()->assertSee('Use of TLM / ECCE')->getContent();
        $this->assertStringContainsString('"tlmPick":false', $html);
        $this->assertStringContainsString('"tlmItems":[]', $html);
    }

    public function test_yes_saves_without_items_and_new_ticks_are_ignored(): void
    {
        $i = $this->draft();
        $this->classroom($i)->assertOk();
        $this->classroom($i, ['teacher_name' => 'C. Das', 'tlm_items' => [TlmItem::orderBy('id')->value('id')]])->assertOk();

        $this->assertSame(2, $i->classroomObservations()->count());
        $this->assertSame(0, \Illuminate\Support\Facades\DB::table('inspection_classroom_tlm')->count());
        $this->assertSame(2, $i->classroomObservations()->where('tlm_used', true)->count()); // the rating still counts TLM use
    }

    public function test_an_old_row_keeps_its_ticks_when_edited(): void
    {
        $i = $this->draft();
        $this->classroom($i)->assertOk();
        $row = InspectionClassroomObservation::where('inspection_id', $i->id)->first();
        $item = TlmItem::orderBy('id')->value('id');
        $row->tlmItems()->sync([$item]); // ticked while the list was still asked

        $this->putJson(route('inspections.classrooms.update', [$i, $row]), [
            'teacher_name' => 'B. Devi', 'class' => 'II', 'subject' => 'English', 'tlm_used' => 'yes', 'participation' => 'satisfactory',
        ])->assertOk();

        $this->assertSame([$item], $row->fresh()->tlmItems()->pluck('tlm_items.id')->all());
        $this->assertSame('English', $row->fresh()->subject);
    }

    public function test_review_report_and_forms_show_no_item_list(): void
    {
        $i = $this->draft();
        $this->classroom($i)->assertOk();
        $row = InspectionClassroomObservation::where('inspection_id', $i->id)->first();
        $row->tlmItems()->sync([TlmItem::orderBy('id')->value('id')]); // stored, but not shown

        $this->get(route('inspections.review', $i))->assertOk()->assertSee('using TLM')
            ->assertDontSee('FLN items')->assertDontSee('tlm-grp-chip', false);
        $this->get(route('inspections.show', $i))->assertOk()->assertDontSee('tlm-badge is-fln', false);
        $this->get(route('schools.blank-form', $i->school))->assertOk();
        $school = \App\Models\School::with(['district', 'block', 'cluster'])->find($i->school_id);
        $questions = array_map(fn ($qs) => array_values(array_filter($qs, fn ($q) => empty($q['hidden']))), \App\Questionnaire\QuestionnaireDefinition::questions());
        $blank = view('inspections.blank-form', ['school' => $school, 'steps' => \App\Questionnaire\QuestionnaireDefinition::steps(), 'questions' => $questions,
            'logos' => ['assam' => null, 'ssa' => null], 'photoLabels' => ['Front view']])->render();
        $this->assertStringNotContainsString('TLM items used', $blank);
        $this->assertStringNotContainsString('class="wl ecce"', $blank);
    }

    public function test_switching_the_list_on_brings_it_back(): void
    {
        config(['inspection.tlm_items' => true]);
        $i = $this->draft();

        $this->assertTrue(TlmItem::asked());
        $this->assertStringContainsString('"tlmPick":true', $this->get(route('inspections.step', [$i, 4]))->assertOk()->getContent());
        $this->classroom($i)->assertStatus(422)->assertJsonValidationErrors('tlm_items');
    }
}
