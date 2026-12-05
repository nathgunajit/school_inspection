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
            // 05-12-2026 (later): the District Programmer's dashboard is the State Admin's layout over the district
            ->assertSee('data-admin-charts', false)->assertSee('dash-state', false)->assertSee('dash-period-year', false)
            ->assertSee(e(route('dashboard', ['year' => 2026, 'month' => 10, 'view_district' => $district->id])), false)
            ->assertSee('Block-wise inspection')->assertSee('Schools in '.$district->label)
            ->assertSee('as the District Programmer sees it')->assertSee('Back to state')
            ->assertSee('Whole district') // the block select of the district
            ->assertSee(e(route('reports.coverage', ['district_id' => $district->id])), false);
        $ch = $res->viewData('charts');
        $this->assertSame('block', $ch['areas']['level']);
        $this->assertEqualsCanonicalizing(School::where('district_id', $district->id)->where('status', 'active')->distinct()->pluck('block_id')->all(), array_column($ch['areas']['rows'], 'id'));
        $this->assertSame(School::where('district_id', $district->id)->where('status', 'active')->count(), $ch['kpis']['schools']);
        $this->assertSame(1, $ch['kpis']['month']);
        $this->assertSame('blocks', $ch['drill']['level']);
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
            ->assertSee('dash-state', false)->assertSee('Cluster-wise inspection')->assertSee('as the Block MIS sees it')
            ->assertSee(e(route('dashboard', ['year' => 2026, 'month' => 10, 'view_district' => $block->district_id, 'view_block' => $block->id])), false);
        $ch = $res->viewData('charts');
        $this->assertSame('cluster', $ch['areas']['level']);
        $this->assertEqualsCanonicalizing(School::where('block_id', $block->id)->where('status', 'active')->distinct()->pluck('cluster_id')->all(), array_column($ch['areas']['rows'], 'id'));
        $this->assertSame(['district_id' => $block->district_id, 'block_id' => $block->id], $ch['area_args']);

        // the Year / month keeps the block
        $this->assertSame('custom', $this->get(route('dashboard', ['year' => 2026, 'month' => 10, 'view_block' => $block->id]))->assertOk()->assertSee('dash-state', false)
            ->viewData('charts')['period']['key']);
        $this->assertSame(['clusters'], array_keys($ch['drill']['tabs']));
    }

    /** 05-12-2026 (later, user request): the picker reloads the dashboard section by AJAX (filter-partial.js, #dashMain). */
    public function test_the_picker_and_the_dashboard_figures_form_one_ajax_region(): void
    {
        $cluster = Cluster::orderBy('id')->first();
        $this->actingAs($this->admin());

        $html = $this->get(route('dashboard'))->assertOk()
            ->assertSee('id="dashMain"', false)->assertSee('data-filter-region', false)->assertSee('data-filter data-filter-region data-loader-text', false)
            ->assertSee('data-autosubmit data-clears="view_block,view_cluster"', false)->assertDontSee('Whole block')
            ->assertSee('data-no-partial', false) // the Top 10 / area cards keep their own AJAX
            ->getContent();
        // 05-12-2026 (later, user request "VIEW filter on the header top"): the picker is its own region in the top bar
        // (id dashView, before #dashMain); #dashMain holds the tiles and the graphs
        $top = substr($html, strpos($html, 'class="app-topbar"'), strpos($html, 'id="dashMain"') - strpos($html, 'class="app-topbar"'));
        $this->assertStringContainsString('id="dashView"', substr($top, 0, strpos($top, 'topbar-right')));
        $region = substr($html, strpos($html, 'id="dashMain"'));
        $this->assertStringNotContainsString('data-area-view', $region);
        $this->assertStringContainsString('kpi-card', $region);
        $this->assertStringContainsString('data-admin-charts', $region);

        // the section load (X-Filter-Partial) of a block view: the region with the Cluster select
        $this->get(route('dashboard', ['view_district' => $cluster->block->district_id, 'view_block' => $cluster->block_id]), ['X-Filter-Partial' => '1'])->assertOk()
            ->assertSee('id="dashMain"', false)->assertSee('id="dashView"', false)->assertSee('Whole block')->assertSee('name="view_cluster"', false)->assertSee('as the Block MIS sees it');

        // 05-12-2026 (user request "Period filter ajax based without reload"): the District Programmer and the Block MIS have the
        // region too (no picker): a hidden filter form switches filter-partial.js on, the period bar is inside the region
        $dp = $this->districtProgrammer($cluster);
        $html = $this->actingAs($dp)->get(route('dashboard'))->assertOk()
            ->assertSee('id="dashMain"', false)->assertSee('data-filter data-loader-text="Loading the dashboard…" hidden', false)
            ->assertDontSee('data-area-view', false)->assertSee('data-period-bar', false)->assertSee('dash-year-arrow', false)->getContent();
        $this->assertStringContainsString('data-period-bar', substr($html, strpos($html, 'id="dashMain"')));
        $part = $this->get(route('dashboard', ['year' => 2026, 'month' => 9]), ['X-Filter-Partial' => '1'])->assertOk()->assertSee('id="dashMain"', false);
        $this->assertSame(9, $part->viewData('charts')['period']['month']);
        $this->actingAs($this->blockMis($cluster))->get(route('dashboard'))->assertOk()
            ->assertSee('id="dashMain"', false)->assertSee('data-period-bar', false)->assertDontSee('data-area-view', false);
        // an inspecting officer (no graphs) has no region
        $this->actingAs($this->officer(UserLevel::Cluster, $cluster))->get(route('dashboard'))->assertOk()->assertDontSee('id="dashMain"', false);
    }

    /** 05-12-2026 (later, user request): a cluster shows the Block MIS dashboard of its block, narrowed to that cluster. */
    public function test_a_cluster_shows_the_block_mis_dashboard_of_that_cluster_only(): void
    {
        $block = Block::query()->whereIn('id', School::where('status', 'active')->select('block_id'))->orderBy('id')->get()
            ->first(fn ($b) => School::where('block_id', $b->id)->where('status', 'active')->distinct()->count('cluster_id') > 1);
        $this->assertNotNull($block, 'a block with schools in two clusters');
        [$c1, $c2] = Cluster::with('block')->where('block_id', $block->id)->whereIn('id', School::where('status', 'active')->select('cluster_id'))->orderBy('id')->take(2)->get()->all();
        $this->inspection($this->schoolIn($c1), $this->officer(UserLevel::Cluster, $c1), '2026-11-10');
        $this->inspection($this->schoolIn($c2), $this->officer(UserLevel::Cluster, $c2), '2026-11-11');
        $this->inspection($this->schoolIn($c2), $this->officer(UserLevel::Cluster, $c2), '2026-11-12');
        $admin = $this->admin();

        $q = ['view_district' => $block->district_id, 'view_block' => $block->id, 'view_cluster' => $c1->id];
        $res = $this->actingAs($admin)->get(route('dashboard', $q))->assertOk()
            ->assertSee('dash-state', false)->assertSee('as the Block MIS sees it, this cluster only')->assertSee($c1->label)
            ->assertSee(e(route('dashboard', ['year' => 2026, 'month' => 10] + $q)), false);
        $ch = $res->viewData('charts');
        $this->assertSame(School::where('cluster_id', $c1->id)->where('status', 'active')->count(), $ch['kpis']['schools']);
        $this->assertSame(1, $ch['kpis']['month']);
        $this->assertSame([$c1->id], array_column($ch['areas']['rows'], 'id'));
        $this->assertSame(['district_id' => $block->district_id, 'block_id' => $block->id, 'cluster_id' => $c1->id], $ch['area_args']);
        $this->assertSame($c1->id, $res->viewData('areaPick')['cluster']);

        // the whole block counts both clusters
        $this->assertSame(3, $this->get(route('dashboard', ['view_district' => $block->district_id, 'view_block' => $block->id]))->viewData('charts')['kpis']['month']);
        // a cluster alone finds its block and district
        $this->assertSame('cluster', $this->get(route('dashboard', ['view_cluster' => $c2->id]))->viewData('areaView')['kind']);

        // a cluster outside the picked block: the state view
        $other = Cluster::where('block_id', '!=', $block->id)->orderBy('id')->first();
        if ($other) {
            $this->get(route('dashboard', ['view_block' => $block->id, 'view_cluster' => $other->id]))->assertOk()->assertSee('dash-state', false);
        }
        // a District Programmer cannot narrow through the parameter
        $this->assertNull(\App\Services\DashboardCharts::areaViewer($this->districtProgrammer($c1), null, null, $c1->id));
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
