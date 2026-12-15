<?php

namespace App\Services;

use App\Enums\InspectionStatus;
use App\Exports\ArrayExport;
use App\Exports\SchoolTemplateExport;
use App\Models\Block;
use App\Models\Cluster;
use App\Models\District;
use App\Models\Inspection;
use App\Models\MasterValue;
use App\Models\School;
use App\Models\User;
use App\Support\CoveragePeriod;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/**
 * Inspection Coverage Report: how many of the assigned schools were covered in the configured period.
 *
 *  - Assigned schools: active schools in the area (School Master), within the viewer's jurisdiction.
 *  - Coverage (03-12-2026, one figure): schools with a SUBMITTED (or unlocked) inspection in the period ÷ assigned
 *    schools. In this project a visit and an inspection are the same thing and nothing is verified afterwards, so
 *    the old Visit Coverage (a verified visit within a radius of the school) and its distance check are gone.
 *
 * Areas use the school's own district / block / cluster, so totals and inspections always agree.
 * The number of queries does not grow with the number of areas.
 */
class CoverageReportService
{
    /** 14-12-2026 (round 31): the report periods (were CoverageSetting::PERIODS; the coverage_settings table was dropped). */
    public const PERIODS = ['daily' => 'Daily', 'weekly' => 'Weekly', 'monthly' => 'Monthly', 'quarterly' => 'Quarterly', 'custom' => 'Custom date range'];

    /** 03-12-2026: the period the report opens on (fixed, config inspection.coverage.period_type, monthly). */
    public static function defaultPeriod(): string
    {
        $p = (string) config('inspection.coverage.period_type', 'monthly');

        return array_key_exists($p, self::PERIODS) && $p !== 'custom' ? $p : 'monthly';
    }

    public const SORTS = [
        'pct' => 'Coverage % (high → low)',
        'inspected' => 'Schools inspected (high → low)',
        'schools' => 'Total schools (high → low)',
        'due' => 'Not inspected (high → low)',
        'name' => 'Name (A → Z)',
    ];

    /** 03-12-2026: sort keys of the old two-figure report, still in saved links. */
    private const OLD_SORTS = ['unique' => 'inspected', 'visit_pct' => 'pct', 'insp_pct' => 'pct', 'not_visited' => 'due'];

    public const LEVELS = ['district' => 'District-wise', 'block' => 'Block-wise', 'cluster' => 'Cluster-wise'];

    /** @var array<string, array> per-request cache of the computed data */
    private array $memo = [];

    public function __construct(private JurisdictionService $j) {}

    /* ======================= filters, setting, period ======================= */

    /** Validated filters; area ids are narrowed to the viewer's jurisdiction (never trusted from the client). */
    public function filters(Request $request, User $user): array
    {
        if (isset(self::OLD_SORTS[$request->query('sort')])) {
            $request->merge(['sort' => self::OLD_SORTS[$request->query('sort')]]);
        }
        $data = $request->validate([
            'type' => ['nullable', 'in:'.implode(',', array_keys(self::PERIODS))],
            'ref' => ['nullable', 'date'],
            'from' => ['nullable', 'date', 'required_if:type,custom'],
            'to' => ['nullable', 'date', 'after_or_equal:from', 'required_if:type,custom', \App\Support\ReportPeriod::spanRule($request)], // 14-12-2026 (round 33): at most 5 years
            'district_id' => ['nullable', 'integer'],
            'block_id' => ['nullable', 'integer'],
            'cluster_id' => ['nullable', 'integer'],
            'sort' => ['nullable', 'in:'.implode(',', array_keys(self::SORTS))],
            'level' => ['nullable', 'in:district,block,cluster'],
        ], ['to.after_or_equal' => 'The "to" date must be on or after the "from" date.']);

        $jur = $this->j->current($user);
        $f = [
            'type' => $data['type'] ?? null,
            'ref' => $request->date('ref')?->toDateString(),
            'from' => $request->date('from')?->toDateString(),
            'to' => $request->date('to')?->toDateString(),
            'district_id' => isset($data['district_id']) ? (int) $data['district_id'] : null,
            'block_id' => isset($data['block_id']) ? (int) $data['block_id'] : null,
            'cluster_id' => isset($data['cluster_id']) ? (int) $data['cluster_id'] : null,
            'category_ids' => \App\Support\CategoryFilter::ids($request), // 15-12-2026 (round 39): multi-select
            'sort' => $data['sort'] ?? 'pct',
            'level' => $data['level'] ?? null,
        ];
        // the viewer's own area always applies (a District officer cannot look at another district)
        if (! $user->level->isStateWide()) {
            $f['district_id'] = $jur?->district_id;
            if (in_array($user->level->value, ['block', 'cluster'], true)) {
                $f['block_id'] = $jur?->block_id;
            }
            // 05-12-2026: the State Admin's Cluster view (a Block MIS stand-in narrowed to one cluster, DashboardCharts::areaViewer())
            if ($user->level->value === 'cluster' || $user->relationLoaded('areaViewCluster')) {
                $f['cluster_id'] = $jur?->cluster_id;
            }
        }
        // a lower area implies its parents (keeps the cascade and the drill-down consistent)
        if ($f['cluster_id'] && ! $f['block_id']) {
            $f['block_id'] = Cluster::whereKey($f['cluster_id'])->value('block_id');
        }
        if ($f['block_id'] && ! $f['district_id']) {
            $f['district_id'] = Block::whereKey($f['block_id'])->value('district_id');
        }

        return $f;
    }

    /** 03-12-2026: the report's opening view (this month, the viewer's whole area), for the dashboard graphs. */
    public function defaultFilters(User $user): array
    {
        return $this->filters(Request::create('/', 'GET'), $user);
    }

    /** The coverage period: the viewer's choice, else the default (03-12-2026: fixed, monthly), around ?ref= (default today). */
    public function period(array $f): CoveragePeriod
    {
        $type = $f['type'] ?? self::defaultPeriod();
        $ref = $f['ref'] ? Carbon::parse($f['ref']) : today();
        if ($type === 'custom') {
            $from = $f['from'] ? Carbon::parse($f['from']) : null;
            $to = $f['to'] ? Carbon::parse($f['to']) : null;

            return CoveragePeriod::custom($from ?? $ref->copy()->startOfMonth(), $to ?? $ref);
        }

        return CoveragePeriod::forType($type, $ref);
    }

    /** The dates Coverage counts submitted inspections in: since 03-12-2026 the selected period itself. */
    public function cycle(array $f): CoveragePeriod
    {
        // 03-12-2026: no separate inspection cycle any more: Coverage counts the submitted inspections in
        // the period picked in the header (Daily / Weekly / Monthly / Quarterly / Custom), the same dates as everything else
        return $this->period($f);
    }

    /** Level tabs available for the viewer and filters (empty = one cluster: show its schools). */
    public function levels(User $user, array $f): array
    {
        if ($f['cluster_id']) {
            return [];
        }
        if ($f['block_id']) {
            return ['cluster'];
        }
        if ($f['district_id']) {
            return ['block', 'cluster'];
        }

        return ['district', 'block', 'cluster'];
    }

    public function level(User $user, array $f): ?string
    {
        $levels = $this->levels($user, $f);

        return in_array($f['level'], $levels, true) ? $f['level'] : ($levels[0] ?? null);
    }

    /* ======================= data ======================= */

    /** Active schools in the jurisdiction and filters. */
    private function schoolQuery(User $user, array $f): Builder
    {
        return $this->j->scope(School::query(), $user, 'schools')
            ->where('schools.status', 'active')
            ->when($f['district_id'], fn ($q, $v) => $q->where('schools.district_id', $v))
            ->when($f['block_id'], fn ($q, $v) => $q->where('schools.block_id', $v))
            ->when($f['cluster_id'], fn ($q, $v) => $q->where('schools.cluster_id', $v))
            ->when($f['category_ids'] ?? [], fn ($q, $v) => $q->whereIn('schools.category_id', $v));
    }

    /**
     * Everything the page needs, computed once: per-cluster rows (with district / block ids), per-school inspection
     * facts and the set of schools inspected in the period.
     *
     * @return array{clusters: Collection, schools: array, inspected: array}
     */
    public function data(User $user, array $f): array
    {
        $key = $user->id.'|'.md5(json_encode($f));
        if (isset($this->memo[$key])) {
            return $this->memo[$key];
        }
        $period = $this->period($f);

        // 1. assigned schools per cluster
        $totals = (clone $this->schoolQuery($user, $f))->toBase()
            ->selectRaw('schools.district_id, schools.block_id, schools.cluster_id, count(*) as n')
            ->groupBy('schools.district_id', 'schools.block_id', 'schools.cluster_id')->get();

        // 2. 03-12-2026: one Coverage: the submitted (or unlocked) inspections in the period, wherever the officer was
        //    (no visit verification any more). Per school: the latest inspection and its officer.
        $perSchool = [];
        (clone $this->schoolQuery($user, $f))->toBase()
            ->join('inspections', 'inspections.school_id', '=', 'schools.id')
            ->tap(fn ($q) => \App\Support\InspectionVisibility::apply($q, $user)) // 25-11-2026: own + lower levels
            ->whereIn('inspections.status', [InspectionStatus::Submitted->value, InspectionStatus::Unlocked->value])
            ->where('inspections.inspection_date', '>=', $period->fromDate())
            ->where('inspections.inspection_date', '<=', $period->toDate())
            ->select('inspections.id', 'inspections.school_id', 'inspections.officer_id', 'inspections.inspection_date', 'schools.cluster_id')
            ->orderBy('inspections.id')
            ->chunk(2000, function ($rows) use (&$perSchool) {
                foreach ($rows as $r) {
                    $s = $perSchool[$r->school_id] ??= ['cluster_id' => (int) $r->cluster_id, 'count' => 0, 'last' => null, 'last_officer' => null];
                    $s['count']++; // internal (the dashboard's "schools by number of inspections"); not a report column
                    $date = substr((string) $r->inspection_date, 0, 10);
                    if ($s['last'] === null || $date >= $s['last']) {
                        $s['last'] = $date;
                        $s['last_officer'] = (int) $r->officer_id;
                    }
                    $perSchool[$r->school_id] = $s;
                }
            });
        $inspectedSet = array_map(fn ($s) => $s['cluster_id'], $perSchool); // school id => cluster id

        // 3. roll up per cluster (every cluster in the area is listed, also with no school or inspection)
        // 09-12-2026 performance: plain rows (toBase) and the label built here: 4,615 Eloquent models took ~300 ms
        $clusters = [];
        Cluster::query()->toBase()->join('blocks', 'blocks.id', '=', 'clusters.block_id')
            ->when($f['district_id'], fn ($q, $v) => $q->where('blocks.district_id', $v))
            ->when($f['block_id'], fn ($q, $v) => $q->where('clusters.block_id', $v))
            ->when($f['cluster_id'], fn ($q, $v) => $q->where('clusters.id', $v))
            ->get(['clusters.id', 'clusters.name', 'clusters.code', 'clusters.block_id', 'blocks.district_id'])
            ->each(function ($c) use (&$clusters) {
                $clusters[(int) $c->id] = ['id' => (int) $c->id, 'name' => Cluster::labelFor($c->name, $c->code), 'code' => $c->code,
                    'block_id' => (int) $c->block_id, 'district_id' => (int) $c->district_id, 'schools' => 0, 'inspected' => 0, 'last' => null];
            });
        foreach ($totals as $t) {
            if (isset($clusters[$t->cluster_id])) {
                $clusters[$t->cluster_id] = ['schools' => (int) $t->n] + $clusters[$t->cluster_id];
            }
        }
        foreach ($perSchool as $s) {
            if (! isset($clusters[$s['cluster_id']])) {
                continue;
            }
            $c = &$clusters[$s['cluster_id']];
            $c['inspected']++;
            $c['last'] = max($c['last'] ?? '', $s['last']);
            unset($c);
        }

        return $this->memo[$key] = ['clusters' => collect($clusters), 'schools' => $perSchool, 'inspected' => $inspectedSet];
    }

    /* ======================= views of the data ======================= */

    /** Derived columns + band for one aggregated row. */
    private function finish(array $r): array
    {
        // 03-12-2026 (later): only the relevant figures; Inspections / repeat (the same as Inspected here) and Officers removed
        $r['due'] = max(0, $r['schools'] - $r['inspected']);                  // not inspected in the period
        $r['pct'] = $r['schools'] ? round($r['inspected'] / $r['schools'] * 100, 1) : null;
        $r['band'] = self::band($r['pct']);

        return $r;
    }

    /** ['label' => 'Good', 'tone' => 'success'] for a coverage %. */
    public static function band(?float $pct): array
    {
        if ($pct === null) {
            return ['label' => 'No schools', 'tone' => 'secondary'];
        }
        // 09-12-2026 performance: sorted once (called for every row); sorted again only when the config changes
        static $config = null, $bands = [];
        if (($now = config('inspection.coverage.bands')) !== $config) {
            $config = $bands = $now;
            krsort($bands);
        }
        foreach ($bands as $min => [$label, $tone]) {
            if ($pct >= $min) {
                return ['label' => $label, 'tone' => $tone];
            }
        }

        return ['label' => 'Critical', 'tone' => 'danger'];
    }

    private static function sum(Collection $rows): array
    {
        $out = ['schools' => 0, 'inspected' => 0, 'last' => null];
        foreach ($rows as $r) {
            foreach (['schools', 'inspected'] as $k) {
                $out[$k] += $r[$k];
            }
            if ($r['last'] && $r['last'] > ($out['last'] ?? '')) {
                $out['last'] = $r['last'];
            }
        }

        return $out;
    }

    public function summary(User $user, array $f): array
    {
        return $this->finish(self::sum($this->data($user, $f)['clusters']));
    }

    /** One row per area of a level, sorted. */
    public function areas(User $user, array $f, string $level): Collection
    {
        $clusters = $this->data($user, $f)['clusters'];
        if ($level === 'cluster') {
            // 09-12-2026 performance: block / district labels once per block (reading model accessors 5 times per row
            // for 4,615 clusters took ~1 s)
            $labels = Block::with('district:id,code,name')->whereIn('id', $clusters->pluck('block_id')->unique())->get(['id', 'code', 'name', 'district_id'])
                ->mapWithKeys(fn ($b) => [$b->id => [$b->label, $b->district?->label ?? '']])->all();
            $rows = $clusters->map(function ($c) use ($labels) {
                [$block, $district] = $labels[$c['block_id']] ?? ['', ''];

                return $this->finish($c + ['level' => 'cluster', 'block' => $block, 'district' => $district, // 03-12-2026: the dashboard's Top 10
                    'parent' => trim($block.' · '.$district, ' ·')]);
            });
        } else {
            $col = $level.'_id';
            $model = $level === 'district' ? District::class : Block::class;
            $masters = $model::query()->whereIn('id', $clusters->pluck($col)->unique())
                ->when($level === 'block', fn ($q) => $q->with('district:id,code,name'))->get()->keyBy('id');
            $rows = $clusters->groupBy($col)->map(fn ($g, $id) => $this->finish(self::sum($g) + [
                'id' => (int) $id, 'name' => $masters[$id]->label ?? '—', 'code' => $masters[$id]->code ?? '', 'level' => $level,
                'block_id' => $level === 'block' ? (int) $id : null, 'district_id' => $level === 'district' ? (int) $id : ($masters[$id]->district_id ?? null),
                'parent' => $level === 'block' ? ($masters[$id]?->district?->label ?? '') : '',
                'district' => $level === 'block' ? ($masters[$id]?->district?->label ?? '') : ($masters[$id]->label ?? ''), // 03-12-2026: dashboard Top 10
            ]));
        }

        return $this->sortRows($rows->values(), $f['sort']);
    }

    public function sortRows(Collection $rows, string $sort): Collection
    {
        if ($sort === 'name') {
            return $rows->sortBy('name', SORT_NATURAL | SORT_FLAG_CASE)->values();
        }
        // 09-12-2026 performance: one comparator (a 3-closure sortBy took ~200 ms on 4,615 clusters); same order
        $cmp = match ($sort) {
            'inspected' => fn ($a, $b) => [$b['inspected'], $b['pct'] ?? -1] <=> [$a['inspected'], $a['pct'] ?? -1] ?: strcmp($a['name'], $b['name']),
            'schools' => fn ($a, $b) => $b['schools'] <=> $a['schools'] ?: strcmp($a['name'], $b['name']),
            'due' => fn ($a, $b) => $b['due'] <=> $a['due'] ?: strcmp($a['name'], $b['name']),
            default => fn ($a, $b) => [$b['pct'] ?? -1, $b['inspected']] <=> [$a['pct'] ?? -1, $a['inspected']] ?: strcmp($a['name'], $b['name']),
        };
        $all = $rows->values()->all();
        usort($all, $cmp);

        return collect($all);
    }

    /** The schools of the area in view (one cluster), not inspected first. */
    public function schools(User $user, array $f): Collection
    {
        $data = $this->data($user, $f);
        $schools = (clone $this->schoolQuery($user, $f))->orderBy('schools.name')->get(['schools.id', 'schools.udise_code', 'schools.name', 'schools.cluster_id']);
        $officerIds = collect($data['schools'])->pluck('last_officer')->filter()->unique();
        $officers = User::whereIn('id', $officerIds)->pluck('name', 'id');
        $counts = $this->visitCounts($user, $f);

        return $schools->map(function (School $s) use ($data, $officers, $counts) {
            $v = $data['schools'][$s->id] ?? null;

            return [
                'school' => $s,
                'visits' => $counts[$s->id] ?? ['week' => 0, 'month' => 0, 'year' => 0],
                'last' => $v['last'] ?? null,
                'last_officer' => isset($v['last_officer']) ? ($officers[$v['last_officer']] ?? null) : null,
                'inspected' => $v !== null,
            ];
        })->sortBy([fn ($a, $b) => $a['inspected'] <=> $b['inspected'], fn ($a, $b) => strcmp($a['school']->name, $b['school']->name)])->values();
    }

    /** Filter lists, limited to the viewer's jurisdiction. */
    public function options(User $user, array $f): array
    {
        return [
            'districts' => $user->level->isStateWide() ? District::orderBy('name')->get(['id', 'code', 'name']) : collect(),
            'blocks' => $f['district_id'] && in_array($user->level->value, ['state_admin', 'state', 'district'], true)
                ? Block::where('district_id', $f['district_id'])->orderBy('name')->get(['id', 'code', 'name']) : collect(),
            'clusters' => $f['block_id'] && $user->level->value !== 'cluster' ? Cluster::where('block_id', $f['block_id'])->orderBy('name')->get(['id', 'code', 'name']) : collect(),
            'categories' => MasterValue::where('type', 'category')->orderBy('sort')->get(['id', 'label']),
        ];
    }

    /** Name of the area in view, e.g. "North District › Riverside Block". */
    public function areaTitle(array $f): string
    {
        $parts = array_filter([
            $f['district_id'] ? District::whereKey($f['district_id'])->value('name') : null,
            $f['block_id'] ? Block::whereKey($f['block_id'])->value('name') : null,
            $f['cluster_id'] ? Cluster::whereKey($f['cluster_id'])->value('name') : null,
        ]);

        return $parts ? implode(' › ', $parts) : 'All districts';
    }

    /* ======================= Excel ======================= */

    /**
     * 23-11-2026 (V14): the Excel holds the view on screen, like the PDF: Summary, the selected level (the active
     * tab) or the selected cluster's schools, then the schools not inspected in that area.
     */
    public function export(User $user, array $f): SchoolTemplateExport
    {
        $sheets = [[new ArrayExport(self::SUMMARY_HEADS, $this->summaryRows($user, $f, false)), 'Summary']];

        if ($level = $this->level($user, $f)) {
            $sheets[] = [new ArrayExport(self::AREA_HEADS, $this->areaRows($user, $f, $level)), self::LEVELS[$level]];
        } elseif ($f['cluster_id']) {
            $sheets[] = [new ArrayExport(self::CLUSTER_SCHOOL_HEADS, $this->clusterSchoolRows($user, $f)), 'Schools of the cluster'];
        }

        // 04-12-2026 (user request): no separate "Schools not inspected" sheet; inspected and not inspected schools are
        // listed together. One cluster in view: its "Schools of the cluster" sheet already lists every school.
        if ($level) {
            $sheets[] = [new ArrayExport(self::SCHOOL_LIST_HEADS, $this->schoolsForExport($user, $f)->map(fn ($r) => [$r['udise'], $r['name'], $r['cluster'], $r['block'], $r['district'],
                $r['inspected'] ? 'Inspected' : 'Not inspected', $r['last'] ? Carbon::parse($r['last'])->format('d-m-Y') : '—'])->all()), 'Schools'];
        }

        return new SchoolTemplateExport($sheets);
    }

    /** 04-12-2026: the Excel "Schools" sheet (every school of the area, inspected or not). */
    public const SCHOOL_LIST_HEADS = ['UDISE', 'School', 'Cluster', 'Block', 'District', 'Inspection Status', 'Last Visit Date'];

    /* ======================= PDF (23-11-2026) ======================= */

    public const AREA_HEADS = ['Sl.', 'Area', 'Parent', 'Total schools', 'Schools inspected', 'Not inspected', 'Coverage %', 'Band', 'Last inspection'];

    /** The same columns with headings short enough for an A4 landscape page. */
    public const AREA_HEADS_SHORT = ['Sl.', 'Area', 'Parent', 'Schools', 'Inspected', 'Not inspected', 'Coverage %', 'Band', 'Last inspection'];

    /**
     * What the screen shows, for App\Support\MasterPdf::sections(): the summary, then the area table of the
     * level in view (sorted as on screen, with a Total row), or the school list when one cluster is selected.
     *
     * @return list<array{title: ?string, headings: list<string>, rows: list<array>}>
     */
    public function pdfSections(User $user, array $f): array
    {
        // 04-12-2026 (user request): the summary is figures and labels only (no explanation text), PDF and Excel alike
        $sections = [['title' => 'Summary', 'headings' => self::SUMMARY_HEADS, 'rows' => $this->summaryRows($user, $f)]];
        if ($level = $this->level($user, $f)) {
            $sections[] = ['title' => self::LEVELS[$level], 'headings' => self::AREA_HEADS_SHORT, 'rows' => $this->areaRows($user, $f, $level)];
        } elseif ($f['cluster_id']) {
            $sections[] = ['title' => 'Schools of '.$this->areaTitle($f), 'rows' => $this->clusterSchoolRows($user, $f), 'headings' => self::CLUSTER_SCHOOL_HEADS];
        }

        return $sections;
    }

    /** 04-12-2026 (user request): Inspection Status + Last Visit Date (the latest visit ever, not only in the period). */
    /** 04-12-2026 (user request): + visits this week / this month / this year (as of today). */
    public const CLUSTER_SCHOOL_HEADS = ['Sl.', 'UDISE', 'School', 'Inspection Status', 'Visits this week', 'Visits this month', 'Visits this year', 'Last Visit Date', 'Last visited by'];

    /** The selected cluster's schools (not inspected first), in the CLUSTER_SCHOOL_HEADS order. */
    private function clusterSchoolRows(User $user, array $f): array
    {
        $visits = $this->lastVisits($user, $f);
        $officers = User::whereIn('id', collect($visits)->pluck('officer_id')->unique()->filter())->pluck('name', 'id');

        return $this->schools($user, $f)->values()->map(function ($r, $i) use ($visits, $officers) {
            $v = $visits[$r['school']->id] ?? null;

            return [$i + 1, $r['school']->udise_code, $r['school']->name, $r['inspected'] ? 'Inspected' : 'Not inspected',
                $r['visits']['week'], $r['visits']['month'], $r['visits']['year'],
                $v ? Carbon::parse($v['date'])->format('d-m-Y') : '—', $v ? ($officers[$v['officer_id']] ?? '—') : '—'];
        })->all();
    }

    /** 04-12-2026: the dates the visit counts start from (as of today): this week (Monday), this month, this year. */
    public static function visitWindows(): array
    {
        $today = now()->startOfDay();

        return ['week' => $today->copy()->startOfWeek(Carbon::MONDAY), 'month' => $today->copy()->startOfMonth(), 'year' => $today->copy()->startOfYear(), 'today' => $today];
    }

    /**
     * 04-12-2026 (user request): per school, how many submitted (or unlocked) inspections the viewer may see were made
     * this week, this month and this year, as of today (whatever period the report shows). One grouped query.
     * [school id => ['week' => n, 'month' => n, 'year' => n]]
     */
    private function visitCounts(User $user, array $f): array
    {
        $key = 'visits|'.$user->id.'|'.md5(json_encode($f));
        if (isset($this->memo[$key])) {
            return $this->memo[$key];
        }
        $w = self::visitWindows();
        $d = fn (Carbon $c) => $c->toDateString();
        $out = [];
        (clone $this->schoolQuery($user, $f))->toBase()
            ->join('inspections', 'inspections.school_id', '=', 'schools.id')
            ->tap(fn ($q) => \App\Support\InspectionVisibility::apply($q, $user))
            ->whereIn('inspections.status', [InspectionStatus::Submitted->value, InspectionStatus::Unlocked->value])
            ->where('inspections.inspection_date', '>=', $d($w['week']->min($w['year'])))
            ->where('inspections.inspection_date', '<', $d($w['today']->copy()->addDay())) // works for date and datetime storage
            ->selectRaw('inspections.school_id,
                sum(case when inspections.inspection_date >= ? then 1 else 0 end) as w,
                sum(case when inspections.inspection_date >= ? then 1 else 0 end) as m,
                sum(case when inspections.inspection_date >= ? then 1 else 0 end) as y', [$d($w['week']), $d($w['month']), $d($w['year'])])
            ->groupBy('inspections.school_id')
            ->get()
            ->each(function ($r) use (&$out) {
                $out[$r->school_id] = ['week' => (int) $r->w, 'month' => (int) $r->m, 'year' => (int) $r->y];
            });

        return $this->memo[$key] = $out;
    }

    /**
     * 04-12-2026: per school, the latest submitted (or unlocked) inspection on or before the period's end, at any earlier
     * date too, that the viewer may see (own + lower levels). [school id => ['date' => 'Y-m-d', 'officer_id' => int]]
     */
    private function lastVisits(User $user, array $f): array
    {
        $out = [];
        (clone $this->schoolQuery($user, $f))->toBase()
            ->join('inspections', 'inspections.school_id', '=', 'schools.id')
            ->tap(fn ($q) => \App\Support\InspectionVisibility::apply($q, $user))
            ->whereIn('inspections.status', [InspectionStatus::Submitted->value, InspectionStatus::Unlocked->value])
            ->where('inspections.inspection_date', '<=', $this->period($f)->toDate())
            ->orderBy('inspections.inspection_date')->orderBy('inspections.id')
            ->select('inspections.school_id', 'inspections.officer_id', 'inspections.inspection_date')
            ->get()
            ->each(function ($r) use (&$out) {
                $out[$r->school_id] = ['date' => substr((string) $r->inspection_date, 0, 10), 'officer_id' => (int) $r->officer_id];
            });

        return $out;
    }

    /** What the downloads hold, for button labels and file names: "Block-wise", or "Schools" for one cluster. */
    public function viewLabel(User $user, array $f): string
    {
        $level = $this->level($user, $f);

        return $level ? self::LEVELS[$level] : 'Schools';
    }

    /** Rows the PDF would hold (checked against the PDF cap before rendering). */
    public function pdfRowCount(User $user, array $f): int
    {
        if ($level = $this->level($user, $f)) {
            return $this->areas($user, $f, $level)->count();
        }

        return $f['cluster_id'] ? (clone $this->schoolQuery($user, $f))->count() : 0;
    }

    public const SUMMARY_HEADS = ['Item', 'Value'];

    /**
     * 04-12-2026 (user request): the Summary of the PDF and the Excel, one label and its figure per row; no
     * explanation text ("What it means", "How it is counted", "Colour bands"). The Excel keeps counts as numbers.
     */
    private function summaryRows(User $user, array $f, bool $forPdf = true): array
    {
        $period = $this->period($f);
        $s = $this->summary($user, $f);
        $pct = fn ($v) => $v === null ? '—' : rtrim(rtrim(number_format($v, 1), '0'), '.').' %';
        $num = fn ($v) => $forPdf ? number_format($v) : (int) $v;

        return [
            ['Report period', $period->typeLabel().' · '.$period->label().' ('.$period->from->format('d-m-Y').' to '.$period->to->format('d-m-Y').')'],
            ['Area', $this->areaTitle($f)],
            ['Schools in this area', $num($s['schools'])],
            ['Schools inspected', $num($s['inspected'])],
            ['Not inspected', $num($s['due'])],
            ['Coverage', $pct($s['pct'])],
        ];
    }

    /**
     * 26-11-2026: the coverage figure of the view in plain sentences, shared by the page card and the downloads, so
     * the screen and the files say the same thing (03-12-2026: one figure, was Visit + Inspection).
     *
     * @return array{coverage: string, bands: string}
     */
    public function explain(User $user, array $f): array
    {
        $s = $this->summary($user, $f);
        $period = $this->period($f);
        $pct = fn ($v) => $v === null ? '0 %' : rtrim(rtrim(number_format($v, 1), '0'), '.').' %';
        $area = $this->areaTitle($f);
        $n = fn ($v) => number_format($v);
        $schools = fn ($v) => $n($v).' school'.($v === 1 ? '' : 's');
        // 27-11-2026: wording made plainer (humanizer); ranges read "to", not a dash
        $range = $period->from->isSameDay($period->to) ? $period->from->format('d M Y') : $period->from->format('d M').' to '.$period->to->format('d M Y');
        $when = match ($period->type) {
            'daily' => 'on '.$range,
            'weekly' => 'in the week '.$range,
            'custom' => 'from '.$period->from->format('d M Y').' to '.$period->to->format('d M Y'),
            default => 'in '.$period->label().' ('.$range.')',
        };
        $needs = fn ($v) => $v === 1 ? 'still needs one' : 'still need one';

        return [
            'coverage' => $n($s['inspected']).' of '.$schools($s['schools']).' ('.$pct($s['pct']).') in '.$area.' '.($s['inspected'] === 1 ? 'has' : 'have')
                .' a submitted inspection '.$when.'. '
                .($s['due'] ? $schools($s['due']).' '.$needs($s['due']).'.' : 'Every school has one.'),
            'bands' => self::bandsText(),
        ];
    }

    /** "Good 75 % and above · Moderate 50–74 % · Low 25–49 % · Critical below 25 %", from config('inspection.coverage.bands'). */
    public static function bandsText(): string
    {
        $bands = config('inspection.coverage.bands');
        krsort($bands);
        $out = [];
        $upper = null;
        foreach ($bands as $min => [$label]) {
            $out[] = $upper === null ? "$label $min % and above"
                : ((int) $min === 0 ? "$label below $upper %" : "$label {$min}–".($upper - 1).' %');
            $upper = (int) $min;
        }

        return implode(' · ', $out);
    }

    /**
     * 27-11-2026: the "how this report is counted" sentence for the period in view (shown to every report user, and in
     * the Summary of the downloads), in the words of the Coverage Settings preview. Pieces, so the page can bold them.
     */
    public function howCounted(array $f): array
    {
        $period = $this->period($f);
        $current =$period->type !== 'custom' && $period->fromDate() === CoveragePeriod::forType($period->type, today())->fromDate();
        $name = match (true) {
            $period->type === 'custom' => 'the custom dates',
            $current => CoveragePeriod::CURRENT_NAMES[$period->type] ?? $period->label(),
            default => $period->label(),
        };

        return [
            'period_name' => $name,
            'period_dates' => $period->from->isSameDay($period->to) ? $period->from->format('d M Y') : $period->from->format('d M Y').' – '.$period->to->format('d M Y'),
        ];
    }

    /** The same sentence as plain text (since 04-12-2026 no longer in the downloads' Summary). */
    public function howCountedText(array $f): string
    {
        $h = $this->howCounted($f);

        return "It shows {$h['period_name']} ({$h['period_dates']}). A school counts as covered when an inspection of it is submitted in this period.";
    }


    /** One level's areas (sorted) with a Total row, in the AREA_HEADS order. */
    private function areaRows(User $user, array $f, string $level): array
    {
        $pct = fn ($v) => $v === null ? '' : $v;
        $line = fn ($r, $i) => [$i, $r['name'], $r['parent'] ?? '', $r['schools'], $r['inspected'], $r['due'], $pct($r['pct']), $r['band']['label'],
            $r['last'] ? Carbon::parse($r['last'])->format('d-m-Y') : ''];
        $data = $this->areas($user, $f, $level)->values()->map(fn ($r, $i) => $line($r, $i + 1))->all();
        $data[] = $line($this->finish(self::sum($this->data($user, $f)['clusters'])) + ['name' => 'Total', 'parent' => ''], '');

        return $data;
    }

    /** Every assigned school in the filters with its inspection facts (export only). */
    private function schoolsForExport(User $user, array $f): Collection
    {
        $data = $this->data($user, $f);
        // 04-12-2026: the last visit (any date up to the period's end), one grouped query, light for the whole state
        $last = (clone $this->schoolQuery($user, $f))->toBase()
            ->join('inspections', 'inspections.school_id', '=', 'schools.id')
            ->tap(fn ($q) => \App\Support\InspectionVisibility::apply($q, $user))
            ->whereIn('inspections.status', [InspectionStatus::Submitted->value, InspectionStatus::Unlocked->value])
            ->where('inspections.inspection_date', '<=', $this->period($f)->toDate())
            ->groupBy('inspections.school_id')
            ->selectRaw('inspections.school_id, max(inspections.inspection_date) as last')
            ->pluck('last', 'school_id')->all();
        $out = collect();
        (clone $this->schoolQuery($user, $f))->toBase()
            ->join('clusters', 'clusters.id', '=', 'schools.cluster_id')
            ->join('blocks', 'blocks.id', '=', 'schools.block_id')
            ->join('districts', 'districts.id', '=', 'schools.district_id')
            ->select('schools.id', 'schools.udise_code', 'schools.name', 'clusters.name as cluster', 'blocks.name as block', 'districts.name as district', 'clusters.code as cluster_code', 'blocks.code as block_code', 'districts.code as district_code')
            ->orderBy('districts.name')->orderBy('blocks.name')->orderBy('clusters.name')->orderBy('schools.name')
            // 04-12-2026 (fix, "Top 10 Excel not working"): one query read row by row; chunk(2000) re-sorted the whole join
            // for every page (OFFSET), 32 s of the state-wide download instead of 2 s
            ->cursor()->each(function ($r) use (&$out, $data, $last) {
                $v = $data['schools'][$r->id] ?? null;
                $out->push(['udise' => $r->udise_code, 'name' => $r->name, 'cluster' => Cluster::labelFor($r->cluster, $r->cluster_code), 'block' => Block::labelFor($r->block, $r->block_code), 'district' => District::labelFor($r->district, $r->district_code),
                    'inspected' => $v !== null, 'last' => isset($last[$r->id]) ? substr((string) $last[$r->id], 0, 10) : null]);
            });

        return $out;
    }
}
