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
        return $over + ['VER_01' => 'yes', 'VER_02' => 'partly', 'VER_03' => 'no', 'VER_07' => 'yes', 'VER_08' => 'yes', 'VER_09' => 'yes', 'VER_10' => 'yes'];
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
        // the report and the Desk offer it
        $this->get(route('inspections.show', $insp))->assertOk()->assertSee('Verify this inspection');
        $this->get(route('vsk.desk'))->assertOk()->assertSee('To verify')->assertSee(route('verifications.edit', $insp), false);

        // a draft with one item only
        $this->put(route('verifications.save', $insp), ['action' => 'save', 'item' => ['CND_01' => ['status' => 'correct']]])
            ->assertRedirect(route('verifications.edit', $insp));
        $v = InspectionVerification::firstOrFail();
        $this->assertSame([InspectionVerification::DRAFT, 1], [$v->status, $v->correct_count]);

        // submit with gaps: kept as a draft, with the errors
        $items = $this->items($insp, ['CND_02' => ['status' => 'incorrect', 'value' => 'Yes', 'remark' => '']]);
        $this->put(route('verifications.save', $insp), ['action' => 'submit', 'item' => $items,
            'extra' => $this->extra(['VER_03' => 'yes']), 'result' => 'verified'])
            ->assertSessionHasErrors(['item.CND_02.remark', 'extra.VER_04', 'extra.VER_06', 'result']);
        $this->assertSame(InspectionVerification::DRAFT, $v->fresh()->status);
        $this->assertSame(1, $v->fresh()->incorrect_count); // the draft was saved

        // complete: a wall exists after all; TLM used = Number Chart, demonstrated
        $items['CND_02']['remark'] = 'The wall was built last month; seen on the call.';
        $this->put(route('verifications.save', $insp), ['action' => 'submit', 'call' => $call->getRouteKey(), 'item' => $items,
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
            'item' => $this->items($insp, ['TSI_01' => ['status' => 'not_checked']]), 'extra' => $this->extra(), 'result' => 'verified'])
            ->assertSessionHasNoErrors();
        $v = InspectionVerification::firstOrFail();
        $this->assertSame(['verified', 1], [$v->result, $v->unchecked_count]);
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
