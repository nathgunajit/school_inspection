<?php

namespace Tests\Feature;

use App\Enums\UserLevel;
use App\Models\Cluster;
use App\Models\School;
use Tests\TestCase;

/** 01-12-2026: "+ New inspection" (Find School) map of the schools near the officer, and search without area filters. */
class FindSchoolNearbyTest extends TestCase
{
    private const LAT = 26.4000;
    private const LNG = 90.2700;

    public function test_the_nearest_schools_come_first_with_the_distance_and_the_verification_radius(): void
    {
        \App\Models\SchoolDisplaySetting::current()->update(['radius_m' => 2000]); // 03-12-2026: School Display Settings (was Coverage)
        $cluster = Cluster::orderBy('id')->first();
        $officer = $this->officer(UserLevel::Cluster, $cluster);
        $ids = School::where('cluster_id', $cluster->id)->orderBy('id')->pluck('id');
        $this->assertGreaterThanOrEqual(3, $ids->count());
        School::whereIn('id', $ids)->update(['latitude' => null, 'longitude' => null]);
        $far = School::find($ids[0]);
        $far->update(['latitude' => self::LAT + 0.5, 'longitude' => self::LNG]);    // about 55 km: outside, still shown
        $mid = School::find($ids[1]);
        $mid->update(['latitude' => self::LAT + 0.045, 'longitude' => self::LNG]);  // about 5 km: outside 2 km
        $near = School::find($ids[2]);
        $near->update(['latitude' => self::LAT + 0.009, 'longitude' => self::LNG]); // about 1 km: inside 2 km
        // a school of another district right next to the officer is never shown
        $foreign = $this->schoolIn($this->otherCluster($cluster));
        $foreign->update(['latitude' => self::LAT, 'longitude' => self::LNG + 0.001]);

        $res = $this->actingAs($officer)->getJson(route('schools.nearby', ['lat' => self::LAT, 'lng' => self::LNG]))->assertOk()
            ->assertJsonPath('total', 3)->assertJsonPath('within', 1)->assertJsonPath('radius_m', 2000);
        $list = $res->json('schools');
        $this->assertSame([$near->udise_code, $mid->udise_code, $far->udise_code], array_column($list, 'udise'));
        $this->assertSame([true, false, false], array_column($list, 'inside'));
        $this->assertSame([2000, 2000, 2000], array_column($list, 'radius_m'));
        $this->assertEqualsWithDelta(1.0, $list[0]['km'], 0.05);
        $this->assertEqualsWithDelta(5.0, $list[1]['km'], 0.1);
        $this->assertEqualsWithDelta(1.0, $res->json('nearest_km'), 0.05);
        $this->assertSame(route('schools.show', $near), $list[0]['url']);
        $this->assertSame('pending', $list[0]['status']);
        $this->assertContains('Not inspected yet', $list[0]['tags']);
        $this->assertStringNotContainsString($foreign->name, $res->getContent());

        // 03-12-2026: the Coverage radius no longer matters; the School Display radius does
        \App\Models\CoverageSetting::create(['district_id' => $cluster->block->district_id, 'period_type' => 'monthly', 'inspection_cycle' => 'quarterly', 'verify_radius_m' => 5000]);
        \App\Models\SchoolDisplaySetting::current()->update(['radius_m' => 300]);
        $res = $this->getJson(route('schools.nearby', ['lat' => self::LAT, 'lng' => self::LNG]))->assertOk()
            ->assertJsonPath('within', 0)->assertJsonPath('radius_m', 300);
        $this->assertSame([false, false, false], array_column($res->json('schools'), 'inside'));
    }

    /** 03-12-2026: once the position is known, the list below the map is nearest first; schools without a location last. */
    public function test_the_list_below_the_map_is_nearest_first_with_a_position(): void
    {
        $cluster = Cluster::orderBy('id')->first();
        $officer = $this->officer(UserLevel::Cluster, $cluster);
        $ids = School::where('cluster_id', $cluster->id)->orderBy('id')->pluck('id');
        School::whereIn('id', $ids)->update(['latitude' => null, 'longitude' => null, 'status' => 'active']);
        [$far, $mid, $near] = [School::find($ids[0]), School::find($ids[1]), School::find($ids[2])];
        $far->update(['latitude' => self::LAT + 0.5, 'longitude' => self::LNG]);
        $mid->update(['latitude' => self::LAT + 0.045, 'longitude' => self::LNG]);
        $near->update(['latitude' => self::LAT + 0.009, 'longitude' => self::LNG]);
        $noLoc = School::find($ids->last());

        $html = $this->actingAs($officer)->getJson(route('schools.index', ['lat' => self::LAT, 'lng' => self::LNG]), ['X-Requested-With' => 'XMLHttpRequest'])
            ->assertOk()->json('html');
        $this->assertStringContainsString('Nearest to your location first', $html);
        $pos = fn (School $s) => strpos($html, $s->udise_code);
        $this->assertLessThan($pos($mid), $pos($near));
        $this->assertLessThan($pos($far), $pos($mid));
        if ($ids->count() > 3) {
            $this->assertGreaterThan($pos($far), $pos($noLoc), 'no map location: last');
        }
        // page links keep the position
        $this->assertTrue(! str_contains($html, 'page=2') || str_contains($html, 'lat='.self::LAT));

        // without a position (or a bad one): the usual order and caption
        foreach ([[], ['lat' => 999, 'lng' => self::LNG], ['lat' => 'x', 'lng' => 'y']] as $params) {
            $html = $this->getJson(route('schools.index', $params), ['X-Requested-With' => 'XMLHttpRequest'])->assertOk()->json('html');
            $this->assertStringNotContainsString('Nearest to your location first', $html);
            $this->assertStringContainsString('Not inspected first', $html);
        }
    }

    public function test_far_from_the_area_the_nearest_schools_are_still_shown_as_outside(): void
    {
        $cluster = Cluster::orderBy('id')->first();
        $officer = $this->officer(UserLevel::Cluster, $cluster);
        School::where('cluster_id', $cluster->id)->update(['latitude' => self::LAT, 'longitude' => self::LNG]);

        $res = $this->actingAs($officer)->getJson(route('schools.nearby', ['lat' => 22.57, 'lng' => 88.36]))->assertOk() // about 400 km away
            ->assertJsonPath('within', 0);
        $this->assertGreaterThan(0, $res->json('total'));
        $this->assertGreaterThan(300, $res->json('nearest_km'));
        $this->assertFalse($res->json('schools.0.inside'));
    }

    public function test_the_search_narrows_the_map(): void
    {
        $cluster = Cluster::orderBy('id')->first();
        $officer = $this->officer(UserLevel::Cluster, $cluster);
        School::where('cluster_id', $cluster->id)->update(['latitude' => self::LAT, 'longitude' => self::LNG]);
        $one = $this->schoolIn($cluster);

        $list = $this->actingAs($officer)->getJson(route('schools.nearby', ['lat' => self::LAT, 'lng' => self::LNG, 'q' => $one->udise_code]))->assertOk()
            ->assertJsonPath('q', $one->udise_code)->json('schools');
        $this->assertSame([$one->udise_code], array_column($list, 'udise'));
    }

    public function test_closed_schools_and_the_max_are_respected(): void
    {
        config(['inspection.nearby.max' => 1]);
        $cluster = Cluster::orderBy('id')->first();
        $officer = $this->officer(UserLevel::Cluster, $cluster);
        $ids = School::where('cluster_id', $cluster->id)->orderBy('id')->pluck('id');
        School::whereIn('id', $ids)->update(['latitude' => self::LAT + 0.01, 'longitude' => self::LNG]);
        School::whereKey($ids[0])->update(['latitude' => self::LAT, 'longitude' => self::LNG, 'status' => 'closed']);

        $list = $this->actingAs($officer)->getJson(route('schools.nearby', ['lat' => self::LAT, 'lng' => self::LNG]))->assertOk()->json('schools');
        $this->assertCount(1, $list);
        $this->assertNotSame(School::find($ids[0])->udise_code, $list[0]['udise']);
    }

    public function test_a_position_is_required_and_validated(): void
    {
        $officer = $this->officer(UserLevel::Cluster);
        $this->actingAs($officer)->getJson(route('schools.nearby'))->assertStatus(422); // no location, no schools
        $this->getJson(route('schools.nearby', ['lat' => 120, 'lng' => 90]))->assertStatus(422);
        $this->getJson(route('schools.nearby', ['lat' => 26]))->assertStatus(422);
        auth()->logout();
        $this->get(route('schools.nearby', ['lat' => 26, 'lng' => 91]))->assertRedirect();
    }

    public function test_find_school_has_the_map_and_no_area_filters(): void
    {
        $cluster = Cluster::orderBy('id')->first();
        $officer = $this->officer(UserLevel::District, $cluster);
        $this->actingAs($officer)->get(route('schools.index'))->assertOk()
            ->assertSee('id="nearMap"', false)->assertSee('Schools near you')->assertSee(str_replace('/', '\/', route('schools.nearby')), false)
            ->assertDontSee('name="block_id"', false)->assertDontSee('name="cluster_id"', false)->assertDontSee('data-find-filter', false);

        // an area filter in the URL no longer narrows Find School (the search still does)
        $other = Cluster::where('block_id', $cluster->block_id)->where('id', '!=', $cluster->id)->first()
            ?? Cluster::whereHas('block', fn ($q) => $q->where('district_id', $cluster->block->district_id))->where('id', '!=', $cluster->id)->first();
        $mine = $this->schoolIn($cluster);
        $total = $this->getJson(route('schools.index'), ['X-Requested-With' => 'XMLHttpRequest'])->json('total');
        if ($other) {
            $this->getJson(route('schools.index', ['cluster_id' => $other->id]), ['X-Requested-With' => 'XMLHttpRequest'])->assertJsonPath('total', $total);
        }
        $this->getJson(route('schools.index', ['q' => $mine->udise_code]), ['X-Requested-With' => 'XMLHttpRequest'])->assertJsonPath('total', 1);

        // 05-12-2026 (user request "all map layers like Map View"): the Layers button, opening on Terrain, Google roads
        $this->get(route('schools.index'))->assertOk()
            ->assertSee('id="mapLayersBtn"', false)->assertSee('data-map-layer="google"', false)->assertSee('data-map-layer="ghybrid"', false)
            ->assertSee('data-map-layer="terrain"', false)->assertSee('"defaultLayer":"terrain"', false)->assertSee('id="fGRoads"', false)
            ->assertDontSee('id="fHeat"', false); // the Map View's own overlays stay there
        config(['inspection.map.google_layers' => false]);
        $this->get(route('schools.index'))->assertOk()->assertDontSee('data-map-layer="google"', false)->assertDontSee('id="fGRoads"', false)
            ->assertSee('data-map-layer="voyager"', false);
        config(['inspection.map.google_layers' => true]);

        // My Schools keeps its filters
        $this->get(route('schools.mine'))->assertOk()->assertSee('name="block_id"', false);
    }

    /** 05-12-2026 (user request "distance On / Off"): the "outside the radius" key only while the near-school rule is On. */
    public function test_the_outside_radius_key_follows_the_near_school_switch(): void
    {
        $officer = $this->officer(UserLevel::Cluster, Cluster::orderBy('id')->first());
        \App\Models\SchoolDisplaySetting::current()->update(['radius_check' => false]);
        $this->actingAs($officer)->get(route('schools.index'))->assertOk()
            ->assertSee('"gate":false', false)->assertDontSee('Faded: outside the verification radius');
        \App\Models\SchoolDisplaySetting::current()->update(['radius_check' => true]);
        $this->get(route('schools.index'))->assertOk()
            ->assertSee('"gate":true', false)->assertSee('Faded: outside the verification radius');
    }
}
