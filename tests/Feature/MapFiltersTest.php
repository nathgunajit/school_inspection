<?php

namespace Tests\Feature;

use App\Enums\InspectionStatus;
use App\Enums\UserLevel;
use App\Models\AssemblyConstituency;
use App\Models\Cluster;
use App\Models\InspectionAnswer;
use App\Models\ParliamentaryConstituency;
use App\Models\School;
use Tests\TestCase;

/** 04-12-2026 (user request): Map View filters LAC, Status (Inspected / Pending) and No internet only, and the base map layers. */
class MapFiltersTest extends TestCase
{
    private function ac(string $code): AssemblyConstituency
    {
        $pc = ParliamentaryConstituency::firstOrCreate(['code' => 'PC01'], ['name' => 'Test PC', 'is_active' => true]);

        return AssemblyConstituency::create(['code' => $code, 'name' => 'LAC '.$code, 'pc_id' => $pc->id, 'is_active' => true]);
    }

    private function submit($i, ?string $net = null): void
    {
        $i->update(['status' => InspectionStatus::Submitted, 'submitted_at' => now(), 'inspection_no' => 'SI/MF/'.$i->id]);
        if ($net) {
            InspectionAnswer::create(['inspection_id' => $i->id, 'step' => 1, 'question_code' => 'NET_01', 'value' => $net]);
        }
    }

    /** 04-12-2026 (later, user request): Google Streets / Satellite / Terrain first; MAP_GOOGLE_LAYERS=false leaves them out. */
    public function test_google_layers_come_first_and_can_be_switched_off(): void
    {
        $layers = \App\Http\Controllers\MapController::baseLayers();
        $this->assertSame(['gsimple', 'google', 'ghybrid', 'gsat'], array_slice(array_keys($layers), 0, 4)); // 11-12-2026: Google Simple first
        $this->assertStringContainsString('apistyle=', $layers['gsimple']['url']);
        $this->assertArrayNotHasKey('gterrain', $layers); // 05-12-2026 (user request): Google Terrain removed
        $this->assertSame(['0', '1', '2', '3'], $layers['google']['subdomains']);
        // 04-12-2026 (later): Hybrid = lyrs=y, Satellite = lyrs=s (imagery only), roads overlay = lyrs=h
        $this->assertStringContainsString('lyrs=y', $layers['ghybrid']['url']);
        $this->assertStringContainsString('lyrs=s', $layers['gsat']['url']);
        $this->actingAs($this->officer(UserLevel::State))->get(route('map.index'))->assertOk()
            ->assertSee('data-map-layer="google"', false)->assertSee('data-map-layer="ghybrid"', false)->assertSee('mt{s}.google.com', false)
            ->assertSee('id="fGRoads"', false)->assertSee('lyrs=h', false);

        config(['inspection.map.google_layers' => false]);
        $this->assertSame('voyager', array_key_first(\App\Http\Controllers\MapController::baseLayers()));
        $this->actingAs($this->officer(UserLevel::State))->get(route('map.index'))->assertOk()
            ->assertDontSee('data-map-layer="google"', false)->assertDontSee('mt{s}.google.com', false)->assertDontSee('id="fGRoads"', false);
    }

    /** 04-12-2026 (later, user request): no period = all time (an inspection of last year counts). */
    public function test_no_period_means_all_time(): void
    {
        $cluster = Cluster::orderBy('id')->first();
        $officer = $this->officer(UserLevel::Cluster, $cluster);
        $school = School::where('cluster_id', $cluster->id)->where('status', 'active')->orderBy('id')->first();
        $i = $this->startInspection($officer, $school);
        $this->submit($i);
        $i->update(['inspection_date' => now()->subYear()->toDateString()]);

        $rows = $this->actingAs($this->admin())->getJson(route('map.schools', ['cluster' => $cluster->id]))->assertOk()->json('rows');
        $this->assertSame('inspected', collect($rows)->firstWhere('id', $school->id)['status']);
        $rows = $this->actingAs($this->admin())->getJson(route('map.schools', ['cluster' => $cluster->id, 'from' => now()->startOfMonth()->toDateString()]))->assertOk()->json('rows');
        $this->assertSame('pending', collect($rows)->firstWhere('id', $school->id)['status']);

        $this->actingAs($this->admin())->get(route('map.index'))->assertOk()
            ->assertSee('<option value="all" selected>All time</option>', false)
            ->assertSee('id="fFrom" class="form-control" value=""', false);
    }

    /** 04-12-2026 (later, user request): every district / block / cluster of the jurisdiction for the selects. */
    public function test_area_options_follow_the_jurisdiction(): void
    {
        $cluster = Cluster::with('block')->orderBy('id')->first();
        $map = app(\App\Services\MapDataService::class);

        $all = $map->areaOptions($this->admin());
        $this->assertSame(\App\Models\District::where('is_active', true)->count(), count($all['districts']));
        $this->assertSame(\App\Models\Cluster::where('is_active', true)->count(), count($all['clusters']));

        $block = $map->areaOptions($this->officer(UserLevel::Block, $cluster));
        $this->assertSame([$cluster->block->district_id], array_column($block['districts'], 'id'));
        $this->assertSame([$cluster->block_id], array_column($block['blocks'], 'id'));
        $this->assertEqualsCanonicalizing(\App\Models\Cluster::where('block_id', $cluster->block_id)->where('is_active', true)->pluck('id')->all(),
            array_column($block['clusters'], 'id'));

        $mine = $map->areaOptions($this->officer(UserLevel::Cluster, $cluster));
        $this->assertSame([$cluster->id], array_column($mine['clusters'], 'id'));
    }

    public function test_page_lists_the_lacs_of_the_jurisdiction_and_the_layers(): void
    {
        $cluster = Cluster::orderBy('id')->first();
        $mine = $this->ac('AC9001');
        $foreign = $this->ac('AC9002');
        School::where('cluster_id', $cluster->id)->update(['ac_id' => $mine->id]);
        School::where('cluster_id', $this->otherCluster($cluster)->id)->update(['ac_id' => $foreign->id]);

        $this->actingAs($this->officer(UserLevel::Cluster, $cluster))->get(route('map.index'))->assertOk()
            ->assertSee('LAC AC9001 · AC9001')->assertDontSee('LAC AC9002')
            ->assertSee('data-map-layer="street"', false)->assertSee('data-map-layer="satellite"', false)
            ->assertSee('data-map-layer="terrain"', false)->assertSee('data-map-layer="light"', false)
            ->assertSee('data-map-layer="voyager"', false)->assertSee('data-map-layer="dark"', false)
            ->assertSee('arcgisonline', false); // the layers go to map.js in the config

        // an LAC outside the jurisdiction is refused
        $this->actingAs($this->officer(UserLevel::Cluster, $cluster))
            ->getJson(route('map.schools', ['cluster' => $cluster->id, 'ac' => $foreign->id]))->assertForbidden();
    }

    public function test_lac_filter_limits_areas_and_schools(): void
    {
        $cluster = Cluster::orderBy('id')->first();
        $ac = $this->ac('AC9101');
        $inAc = School::where('cluster_id', $cluster->id)->where('status', 'active')->orderBy('id')->take(2)->pluck('id');
        School::whereIn('id', $inAc)->update(['ac_id' => $ac->id]);

        $res = $this->actingAs($this->admin())->getJson(route('map.areas', ['level' => 'district', 'ac' => $ac->id]))->assertOk();
        $this->assertSame(2, $res->json('totals.schools'));
        $this->assertCount(1, $res->json('rows')); // only the district that has the LAC's schools

        $rows = $this->actingAs($this->admin())->getJson(route('map.schools', ['cluster' => $cluster->id, 'ac' => $ac->id]))->assertOk()->json('rows');
        $this->assertEqualsCanonicalizing($inAc->all(), array_column($rows, 'id'));
    }

    public function test_status_and_no_internet_filters(): void
    {
        $cluster = Cluster::orderBy('id')->first();
        $officer = $this->officer(UserLevel::Cluster, $cluster);
        [$a, $b] = School::where('cluster_id', $cluster->id)->where('status', 'active')->orderBy('id')->take(2)->get()->all();
        $this->submit($this->startInspection($officer, $a), 'yes'); // inspected, no internet
        $this->submit($this->startInspection($officer, $b), 'no');  // inspected, internet OK
        $total = School::where('cluster_id', $cluster->id)->where('status', 'active')->count();

        $ids = fn (array $q) => array_column($this->actingAs($this->admin())
            ->getJson(route('map.schools', ['cluster' => $cluster->id] + $q))->assertOk()->json('rows'), 'id');

        $this->assertEqualsCanonicalizing([$a->id, $b->id], $ids(['status' => 'inspected']));
        $pending = $ids(['status' => 'pending']);
        $this->assertCount($total - 2, $pending);
        $this->assertNotContains($a->id, $pending);
        $this->assertSame([$a->id], $ids(['nonet' => 1]));
        $this->assertSame([], $ids(['nonet' => 1, 'status' => 'pending']));

        $res = $this->actingAs($this->admin())->getJson(route('map.areas', ['level' => 'district', 'status' => 'inspected']))->assertOk();
        $this->assertSame(2, $res->json('totals.schools'));
        $this->assertSame(2, $res->json('totals.inspected'));
        $res = $this->actingAs($this->admin())->getJson(route('map.areas', ['level' => 'district', 'nonet' => 1]))->assertOk();
        $this->assertSame(1, $res->json('totals.schools'));
        $this->assertSame(1, $res->json('totals.net_no'));
        $this->assertSame(0, $res->json('totals.net_ok'));

        // the Internet list follows the filters
        $net = $this->actingAs($this->admin())->getJson(route('map.net-schools', ['level' => 'district', 'nonet' => 1]))->assertOk();
        $this->assertSame([$a->id], array_column($net->json('rows'), 'id'));
        $this->actingAs($this->admin())->getJson(route('map.schools', ['cluster' => $cluster->id, 'status' => 'other']))->assertUnprocessable();
    }

    /** 04-12-2026 (later): LAC-wise view (areas level "ac"), scoped to the jurisdiction. */
    public function test_lac_wise_areas_follow_the_jurisdiction(): void
    {
        $cluster = Cluster::orderBy('id')->first();
        $mine = $this->ac('AC9201');
        $foreign = $this->ac('AC9202');
        School::where('cluster_id', $cluster->id)->update(['ac_id' => $mine->id]);
        School::where('cluster_id', $this->otherCluster($cluster)->id)->update(['ac_id' => $foreign->id]);

        $res = $this->actingAs($this->officer(UserLevel::Cluster, $cluster))->getJson(route('map.areas', ['level' => 'ac']))->assertOk();
        $this->assertSame([$mine->id], array_column($res->json('rows'), 'id'));
        $this->assertSame('LAC-wise', $res->json('breadcrumb.1.name'));
        $this->assertSame(School::where('cluster_id', $cluster->id)->where('status', 'active')->count(), $res->json('totals.schools'));

        $all = $this->actingAs($this->admin())->getJson(route('map.areas', ['level' => 'ac']))->assertOk()->json('rows');
        $this->assertEqualsCanonicalizing([$mine->id, $foreign->id], array_column($all, 'id'));
    }

    /** 04-12-2026 (later): heat map points follow the filters and the jurisdiction. */
    public function test_heat_points_follow_filters_and_jurisdiction(): void
    {
        $cluster = Cluster::orderBy('id')->first();
        $other = $this->otherCluster($cluster);
        $ac = $this->ac('AC9301');
        School::query()->update(['latitude' => 26.1, 'longitude' => 91.7]);
        $two = School::where('cluster_id', $cluster->id)->where('status', 'active')->orderBy('id')->take(2)->pluck('id');
        School::whereIn('id', $two)->update(['ac_id' => $ac->id]);

        $heat = $this->actingAs($this->admin())->getJson(route('map.heat', ['level' => 'district', 'ac' => $ac->id]))->assertOk();
        $this->assertSame(2, $heat->json('count'));
        // 05-12-2026: the state view groups the schools on a grid: both at one point, weight 2 (not inspected = 1 each)
        $this->assertCount(1, $heat->json('points'));
        $this->assertEquals([26.1, 91.7, 2], $heat->json('points.0'));

        $mine = School::where('cluster_id', $cluster->id)->where('status', 'active')->count();
        $this->actingAs($this->officer(UserLevel::Cluster, $cluster))
            ->getJson(route('map.heat', ['level' => 'school', 'parent' => $cluster->id]))->assertOk()->assertJsonPath('count', $mine);
        $this->actingAs($this->officer(UserLevel::Cluster, $cluster))
            ->getJson(route('map.heat', ['level' => 'school', 'parent' => $other->id]))->assertForbidden();
    }
}
