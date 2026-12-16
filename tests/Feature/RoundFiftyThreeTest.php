<?php

namespace Tests\Feature;

use App\Enums\UserLevel;
use App\Models\Cluster;
use App\Models\District;
use App\Models\Inspection;
use App\Models\School;
use App\Models\User;
use App\Services\DistrictRankingService;
use Illuminate\Support\Carbon;
use Tests\TestCase;

/**
 * 16-12-2026 (round 53, user requests): the CRCC visits card changes its day in place (dashboard.visits, no reload, no
 * URL change); the District Ranking report is clearer (no rank for a district with no inspection, a summary instead of
 * a second full list, a Not inspected column).
 */
class RoundFiftyThreeTest extends TestCase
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

    private function inspect(School $s, User $officer, string $date): Inspection
    {
        return Inspection::create([
            'officer_id' => $officer->id, 'school_id' => $s->id, 'inspection_date' => $date, 'started_at' => $date.' 09:00:00',
            'submitted_at' => $date.' 11:00:00', 'district_id' => $s->district_id, 'block_id' => $s->block_id,
            'cluster_id' => $s->cluster_id, 'state_code' => '18', 'district_code' => 'D', 'block_code' => 'B', 'cluster_code' => 'C',
            'status' => 'submitted', 'questionnaire_version' => 2,
        ]);
    }

    public function test_crcc_visits_card_loads_one_day_in_place(): void
    {
        $school = School::where('status', 'active')->whereNotNull('cluster_id')->orderBy('id')->firstOrFail();
        $crcc = $this->officer(UserLevel::Cluster, Cluster::findOrFail($school->cluster_id));
        $this->inspect($school, $crcc, '2026-11-19');

        // the dashboard card is wired for the in-place load, with previous-day arrow and the period tabs keeping the day
        $this->actingAs($this->admin())->get(route('dashboard', ['full' => 1]))->assertOk()
            ->assertSee('data-visits-form', false)->assertSee('data-visits-url="'.route('dashboard.visits'), false)
            ->assertSee('data-visits-day="2026-11-19"', false)->assertSee('data-keep-day', false)
            ->assertDontSee('aria-label="Next day"', false); // today: no next day

        // only the card comes back, for the day asked
        $res = $this->get(route('dashboard.visits', ['day' => '2026-11-19']))->assertOk()
            ->assertSee('Number of Schools Visited by CRCCs per Day')->assertSee('Yesterday')
            ->assertSee('aria-label="Next day"', false)->assertSee('>Today</a>', false)
            ->assertDontSee('<html', false);
        $this->assertSame(1, $res->viewData('cp')['visits']['counts']['1']);
        // a day after today falls back to today; a bad date is refused
        $this->assertSame('2026-11-20', $this->get(route('dashboard.visits', ['day' => '2030-01-01']))->assertOk()->viewData('cp')['visits']['day']);
        $this->getJson(route('dashboard.visits', ['day' => 'nope']))->assertStatus(422);
    }

    public function test_crcc_visits_card_is_only_for_graph_dashboards(): void
    {
        $crcc = $this->officer(UserLevel::Cluster, Cluster::whereHas('schools')->orderBy('id')->firstOrFail());
        $this->actingAs($crcc)->get(route('dashboard.visits'))->assertForbidden();
        $this->actingAs($this->blockMis())->get(route('dashboard.visits'))->assertOk();
    }

    public function test_districts_without_an_inspection_are_not_ranked(): void
    {
        $school = School::where('status', 'active')->whereNotNull('cluster_id')->orderBy('id')->firstOrFail();
        $officer = $this->officer(UserLevel::Cluster, Cluster::findOrFail($school->cluster_id));
        $this->inspect($school, $officer, '2026-11-18');

        $res = $this->actingAs($this->admin())->get(route('reports.ranking'))->assertOk()
            ->assertSee('Districts at a glance')->assertSee('Top districts')->assertSee('Not inspected')
            ->assertSee('Good 75 % and above');
        $coverage = $res->viewData('coverage');
        $first = $coverage->first();
        $this->assertSame([1, $school->district_id], [$first['rank'], $first['id']]);
        $this->assertTrue($coverage->where('inspected', 0)->every(fn ($r) => $r['rank'] === null), 'no rank without an inspection');
        if ($coverage->where('inspected', 0)->where('schools', '>', 0)->isNotEmpty()) {
            $res->assertSee('Not started: no school inspected in this period', false);
        }

        // the Excel / PDF rows say Not started too
        $svc = app(DistrictRankingService::class);
        $rows = $svc->coverageRows($this->admin(), $svc->filters(request(), $this->admin()));
        $this->assertSame(1, $rows[0][0]);
        $other = collect($rows)->first(fn ($r) => $r[3] === 0 && $r[2] > 0);
        $other && $this->assertSame(['—', 'Not started'], [$other[0], $other[5]]);
        $this->assertGreaterThan(0, District::count());
    }
}
