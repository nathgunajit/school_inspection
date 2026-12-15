<?php

namespace Tests\Feature;

use App\Enums\UserLevel;
use App\Models\Cluster;
use App\Models\Inspection;
use App\Models\School;
use App\Services\CoverageReportService;
use App\Services\DashboardCharts;
use App\Services\DashboardComparison;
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

    /** 14-12-2026 (round 27): the dashboard is DashboardComparison now: cached, and a submit or a completed call shows at once. */
    public function test_comparison_is_cached_and_a_submit_shows_at_once(): void
    {
        $admin = $this->admin();
        $this->actingAs($admin);
        $cmp = fn () => app(DashboardComparison::class)->for($admin, 'month');

        $first = $cmp();
        DB::flushQueryLog();
        DB::enableQueryLog();
        $again = $cmp();
        $queries = count(DB::getQueryLog());
        DB::disableQueryLog();
        $this->assertSame($first['current']['inspected'], $again['current']['inspected']);
        $this->assertLessThanOrEqual(2, $queries, 'the cached comparison only reads the video-call stamp');

        // a submitted inspection bumps the dashboard version: the figures change at once
        $cluster = Cluster::orderBy('id')->first();
        $crcc = $this->officer(UserLevel::Cluster, $cluster);
        $this->submitted(School::where('cluster_id', $cluster->id)->orderBy('id')->first(), $crcc, today()->toDateString());
        $this->assertSame($first['current']['inspected'] + 1, $cmp()['current']['inspected']);

        // a completed video call changes the stamp: shown at once too
        \App\Models\VskCall::create(['vsk_user_id' => $admin->id, 'crcc_user_id' => $crcc->id, 'scheduled_at' => now(), 'room' => \App\Models\VskCall::newRoom(),
            'platform' => 'jitsi', 'status' => \App\Models\VskCall::COMPLETED, 'created_by' => $admin->id]);
        $this->assertSame($first['current']['calls'] + 1, $cmp()['current']['calls']);

        // another view (a district) is its own entry
        [$viewer] = DashboardCharts::areaViewer($admin, $cluster->block->district_id, null);
        $this->assertLessThanOrEqual($first['schools'], app(DashboardComparison::class)->for($viewer, 'month')['schools']);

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
        $f = $cov->defaultFilters($admin); // 14-12-2026 (round 27): DashboardCharts::coverageFilters() removed
        $c = $cov->areas($admin, $f, 'cluster')->first();
        $this->assertNotSame('', $c['block']);
        $this->assertSame(trim($c['block'].' · '.$c['district'], ' ·'), $c['parent']);
    }
}
