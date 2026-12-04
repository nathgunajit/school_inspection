<?php

namespace Tests\Feature;

use App\Enums\UserLevel;
use App\Models\AuditLog;
use App\Models\Cluster;
use App\Models\CoverageSetting;
use App\Models\Inspection;
use App\Models\School;
use App\Models\User;
use App\Services\CoverageReportService;
use App\Support\CoveragePeriod;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

/** Inspection Coverage Report: the period picked in the header; 03-12-2026 one Coverage = schools with a submitted inspection. */
class CoverageReportTest extends TestCase
{
    private Cluster $north;

    protected function setUp(): void
    {
        parent::setUp();
        Carbon::setTestNow('2026-11-20 10:00:00');
        $this->north = Cluster::orderBy('id')->first();
    }

    protected function tearDown(): void
    {
        Carbon::setTestNow();
        parent::tearDown();
    }

    /** An inspection row written directly (dates, status and locations are what the report reads). */
    private function visit(School $s, User $officer, string $date, string $status = 'submitted', ?array $at = null, ?array $submitAt = null): Inspection
    {
        $at ??= $s->hasCoordinates() ? [(float) $s->latitude, (float) $s->longitude] : [26.5, 92.5];

        return Inspection::create([
            'officer_id' => $officer->id, 'school_id' => $s->id, 'inspection_date' => $date, 'started_at' => $date.' 09:00:00',
            'submitted_at' => in_array($status, ['submitted', 'unlocked'], true) ? $date.' 11:00:00' : null,
            'district_id' => $s->district_id, 'block_id' => $s->block_id, 'cluster_id' => $s->cluster_id,
            'state_code' => '18', 'district_code' => 'D', 'block_code' => 'B', 'cluster_code' => 'C',
            'start_lat' => $at[0] ?? null, 'start_lng' => $at[1] ?? null,
            'submit_lat' => $submitAt[0] ?? null, 'submit_lng' => $submitAt[1] ?? null,
            'status' => $status, 'questionnaire_version' => 2,
        ]);
    }

    private function filters(User $user, array $q = []): array
    {
        return app(CoverageReportService::class)->filters(Request::create('/reports/coverage', 'GET', $q), $user);
    }

    private function summary(User $user, array $q = []): array
    {
        $svc = new CoverageReportService(app(\App\Services\JurisdictionService::class));

        return $svc->summary($user, $this->filters($user, $q));
    }

    private function schools(): array
    {
        return School::where('cluster_id', $this->north->id)->orderBy('id')->get()->all(); // 3 schools; the 3rd has no GPS
    }

    /** 27-11-2026: every report user sees how the report is counted, in the words of the Coverage Settings preview. */
    public function test_report_users_see_how_the_report_is_counted(): void
    {
        $officer = $this->officer(UserLevel::Cluster, $this->north);
        $this->actingAs($officer)->get(route('reports.coverage'))->assertOk()
            // 04-12-2026 (user request): a compact header; the rule is in the (i) next to the period
            ->assertDontSee('How this report is counted:')
            ->assertSee('Covered = a school with an inspection submitted in this month (01 Nov 2026 – 30 Nov 2026)')
            ->assertDontSee('500 m');

        $past = $this->get(route('reports.coverage', ['type' => 'monthly', 'ref' => '2026-10-05']))->assertOk();
        $past->assertSee('01 Oct 2026 – 31 Oct 2026')->assertDontSee('this month (');
        $this->assertStringContainsString('October', app(\App\Services\CoverageReportService::class)->howCounted(['type' => 'monthly', 'ref' => '2026-10-05', 'from' => null, 'to' => null, 'district_id' => null])['period_name']);

        // the downloads' Summary carries the same sentence; the District Ranking page shows the line too
        $text = app(\App\Services\CoverageReportService::class)->howCountedText(['type' => null, 'ref' => null, 'from' => null, 'to' => null, 'district_id' => null]);
        $this->assertSame('It shows this month (01 Nov 2026 – 30 Nov 2026). A school counts as covered when an inspection of it is submitted in this period.', $text);
        $svc = app(\App\Services\CoverageReportService::class);
        $admin = $this->admin();
        // 04-12-2026 (user request): the PDF and Excel summaries are labels and figures only (no explanation text)
        $this->assertSame(['Report period', 'Monthly · November 2026 (01-11-2026 to 30-11-2026)'], $svc->pdfSections($admin, $svc->filters(new \Illuminate\Http\Request, $admin))[0]['rows'][0]);
        $this->assertSame(['Report period', 'Monthly · November 2026 (01-11-2026 to 30-11-2026)'], $svc->export($admin, $svc->filters(new \Illuminate\Http\Request, $admin))->sheets()[0]->array()[0]);
        $this->actingAs($this->admin())->get(route('reports.ranking'))->assertOk()->assertSee('How this report is counted:');
    }

    public function test_periods_and_cycles(): void
    {
        $ref = Carbon::parse('2026-11-20'); // a Friday
        $this->assertSame(['2026-11-20', '2026-11-20'], [CoveragePeriod::forType('daily', $ref)->fromDate(), CoveragePeriod::forType('daily', $ref)->toDate()]);
        $w = CoveragePeriod::forType('weekly', $ref);
        $this->assertSame(['2026-11-16', '2026-11-22'], [$w->fromDate(), $w->toDate()]);
        $this->assertSame('2026-11-09', $w->previous()->fromDate());
        $m = CoveragePeriod::forType('monthly', $ref);
        $this->assertSame(['2026-11-01', '2026-11-30', 'November 2026'], [$m->fromDate(), $m->toDate(), $m->label()]);
        $this->assertSame('2026-12-01', $m->next()->fromDate());
        $q = CoveragePeriod::forType('quarterly', $ref);
        $this->assertSame(['2026-10-01', '2026-12-31'], [$q->fromDate(), $q->toDate()]);
        $c = CoveragePeriod::custom(Carbon::parse('2026-11-10'), Carbon::parse('2026-11-01'));
        $this->assertSame(['2026-11-01', '2026-11-10', 10], [$c->fromDate(), $c->toDate(), $c->days()]);
        $this->assertSame('2026-11-11', $c->next()->fromDate());

        $this->assertSame(['2026-10-01', '2027-03-31'], [CoveragePeriod::cycle('half_yearly', $ref)->fromDate(), CoveragePeriod::cycle('half_yearly', $ref)->toDate()]);
        $this->assertSame(['2026-04-01', '2027-03-31'], [CoveragePeriod::cycle('yearly', $ref)->fromDate(), CoveragePeriod::cycle('yearly', $ref)->toDate()]);
        $this->assertSame('2026-10-01', CoveragePeriod::cycle('quarterly', $ref)->fromDate());
    }

    /** 03-12-2026: one Coverage: schools with a submitted (or unlocked) inspection in the period, wherever the officer was. */
    public function test_coverage_counts_schools_with_a_submitted_inspection_in_the_period(): void
    {
        [$s1, $s2, $s3] = $this->schools();
        $o = $this->officer(UserLevel::Cluster, $this->north);
        $o2 = $this->officer(UserLevel::Block, $this->north);

        $this->visit($s1, $o, '2026-11-03');
        $this->visit($s1, $o2, '2026-11-12');                                  // a repeat inspection, same school
        $this->visit($s2, $o, '2026-11-05', 'draft');                          // a draft: not counted
        $this->visit($s3, $o, '2026-11-06', 'cancelled');                      // cancelled: not counted
        $this->visit($s3, $o2, '2026-10-15');                                  // before the month

        $admin = $this->admin();
        $q = ['cluster_id' => $this->north->id];
        $s = $this->summary($admin, $q);
        $this->assertSame([3, 1, 2, 33.3], [$s['schools'], $s['inspected'], $s['due'], $s['pct']]);
        $this->assertSame('2026-11-12', $s['last']);
        // 03-12-2026 (later): only the relevant figures; Inspections / repeat (the same as Inspected) and Officers removed
        foreach (['visited', 'visit_pct', 'insp_pct', 'unverified', 'not_visited', 'inspections', 'repeat', 'officers'] as $gone) {
            $this->assertArrayNotHasKey($gone, $s);
        }
        // the quarter holds the October one too
        $this->assertSame(2, $this->summary($admin, $q + ['type' => 'quarterly'])['inspected']);

        // a submission far from the school still counts (no distance check), and an unlocked one too
        $this->visit($s2, $o, '2026-11-18', 'unlocked', [(float) $s2->latitude + 1, (float) $s2->longitude]);
        $this->visit($s3, $o, '2026-11-19', 'submitted', [null, null]);
        $s = $this->summary($admin, $q);
        $this->assertSame([3, 100.0, 'Good'], [$s['inspected'], $s['pct'], $s['band']['label']]);
    }

    /** 03-12-2026: Coverage Settings are gone: the old address opens Inspection Rules; the report has no visit distance. */
    public function test_coverage_settings_page_is_gone(): void
    {
        $admin = $this->admin();
        $this->assertFalse(\Illuminate\Support\Facades\Route::has('reports.coverage.settings'));
        $this->actingAs($admin)->get('/reports/coverage/settings')->assertRedirect(route('admin.inspection-rules'));
        $this->get(route('reports.coverage'))->assertOk()->assertDontSee('Visit distance')->assertDontSee('Visit coverage')->assertDontSee('Inspection coverage');
        $this->get(route('dashboard'))->assertDontSee('Coverage Settings');
        $this->actingAs($this->districtProgrammer())->get('/reports/coverage/settings')->assertForbidden();
        $this->assertFalse(method_exists(CoverageReportService::class, 'radius'));
    }

    public function test_area_rows_list_every_area_sorted_by_coverage(): void
    {
        $o = $this->officer(UserLevel::Cluster, $this->north);
        $other = Cluster::where('id', '!=', $this->north->id)->where('block_id', $this->north->block_id)->firstOrFail();
        foreach (School::where('cluster_id', $other->id)->get() as $i => $sch) {
            $this->visit($sch, $o, '2026-11-0'.($i + 1));
        }
        $this->visit($this->schools()[0], $o, '2026-11-09');

        $admin = $this->admin();
        $svc = app(CoverageReportService::class);
        $f = $this->filters($admin, ['block_id' => $this->north->block_id]);
        $this->assertSame('pct', $f['sort']);
        $this->assertSame(['cluster'], $svc->levels($admin, $f));
        $rows = $svc->areas($admin, $f, 'cluster');
        $this->assertSame([$other->id, $this->north->id], $rows->pluck('id')->all());
        $this->assertSame([3, 1], $rows->pluck('inspected')->all());

        $districts = $svc->areas($admin, $this->filters($admin), 'district');
        $this->assertCount(2, $districts, 'districts without inspections are listed too');
        $this->assertSame(0, $districts->last()['inspected']);

        $byName = $svc->areas($admin, $this->filters($admin, ['block_id' => $this->north->block_id, 'sort' => 'name']), 'cluster');
        $this->assertSame($byName->pluck('name')->sort()->values()->all(), $byName->pluck('name')->all());
        // the sort keys of the old two-figure report still open (saved links)
        $this->assertSame('pct', $this->filters($admin, ['sort' => 'visit_pct'])['sort']);
        $this->assertSame('due', $this->filters($admin, ['sort' => 'not_visited'])['sort']);
        $this->actingAs($admin)->get(route('reports.coverage', ['sort' => 'unique']))->assertOk();
    }

    public function test_page_and_school_list_scoped_to_the_officer(): void
    {
        [$s1] = $this->schools();
        $o = $this->officer(UserLevel::Cluster, $this->north);
        $this->visit($s1, $o, '2026-11-03');

        // cluster officer: own cluster and its schools, not inspected first
        $res = $this->actingAs($o)->get(route('reports.coverage'))->assertOk()
            ->assertSee('Inspection Coverage Report')->assertSee('November 2026')->assertSee('Coverage')->assertSee('Not inspected yet');
        $this->assertSame([], $res->viewData('levels'));
        $schools = $res->viewData('schools');
        $this->assertCount(3, $schools);
        $this->assertFalse($schools->first()['inspected']);
        $this->assertTrue($schools->last()['inspected']);
        $this->assertSame($s1->id, $schools->last()['school']->id);

        // a district officer cannot look into another district
        $district = $this->officer(UserLevel::District, $this->north);
        $foreign = $this->otherCluster($this->north);
        $res = $this->actingAs($district)->get(route('reports.coverage', ['district_id' => $foreign->block->district_id]))->assertOk();
        $this->assertSame($this->north->block->district_id, $res->viewData('filters')['district_id']);
        $this->assertSame(['block', 'cluster'], $res->viewData('levels'));
        $this->assertSame(1, $res->viewData('summary')['inspected']);

        // state admin: district-wise, weekly view on request
        $admin = $this->admin();
        $res = $this->actingAs($admin)->get(route('reports.coverage', ['type' => 'weekly']))->assertOk()->assertSee('Week 16–22 Nov 2026');
        $this->assertSame('district', $res->viewData('level'));
        $this->actingAs($admin)->get(route('dashboard'))->assertSee('Reports')->assertSee(route('reports.coverage'), false); // 25-11-2026: one Reports item
    }

    /** 26-11-2026: the figures are explained in plain sentences on the page, the settings page and the downloads. */
    public function test_report_and_settings_explain_the_figures_in_plain_words(): void
    {
        [$s1] = $this->schools();
        $o = $this->officer(UserLevel::Cluster, $this->north);
        $this->visit($s1, $o, '2026-11-03');

        $res = $this->actingAs($o)->get(route('reports.coverage'))->assertOk()
            // 04-12-2026 (user request): the "What this report shows" box is gone; the questions stay
            ->assertDontSee('What this report shows')->assertSee('Schools in this area')->assertSee('Questions about this report')
            ->assertSee('Good 75 % and above · Moderate 50–74 % · Low 25–49 % · Critical below 25 %');
        $say = $res->viewData('explain');
        $this->assertSame(['coverage', 'bands'], array_keys($say));
        $this->assertStringStartsWith('1 of 3 schools (33.3 %) in ', $say['coverage']);
        $this->assertStringContainsString('has a submitted inspection in November 2026 (01 Nov to 30 Nov 2026). 2 schools still need one.', $say['coverage']);
        $res->assertDontSee($say['coverage']); // 04-12-2026: the sentence is no longer printed on the page

        // 04-12-2026 (user request): the Excel summary is labels and figures only, like the PDF
        $rows = app(CoverageReportService::class)->export($o, $this->filters($o))->sheets()[0];
        $this->assertSame(['Item', 'Value'], $rows->headings());
        $byItem = collect($rows->array())->keyBy(0);
        $this->assertSame(['Report period', 'Area', 'Schools in this area', 'Schools inspected', 'Not inspected', 'Coverage'],
            $byItem->keys()->all(), 'only the relevant rows, none repeated');
        $this->assertSame([3, 1, 2, '33.3 %'], array_column(array_slice($rows->array(), 2), 1));
        $res->assertDontSee('Inspections submitted')->assertDontSee('Officers who submitted');
        $this->assertArrayNotHasKey('Visit Coverage', $byItem->all());
        $this->assertArrayNotHasKey('Verification radius', $byItem->all());
        $pdf = app(CoverageReportService::class)->pdfSections($o, $this->filters($o));
        // 04-12-2026 (user request): the PDF summary is labels and figures only
        $this->assertSame(['Item', 'Value'], $pdf[0]['headings']);
        $this->assertSame(['Report period', 'Area', 'Schools in this area', 'Schools inspected', 'Not inspected', 'Coverage'], array_column($pdf[0]['rows'], 0));
        $this->assertSame(['3', '1', '2', '33.3 %'], array_column(array_slice($pdf[0]['rows'], 2), 1));
    }

    /**
     * 03-12-2026: Daily / Weekly / Monthly / Quarterly / Custom in the header change every figure: Inspection coverage
     * counts the submitted inspections in the same period as the visits (there is no separate inspection cycle).
     * Today is 20-11-2026 (Friday; the week is 16–22 Nov).
     */
    public function test_every_figure_follows_the_period_picked_in_the_header(): void
    {
        [$s1, $s2, $s3] = $this->schools();
        $o = $this->officer(UserLevel::Cluster, $this->north);
        $this->visit($s1, $o, '2026-11-20');   // today
        $this->visit($s2, $o, '2026-11-17');   // this week
        $this->visit($s3, $o, '2026-11-03');   // this month
        $this->visit($s3, $o, '2026-10-10');   // this quarter only (the same school again)

        $get = fn (array $q) => $this->summary($o, $q);
        $pair = fn (array $s) => [$s['inspected'], $s['due']];
        $this->assertSame([1, 2], $pair($get(['type' => 'daily'])));
        $this->assertSame([2, 1], $pair($get(['type' => 'weekly'])));
        $this->assertSame([3, 0], $pair($get(['type' => 'monthly'])));
        $this->assertSame([3, 0], $pair($get(['type' => 'quarterly'])));
        $this->assertSame([1, 2], $pair($get(['type' => 'custom', 'from' => '2026-10-01', 'to' => '2026-10-31'])));
        $this->assertSame([0, 3], $pair($get(['type' => 'monthly', 'ref' => '2026-09-15'])));

        // the page: no "Inspection cycle" chip, the figures and dates follow the choice
        $daily = $this->actingAs($o)->get(route('reports.coverage', ['type' => 'daily']))->assertOk()->assertDontSee('Inspection cycle')->assertSee('submitted in this period');
        $this->assertSame(1, $daily->viewData('summary')['inspected']);
        $custom = $this->get(route('reports.coverage', ['type' => 'custom', 'from' => '2026-10-01', 'to' => '2026-10-31']))->assertOk();
        $this->assertSame(['custom', 1], [$custom->viewData('period')->type, $custom->viewData('summary')['inspected']]);
        $this->assertStringContainsString('has a submitted inspection from 01 Oct 2026 to 31 Oct 2026', $custom->viewData('explain')['coverage']);
    }

    /** 03-12-2026: the report opens on this month; an old district coverage row is never used. */
    public function test_the_report_opens_on_this_month_and_ignores_old_district_rows(): void
    {
        $admin = $this->admin();
        $districtId = $this->north->block->district_id;
        CoverageSetting::create(['district_id' => $districtId, 'period_type' => 'weekly', 'inspection_cycle' => 'monthly', 'verify_radius_m' => 50]);
        $res = $this->actingAs($admin)->get(route('reports.coverage', ['district_id' => $districtId]))->assertOk()->assertDontSee('Configured:');
        $this->assertSame(['monthly', '2026-11-01', '2026-11-30'], [$res->viewData('period')->type, $res->viewData('period')->fromDate(), $res->viewData('period')->toDate()]);
        $this->assertArrayNotHasKey('radius', $res->getOriginalContent()->getData());
        $res->assertDontSee('data-chart=', false); // 03-12-2026: no charts on the Coverage report (user decision)
        $this->actingAs($this->districtProgrammer())->get(route('reports.coverage'))->assertOk()->assertDontSee(route('admin.inspection-rules'), false);
    }

    /** 25-11-2026: the Excel and PDF hold the period picked on screen and name it (title, Summary, file name). */
    public function test_downloads_hold_and_name_the_selected_period(): void
    {
        [$s1, $s2] = $this->schools();
        $o = $this->officer(UserLevel::Cluster, $this->north);
        $this->visit($s1, $o, '2026-11-10');
        $this->visit($s2, $o, '2026-11-03');
        $admin = $this->admin();
        $svc = app(CoverageReportService::class);
        $summary = function (array $q) use ($svc, $admin) {
            $rows = $svc->export($admin, $this->filters($admin, $q))->sheets()[0]->array();

            return array_column($rows, 1, 0);
        };

        $daily = $summary(['type' => 'daily', 'ref' => '2026-11-10']);
        $this->assertStringStartsWith('Daily · ', $daily['Report period']);
        $this->assertStringContainsString('10-11-2026 to 10-11-2026', $daily['Report period']);
        $this->assertSame(1, $daily['Schools inspected'], 'only the inspection of that day');

        $monthly = $summary(['type' => 'monthly', 'ref' => '2026-11-10']);
        $this->assertStringStartsWith('Monthly · ', $monthly['Report period']);
        $this->assertStringContainsString('01-11-2026 to 30-11-2026', $monthly['Report period']);
        $this->assertSame(2, $monthly['Schools inspected']);
        $sheets = collect($svc->export($admin, $this->filters($admin, ['type' => 'monthly', 'ref' => '2026-11-10']))->sheets());
        $this->assertSame(CoverageReportService::AREA_HEADS, $sheets[1]->headings());
        $this->assertSame(['Sl.', 'Area', 'Parent', 'Total schools', 'Schools inspected', 'Not inspected', 'Coverage %', 'Band', 'Last inspection'], CoverageReportService::AREA_HEADS);
        $this->assertSame(['Sl.', 'UDISE', 'School', 'Inspection Status', 'Visits this week', 'Visits this month', 'Visits this year', 'Last Visit Date', 'Last visited by'], CoverageReportService::CLUSTER_SCHOOL_HEADS);
        $this->assertSame(['UDISE', 'School', 'Cluster', 'Block', 'District', 'Inspection Status', 'Last Visit Date'], $sheets->last()->headings());
        // 04-12-2026 (user request): inspected and not inspected schools in the same list
        $list = collect($sheets->last()->array())->keyBy(1);
        $this->assertSame(['Inspected', '10-11-2026'], array_slice($list[$s1->name], 5));
        $this->assertSame(['Not inspected', '—'], array_slice($list[$this->schools()[2]->name], 5));

        $xlsx = $this->actingAs($admin)->get(route('reports.coverage.export', ['type' => 'daily', 'ref' => '2026-11-10']))->assertOk();
        $this->assertStringContainsString('coverage-daily-district-wise-2026-11-10-to-2026-11-10.xlsx', $xlsx->headers->get('content-disposition'));
        $this->assertSame('daily', AuditLog::where('action', 'coverage_report_exported')->latest('id')->first()->meta['type']);
        $pdf = $this->get(route('reports.coverage.export-pdf', ['type' => 'monthly', 'ref' => '2026-11-10']))->assertOk();
        $this->assertStringContainsString('coverage-monthly-district-wise-2026-11-01-to-2026-11-30.pdf', $pdf->headers->get('content-disposition'));
    }

    /** 04-12-2026 (user request): a Cluster officer's school list: Inspection Status in the period + the last visit ever. */
    public function test_cluster_school_list_shows_status_and_last_visit_date(): void
    {
        [$s1, $s2, $s3] = $this->schools();
        $o = $this->officer(UserLevel::Cluster, $this->north);
        $this->visit($s1, $o, '2026-11-10');               // in the period
        $this->visit($s2, $o, '2026-09-15');               // only before the period
        $this->visit($s3, $o, '2026-12-02');               // after the period's end: not a "last visit" of November
        $svc = app(CoverageReportService::class);
        $f = $this->filters($o, ['type' => 'monthly', 'ref' => '2026-11-10']);

        $sheet = collect($svc->export($o, $f)->sheets())[1];
        $this->assertSame(CoverageReportService::CLUSTER_SCHOOL_HEADS, $sheet->headings());
        $rows = collect($sheet->array())->keyBy(2);
        // today is Fri 20-11-2026: week from Mon 16-11, month from 01-11, year from 01-01; the December visit is in the future
        $this->assertSame(['Inspected', 0, 1, 1, '10-11-2026', $o->name], array_slice($rows[$s1->name], 3));
        $this->assertSame(['Not inspected', 0, 0, 1, '15-09-2026', $o->name], array_slice($rows[$s2->name], 3));
        $this->assertSame(['Not inspected', 0, 0, 0, '—', '—'], array_slice($rows[$s3->name], 3));

        $pdf = collect($svc->pdfSections($o, $f))->last();
        $this->assertSame(CoverageReportService::CLUSTER_SCHOOL_HEADS, $pdf['headings']);
        $this->assertSame('15-09-2026', collect($pdf['rows'])->keyBy(2)[$s2->name][7]);
    }

    /** 04-12-2026 (user request): visits per school this week, this month and this year, as of today, whatever the period. */
    public function test_cluster_school_list_counts_visits_this_week_month_year(): void
    {
        [$s1, $s2, $s3] = $this->schools();
        $o = $this->officer(UserLevel::Cluster, $this->north);
        $other = $this->officer(UserLevel::Block, $this->north);
        foreach (['2026-11-20', '2026-11-17', '2026-11-05', '2026-03-02', '2025-12-30'] as $d) {
            $this->visit($s1, $o, $d);                         // today, this week, this month, this year, last year
        }
        $this->visit($s2, $o, '2026-11-18', 'draft');          // a draft never counts
        $this->visit($s2, $other, '2026-11-19');                // a Block officer's visit: hidden from the Cluster officer
        $svc = app(CoverageReportService::class);

        // the period picked (October) does not change the counts
        $rows = collect($svc->export($o, $this->filters($o, ['type' => 'monthly', 'ref' => '2026-10-10']))->sheets()[1]->array())->keyBy(2);
        $this->assertSame([2, 3, 4], array_slice($rows[$s1->name], 4, 3));
        $this->assertSame([0, 0, 0], array_slice($rows[$s2->name], 4, 3));
        $this->assertSame([0, 0, 0], array_slice($rows[$s3->name], 4, 3));

        // the Block officer sees their own visit
        $f = $this->filters($other, ['cluster_id' => $this->north->id]);
        $this->assertSame([1, 1, 1], array_slice(collect($svc->export($other, $f)->sheets()[1]->array())->keyBy(2)[$s2->name], 4, 3));

        $this->actingAs($o)->get(route('reports.coverage'))->assertOk()
            ->assertSeeInOrder(['Visits this week', 'Visits this month', 'Visits this year', 'Last inspection'])
            ->assertSee('week from Mon 16 Nov, month of Nov 2026, year 2026');
    }

    public function test_excel_export_and_permissions(): void
    {
        $o = $this->officer(UserLevel::Cluster, $this->north);
        $this->visit($this->schools()[0], $o, '2026-11-03');
        $admin = $this->admin();
        $xlsx = $this->actingAs($admin)->get(route('reports.coverage.export'))->assertOk();
        $this->assertStringContainsString('spreadsheetml', $xlsx->headers->get('content-type'));
        $this->assertSame(1, AuditLog::where('action', 'coverage_report_exported')->count());

        $role = \App\Models\Role::where('slug', 'cluster')->first();
        $role->permissions()->detach(\App\Models\Permission::where('slug', \App\Models\Permission::EXPORT_EXCEL)->value('id'));
        app()->forgetInstance(\App\Services\PermissionService::class);
        $this->actingAs($o->fresh())->get(route('reports.coverage.export'))->assertForbidden();
        $role->permissions()->detach(\App\Models\Permission::where('slug', \App\Models\Permission::VIEW_REPORTS)->value('id'));
        app()->forgetInstance(\App\Services\PermissionService::class);
        $this->actingAs($o->fresh())->get(route('reports.coverage'))->assertForbidden();
    }
}
