<?php

namespace App\Http\Controllers;

use App\Services\DashboardCharts;
use Illuminate\Http\Request;

/**
 * 03-12-2026: the Top 10 drill-down report of the State Admin dashboard at one level (districts, blocks or clusters),
 * filtered by District / Block, returned as HTML for the dashboard's AJAX swap (resources/js/dashboard-top.js), so the
 * page is not reloaded. State Admin only; the filter values are checked against the areas in view (DashboardCharts).
 */
class DashboardTopController extends Controller
{
    public function __invoke(Request $request, string $kind, DashboardCharts $charts)
    {
        abort_unless($request->user()->isStateAdmin(), 403);
        abort_unless(isset(DashboardCharts::TOP_KINDS[$kind]), 404);

        $drill = $charts->drill($request->user(), $kind, [
            'district_id' => $request->integer('district_id') ?: null,
            'block_id' => $request->integer('block_id') ?: null,
        ]);

        return view('dashboard.partials.top-card', ['t' => $drill, 'month' => today()->format('F Y')]);
    }
}
