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
            // 04-12-2026 (later, user request): the Top 10 sits in Monitoring (its own section is gone), no Top officers, no 10 lowest clusters
            // 04-12-2026 (later, user request "arrange the reports one by one"): Overview, Districts, Top 10, Schools & activity, Calendar;
            // the period bar above the KPI tiles; How often (1/3) and Inspections per day (2/3) on one line
            ->assertSeeInOrder(['data-period-year', 'kpi-card', 'data-section="overview"', 'data-chart="dash-status"', 'data-chart="dash-levels"', 'data-chart="dash-trend"',
                'data-section="schools"', 'Schools, ratings &amp; activity', 'data-chart="dash-school-counts"', 'data-chart="dash-bands"', 'data-chart="dash-days"',
                'data-section="districts"', 'District-wise inspection', 'data-section="top"', 'Top 10 districts', 'No internet at the school', 'data-section="calendar"'], false) // 05-12-2026: Schools & activity before Districts
            ->assertSee('<div class="col-xl-4">', false)->assertSee('<div class="col-xl-8">', false)
            ->assertDontSee('data-section="activity"', false)->assertDontSee('data-section="clusters"', false)->assertDontSee('Top officers')->assertDontSee('10 lowest clusters');
        foreach (['dash-days', 'dash-bands', 'dash-trend', 'dash-network', 'dash-top-districts', 'dash-levels'] as $chart) {
            $res->assertSee('data-chart="'.$chart.'"', false);
        }
        // 04-12-2026 (later, user request): "Schools inspected this month" was a duplicate of the status donut; no summary
        // strip under District-wise inspection (the tiles give the same figures)
        $res->assertDontSee('class="area-sum"', false)->assertSee('<span class="kpi-label">Inspected today', false);
        foreach (['dash-coverage', 'dash-schools', 'dash-officers', 'dash-cluster-bands', 'dash-top', 'dash-lowest'] as $gone) {
            $res->assertDontSee('data-chart="'.$gone.'"', false);
        }

        $ch = $res->viewData('charts');
        $this->assertSame(4, $ch['total']);
        // 04-12-2026: inspections by officer level are back (Monitoring), for this month
        $this->assertSame(['state' => 0, 'district' => 1, 'block' => 1, 'cluster' => 2], $ch['levels']);
        // 04-12-2026 (later): the State Admin's graph has every day of the chosen month (November: 30 columns, later days empty)
        $act = $ch['activity'];
        $this->assertCount(30, $act['points'], 'each day of November');
        $this->assertSame('2026-11-01', $act['points'][0]['date']->toDateString());
        $days = collect($act['points'])->mapWithKeys(fn ($d) => [$d['date']->format('j') => $d['value']]);
        $this->assertSame([2, 1, 1, 0, 0], [$days[3], $days[18], $days[20], $days[19], $days[25]]);
        $this->assertSame(4, $act['total'], 'October 30 is not in November');
        $this->assertSame('month', $ch['period']['key']);
        // 05-12-2026 (later, user request "simple and clean"): three totals (registered, started, inspections), then the donut by level
        $res->assertSeeInOrder(['class="level-totals"', 'Officers registered', 'Started inspection', 'Inspections', 'class="level-donut"'], false)
            ->assertDontSee('class="level-officers"', false)
            ->assertSeeInOrder(['class="level-legend"', '>Officers<', '>Started<', '>Insp.<', '>Share<', '<tr class="lv-state', '<tr class="lv-district', '<tr class="lv-block', '<tr class="lv-cluster'], false); // per level: registered, started, inspections
        $this->assertSame(['state' => 0, 'district' => 1, 'block' => 1, 'cluster' => 1], array_map(fn ($o) => $o['started'], $ch['level_officers']), 'the draft officer already counts; October does not');
        $this->assertSame($ch['levels'], array_map(fn ($o) => $o['inspections'], $ch['level_officers']));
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
        $res->assertSeeInOrder(['Schools in the state', 'Schools inspected', 'Inspected today', 'Inspections this month']); // 04-12-2026: one row of four tiles

        // coverage, last 12 months (05-12-2026, later): Dec … Nov; October has one school, November three
        $this->assertSame(['Dec', 'Jan', 'Feb', 'Mar', 'Apr', 'May', 'Jun', 'Jul', 'Aug', 'Sep', 'Oct', 'Nov'], array_column($ch['trend'], 'label'));
        $schools = $ch['coverage_total']['schools'];
        $this->assertSame(round(100 / $schools, 1), $ch['trend'][10]['value']);
        $this->assertSame(round(300 / $schools, 1), $ch['trend'][11]['value']);
        $res->assertSee('Coverage, last 12 months')->assertSee('December 2025 – November 2026');

        $this->assertArrayNotHasKey('officers', $ch);

        $this->assertArrayNotHasKey('top', $ch, 'Top officers removed (04-12-2026, later)');

        // 'no internet' by district
        $this->assertSame([['id' => $cluster->block->district_id, 'name' => $cluster->block->district->label, 'count' => 1]], $ch['network']);
    }

    /** 05-12-2026 (user request): officers registered by level: Active / Locked, not District Programmer / Block MIS; started counts drafts, not cancelled. */
    public function test_officer_level_counts(): void
    {
        $cluster = Cluster::orderBy('id')->first();
        $other = $this->otherCluster($cluster);
        $admin = $this->admin();
        $reg = fn () => array_map(fn ($o) => $o['registered'], $this->actingAs($admin)->get(route('dashboard'))->viewData('charts')['level_officers']);
        $before = $reg();

        $crcc = $this->officer(UserLevel::Cluster, $cluster, ['mobile' => '9123400101']);
        $this->officer(UserLevel::Cluster, $other, ['mobile' => '9123400102', 'status' => \App\Enums\UserStatus::Locked]);
        $this->officer(UserLevel::Cluster, $other, ['mobile' => '9123400103', 'status' => \App\Enums\UserStatus::Pending]);
        $this->officer(UserLevel::Cluster, $other, ['mobile' => '9123400104', 'status' => \App\Enums\UserStatus::Inactive]);
        $this->officer(UserLevel::Block, $other, ['mobile' => '9123400105', 'designation_id' => User::designationIdFor(User::BLOCK_MIS)]);
        $this->officer(UserLevel::District, $other, ['mobile' => '9123400106', 'designation_id' => User::designationIdFor(User::DISTRICT_PROGRAMMER)]);
        $state = $this->officer(UserLevel::State, $cluster, ['mobile' => '9123400107']);

        $after = $reg();
        $this->assertSame([$before['state'] + 1, $before['district'], $before['block'], $before['cluster'] + 2], array_values($after));
        $this->assertGreaterThanOrEqual(2, $after['state'], 'the State Admin counts with State');

        $s = School::where('cluster_id', $cluster->id)->orderBy('id')->first();
        $this->inspection($s, $crcc, '2026-11-05', 'draft');
        $this->inspection($s, $state, '2026-11-06', 'cancelled');
        $ch = $this->actingAs($admin)->get(route('dashboard'))->viewData('charts');
        $this->assertSame(1, $ch['level_officers']['cluster']['started']);
        $this->assertSame(0, $ch['level_officers']['state']['started'], 'a cancelled inspection does not count');
        $this->assertSame(0, $ch['level_officers']['cluster']['inspections'], 'a draft is not an inspection');
        $this->assertNull($this->actingAs($this->officer(UserLevel::Block, $cluster, ['mobile' => '9123400108']))->get(route('dashboard'))->viewData('charts')['level_officers'] ?? null);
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
            ->assertDontSee('<span class="kpi-label">Pending approvals', false)->assertDontSee('<span class="kpi-label">Clusters inspected', false) // 04-12-2026 (user request): removed
            ->assertDontSee('Schools not inspected')->assertDontSee('Clusters needing attention')->assertSee('Not inspected') // 04-12-2026 (user request): back in the Monitoring status donut and the area bars
            ->assertSeeInOrder(['data-section="overview"', 'data-section="schools"', 'data-chart="dash-school-counts"', 'data-chart="dash-days"'], false)
            ->assertSee('How often schools were inspected')->assertSee('Top 10 districts')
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

    /**
     * 03-12-2026 (later): one Top 10 drill-down report (District → Block → Cluster): the dashboard opens it on the districts;
     * tabs, breadcrumb, drill names and the District / Block filters come back from dashboard.top as one card (AJAX).
     */
    public function test_top_10_drill_down_report(): void
    {
        $cluster = Cluster::orderBy('id')->first();
        $other = $this->otherCluster($cluster); // another district
        $sameBlock = Cluster::where('block_id', $cluster->block_id)->where('id', '!=', $cluster->id)->orderBy('id')->first();
        foreach ([$cluster, $other] + ($sameBlock ? [2 => $sameBlock] : []) as $k => $c) {
            foreach (School::where('cluster_id', $c->id)->orderBy('id')->take($k === 0 ? 2 : 1)->get() as $s) {
                $this->inspection($s, $this->officer(UserLevel::Cluster, $c, ['mobile' => '91234003'.$k.$s->id % 10]), '2026-11-1'.$k);
            }
        }
        $admin = $this->admin();
        $districtId = $cluster->block->district_id;

        // the dashboard: one report, on the districts, with the level tabs and the Full report / Excel links
        $res = $this->actingAs($admin)->get(route('dashboard'))->assertOk()
            ->assertSee('id="dash-top"', false)->assertSee('data-top-level="districts"', false)
            ->assertDontSee('id="dash-top-blocks"', false)->assertDontSee('Blocks &amp; districts', false)
            ->assertSeeInOrder(['>Districts</button>', '>Blocks</button>', '>Clusters</button>'], false)
            ->assertSee('Full report')->assertSee(route('dashboard.top.export', ['kind' => 'districts', 'format' => 'xlsx']))
            ->assertSee(route('dashboard.top.export', ['kind' => 'districts', 'format' => 'pdf']));
        $d = $res->viewData('charts')['drill'];
        $this->assertSame('districts', $d['level']);
        $this->assertSame($cluster->block->district->label, $d['top'][0]['name']);
        $this->assertSame(route('dashboard.top', ['kind' => 'blocks', 'district_id' => $districtId]), $d['top'][0]['drill_href'], 'a district drills to its blocks');

        // drill: the district's blocks; each block drills to its clusters
        $blocks = $this->get($d['top'][0]['drill_href'])->assertOk()->assertSee('id="dash-top"', false)->assertDontSee('<html', false)
            ->assertSee('data-top-level="blocks"', false)->assertSee($cluster->block->label)->assertDontSee($other->block->label)
            ->assertSeeInOrder(['All districts', $cluster->block->district->label], false)->assertSee('id="t10-d"', false);
        $this->assertSame(1, substr_count($blocks->getContent(), 'data-top-card'));
        $b = $blocks->viewData('t');
        $this->assertSame(route('dashboard.top', ['kind' => 'clusters', 'district_id' => $districtId, 'block_id' => $cluster->block_id]), $b['top'][0]['drill_href']);

        // the block's clusters, with the breadcrumb back up and the Block filter; a cluster opens its schools in the Coverage Report
        $clusters = $this->get($b['top'][0]['drill_href'])->assertOk()->assertSee('data-top-level="clusters"', false)
            ->assertSeeInOrder(['All districts', $cluster->block->district->label, $cluster->block->label], false)
            ->assertSee($cluster->label)->assertDontSee($other->label)->assertSee('id="t10-b"', false);
        $c = $clusters->viewData('t');
        $this->assertNull($c['top'][0]['drill_href']);
        $this->assertStringContainsString('cluster_id=', $c['top'][0]['url']);
        $this->assertSame([$cluster->block->label, $cluster->block->district->label], [$c['top'][0]['block'], $c['top'][0]['district']]);
        $this->assertStringContainsString('block_id='.$cluster->block_id, $c['export_url']);

        // 04-12-2026 (fix): Excel / PDF of this Top 10 only (they downloaded the whole Coverage Report with every school)
        $xlsx = $this->get($c['export_url'])->assertOk();
        $this->assertStringContainsString('spreadsheetml', $xlsx->headers->get('content-type'));
        $sheet = \PhpOffice\PhpSpreadsheet\IOFactory::load($xlsx->baseResponse->getFile()->getPathname())->getActiveSheet()->toArray();
        $this->assertSame(['Rank', 'Cluster', 'Block', 'District', 'Coverage %', 'Schools inspected', 'Total schools', 'Not inspected', 'Band'], $sheet[0]);
        $this->assertSame(['1', $cluster->label, $cluster->block->label], array_slice($sheet[1], 0, 3));
        $this->assertCount(1 + count($c['top']), $sheet, 'the Top 10 rows only, no school list');
        $pdf = $this->get($c['pdf_url'])->assertOk()->assertHeader('content-type', 'application/pdf');
        $this->assertStringContainsString('attachment', $pdf->headers->get('content-disposition'));
        $this->assertStringContainsString('top-10-clusters', $pdf->headers->get('content-disposition'));
        $this->get(route('dashboard.top.export', ['kind' => 'districts', 'format' => 'pdf']))->assertOk();
        $this->get(route('dashboard.top.export', ['kind' => 'schools', 'format' => 'pdf']))->assertNotFound();
        $this->actingAs($this->officer(UserLevel::Cluster, $other))->get(route('dashboard.top.export', ['kind' => 'districts', 'format' => 'xlsx']))->assertForbidden();
        $this->actingAs($admin);
        $this->assertSame(route('dashboard.top', ['kind' => 'clusters', 'district_id' => $districtId, 'block_id' => $cluster->block_id]), $c['tabs']['clusters']);
        $this->assertSame(route('dashboard.top', ['kind' => 'blocks', 'district_id' => $districtId]), $c['tabs']['blocks'], 'the Blocks tab keeps the district');

        // the page itself opens at a view from the address; unknown or out-of-view values are ignored
        $this->assertSame('clusters', $this->get(route('dashboard', ['top_level' => 'clusters', 'top_district' => $districtId]))->viewData('charts')['drill']['level']);
        $this->assertSame('districts', $this->get(route('dashboard', ['top_level' => 'schools']))->viewData('charts')['drill']['level']);
        $this->assertNull($this->get(route('dashboard.top', ['blocks', 'district_id' => 999999]))->viewData('t')['filter']['district_id']);
        $this->assertNull($this->get(route('dashboard.top', ['clusters', 'block_id' => $cluster->block_id]))->viewData('t')['filter']['block_id'], 'a block needs its district');

        // State Admin only; unknown levels are not found
        $this->actingAs($this->officer(UserLevel::District, $cluster, ['mobile' => '9123400299']))->get(route('dashboard.top', 'clusters'))->assertForbidden();
        $this->actingAs($admin)->get('/dashboard/top/schools')->assertNotFound();
    }

    /** 04-12-2026 (user request): the Monitoring graphs; the District Programmer and the Block MIS get them over their own area. */
    public function test_monitoring_graphs_for_the_admin_district_programmer_and_block_mis(): void
    {
        $cluster = Cluster::orderBy('id')->first();
        [$s1, $s2, $s3] = School::where('cluster_id', $cluster->id)->orderBy('id')->take(3)->get()->all();
        $crcc = $this->officer(UserLevel::Cluster, $cluster);
        $this->inspection($s1, $crcc, '2026-11-03');
        $this->inspection($s2, $crcc, '2026-11-19', 'draft');                    // in progress
        $this->inspection($s1, $this->officer(UserLevel::Block, $cluster), '2026-11-10', 'draft'); // a draft at an inspected school: inspected

        // the State Admin: districts, status donut, cluster coverage (04-12-2026, later: no 10 lowest clusters)
        $res = $this->actingAs($this->admin())->get(route('dashboard'))->assertOk()
            ->assertSeeInOrder(['data-section="overview"', 'data-section="districts"'], false)
            ->assertSee('District-wise inspection')->assertDontSee('data-chart="dash-lowest"', false)
            ->assertSee('area-card is-grid', false)->assertSee('class="area-key"', false) // 05-12-2026: the clean grid
            ->assertSee('<span class="dash-section-badge"><i class="bi bi-speedometer2"></i><b>01</b></span>', false); // 05-12-2026: badge titles
        foreach (['dash-areas', 'dash-status', 'dash-cluster-cov', 'dash-network'] as $chart) {
            $res->assertSee('data-chart="'.$chart.'"', false);
        }
        $ch = $res->viewData('charts');
        $this->assertSame('district', $ch['areas']['level']);
        $this->assertSame(School::where('status', 'active')->distinct()->count('district_id'), count($ch['areas']['rows']));
        $st = $ch['status'];
        $this->assertSame([1, 1], [$st['inspected'], $st['in_progress']]);
        $this->assertSame($st['schools'] - 2, $st['not_inspected']);
        $this->assertSame($ch['clusters']['total'], array_sum(array_column($ch['cluster_cov']['buckets'], 'value')));
        $this->assertSame(['0%', '1–25%', '26–50%', '51–75%', '76–100%'], array_column($ch['cluster_cov']['buckets'], 'label'));
        $this->assertSame([], $ch['cluster_cov']['lowest'], 'not built for the State Admin');

        // a district drills into its blocks, a block into its clusters (AJAX card); a district outside the rows is ignored
        $districtId = $cluster->block->district_id;
        $a = $this->get(route('dashboard.top', ['areas', 'district_id' => $districtId]))->assertOk()->assertSee('data-chart="dash-areas"', false)->assertSee('area-card is-grid', false)->viewData('a');
        $this->assertSame('block', $a['level']);
        $this->assertEqualsCanonicalizing(School::where('district_id', $districtId)->where('status', 'active')->distinct()->pluck('block_id')->all(), array_column($a['rows'], 'id'));
        $a = $this->get(route('dashboard.top', ['areas', 'district_id' => $districtId, 'block_id' => $cluster->block_id]))->viewData('a');
        $this->assertSame('cluster', $a['level']);
        $this->assertCount(3, $a['crumbs']);
        $this->assertSame('district', $this->get(route('dashboard.top', ['areas', 'district_id' => 999999]))->viewData('a')['level']);

        // the District Programmer: no greeting, the blocks of their district only
        $dp = $this->districtProgrammer($cluster);
        $res = $this->actingAs($dp)->get(route('dashboard'))->assertOk()
            ->assertSee('data-admin-charts', false)->assertDontSee('class="dash-hero"', false)
            ->assertSee('Schools in your district')->assertSee('Block-wise inspection')
            ->assertDontSee('area-card is-grid', false)->assertSee('class="dash-section-badge"', false); // the list layout stays; the same title style
        $a = $res->viewData('charts')['areas'];
        $this->assertSame('block', $a['level']);
        $this->assertEqualsCanonicalizing(School::where('district_id', $districtId)->where('status', 'active')->distinct()->pluck('block_id')->all(), array_column($a['rows'], 'id'));
        // 04-12-2026 (later, user request): no Top 10 for the District Programmer; "No internet" sits in the Monitoring row, by block
        $this->assertNull($res->viewData('charts')['drill']);
        $res->assertDontSee('Top 10 · drill-down')->assertDontSee('data-section="clusters"', false)->assertSee('data-chart="dash-network"', false)->assertSee('class="area-sum"', false)
            ->assertSee('data-chart="dash-status"', false)->assertSee('data-chart="dash-lowest"', false)->assertDontSee('Top officers');
        $this->assertNotEmpty($res->viewData('charts')['cluster_cov']['lowest']);
        $this->get(route('dashboard.top', ['areas', 'block_id' => $cluster->block_id]))->assertOk();

        // the Block MIS: the clusters of their block only
        $mis = $this->blockMis($cluster);
        $res = $this->actingAs($mis)->get(route('dashboard'))->assertOk()
            ->assertSee('data-admin-charts', false)->assertDontSee('class="dash-hero"', false)->assertSee('Cluster-wise inspection')
            ->assertDontSee('Top 10 · drill-down')->assertSee('data-chart="dash-network"', false); // 04-12-2026 (later): no Top 10
        $a = $res->viewData('charts')['areas'];
        $this->assertSame('cluster', $a['level']);
        $this->assertEqualsCanonicalizing(School::where('block_id', $cluster->block_id)->where('status', 'active')->distinct()->pluck('cluster_id')->all(), array_column($a['rows'], 'id'));
        // 04-12-2026 (later, user request): "Schools inspected this month" (once) instead of the status card
        $this->assertNull($res->viewData('charts')['status']);
        // 04-12-2026 (later, user request): the ranked cluster-wise list (Descending / Ascending) replaces the 10 lowest clusters
        $res->assertDontSee('data-chart="dash-status"', false)->assertDontSee('data-chart="dash-lowest"', false)
            ->assertSee('data-area-sort="asc"', false)->assertSee('class="dash-period"', false)->assertSee('data-chart="dash-graph"', false);
        $this->assertSame(1, substr_count($res->getContent(), 'data-chart="dash-schools"'));
        $this->assertSame(School::where('block_id', $cluster->block_id)->where('status', 'active')->count(), $res->viewData('charts')['schools']['total']);

        // a plain District officer keeps the banner and may not load the cards
        $plain = $this->officer(UserLevel::District, $cluster, ['mobile' => '9123400298']);
        $this->actingAs($plain)->get(route('dashboard'))->assertOk()->assertSee('class="dash-hero"', false)->assertDontSee('data-admin-charts', false);
        $this->get(route('dashboard.top', 'areas'))->assertForbidden();
    }

    /**
     * 04-12-2026 (later, user request): the Block MIS period filter (Today / This week / This month / Last 6 months) drives
     * the cluster list, the pie, Cluster coverage and How often; the inspections graph has Day / Week / Month.
     */
    public function test_block_mis_period_filter_and_graph(): void
    {
        $cluster = Cluster::orderBy('id')->first();
        [$s1, $s2, $s3] = School::where('cluster_id', $cluster->id)->orderBy('id')->take(3)->get()->all();
        $crcc = $this->officer(UserLevel::Cluster, $cluster);
        $this->inspection($s1, $crcc, '2026-11-20');   // today (Friday)
        $this->inspection($s2, $crcc, '2026-11-17');   // this week (Monday)
        $this->inspection($s3, $crcc, '2026-11-05');   // this month
        $this->inspection($s1, $crcc, '2026-08-12');   // 3 months back
        $mis = $this->blockMis($cluster);
        $this->actingAs($mis);

        $inspected = fn (?string $period) => $this->get(route('dashboard', array_filter(['period' => $period])))->assertOk()->viewData('charts')['schools']['inspected'];
        $this->assertSame(1, $inspected('day'));
        $this->assertSame(2, $inspected('week'));
        $this->assertSame(3, $inspected(null));
        $this->assertSame(3, $inspected('6m'));
        $this->assertSame(3, $inspected('bogus'), 'an unknown period is this month');

        $res = $this->get(route('dashboard', ['period' => 'week']))->assertSeeInOrder(['class="dash-period"', 'aria-current="page"', 'This week'], false)
            ->assertSee('Schools inspected this week')->assertSee('type=custom', false);
        $row = collect($res->viewData('charts')['areas']['rows'])->firstWhere('id', $cluster->id);
        $this->assertSame(2, $row['inspected']);
        $this->assertSame(2, $res->viewData('charts')['schools']['by_count']['1']);

        $g = $res->viewData('charts')['graph'];
        $this->assertCount(30, $g['day']['points']);
        $this->assertCount(12, $g['week']['points']);
        $this->assertSame(['Jun', 'Jul', 'Aug', 'Sep', 'Oct', 'Nov'], array_column($g['month']['points'], 'label'));
        $this->assertSame([0, 0, 1, 0, 0, 3], array_column($g['month']['points'], 'value'));
        $this->assertSame(2, end($g['week']['points'])['value']);
        $this->assertSame(4, $g['month']['total']);

        // the others keep this month and get no filter (a ?period= is ignored)
        $res = $this->actingAs($this->admin())->get(route('dashboard', ['period' => 'day']))->assertOk()->assertDontSee('class="dash-period"', false);
        $this->assertSame('month', $res->viewData('charts')['period']['key']);
        $this->assertNull($res->viewData('charts')['graph']);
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

    /** 04-12-2026 (later, user request "default month, all reports filter by year also"): the State Admin's Year / month bar. */
    public function test_state_admin_period_year_and_month(): void
    {
        $cluster = Cluster::orderBy('id')->first();
        [$s1, $s2, $s3] = School::where('cluster_id', $cluster->id)->orderBy('id')->take(3)->get()->all();
        $crcc = $this->officer(UserLevel::Cluster, $cluster);
        $block = $this->officer(UserLevel::Block, $cluster);
        $this->inspection($s1, $crcc, '2026-11-03');
        $this->inspection($s2, $crcc, '2026-10-12');
        $this->inspection($s3, $block, '2026-10-13');
        $this->inspection($s1, $block, '2026-02-02');
        $this->inspection($s2, $block, '2025-06-01');
        \Illuminate\Support\Facades\Cache::forget('dash:first-year');
        $admin = $this->admin();

        // default: this month (November), the bar offers 2026 and 2025, December is not selectable yet
        $res = $this->actingAs($admin)->get(route('dashboard'))->assertOk()
            ->assertSee('Whole year')->assertSee('November 2026 · 01 Nov – 20 Nov 2026')
            ->assertSee('<option value="'.e(route('dashboard', ['year' => 2025, 'month' => 11])).'"', false)
            ->assertSee('title="December 2026 has not started"', false);
        $this->assertSame(1, $res->viewData('charts')['total']);

        // October: its two inspections everywhere (tiles, levels, status, graph), the Top 10 links carry the period
        $res = $this->get(route('dashboard', ['year' => 2026, 'month' => 10]))->assertOk()
            ->assertSee('<span class="kpi-label">Inspections in October 2026', false)->assertSee('<span class="kpi-label">Clusters inspected', false)
            ->assertDontSee('<span class="kpi-label">Inspected today', false);
        $ch = $res->viewData('charts');
        $this->assertSame(['state' => 0, 'district' => 0, 'block' => 1, 'cluster' => 1], $ch['levels']);
        $this->assertSame(2, $ch['status']['inspected']);
        $this->assertSame([2, 31], [$ch['activity']['total'], count($ch['activity']['points'])]);
        $this->assertSame(2, $ch['coverage_total']['inspected']);
        $this->assertStringContainsString('month=10', $ch['drill']['top'][0]['drill_href']);
        $this->assertStringContainsString('month=10', $ch['drill']['export_url']);
        $this->assertStringContainsString('type=custom', $ch['drill']['report_url']);
        $this->assertSame(['Nov', 'Dec', 'Jan', 'Feb', 'Mar', 'Apr', 'May', 'Jun', 'Jul', 'Aug', 'Sep', 'Oct'], array_column($ch['trend'], 'label'), 'twelve months to October');

        // the AJAX Top 10 and its download keep October
        $t = $this->get($ch['drill']['top'][0]['drill_href'])->assertOk()->assertSee('October 2026')->viewData('t');
        $this->assertSame(2, $t['top'][0]['inspected']);
        $this->get(route('dashboard.top', ['areas', 'year' => 2026, 'month' => 10]))->assertOk()->assertDontSee('class="area-sum"', false);
        $this->assertStringContainsString('2026-10', $this->get($ch['drill']['pdf_url'])->assertOk()->headers->get('content-disposition'));

        // the whole year: January to November, a column per month
        $ch = $this->get(route('dashboard', ['year' => 2026, 'month' => 'all']))->assertOk()->assertSee('Inspections per month')->viewData('charts');
        $this->assertSame(4, $ch['total']);
        $this->assertCount(11, $ch['activity']['points']);
        $this->assertCount(11, $ch['trend']);
        $this->assertSame('Year 2026', $ch['period']['label']);

        // an earlier year with no month: the whole year; a month after this month or a year without inspections fall back
        $this->assertSame(1, $this->get(route('dashboard', ['year' => 2025]))->viewData('charts')['total']);
        $this->assertSame('month', $this->get(route('dashboard', ['year' => 2026, 'month' => 12]))->viewData('charts')['period']['key']);
        $this->assertSame(2026, $this->get(route('dashboard', ['year' => 1999, 'month' => 3]))->viewData('charts')['period']['year']);

        // the District Programmer has no period bar (this month)
        $this->actingAs($this->districtProgrammer($cluster))->get(route('dashboard', ['year' => 2026, 'month' => 10]))->assertOk()
            ->assertDontSee('data-period-year', false)->assertSee('class="area-sum"', false);
    }
}
