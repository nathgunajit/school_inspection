<?php

namespace App\Http\Controllers;

use App\Exports\ArrayExport;
use App\Services\AuditLogger;
use App\Services\DashboardCharts;
use App\Support\MasterPdf;
use Illuminate\Http\Request;
use Illuminate\Support\Str;
use Maatwebsite\Excel\Facades\Excel;

/**
 * 03-12-2026: the Top 10 drill-down report of the State Admin dashboard at one level (districts, blocks or clusters),
 * filtered by District / Block, returned as HTML for the dashboard's AJAX swap (resources/js/dashboard-top.js), so the
 * page is not reloaded. State Admin only; the filter values are checked against the areas in view (DashboardCharts).
 */
class DashboardTopController extends Controller
{
    public function __invoke(Request $request, string $kind, DashboardCharts $charts)
    {
        abort_unless(DashboardCharts::allowed($request->user()), 403); // 04-12-2026: also the District Programmer / Block MIS
        $filter = ['district_id' => $request->integer('district_id') ?: null, 'block_id' => $request->integer('block_id') ?: null];
        [$p, $f] = $this->period($request, $charts);

        // 04-12-2026: the area-wise bars card (districts › blocks › clusters inside the viewer's area)
        if ($kind === 'areas') {
            // 05-12-2026: the State Admin's District / Block view drills as that area's District Programmer / Block MIS
            // 05-12-2026 (later): in the chosen Year / month, like the dashboard
            if ($view = DashboardCharts::areaViewer($request->user(), $request->integer('view_district') ?: null, $request->integer('view_block') ?: null, $request->integer('view_cluster') ?: null)) {
                $charts->withPeriodQuery($p['query'] + $view[1]);

                return view('dashboard.partials.area-card', ['a' => $charts->areaCard($view[0], $filter, $charts->coverageFilters($view[0], $p)) + ['summary' => false, 'sortable' => DashboardCharts::childLevel($view[0]) === 'cluster'], 'month' => $p['label']]);
            }

            return view('dashboard.partials.area-card', ['a' => $charts->areaCard($request->user(), $filter, $f) + ['summary' => false, 'sortable' => DashboardCharts::childLevel($request->user()) === 'cluster'], 'month' => $p['label']]);
        }
        abort_unless(isset(DashboardCharts::TOP_KINDS[$kind]), 404);

        $drill = $charts->drill($request->user(), $kind, $filter, $f);

        return view('dashboard.partials.top-card', ['t' => $drill, 'month' => $p['label']]);
    }

    /**
     * 04-12-2026 (later): the Year / month (?year=&month=, see DashboardCharts::adminPeriod()) and its Coverage filters.
     */
    private function period(Request $request, DashboardCharts $charts): array
    {
        // 05-12-2026 (later): the District Programmer / Block MIS have the Year / month too
        $p = DashboardCharts::adminPeriod($request->integer('year') ?: null, $request->query('month') === 'all' ? 'all' : ($request->integer('month') ?: null));
        $charts->withPeriodQuery($p['query']);

        return [$p, $charts->coverageFilters($request->user(), $p)];
    }

    /**
     * 04-12-2026 (fix, "Top 10 clusters / blocks / districts Excel and PDF download not working"): the Top 10 as on the
     * card (level, District / Block filter), as Excel or PDF. The card's Excel used to download the whole Coverage Report
     * with every school of the state (44,000 rows, two and a half minutes), so it looked broken, and there was no PDF.
     */
    public function export(Request $request, string $kind, string $format, DashboardCharts $charts)
    {
        $user = $request->user();
        abort_unless(DashboardCharts::allowed($user), 403);
        $filter = ['district_id' => $request->integer('district_id') ?: null, 'block_id' => $request->integer('block_id') ?: null];
        [$p, $f] = $this->period($request, $charts);
        $t = $charts->drill($user, $kind, $filter, $f);
        $name = ['districts' => 'District', 'blocks' => 'Block', 'clusters' => 'Cluster'][$kind];
        $month = $p['title'];

        $headings = array_merge(['Rank', $name], match ($kind) {
            'clusters' => ['Block', 'District'],
            'blocks' => ['District'],
            default => [],
        }, ['Coverage %', 'Schools inspected', 'Total schools', 'Not inspected', 'Band']);
        $rows = array_map(fn ($r, $i) => array_merge([$i + 1, $r['name']], match ($kind) {
            'clusters' => [$r['block'] ?: '—', $r['district'] ?: '—'],
            'blocks' => [$r['district'] ?: '—'],
            default => [],
        }, [$r['pct'] === null ? '—' : round($r['pct'], 1), $r['inspected'], $r['schools'], max(0, $r['schools'] - $r['inspected']), $r['band']]), $t['top'], array_keys($t['top']));

        $area = $t['filter']['label'] ?? 'All '.$t['top_kind']; // 05-12-2026 (later): All blocks / All clusters below the state
        $file = 'top-10-'.Str::slug($t['level']).'-'.Str::slug($area).'-'.($p['month'] ? $p['from']->format('Y-m') : $p['year']).'.'.($format === 'pdf' ? 'pdf' : 'xlsx');
        AuditLogger::log('dashboard_top_exported', null, ['format' => $format, 'level' => $kind, 'district_id' => $t['filter']['district_id'], 'block_id' => $t['filter']['block_id']]);

        if ($format === 'pdf') {
            return MasterPdf::download('Top 10 '.strtolower($name).'s · highest coverage', $headings, $rows,
                ['Area: '.$area, 'Period: '.$month, 'Downloaded by: '.$user->name], $file);
        }

        return Excel::download(new ArrayExport($headings, $rows), $file);
    }
}
