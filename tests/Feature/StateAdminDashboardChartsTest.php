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
            ->assertSee('Inspections per day')->assertSee('Rating bands')->assertSee('No internet at the school')
            ->assertDontSee('Recent submissions')->assertDontSee('Continue where you left off')->assertDontSee('Drafts in progress')
            // 03-12-2026 (later, user request): the less relevant charts are gone; "No internet" replaces "Clusters by coverage"
            ->assertDontSee('Coverage by district')->assertDontSee('Inspections by level')->assertDontSee('Officers active by level')->assertDontSee('Clusters by coverage')
            ->assertSeeInOrder(['data-section="schools"', 'data-section="clusters"', 'Top 10 clusters', 'No internet at the school', 'data-section="activity"', 'Ratings &amp; calendar'], false);
        foreach (['dash-days', 'dash-bands', 'dash-trend', 'dash-top', 'dash-network', 'dash-clusters-top', 'dash-schools'] as $chart) {
            $res->assertSee('data-chart="'.$chart.'"', false);
        }
        foreach (['dash-coverage', 'dash-levels', 'dash-officers', 'dash-cluster-bands'] as $gone) {
            $res->assertDontSee('data-chart="'.$gone.'"', false);
        }

        $ch = $res->viewData('charts');
        $this->assertSame(4, $ch['total']);
        $this->assertArrayNotHasKey('levels', $ch);
        $this->assertCount(20, $ch['days'], '1st to today');
        $days = collect($ch['days'])->mapWithKeys(fn ($d) => [$d['date']->format('j') => $d['value']]);
        $this->assertSame([2, 1, 1, 0], [$days[3], $days[18], $days[20], $days[19]]);
        $this->assertSame(2, $ch['bands']['rated']);
        $this->assertSame(80.0, $ch['bands']['avg']);
        $bands = collect($ch['bands']['list'])->pluck('count', 'label');
        $this->assertSame([1, 1, 0], [$bands['Excellent'], $bands['Good'], $bands['Unsatisfactory']]);

        // the coverage figures are the Coverage Report's own (3 schools of the district inspected this month)
        $report = $this->get(route('reports.coverage'))->viewData('summary');
        $this->assertSame([$report['inspected'], $report['pct']], [$ch['coverage_total']['inspected'], $ch['coverage_total']['pct']]);
        $this->assertArrayNotHasKey('coverage', $ch);

        // 03-12-2026 (later): state-wide KPI tiles (the officer tiles count the viewer's own inspections, 0 for the admin)
        $k = $ch['kpis'];
        $this->assertSame([1, 4, 3], [$k['today'], $k['month'], $k['inspected']]);
        $res->assertSeeInOrder(['Schools in the state', 'Coverage this month', 'Inspected today', 'Inspections this month']);

        // coverage, last 6 months: Jun … Nov; October has one school, November three
        $this->assertSame(['Jun', 'Jul', 'Aug', 'Sep', 'Oct', 'Nov'], array_column($ch['trend'], 'label'));
        $schools = $ch['coverage_total']['schools'];
        $this->assertSame(round(100 / $schools, 1), $ch['trend'][4]['value']);
        $this->assertSame(round(300 / $schools, 1), $ch['trend'][5]['value']);

        $this->assertArrayNotHasKey('officers', $ch);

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
            ->assertSeeInOrder(['data-section="schools"', 'data-section="clusters"', 'data-section="activity"'], false)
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
        $this->assertArrayNotHasKey('bands', $cl);
        $this->assertSame(1, $cl['inspected'], 'only this cluster has an inspection');
        $this->assertArrayNotHasKey('attention', $cl);
        $this->assertCount(1, $cl['top'], 'the Top 10 lists only clusters with an inspection');
        $this->assertSame([$cluster->label, $cluster->block->label, $cluster->block->district->label, 2],
            [$cl['top'][0]['name'], $cl['top'][0]['block'], $cl['top'][0]['district'], $cl['top'][0]['inspected']]);
        $this->assertStringContainsString('cluster_id='.$cluster->id, $cl['top'][0]['url']);
        $this->assertSame([1, $cl['total']], [$ch['kpis']['clusters_inspected'], $ch['kpis']['clusters']]);
    }

    /** 03-12-2026 (later): the Top 10 clusters can be narrowed to a District and a Block. */
    public function test_top_10_clusters_filter_by_district_and_block(): void
    {
        $cluster = Cluster::orderBy('id')->first();
        $other = $this->otherCluster($cluster); // another district
        $sameBlock = Cluster::where('block_id', $cluster->block_id)->where('id', '!=', $cluster->id)->orderBy('id')->first();
        foreach ([$cluster, $other] + ($sameBlock ? [2 => $sameBlock] : []) as $k => $c) {
            $s = School::where('cluster_id', $c->id)->orderBy('id')->first();
            $this->inspection($s, $this->officer(UserLevel::Cluster, $c, ['mobile' => '912340010'.$k]), '2026-11-1'.$k);
        }
        $admin = $this->admin();
        $all = $this->actingAs($admin)->get(route('dashboard'))->assertOk();
        $this->assertCount($sameBlock ? 3 : 2, $all->viewData('charts')['clusters']['top']);
        $all->assertSee('id="dash-top-clusters"', false)->assertSee('data-top-url="'.route('dashboard.top', 'clusters').'"', false)
            ->assertSee('id="t10-clusters-d"', false)->assertSee('All districts')->assertDontSee('id="t10-clusters-b"', false);

        $districtId = $cluster->block->district_id;
        $res = $this->get(route('dashboard', ['top_district' => $districtId]))->assertOk()->assertSee('id="t10-clusters-b"', false);
        $cl = $res->viewData('charts')['clusters'];
        $this->assertSame($districtId, $cl['filter']['district_id']);
        $this->assertSame([$cluster->block->district->label], array_values(array_unique(array_column($cl['top'], 'district'))));
        $this->assertNotContains($other->label, array_column($cl['top'], 'name'));
        $this->assertSame($all->viewData('charts')['clusters']['inspected'], $cl['inspected'], 'the section figures stay for the whole state');

        $byBlock = $this->get(route('dashboard', ['top_district' => $districtId, 'top_block' => $cluster->block_id]))->viewData('charts')['clusters'];
        $this->assertSame($cluster->block_id, $byBlock['filter']['block_id']);
        $this->assertSame([$cluster->block->label], array_values(array_unique(array_column($byBlock['top'], 'block'))));

        // a district or block that is not in view is ignored
        $this->assertNull($this->get(route('dashboard', ['top_district' => 999999]))->viewData('charts')['clusters']['filter']['district_id']);
        $this->assertNull($this->get(route('dashboard', ['top_block' => $cluster->block_id]))->viewData('charts')['clusters']['filter']['block_id'], 'a block needs its district');
    }

    /** 03-12-2026 (later): Top 10 blocks and districts, and every Top 10 card changes by AJAX (one card back, no page reload). */
    public function test_top_10_blocks_and_districts_and_the_ajax_cards(): void
    {
        $cluster = Cluster::orderBy('id')->first();
        $other = $this->otherCluster($cluster); // another district
        foreach ([$cluster, $other] as $k => $c) {
            foreach (School::where('cluster_id', $c->id)->orderBy('id')->take(2 - $k)->get() as $s) {
                $this->inspection($s, $this->officer(UserLevel::Cluster, $c, ['mobile' => '91234002'.$k.$s->id % 10]), '2026-11-1'.$k);
            }
        }
        $admin = $this->admin();
        $res = $this->actingAs($admin)->get(route('dashboard'))->assertOk()
            ->assertSeeInOrder(['data-section="clusters"', 'data-section="areas"', 'Top 10 blocks', 'Top 10 districts', 'data-section="activity"'], false)
            ->assertSee('id="dash-top-blocks"', false)->assertSee('id="dash-top-districts"', false);
        $ch = $res->viewData('charts');
        $this->assertSame([$cluster->block->label, $cluster->block->district->label, 2],
            [$ch['top_blocks']['top'][0]['name'], $ch['top_blocks']['top'][0]['district'], $ch['top_blocks']['top'][0]['inspected']]);
        $this->assertCount(2, $ch['top_districts']['top']);
        $this->assertSame($cluster->block->district->label, $ch['top_districts']['top'][0]['name']);
        $this->assertStringContainsString('block_id='.$cluster->block_id, $ch['top_blocks']['top'][0]['url']);

        // the AJAX endpoint returns one card only (no layout), filtered
        $card = $this->get(route('dashboard.top', ['blocks', 'district_id' => $other->block->district_id]))->assertOk()
            ->assertSee('id="dash-top-blocks"', false)->assertSee($other->block->label)->assertDontSee($cluster->block->label)->assertDontSee('<html', false);
        $this->assertSame(1, substr_count($card->getContent(), 'data-top-card'));
        $this->get(route('dashboard.top', ['clusters', 'district_id' => $cluster->block->district_id, 'block_id' => $cluster->block_id]))->assertOk()
            ->assertSee($cluster->label)->assertDontSee($other->label)->assertSee('id="t10-clusters-b"', false);
        $this->get(route('dashboard.top', 'districts'))->assertOk()->assertSee('Top 10 districts')->assertDontSee('data-top-filter', false);

        // State Admin only; unknown lists are not found
        $this->actingAs($this->officer(UserLevel::District, $cluster, ['mobile' => '9123400299']))->get(route('dashboard.top', 'clusters'))->assertForbidden();
        $this->actingAs($admin)->get('/dashboard/top/schools')->assertNotFound();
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
