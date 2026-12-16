<?php

namespace App\Http\Controllers;

use App\Services\DashboardCharts;
use App\Services\DashboardComparison;
use Illuminate\Http\Request;

/**
 * 15-12-2026 (round 49, user request "click cluster, block and district: display the list and the inspection and video
 * call report"): the dashboard's area popups. area() = one district / block / cluster (figures, donuts, the areas under
 * it or a cluster's schools, links to the Coverage and Video call reports); areas() = every district / block / cluster of
 * the viewer's area (a top total), searchable, 50 a page. Only the popup body is returned (area-modal.js). The viewer is
 * the dashboard's: the State Admin's area view stand-in (view_district / view_block / view_cluster) or the user; IDs are
 * checked against that area (DashboardComparison::areaDetail()).
 */
class DashboardAreaController extends Controller
{
    public const LEVELS = ['districts' => 'district', 'blocks' => 'block', 'clusters' => 'cluster'];

    public function area(Request $request, DashboardComparison $cmp)
    {
        $data = $request->validate([
            'kind' => ['required', 'in:district,block,cluster'],
            'id' => ['required', 'integer', 'min:1'],
        ]);
        [$viewer, $vq] = $this->viewer($request);
        $d = $cmp->areaDetail($viewer, (string) $request->query('view'), $data['kind'], (int) $data['id']);
        abort_unless($d, 404);

        return view('dashboard.partials.area-popup', ['d' => $d, 'vq' => $vq + ($d['view'] !== 'month' ? ['view' => $d['view']] : [])]);
    }

    public function areas(Request $request, DashboardComparison $cmp)
    {
        $data = $request->validate([
            'level' => ['required', 'in:'.implode(',', array_keys(self::LEVELS))],
            'q' => ['nullable', 'string', 'max:60'],
            'page' => ['nullable', 'integer', 'min:1'],
        ]);
        [$viewer, $vq] = $this->viewer($request);
        $list = $cmp->areaList($viewer, (string) $request->query('view'), self::LEVELS[$data['level']], $data['q'] ?? null,
            (int) ($data['page'] ?? 1), route('dashboard.areas'));
        $keep = $vq + ($list['view'] !== 'month' ? ['view' => $list['view']] : []);
        $list['rows']->appends($keep + ['level' => $data['level']] + ($list['q'] !== '' ? ['q' => $list['q']] : []));

        return view('dashboard.partials.area-list', ['l' => $list, 'level' => $data['level'], 'vq' => $keep]);
    }

    /**
     * 16-12-2026 (round 53, user request "Number of schools visited by CRCCs per day: Ajax without refresh / URL"): the
     * CRCC visits card of one day, swapped in place by dash-visits.js; the page URL does not change. The day is checked
     * by DashboardComparison::day() (today .. a year back).
     */
    public function visits(Request $request, DashboardComparison $cmp)
    {
        $request->validate(['day' => ['nullable', 'date_format:Y-m-d'], 'view' => ['nullable', 'string', 'max:10']]);
        [$viewer, $vq] = $this->viewer($request);
        $view = DashboardComparison::view($request->query('view'));

        return view('dashboard.partials.crcc-visits', [
            'cp' => ['view' => $view, 'visits' => $cmp->visits($viewer, DashboardComparison::day($request->query('day')))],
            'vq' => $vq,
        ]);
    }

    /**
     * 16-12-2026 (round 54, user request "use lazy loading"): one lower card of the graph dashboard, fetched by
     * lazy-parts.js when it scrolls near: donuts, visits (?day=) or areas. Same viewer rules as the popups.
     */
    public function part(Request $request, DashboardComparison $cmp)
    {
        $data = $request->validate([
            'part' => ['required', 'in:'.implode(',', DashboardComparison::PARTS)],
            'day' => ['nullable', 'date_format:Y-m-d'],
            'view' => ['nullable', 'string', 'max:10'],
        ]);
        [$viewer, $vq] = $this->viewer($request);
        $cp = $cmp->part($viewer, (string) $request->query('view'), $data['part'], DashboardComparison::day($data['day'] ?? null));

        return view('dashboard.partials.lazy-part', ['cp' => $cp, 'vq' => $vq, 'part' => $data['part']]);
    }

    /** [viewer, the area view query to keep in links]; 403 for anyone without the graph dashboard. */
    private function viewer(Request $request): array
    {
        $user = $request->user();
        $areaView = DashboardCharts::areaViewer($user, $request->integer('view_district') ?: null,
            $request->integer('view_block') ?: null, $request->integer('view_cluster') ?: null);
        abort_unless($areaView || DashboardCharts::allowed($user), 403);

        return [$areaView[0] ?? $user, $areaView[1] ?? []];
    }
}
