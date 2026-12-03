<?php

namespace Tests\Feature;

use App\Enums\UserLevel;
use App\Models\Cluster;
use App\Models\Inspection;
use App\Models\School;
use App\Models\User;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

/** 03-12-2026: the State Admin dashboard shows graphs instead of "Recent submissions" / "Continue where you left off". */
class StateAdminDashboardChartsTest extends TestCase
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

    private function inspection(School $s, User $officer, string $date, string $status = 'submitted', ?array $band = null): Inspection
    {
        $i = Inspection::create([
            'officer_id' => $officer->id, 'school_id' => $s->id, 'inspection_date' => $date, 'started_at' => $date.' 09:00:00',
            'submitted_at' => $status === 'submitted' ? $date.' 11:00:00' : null,
            'district_id' => $s->district_id, 'block_id' => $s->block_id, 'cluster_id' => $s->cluster_id,
            'state_code' => '18', 'district_code' => 'D', 'block_code' => 'B', 'cluster_code' => 'C',
            'status' => $status, 'questionnaire_version' => 2,
        ]);
        if ($band) {
            DB::table('inspection_ratings')->insert(['inspection_id' => $i->id, 'scheme_id' => app(\App\Services\RatingService::class)->activeScheme()->id,
                'obtained' => $band[2], 'applicable' => 100, 'score_percent' => $band[2], 'band' => $band[0], 'color' => $band[1],
                'sections' => '[]', 'details' => '[]', 'strengths' => '[]', 'weaknesses' => '[]', 'calculated_at' => now(), 'created_at' => now(), 'updated_at' => now()]);
        }

        return $i;
    }

    public function test_state_admin_sees_the_graphs_not_the_lists(): void
    {
        config(['inspection.rating.display' => true]);
        $cluster = Cluster::orderBy('id')->first();
        [$s1, $s2, $s3] = School::where('cluster_id', $cluster->id)->orderBy('id')->take(3)->get()->all();
        $crcc = $this->officer(UserLevel::Cluster, $cluster);
        $block = $this->officer(UserLevel::Block, $cluster);
        $district = $this->officer(UserLevel::District, $cluster);

        $this->inspection($s1, $crcc, '2026-11-03', 'submitted', ['Excellent', 'green', 95]);
        $this->inspection($s2, $crcc, '2026-11-03', 'submitted', ['Good', 'yellow', 65]);
        $this->inspection($s1, $block, '2026-11-18');
        $net = $this->inspection($s3, $district, '2026-11-20');
        \App\Models\InspectionAnswer::create(['inspection_id' => $net->id, 'step' => 1, 'question_code' => 'NET_01', 'value' => 'yes']);
        $this->inspection($s2, $block, '2026-11-19', 'draft');   // a draft: not counted
        $this->inspection($s3, $crcc, '2026-10-30');             // last month: not counted

        $admin = $this->admin();
        $res = $this->actingAs($admin)->get(route('dashboard'))->assertOk()
            ->assertSee('data-admin-charts', false)
            ->assertSee('Coverage by district')->assertSee('Inspections per day')->assertSee('Rating bands')->assertSee('Inspections by level')
            ->assertDontSee('Recent submissions')->assertDontSee('Continue where you left off')->assertDontSee('Drafts in progress')
            ->assertSeeInOrder(['Activity', 'Coverage', 'Officers', 'Ratings &amp; calendar'], false);
        foreach (['dash-coverage', 'dash-days', 'dash-bands', 'dash-levels', 'dash-trend', 'dash-officers', 'dash-top', 'dash-network'] as $chart) {
            $res->assertSee('data-chart="'.$chart.'"', false);
        }

        $ch = $res->viewData('charts');
        $this->assertSame(4, $ch['total']);
        $this->assertSame(['state' => 0, 'district' => 1, 'block' => 1, 'cluster' => 2], $ch['levels']);
        $this->assertCount(20, $ch['days'], '1st to today');
        $days = collect($ch['days'])->mapWithKeys(fn ($d) => [$d['date']->format('j') => $d['value']]);
        $this->assertSame([2, 1, 1, 0], [$days[3], $days[18], $days[20], $days[19]]);
        $this->assertSame(2, $ch['bands']['rated']);
        $this->assertSame(80.0, $ch['bands']['avg']);
        $bands = collect($ch['bands']['list'])->pluck('count', 'label');
        $this->assertSame([1, 1, 0], [$bands['Excellent'], $bands['Good'], $bands['Unsatisfactory']]);

        // coverage by district = the Coverage Report's own figure (3 schools of the district inspected this month)
        $row = $ch['coverage']->firstWhere('id', $cluster->block->district_id);
        $this->assertSame(3, $row['inspected']);
        $report = $this->get(route('reports.coverage'))->viewData('rows')->firstWhere('id', $cluster->block->district_id);
        $this->assertSame($report['pct'], $row['pct']);

        // 03-12-2026 (later): state-wide KPI tiles (the officer tiles count the viewer's own inspections, 0 for the admin)
        $k = $ch['kpis'];
        $this->assertSame([1, 4, 3], [$k['today'], $k['month'], $k['inspected']]);
        $res->assertSeeInOrder(['Schools in the state', 'Coverage this month', 'Inspected today', 'Inspections this month']);

        // coverage, last 6 months: Jun … Nov; October has one school, November three
        $this->assertSame(['Jun', 'Jul', 'Aug', 'Sep', 'Oct', 'Nov'], array_column($ch['trend'], 'label'));
        $schools = $ch['coverage_total']['schools'];
        $this->assertSame(round(100 / $schools, 1), $ch['trend'][4]['value']);
        $this->assertSame(round(300 / $schools, 1), $ch['trend'][5]['value']);

        // officers active by level: who submitted this month (the block officer's draft does not count, the 18 Nov one does)
        $this->assertSame([1, 1, 1], [$ch['officers']['cluster']['active'], $ch['officers']['block']['active'], $ch['officers']['district']['active']]);
        $this->assertGreaterThanOrEqual(1, $ch['officers']['cluster']['total']);

        // top officers: the CRCC first (2), then the block and district officers (1 each)
        $this->assertSame([$crcc->name, 2], [$ch['top'][0]['name'], $ch['top'][0]['count']]);
        $this->assertCount(3, $ch['top']);

        // 'no internet' by district
        $this->assertSame([['id' => $cluster->block->district_id, 'name' => $cluster->block->district->label, 'count' => 1]], $ch['network']);
    }

    /** 03-12-2026 (later): schools and clusters first; no "Pending approvals" tile for the State Admin. */
    public function test_schools_and_clusters_come_first_and_no_pending_approvals(): void
    {
        $cluster = Cluster::orderBy('id')->first();
        [$s1, $s2, $s3] = School::where('cluster_id', $cluster->id)->orderBy('id')->take(3)->get()->all();
        $crcc = $this->officer(UserLevel::Cluster, $cluster);
        $block = $this->officer(UserLevel::Block, $cluster);
        $district = $this->officer(UserLevel::District, $cluster);
        $this->inspection($s1, $crcc, '2026-11-03');
        $this->inspection($s1, $block, '2026-11-10');
        $this->inspection($s1, $district, '2026-11-12');   // s1: 3 times
        $this->inspection($s2, $crcc, '2026-11-05');       // s2: once
        $this->inspection($s3, $crcc, '2026-11-06', 'draft'); // a draft: s3 not inspected

        // a registration waiting for approval: still no "Pending approvals" tile on the State Admin dashboard
        $applicant = $this->officer(UserLevel::Cluster, $this->otherCluster($cluster), ['mobile' => '9123400077']);
        $applicant->update(['status' => \App\Enums\UserStatus::Pending]);
        \App\Models\RegistrationRequest::create(['user_id' => $applicant->id, 'status' => 'pending']);

        $res = $this->actingAs($this->admin())->get(route('dashboard'))->assertOk()
            ->assertDontSee('<span class="kpi-label">Pending approvals', false)->assertSee('<span class="kpi-label">Clusters inspected', false)
            ->assertDontSee('Schools not inspected')->assertDontSee('Clusters needing attention')->assertDontSee('Not inspected')
            ->assertSeeInOrder(['data-section="schools"', 'data-section="clusters"', 'data-section="activity"', 'Officers'], false)
            ->assertSee('How often schools were inspected')->assertSee('Top 10 clusters')
            ->assertSee('class="top-clusters"', false)
            ->assertSeeInOrder(['<th>Cluster</th><th>Block / District</th><th>Coverage</th>', $cluster->label, $cluster->block->label, $cluster->block->district->label], false)
            // 03-12-2026 (later): no "Good morning / afternoon / evening" banner on the State Admin dashboard
            ->assertDontSee('class="dash-hero"', false)->assertDontSee('Good afternoon');

        $ch = $res->viewData('charts');
        $sc = $ch['schools'];
        $this->assertSame(2, $sc['inspected']);
        $this->assertSame(['1' => 1, '2' => 0, '3+' => 1], $sc['by_count'], 'only the inspected schools');

        $cl = $ch['clusters'];
        $this->assertSame(array_sum(array_column($cl['bands'], 'count')), $cl['total']);
        $this->assertSame(1, $cl['inspected'], 'only this cluster has an inspection');
        $this->assertArrayNotHasKey('attention', $cl);
        $this->assertCount(1, $cl['top'], 'the Top 10 lists only clusters with an inspection');
        $this->assertSame([$cluster->label, $cluster->block->label, $cluster->block->district->label, 2],
            [$cl['top'][0]['name'], $cl['top'][0]['block'], $cl['top'][0]['district'], $cl['top'][0]['inspected']]);
        $this->assertStringContainsString('cluster_id='.$cluster->id, $cl['top'][0]['url']);
        $this->assertSame([1, $cl['total']], [$ch['kpis']['clusters_inspected'], $ch['kpis']['clusters']]);
    }

    public function test_ratings_hidden_and_officers_keep_their_lists(): void
    {
        config(['inspection.rating.display' => false]);
        $admin = $this->admin();
        $res = $this->actingAs($admin)->get(route('dashboard'))->assertOk()->assertDontSee('data-chart="dash-bands"', false)
            ->assertSee('No inspection submitted this month yet.');
        $this->assertNull($res->viewData('charts')['bands']);

        $crcc = $this->officer(UserLevel::Cluster, Cluster::orderBy('id')->first());
        $res = $this->actingAs($crcc)->get(route('dashboard'))->assertOk()
            ->assertSee('Recent submissions')->assertSee('Continue where you left off')->assertDontSee('data-admin-charts', false)
            ->assertSee('class="dash-hero"', false); // officers keep the welcome banner
        $this->assertNull($res->viewData('charts'));
    }
}
