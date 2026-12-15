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

    public function for(User $viewer, string $view, ?Carbon $day = null): array
    {
        $view = self::view($view);
        $day ??= today();
        $jur = $this->j->current($viewer);
        $stamp = DB::table('vsk_calls')->selectRaw('count(*) as n, max(updated_at) as u')->first();
        $key = 'dashboard:compare:'.Cache::get(DashboardStats::VERSION_KEY, 0).':'.md5(json_encode([
            $viewer->id, $viewer->level?->value, $jur?->district_id, $jur?->block_id, $jur?->cluster_id,
            $viewer->relationLoaded('areaViewCluster') ? $viewer->getRelation('areaViewCluster')?->id : null,
            $view, today()->toDateString(), $day->toDateString(), $stamp?->n, $stamp?->u,
        ]));

        return Cache::remember($key, self::CACHE_SECONDS, fn () => $this->compute($viewer, $view) + [
            'visits' => $this->crccVisits($viewer, $day),
        ]);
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
            'per100' => $current['inspected'] ? (int) round($current['calls'] * 100 / $current['inspected']) : null,
            'top10' => $this->top10($viewer, $current),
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
        foreach ($perCluster as $cid => $n) {
            if (isset($clusters[$cid])) {
                $counts[(int) $n >= 3 ? 'more' : (string) (int) $n]++;
            }
        }
        $total = count($clusters);
        $counts['0'] = max(0, $total - $counts['1'] - $counts['2'] - $counts['more']);

        return ['day' => $day->toDateString(), 'total' => $total, 'counts' => $counts];
    }

    /**
     * 14-12-2026 (round 31, user request "Top 10 District, Block, Cluster Inspection"): the areas with the most schools
     * inspected (submitted / unlocked) in the current week / month / year. A State view lists districts, blocks and
     * clusters; a District Programmer blocks and clusters; a Block MIS clusters. Names with ->label.
     */
    private function top10(User $viewer, array $current): array
    {
        $levels = match (true) {
            $viewer->level->isStateWide() => ['district', 'block', 'cluster'],
            $viewer->level === UserLevel::District => ['block', 'cluster'],
            default => ['cluster'],
        };
        $models = ['district' => District::class, 'block' => Block::class, 'cluster' => Cluster::class];
        $out = [];
        foreach ($levels as $level) {
            $col = "inspections.{$level}_id";
            $rows = $this->j->reportInspections($viewer)->toBase()
                ->whereIn('inspections.status', [InspectionStatus::Submitted->value, InspectionStatus::Unlocked->value])
                ->whereBetween('inspections.inspection_date', [$current['from']->toDateString(), $current['to']->toDateString()])
                ->whereNotNull($col)
                ->groupBy($col)
                ->selectRaw("$col as aid, count(distinct inspections.school_id) as n")
                ->orderByDesc('n')->orderBy($col)->limit(10)->get();
            $names = $models[$level]::query()->whereIn('id', $rows->pluck('aid'))->get(['id', 'code', 'name'])->keyBy('id');
            $out[$level] = $rows->map(fn ($r) => ['name' => $names->get($r->aid)?->label ?? '—', 'n' => (int) $r->n])->values()->all();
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
