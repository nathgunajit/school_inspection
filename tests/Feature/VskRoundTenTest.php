<?php

namespace Tests\Feature;

use App\Enums\InspectionStatus;
use App\Enums\UserLevel;
use App\Models\Cluster;
use App\Models\Inspection;
use App\Models\InspectionVerification;
use App\Models\School;
use App\Models\UserLoginLog;
use App\Models\VskCall;
use Tests\TestCase;

/**
 * 10-12-2026 (user request, round 10): the Verify form is one simple page (groups, no tabs / Next) with the new questions
 * VER_15–VER_24, call actions (Video call now / Schedule call, else Join / Reschedule) and a review before submit; the
 * Clusters "Not inspected" figure counts schools (with or without a CRCC, draft or submitted this month).
 */
class VskRoundTenTest extends TestCase
{
    private Cluster $cluster;

    protected function setUp(): void
    {
        parent::setUp();
        $this->cluster = Cluster::orderBy('id')->firstOrFail();
    }

    private function submitted(): Inspection
    {
        $i = $this->startInspection($this->officer(UserLevel::Cluster, $this->cluster), $this->schoolIn($this->cluster));
        $i->forceFill(['status' => InspectionStatus::Submitted, 'submitted_at' => now(), 'inspection_no' => 'SI/T/'.$i->id])->save();

        return $i->fresh();
    }

    private function base(): array
    {
        return ['VER_01' => 'yes', 'VER_02' => 'yes', 'VER_03' => 'no', 'VER_07' => 'yes', 'VER_08' => 'yes', 'VER_09' => 'yes', 'VER_10' => 'yes', 'VER_14' => 'satisfactory'];
    }

    public function test_the_verify_form_is_one_page_with_the_new_questions(): void
    {
        $insp = $this->submitted();
        $vsk = $this->officer(UserLevel::Vsk, $this->cluster);

        $html = $this->actingAs($vsk)->get(route('verifications.edit', $insp))->assertOk()
            ->assertSee('Classroom &amp; teaching', false)->assertSee('Academic calendar')->assertSee('School facilities')
            ->assertSee('data-vf-confirm-answers', false)->assertSee('Review before you submit')->getContent();
        $this->assertStringNotContainsString('data-vf-tab=', $html);
        foreach (['VER_15', 'VER_16', 'VER_17', 'VER_18', 'VER_19', 'VER_20', 'VER_21', 'VER_22', 'VER_23', 'VER_24'] as $code) {
            $this->assertStringContainsString('data-vf-extra="'.$code.'"', $html);
        }

        // the main new questions are required
        $this->put(route('verifications.save', $insp), ['action' => 'submit', 'result' => 'verified', 'extra' => $this->base()])
            ->assertSessionHasErrors(['extra.VER_15', 'extra.VER_20', 'extra.VER_22']);
        // VER_15 = yes asks the lesson plan and the children's part; class and subject are stored as lists
        $this->put(route('verifications.save', $insp), ['action' => 'submit', 'result' => 'verified', 'extra' => $this->base() + [
            'VER_15' => 'yes', 'VER_16' => ['3', '4', 'bogus'], 'VER_17' => ['maths', 'evs'], 'VER_18' => 'yes', 'VER_19' => 'most',
            'VER_20' => 'yes', 'VER_21' => 'no', 'VER_22' => 'partly', 'VER_23' => 'yes']])->assertSessionHasNoErrors();
        $answers = InspectionVerification::firstOrFail()->extraAnswers();
        // 16-12-2026 (round 56): VER_16–VER_19 were retired in round 14 (asked per class now), so a posted answer is not kept
        $this->assertArrayNotHasKey('VER_16', $answers);
        $this->assertArrayNotHasKey('VER_17', $answers);
        $this->assertSame('yes', $answers['VER_15']);
        $this->assertSame(InspectionVerification::SUBMITTED, InspectionVerification::firstOrFail()->status);
    }

    public function test_the_verify_form_offers_call_now_and_schedule_else_join_and_reschedule(): void
    {
        $insp = $this->submitted();
        $crcc = $insp->officer;
        UserLoginLog::create(['user_id' => $crcc->id, 'mobile' => $crcc->mobile, 'status' => 'success', 'session_id' => 't-'.$crcc->id,
            'login_at' => now()->subHour(), 'last_seen_at' => now()]);
        $vsk = $this->officer(UserLevel::Vsk, $this->cluster);

        $html = $this->actingAs($vsk)->get(route('verifications.edit', $insp))->assertOk()
            ->assertSee('Video call now')->assertSee('Schedule call')->assertSee('id="vf-callnow"', false)->getContent();
        $this->assertStringContainsString('form="vf-callnow"', $html);

        VskCall::create(['vsk_user_id' => $vsk->id, 'crcc_user_id' => $crcc->id, 'inspection_id' => $insp->id, 'stage' => 'after',
            'scheduled_at' => now()->addMinutes(2), 'room' => VskCall::newRoom(), 'platform' => 'jitsi', 'status' => VskCall::SCHEDULED, 'created_by' => $vsk->id]);
        $this->get(route('verifications.edit', $insp))->assertOk()->assertSee('Video Call</span></a>' /* round 25: <x-call-btn> */, false)->assertSee('data-vsk-resched', false)
            ->assertDontSee('id="vf-callnow"', false);
    }

    public function test_clusters_not_inspected_counts_schools_with_or_without_a_crcc(): void
    {
        $schools = School::where('cluster_id', $this->cluster->id)->where('status', 'active')->get();
        if ($schools->count() < 2) {
            $this->markTestSkipped('needs two schools in a cluster');
        }
        $crcc = $this->officer(UserLevel::Cluster, $this->cluster);
        $this->startInspection($crcc, $schools->first()); // a draft counts as started
        $vsk = $this->officer(UserLevel::Vsk, $this->cluster);

        $html = $this->actingAs($vsk)->get(route('vsk.clusters'))->assertOk()->getContent();
        $left = $schools->count() - 1;
        $this->assertStringContainsString('1<span>/'.$schools->count().'</span></b>', $html); // round 15: the row's coverage (1 of n visited, $left not inspected)
        $this->assertGreaterThan(0, $left);

        // every active school of the VSK user's clusters, CRCC or not, minus the one started
        $all = School::query()->where('status', 'active')->whereIn('cluster_id', Cluster::query()->whereIn('block_id',
            \App\Models\Block::where('district_id', \App\Models\Block::whereKey($this->cluster->block_id)->value('district_id'))->pluck('id'))->pluck('id'))->count();
        $this->assertMatchesRegularExpression('/<b>'.$all.'<\/b><span>Schools<\/span>/', $html); // 11-12-2026 (round 17): the Not inspected tile is gone
        $this->assertStringNotContainsString('Not inspected', $html);
    }
}
