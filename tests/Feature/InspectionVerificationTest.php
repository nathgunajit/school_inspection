<?php

namespace Tests\Feature;

use App\Enums\InspectionStatus;
use App\Enums\UserLevel;
use App\Models\AuditLog;
use App\Models\Cluster;
use App\Models\Inspection;
use App\Models\InspectionVerification;
use App\Models\TlmItem;
use App\Models\VskCall;
use App\Verification\VerificationDefinition as VD;
use Tests\TestCase;

/**
 * 09-12-2026: VSK Inspection Verification: a VSK user checks a CRCC's submitted inspection item by item (Correct / Not
 * correct / Not checked), answers the verification questions (TLM used, which TLM...) and gives a result. The inspection
 * is never changed.
 */
class InspectionVerificationTest extends TestCase
{
    /** 10-12-2026 (round 6): the form now asks the questions only; these tests cover the older item checks (shown read only). */
    protected function setUp(): void
    {
        parent::setUp();
        config(['inspection.verify_questions_only' => false]);
    }

    private function crccInspection(Cluster $cluster): Inspection
    {
        $i = $this->startInspection($this->officer(UserLevel::Cluster, $cluster), $this->schoolIn($cluster));
        foreach (['CND_01' => 'pucca', 'CND_02' => 'no', 'TSI_01' => 40, 'TSI_02' => 5, 'GOVR_05' => 'yes'] as $code => $v) {
            $i->answers()->updateOrCreate(['question_code' => $code], ['step' => 1, 'value' => $v]);
        }
        $i->classroomObservations()->create(['row_uid' => 'row-1', 'teacher_name' => 'Rina Das', 'class' => 'II', 'subject' => 'Maths',
            'tlm_used' => true, 'participation' => 'satisfactory']);
        $i->forceFill(['status' => InspectionStatus::Submitted, 'submitted_at' => now(), 'inspection_no' => 'SI/T/'.$i->id])->save();

        return $i->fresh();
    }

    /** Every item checked: the given statuses, others Correct. */
    private function items(Inspection $i, array $over = []): array
    {
        $i->load(['answers', 'absentTeachers', 'classroomObservations.tlmItems', 'evidence.category']);
        $out = [];
        foreach (VD::itemKeys(VD::sections($i)) as $k) {
            $out[$k] = $over[$k] ?? ['status' => 'correct'];
        }

        return $out;
    }

    private function extra(array $over = []): array
    {
        return $over + ['VER_01' => 'yes', 'VER_02' => 'partly', 'VER_03' => 'no', 'VER_07' => 'yes', 'VER_08' => 'yes', 'VER_09' => 'yes', 'VER_10' => 'yes', 'VER_15' => 'no', 'VER_20' => 'yes', 'VER_21' => 'yes', 'VER_22' => 'yes', 'VER_23' => 'yes', 'VER_14' => 'satisfactory'];
    }

    /** 09-12-2026: the classroom monitoring answers (crccInspection() has one class, row-1). */
    private function classes(array $over = []): array
    {
        return array_replace_recursive(['row-1' => ['rating' => 'satisfactory', 'remark' => '']], $over);
    }

    public function test_a_vsk_user_saves_a_draft_and_submits_and_the_inspection_is_unchanged(): void
    {
        $cluster = Cluster::orderBy('id')->first();
        $insp = $this->crccInspection($cluster);
        $before = $insp->answerMap();
        $vsk = $this->officer(UserLevel::Vsk, $cluster);
        $tlm = TlmItem::create(['list' => 'fln', 'name' => 'Number Chart', 'code' => 'NC1', 'sort' => 1, 'is_active' => true]);
        $call = VskCall::create(['vsk_user_id' => $vsk->id, 'crcc_user_id' => $insp->officer_id, 'inspection_id' => $insp->id, 'scheduled_at' => now(),
            'room' => VskCall::newRoom(), 'platform' => 'jitsi', 'status' => VskCall::COMPLETED, 'created_by' => $vsk->id]);

        // the form lists the filed answers, section by section, with the extra questions
        $this->actingAs($vsk)->get(route('verifications.edit', $insp))->assertOk()
            ->assertSee('Inspection Verification')->assertSee('Type of School Building')->assertSee('Pucca')
            ->assertSee('Total students')->assertSee('Class II · Maths')->assertSee('Which TLM was used?')->assertSee('Number Chart');
        // 09-12-2026 (later, user request): every item starts as Not checked; real section tabs, always shown (one section at
        // a time, verification.js); the Result section has the live summary and Submit asks for a confirmation
        $form = $this->get(route('verifications.edit', $insp))->assertDontSee('data-vf-tabs-toggle', false)->assertSee('id="vf-tabs" role="tablist" aria-label="Sections">', false)
            ->assertSee('data-vf-pane="Result" role="tabpanel"', false)->assertSee('data-vf-tab="vf-questions"', false)
            ->assertSee('data-vf-summary', false)->assertSee('id="vf-confirm"', false)->assertSee('Review &amp; submit', false)->getContent();
        $this->assertMatchesRegularExpression('/name="item\[CND_01\]\[status\]"[^>]*value="not_checked" checked/', $form);
        $this->assertDoesNotMatchRegularExpression('/name="item\[CND_01\]\[status\]"[^>]*value="correct" checked/', $form);
        // the report and the Desk offer it
        $this->get(route('inspections.show', $insp))->assertOk()->assertSee('Verify this inspection');
        $this->get(route('vsk.desk'))->assertOk()->assertDontSee('id="vsk-to-verify"', false); // 10-12-2026 (round 6): To verify is off the Desk

        // a draft with one item only
        $this->put(route('verifications.save', $insp), ['action' => 'save', 'item' => ['CND_01' => ['status' => 'correct']]])
            ->assertRedirect(route('verifications.edit', $insp));
        $v = InspectionVerification::firstOrFail();
        $this->assertSame([InspectionVerification::DRAFT, 1], [$v->status, $v->correct_count]);

        // submit with gaps: kept as a draft, with the errors
        $items = $this->items($insp, ['CND_02' => ['status' => 'incorrect', 'value' => 'Yes', 'remark' => '']]);
        $this->put(route('verifications.save', $insp), ['action' => 'submit', 'item' => $items,
            'extra' => $this->extra(['VER_03' => 'yes']), 'result' => 'verified'])
            ->assertSessionHasErrors(['item.CND_02.remark', 'extra.VER_04', 'extra.VER_06', 'result', 'classes', 'class.row-1.rating']);
        $this->assertSame(InspectionVerification::DRAFT, $v->fresh()->status);
        $this->assertSame(1, $v->fresh()->incorrect_count); // the draft was saved

        // complete: a wall exists after all; TLM used = Number Chart, demonstrated
        $items['CND_02']['remark'] = 'The wall was built last month; seen on the call.';
        $this->put(route('verifications.save', $insp), ['action' => 'submit', 'call' => $call->getRouteKey(), 'item' => $items, 'class' => $this->classes(),
            'extra' => $this->extra(['VER_03' => 'yes', 'VER_04' => [(string) $tlm->id, '999999'], 'VER_06' => 'teacher_demo', 'VER_12' => now()->addWeek()->toDateString()]),
            'result' => 'verified_with_corrections', 'overall_remark' => 'Boundary wall answer to be corrected in the next visit.'])
            ->assertRedirect()->assertSessionHas('success');
        $v = $v->fresh();
        $this->assertSame([InspectionVerification::SUBMITTED, 'verified_with_corrections', 1, $call->id], [$v->status, $v->result, $v->incorrect_count, $v->vsk_call_id]);
        $this->assertSame([(string) $tlm->id], $v->extraAnswers()['VER_04']); // an unknown TLM id is dropped
        $this->assertSame('Yes', $v->items->firstWhere('item_key', 'CND_02')->value);
        $this->assertTrue(AuditLog::where('action', 'inspection_verification_submitted')->exists());

        // the inspection stays as submitted
        $this->assertSame($before, $insp->fresh()->answerMap());
        $this->assertSame(InspectionStatus::Submitted, $insp->fresh()->status);

        // shown to everyone who can see the report, and in the PDF; the form now opens the read-only view
        $this->get(route('verifications.edit', $insp))->assertRedirect(route('verifications.show', $v));
        $this->get(route('verifications.show', $v))->assertOk()->assertSee('Verified with corrections')->assertSee('Number Chart')->assertSee('Reopen to change');
        $this->actingAs($insp->officer)->get(route('inspections.show', $insp))->assertOk()
            ->assertSee('Verified with corrections')->assertSee('The wall was built last month');
        $this->actingAs($insp->officer)->get(route('verifications.show', $v))->assertOk()->assertDontSee('Reopen to change');
        $this->actingAs($this->admin())->get(route('inspections.pdf', $insp))->assertOk();
        $this->actingAs($vsk)->get(route('vsk.desk'))->assertOk()->assertDontSee(route('verifications.edit', $insp), false);

        // the author reopens it
        $this->put(route('verifications.save', $insp), ['action' => 'reopen'])->assertRedirect(route('verifications.edit', $insp));
        $this->assertSame(InspectionVerification::DRAFT, $v->fresh()->status);
        $this->assertTrue(AuditLog::where('action', 'inspection_verification_reopened')->exists());
    }

    public function test_verified_needs_every_item_correct_or_not_checked(): void
    {
        $cluster = Cluster::orderBy('id')->first();
        $insp = $this->crccInspection($cluster);
        $vsk = $this->officer(UserLevel::Vsk, $cluster);

        $this->actingAs($vsk)->put(route('verifications.save', $insp), ['action' => 'submit',
            'item' => $this->items($insp, ['TSI_01' => ['status' => 'incorrect', 'value' => '35', 'remark' => 'Register shows 35']]),
            'extra' => $this->extra(), 'result' => 'verified'])->assertSessionHasErrors('result');

        $this->put(route('verifications.save', $insp), ['action' => 'submit',
            'item' => $this->items($insp, ['TSI_01' => ['status' => 'not_checked']]), 'extra' => $this->extra(), 'result' => 'verified', 'class' => $this->classes()])
            ->assertSessionHasNoErrors();
        $v = InspectionVerification::firstOrFail();
        $this->assertSame(['verified', 1], [$v->result, $v->unchecked_count]);
    }

    /**
     * 09-12-2026 (user request "review the CRCC's form on the call: satisfactory / not satisfactory, TLM list and ECCE list,
     * class room properly monitored"): each class is rated, the FLN / ECCE TLM seen ticked, a remark when Not satisfactory.
     */
    public function test_each_class_is_monitored_with_the_tlm_and_ecce_lists(): void
    {
        $cluster = Cluster::orderBy('id')->first();
        $fln = TlmItem::create(['list' => 'fln', 'name' => 'Number Chart', 'code' => 'NC1', 'sort' => 1, 'is_active' => true]);
        $flnOther = TlmItem::create(['list' => 'fln', 'name' => 'Word Cards', 'code' => 'WC1', 'sort' => 2, 'is_active' => true]);
        $ecce = TlmItem::create(['list' => 'ecce', 'name' => 'Picture Book', 'code' => 'PB1', 'sort' => 1, 'is_active' => true]);
        $insp = $this->crccInspection($cluster);
        $insp->classroomObservations()->firstOrFail()->tlmItems()->sync([$fln->id, $ecce->id]);
        $insp->classroomObservations()->create(['row_uid' => 'row-9', 'teacher_name' => 'Hiren Das', 'class' => 'VII', 'subject' => 'Science',
            'tlm_used' => false, 'participation' => 'not_satisfactory']);
        $vsk = $this->officer(UserLevel::Vsk, $cluster);

        // the form: a card per class, the FLN and ECCE lists, the CRCC's filed items pre-ticked; no TLM for Class VII
        $html = $this->actingAs($vsk)->get(route('verifications.edit', $insp))->assertOk()
            ->assertSee('Classroom monitoring')->assertSee('id="vf-classes"', false)->assertSee('Class VII · Science')
            ->assertSee('FLN TLM (2026-27)')->assertSee('ECCE TLM (2025-26)')->assertSee('Word Cards')->assertSee('TLM is asked for Class I–V only.')
            ->getContent();
        $this->assertMatchesRegularExpression('/name="class\[row-1\]\[tlm\]\[\]"[^>]*value="'.$fln->id.'"[^>]*checked/', $html);
        $this->assertMatchesRegularExpression('/name="class\[row-1\]\[tlm\]\[\]"[^>]*value="'.$ecce->id.'"[^>]*checked/', $html);
        $this->assertDoesNotMatchRegularExpression('/name="class\[row-1\]\[tlm\]\[\]"[^>]*value="'.$flnOther->id.'"[^>]*checked/', $html);

        $post = fn (array $classes) => $this->put(route('verifications.save', $insp), ['action' => 'submit', 'item' => $this->items($insp),
            'extra' => $this->extra(), 'result' => 'verified', 'class' => $classes]);
        // a class not rated; Not satisfactory without a remark
        $post(['row-1' => ['rating' => 'satisfactory']])->assertSessionHasErrors(['classes', 'class.row-9.rating']);
        $post(['row-1' => ['rating' => 'satisfactory'], 'row-9' => ['rating' => 'not_satisfactory', 'remark' => ' ']])
            ->assertSessionHasErrors('class.row-9.remark')->assertSessionDoesntHaveErrors('classes');
        // the draft kept the ratings; the ECCE item was not seen; a foreign id and a TLM on Class VII are dropped
        $post(['row-1' => ['rating' => 'satisfactory', 'tlm' => [$fln->id, $flnOther->id, 999999]],
            'row-9' => ['rating' => 'not_satisfactory', 'remark' => 'Lecture only; children not engaged. Use group work.', 'tlm' => [$fln->id]]])
            ->assertSessionHasNoErrors()->assertRedirect();

        $v = InspectionVerification::with('items')->firstOrFail();
        $ans = $v->classAnswers();
        $this->assertSame(InspectionVerification::SUBMITTED, $v->status);
        $this->assertSame(['satisfactory', [$fln->id, $flnOther->id]], [$ans['row-1']['rating'], $ans['row-1']['tlm']]);
        $this->assertSame(['not_satisfactory', 'Lecture only; children not engaged. Use group work.', null],
            [$ans['row-9']['rating'], $ans['row-9']['remark'], $ans['row-9']['tlm']]);
        $this->assertTrue($v->items->contains('item_key', 'mon:row-1'));

        // the read-only page, the report and the PDF show them
        $this->get(route('verifications.show', $v))->assertOk()->assertSee('id="vf-show-classes"', false)
            ->assertSee('Classes: 1 satisfactory · 1 not')->assertSee('Lecture only; children not engaged.')
            ->assertSee('vf-fchip vf-tlm-struck', false); // the ECCE item filed, not seen
        $this->actingAs($insp->officer)->get(route('inspections.show', $insp))->assertOk()
            ->assertSee('not satisfactory')->assertSee('Lecture only; children not engaged.');
        $this->actingAs($this->admin())->get(route('inspections.pdf', $insp))->assertOk();
    }

    public function test_only_vsk_users_of_the_district_verify_crcc_inspections(): void
    {
        $cluster = Cluster::orderBy('id')->first();
        $insp = $this->crccInspection($cluster);

        $this->actingAs($this->officer(UserLevel::Vsk, $this->otherCluster($cluster)))->get(route('verifications.edit', $insp))->assertForbidden();
        $this->actingAs($this->officer(UserLevel::Block, $cluster))->get(route('verifications.edit', $insp))->assertForbidden();
        $this->actingAs($insp->officer)->put(route('verifications.save', $insp), ['action' => 'save'])->assertForbidden();

        // a Block officer's inspection takes no verification
        $blockI = $this->startInspection($this->officer(UserLevel::Block, $cluster), $this->schoolIn($cluster));
        $blockI->forceFill(['status' => InspectionStatus::Submitted, 'submitted_at' => now(), 'inspection_no' => 'SI/B/'.$blockI->id])->save();
        $this->actingAs($this->officer(UserLevel::Vsk, $cluster))->get(route('verifications.edit', $blockI))->assertForbidden();

        // a draft is not shown to others
        $vsk = $this->officer(UserLevel::Vsk, $cluster);
        $this->actingAs($vsk)->put(route('verifications.save', $insp), ['action' => 'save'])->assertRedirect();
        $v = InspectionVerification::firstOrFail();
        $this->actingAs($this->admin())->get(route('verifications.show', $v))->assertNotFound();
    }

    public function test_test_data_cleaner_removes_verifications(): void
    {
        $cluster = Cluster::orderBy('id')->first();
        $insp = $this->crccInspection($cluster);
        $this->actingAs($this->officer(UserLevel::Vsk, $cluster))->put(route('verifications.save', $insp),
            ['action' => 'save', 'item' => ['CND_01' => ['status' => 'correct']]])->assertRedirect();
        $this->assertSame(1, InspectionVerification::count());

        app(\App\Services\TestDataCleaner::class)->run('inspections');
        $this->assertSame(0, InspectionVerification::count());
        $this->assertSame(0, \App\Models\InspectionVerificationItem::count());
    }
}

