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

/** Inspection Coverage Report: configurable period, Visit Coverage (verified visit) vs Inspection Coverage (cycle). */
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
            ->assertSee('How this report is counted:')
            ->assertSeeInOrder(['It shows', 'this month (01 Nov 2026 – 30 Nov 2026)', 'counts the visits made then', 'submitted in the same period', 'within', '500 m']);

        $past = $this->get(route('reports.coverage', ['type' => 'monthly', 'ref' => '2026-10-05']))->assertOk();
        $past->assertSee('01 Oct 2026 – 31 Oct 2026')->assertDontSee('this month (');
        $this->assertStringContainsString('October', app(\App\Services\CoverageReportService::class)->howCounted(['type' => 'monthly', 'ref' => '2026-10-05', 'from' => null, 'to' => null, 'district_id' => null])['period_name']);

        // the downloads' Summary carries the same sentence; the District Ranking page shows the line too
        $text = app(\App\Services\CoverageReportService::class)->howCountedText(['type' => null, 'ref' => null, 'from' => null, 'to' => null, 'district_id' => null]);
        $this->assertSame('It shows this month (01 Nov 2026 – 30 Nov 2026) and counts the visits made then. A school counts as inspected when an inspection is submitted in the same period. A visit counts when the officer is within 500 m of the school.', $text);
        $svc = app(\App\Services\CoverageReportService::class);
        $admin = $this->admin();
        $this->assertSame(['How it is counted', $text, 'The rules behind every figure below.'], $svc->pdfSections($admin, $svc->filters(new \Illuminate\Http\Request, $admin))[0]['rows'][0]);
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

    public function test_visit_coverage_counts_unique_verified_visits_and_inspection_coverage_uses_the_period(): void
    {
        [$s1, $s2, $s3] = $this->schools();
        $o = $this->officer(UserLevel::Cluster, $this->north);
        $o2 = $this->officer(UserLevel::Block, $this->north);

        $this->visit($s1, $o, '2026-11-03');
        $this->visit($s1, $o2, '2026-11-12');                                  // repeat visit, same school
        $far = $this->visit($s2, $o, '2026-11-05', 'draft', [(float) $s2->latitude + 1, (float) $s2->longitude]); // 100+ km away: unverified
        $this->visit($s3, $o, '2026-11-06', 'cancelled');                       // cancelled: ignored
        $this->visit($s3, $o2, '2026-10-15');                                  // before the month: neither a visit nor an inspection this month (03-12-2026: no cycle)

        $admin = $this->admin();
        $q = ['cluster_id' => $this->north->id];
        $s = $this->summary($admin, $q);
        $this->assertSame(3, $s['schools']);
        $this->assertSame(1, $s['visited']);
        $this->assertSame(2, $s['visits']);
        $this->assertSame(1, $s['repeat']);
        $this->assertSame(1, $s['unverified']);
        $this->assertSame(2, $s['not_visited']);
        $this->assertSame(33.3, $s['visit_pct']);
        $this->assertSame(1, $s['inspected']);          // s1 (Nov); s3 was submitted in October, outside the month
        $this->assertSame(33.3, $s['insp_pct']);
        $this->assertSame(2, $s['officers']);

        // a geo-tagged photo near the school verifies the far visit
        DB::table('inspection_evidence')->insert(['inspection_id' => $far->id, 'evidence_uid' => (string) \Illuminate\Support\Str::uuid(), 'kind' => 'photo',
            'storage_path' => 'x.jpg', 'original_name' => 'x.jpg', 'mime' => 'image/jpeg', 'size_bytes' => 1, 'sha256' => str_repeat('a', 64),
            'latitude' => $s2->latitude, 'longitude' => $s2->longitude, 'status' => 'uploaded', 'uploaded_by' => $o->id, 'created_at' => now(), 'updated_at' => now()]);
        $s = $this->summary($admin, $q);
        $this->assertSame(2, $s['visited']);
        $this->assertSame(0, $s['unverified']);
        $this->assertSame(1, $s['inspected'], 'a draft is a visit but not a formal inspection');
        // the quarter holds the October one too: Quarterly in the header changes the inspection figures
        $this->assertSame(2, $this->summary($admin, $q + ['type' => 'quarterly'])['inspected']);

        // a school without GPS in the master: any captured location verifies
        $this->visit($s3, $o, '2026-11-18', 'submitted', [10.0, 10.0]);
        $this->assertSame(3, $this->summary($admin, $q)['visited']);
        $this->assertSame(100.0, $this->summary($admin, $q)['visit_pct']);

        // no location at all: unverified
        $s1->update(['latitude' => null, 'longitude' => null]);
        $this->visit($s1, $o, '2026-11-19', 'submitted', [null, null]);
        $this->assertSame(1, $this->summary($admin, $q)['unverified']);
    }

    public function test_radius_setting_changes_verification(): void
    {
        [$s1] = $this->schools();
        $o = $this->officer(UserLevel::Cluster, $this->north);
        $this->visit($s1, $o, '2026-11-03', 'submitted', [(float) $s1->latitude + 0.009, (float) $s1->longitude]); // ~1 km
        $admin = $this->admin();
        $this->assertSame(0, $this->summary($admin, ['cluster_id' => $this->north->id])['visited']);
        CoverageSetting::state()->update(['verify_radius_m' => 1500]);
        $this->assertSame(1, $this->summary($admin, ['cluster_id' => $this->north->id])['visited']);
    }

    /** 28-11-2026: State Admin "Any distance" (stored radius 0): every not-cancelled visit counts, even far or without a location. */
    public function test_any_distance_counts_every_visit(): void
    {
        [$s1, $s2] = $this->schools();
        $o = $this->officer(UserLevel::Cluster, $this->north);
        $this->visit($s1, $o, '2026-11-03', 'draft', [(float) $s1->latitude + 1, (float) $s1->longitude]); // 100+ km away
        $this->visit($s2, $o, '2026-11-04', 'submitted', [null, null]);                                     // no location
        $admin = $this->admin();
        $q = ['cluster_id' => $this->north->id];
        $this->assertSame(0, $this->summary($admin, $q)['visited']);

        $this->actingAs($admin)->put(route('reports.coverage.settings.update'), ['scope' => 'state', 'period_type' => 'monthly', 'inspection_cycle' => 'quarterly', 'verify_any' => '1', 'verify_radius_m' => ''])
            ->assertRedirect()->assertSessionHas('success', fn ($m) => str_contains($m, 'any distance'));
        $this->assertSame(0, CoverageSetting::state()->verify_radius_m);
        $s = $this->summary($admin, $q);
        $this->assertSame([2, 0], [$s['visited'], $s['unverified']]);

        $svc = app(CoverageReportService::class);
        $this->assertTrue($svc->anyDistance());
        $this->assertStringEndsWith('A visit counts at any distance from the school, wherever the officer was.', $svc->howCountedText(['type' => null, 'ref' => null, 'from' => null, 'to' => null, 'district_id' => null]));
        $this->get(route('reports.coverage'))->assertOk()->assertSee('any distance');
        $this->get(route('reports.coverage.settings'))->assertOk()->assertSee('name="verify_any" value="1" id="verify-any" data-cov-any checked', false);

        // switched off again: a number is saved; off without a number goes back to the default
        $this->put(route('reports.coverage.settings.update'), ['scope' => 'state', 'period_type' => 'monthly', 'inspection_cycle' => 'quarterly', 'verify_any' => '0', 'verify_radius_m' => 700])->assertRedirect();
        $this->assertSame(700, CoverageSetting::state()->verify_radius_m);
        CoverageSetting::state()->update(['verify_radius_m' => 0]);
        $this->put(route('reports.coverage.settings.update'), ['scope' => 'state', 'period_type' => 'monthly', 'inspection_cycle' => 'quarterly', 'verify_any' => '0'])->assertRedirect();
        $this->assertSame(500, CoverageSetting::state()->verify_radius_m);

        // a District Programmer cannot set it (district rows have no radius)
        $this->actingAs($this->districtProgrammer())->put(route('reports.coverage.settings.update'), ['scope' => 'state', 'period_type' => 'monthly', 'inspection_cycle' => 'quarterly', 'verify_any' => '1'])->assertForbidden();
    }

    public function test_area_rows_list_every_area_sorted_by_unique_visits(): void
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
        $this->assertSame(['cluster'], $svc->levels($admin, $f));
        $rows = $svc->areas($admin, $f, 'cluster');
        $this->assertSame([$other->id, $this->north->id], $rows->pluck('id')->all());
        $this->assertSame([3, 1], $rows->pluck('visited')->all());

        $districts = $svc->areas($admin, $this->filters($admin), 'district');
        $this->assertCount(2, $districts, 'districts without visits are listed too');
        $this->assertSame(0, $districts->last()['visited']);

        $byName = $svc->areas($admin, $this->filters($admin, ['block_id' => $this->north->block_id, 'sort' => 'name']), 'cluster');
        $this->assertSame($byName->pluck('name')->sort()->values()->all(), $byName->pluck('name')->all());
    }

    public function test_page_and_school_list_scoped_to_the_officer(): void
    {
        [$s1] = $this->schools();
        $o = $this->officer(UserLevel::Cluster, $this->north);
        $this->visit($s1, $o, '2026-11-03');

        // cluster officer: own cluster and its schools, not visited first
        $res = $this->actingAs($o)->get(route('reports.coverage'))->assertOk()
            ->assertSee('Inspection Coverage Report')->assertSee('November 2026')->assertSee('Visit coverage')->assertSee('Inspection coverage');
        $this->assertSame([], $res->viewData('levels'));
        $schools = $res->viewData('schools');
        $this->assertCount(3, $schools);
        $this->assertSame(0, $schools->first()['verified']);
        $this->assertSame($s1->id, $schools->last()['school']->id);

        // a district officer cannot look into another district
        $district = $this->officer(UserLevel::District, $this->north);
        $foreign = $this->otherCluster($this->north);
        $res = $this->actingAs($district)->get(route('reports.coverage', ['district_id' => $foreign->block->district_id]))->assertOk();
        $this->assertSame($this->north->block->district_id, $res->viewData('filters')['district_id']);
        $this->assertSame(['block', 'cluster'], $res->viewData('levels'));
        $this->assertSame(1, $res->viewData('summary')['visited']);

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
            ->assertSee('What this report shows')->assertSee('Schools in this area')->assertSee('Questions about this report')
            ->assertSee('Good 75 % and above · Moderate 50–74 % · Low 25–49 % · Critical below 25 %');
        $say = $res->viewData('explain');
        $this->assertStringStartsWith('1 of 3 schools (33.3 %)', $say['visit']);
        $this->assertStringContainsString('November 2026', $say['visit']);
        $this->assertStringContainsString('(01 Nov to 30 Nov 2026)', $say['visit']);
        $this->assertStringContainsString('2 schools had no visit.', $say['visit']);
        $this->assertStringContainsString('1 of 3 schools (33.3 %) has a submitted inspection in November 2026 (01 Nov to 30 Nov 2026). 2 schools still need one.', $say['inspection']);
        $res->assertSee($say['visit']);

        // downloads carry the same sentences in a "What it means" column
        $rows = app(CoverageReportService::class)->export($o, $this->filters($o))->sheets()[0];
        $this->assertSame(CoverageReportService::SUMMARY_HEADS, $rows->headings());
        $byItem = collect($rows->array())->keyBy(0);
        $this->assertSame($say['visit'], $byItem['Visit Coverage'][2]);
        $this->assertSame($say['inspection'], $byItem['Inspection Coverage'][2]);
        $pdf = app(CoverageReportService::class)->pdfSections($o, $this->filters($o));
        $this->assertSame(CoverageReportService::SUMMARY_HEADS, $pdf[0]['headings']);

        // settings (03-12-2026: the visit distance only) and a plain success message
        $admin = $this->admin();
        $this->actingAs($admin)->get(route('reports.coverage.settings'))->assertOk()
            ->assertSee('Visit distance for coverage')->assertDontSee('Period and cycle: what is the difference?')->assertDontSee('name="period_type"', false);
        $this->actingAs($admin)->put(route('reports.coverage.settings.update'), ['verify_any' => '0', 'verify_radius_m' => 500])
            ->assertSessionHas('success', 'Coverage settings saved. A visit counts when the officer is within 500 m of the school.');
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
        $pair = fn (array $s) => [$s['visited'], $s['inspected']];
        $this->assertSame([1, 1], $pair($get(['type' => 'daily'])));
        $this->assertSame([2, 2], $pair($get(['type' => 'weekly'])));
        $this->assertSame([3, 3], $pair($get(['type' => 'monthly'])));
        $this->assertSame([3, 3], $pair($get(['type' => 'quarterly'])));
        $this->assertSame([1, 1], $pair($get(['type' => 'custom', 'from' => '2026-10-01', 'to' => '2026-10-31'])));
        $this->assertSame([0, 0], $pair($get(['type' => 'monthly', 'ref' => '2026-09-15'])));

        // the page: no "Inspection cycle" chip, the figures and dates follow the choice
        $daily = $this->actingAs($o)->get(route('reports.coverage', ['type' => 'daily']))->assertOk()->assertDontSee('Inspection cycle')->assertSee('submitted in the same period');
        $this->assertSame(1, $daily->viewData('summary')['inspected']);
        $custom = $this->get(route('reports.coverage', ['type' => 'custom', 'from' => '2026-10-01', 'to' => '2026-10-31']))->assertOk();
        $this->assertSame(['custom', 1], [$custom->viewData('period')->type, $custom->viewData('summary')['inspected']]);
        $this->assertStringContainsString('has a submitted inspection from 01 Oct 2026 to 31 Oct 2026', $custom->viewData('explain')['inspection']);
    }

    /** 03-12-2026: Coverage Settings hold only the visit distance (State Admin); period and cycle are fixed. */
    public function test_settings_hold_only_the_visit_distance(): void
    {
        $admin = $this->admin();
        $districtId = $this->north->block->district_id;

        // the State Admin: only the distance; posted period / cycle are ignored
        $this->actingAs($admin)->put(route('reports.coverage.settings.update'), ['scope' => 'state', 'period_type' => 'weekly', 'inspection_cycle' => 'yearly', 'verify_radius_m' => 300])->assertRedirect();
        $this->assertSame([300, 'monthly', 'quarterly'], [CoverageSetting::state()->verify_radius_m, CoverageSetting::state()->period_type, CoverageSetting::state()->inspection_cycle]);
        $this->assertSame(1, AuditLog::where('action', 'coverage_setting_updated')->count());
        $this->put(route('reports.coverage.settings.update'), ['verify_radius_m' => 10])->assertSessionHasErrors('verify_radius_m');

        // the report opens on this month; an old district row is not used
        CoverageSetting::create(['district_id' => $districtId, 'period_type' => 'weekly', 'inspection_cycle' => 'monthly', 'verify_radius_m' => 500]);
        $res = $this->get(route('reports.coverage', ['district_id' => $districtId]))->assertOk()->assertDontSee('Configured:');
        $this->assertSame(['monthly', '2026-11-01', '2026-11-30'], [$res->viewData('period')->type, $res->viewData('period')->fromDate(), $res->viewData('period')->toDate()]);

        // District Programmer, District officer with Manage users, Block officer: no access, no menu item
        $dp = $this->districtProgrammer();
        $this->actingAs($dp)->get(route('reports.coverage.settings'))->assertForbidden();
        $this->actingAs($dp)->put(route('reports.coverage.settings.update'), ['verify_radius_m' => 400])->assertForbidden();
        $this->actingAs($dp)->get(route('reports.coverage'))->assertOk()->assertDontSee(route('reports.coverage.settings'), false);
        $this->actingAs($this->officer(UserLevel::Block, $this->north))->get(route('reports.coverage.settings'))->assertForbidden();
        $this->assertSame(300, CoverageSetting::state()->fresh()->verify_radius_m);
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
        $this->assertSame('Daily', $daily['Report period type']);
        $this->assertStringContainsString('10-11-2026 to 10-11-2026', $daily['Coverage period']);
        $this->assertSame(1, $daily['Schools visited'], 'only the visit of that day');

        $monthly = $summary(['type' => 'monthly', 'ref' => '2026-11-10']);
        $this->assertSame('Monthly', $monthly['Report period type']);
        $this->assertStringContainsString('01-11-2026 to 30-11-2026', $monthly['Coverage period']);
        $this->assertSame(2, $monthly['Schools visited']);

        $xlsx = $this->actingAs($admin)->get(route('reports.coverage.export', ['type' => 'daily', 'ref' => '2026-11-10']))->assertOk();
        $this->assertStringContainsString('coverage-daily-district-wise-2026-11-10-to-2026-11-10.xlsx', $xlsx->headers->get('content-disposition'));
        $this->assertSame('daily', AuditLog::where('action', 'coverage_report_exported')->latest('id')->first()->meta['type']);
        $pdf = $this->get(route('reports.coverage.export-pdf', ['type' => 'monthly', 'ref' => '2026-11-10']))->assertOk();
        $this->assertStringContainsString('coverage-monthly-district-wise-2026-11-01-to-2026-11-30.pdf', $pdf->headers->get('content-disposition'));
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
