<?php

namespace Tests\Feature;

use App\Enums\UserLevel;
use App\Models\Cluster;
use App\Models\DailySchoolList;
use App\Models\UserLoginLog;
use App\Models\UserPosition;
use App\Models\VskCall;
use Tests\TestCase;

/**
 * 11-12-2026 (round 16, user requests): Today's Schools rows carry one colour per state (st-live / st-near / st-insp /
 * st-online / st-done) with a legend; Clusters & CRCCs has separate Cluster, CRCC, Inspection and Call report columns.
 */
class VskRoundSixteenTest extends TestCase
{
    private Cluster $cluster;

    protected function setUp(): void
    {
        parent::setUp();
        $this->cluster = Cluster::orderBy('id')->firstOrFail();
    }

    private function todayRow(string $html, $school): string
    {
        $from = strpos($html, 'id="vsk-today-schools"');
        $list = substr($html, $from);
        $at = strpos($list, $school->name);
        $tr = strrpos(substr($list, 0, $at), '<tr class="vsk-tsl-row');

        return substr($list, $tr, $at - $tr);
    }

    public function test_todays_schools_rows_are_coloured_by_state(): void
    {
        $crcc = $this->officer(UserLevel::Cluster, $this->cluster);
        $school = $this->schoolIn($this->cluster);
        $school->forceFill(['latitude' => 26.1445, 'longitude' => 91.7362])->save();
        DailySchoolList::create(['officer_id' => $crcc->id, 'list_date' => today()->toDateString(), 'school_id' => $school->id,
            'position' => 1, 'reason' => 'not_inspected', 'source' => 'auto', 'status' => 'pending']);
        $this->startInspection($crcc, $school);
        UserLoginLog::create(['user_id' => $crcc->id, 'mobile' => $crcc->mobile, 'status' => 'success', 'session_id' => 'test-'.$crcc->id,
            'login_at' => now()->subHour(), 'last_seen_at' => now()]);
        $pos = UserPosition::create(['user_id' => $crcc->id, 'lat' => 26.1450, 'lng' => 91.7362, 'accuracy' => 10, 'located_at' => now()]);
        \Illuminate\Support\Facades\Cache::flush();
        $vsk = $this->officer(UserLevel::Vsk, $this->cluster);

        $html = $this->actingAs($vsk)->get(route('vsk.desk'))->assertOk()->assertSee('vsk-tsl-legend', false)->assertSee('Live at school')->getContent();
        $this->assertStringContainsString('vsk-tsl-row st-live', $this->todayRow($html, $school));

        // inspecting but about 2 km away: amber
        $pos->update(['lat' => 26.1625]);
        \Illuminate\Support\Facades\Cache::flush();
        $html = $this->get(route('vsk.desk'))->assertOk()->getContent();
        $this->assertStringContainsString('vsk-tsl-row st-insp', $this->todayRow($html, $school));
    }

    public function test_clusters_have_inspection_and_call_report_columns(): void
    {
        $crcc = $this->officer(UserLevel::Cluster, $this->cluster);
        $vsk = $this->officer(UserLevel::Vsk, $this->cluster);
        VskCall::create(['vsk_user_id' => $vsk->id, 'crcc_user_id' => $crcc->id, 'scheduled_at' => now()->subMinutes(5),
            'room' => VskCall::newRoom(), 'platform' => 'jitsi', 'status' => VskCall::COMPLETED, 'created_by' => $vsk->id]);

        $html = $this->actingAs($vsk)->get(route('vsk.clusters'))->assertOk()
            ->assertSeeInOrder(['Cluster</span>', 'CRCC</span>', 'Coverage</span>', 'Visits</span>', 'Video calls</span>', 'Inspection</span>', 'Call report</span>'], false)
            ->getContent();
        $this->assertStringContainsString('data-vsk-insp-pop="'.route('vsk.inspections-popup', ['cluster' => $this->cluster->id]).'"', $html);
        $report = route('reports.vsk-calls', ['period' => 'custom', 'from' => now()->startOfMonth()->toDateString(), 'to' => now()->toDateString(), 'crcc' => $crcc->id]);
        $this->assertStringContainsString('href="'.e($report).'" class="vsk-crow-btn is-report"', $html);
        $this->assertStringContainsString('vsk-crow-name', $html);
        $this->assertStringContainsString($crcc->mobile, $html);
    }
}
