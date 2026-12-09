<?php

namespace Tests\Feature;

use App\Enums\UserLevel;
use App\Models\Cluster;
use App\Models\Inspection;
use App\Models\School;
use App\Services\CoverageReportService;
use App\Services\DashboardCharts;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

/**
 * 09-12-2026 performance (user request "website slow"): the dashboard charts are cached per viewer under the dashboard
 * version (an inspection / school / rating change shows at once); the coverage roll-up gives the same rows and order
 * with plain arrays and one-comparator sorts.
 */
class DashboardPerformanceTest extends TestCase
{
    private function submitted(School $s, $officer, string $date): Inspection
    {
        return Inspection::create([
            'officer_id' => $officer->id, 'school_id' => $s->id, 'inspection_date' => $date, 'started_at' => $date.' 09:00:00',
            'submitted_at' => $date.' 11:00:00', 'district_id' => $s->district_id, 'block_id' => $s->block_id, 'cluster_id' => $s->cluster_id,
            'state_code' => '18', 'district_code' => 'D', 'block_code' => 'B', 'cluster_code' => 'C', 'status' => 'submitted', 'questionnaire_version' => 2,
        ]);
    }

    public function test_charts_are_cached_and_a_submit_shows_at_once(): void
    {
        $admin = $this->admin();
        $this->actingAs($admin);
        $charts = fn () => app(DashboardCharts::class)->for($admin, ['level' => DashboardCharts::defaultTop($admin)], DashboardCharts::adminPeriod());

        $first = $charts();
        DB::flushQueryLog();
        DB::enableQueryLog();
        $again = $charts();
        $queries = count(DB::getQueryLog());
        DB::disableQueryLog();
        $this->assertSame($first['kpis'], $again['kpis']);
        $this->assertLessThanOrEqual(5, $queries, 'the cached charts only read the live officer counts');

        // a submitted inspection bumps the dashboard version: the figures change at once
        $cluster = Cluster::orderBy('id')->first();
        $this->submitted(School::where('cluster_id', $cluster->id)->orderBy('id')->first(), $this->officer(UserLevel::Cluster, $cluster), today()->toDateString());
        $this->assertSame($first['kpis']['inspected'] + 1, $charts()['kpis']['inspected']);
        $this->assertSame($first['kpis']['today'] + 1, $charts()['kpis']['today']);

        // another view (a district) is its own entry
        [$viewer, $viewQuery] = DashboardCharts::areaViewer($admin, $cluster->block->district_id, null);
        $district = app(DashboardCharts::class)->withViewQuery($viewQuery)->for($viewer, ['level' => DashboardCharts::defaultTop($viewer)], DashboardCharts::adminPeriod());
        $this->assertLessThanOrEqual($first['kpis']['schools'], $district['kpis']['schools']);
        $this->assertStringContainsString('view_district='.$cluster->block->district_id, json_encode($district['drill']));

        // the dashboard page itself
        $this->get(route('dashboard'))->assertOk();
    }

    public function test_coverage_rows_keep_their_order(): void
    {
        $cov = app(CoverageReportService::class);
        $row = fn ($name, $schools, $inspected) => ['name' => $name, 'schools' => $schools, 'inspected' => $inspected,
            'due' => max(0, $schools - $inspected), 'pct' => $schools ? round($inspected / $schools * 100, 1) : null];
        $rows = collect([$row('B', 10, 5), $row('A', 10, 5), $row('C', 0, 0), $row('D', 4, 4), $row('E', 20, 10), $row('F', 2, 0)]);

        // Coverage % high first (no schools last), then more inspected, then name
        $this->assertSame(['D', 'E', 'A', 'B', 'F', 'C'], $cov->sortRows($rows, 'pct')->pluck('name')->all());
        $this->assertSame(['E', 'A', 'B', 'D', 'F', 'C'], $cov->sortRows($rows, 'inspected')->pluck('name')->all());
        $this->assertSame(['E', 'A', 'B', 'D', 'F', 'C'], $cov->sortRows($rows, 'schools')->pluck('name')->all());
        $this->assertSame(['E', 'A', 'B', 'F', 'C', 'D'], $cov->sortRows($rows, 'due')->pluck('name')->all());
        $this->assertSame(['A', 'B', 'C', 'D', 'E', 'F'], $cov->sortRows($rows->shuffle(), 'name')->pluck('name')->all());

        // a changed band config is picked up (the sorted bands are kept per process)
        $this->assertSame('Critical', CoverageReportService::band(1.0)['label']);
        config(['inspection.coverage.bands' => [0 => ['Low', 'danger'], 50 => ['High', 'success']]]);
        $this->assertSame(['High', 'Low'], [CoverageReportService::band(60.0)['label'], CoverageReportService::band(10.0)['label']]);

        // cluster rows carry the block / district labels
        $admin = $this->admin();
        $f = app(DashboardCharts::class)->coverageFilters($admin, DashboardCharts::adminPeriod());
        $c = $cov->areas($admin, $f, 'cluster')->first();
        $this->assertNotSame('', $c['block']);
        $this->assertSame(trim($c['block'].' · '.$c['district'], ' ·'), $c['parent']);
    }
}
