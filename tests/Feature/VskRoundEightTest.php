<?php

namespace Tests\Feature;

use App\Enums\UserLevel;
use App\Http\Controllers\VskCallReportController;
use App\Http\Controllers\VskController;
use App\Models\Cluster;
use App\Models\DailySchoolList;
use App\Models\School;
use App\Models\User;
use App\Models\UserLoginLog;
use App\Models\VskCall;
use Tests\TestCase;

/**
 * 10-12-2026 (user request, round 8): Clusters & CRCCs redesigned (status chips ?show=), the Desk's Today's Schools tabs and
 * pagers load in place (filter-partial regions), a compact pager without the "Showing…" line, the VSK call list 10 a page.
 */
class VskRoundEightTest extends TestCase
{
    private Cluster $cluster;

    protected function setUp(): void
    {
        parent::setUp();
        $this->cluster = Cluster::orderBy('id')->firstOrFail();
    }

    private function online(User $u): void
    {
        UserLoginLog::create(['user_id' => $u->id, 'mobile' => $u->mobile, 'status' => 'success', 'session_id' => 'test-'.$u->id,
            'login_at' => now()->subHour(), 'last_seen_at' => now()]);
    }

    private function section(string $html, string $id, string $until): string
    {
        $from = strpos($html, 'id="'.$id.'"');

        return substr($html, $from, strpos($html, $until, $from) - $from);
    }

    public function test_the_desk_lists_load_in_place_with_a_compact_pager(): void
    {
        $crcc = $this->officer(UserLevel::Cluster, $this->cluster);
        $schools = School::query()->limit(VskController::TODAY_PAGE + 2)->orderBy('id')->get();
        if ($schools->count() < VskController::TODAY_PAGE + 1) {
            $this->markTestSkipped('needs TODAY_PAGE + 1 schools');
        }
        foreach ($schools as $i => $s) {
            DailySchoolList::create(['officer_id' => $crcc->id, 'list_date' => today()->toDateString(), 'school_id' => $s->id,
                'position' => $i + 1, 'reason' => 'not_inspected', 'source' => 'auto', 'status' => 'pending']);
        }
        $vsk = $this->officer(UserLevel::Vsk, $this->cluster);
        $n = $schools->count();

        $html = $this->actingAs($vsk)->get(route('vsk.desk'))->assertOk()->getContent();
        $this->assertStringContainsString('id="vsk-active" data-calls-live data-filter-region data-filter-results data-filter-links', $html);
        $this->assertStringContainsString('id="vsk-today-schools" data-calls-live data-filter-region data-filter-results', $html);
        $list = $this->section($html, 'vsk-today-schools', 'id="vsk-schedule-modal"');
        $this->assertStringContainsString('1–'.VskController::TODAY_PAGE.' of '.$n, $list); // 11-12-2026: ten a page
        $this->assertStringContainsString('pager-compact', $list);
        $this->assertStringNotContainsString('Showing', $list);

        $two = $this->section($this->get(route('vsk.desk', ['ts' => 2]))->assertOk()->getContent(), 'vsk-today-schools', 'id="vsk-schedule-modal"');
        $this->assertStringContainsString((VskController::TODAY_PAGE + 1).'–'.$n.' of '.$n, $two);
    }

    public function test_the_vsk_call_list_pages_by_ten(): void
    {
        $crcc = $this->officer(UserLevel::Cluster, $this->cluster);
        $vsk = $this->officer(UserLevel::Vsk, $this->cluster);
        for ($i = 0; $i < VskCallReportController::LIST_PAGE + 1; $i++) {
            VskCall::create(['vsk_user_id' => $vsk->id, 'crcc_user_id' => $crcc->id, 'scheduled_at' => now()->subHours($i + 1)->startOfMinute(),
                'status' => VskCall::COMPLETED, 'platform' => 'jitsi', 'room' => 'r8-room-'.$i, 'created_by' => $vsk->id, 'agenda' => 'Call '.$i]);
        }

        $this->actingAs($vsk)->get(route('reports.vsk-calls', ['period' => 'year']))->assertOk()->assertSee('1–10 of 11')->assertSee('pager-compact', false);
        $this->get(route('reports.vsk-calls', ['period' => 'year', 'page' => 2]))->assertOk()->assertSee('11–11 of 11');
    }

    public function test_clusters_page_has_kpi_tiles_and_status_chips(): void
    {
        $other = Cluster::query()->where('block_id', $this->cluster->block_id)->whereKeyNot($this->cluster->id)->with('block.district')->first();
        if (! $other) {
            $this->markTestSkipped('needs two clusters in one block');
        }
        $on = $this->officer(UserLevel::Cluster, $this->cluster, ['name' => 'Online Officer']);
        $this->officer(UserLevel::Cluster, $other, ['name' => 'Offline Officer']);
        $this->online($on);
        $vsk = $this->officer(UserLevel::Vsk, $this->cluster);

        $this->actingAs($vsk)->get(route('vsk.clusters'))->assertOk()->assertSee('VSK Desk')->assertSee('vsk-clsum-figs is-3', false) /* 14-12-2026 (round 25): one summary card */
            ->assertSee('<span>Registered CRCCs</span>', false)->assertSee('?show=online', false)->assertSee('Online Officer')->assertSee('Offline Officer');
        $results = $this->section($this->get(route('vsk.clusters', ['show' => 'online']))->assertOk()->getContent(), 'vsk-results', 'id="vsk-insp-modal"');
        $this->assertStringContainsString('Online Officer', $results);
        $this->assertStringNotContainsString('Offline Officer', $results);
    }

    public function test_active_at_the_school_and_inspecting_come_first(): void
    {
        // 10-12-2026 (round 9, user request "first priority: active, near the school and started")
        $other = Cluster::query()->where('id', '!=', $this->cluster->id)->whereIn('block_id', \App\Models\Block::where('district_id', \App\Models\Block::whereKey($this->cluster->block_id)->value('district_id'))->pluck('id'))->with('block.district')->first();
        if (! $other) {
            $this->markTestSkipped('needs two clusters in one district');
        }
        $b = $this->officer(UserLevel::Cluster, $other, ['name' => 'Aaron Online']); // first by name, but only online
        $a = $this->officer(UserLevel::Cluster, $this->cluster, ['name' => 'Zara Inspecting']);
        $bSchool = $this->schoolIn($other);
        $x = $this->schoolIn($this->cluster);
        $bSchool->forceFill(['name' => 'Bee LP School'])->save();
        $x->forceFill(['name' => 'Ex LP School', 'latitude' => 26.1445, 'longitude' => 91.7362])->save();
        foreach ([[$b, $bSchool], [$a, $x]] as [$u, $s]) {
            DailySchoolList::create(['officer_id' => $u->id, 'list_date' => today()->toDateString(), 'school_id' => $s->id,
                'position' => 1, 'reason' => 'not_inspected', 'source' => 'auto', 'status' => 'pending']);
        }
        $this->startInspection($a, $x);
        $this->online($a);
        $this->online($b);
        \App\Models\UserPosition::create(['user_id' => $a->id, 'lat' => 26.1450, 'lng' => 91.7362, 'accuracy' => 10, 'located_at' => now()]);
        \Illuminate\Support\Facades\Cache::flush();
        $vsk = $this->officer(UserLevel::Vsk, $this->cluster);

        $html = $this->actingAs($vsk)->get(route('vsk.desk'))->assertOk()->getContent();
        $list = $this->section($html, 'vsk-today-schools', 'id="vsk-schedule-modal"');
        $this->assertLessThan(strpos($list, 'Bee LP School'), strpos($list, 'Ex LP School'));
        $this->assertMatchesRegularExpression('/is-active\s+is-live/', $list);
        $this->assertLessThan(strpos($list, 'Ex LP School'), strpos($list, 'vsk-tsl-head'), 'the header row is inside the list');
        $active = $this->section($html, 'vsk-active', 'id="vsk-today"');
        $this->assertLessThan(strpos($active, 'Aaron Online'), strpos($active, 'Zara Inspecting'));
    }
}
