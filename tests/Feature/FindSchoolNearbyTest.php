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

    public function test_with_a_position_the_nearest_schools_of_the_jurisdiction_come_first_with_the_distance(): void
    {
        config(['inspection.nearby.radius_km' => 10]);
        $cluster = Cluster::orderBy('id')->first();
        $officer = $this->officer(UserLevel::Cluster, $cluster);
        $ids = School::where('cluster_id', $cluster->id)->orderBy('id')->pluck('id');
        $this->assertGreaterThanOrEqual(3, $ids->count());
        School::whereIn('id', $ids)->update(['latitude' => null, 'longitude' => null]);
        $far = School::find($ids[0]);
        $far->update(['latitude' => self::LAT + 0.5, 'longitude' => self::LNG]);    // about 55 km: outside the radius, still shown
        $mid = School::find($ids[1]);
        $mid->update(['latitude' => self::LAT + 0.045, 'longitude' => self::LNG]);  // about 5 km
        $near = School::find($ids[2]);
        $near->update(['latitude' => self::LAT + 0.009, 'longitude' => self::LNG]); // about 1 km
        // a school of another district right next to the officer is never shown
        $foreign = $this->schoolIn($this->otherCluster($cluster));
        $foreign->update(['latitude' => self::LAT, 'longitude' => self::LNG + 0.001]);

        $res = $this->actingAs($officer)->getJson(route('schools.nearby', ['lat' => self::LAT, 'lng' => self::LNG]))->assertOk()
            ->assertJsonPath('mode', 'near')->assertJsonPath('total', 3)->assertJsonPath('within', 2)->assertJsonPath('radius_km', 10);
        $list = $res->json('schools');
        $this->assertSame([$near->udise_code, $mid->udise_code, $far->udise_code], array_column($list, 'udise'));
        $this->assertEqualsWithDelta(1.0, $list[0]['km'], 0.05);
        $this->assertEqualsWithDelta(5.0, $list[1]['km'], 0.1);
        $this->assertEqualsWithDelta(1.0, $res->json('nearest_km'), 0.05);
        $this->assertSame(route('schools.show', $near), $list[0]['url']);
        $this->assertSame('pending', $list[0]['status']);
        $this->assertContains('Not inspected yet', $list[0]['tags']);
        $this->assertStringNotContainsString($foreign->name, $res->getContent());
    }

    public function test_far_from_the_area_the_nearest_schools_are_still_shown(): void
    {
        $cluster = Cluster::orderBy('id')->first();
        $officer = $this->officer(UserLevel::Cluster, $cluster);
        School::where('cluster_id', $cluster->id)->update(['latitude' => self::LAT, 'longitude' => self::LNG]);

        $res = $this->actingAs($officer)->getJson(route('schools.nearby', ['lat' => 22.57, 'lng' => 88.36]))->assertOk() // about 400 km away
            ->assertJsonPath('within', 0);
        $this->assertGreaterThan(0, $res->json('total'));
        $this->assertGreaterThan(300, $res->json('nearest_km'));
    }

    public function test_without_a_position_the_area_schools_are_shown(): void
    {
        $cluster = Cluster::orderBy('id')->first();
        $officer = $this->officer(UserLevel::Cluster, $cluster);
        School::where('cluster_id', $cluster->id)->update(['latitude' => self::LAT, 'longitude' => self::LNG]);
        $foreign = $this->schoolIn($this->otherCluster($cluster));
        $foreign->update(['latitude' => self::LAT, 'longitude' => self::LNG]);

        $res = $this->actingAs($officer)->getJson(route('schools.nearby'))->assertOk()->assertJsonPath('mode', 'area')
            ->assertJsonPath('within', null)->assertJsonPath('total', School::where('cluster_id', $cluster->id)->where('status', 'active')->count());
        $this->assertNull($res->json('schools.0.km'));
        $this->assertStringNotContainsString($foreign->udise_code, $res->getContent());

        config(['inspection.nearby.area_max' => 1]);
        $this->getJson(route('schools.nearby'))->assertJsonPath('total', 1);
    }

    public function test_the_search_narrows_the_map(): void
    {
        $cluster = Cluster::orderBy('id')->first();
        $officer = $this->officer(UserLevel::Cluster, $cluster);
        School::where('cluster_id', $cluster->id)->update(['latitude' => self::LAT, 'longitude' => self::LNG]);
        $one = $this->schoolIn($cluster);

        foreach ([[], ['lat' => self::LAT, 'lng' => self::LNG]] as $pos) {
            $list = $this->actingAs($officer)->getJson(route('schools.nearby', $pos + ['q' => $one->udise_code]))->assertOk()
                ->assertJsonPath('q', $one->udise_code)->json('schools');
            $this->assertSame([$one->udise_code], array_column($list, 'udise'));
        }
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

    public function test_the_position_is_validated_and_sign_in_is_required(): void
    {
        $officer = $this->officer(UserLevel::Cluster);
        $this->actingAs($officer)->getJson(route('schools.nearby', ['lat' => 120, 'lng' => 90]))->assertStatus(422);
        $this->getJson(route('schools.nearby', ['lat' => 26]))->assertStatus(422); // lat without lng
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

        // My Schools keeps its filters
        $this->get(route('schools.mine'))->assertOk()->assertSee('name="block_id"', false);
    }
}
