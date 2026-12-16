<?php

namespace App\Services;

use App\Enums\InspectionStatus;
use App\Enums\UserLevel;
use App\Models\Block;
use App\Models\Cluster;
use App\Models\District;
use App\Models\User;
use App\Models\VskCall;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;

/**
 * 14-12-2026 (round 27, user request "Dashboard only comparison of inspected schools and VSK user video calls, monthly,
 * weekly and yearly; unnecessary reporting removed"): the graph dashboards (State Admin, District Programmer, Block MIS,
 * the State Admin's area view) show only this. Per bucket (week / month / year): schools inspected (distinct schools with
 * a submitted or unlocked inspection, JurisdictionService::inspections(), so InspectionVisibility applies), completed VSK
 * video calls and the CRCCs on them (calls of CRCCs in the viewer's area, as VskCallReportController). Two queries over
 * the whole range, bucketed here. Cached 60 s under DashboardStats::VERSION_KEY and a video-call stamp.
 * 14-12-2026 (round 31, user request): also the CRCC visits of one day (clusters whose CRCCs inspected 0, 1, 2 or more
 * than 2 schools, crccVisits()) and the Top 10 districts / blocks / clusters by schools inspected in the current week /
 * month / year (top10()); same scope, same cache.
 */
class DashboardComparison
{
    /** 14-12-2026 (round 29, user request): the Yearly view starts at 2026. */
    public const FIRST_YEAR = 2026;

    public const VIEWS = ['week' => 'Weekly', 'month' => 'Monthly', 'year' => 'Yearly'];

    private const CACHE_SECONDS = 60;

    public function __construct(private JurisdictionService $j) {}

    public static function view(?string $v): string
    {
        return isset(self::VIEWS[$v]) ? $v : 'month';
    }

    /** 14-12-2026 (round 31): the day of the CRCC visit figures (?day=), today by default; never after today or over a year back. */
    public static function day(?string $d): Carbon
    {
        try {
            $day = $d ? Carbon::parse($d)->startOfDay() : today();
        } catch (\Throwable) {
            return today();
        }

        return $day->gt(today()) || $day->lt(today()->subYear()) ? today() : $day;
    }

    /** 16-12-2026 (round 54, lazy loading): the parts the dashboard loads after the page (dashboard.part). */
    public const PARTS = ['donuts', 'visits', 'areas'];

    /**
     * Everything of the graph dashboard at once: core() + every part (the dashboard with ?full=1, tests). Since round 54
     * the page itself shows core() and loads the parts on scroll.
     */
    public function for(User $viewer, string $view, ?Carbon $day = null): array
    {
        $view = self::view($view);
        // 16-12-2026 (round 56): the video-call / user stamps are read once for the core and its parts (each part read them
        // again since round 54: 8 queries for a cached dashboard instead of 2)
        $this->stamps = $this->readStamps();
        try {
            $cp = $this->core($viewer, $view);
            foreach (self::PARTS as $p) {
                $cp = $this->part($viewer, $view, $p, $day, $cp);
            }
        } finally {
            $this->stamps = null;
        }

        return $cp;
    }

    /**
     * 16-12-2026 (round 54, user request "use lazy loading"): what the dashboard shows at once: the tiles, area totals,
     * users and links (compute()); cached a minute like before.
     */
    public function core(User $viewer, string $view): array
    {
        $view = self::view($view);

        return Cache::remember($this->cacheKey('core', $viewer, [$view]), self::CACHE_SECONDS, fn () => $this->compute($viewer, $view));
    }

    /**
     * 16-12-2026 (round 54): one part loaded after the page, added to $cp (core() when not given): donuts = the video
     * calls by status of the current period ('callStatus'), visits = the CRCC visits of $day ('visits'), areas = the
     * area-wise table ('areaTable'). Each is cached on its own.
     */
    public function part(User $viewer, string $view, string $part, ?Carbon $day = null, ?array $cp = null): array
    {
        $view = self::view($view);
        $cp ??= $this->core($viewer, $view);

        return $cp + match ($part) {
            'donuts' => ['callStatus' => Cache::remember($this->cacheKey('part-donuts', $viewer, [$view]), self::CACHE_SECONDS,
                fn () => $this->callStatus($viewer, $cp['current']))],
            'visits' => ['visits' => $this->visits($viewer, $day ?? today())],
            'areas' => ['areaTable' => Cache::remember($this->cacheKey('part-areas', $viewer, [$view]), self::CACHE_SECONDS,
                fn () => $this->areaTable($viewer, $cp['current'], $cp['previous']))],
        };
    }

    /**
     * 16-12-2026 (round 53, user request "Number of schools visited by CRCCs per day: Ajax, no refresh, no URL"): only the
     * CRCC visits of one day, for the card's own endpoint (dashboard.visits); cached like for().
     */
    public function visits(User $viewer, Carbon $day): array
    {
        return Cache::remember($this->cacheKey('visits', $viewer, [$day->toDateString()]), self::CACHE_SECONDS,
            fn () => $this->crccVisits($viewer, $day));
    }

    /**
     * The cache key of a dashboard figure: the viewer and their area, today, the inspection version and the video-call /
     * user stamps (round 45), plus $extra. Round 49: shared by for(), areaList() and areaDetail().
     */
    private function cacheKey(string $name, User $viewer, array $extra): string
    {
        $jur = $this->j->current($viewer);
        [$stamp, $users] = $this->stamps ?? $this->readStamps();

        return 'dashboard:'.$name.':'.Cache::get(DashboardStats::VERSION_KEY, 0).':'.md5(json_encode([
            $viewer->id, $viewer->level?->value, $jur?->district_id, $jur?->block_id, $jur?->cluster_id,
            $viewer->relationLoaded('areaViewCluster') ? $viewer->getRelation('areaViewCluster')?->id : null,
            today()->toDateString(), $stamp?->n, $stamp?->u, $users?->n, $users?->u, ...$extra,
        ]));
    }

    /** Shared stamps while for() builds the core and its parts (round 56). */
    private ?array $stamps = null;

    /** The video-call stamp and (round 45) the Registered users card's stamp. */
    private function readStamps(): array
    {
        return [DB::table('vsk_calls')->selectRaw('count(*) as n, max(updated_at) as u')->first(),
            DB::table('users')->selectRaw('count(*) as n, max(updated_at) as u')->first()];
    }

    /** The current period of a view and the one before it (round 49). */
    private function periods(string $view): array
    {
        $b = $this->buckets(self::view($view));

        return [end($b), count($b) > 1 ? $b[count($b) - 2] : null];
    }

    /**
     * 15-12-2026 (round 49, user request "click cluster, block and district: display the list and the inspection and video
     * call report"): the rows of one level (districts / blocks / clusters) of the whole viewer area, for the popup of a top
     * total; filtered by name or code ($q), 50 a page. Cached like for().
     */
    public function areaList(User $viewer, string $view, string $kind, ?string $q, int $page, string $path): array
    {
        $view = self::view($view);
        $rows = Cache::remember($this->cacheKey('areas', $viewer, [$view, $kind]), self::CACHE_SECONDS, function () use ($viewer, $view, $kind) {
            [$current, $previous] = $this->periods($view);

            return $this->areaRows($viewer, $kind, [], $current, $previous);
        });
        $q = trim((string) $q);
        if ($q !== '') {
            $rows = array_values(array_filter($rows, fn ($r) => mb_stripos($r['name'], $q) !== false));
        }
        $page = max(1, $page);
        $p = new \Illuminate\Pagination\LengthAwarePaginator(array_slice($rows, ($page - 1) * 50, 50), count($rows), 50, $page, ['path' => $path]);

        return ['kind' => $kind, 'view' => $view, 'q' => $q, 'rows' => $p, 'period' => $this->periods($view)[0]];
    }

    /**
     * 15-12-2026 (round 49): one district, block or cluster of the viewer's area: its figures (one areaRows() row), its video
     * calls by status, the areas one level down (a cluster: its active schools with the last inspection of the period and
     * the completed video calls about each) and the links to the Coverage / Video call reports. Null when the area has no
     * active school the viewer can see (another district, block or cluster): the caller answers 404.
     */
    public function areaDetail(User $viewer, string $view, string $kind, int $id): ?array
    {
        if (! $this->j->schools($viewer)->where('schools.status', 'active')->where("schools.{$kind}_id", $id)->exists()) {
            return null;
        }
        $view = self::view($view);

        return Cache::remember($this->cacheKey('area', $viewer, [$view, $kind, $id]), self::CACHE_SECONDS, function () use ($viewer, $view, $kind, $id) {
            [$current, $previous] = $this->periods($view);
            $where = ["{$kind}_id" => $id];
            $area = match ($kind) {
                'district' => District::query()->find($id, ['id', 'code', 'name']),
                'block' => Block::query()->with('district:id,code,name')->find($id, ['id', 'code', 'name', 'district_id']),
                default => Cluster::query()->with('block:id,code,name,district_id', 'block.district:id,code,name')->find($id, ['id', 'code', 'name', 'block_id']),
            };
            $ids = array_filter([
                'district_id' => $kind === 'district' ? $area->id : ($kind === 'block' ? $area->district_id : $area->block?->district_id),
                'block_id' => $kind === 'block' ? $area->id : ($kind === 'cluster' ? $area->block_id : null),
                'cluster_id' => $kind === 'cluster' ? $area->id : null,
            ]);
            $child = ['district' => 'block', 'block' => 'cluster'][$kind] ?? null;
            $range = ['from' => $current['from']->toDateString(), 'to' => $current['to']->toDateString()];

            return [
                'kind' => $kind,
                'id' => $id,
                'view' => $view,
                'label' => $area->label,
                'parent' => match ($kind) { 'block' => $area->district?->label, 'cluster' => $area->block?->label.' · '.$area->block?->district?->label, default => null },
                'period' => $current,
                'totals' => $this->areaRows($viewer, $kind, $where, $current, $previous)[0] ?? null,
                'callStatus' => $this->callStatus($viewer, $current, $where),
                'child' => $child,
                'children' => $child ? $this->areaRows($viewer, $child, $where, $current, $previous) : [],
                'schools' => $child ? [] : $this->clusterSchools($viewer, $id, $current),
                'links' => [
                    'coverage' => route('reports.coverage', ['type' => 'custom'] + $range + $ids + ($child ? ['level' => $child] : [])),
                    'calls' => route('reports.vsk-calls', ['period' => 'custom'] + $range + [array_key_last($ids) => end($ids)]),
                ],
            ];
        });
    }

    /** Round 49: a cluster's active schools, the last inspection of the period (submitted / unlocked) and the completed calls about each. */
    private function clusterSchools(User $viewer, int $clusterId, array $current): array
    {
        $range = [$current['from']->toDateString(), $current['to']->toDateString()];
        $schools = $this->j->schools($viewer)->toBase()->where('schools.status', 'active')->where('schools.cluster_id', $clusterId)
            ->orderBy('schools.name')->get(['schools.id', 'schools.name', 'schools.udise_code']);
        $last = $this->j->reportInspections($viewer)->toBase()
            ->whereIn('inspections.status', [InspectionStatus::Submitted->value, InspectionStatus::Unlocked->value])
            ->whereBetween('inspections.inspection_date', $range)
            ->where('inspections.cluster_id', $clusterId)
            ->groupBy('inspections.school_id')
            ->selectRaw('inspections.school_id as sid, max(inspections.inspection_date) as d, count(*) as n')
            ->get()->keyBy('sid');
        $calls = DB::table('vsk_calls')->where('vsk_calls.status', VskCall::COMPLETED)
            ->whereBetween('vsk_calls.scheduled_at', [$current['from']->copy()->startOfDay(), $current['to']->copy()->endOfDay()])
            ->whereIn('vsk_calls.school_id', $schools->pluck('id'));
        if (! $viewer->level->isStateWide()) {
            $calls->whereIn('vsk_calls.crcc_user_id', $this->j->users($viewer)->select('users.id'));
        }
        $calls = $calls->groupBy('vsk_calls.school_id')->selectRaw('vsk_calls.school_id as sid, count(*) as n')->pluck('n', 'sid');

        return $schools->map(fn ($s) => [
            'name' => $s->name, 'udise' => $s->udise_code,
            'date' => isset($last[$s->id]) ? substr((string) $last[$s->id]->d, 0, 10) : null,
            'inspections' => (int) ($last[$s->id]->n ?? 0),
            'calls' => (int) ($calls[$s->id] ?? 0),
        ])->all();
    }

    /**
     * 15-12-2026 (round 49, user request "pie chart of inspections and video calls"): the video calls of the period by
     * status (completed / scheduled / cancelled), CRCCs in the viewer's area (as compute()); $where narrows to one area
     * by the CRCC's current posting.
     */
    private function callStatus(User $viewer, array $current, array $where = []): array
    {
        $q = DB::table('vsk_calls')
            ->whereBetween('vsk_calls.scheduled_at', [$current['from']->copy()->startOfDay(), $current['to']->copy()->endOfDay()]);
        if (! $viewer->level->isStateWide()) {
            $q->whereIn('vsk_calls.crcc_user_id', $this->j->users($viewer)->select('users.id'));
        }
        if ($where) {
            $q->join('user_jurisdictions as uj', fn ($j) => $j->on('uj.user_id', '=', 'vsk_calls.crcc_user_id')->whereNull('uj.end_date'));
            foreach ($where as $col => $v) {
                $q->where("uj.{$col}", $v);
            }
        }
        $n = $q->groupBy('vsk_calls.status')->selectRaw('vsk_calls.status as st, count(distinct vsk_calls.id) as n')->pluck('n', 'st');
        $out = [];
        foreach ([VskCall::COMPLETED, VskCall::SCHEDULED, VskCall::CANCELLED, VskCall::MISSED] as $st) { // round 56: + missed
            $out[$st] = (int) ($n[$st] ?? 0);
        }

        return $out + ['total' => array_sum($out)];
    }

    private function compute(User $viewer, string $view): array
    {
        $buckets = $this->buckets($view);
        $start = $buckets[0]['from'];
        $end = today();
        $keyOf = fn (string $date) => $this->bucketKey($view, Carbon::parse($date));

        $schoolSets = $callCounts = $crccSets = [];
        $rows = $this->j->reportInspections($viewer)->toBase()
            ->whereIn('inspections.status', [InspectionStatus::Submitted->value, InspectionStatus::Unlocked->value])
            ->whereBetween('inspections.inspection_date', [$start->toDateString(), $end->toDateString()])
            ->distinct()->get(['inspections.school_id', 'inspections.inspection_date']);
        foreach ($rows as $r) {
            $schoolSets[$keyOf(substr((string) $r->inspection_date, 0, 10))][$r->school_id] = true;
        }

        $calls = DB::table('vsk_calls')->where('status', VskCall::COMPLETED)
            ->whereBetween('scheduled_at', [$start->copy()->startOfDay(), $end->copy()->endOfDay()]);
        if (! $viewer->level->isStateWide()) { // scope, never from the client (as VskCallReportController::query())
            $calls->whereIn('crcc_user_id', $this->j->users($viewer)->select('users.id'));
        }
        foreach ($calls->get(['crcc_user_id', 'scheduled_at']) as $c) {
            $k = $keyOf(substr((string) $c->scheduled_at, 0, 10));
            $callCounts[$k] = ($callCounts[$k] ?? 0) + 1;
            $crccSets[$k][$c->crcc_user_id] = true;
        }

        foreach ($buckets as &$b) {
            $b['inspected'] = count($schoolSets[$b['key']] ?? []);
            $b['calls'] = $callCounts[$b['key']] ?? 0;
            $b['crccs'] = count($crccSets[$b['key']] ?? []);
        }
        unset($b);

        // 15-12-2026 (round 43, user request "Dashboard: Total Cluster, Block and District on the right side"): the schools and
        // the districts / blocks / clusters they sit in, of the viewer's area (active schools only), in one query
        $tot = $this->j->schools($viewer)->where('schools.status', 'active')->toBase()
            ->selectRaw('count(*) as schools, count(distinct schools.district_id) as districts, count(distinct schools.block_id) as blocks, count(distinct schools.cluster_id) as clusters')
            ->first();
        $schools = (int) ($tot->schools ?? 0);
        $current = end($buckets);
        $previous = count($buckets) > 1 ? $buckets[count($buckets) - 2] : null;
        $area = array_filter(['district_id' => $this->j->current($viewer)?->district_id, 'block_id' => $this->j->current($viewer)?->block_id,
            'cluster_id' => $this->j->current($viewer)?->cluster_id]);
        $range = ['from' => $current['from']->toDateString(), 'to' => $current['to']->toDateString()];

        return [
            'view' => $view,
            'buckets' => $buckets,
            'current' => $current,
            'previous' => $previous,
            'schools' => $schools,
            'areas' => ['districts' => (int) ($tot->districts ?? 0), 'blocks' => (int) ($tot->blocks ?? 0), 'clusters' => (int) ($tot->clusters ?? 0)],
            'pct' => $schools ? round($current['inspected'] * 100 / $schools, 1) : null,
            // 15-12-2026 (round 45, user request "more comparison analytics", "registered users of all levels"); round 47
            // (same day, user request "report graphs removed"): Top 10, coverage ring, officer levels and rating bands dropped
            // round 54: the area table ('areaTable') and the video-call donut ('callStatus') are parts now (part())
            'areaKind' => $viewer->level->isStateWide() ? 'district' : ($viewer->level === UserLevel::District ? 'block' : 'cluster'), // the table's heading while it loads
            'users' => $this->users($viewer),
            'links' => [
                'coverage' => route('reports.coverage', ['type' => 'custom'] + $range + ($viewer->level->isStateWide() ? [] : $area)),
                'calls' => route('reports.vsk-calls', ['period' => 'custom'] + $range + (isset($area['district_id']) && ! $viewer->level->isStateWide() ? ['district_id' => $area['district_id']] : [])),
            ],
        ];
    }

    /**
     * 14-12-2026 (round 31, user request "Frequently CRCC visit daily 0, 1, 2, more than 2 schools: cluster count"): the
     * clusters of the area (those with an active school) by the number of distinct schools their Cluster officers (CRCCs)
     * inspected on $day: drafts and submissions, never cancelled ones (InspectionVisibility applies).
     */
    private function crccVisits(User $viewer, Carbon $day): array
    {
        $clusters = $this->j->schools($viewer)->where('schools.status', 'active')->whereNotNull('schools.cluster_id')
            ->distinct()->pluck('schools.cluster_id')->flip();
        $perCluster = $this->j->reportInspections($viewer)->toBase()
            ->where('inspections.officer_level', UserLevel::Cluster->value)
            ->where('inspections.status', '!=', InspectionStatus::Cancelled->value)
            ->where('inspections.inspection_date', $day->toDateString())
            ->whereNotNull('inspections.cluster_id')
            ->groupBy('inspections.cluster_id')
            ->selectRaw('inspections.cluster_id as cid, count(distinct inspections.school_id) as n')
            ->pluck('n', 'cid');

        $counts = ['0' => 0, '1' => 0, '2' => 0, 'more' => 0];
        $schools = 0; // 15-12-2026 (round 46): the schools visited that day, for the plain-words summary
        foreach ($perCluster as $cid => $n) {
            if (isset($clusters[$cid]) && (int) $n > 0) {
                $counts[(int) $n >= 3 ? 'more' : (string) (int) $n]++;
                $schools += (int) $n;
            }
        }
        $total = count($clusters);
        $counts['0'] = max(0, $total - $counts['1'] - $counts['2'] - $counts['more']);

        return ['day' => $day->toDateString(), 'total' => $total, 'counts' => $counts,
            'visited' => $total - $counts['0'], 'schools' => $schools];
    }

    /** The inspected-schools range of the two periods compared: from the previous bucket's start (or the current one's) to today. */
    private function span(array $current, ?array $previous): array
    {
        return [($previous ?? $current)['from']->toDateString(), $current['to']->toDateString()];
    }

    /**
     * 15-12-2026 (round 45): one row per area one level down (State: districts, District Programmer: blocks, Block MIS and
     * a cluster view: clusters): active schools, schools inspected this period and the last, coverage and its change in
     * points, and completed video calls this period (CRCCs by their current posting). Three grouped queries; names with ->label.
     */
    private function areaTable(User $viewer, array $current, ?array $previous): array
    {
        $kind = match (true) {
            $viewer->level->isStateWide() => 'district',
            $viewer->level === UserLevel::District => 'block',
            default => 'cluster',
        };

        return ['kind' => $kind, 'rows' => $this->areaRows($viewer, $kind, [], $current, $previous)];
    }

    /**
     * The rows of areaTable() for any level ($kind) inside the viewer's area, optionally narrowed to one parent area
     * ($where, e.g. ['district_id' => 5]: schools, inspections and the CRCC's current posting). Round 49: split out of
     * areaTable() for the area popups; each row has its id and kind. Name A→Z.
     */
    private function areaRows(User $viewer, string $kind, array $where, array $current, ?array $previous): array
    {
        $models = ['district' => District::class, 'block' => Block::class, 'cluster' => Cluster::class];
        $from = $current['from']->toDateString();
        $narrow = function ($q, string $table) use ($where) {
            foreach ($where as $col => $v) {
                $q->where("{$table}.{$col}", $v);
            }

            return $q;
        };

        $schools = $narrow($this->j->schools($viewer)->where('schools.status', 'active')->toBase()->whereNotNull("schools.{$kind}_id"), 'schools')
            ->groupBy("schools.{$kind}_id")->selectRaw("schools.{$kind}_id as aid, count(*) as n")->pluck('n', 'aid');
        $insp = $narrow($this->j->reportInspections($viewer)->toBase(), 'inspections')
            ->whereIn('inspections.status', [InspectionStatus::Submitted->value, InspectionStatus::Unlocked->value])
            ->whereBetween('inspections.inspection_date', $this->span($current, $previous))
            ->whereNotNull("inspections.{$kind}_id")
            ->groupBy("inspections.{$kind}_id")
            ->selectRaw("inspections.{$kind}_id as aid, count(distinct case when inspections.inspection_date >= ? then inspections.school_id end) as cur, count(distinct case when inspections.inspection_date < ? then inspections.school_id end) as prev", [$from, $from])
            ->get()->keyBy('aid');
        $calls = DB::table('vsk_calls')->where('vsk_calls.status', VskCall::COMPLETED)
            ->whereBetween('vsk_calls.scheduled_at', [$current['from']->copy()->startOfDay(), $current['to']->copy()->endOfDay()])
            ->join('user_jurisdictions as uj', fn ($q) => $q->on('uj.user_id', '=', 'vsk_calls.crcc_user_id')->whereNull('uj.end_date'))
            ->whereNotNull("uj.{$kind}_id");
        $narrow($calls, 'uj');
        if (! $viewer->level->isStateWide()) {
            $calls->whereIn('vsk_calls.crcc_user_id', $this->j->users($viewer)->select('users.id'));
        }
        $calls = $calls->groupBy("uj.{$kind}_id")->selectRaw("uj.{$kind}_id as aid, count(distinct vsk_calls.id) as n")->pluck('n', 'aid');

        $names = $models[$kind]::query()->whereIn('id', $schools->keys())->get(['id', 'code', 'name'])->keyBy('id');
        $rows = [];
        foreach ($schools as $aid => $n) {
            $n = (int) $n;
            $cur = (int) ($insp[$aid]->cur ?? 0);
            $prev = (int) ($insp[$aid]->prev ?? 0);
            $pct = $n ? round($cur * 100 / $n, 1) : 0.0;
            $rows[] = ['id' => (int) $aid, 'kind' => $kind, 'name' => $names->get($aid)?->label ?? '—', 'schools' => $n, 'inspected' => $cur, 'pct' => $pct,
                'change' => $previous && $n ? round($pct - $prev * 100 / $n, 1) : null, 'calls' => (int) ($calls[$aid] ?? 0)];
        }
        // 15-12-2026 (round 48, user request "default display alphabetic order"): name A→Z; the page re-sorts by any column
        usort($rows, fn ($a, $b) => strnatcasecmp($a['name'], $b['name']));

        return $rows;
    }

    /**
     * 15-12-2026 (round 45, user request "Dashboard: registered users, all levels; total users after the clusters"): the
     * users of the viewer's area by level: Active (Active + Locked), Pending approval and Total (every status). The levels
     * the viewer looks after (State: State, District, Block, Cluster and VSK; District Programmer: District, Block,
     * Cluster; Block MIS: Block, Cluster); never the State Admin.
     */
    private function users(User $viewer): array
    {
        $levels = match (true) {
            $viewer->level->isStateWide() => [...UserLevel::officerLevels(), UserLevel::Vsk],
            $viewer->level === UserLevel::District => [UserLevel::District, UserLevel::Block, UserLevel::Cluster],
            $viewer->level === UserLevel::Block => [UserLevel::Block, UserLevel::Cluster],
            default => [UserLevel::Cluster],
        };
        $rows = $this->j->users($viewer)->toBase()
            ->whereIn('users.level', array_map(fn (UserLevel $l) => $l->value, $levels))
            ->groupBy('users.level', 'users.status')
            ->selectRaw('users.level as lv, users.status as st, count(*) as n')->get();
        $out = ['levels' => [], 'active' => 0, 'pending' => 0, 'total' => 0];
        foreach ($levels as $l) {
            $out['levels'][$l->value] = ['label' => $l->shortLabel(), 'icon' => $l->icon(), 'tone' => $l->tone(), 'active' => 0, 'pending' => 0, 'total' => 0];
        }
        foreach ($rows as $r) {
            $lv = $r->lv instanceof UserLevel ? $r->lv->value : (string) $r->lv;
            $st = $r->st instanceof \App\Enums\UserStatus ? $r->st->value : (string) $r->st;
            $key = in_array($st, ['active', 'locked'], true) ? 'active' : ($st === 'pending' ? 'pending' : null);
            if ($key) {
                $out['levels'][$lv][$key] += (int) $r->n;
                $out[$key] += (int) $r->n;
            }
            $out['levels'][$lv]['total'] += (int) $r->n;
            $out['total'] += (int) $r->n;
        }

        return $out;
    }

    /** The chart's buckets, oldest first; the last one is the current week / month / year (up to today). */
    private function buckets(string $view): array
    {
        $today = today();
        $out = [];
        if ($view === 'week') {
            $first = $today->copy()->startOfWeek(Carbon::MONDAY)->subWeeks(11);
            for ($i = 0; $i < 12; $i++) {
                $from = $first->copy()->addWeeks($i);
                $to = $from->copy()->endOfWeek(Carbon::SUNDAY)->startOfDay()->min($today);
                $out[] = ['key' => $this->bucketKey('week', $from), 'label' => $from->format('j M'), 'name' => 'Week of '.$from->format('d M Y'), 'from' => $from, 'to' => $to];
            }
        } elseif ($view === 'year') {
            for ($y = self::FIRST_YEAR; $y <= $today->year; $y++) {
                $from = Carbon::create($y, 1, 1)->startOfDay();
                $out[] = ['key' => (string) $y, 'label' => (string) $y, 'name' => 'Year '.$y, 'from' => $from, 'to' => $from->copy()->endOfYear()->startOfDay()->min($today)];
            }
        } else {
            $first = $today->copy()->startOfMonth()->subMonths(11);
            for ($i = 0; $i < 12; $i++) {
                $from = $first->copy()->addMonths($i);
                $out[] = ['key' => $from->format('Y-m'), 'label' => $from->format('M'), 'name' => $from->format('F Y'), 'from' => $from, 'to' => $from->copy()->endOfMonth()->startOfDay()->min($today)];
            }
        }

        return $out;
    }

    private function bucketKey(string $view, Carbon $d): string
    {
        return match ($view) {
            'week' => $d->copy()->startOfWeek(Carbon::MONDAY)->toDateString(),
            'year' => (string) $d->year,
            default => $d->format('Y-m'),
        };
    }
}
