<?php

namespace Tests\Feature;

use App\Enums\UserLevel;
use App\Models\AuditLog;
use App\Models\Cluster;
use App\Models\CoverageSetting;
use App\Models\DailySchoolList;
use App\Models\Inspection;
use App\Models\School;
use App\Models\SchoolDisplaySetting;
use Tests\TestCase;

/**
 * 01-12-2026: a new inspection starts only inside the school's radius (03-12-2026: School Display Settings, 500 m by
 * default, one state-wide value; no longer the Coverage settings); Today's Schools are exempt, schools without a map
 * location are locked (App\Support\StartRadius).
 */
class StartRadiusTest extends TestCase
{
    private const LAT = 26.4000;
    private const LNG = 90.2700;

    protected function setUp(): void
    {
        parent::setUp();
        \App\Models\SchoolDisplaySetting::current()->update(['radius_check' => true]);
        SchoolDisplaySetting::current()->update(['radius_check' => true, 'radius_m' => 500]);
    }

    private function setup1(): array
    {
        $cluster = Cluster::orderBy('id')->first();
        $officer = $this->officer(UserLevel::Cluster, $cluster);
        $school = $this->schoolIn($cluster);
        $school->update(['latitude' => self::LAT, 'longitude' => self::LNG]);

        return [$officer, $school];
    }

    private function start($officer, School $school, ?float $lat, ?float $lng)
    {
        return $this->actingAs($officer)->post(route('inspections.start', $school), array_filter(['lat' => $lat, 'lng' => $lng, 'accuracy' => 10], fn ($v) => $v !== null));
    }

    public function test_inside_the_radius_the_inspection_starts(): void
    {
        [$officer, $school] = $this->setup1();
        $this->start($officer, $school, self::LAT + 0.002, self::LNG)->assertRedirect(); // about 220 m
        $this->assertSame(1, Inspection::where('school_id', $school->id)->where('officer_id', $officer->id)->count());
    }

    public function test_outside_the_radius_or_without_a_position_the_start_is_refused(): void
    {
        [$officer, $school] = $this->setup1();
        $this->start($officer, $school, self::LAT + 0.02, self::LNG) // about 2.2 km
            ->assertRedirect(route('schools.show', $school))->assertSessionHas('warning', fn ($m) => str_contains($m, 'You are 2.2 km from this school') && str_contains($m, 'within 500 m'));
        $this->start($officer, $school, null, null)
            ->assertSessionHas('warning', fn ($m) => str_contains($m, 'Your location is needed'));
        $this->assertSame(0, Inspection::where('school_id', $school->id)->count());
        $log = AuditLog::where('action', 'inspection_start_blocked')->latest('id')->first();
        $this->assertSame('outside_radius', $log->meta['reason']);
    }

    /** 03-12-2026: the School Display radius is used; the Coverage radius (reporting only) is not. */
    public function test_the_school_display_radius_is_used_not_the_coverage_radius(): void
    {
        [$officer, $school] = $this->setup1();
        CoverageSetting::state()->update(['verify_radius_m' => 3000]);
        CoverageSetting::create(['district_id' => $school->district_id, 'period_type' => 'monthly', 'inspection_cycle' => 'quarterly', 'verify_radius_m' => 3000]);
        $this->start($officer, $school, self::LAT + 0.02, self::LNG)->assertSessionHas('warning'); // 2.2 km > 500 m
        $this->assertSame(0, Inspection::where('school_id', $school->id)->count());

        SchoolDisplaySetting::current()->update(['radius_m' => 3000]);
        $this->start($officer, $school, self::LAT + 0.02, self::LNG)->assertSessionMissing('warning'); // 2.2 km < 3 km
        $this->assertSame(1, Inspection::where('school_id', $school->id)->count());
    }

    /** 03-12-2026: the State Admin's switch turns the rule off: start from anywhere, no gate on the pages. */
    public function test_the_admin_switch_turns_the_rule_off(): void
    {
        [$officer, $school] = $this->setup1();
        SchoolDisplaySetting::current()->update(['radius_check' => false]);
        $this->actingAs($officer)->get(route('schools.show', $school))->assertOk()->assertDontSee('data-start-gate=', false);
        $this->get(route('schools.index'))->assertOk()->assertSee('"gate":false', false);
        $this->getJson(route('schools.nearby', ['lat' => self::LAT + 1, 'lng' => self::LNG]))->assertOk()->assertJsonPath('gate', false);
        $this->start($officer, $school, self::LAT + 1, self::LNG)->assertSessionMissing('warning');
        $this->assertSame(1, Inspection::where('school_id', $school->id)->count());
    }

    public function test_todays_schools_are_exempt_and_schools_without_a_map_location_are_locked(): void
    {
        [$officer, $school] = $this->setup1();
        DailySchoolList::create(['officer_id' => $officer->id, 'list_date' => today()->toDateString(), 'school_id' => $school->id,
            'position' => 1, 'reason' => 'manual', 'source' => 'manual', 'status' => 'pending']);
        $this->start($officer, $school, self::LAT + 1, self::LNG)->assertSessionMissing('warning');
        $this->assertSame(1, Inspection::where('school_id', $school->id)->count());

        // 01-12-2026 (user decision): no map location = its distance cannot be checked = locked (unless on Today's Schools)
        $other = School::where('cluster_id', $school->cluster_id)->where('id', '!=', $school->id)->first();
        $other->update(['latitude' => null, 'longitude' => null]);
        // 10-12-2026 (round 6): a CRCC with a position would save it as the school's location (VskRoundSixTest); without one: locked
        $this->start($officer, $other, null, null)->assertSessionHas('warning', fn ($m) => str_contains($m, 'no map location'));
        $this->assertSame(0, Inspection::where('school_id', $other->id)->count());
        DailySchoolList::create(['officer_id' => $officer->id, 'list_date' => today()->toDateString(), 'school_id' => $other->id,
            'position' => 2, 'reason' => 'manual', 'source' => 'manual', 'status' => 'pending']);
        $this->start($officer, $other, null, null)->assertSessionMissing('warning');
        $this->assertSame(1, Inspection::where('school_id', $other->id)->count());
    }

    public function test_the_school_page_greys_out_start_outside_the_radius(): void
    {
        [$officer, $school] = $this->setup1();
        $this->actingAs($officer)->get(route('schools.show', $school))->assertOk()
            ->assertSee('data-start-gate=', false)->assertSee('"radius":500', false)->assertSee('id="start-gate"', false);

        // Today's Schools: no gate
        DailySchoolList::create(['officer_id' => $officer->id, 'list_date' => today()->toDateString(), 'school_id' => $school->id,
            'position' => 1, 'reason' => 'manual', 'source' => 'manual', 'status' => 'pending']);
        $this->get(route('schools.show', $school))->assertOk()->assertDontSee('data-start-gate=', false);

        // switch off: no gate
        \App\Models\SchoolDisplaySetting::current()->update(['radius_check' => false]);
        $other = School::where('cluster_id', $school->cluster_id)->where('id', '!=', $school->id)->first();
        $this->get(route('schools.show', $other))->assertOk()->assertDontSee('data-start-gate=', false);
    }

    public function test_an_own_draft_reopens_from_anywhere_and_the_switch_turns_it_off(): void
    {
        [$officer, $school] = $this->setup1();
        $this->start($officer, $school, self::LAT, self::LNG);
        $draft = Inspection::where('school_id', $school->id)->sole();
        $this->start($officer, $school, self::LAT + 1, self::LNG)->assertRedirect(route('inspections.step', [$draft, 1]));

        \App\Models\SchoolDisplaySetting::current()->update(['radius_check' => false]);
        $other = School::where('cluster_id', $school->cluster_id)->where('id', '!=', $school->id)->first();
        $other->update(['latitude' => self::LAT, 'longitude' => self::LNG]);
        $this->start($officer, $other, self::LAT + 1, self::LNG)->assertSessionMissing('warning');
        $this->assertSame(1, Inspection::where('school_id', $other->id)->count());
    }

    public function test_find_school_cards_and_the_map_carry_the_radius_and_todays_schools(): void
    {
        [$officer, $school] = $this->setup1();
        DailySchoolList::create(['officer_id' => $officer->id, 'list_date' => today()->toDateString(), 'school_id' => $school->id,
            'position' => 1, 'reason' => 'manual', 'source' => 'manual', 'status' => 'pending']);

        $this->actingAs($officer)->get(route('schools.index', ['q' => $school->name]))->assertOk()
            ->assertSee('data-radius="500"', false)->assertSee('data-today="1"', false)->assertSee("Today's school", false)
            ->assertSee('"gate":true', false);
        $list = $this->getJson(route('schools.nearby', ['lat' => self::LAT + 1, 'lng' => self::LNG]))->assertOk()->assertJsonPath('gate', true)->json('schools');
        $row = collect($list)->firstWhere('udise', $school->udise_code);
        $this->assertTrue($row['today']);
        $this->assertFalse($row['inside']);
    }
}
