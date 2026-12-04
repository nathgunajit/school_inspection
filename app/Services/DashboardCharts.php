<?php

namespace App\Services;

use App\Enums\InspectionStatus;
use App\Enums\UserLevel;
use App\Models\Block;
use App\Models\Cluster;
use App\Models\District;
use App\Models\User;
use Illuminate\Support\Carbon;

/**
 * 03-12-2026: the State Admin dashboard graphs, for this month (the 1st to today), over everything the viewer may see
 * (JurisdictionService / the Coverage Report rules):
 *  - coverage: districts by Coverage % (the Coverage Report's own figures, CoverageReportService::areas())
 *  - days: submitted inspections per day of the month
 *  - levels: submitted inspections by the officer's level (State, District, Block, Cluster)
 *  - bands: rated inspections by rating band (only when ratings are shown, config inspection.rating.display)
 * 03-12-2026 (later, redesign): also the state-wide KPI tiles (the officer tiles count the viewer's own inspections,
 * always 0 for the State Admin), coverage over the last 6 months, officers active by level, the top officers of the
 * month and the 'no internet' reports by district. A fixed number of queries; nothing per row.
 * 03-12-2026 (later, user request "remove the irrelevant reports"): coverage by district, inspections by level,
 * officers active by level and the clusters-by-band chart are gone; Top 10 clusters takes a District / Block filter.
 */
class DashboardCharts
{
    public const LEVELS = ['state' => 'State', 'district' => 'District', 'block' => 'Block', 'cluster' => 'Cluster'];

    /** 04-12-2026: the area-wise bars levels (the child level of the viewer, and the drill below it). */
    public const AREA_LEVELS = ['district' => 'Districts', 'block' => 'Blocks', 'cluster' => 'Clusters'];

    /** 04-12-2026: coverage % groups of the cluster chart (upper bound => label). */
    public const BUCKETS = [0 => '0%', 25 => '1–25%', 50 => '26–50%', 75 => '51–75%', 100 => '76–100%'];

    /** @var array<string, \Illuminate\Support\Collection> the Coverage Report rows per level, once per request */
    private array $rowsMemo = [];

    public function __construct(private JurisdictionService $j, private CoverageReportService $coverage) {}

    /**
     * 04-12-2026 (user request): who gets the graph dashboard: the State Admin, a District Programmer (their district)
     * and a Block MIS (their block); everything stays scoped by JurisdictionService.
     */
    public static function allowed(User $user): bool
    {
        return $user->isStateAdmin() || $user->isDistrictProgrammer() || $user->isBlockMis();
    }

    /** 04-12-2026: the level just below the viewer's area: the state → districts, a district → blocks, a block → clusters. */
    public static function childLevel(User $user): string
    {
        return match ($user->level) {
            UserLevel::District => 'block',
            UserLevel::Block, UserLevel::Cluster => 'cluster',
            default => 'district',
        };
    }

    /** 04-12-2026: the Top 10 drill opens on the viewer's child level. */
    public static function defaultTop(User $user): string
    {
        return ['district' => 'districts', 'block' => 'blocks', 'cluster' => 'clusters'][self::childLevel($user)];
    }

    /** The Coverage Report rows of a level with at least one school (memoised: the bars, the clusters and the Top 10 share them). */
    private function areaRows(User $user, array $f, string $level)
    {
        return $this->rowsMemo[$user->id.'|'.$level.'|'.md5(serialize($f))] ??= $this->coverage->areas($user, $f, $level)->filter(fn ($r) => $r['schools'] > 0)->values();
    }

    /** 04-12-2026 (later, user request): the Block MIS dashboard period filter (key => label). */
    public const PERIODS = ['day' => 'Today', 'week' => 'This week', 'month' => 'This month', '6m' => 'Last 6 months'];

    /**
     * 04-12-2026 (later): the period the Block MIS dashboard counts in (everyone else: this month). Today, this week
     * (Monday to today), this month (the 1st to today) or the last 6 months (the 1st of the month 5 months back to today).
     */
    public static function period(string $key = 'month'): array
    {
        $key = isset(self::PERIODS[$key]) ? $key : 'month';
        $to = today();
        $from = match ($key) {
            'day' => today(),
            'week' => today()->startOfWeek(Carbon::MONDAY),
            '6m' => today()->startOfMonth()->subMonths(5),
            default => today()->startOfMonth(),
        };
        [$when, $title] = match ($key) {
            'day' => ['today', 'Today · '.$to->format('d M Y')],
            'week' => ['this week', 'This week · '.$from->format('d M').' – '.$to->format('d M Y')],
            '6m' => ['in the last 6 months', $from->format('M Y').' – '.$to->format('M Y')],
            default => ['this month', $to->format('F Y')],
        };

        return ['key' => $key, 'label' => self::PERIODS[$key], 'when' => $when, 'title' => $title, 'from' => $from, 'to' => $to,
            'since' => ['day' => 'since this morning', 'week' => 'since Monday', '6m' => 'since '.$from->format('d M Y')][$key] ?? 'since the 1st'];
    }

    /**
     * @param  array{level?: string, district_id?: ?int, block_id?: ?int}  $drill  the Top 10 drill-down view (see drill())
     * @param  string  $period  04-12-2026 (later): the Block MIS period filter (see PERIODS); ignored for everyone else
     */
    public function for(User $user, array $drill = [], string $period = 'month'): array
    {
        $from = today()->startOfMonth();
        $to = today();
        $mis = $user->isBlockMis();
        $p = self::period($mis ? $period : 'month');
        $sixMonths = today()->startOfMonth()->subMonths(5);
        // 04-12-2026: the daily trend covers the last 30 days; 04-12-2026 (later): the Block MIS graph also weeks and months
        $since = today()->subDays(29)->min($from)->min($p['from']);
        if ($mis) {
            $since = $since->min($sixMonths);
        }

        // the Coverage Report's own figures (this month, the whole area); 04-12-2026 (later): the Block MIS period as a custom range
        $f = $this->coverage->defaultFilters($user);
        if ($p['key'] !== 'month') {
            $f = ['type' => 'custom', 'from' => $p['from']->toDateString(), 'to' => $p['to']->toDateString()] + $f;
        }

        // one grouped query: submitted (or unlocked) inspections this month by level and day
        $rows = $this->j->inspections($user)->toBase()
            ->whereIn('inspections.status', [InspectionStatus::Submitted->value, InspectionStatus::Unlocked->value])
            ->whereBetween('inspections.inspection_date', [$since->toDateString(), $to->toDateString()])
            ->selectRaw('inspections.officer_level as lv, inspections.inspection_date as d, count(*) as n')
            ->groupBy('inspections.officer_level', 'inspections.inspection_date')->get();

        $levels = array_fill_keys(array_keys(self::LEVELS), 0);
        $byDay = []; // every day since $since (the Block MIS weeks / months)
        $days = [];
        for ($d = today()->subDays(29); $d->lte($to); $d->addDay()) {
            $days[$d->toDateString()] = 0;
        }
        foreach ($rows as $r) {
            $lv = $r->lv === 'state_admin' ? 'state' : (string) $r->lv; // the State Admin counts with the State officers
            $day = substr((string) $r->d, 0, 10);
            if (isset($levels[$lv]) && $day >= $from->toDateString()) { // the month figures: from the 1st only
                $levels[$lv] += (int) $r->n;
            }
            if (isset($days[$day])) {
                $days[$day] += (int) $r->n;
            }
            $byDay[$day] = ($byDay[$day] ?? 0) + (int) $r->n;
        }

        $coverageTotal = $this->coverage->summary($user, $f);
        $clusters = $this->clusters($user, $f);

        return [
            'from' => $from,
            'to' => $to,
            'kpis' => [
                'schools' => $coverageTotal['schools'],
                'inspected' => $coverageTotal['inspected'],
                'pct' => $coverageTotal['pct'],
                'band' => $coverageTotal['band'],
                'today' => $days[$to->toDateString()] ?? 0,
                'month' => array_sum($levels),
                'clusters' => $clusters['total'],
                'clusters_inspected' => $clusters['inspected'],
            ],
            'schools' => $this->schools($user, $f, $coverageTotal),
            'clusters' => $clusters,
            // 03-12-2026 (later): one Top 10 report; 04-12-2026 (later, user request): State Admin only (not the District Programmer / Block MIS)
            'drill' => $user->isStateAdmin() ? $this->drill($user, $drill['level'] ?? 'districts', $drill, $f) : null,
            'coverage_total' => $coverageTotal,
            'trend' => $this->trend($user, $coverageTotal['schools']),
            'network' => $this->network($user, $p['from'], $p['to']),
            // 04-12-2026 (later, user request): the Block MIS period filter and its inspections graph (Day / Week / Month)
            'period' => $p,
            'periods' => $mis ? collect(self::PERIODS)->map(fn ($label, $k) => route('dashboard', $k === 'month' ? [] : ['period' => $k]))->all() : null,
            'coverage_args' => $p['key'] === 'month' ? [] : ['type' => 'custom', 'from' => $p['from']->toDateString(), 'to' => $p['to']->toDateString()],
            'graph' => $mis ? $this->graph($byDay, $sixMonths) : null,
            'days' => collect($days)->map(fn ($n, $d) => ['date' => Carbon::parse($d), 'value' => $n])->values()->all(),
            'days_total' => array_sum($days),
            'total' => array_sum($levels),
            // 04-12-2026 (user request "graphs of cluster and school inspection for easy monitoring")
            'child' => self::childLevel($user),
            'areas' => $this->areaCard($user, [], $f) + ['sortable' => $mis],
            'cluster_cov' => $this->clusterCoverage($user, $f),
            // 04-12-2026 (later, user request): Top officers removed; the Block MIS gets "Schools inspected this month" instead of the status card
            'status' => $user->isBlockMis() ? null : $this->status($user, $from, $to, $coverageTotal),
            'levels' => $levels,
            'bands' => config('inspection.rating.display') ? $this->bands($user, $from, $to) : null,
        ];
    }

    /**
     * 03-12-2026 (later): schools this month: inspected / not inspected, and how many were inspected 0, 1, 2, 3+ times
     * (from the Coverage Report's own per-school data, no extra query).
     */
    private function schools(User $user, array $f, array $total): array
    {
        // 03-12-2026 (later, user request): only the inspected schools (no "not inspected" figure on the dashboard)
        $byCount = ['1' => 0, '2' => 0, '3+' => 0];
        foreach ($this->coverage->data($user, $f)['schools'] as $s) {
            $n = (int) ($s['count'] ?? 1);
            $byCount[$n >= 3 ? '3+' : (string) $n]++;
        }

        return ['total' => $total['schools'], 'inspected' => $total['inspected'], 'pct' => $total['pct'], 'band' => $total['band'], 'by_count' => $byCount];
    }

    /** 03-12-2026 (later): the Top 10 lists of the dashboard: kind => the Coverage Report level. */
    public const TOP_KINDS = ['clusters' => 'cluster', 'blocks' => 'block', 'districts' => 'district'];

    /** Clusters this month: how many inspected / fully covered, and the Top 10 (see topList()). */
    private function clusters(User $user, array $f, array $topFilter = []): array
    {
        return $this->topList($user, 'clusters', $topFilter, $f);
    }

    /**
     * 03-12-2026 (later): a Top 10 list (clusters, blocks or districts) of this month: the highest coverage among the
     * areas with at least one inspection (ties: more schools inspected, then name), from the Coverage Report's own rows.
     * Clusters can be narrowed to a District and a Block, blocks to a District; the choices come from the rows themselves
     * (no extra query) and a choice not in view is ignored. Used by the dashboard and its AJAX endpoint (DashboardTopController).
     * total / inspected / full count every area of the kind (not only the filtered ones).
     */
    public function topList(User $user, string $kind, array $filter = [], ?array $f = null): array
    {
        $level = self::TOP_KINDS[$kind];
        $f ??= $this->coverage->defaultFilters($user);
        $rows = $this->areaRows($user, $f, $level);

        $districts = $kind === 'districts' ? collect()
            : $rows->mapWithKeys(fn ($r) => [(int) $r['district_id'] => $r['district'] ?? ''])->filter()->sort(SORT_NATURAL | SORT_FLAG_CASE);
        $districtId = isset($filter['district_id']) && $districts->has((int) $filter['district_id']) ? (int) $filter['district_id'] : null;
        $blocks = $kind === 'clusters' && $districtId
            ? $rows->where('district_id', $districtId)->mapWithKeys(fn ($r) => [(int) $r['block_id'] => $r['block'] ?? ''])->filter()->sort(SORT_NATURAL | SORT_FLAG_CASE)
            : collect();
        $blockId = isset($filter['block_id']) && $blocks->has((int) $filter['block_id']) ? (int) $filter['block_id'] : null;
        $inArea = $rows->when($districtId, fn ($c) => $c->where('district_id', $districtId))->when($blockId, fn ($c) => $c->where('block_id', $blockId));

        $link = fn ($r) => route('reports.coverage', match ($level) {
            'cluster' => ['district_id' => $r['district_id'], 'block_id' => $r['block_id'], 'cluster_id' => $r['id']],
            'block' => ['district_id' => $r['district_id'], 'block_id' => $r['id']],
            default => ['district_id' => $r['id']],
        });
        $item = fn ($r) => ['id' => (int) $r['id'], 'district_id' => (int) ($r['district_id'] ?? 0), 'block_id' => (int) ($r['block_id'] ?? 0), 'name' => $r['name'], 'block' => $level === 'cluster' ? ($r['block'] ?? '') : '', 'district' => $level === 'district' ? '' : ($r['district'] ?? ''),
            'pct' => $r['pct'], 'inspected' => $r['inspected'], 'schools' => $r['schools'], 'tone' => $r['band']['tone'], 'band' => $r['band']['label'], 'url' => $link($r)];

        return [
            'kind' => $kind,
            'total' => $rows->count(),
            'inspected' => $rows->where('inspected', '>', 0)->count(),
            'full' => $rows->where('due', 0)->count(),
            'filter' => ['district_id' => $districtId, 'block_id' => $blockId, 'districts' => $districts->all(), 'blocks' => $blocks->all(),
                'label' => $blockId ? $blocks[$blockId] : ($districtId ? $districts[$districtId] : null)],
            'top' => $inArea->where('inspected', '>', 0)
                ->sortBy([fn ($a, $b) => $b['pct'] <=> $a['pct'], fn ($a, $b) => $b['inspected'] <=> $a['inspected'], fn ($a, $b) => strcmp($a['name'], $b['name'])])
                ->take(10)->map($item)->values()->all(),
        ];
    }

    /**
     * 03-12-2026 (later, user request "drill-down report, District, Block and Cluster, filter by AJAX, Top 10 in a single
     * report"): the Top 10 of one level with what the card needs to move around without a page reload: the level tabs
     * (keeping the filters that still apply), the breadcrumb back up, each row's drill link to the next level, and the
     * Coverage Report / Excel links for the same view. All hrefs point at dashboard.top (DashboardTopController).
     */
    public function drill(User $user, string $level, array $filter = [], ?array $f = null): array
    {
        $level = isset(self::TOP_KINDS[$level]) ? $level : 'districts';
        $t = $this->topList($user, $level, $level === 'districts' ? [] : $filter, $f);
        $d = $t['filter']['district_id'];
        $b = $level === 'clusters' ? $t['filter']['block_id'] : null;
        $href = fn (string $kind, ?int $district = null, ?int $block = null) => route('dashboard.top', array_filter(['kind' => $kind, 'district_id' => $district, 'block_id' => $block]));

        // the breadcrumb: All districts › the district › the block (the last one is where you are)
        $crumbs = [['label' => 'All districts', 'href' => $href('districts')]];
        if ($d) {
            $crumbs[] = ['label' => $t['filter']['districts'][$d], 'href' => $href('blocks', $d)];
        }
        if ($b) {
            $crumbs[] = ['label' => $t['filter']['blocks'][$b], 'href' => $href('clusters', $d, $b)];
        }
        $coverageLevel = ['districts' => 'district', 'blocks' => 'block', 'clusters' => 'cluster'][$level];
        $reportArgs = array_filter(['level' => $coverageLevel, 'district_id' => $d, 'block_id' => $b, 'sort' => 'pct']);

        $t['level'] = $level;
        $t['crumbs'] = $crumbs;
        $t['tabs'] = ['districts' => $href('districts'), 'blocks' => $href('blocks', $d), 'clusters' => $href('clusters', $d, $b)];
        $t['action'] = $href($level);
        $t['report_url'] = route('reports.coverage', $reportArgs);
        // 04-12-2026 (fix): the card's own Top 10 downloads (the Coverage Report Excel listed every school of the state)
        $exportArgs = array_filter(['kind' => $level, 'district_id' => $d, 'block_id' => $b]);
        $t['export_url'] = route('dashboard.top.export', $exportArgs + ['format' => 'xlsx']);
        $t['pdf_url'] = route('dashboard.top.export', $exportArgs + ['format' => 'pdf']);
        $t['top'] = array_map(fn ($r) => $r + ['drill_href' => match ($level) {
            'districts' => $href('blocks', $r['id']),
            'blocks' => $href('clusters', $r['district_id'], $r['id']),
            default => null,
        }], $t['top']);

        return $t;
    }

    /**
     * 04-12-2026 (user request): area-wise bars, inspected and not inspected schools this month for each area of the
     * viewer's child level (State: districts, District Programmer: blocks, Block MIS: clusters). A district drills into
     * its blocks and a block into its clusters (dashboard.top kind=areas, the same AJAX swap as the Top 10). A filter id
     * that is not among the viewer's own rows is ignored, so nothing outside the area can be asked for.
     */
    public function areaCard(User $user, array $filter = [], ?array $f = null): array
    {
        $f ??= $this->coverage->defaultFilters($user);
        $top = self::childLevel($user);
        $href = fn (array $q = []) => route('dashboard.top', ['kind' => 'areas'] + array_filter($q));
        $crumbs = [['label' => 'All '.strtolower(self::AREA_LEVELS[$top]), 'href' => $href()]];
        $level = $top;
        $districtId = $blockId = null;
        if ($level === 'district' && ! empty($filter['district_id'])
            && ($d = $this->areaRows($user, $f, 'district')->firstWhere('id', (int) $filter['district_id']))) {
            $districtId = (int) $d['id'];
            $level = 'block';
            $crumbs[] = ['label' => $d['name'], 'href' => $href(['district_id' => $districtId])];
        }
        if ($level === 'block' && ! empty($filter['block_id'])
            && ($b = $this->areaRows($user, $f, 'block')->when($districtId, fn ($c) => $c->where('district_id', $districtId))->firstWhere('id', (int) $filter['block_id']))) {
            $blockId = (int) $b['id'];
            $level = 'cluster';
            $crumbs[] = ['label' => $b['name'], 'href' => $href(['district_id' => $districtId, 'block_id' => $blockId])];
        }
        $next = ['district' => 'block', 'block' => 'cluster'][$level] ?? null;
        $rows = $this->areaRows($user, $f, $level)
            ->when($districtId, fn ($c) => $c->where('district_id', $districtId))
            ->when($blockId, fn ($c) => $c->where('block_id', $blockId))
            ->sortBy('name', SORT_NATURAL | SORT_FLAG_CASE)->values()
            ->map(fn ($r) => [
                'id' => (int) $r['id'], 'name' => $r['name'], 'schools' => (int) $r['schools'], 'inspected' => (int) $r['inspected'],
                'pending' => max(0, (int) $r['schools'] - (int) $r['inspected']), 'pct' => $r['pct'], 'tone' => $r['band']['tone'],
                'drill_href' => $next ? $href(['district_id' => $level === 'district' ? $r['id'] : $districtId, 'block_id' => $level === 'block' ? $r['id'] : null]) : null,
            ]);

        return [
            'level' => $level, 'next' => $next, 'crumbs' => $crumbs, 'rows' => $rows->all(),
            'schools' => $rows->sum('schools'), 'inspected' => $rows->sum('inspected'),
        ];
    }

    /** 04-12-2026: clusters by coverage % this month (0, 1–25, 26–50, 51–75, 76–100) and the 10 lowest. */
    private function clusterCoverage(User $user, array $f): array
    {
        $rows = $this->areaRows($user, $f, 'cluster');
        $counts = array_fill_keys(array_keys(self::BUCKETS), 0);
        foreach ($rows as $r) {
            $p = (float) ($r['pct'] ?? 0);
            $key = $p <= 0 ? 0 : ($p <= 25 ? 25 : ($p <= 50 ? 50 : ($p <= 75 ? 75 : 100)));
            $counts[$key]++;
        }
        $total = $rows->count();

        return [
            'total' => $total,
            'buckets' => collect(self::BUCKETS)->map(fn ($label, $k) => ['label' => $label, 'value' => $counts[$k],
                'class' => $k === 0 ? 'is-zero-band' : '',
                'tip' => $label.' coverage · '.number_format($counts[$k]).' cluster'.($counts[$k] === 1 ? '' : 's').($total ? ' ('.round($counts[$k] * 100 / $total).'%)' : '')])->values()->all(),
            // 04-12-2026 (later, user request): no "10 lowest clusters" on the State Admin's dashboard
            // 04-12-2026 (later): nor on the Block MIS's (their sortable cluster-wise list has every cluster)
            'lowest' => $user->isStateAdmin() || $user->isBlockMis() ? [] : $rows->sortBy([fn ($a, $b) => ($a['pct'] ?? 0) <=> ($b['pct'] ?? 0), fn ($a, $b) => $b['schools'] <=> $a['schools'], fn ($a, $b) => strcmp($a['name'], $b['name'])])
                // 04-12-2026 (later): the Block MIS sees one block, so the sub line gives the schools instead of the block name
                ->take(10)->map(fn ($r) => ['name' => $r['name'], 'sub' => $user->isBlockMis() ? $r['inspected'].' of '.$r['schools'].' schools' : ($r['block'] ?? ''), 'pct' => (float) ($r['pct'] ?? 0), 'inspected' => (int) $r['inspected'], 'schools' => (int) $r['schools'],
                    'href' => route('reports.coverage', ['district_id' => $r['district_id'], 'block_id' => $r['block_id'], 'cluster_id' => $r['id']])])->values()->all(),
        ];
    }

    /**
     * 04-12-2026 (later, user request "School inspection graphs, months, week"): submitted inspections per day (the last
     * 30 days), per week (the last 12 weeks, Monday to Sunday) and per month (the last 6 months), from the day counts the
     * page already has (no extra query).
     */
    private function graph(array $byDay, Carbon $sixMonths): array
    {
        $count = fn (Carbon $a, Carbon $b) => collect($byDay)->filter(fn ($n, $d) => $d >= $a->toDateString() && $d <= $b->toDateString())->sum();
        $plural = fn ($n) => number_format($n).' inspection'.($n === 1 ? '' : 's');

        $day = [];
        for ($d = today()->subDays(29); $d->lte(today()); $d->addDay()) {
            $day[] = ['date' => $d->copy(), 'value' => (int) ($byDay[$d->toDateString()] ?? 0)];
        }
        $week = [];
        for ($w = today()->startOfWeek(Carbon::MONDAY)->subWeeks(11); $w->lte(today()); $w->addWeek()) {
            $end = $w->copy()->addDays(6);
            $n = $count($w, $end);
            $week[] = ['label' => $w->format('d M'), 'value' => $n, 'tip' => 'Week of '.$w->format('d M').' – '.$end->format('d M').' · '.$plural($n)];
        }
        $month = [];
        for ($m = $sixMonths->copy(); $m->lte(today()); $m->addMonth()) {
            $n = $count($m, $m->copy()->endOfMonth());
            $month[] = ['label' => $m->format('M'), 'value' => $n, 'tip' => $m->format('F Y').' · '.$plural($n)];
        }

        return [
            'day' => ['points' => $day, 'total' => array_sum(array_column($day, 'value')), 'every' => 7, 'hint' => 'last 30 days'],
            'week' => ['points' => $week, 'total' => array_sum(array_column($week, 'value')), 'every' => 2, 'hint' => 'last 12 weeks'],
            'month' => ['points' => $month, 'total' => array_sum(array_column($month, 'value')), 'every' => 1, 'hint' => 'last 6 months'],
        ];
    }

    /**
     * 04-12-2026: the area's schools this month: inspected (the Coverage Report's figure), in progress (an open draft this
     * month and no submission) and not inspected. One query.
     */
    private function status(User $user, Carbon $from, Carbon $to, array $total): array
    {
        $range = [$from->toDateString(), $to->toDateString()];
        $progress = $this->j->inspections($user)->toBase()
            ->where('inspections.status', InspectionStatus::Draft->value)
            ->whereBetween('inspections.inspection_date', $range)
            ->whereNotIn('inspections.school_id', $this->j->inspections($user)->toBase()->select('inspections.school_id')
                ->whereIn('inspections.status', [InspectionStatus::Submitted->value, InspectionStatus::Unlocked->value])
                ->whereBetween('inspections.inspection_date', $range))
            ->distinct()->count('inspections.school_id');
        $schools = (int) $total['schools'];
        $inspected = min($schools, (int) $total['inspected']);
        $progress = min($progress, $schools - $inspected);

        return ['schools' => $schools, 'inspected' => $inspected, 'in_progress' => $progress, 'not_inspected' => max(0, $schools - $inspected - $progress)];
    }

    /** Coverage % of each of the last 6 months (schools with a submitted inspection that month ÷ active schools now). */
    private function trend(User $user, int $schools): array
    {
        $start = today()->startOfMonth()->subMonths(5);
        $n = $this->j->inspections($user)->toBase()
            ->whereIn('inspections.status', [InspectionStatus::Submitted->value, InspectionStatus::Unlocked->value])
            ->where('inspections.inspection_date', '>=', $start->toDateString())
            ->where('inspections.inspection_date', '<=', today()->toDateString())
            ->selectRaw('substr(inspections.inspection_date, 1, 7) as ym, count(distinct inspections.school_id) as n')
            ->groupByRaw('substr(inspections.inspection_date, 1, 7)')->pluck('n', 'ym');

        $out = [];
        for ($m = $start->copy(); $m->lte(today()); $m->addMonth()) {
            $done = (int) ($n[$m->format('Y-m')] ?? 0);
            $pct = $schools ? round($done * 100 / $schools, 1) : 0.0;
            $out[] = ['label' => $m->format('M'), 'value' => $pct, 'tip' => $m->format('F Y').' · '.rtrim(rtrim(number_format($pct, 1), '0'), '.').'% · '.number_format($done).' of '.number_format($schools).' schools'];
        }

        return $out;
    }

    /**
     * 'No internet at the school' (NET_01 = yes) this month, most first (the Network report's rule), per area of the
     * viewer's child level (04-12-2026, later: State per district, District Programmer per block, Block MIS per cluster).
     */
    private function network(User $user, Carbon $from, Carbon $to): array
    {
        [$col, $model] = match (self::childLevel($user)) {
            'cluster' => ['cluster_id', \App\Models\Cluster::class],
            'block' => ['block_id', \App\Models\Block::class],
            default => ['district_id', \App\Models\District::class],
        };
        $answers = \App\Models\InspectionAnswer::query()
            ->join('inspections', 'inspections.id', '=', 'inspection_answers.inspection_id')
            ->whereIn('inspections.id', $this->j->inspections($user)->select('inspections.id')
                ->where('inspections.status', '!=', InspectionStatus::Cancelled->value)
                ->whereBetween('inspections.inspection_date', [$from->toDateString(), $to->toDateString()]))
            ->where('inspection_answers.question_code', 'NET_01')->whereNotNull('inspection_answers.value')
            ->get(['inspection_answers.value', 'inspections.'.$col]);
        // the value is read through the model cast (the JSON column compares differently on MySQL and SQLite)
        $counts = $answers->filter(fn ($a) => $a->value === 'yes')->countBy($col)->sortDesc();
        if ($counts->isEmpty()) {
            return [];
        }
        $names = $model::whereIn('id', $counts->keys())->get(['id', 'code', 'name'])->keyBy('id');

        return $counts->map(fn ($n, $id) => ['id' => (int) $id, 'name' => $names[$id]->label ?? '—', 'count' => (int) $n])->values()->all();
    }

    /** Rated, submitted inspections this month per band of the active scheme (best first, zeros kept), with the average. */
    private function bands(User $user, Carbon $from, Carbon $to): array
    {
        $base = $this->j->inspections($user)->toBase()
            ->join('inspection_ratings as ir', 'ir.inspection_id', '=', 'inspections.id')
            ->where('inspections.status', InspectionStatus::Submitted->value)
            ->whereNotNull('ir.score_percent')
            ->whereBetween('inspections.inspection_date', [$from->toDateString(), $to->toDateString()]);
        $byBand = (clone $base)->selectRaw('ir.band, ir.color, count(*) as n, sum(ir.score_percent) as total')->groupBy('ir.band', 'ir.color')->get();

        $scheme = \App\Models\RatingScheme::where('is_active', true)->value('bands');
        $scheme = is_string($scheme) ? json_decode($scheme, true) : ($scheme ?: \App\Rating\DefaultScheme::BANDS);
        usort($scheme, fn ($a, $b) => $b['min'] <=> $a['min']);
        $bands = collect($scheme)->map(fn ($b) => ['label' => $b['label'], 'color' => $b['color'], 'count' => (int) $byBand->where('band', $b['label'])->sum('n')]);
        foreach ($byBand->whereNotIn('band', $bands->pluck('label')) as $extra) { // a band of an older scheme version
            $bands->push(['label' => $extra->band, 'color' => $extra->color, 'count' => (int) $extra->n]);
        }
        $rated = (int) $byBand->sum('n');

        return [
            'rated' => $rated,
            'avg' => $rated ? round((float) $byBand->sum('total') / $rated, 1) : null,
            'list' => $bands->values()->all(),
        ];
    }
}
