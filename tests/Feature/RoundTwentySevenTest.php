<?php

namespace Tests\Feature;

use App\Enums\UserLevel;
use App\Models\Cluster;
use App\Models\Inspection;
use App\Models\School;
use App\Models\User;
use App\Models\VskCall;
use Illuminate\Support\Carbon;
use Tests\TestCase;

/**
 * 14-12-2026 (round 27, user request "Dashboard only comparison of inspected schools and VSK user video calls, monthly,
 * weekly and yearly; unnecessary reporting removed"): the graph dashboards show only DashboardComparison.
 */
class RoundTwentySevenTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        Carbon::setTestNow('2026-11-20 10:00:00'); // a Friday
    }

    protected function tearDown(): void
    {
        Carbon::setTestNow();
        parent::tearDown();
    }

    private function inspection(School $s, User $officer, string $date, string $status = 'submitted'): Inspection
    {
        return Inspection::create([
            'officer_id' => $officer->id, 'school_id' => $s->id, 'inspection_date' => $date, 'started_at' => $date.' 09:00:00',
            'submitted_at' => $status === 'submitted' ? $date.' 11:00:00' : null, 'district_id' => $s->district_id, 'block_id' => $s->block_id,
            'cluster_id' => $s->cluster_id, 'state_code' => '18', 'district_code' => 'D', 'block_code' => 'B', 'cluster_code' => 'C',
            'status' => $status, 'questionnaire_version' => 2,
        ]);
    }

    private function videoCall(User $vsk, User $crcc, string $at, string $status = VskCall::COMPLETED): VskCall
    {
        return VskCall::create(['vsk_user_id' => $vsk->id, 'crcc_user_id' => $crcc->id, 'scheduled_at' => $at, 'room' => VskCall::newRoom(),
            'platform' => 'jitsi', 'status' => $status, 'created_by' => $vsk->id]);
    }

    public function test_state_admin_sees_only_the_comparison_with_the_right_figures(): void
    {
        $cluster = Cluster::orderBy('id')->first();
        [$s1, $s2] = School::where('cluster_id', $cluster->id)->where('status', 'active')->orderBy('id')->take(2)->get()->all();
        $crcc = $this->officer(UserLevel::Cluster, $cluster);
        $block = $this->officer(UserLevel::Block, $cluster);
        $vsk = $this->officer(UserLevel::Vsk, $cluster);
        $this->inspection($s1, $crcc, '2026-11-03');
        $this->inspection($s1, $block, '2026-11-18');           // the same school again: counted once
        $this->inspection($s2, $crcc, '2026-11-19', 'draft');   // a draft: not counted
        $this->inspection($s2, $crcc, '2026-10-12');            // October
        $this->videoCall($vsk, $crcc, '2026-11-17 11:00:00');
        $this->videoCall($vsk, $crcc, '2026-11-18 11:00:00');
        $this->videoCall($vsk, $crcc, '2026-11-19 11:00:00', VskCall::SCHEDULED); // not completed: not counted
        $this->videoCall($vsk, $crcc, '2026-11-19 12:00:00', VskCall::CANCELLED);

        $res = $this->actingAs($this->admin())->get(route('dashboard'))->assertOk()
            ->assertSee('Inspected schools &amp; video calls', false)->assertSee('dash-cmp-switch', false)
            ->assertSeeInOrder(['>Weekly<', '>Monthly<', '>Yearly<'], false)
            ->assertSee('Schools inspected')->assertSee('CRCCs on a call')
            ->assertDontSee('Last 12 months')->assertDontSee('chart-gcols', false)->assertDontSee('video calls per 100 schools inspected'); // round 47: the chart is gone
        // the removed reporting (14-12-2026, round 31: a new Top 10 card is back, by user request; 15-12-2026, round 45: a new
        // Rating bands comparison card is back, by user request; round 47: the chart, Top 10 and rating bands removed again)
        foreach (['data-admin-charts', 'dash-period', 'District-wise inspection', 'Inspections per day', 'No internet at the school', 'dash-cal', 'news-ticker'] as $gone) {
            $res->assertDontSee($gone, false);
        }

        $cp = $res->viewData('compare');
        $this->assertSame('month', $cp['view']);
        $this->assertCount(12, $cp['buckets']);
        $this->assertSame(['Dec', 'Nov'], [$cp['buckets'][0]['label'], $cp['buckets'][11]['label']]);
        $this->assertSame([1, 2, 1], [$cp['current']['inspected'], $cp['current']['calls'], $cp['current']['crccs']]);
        $this->assertSame([1, 0], [$cp['previous']['inspected'], $cp['previous']['calls']], 'October');
        $this->assertStringContainsString('period=custom', $cp['links']['calls']);

        // weekly: 12 weeks, Monday 16 Nov is this week (the 18th, two calls); the 3rd is in the week of 2 Nov
        $cp = $this->get(route('dashboard', ['view' => 'week']))->assertOk()->viewData('compare');
        $this->assertCount(12, $cp['buckets']);
        $this->assertSame('2026-11-16', $cp['current']['from']->toDateString());
        $this->assertSame([1, 2], [$cp['current']['inspected'], $cp['current']['calls']]);
        $this->assertSame(1, collect($cp['buckets'])->firstWhere('key', '2026-11-02')['inspected']);

        // yearly: from 2026 (round 29), 2026 holds both schools
        $cp = $this->get(route('dashboard', ['view' => 'year']))->assertOk()->viewData('compare');
        $this->assertSame(['2026'], array_column($cp['buckets'], 'label')); // round 29: Yearly starts at 2026
        $this->assertSame([2, 2], [$cp['current']['inspected'], $cp['current']['calls']]);

        // an unknown view falls back to Monthly; the AJAX section load answers
        $this->assertSame('month', $this->get(route('dashboard', ['view' => 'decade']))->viewData('compare')['view']);
        $this->get(route('dashboard', ['view' => 'week']), ['X-Filter-Partial' => '1'])->assertOk()->assertSee('id="dashMain"', false);
    }

    public function test_district_programmer_counts_only_their_district(): void
    {
        $cluster = Cluster::orderBy('id')->first();
        $other = Cluster::query()->whereHas('block', fn ($b) => $b->where('district_id', '!=', $cluster->block->district_id))->orderBy('id')->first();
        $this->assertNotNull($other, 'a cluster in another district');
        $mine = $this->officer(UserLevel::Cluster, $cluster);
        $theirs = $this->officer(UserLevel::Cluster, $other);
        $vsk = $this->officer(UserLevel::Vsk, $cluster);
        $this->inspection($this->schoolIn($cluster), $mine, '2026-11-10');
        $this->inspection($this->schoolIn($other), $theirs, '2026-11-10');
        $this->videoCall($vsk, $mine, '2026-11-10 11:00:00');
        $this->videoCall($vsk, $theirs, '2026-11-10 12:00:00');

        $cp = $this->actingAs($this->districtProgrammer($cluster))->get(route('dashboard'))->assertOk()
            ->assertSee('dash-cmp', false)->assertDontSee('data-area-view', false)->viewData('compare');
        $this->assertSame([1, 1, 1], [$cp['current']['inspected'], $cp['current']['calls'], $cp['current']['crccs']]);
        $this->assertSame(School::where('district_id', $cluster->block->district_id)->where('status', 'active')->count(), $cp['schools']);

        // the State Admin counts both
        $cp = $this->actingAs($this->admin())->get(route('dashboard'))->viewData('compare');
        $this->assertSame([2, 2], [$cp['current']['inspected'], $cp['current']['calls']]);
    }

    public function test_officers_keep_their_work_dashboard(): void
    {
        $crcc = $this->officer(UserLevel::Cluster, Cluster::orderBy('id')->first());
        $res = $this->actingAs($crcc)->get(route('dashboard'))->assertOk()
            ->assertSee('class="dash-hero"', false)->assertSee('Recent submissions')->assertSee('Continue where you left off')
            ->assertDontSee('dash-cmp', false);
        $this->assertNull($res->viewData('compare'));
    }
}
