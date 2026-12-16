<?php

namespace Tests\Feature;

use App\Enums\UserLevel;
use App\Models\Block;
use App\Models\Cluster;
use App\Models\District;
use App\Models\Inspection;
use App\Models\School;
use App\Models\User;
use App\Models\VskCall;
use App\Services\DashboardComparison;
use Illuminate\Support\Carbon;
use Tests\TestCase;

/**
 * 15-12-2026 (round 49, user requests): a district / block / cluster opens a popup with its figures, donuts, the areas
 * under it (a cluster: its schools) and links to the inspection and video call reports; the Districts / Blocks /
 * Clusters totals open the list of that level; an inspections & video calls donut card; the Registered users total
 * strip; a plainer CRCC visits heading.
 */
class RoundFortyNineTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        Carbon::setTestNow('2026-11-20 10:00:00');
    }

    protected function tearDown(): void
    {
        Carbon::setTestNow();
        parent::tearDown();
    }

    private function submitted(School $s, User $officer, string $date): Inspection
    {
        return Inspection::create([
            'officer_id' => $officer->id, 'school_id' => $s->id, 'inspection_date' => $date, 'started_at' => $date.' 09:00:00',
            'submitted_at' => $date.' 11:00:00', 'district_id' => $s->district_id, 'block_id' => $s->block_id,
            'cluster_id' => $s->cluster_id, 'state_code' => '18', 'district_code' => 'D', 'block_code' => 'B', 'cluster_code' => 'C',
            'status' => 'submitted', 'questionnaire_version' => 2,
        ]);
    }

    private function videoCall(User $vsk, User $crcc, string $at, string $status, ?School $school = null): VskCall
    {
        return VskCall::create(['vsk_user_id' => $vsk->id, 'crcc_user_id' => $crcc->id, 'scheduled_at' => $at, 'room' => VskCall::newRoom(),
            'platform' => 'jitsi', 'status' => $status, 'created_by' => $vsk->id, 'school_id' => $school?->id]);
    }

    /** A cluster with an active school, its CRCC, a VSK user and one completed, one scheduled and one cancelled call this month. */
    private function scene(): array
    {
        $school = School::where('status', 'active')->whereNotNull('cluster_id')->orderBy('id')->firstOrFail();
        $cluster = Cluster::findOrFail($school->cluster_id);
        $crcc = $this->officer(UserLevel::Cluster, $cluster);
        $vsk = $this->officer(UserLevel::Vsk, $cluster);
        $this->submitted($school, $crcc, '2026-11-18');
        $this->videoCall($vsk, $crcc, '2026-11-17 11:00:00', VskCall::COMPLETED, $school);
        $this->videoCall($vsk, $crcc, '2026-11-19 11:00:00', VskCall::SCHEDULED);
        $this->videoCall($vsk, $crcc, '2026-11-19 12:00:00', VskCall::CANCELLED);

        return [$school, $cluster];
    }

    public function test_dashboard_has_the_inspections_and_video_calls_donuts(): void
    {
        $this->scene();
        $res = $this->actingAs($this->admin())->get(route('dashboard', ['full' => 1]))->assertOk();
        $cp = $res->viewData('compare');
        $this->assertSame(['completed' => 1, 'scheduled' => 1, 'cancelled' => 1, 'missed' => 0, 'total' => 3], $cp['callStatus']); // round 56: + missed
        $res->assertSee('data-dash-donuts', false)->assertSee('Inspections &amp; video calls · this month', false)
            ->assertSee('data-donut="inspections"', false)->assertSee('data-donut="calls"', false)
            ->assertSee('Not inspected yet')->assertSee('All video calls')
            ->assertSeeInOrder(['data-dash-donuts', 'data-dash-visits', 'data-dash-users', 'data-dash-area-table'], false);
    }

    public function test_area_names_and_totals_open_the_popup(): void
    {
        [$school, $cluster] = $this->scene();
        $html = $this->actingAs($this->admin())->get(route('dashboard', ['full' => 1]))->assertOk()->getContent();
        $this->assertStringContainsString('id="dashAreaModal"', $html);
        $this->assertStringContainsString(e(route('dashboard.area', ['kind' => 'district', 'id' => $school->district_id])), $html);
        foreach (['districts', 'blocks', 'clusters'] as $level) {
            $this->assertStringContainsString(e(route('dashboard.areas', ['level' => $level])), $html);
        }
        $this->assertStringContainsString('data-area-open data-no-partial', $html, 'filter-partial.js leaves the popup links alone');
    }

    public function test_district_popup_shows_figures_blocks_and_report_links(): void
    {
        [$school] = $this->scene();
        $district = District::findOrFail($school->district_id);
        $res = $this->actingAs($this->admin())->get(route('dashboard.area', ['kind' => 'district', 'id' => $district->id]))->assertOk();
        $res->assertSee('data-area-popup', false)->assertSee($district->label)
            ->assertSee(Block::findOrFail($school->block_id)->label)
            ->assertSee('Inspection report')->assertSee('Video call report')
            ->assertDontSee('<html', false);
        $html = $res->getContent();
        $this->assertStringContainsString(e(route('reports.coverage')).'?type=custom', $html);
        $this->assertMatchesRegularExpression('/reports\/coverage\?[^"]*district_id='.$district->id.'[^"]*level=block/', $html);
        $this->assertMatchesRegularExpression('/reports\/video-calls\?[^"]*district_id='.$district->id.'/', $html);

        $d = app(DashboardComparison::class)->areaDetail($this->admin(), 'month', 'district', $district->id);
        $this->assertSame(1, $d['totals']['inspected']);
        $this->assertSame(1, $d['totals']['calls']);
        $this->assertSame(3, $d['callStatus']['total']);
        $this->assertSame('block', $d['child']);
        $this->assertSame(School::where('status', 'active')->where('district_id', $district->id)->count(), $d['totals']['schools']);
    }

    public function test_cluster_popup_lists_its_schools_with_the_inspection_date_and_calls(): void
    {
        [$school, $cluster] = $this->scene();
        $res = $this->actingAs($this->admin())->get(route('dashboard.area', ['kind' => 'cluster', 'id' => $cluster->id]))->assertOk();
        $res->assertSee($cluster->label)->assertSee($school->name)->assertSee('18-11-2026')->assertSee('mb-0 dap-schools', false)
            ->assertSee('cluster_id='.$cluster->id, false);
        $row = collect(app(DashboardComparison::class)->areaDetail($this->admin(), 'month', 'cluster', $cluster->id)['schools'])->firstWhere('name', $school->name);
        $this->assertSame(['2026-11-18', 1, 1], [$row['date'], $row['inspections'], $row['calls']]);
    }

    public function test_popups_stay_inside_the_viewers_area(): void
    {
        [$school, $cluster] = $this->scene();
        $otherDistrict = District::whereKeyNot($school->district_id)->whereHas('schools', fn ($q) => $q->where('status', 'active'))->orderBy('id')->firstOrFail();
        $otherBlock = Block::where('district_id', $otherDistrict->id)->whereHas('schools', fn ($q) => $q->where('status', 'active'))->orderBy('id')->firstOrFail();

        $dp = $this->districtProgrammer($cluster);
        $this->actingAs($dp)->get(route('dashboard.area', ['kind' => 'district', 'id' => $school->district_id]))->assertOk();
        $this->actingAs($dp)->get(route('dashboard.area', ['kind' => 'block', 'id' => $school->block_id]))->assertOk();
        $this->actingAs($dp)->get(route('dashboard.area', ['kind' => 'district', 'id' => $otherDistrict->id]))->assertNotFound();
        $this->actingAs($dp)->get(route('dashboard.area', ['kind' => 'block', 'id' => $otherBlock->id]))->assertNotFound();

        $mis = $this->blockMis($cluster);
        $this->actingAs($mis)->get(route('dashboard.area', ['kind' => 'cluster', 'id' => $cluster->id]))->assertOk();
        $this->actingAs($mis)->get(route('dashboard.area', ['kind' => 'block', 'id' => $otherBlock->id]))->assertNotFound();

        $this->actingAs($this->officer(UserLevel::Cluster, $cluster))->get(route('dashboard.area', ['kind' => 'cluster', 'id' => $cluster->id]))->assertForbidden();
        $this->actingAs($this->admin())->getJson(route('dashboard.area', ['kind' => 'district', 'id' => 'abc']))->assertUnprocessable();
        $this->actingAs($this->admin())->getJson(route('dashboard.area', ['kind' => 'state', 'id' => 1]))->assertUnprocessable();

        // the State Admin's district view: only that district
        $this->actingAs($this->admin())->get(route('dashboard.area', ['kind' => 'block', 'id' => $school->block_id, 'view_district' => $school->district_id]))->assertOk();
        $this->actingAs($this->admin())->get(route('dashboard.area', ['kind' => 'block', 'id' => $otherBlock->id, 'view_district' => $school->district_id]))->assertNotFound();
    }

    public function test_level_list_is_searchable_and_paged(): void
    {
        $this->scene();
        $admin = $this->admin();
        $clusters = Cluster::whereHas('schools', fn ($q) => $q->where('status', 'active'))->count();
        $res = $this->actingAs($admin)->get(route('dashboard.areas', ['level' => 'clusters']))->assertOk()->assertSee('data-area-list', false);
        $res->assertSee('Clusters · '.number_format($clusters), false);
        $l = app(DashboardComparison::class)->areaList($admin, 'month', 'cluster', null, 1, route('dashboard.areas'));
        $this->assertSame($clusters, $l['rows']->total());
        $this->assertLessThanOrEqual(50, count($l['rows']->items()));

        $one = Cluster::whereHas('schools', fn ($q) => $q->where('status', 'active'))->orderBy('id')->firstOrFail();
        $found = app(DashboardComparison::class)->areaList($admin, 'month', 'cluster', $one->code, 1, route('dashboard.areas'));
        $this->assertContains($one->label, array_column($found['rows']->items(), 'name'));
        $this->actingAs($admin)->get(route('dashboard.areas', ['level' => 'clusters', 'q' => $one->code]))->assertOk()->assertSee($one->label);
        $this->actingAs($admin)->getJson(route('dashboard.areas', ['level' => 'schools']))->assertUnprocessable();
    }

    public function test_registered_users_total_strip_and_crcc_heading(): void
    {
        $cluster = Cluster::orderBy('id')->firstOrFail();
        $this->officer(UserLevel::Cluster, $cluster);
        $res = $this->actingAs($this->admin())->get(route('dashboard', ['full' => 1]))->assertOk();
        $us = $res->viewData('compare')['users'];
        $res->assertSee('data-users-hero', false)
            ->assertSee('<b data-users-all>'.number_format($us['total']).'</b>', false)
            ->assertSee('<b data-users-active>'.number_format($us['active']).'</b>', false)
            ->assertSee('<b data-users-pending>'.number_format($us['pending']).'</b>', false)
            ->assertSee('<b data-users-other>'.number_format($us['total'] - $us['active'] - $us['pending']).'</b>', false)
            ->assertSee('class="dus-stack"', false)->assertSee('Inactive &amp; other', false)
            ->assertSee('Number of Schools Visited by CRCCs per Day')->assertSee('Cluster Resource Centre Coordinator')
            ->assertDontSee('CRCC school visits in a day');
    }
}
