<?php

namespace App\Http\Controllers;

use App\Exports\VskCallReportExport;
use App\Models\District;
use App\Models\InspectionVerification;
use App\Models\User;
use App\Models\VskCall;
use App\Services\AuditLogger;
use App\Services\JurisdictionService;
use App\Support\CallTime;
use App\Support\MasterPdf;
use App\Support\OfficerCard;
use App\Verification\VerificationDefinition as VD;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Validation\Rule;
use Maatwebsite\Excel\Facades\Excel;

/**
 * 10-12-2026 (user request "VSK user: report for video call verification"): every VSK ↔ CRCC video call of a period with
 * what came of it: the call status and outcome and, for a call about an inspection, the VSK user's verification (result,
 * correct / not correct / not checked, satisfaction VER_14). Screen (25 a page), Excel and PDF (audited).
 * Scope (server side): a VSK user their own calls; State Admin and State officers all; other officers the calls of the
 * CRCCs in their area (JurisdictionService::users()).
 * 10-12-2026 (user request "State Admin: VSK user wise call report, latest call list, daily / weekly / monthly / yearly"):
 * a period (PERIODS: today, this week, this month, this year, or custom dates), a VSK user filter and, for State-wide
 * viewers, a "VSK user-wise" summary (calls, completed, open, cancelled, verified, last call); the calls stay latest
 * first.
 * 10-12-2026 (later, user request "State Admin: more creative, clean, elegant and attractive VSK-wise call report; how much
 * time spent on the call"): KPI tiles with the talk time, calls per day (per month for a year) and the call status donut,
 * a VSK user-wise leaderboard (completion meter, talk time), the time on each call (vsk_calls.duration_seconds) and the
 * Started / Ended / Duration columns in the Excel / PDF. The verification is back to the item checks (rollback).
 * 14-12-2026 (round 33, user request "ALL USER CALL REPORT DRILL DOWN – clean view"; choice: area drill-down): every
 * viewer drills District → Block → Cluster → CRCC → that CRCC's calls (drill(), drillRows(), from the viewer's own level,
 * baseLevel()); the path (?district_id / block_id / cluster_id / crcc) is checked against the area (scopeArea(), 404
 * outside it) and filters the Excel / PDF too. The trend chart and the CRCC choices left; the PDF answers the
 * DownloadCheck; a custom period is at most 5 years (ReportPeriod::spanRule).
 */
class VskCallReportController extends Controller
{
    public const TITLE = 'Video Call Verification Report';

    public const HEADS = ['Sl', 'Date & time', 'VSK', 'CRCC', 'Cluster', 'School', 'Call about', 'Call status', 'Started', 'Ended',
        'Duration (min)', 'Call checklist', 'Outcome', 'Verification', 'Correct', 'Not correct', 'Not checked', 'Satisfaction'];

    /**
     * 14-12-2026 (round 21): the PDF column widths (%), in the order of HEADS; they add up to 100.
     * 14-12-2026 (round 23, user request "header top of the PDF report not visible properly"): every column is at least as
     * wide as its longest heading word ("Started", "Duration", "Verification", "Satisfaction" ran into the next column and
     * "Satisfaction" past the page edge); the text columns gave up the room.
     */
    public const PDF_WIDTHS = [3, 9, 8, 12, 8.5, 7.5, 8.5, 7, 5, 5, 5.5, 4.5, 5, 6.5, 5];

    /**
     * 15-12-2026 (round 41, user request): the PDF has its own, shorter column list (the Excel keeps HEADS); School name
     * when the call has one (directly or through its inspection), the CRCC's Cluster / District / Block. PDF_WIDTHS follow it.
     */
    public const PDF_HEADS = ['Sl', 'Date & time', 'CRCC', 'School name', 'Cluster', 'District', 'Block', 'Call status', 'Started', 'Ended',
        'Duration (min)', 'Correct', 'Not correct', 'Satisfactory', 'Not checked'];

    /** 10-12-2026: the period tabs (custom = the From / To dates). */
    public const PERIODS = ['today' => 'Daily', 'week' => 'Weekly', 'month' => 'Monthly', 'year' => 'Yearly', 'custom' => 'Custom'];

    /** 10-12-2026 (round 8, user request "Video Call Verification Report list with pagination"): the VSK user's calls per page. */
    public const LIST_PAGE = 10;

    public function __construct(private JurisdictionService $j) {}

    public function index(Request $request)
    {
        $user = $request->user();
        $f = $this->filters($request);
        $base = $this->query($user, $f);
        // 14-12-2026 (round 33, user request "ALL USER CALL REPORT DRILL DOWN – no unnecessary data, clean view"; choice:
        // area drill-down): District → Block → Cluster → CRCC → that CRCC's calls, from the viewer's own level
        $drill = $this->drill($user, $f);
        // 10-12-2026 (later, user request): a VSK user gets their calls listed (My calls, with actions) at every level;
        // 14-12-2026 (round 33): every other viewer gets the calls (read only) at the last level of the drill-down
        $rows = $user->level->isVsk() || $drill['level'] === 'calls'
            ? $base->clone()->with($this->with())->orderByDesc('vsk_calls.scheduled_at')->orderByDesc('vsk_calls.id')
                ->paginate(self::LIST_PAGE)->withQueryString()
            : null;
        $calls = $base->clone()->toBase()->reorder();
        $kpi = [
            'calls' => (clone $calls)->count(),
            'completed' => (clone $calls)->where('vsk_calls.status', VskCall::COMPLETED)->count(),
            'cancelled' => (clone $calls)->where('vsk_calls.status', VskCall::CANCELLED)->count(),
            'open' => (clone $calls)->where('vsk_calls.status', VskCall::SCHEDULED)->count(),
        ];
        // 10-12-2026: time on the calls (only calls with a measured time)
        $talk = (clone $calls)->whereNotNull('vsk_calls.duration_seconds')
            ->select(\DB::raw('count(*) as n'), \DB::raw('coalesce(sum(vsk_calls.duration_seconds), 0) as secs'))->first();
        $kpi['timed'] = (int) ($talk->n ?? 0);
        $kpi['talk'] = (int) ($talk->secs ?? 0);
        $results = (clone $calls)->whereNotNull('v.id')->select('v.result')->selectRaw('count(*) as n')->groupBy('v.result')->pluck('n', 'result');
        $stateWide = $user->level->isStateWide();

        return view('reports.vsk-calls.index', [
            'rows' => $rows,
            'kpi' => $kpi + ['verified' => (int) $results->sum()],
            'results' => $results,
            'f' => $f,
            // 14-12-2026 (round 33): the drill-down (level, breadcrumb, one row per area / CRCC); the district select, the
            // calls-per-day chart and the status donut left the screen (clean view)
            'drill' => $drill + ['rows' => $drill['level'] === 'calls' ? collect() : $this->drillRows(clone $calls, $drill['level'])],
            // 10-12-2026: the VSK user-wise summary (State-wide viewers), a compact table since round 33
            'byVsk' => $stateWide ? $this->byVsk(clone $calls) : collect(),
        ]);
    }

    /** 14-12-2026 (round 33): the drill-down levels, top to bottom. */
    public const LEVELS = ['district', 'block', 'cluster', 'crcc', 'calls'];

    /**
     * 14-12-2026 (round 33): where the viewer's drill-down starts. State-wide viewers and a VSK user with several districts
     * start at the districts, a District officer (or a VSK user with one district) at the blocks, a Block officer at the
     * clusters, a Cluster officer (the CRCC) at their own calls.
     */
    private function baseLevel(User $user): string
    {
        return match (true) {
            $user->level->isStateWide() => 'district',
            $user->level->isVsk() => count($user->vskDistrictIds()) === 1 ? 'block' : 'district',
            $user->level === \App\Enums\UserLevel::District => 'block',
            $user->level === \App\Enums\UserLevel::Block => 'cluster',
            default => 'calls',
        };
    }

    /**
     * 14-12-2026 (round 33): the level shown (the deepest filter set, never above the viewer's start) and the breadcrumb:
     * [label, query parameters of that step] from the start down to the level shown.
     *
     * @return array{level: string, base: string, crumbs: list<array{label: string, params: array}>}
     */
    private function drill(User $user, array $f): array
    {
        $base = $this->baseLevel($user);
        $level = match (true) {
            (bool) ($f['crcc'] ?? null) => 'calls',
            (bool) ($f['cluster_id'] ?? null) => 'crcc',
            (bool) ($f['block_id'] ?? null) => 'cluster',
            (bool) ($f['district_id'] ?? null) => 'block',
            default => $base,
        };
        $idx = fn ($l) => array_search($l, self::LEVELS, true);
        if ($idx($level) < $idx($base)) {
            $level = $base;
        }
        $root = ['district' => 'All districts', 'block' => 'All blocks', 'cluster' => 'All clusters', 'crcc' => 'All CRCCs', 'calls' => 'Calls'][$base];
        if ($base === 'block' && $user->level->isVsk() && ($d = District::find($user->vskDistrictIds()[0] ?? 0, ['id', 'name', 'code']))) {
            $root = $d->label;
        } elseif ($base === 'block' && ($d = $this->j->current($user)?->district)) {
            $root = $d->label;
        } elseif ($base === 'cluster' && ($b = $this->j->current($user)?->block)) {
            $root = $b->label;
        }
        $crumbs = [['label' => $root, 'params' => []]];
        $steps = [
            'block' => ['district_id', fn ($id) => District::find($id, ['id', 'name', 'code'])?->label],
            'cluster' => ['block_id', fn ($id) => \App\Models\Block::find($id, ['id', 'name', 'code'])?->label],
            'crcc' => ['cluster_id', fn ($id) => \App\Models\Cluster::find($id, ['id', 'name', 'code'])?->label],
            'calls' => ['crcc', fn ($id) => User::find($id, ['id', 'name'])?->name],
        ];
        $params = [];
        foreach ($steps as $view => [$key, $name]) {
            if (! ($f[$key] ?? null)) {
                break;
            }
            $params[$key] = $f[$key];
            if ($idx($view) > $idx($base) && $idx($view) <= $idx($level)) {
                $crumbs[] = ['label' => $name($f[$key]) ?? '—', 'params' => $params];
            }
        }

        return ['level' => $level, 'base' => $base, 'crumbs' => $crumbs];
    }

    /**
     * 14-12-2026 (round 33): one row per district / block / cluster (the CRCC's current posting) or per CRCC over the
     * filtered (already scoped) calls: calls, completed, open, cancelled, verified, talk time, last call; most calls first.
     *
     * @return \Illuminate\Support\Collection<int, object>
     */
    private function drillRows($calls, string $level)
    {
        $col = $level === 'crcc' ? 'vsk_calls.crcc_user_id' : 'uj.'.$level.'_id';
        if ($level !== 'crcc') {
            $calls->join('user_jurisdictions as uj', fn ($j) => $j->on('uj.user_id', '=', 'vsk_calls.crcc_user_id')->whereNull('uj.end_date'));
        }
        $rows = $calls->select($col.' as gid')->selectRaw('count(*) as calls')
            ->selectRaw('sum(case when vsk_calls.status = ? then 1 else 0 end) as completed', [VskCall::COMPLETED])
            ->selectRaw('sum(case when vsk_calls.status = ? then 1 else 0 end) as open_n', [VskCall::SCHEDULED])
            ->selectRaw('sum(case when vsk_calls.status = ? then 1 else 0 end) as cancelled', [VskCall::CANCELLED])
            ->selectRaw('count(v.id) as verified')->selectRaw('coalesce(sum(vsk_calls.duration_seconds), 0) as talk')
            ->selectRaw('max(vsk_calls.scheduled_at) as last_at')
            ->whereNotNull($col)->groupBy($col)->orderByDesc('calls')->get();
        $ids = $rows->pluck('gid')->all();
        $names = match ($level) {
            'district' => District::whereIn('id', $ids)->get(['id', 'name', 'code'])->keyBy('id'),
            'block' => \App\Models\Block::whereIn('id', $ids)->get(['id', 'name', 'code'])->keyBy('id'),
            'cluster' => \App\Models\Cluster::whereIn('id', $ids)->get(['id', 'name', 'code'])->keyBy('id'),
            default => User::whereIn('id', $ids)->with('currentJurisdiction.cluster:id,name,code')->get(['id', 'name', 'level', 'gender', 'photo_path'])->keyBy('id'),
        };
        $key = ['district' => 'district_id', 'block' => 'block_id', 'cluster' => 'cluster_id', 'crcc' => 'crcc'][$level];

        return $rows->map(function ($r) use ($names, $level, $key) {
            $m = $names->get($r->gid);

            return (object) ['id' => (int) $r->gid, 'key' => $key, 'level' => $level,
                'name' => $level === 'crcc' ? ($m?->name ?? 'User #'.$r->gid) : ($m?->label ?? '—'),
                'sub' => $level === 'crcc' ? $m?->currentJurisdiction?->cluster?->label : null, 'user' => $level === 'crcc' ? $m : null,
                'calls' => (int) $r->calls, 'completed' => (int) $r->completed, 'open' => (int) $r->open_n, 'cancelled' => (int) $r->cancelled,
                'verified' => (int) $r->verified, 'talk' => (int) $r->talk, 'last_at' => $r->last_at ? Carbon::parse($r->last_at) : null];
        })->values();
    }

    /**
     * 14-12-2026 (round 33): the drill path from the query string, checked against the viewer's area (404 outside it, never
     * trusted). A deeper step fixes the ones above it (a CRCC → their cluster, block, district), so a link with only ?crcc=
     * (Clusters & CRCCs) still opens the right breadcrumb.
     */
    private function scopeArea(User $user, array $f): array
    {
        if ($f['crcc'] ?? null) {
            $cu = User::with('currentJurisdiction')->find($f['crcc'], ['id', 'level']);
            abort_unless($cu, 404);
            if ($cj = $cu->currentJurisdiction) {
                [$f['cluster_id'], $f['block_id'], $f['district_id']] = [$cj->cluster_id, $cj->block_id, $cj->district_id];
            }
        }
        if ($f['cluster_id'] ?? null) {
            $c = \App\Models\Cluster::find($f['cluster_id'], ['id', 'block_id']);
            abort_unless($c, 404);
            $f['block_id'] = $c->block_id;
        }
        if ($f['block_id'] ?? null) {
            $b = \App\Models\Block::find($f['block_id'], ['id', 'district_id']);
            abort_unless($b, 404);
            $f['district_id'] = $b->district_id;
        }
        if ($user->level->isStateWide()) {
            return $f;
        }
        if ($user->level->isVsk()) {
            abort_if(($f['district_id'] ?? null) && ! in_array((int) $f['district_id'], array_map('intval', $user->vskDistrictIds()), true), 404);

            return $f;
        }
        $jur = $this->j->current($user);
        $checks = match ($user->level) {
            \App\Enums\UserLevel::District => ['district_id'],
            \App\Enums\UserLevel::Block => ['district_id', 'block_id'],
            default => ['district_id', 'block_id', 'cluster_id'],
        };
        foreach ($checks as $c) {
            abort_if(($f[$c] ?? null) && (int) $f[$c] !== (int) $jur?->{$c}, 404);
        }

        return $f;
    }

    /**
     * 10-12-2026: one row per VSK user over the filtered calls, the latest caller first.
     *
     * @return \Illuminate\Support\Collection<int, object{user:?User, calls:int, completed:int, open:int, cancelled:int, verified:int, last_at:?Carbon}>
     */
    private function byVsk($calls)
    {
        $rows = $calls->select('vsk_calls.vsk_user_id')->selectRaw('count(*) as calls')
            ->selectRaw('sum(case when vsk_calls.status = ? then 1 else 0 end) as completed', [VskCall::COMPLETED])
            ->selectRaw('sum(case when vsk_calls.status = ? then 1 else 0 end) as open_n', [VskCall::SCHEDULED])
            ->selectRaw('sum(case when vsk_calls.status = ? then 1 else 0 end) as cancelled', [VskCall::CANCELLED])
            ->selectRaw('count(v.id) as verified')->selectRaw('max(vsk_calls.scheduled_at) as last_at')
            ->selectRaw('coalesce(sum(vsk_calls.duration_seconds), 0) as talk')
            ->groupBy('vsk_calls.vsk_user_id')->orderByDesc('last_at')->get();
        $users = User::query()->whereIn('id', $rows->pluck('vsk_user_id'))->with('vskDistricts:id,name,code')->get(['id', 'name', 'level', 'gender', 'photo_path'])->keyBy('id');

        return $rows->map(fn ($r) => (object) ['user' => $users->get($r->vsk_user_id), 'id' => (int) $r->vsk_user_id, 'calls' => (int) $r->calls,
            'completed' => (int) $r->completed, 'open' => (int) $r->open_n, 'cancelled' => (int) $r->cancelled, 'verified' => (int) $r->verified,
            'talk' => (int) $r->talk, 'last_at' => $r->last_at ? Carbon::parse($r->last_at) : null]);
    }

    public function export(Request $request)
    {
        $user = $request->user();
        $f = $this->filters($request);
        $rows = $this->rows($user, $f);
        AuditLogger::log('vsk_call_report_exported', null, ['format' => 'excel', 'filters' => array_filter($f), 'rows' => count($rows)]);

        // 14-12-2026 (round 21): the title block of the PDF header on top of the sheet (VskCallReportExport)
        return Excel::download(new VskCallReportExport(self::HEADS, $rows, $this->chips($f, count($rows)), self::TITLE), $this->fileName($f, 'xlsx'));
    }

    public function exportPdf(Request $request)
    {
        $user = $request->user();
        $f = $this->filters($request);
        $max = min(MasterPdf::maxRows(), (int) config('inspection.list_pdf_max_rows', 1000));
        if (($count = $this->query($user, $f)->count()) > $max) {
            return \App\Support\DownloadCheck::refuse($request, number_format($count).' calls match. A PDF holds at most '.number_format($max).': choose a shorter period.');
        }
        if ($ok = \App\Support\DownloadCheck::ok($request)) { // 14-12-2026 (round 33)
            return $ok;
        }
        MasterPdf::prepare();
        $rows = $this->pdfRows($user, $f);
        AuditLogger::log('vsk_call_report_exported', null, ['format' => 'pdf', 'filters' => array_filter($f), 'rows' => count($rows)]);
        $chips = $this->chips($f, count($rows));

        // 14-12-2026 (round 21): fixed column widths, so the columns fit the landscape page (PDF_WIDTHS; 15 since round 41)
        return MasterPdf::download(self::TITLE, self::PDF_HEADS, $rows, $chips, $this->fileName($f, 'pdf'),
            OfficerCard::for($user), MasterPdf::ONE_TABLE, self::PDF_WIDTHS);
    }

    /** The filter chips of the Excel title block and the PDF strip (14-12-2026: shared). */
    private function chips(array $f, int $count): array
    {
        return array_values(array_filter([
            'From: '.Carbon::parse($f['from'])->format('d-m-Y'), 'To: '.Carbon::parse($f['to'])->format('d-m-Y'),
            ($f['district_id'] ?? null) && ($d = District::find($f['district_id'])) ? 'District: '.$d->label : null,
            // 14-12-2026 (round 33): the drill-down path
            ($f['block_id'] ?? null) && ($b = \App\Models\Block::find($f['block_id'])) ? 'Block: '.$b->label : null,
            ($f['cluster_id'] ?? null) && ($cl = \App\Models\Cluster::find($f['cluster_id'])) ? 'Cluster: '.$cl->label : null,
            ($f['crcc'] ?? null) && ($cu = User::find($f['crcc'])) ? 'CRCC: '.$cu->name : null,
            ($f['vsk'] ?? null) && ($vu = User::find($f['vsk'])) ? 'VSK: '.$vu->name : null,
            ($f['status'] ?? null) ? 'Status: '.(VskCall::STATUSES[$f['status']] ?? $f['status']) : null,
            ($f['stage'] ?? null) ? 'Call about: '.((VskCall::STAGES + ['general' => 'General call'])[$f['stage']] ?? $f['stage']) : null,
            ($f['result'] ?? null) ? 'Verification: '.(VD::RESULTS[$f['result']] ?? ($f['result'] === 'none' ? 'Not verified yet' : $f['result'])) : null,
            ($f['q'] ?? null) ? 'School: '.$f['q'] : null,
            'Calls: '.$count,
        ]));
    }

    /** The rows of the Excel / PDF (same columns as the screen). */
    private function rows(User $user, array $f): array
    {
        return $this->query($user, $f)->with($this->with())->orderByDesc('vsk_calls.scheduled_at')->orderByDesc('vsk_calls.id')->get()
            ->values()->map(fn (VskCall $c, $n) => [
                $n + 1, CallTime::label($c->scheduled_at), $c->vsk?->name, $c->crcc?->name, $c->crcc?->currentJurisdiction?->cluster?->label,
                $c->school?->name ?? $c->inspection?->school?->name, $c->subjectLabel(), VskCall::STATUSES[$c->status] ?? $c->status,
                $c->started_at?->format('H:i') ?? ($c->vsk_joined_at ?? $c->crcc_joined_at)?->format('H:i') ?? '', $c->ended_at?->format('H:i') ?? '',
                $c->duration_seconds !== null ? round($c->duration_seconds / 60, 1) : '',
                \App\Verification\CallChecklist::summary($c->checklist),
                (string) $c->outcome,
                $c->v_result ? (VD::RESULTS[$c->v_result] ?? $c->v_result) : ($c->inspection_id ? 'Not verified yet' : '—'),
                $c->v_id ? (int) $c->v_correct : '', $c->v_id ? (int) $c->v_incorrect : '', $c->v_id ? (int) $c->v_unchecked : '',
                VD::SATISFACTION[$c->v_satisfaction] ?? '',
            ])->all();
    }

    /** 15-12-2026 (round 41): the PDF rows, in the order of PDF_HEADS. */
    private function pdfRows(User $user, array $f): array
    {
        return $this->query($user, $f)->with([...$this->with(), 'crcc.currentJurisdiction.district:id,name,code', 'crcc.currentJurisdiction.block:id,name,code'])
            ->orderByDesc('vsk_calls.scheduled_at')->orderByDesc('vsk_calls.id')->get()
            ->values()->map(function (VskCall $c, $n) {
                $j = $c->crcc?->currentJurisdiction;

                return [
                    $n + 1, CallTime::label($c->scheduled_at), $c->crcc?->name ?? '—',
                    $c->school?->name ?? $c->inspection?->school?->name ?? '—',
                    $j?->cluster?->label ?? '—', $j?->district?->label ?? '—', $j?->block?->label ?? '—',
                    VskCall::STATUSES[$c->status] ?? $c->status,
                    $c->started_at?->format('H:i') ?? ($c->vsk_joined_at ?? $c->crcc_joined_at)?->format('H:i') ?? '', $c->ended_at?->format('H:i') ?? '',
                    $c->duration_seconds !== null ? round($c->duration_seconds / 60, 1) : '',
                    $c->v_id ? (int) $c->v_correct : '', $c->v_id ? (int) $c->v_incorrect : '',
                    VD::SATISFACTION[$c->v_satisfaction] ?? '',
                    $c->v_id ? (int) $c->v_unchecked : '',
                ];
            })->all();
    }

    private function with(): array
    {
        return ['vsk:id,name,level,gender,photo_path', 'crcc:id,name,level,gender,photo_path', // 11-12-2026 (round 15): avatars in My calls
             'crcc.currentJurisdiction.cluster:id,name,code',
            'school:id,name,udise_code', 'inspection:id,school_id,inspection_date', 'inspection.school:id,name,udise_code'];
    }

    private function filters(Request $request): array
    {
        $f = $request->validate([
            'period' => ['nullable', Rule::in(array_keys(self::PERIODS))],
            'vsk' => ['nullable', 'integer'],
            'from' => ['nullable', 'date'],
            'to' => ['nullable', 'date', 'after_or_equal:from', \App\Support\ReportPeriod::spanRule($request)], // 14-12-2026 (round 33): at most 5 years
            'district_id' => ['nullable', 'integer', 'min:1'],
            'block_id' => ['nullable', 'integer', 'min:1'], // 14-12-2026 (round 33): the drill-down
            'cluster_id' => ['nullable', 'integer', 'min:1'],
            'crcc' => ['nullable', 'integer', 'min:1'],
            'status' => ['nullable', Rule::in(array_keys(VskCall::STATUSES))],
            'result' => ['nullable', Rule::in([...array_keys(VD::RESULTS), 'none'])],
            'stage' => ['nullable', Rule::in([...array_keys(VskCall::STAGES), 'general'])],
            'q' => ['nullable', 'string', 'max:100'],
        ]);
        // 10-12-2026: a period gives the dates; dates alone (older links) are a custom period; nothing = this month
        // (11-12-2026, round 15: App\Support\ReportPeriod, shared with Clusters & CRCCs)
        $f = \App\Support\ReportPeriod::dates($f['period'] ?? null, $f['from'] ?? null, $f['to'] ?? null) + $f;
        // the Call about / Verification / school filters are the VSK user's call list only (hidden for the others)
        if (! $request->user()->level->isVsk()) {
            unset($f['stage'], $f['result'], $f['q']);
        }

        return $this->scopeArea($request->user(), $f); // 14-12-2026 (round 33): the drill path, checked against the area
    }

    /** The calls the user may see, with the VSK user's submitted verification of the call's inspection joined in. */
    private function query(User $user, array $f): Builder
    {
        $q = VskCall::query()->select('vsk_calls.*')
            ->leftJoin('inspection_verifications as v', fn ($j) => $j->on('v.inspection_id', '=', 'vsk_calls.inspection_id')
                ->on('v.user_id', '=', 'vsk_calls.vsk_user_id')->where('v.status', InspectionVerification::SUBMITTED))
            ->addSelect(['v.id as v_id', 'v.result as v_result', 'v.correct_count as v_correct', 'v.incorrect_count as v_incorrect', 'v.unchecked_count as v_unchecked'])
            ->selectSub(fn ($s) => $s->from('inspection_verification_items')->whereColumn('verification_id', 'v.id')->where('item_key', 'VER_14')->select('value')->limit(1), 'v_satisfaction')
            ->whereBetween('vsk_calls.scheduled_at', [Carbon::parse($f['from'])->startOfDay(), Carbon::parse($f['to'])->endOfDay()])
            // 15-12-2026 (round 36): calls about an Inactive / Closed school (direct or through the inspection) are not shown;
            // calls about no school stay
            ->whereNotExists(fn ($e) => $e->selectRaw('1')->from('schools as off_s')->where('off_s.status', '<>', 'active')
                ->where(fn ($w) => $w->whereColumn('off_s.id', 'vsk_calls.school_id')
                    ->orWhereIn('off_s.id', fn ($s) => $s->from('inspections as off_i')->whereColumn('off_i.id', 'vsk_calls.inspection_id')->select('off_i.school_id'))));

        // scope, never from the client
        if ($user->level->isVsk()) {
            $q->where('vsk_calls.vsk_user_id', $user->id);
        } elseif (! $user->level->isStateWide()) {
            $q->whereIn('vsk_calls.crcc_user_id', $this->j->users($user)->select('users.id'));
        }
        // 14-12-2026 (round 33): the drill-down's district / block / cluster (the CRCC's current posting); the deepest is enough
        foreach (['cluster_id', 'block_id', 'district_id'] as $c) {
            if ($f[$c] ?? null) {
                $q->whereIn('vsk_calls.crcc_user_id', fn ($s) => $s->from('user_jurisdictions')->whereNull('end_date')->where($c, $f[$c])->select('user_id'));
                break;
            }
        }

        return $q->when($f['crcc'] ?? null, fn ($w, $id) => $w->where('vsk_calls.crcc_user_id', $id))
            ->when($f['vsk'] ?? null, fn ($w, $id) => $w->where('vsk_calls.vsk_user_id', $id))
            ->when($f['status'] ?? null, fn ($w, $s) => $w->where('vsk_calls.status', $s))
            ->when($f['stage'] ?? null, fn ($w, $s) => $s === 'general' ? $w->whereNull('vsk_calls.stage') : $w->where('vsk_calls.stage', $s))
            ->when($f['result'] ?? null, fn ($w, $r) => $r === 'none' ? $w->whereNotNull('vsk_calls.inspection_id')->whereNull('v.id') : $w->where('v.result', $r))
            ->when($f['q'] ?? null, function ($w, $t) {
                $schools = fn ($s) => \App\Support\SchoolSearch::apply($s->from('schools')->select('schools.id'), $t);
                $w->where(fn ($x) => $x->whereIn('vsk_calls.school_id', $schools)
                    ->orWhereIn('vsk_calls.inspection_id', fn ($s) => $s->from('inspections')->whereIn('school_id', $schools)->select('id')));
            });
        // 10-12-2026: stage / result / q are set only for a VSK viewer (filters())
    }

    private function fileName(array $f, string $ext): string
    {
        return 'video-call-verification-'.$f['from'].'-to-'.$f['to'].'.'.$ext;
    }
}
