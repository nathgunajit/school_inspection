<?php

namespace Tests\Feature;

use App\Enums\UserLevel;
use App\Models\Cluster;
use App\Models\Inspection;
use App\Models\School;
use App\Models\User;
use Tests\TestCase;

/** 04-12-2026: the Find School map shows every school of the officer's area, the area counts, and the location prompt. */
class FindSchoolAreaPinsTest extends TestCase
{
    private function pins(User $user): array
    {
        return $this->actingAs($user)->getJson(route('schools.area-pins'))->assertOk()->json();
    }

    private function inspect(School $s, User $officer, string $date, string $status = 'submitted'): Inspection
    {
        return Inspection::create([
            'officer_id' => $officer->id, 'school_id' => $s->id, 'inspection_date' => $date, 'started_at' => $date.' 09:00:00',
            'submitted_at' => $status === 'submitted' ? $date.' 11:00:00' : null,
            'district_id' => $s->district_id, 'block_id' => $s->block_id, 'cluster_id' => $s->cluster_id,
            'state_code' => '18', 'district_code' => 'D', 'block_code' => 'B', 'cluster_code' => 'C',
            'status' => $status, 'questionnaire_version' => 2,
        ]);
    }

    public function test_each_level_gets_the_schools_of_its_own_area(): void
    {
        School::query()->update(['latitude' => 26.4, 'longitude' => 90.27]);
        $cluster = Cluster::orderBy('id')->first();
        $udise = fn ($q) => $q->where('status', 'active')->orderBy('udise_code')->pluck('udise_code')->all();
        $sorted = function (array $d) { $u = array_column($d['schools'], 1); sort($u); return $u; };

        $this->assertSame($udise(School::where('cluster_id', $cluster->id)), $sorted($this->pins($this->officer(UserLevel::Cluster, $cluster))));
        $this->assertSame($udise(School::where('block_id', $cluster->block_id)), $sorted($this->pins($this->officer(UserLevel::Block, $cluster))));
        $this->assertSame($udise(School::where('district_id', $cluster->block->district_id)), $sorted($this->pins($this->officer(UserLevel::District, $cluster))));
        $all = $this->pins($this->admin());
        $this->assertSame($udise(School::query()), $sorted($all));
        $this->assertSame(count($all['schools']), $all['total']);
        $this->assertGreaterThan(count($this->pins($this->officer(UserLevel::Cluster, $cluster, ['mobile' => '9123400010']))['schools']), $all['total']);
    }

    public function test_rows_are_light_and_coloured_and_the_counts_follow_the_area(): void
    {
        \App\Models\CalendarSetting::current()->update(['weekly_off' => []]);
        $cluster = Cluster::orderBy('id')->first();
        $extra = $this->schoolIn($cluster)->replicate(); // a fourth school
        $extra->fill(['udise_code' => '18999999901', 'name' => 'Fourth Test School'])->save();
        $schools = School::where('cluster_id', $cluster->id)->orderBy('id')->get();
        $this->assertGreaterThanOrEqual(4, $schools->count());
        School::whereIn('id', $schools->pluck('id'))->update(['latitude' => 26.4, 'longitude' => 90.27, 'status' => 'active']);
        $schools[3]->update(['latitude' => null, 'longitude' => null]);               // no map location: counted, not drawn
        $crcc = $this->officer(UserLevel::Cluster, $cluster);
        $this->inspect($schools[0], $crcc, today()->toDateString(), 'draft');        // my inspection today: t
        $this->inspect($schools[1], $crcc, today()->subMonths(2)->toDateString());   // inspected before: i
        $block = $this->officer(UserLevel::Block, $cluster);
        $this->inspect($schools[2], $block, today()->toDateString());                // a higher level, today: not visible to the CRCC

        $d = $this->pins($crcc);
        $rows = collect($d['schools'])->keyBy(1);
        $this->assertCount(6, $d['schools'][0], '[name, udise, lat, lng, st, cluster_id]: no keys');
        // 05-12-2026 (user request): the group hover names the District / Block / Cluster (labels "NAME (code)")
        $this->assertSame($cluster->id, $d['schools'][0][5]);
        $this->assertSame([$cluster->label, $cluster->block_id], $d['areas']['c'][$cluster->id]);
        $this->assertSame([$cluster->block->label, $cluster->block->district_id], $d['areas']['b'][$cluster->block_id]);
        $this->assertSame($cluster->block->district->label, $d['areas']['d'][$cluster->block->district_id]);
        $this->assertCount(1, $d['areas']['c'], 'only the clusters of the area');
        $this->assertSame('t', $rows[$schools[0]->udise_code][4]);
        $this->assertSame('i', $rows[$schools[1]->udise_code][4]);
        $this->assertSame('p', $rows[$schools[2]->udise_code][4], 'the Block officer\'s inspection is not visible to a Cluster officer');
        $this->assertFalse($rows->has($schools[3]->udise_code));
        $this->assertStringNotContainsString('"id"', json_encode($d));
        $this->assertStringNotContainsString('"key"', json_encode($d));

        // 04-12-2026 (later, user request): only the total schools and how many have a blank Lat / Long
        $active = School::where('cluster_id', $cluster->id)->where('status', 'active');
        $this->assertSame(['schools' => $active->count(), 'no_location' => (clone $active)->where(fn ($q) => $q->whereNull('latitude')->orWhereNull('longitude'))->count()], $d['counts']);
        $this->assertGreaterThanOrEqual(1, $d['counts']['no_location'], 'the school without a map location is counted');
        $this->assertSame(School::where('status', 'active')->count(), $this->pins($this->admin())['counts']['schools']);
    }

    /** 05-12-2026 (user request): Inspection day (Today's Schools) and Inspected this week have their own pin colours. */
    public function test_inspection_day_and_inspected_this_week_have_their_own_colours(): void
    {
        \Illuminate\Support\Carbon::setTestNow('2026-12-02 10:00:00'); // a Wednesday: the week starts on Monday 30-11-2026
        \App\Models\CalendarSetting::current()->update(['weekly_off' => []]);
        $cluster = Cluster::orderBy('id')->first();
        $extra = $this->schoolIn($cluster)->replicate();
        $extra->fill(['udise_code' => '18999999902', 'name' => 'Fourth Test School'])->save();
        $schools = School::where('cluster_id', $cluster->id)->orderBy('id')->get();
        School::whereIn('id', $schools->pluck('id'))->update(['latitude' => 26.4, 'longitude' => 90.27, 'status' => 'active']);
        $crcc = $this->officer(UserLevel::Cluster, $cluster);
        \App\Models\DailySchoolList::create(['officer_id' => $crcc->id, 'list_date' => today()->toDateString(), 'school_id' => $schools[0]->id,
            'position' => 1, 'reason' => 'manual', 'source' => 'manual', 'status' => 'pending']);   // Inspection day: d
        $this->inspect($schools[1], $crcc, '2026-11-30');                                           // Monday, this week: w
        $this->inspect($schools[2], $crcc, '2026-11-29');                                           // Sunday, last week: i

        $rows = collect($this->pins($crcc)['schools'])->keyBy(1);
        $this->assertSame('d', $rows[$schools[0]->udise_code][4]);
        $this->assertSame('w', $rows[$schools[1]->udise_code][4]);
        $this->assertSame('i', $rows[$schools[2]->udise_code][4]);
        $this->assertSame('p', $rows[$schools[3]->udise_code][4]);

        // the popup badges (pin) give the same status, so the colour does not change when they load
        $status = fn (School $s) => $this->getJson(route('schools.pin', ['udise' => $s->udise_code]))->assertOk()->json('status');
        $this->assertSame('today', $status($schools[0]));
        $this->assertSame('week', $status($schools[1]));
        $this->assertSame('inspected', $status($schools[2]));
        $this->assertSame('pending', $status($schools[3]));

        // started today: "Your inspection today" wins over Inspection day
        $this->inspect($schools[0], $crcc, today()->toDateString(), 'draft');
        $this->assertSame('t', collect($this->pins($crcc)['schools'])->keyBy(1)[$schools[0]->udise_code][4]);
        $this->assertSame('in_progress', $status($schools[0]));
        \Illuminate\Support\Carbon::setTestNow();
    }

    public function test_one_pin_gives_its_badges_inside_the_area_only(): void
    {
        $cluster = Cluster::orderBy('id')->first();
        $school = $this->schoolIn($cluster);
        $school->update(['latitude' => 26.4, 'longitude' => 90.27]);
        $crcc = $this->officer(UserLevel::Cluster, $cluster);

        $pin = $this->actingAs($crcc)->getJson(route('schools.pin', ['udise' => $school->udise_code]))->assertOk()->json();
        $this->assertSame(route('schools.show', $school), $pin['url']);
        $this->assertSame('pending', $pin['status']);
        $this->assertContains('Not inspected yet', $pin['tags']);
        $this->assertArrayHasKey('radius_m', $pin);

        $foreign = $this->schoolIn($this->otherCluster($cluster));
        $this->getJson(route('schools.pin', ['udise' => $foreign->udise_code]))->assertNotFound();
        $this->getJson(route('schools.pin'))->assertStatus(422);
    }

    public function test_the_find_school_page_carries_the_area_and_pin_urls(): void
    {
        $this->actingAs($this->officer(UserLevel::Cluster))->get(route('schools.index'))->assertOk()
            ->assertSee('id="nearCounts"', false)
            ->assertSee(str_replace('/', '\/', route('schools.area-pins')), false)
            ->assertSee(str_replace('/', '\/', route('schools.pin')), false);
    }

    public function test_the_location_is_asked_once_after_sign_in(): void
    {
        $user = $this->officer(UserLevel::Cluster, null, ['last_login_at' => now()->subDay()]);
        $this->post(route('login'), ['mobile' => $user->mobile, 'password' => 'Secret@123'])->assertRedirect(route('dashboard'));
        $this->get(route('dashboard'))->assertOk()->assertSee('data-location-prompt', false)->assertSee('Allow your location');
        $this->get(route('dashboard'))->assertOk()->assertDontSee('data-location-prompt', false);

        // with the first-sign-in password popup the location waits for the next page
        auth()->logout();
        $new = $this->officer(UserLevel::Cluster, null, ['mobile' => '9123400011', 'last_login_at' => null]);
        $this->post(route('login'), ['mobile' => $new->mobile, 'password' => 'Secret@123'])->assertRedirect(route('dashboard'));
        $this->get(route('dashboard'))->assertOk()->assertDontSee('data-location-prompt', false);
        $this->post(route('password.skip'));
        $this->get(route('dashboard'))->assertOk()->assertSee('data-location-prompt', false);
    }
}
