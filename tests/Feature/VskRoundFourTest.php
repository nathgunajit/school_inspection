<?php

namespace Tests\Feature;

use App\Enums\UserLevel;
use App\Models\AuditLog;
use App\Models\Cluster;
use App\Models\DailySchoolList;
use App\Models\User;
use App\Models\UserLoginLog;
use App\Models\UserPosition;
use App\Models\VskCall;
use App\Verification\CallChecklist;
use Tests\TestCase;

/**
 * 10-12-2026 (user request, VSK round 4): the call checklist beside the call, the Desk's "Live at schools now" and
 * Today's Schools tabs, the call report without the call list and the Call about / Verification filters.
 */
class VskRoundFourTest extends TestCase
{
    private Cluster $cluster;

    protected function setUp(): void
    {
        parent::setUp();
        $this->cluster = Cluster::orderBy('id')->firstOrFail();
    }

    private function makeCall(User $vsk, User $crcc, array $x = []): VskCall
    {
        return VskCall::create($x + ['vsk_user_id' => $vsk->id, 'crcc_user_id' => $crcc->id, 'scheduled_at' => now(),
            'room' => VskCall::newRoom(), 'platform' => 'jitsi', 'status' => VskCall::SCHEDULED, 'created_by' => $vsk->id]);
    }

    private function online(User $u): void
    {
        UserLoginLog::create(['user_id' => $u->id, 'mobile' => $u->mobile, 'status' => 'success', 'session_id' => 'test-'.$u->id,
            'login_at' => now()->subHour(), 'last_seen_at' => now()]);
    }

    public function test_the_vsk_fills_the_call_checklist_beside_the_call(): void
    {
        $crcc = $this->officer(UserLevel::Cluster, $this->cluster);
        $vsk = $this->officer(UserLevel::Vsk, $this->cluster);
        $insp = $this->startInspection($crcc, $this->schoolIn($this->cluster));
        $call = $this->makeCall($vsk, $crcc, ['inspection_id' => $insp->id, 'school_id' => $insp->school_id, 'stage' => 'during']);

        // the room: Questions (the checklist) and the inspection being filled
        $this->actingAs($vsk)->get(route('vsk-calls.room', $call))->assertOk()
            ->assertSee('Ask the CRCC')->assertSee(CallChecklist::QUESTIONS['CQ_01'][0])->assertSee('id="room-live"', false)->assertSee('Inspection');

        // saved (cleaned: unknown codes and answers dropped), the first save audited once
        $this->patchJson(route('vsk-calls.checklist', $call), ['cl' => [
            'CQ_01' => ['a' => 'yes', 'r' => ' Present '], 'CQ_02' => ['a' => 'no', 'r' => '2 absent'], 'CQ_03' => ['a' => 'maybe', 'r' => ''],
            'CQ_99' => ['a' => 'yes'], 'CQ_07' => ['a' => 'na'],
        ]])->assertOk()->assertJsonPath('summary', '1 Yes · 1 No · 1 N/A');
        $this->assertSame(['CQ_01' => ['a' => 'yes', 'r' => 'Present'], 'CQ_02' => ['a' => 'no', 'r' => '2 absent'], 'CQ_07' => ['a' => 'na', 'r' => '']],
            $call->fresh()->checklist);
        $this->patchJson(route('vsk-calls.checklist', $call), ['cl' => ['CQ_01' => ['a' => 'yes']]])->assertOk();
        $this->assertSame(1, AuditLog::where('action', 'vsk_call_checklist_saved')->count());

        // only the call's VSK user
        $this->actingAs($crcc)->patchJson(route('vsk-calls.checklist', $call), ['cl' => []])->assertForbidden();
        $this->actingAs($this->officer(UserLevel::Vsk, $this->cluster))->patchJson(route('vsk-calls.checklist', $call), ['cl' => []])->assertForbidden();

        // shown on the past call; a column of the report's Excel
        $call->update(['status' => VskCall::COMPLETED, 'completed_at' => now()]);
        $this->actingAs($vsk)->get(route('vsk-calls.index'))->assertOk()->assertSee('Checklist · 1 Yes');
        $this->assertContains('Call checklist', \App\Http\Controllers\VskCallReportController::HEADS);
        $this->get(route('reports.vsk-calls.export'))->assertOk()->assertDownload();
    }

    public function test_the_desk_puts_the_crccs_at_a_school_on_top(): void
    {
        $crcc = $this->officer(UserLevel::Cluster, $this->cluster, ['name' => 'Arjun Saikia']);
        $vsk = $this->officer(UserLevel::Vsk, $this->cluster);
        $school = $this->schoolIn($this->cluster);
        $school->forceFill(['latitude' => 26.1445, 'longitude' => 91.7362])->save();
        DailySchoolList::create(['officer_id' => $crcc->id, 'list_date' => today()->toDateString(), 'school_id' => $school->id,
            'position' => 1, 'reason' => 'not_inspected', 'source' => 'auto', 'status' => 'pending']);

        // nobody at a school yet
        $this->actingAs($vsk)->get(route('vsk.desk'))->assertOk()->assertSee("Today's Schools", false)->assertSee('No CRCC online or inspecting now.') // 10-12-2026 (round 7): Active CRCCs
            ->assertDontSee('vsk-ac-card is-near', false);

        $this->online($crcc);
        UserPosition::create(['user_id' => $crcc->id, 'lat' => 26.1450, 'lng' => 91.7362, 'accuracy' => 10, 'located_at' => now()]);
        $this->startInspection($crcc, $school);
        \Illuminate\Support\Facades\Cache::flush();
        $html = $this->actingAs($vsk)->get(route('vsk.desk'))->assertOk()->assertSee('vsk-ac-row is-near', false)
            ->assertSee('id="vsk-today-schools" data-calls-live', false)->assertSee('Inspecting')->assertSee('Instant call ·') // 10-12-2026 (round 6): online within the radius
            ->assertSee('data-ts-tags="nearnow near online started"', false)->getContent();
        $live = substr($html, strpos($html, 'vsk-ac-row is-near'), 6000);
        $this->assertStringContainsString($school->name, $live);
        $this->assertStringContainsString('name="school"', $live, 'the call is about the school');
    }
}
