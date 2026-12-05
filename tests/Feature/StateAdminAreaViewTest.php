<?php

namespace Tests\Feature;

use App\Enums\UserLevel;
use App\Models\Block;
use App\Models\Cluster;
use App\Models\District;
use App\Models\Inspection;
use App\Models\School;
use App\Models\User;
use Illuminate\Support\Carbon;
use Tests\TestCase;

/**
 * 05-12-2026 (user request "State Admin dashboard like the District Programmer's for district-level data and the Block
 * MIS's for block-level data"): the State Admin picks a district or a block and sees that area's District Programmer /
 * Block MIS dashboard (DashboardCharts::areaViewer()).
 */
class StateAdminAreaViewTest extends TestCase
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

    private function inspection(School $s, User $officer, string $date): Inspection
    {
        return Inspection::create([
            'officer_id' => $officer->id, 'school_id' => $s->id, 'inspection_date' => $date, 'started_at' => $date.' 09:00:00',
            'submitted_at' => $date.' 11:00:00', 'district_id' => $s->district_id, 'block_id' => $s->block_id, 'cluster_id' => $s->cluster_id,
            'state_code' => '18', 'district_code' => 'D', 'block_code' => 'B', 'cluster_code' => 'C', 'status' => 'submitted', 'questionnaire_version' => 2,
        ]);
    }

    public function test_a_district_shows_the_district_programmer_dashboard_of_that_district(): void
    {
        $cluster = Cluster::orderBy('id')->first();
        $district = $cluster->block->district;
        $this->inspection($this->schoolIn($cluster), $this->officer(UserLevel::Cluster, $cluster), '2026-11-10');
        $admin = $this->admin();

        // the state view has the picker, nothing picked
        $this->actingAs($admin)->get(route('dashboard'))->assertOk()
            ->assertSee('data-area-view', false)->assertSee('Whole state')->assertSee('dash-state', false)->assertDontSee('Back to state');

        $res = $this->get(route('dashboard', ['view_district' => $district->id]))->assertOk()
            ->assertSee('data-admin-charts', false)->assertDontSee('dash-state', false)->assertDontSee('dash-period-year', false)
            ->assertSee('Block-wise inspection')->assertSee('Schools in '.$district->label)
            ->assertSee('as the District Programmer sees it')->assertSee('Back to state')
            ->assertSee('Whole district') // the block select of the district
            ->assertSee(e(route('reports.coverage', ['district_id' => $district->id])), false);
        $ch = $res->viewData('charts');
        $this->assertSame('block', $ch['areas']['level']);
        $this->assertEqualsCanonicalizing(School::where('district_id', $district->id)->where('status', 'active')->distinct()->pluck('block_id')->all(), array_column($ch['areas']['rows'], 'id'));
        $this->assertSame(School::where('district_id', $district->id)->where('status', 'active')->count(), $ch['kpis']['schools']);
        $this->assertSame(1, $ch['kpis']['month']);
        $this->assertNull($ch['drill']);
        $this->assertSame(['district_id' => $district->id], $ch['area_args']);
        // the block rows drill with the view kept (AJAX card)
        $this->assertStringContainsString('view_district='.$district->id, $ch['areas']['rows'][0]['drill_href']);

        // the AJAX drill of that card: a block of the district → its clusters
        $a = $this->get(route('dashboard.top', ['areas', 'view_district' => $district->id, 'block_id' => $cluster->block_id]))->assertOk()->viewData('a');
        $this->assertSame('cluster', $a['level']);
        $this->assertEqualsCanonicalizing(School::where('block_id', $cluster->block_id)->where('status', 'active')->distinct()->pluck('cluster_id')->all(), array_column($a['rows'], 'id'));
    }

    public function test_a_block_shows_the_block_mis_dashboard_of_that_block(): void
    {
        $cluster = Cluster::orderBy('id')->first();
        $block = $cluster->block;
        $res = $this->actingAs($this->admin())->get(route('dashboard', ['view_district' => $block->district_id, 'view_block' => $block->id]))->assertOk()
            ->assertSee('dash-mis', false)->assertSee('Cluster-wise inspection')->assertSee('as the Block MIS sees it')
            ->assertSee(e(route('dashboard', ['period' => 'week', 'view_district' => $block->district_id, 'view_block' => $block->id])), false);
        $ch = $res->viewData('charts');
        $this->assertSame('cluster', $ch['areas']['level']);
        $this->assertEqualsCanonicalizing(School::where('block_id', $block->id)->where('status', 'active')->distinct()->pluck('cluster_id')->all(), array_column($ch['areas']['rows'], 'id'));
        $this->assertSame(['district_id' => $block->district_id, 'block_id' => $block->id], $ch['area_args']);

        // the Block MIS period tabs keep the block
        $this->get(route('dashboard', ['period' => 'week', 'view_district' => $block->district_id, 'view_block' => $block->id]))->assertOk()
            ->assertSee('dash-mis', false);
        $this->assertSame('week', $this->get(route('dashboard', ['period' => 'week', 'view_block' => $block->id]))->viewData('charts')['period']['key']);
    }

    public function test_unknown_areas_and_other_users_keep_their_own_view(): void
    {
        $cluster = Cluster::orderBy('id')->first();
        $otherDistrict = District::where('id', '!=', $cluster->block->district_id)->orderBy('id')->first();
        $admin = $this->admin();

        // an unknown district, or a block outside the picked district: the state view
        $this->actingAs($admin)->get(route('dashboard', ['view_district' => 999999]))->assertOk()->assertSee('dash-state', false)->assertDontSee('Back to state');
        if ($otherDistrict) {
            $this->get(route('dashboard', ['view_district' => $otherDistrict->id, 'view_block' => $cluster->block_id]))->assertOk()->assertSee('dash-state', false);
        }

        // a District Programmer cannot look at another district through the parameter, and has no picker
        $dp = $this->districtProgrammer($cluster);
        $res = $this->actingAs($dp)->get(route('dashboard', ['view_district' => $otherDistrict?->id ?? 999999]))->assertOk()->assertDontSee('data-area-view', false);
        $this->assertNull($res->viewData('areaView'));
        $this->assertEqualsCanonicalizing(Block::where('district_id', $cluster->block->district_id)->whereIn('id', School::where('status', 'active')->select('block_id'))->pluck('id')->all(),
            array_column($res->viewData('charts')['areas']['rows'], 'id'));
        $this->assertNull(\App\Services\DashboardCharts::areaViewer($dp, $cluster->block->district_id, null));
    }
}
