<?php

namespace App\Http\Controllers;

use App\Exports\ArrayExport;
use App\Exports\SchoolTemplateExport;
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
 */
class VskCallReportController extends Controller
{
    public const HEADS = ['Sl', 'Date & time', 'VSK', 'CRCC', 'Cluster', 'School', 'Call about', 'Call status', 'Started', 'Ended',
        'Duration (min)', 'Call checklist', 'Outcome', 'Verification', 'Correct', 'Not correct', 'Not checked', 'Satisfaction'];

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
        // 10-12-2026 (user request): the "Latest calls" list is hidden for the State Admin and other viewers (the calls are in
        // the Excel / PDF); 10-12-2026 (later, user request "VSK user: Video Call Verification Report, the list of calls with
        // filters"): a VSK user gets their calls listed, with the Call about / Verification / school filters
        $rows = $user->level->isVsk()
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
            'districts' => $user->level->isStateWide() ? District::orderBy('name')->get(['id', 'code', 'name']) : collect(),
            'crccs' => $this->crccChoices($user),
            // 10-12-2026: the VSK user filter and the VSK user-wise summary (State-wide viewers)
            'vskUsers' => $stateWide ? User::query()->where('level', \App\Enums\UserLevel::Vsk->value)->orderBy('name')->get(['id', 'name']) : collect(),
            'byVsk' => $stateWide ? $this->byVsk(clone $calls) : collect(),
            'trend' => $this->trend(clone $calls, $f),
        ]);
    }

    /**
     * 10-12-2026: one row per VSK user over the filtered calls, the latest caller first.
     *
     * @return \Illuminate\Support\Collection<int, object{user:?User, calls:int, completed:int, open:int, cancelled:int, verified:int, last_at:?Carbon}>
     */
    /**
     * 10-12-2026: calls per day of the period (per month when it is longer than 62 days), every day / month shown, for
     * <x-chart.columns>. DATE() works on MySQL and SQLite; months are summed here.
     *
     * @return array<int, array{label?:string, tip?:string, date?:Carbon, value:int}>
     */
    private function trend($calls, array $f): array
    {
        $from = Carbon::parse($f['from'])->startOfDay();
        $to = Carbon::parse($f['to'])->startOfDay();
        $perDay = $calls->select(\DB::raw('DATE(vsk_calls.scheduled_at) as d'), \DB::raw('count(*) as n'))->groupByRaw('DATE(vsk_calls.scheduled_at)')->pluck('n', 'd')
            ->mapWithKeys(fn ($n, $d) => [substr((string) $d, 0, 10) => (int) $n]);
        if ($from->diffInDays($to) <= 62) {
            $out = [];
            for ($d = $from->copy(); $d->lte($to); $d->addDay()) {
                $out[] = ['date' => $d->copy(), 'value' => (int) ($perDay[$d->toDateString()] ?? 0)];
            }

            return $out;
        }
        $byMonth = $perDay->groupBy(fn ($n, $d) => substr($d, 0, 7), true)->map(fn ($g) => $g->sum());
        $out = [];
        for ($m = $from->copy()->startOfMonth(); $m->lte($to); $m->addMonth()) {
            $n = (int) ($byMonth[$m->format('Y-m')] ?? 0);
            $out[] = ['label' => $m->format('M'), 'tip' => $m->format('F Y').' · '.$n.' call'.($n === 1 ? '' : 's'), 'value' => $n];
        }

        return $out;
    }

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

        return Excel::download(new SchoolTemplateExport([[new ArrayExport(self::HEADS, $rows), 'Video calls']]), $this->fileName($f, 'xlsx'));
    }

    public function exportPdf(Request $request)
    {
        $user = $request->user();
        $f = $this->filters($request);
        $max = min(MasterPdf::maxRows(), (int) config('inspection.list_pdf_max_rows', 1000));
        if (($count = $this->query($user, $f)->count()) > $max) {
            return back()->with('warning', number_format($count).' calls match. A PDF holds at most '.number_format($max).': choose a shorter period.');
        }
        MasterPdf::prepare();
        $rows = $this->rows($user, $f);
        AuditLogger::log('vsk_call_report_exported', null, ['format' => 'pdf', 'filters' => array_filter($f), 'rows' => count($rows)]);
        $chips = array_values(array_filter([
            'From: '.Carbon::parse($f['from'])->format('d-m-Y'), 'To: '.Carbon::parse($f['to'])->format('d-m-Y'),
            ($f['district_id'] ?? null) && ($d = District::find($f['district_id'])) ? 'District: '.$d->label : null,
            ($f['vsk'] ?? null) && ($vu = User::find($f['vsk'])) ? 'VSK: '.$vu->name : null,
            ($f['status'] ?? null) ? 'Status: '.(VskCall::STATUSES[$f['status']] ?? $f['status']) : null,
            ($f['stage'] ?? null) ? 'Call about: '.((VskCall::STAGES + ['general' => 'General call'])[$f['stage']] ?? $f['stage']) : null,
            ($f['result'] ?? null) ? 'Verification: '.(VD::RESULTS[$f['result']] ?? ($f['result'] === 'none' ? 'Not verified yet' : $f['result'])) : null,
            ($f['q'] ?? null) ? 'School: '.$f['q'] : null,
            'Calls: '.count($rows),
        ]));

        return MasterPdf::download('Video Call Verification Report', self::HEADS, $rows, $chips, $this->fileName($f, 'pdf'),
            OfficerCard::for($user), MasterPdf::ONE_TABLE);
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

    private function with(): array
    {
        return ['vsk:id,name,level', 'crcc:id,name,level', 'crcc.currentJurisdiction.cluster:id,name,code',
            'school:id,name,udise_code', 'inspection:id,school_id,inspection_date', 'inspection.school:id,name,udise_code'];
    }

    private function filters(Request $request): array
    {
        $f = $request->validate([
            'period' => ['nullable', Rule::in(array_keys(self::PERIODS))],
            'vsk' => ['nullable', 'integer'],
            'from' => ['nullable', 'date'],
            'to' => ['nullable', 'date', 'after_or_equal:from'],
            'district_id' => ['nullable', 'integer'],
            'crcc' => ['nullable', 'integer'],
            'status' => ['nullable', Rule::in(array_keys(VskCall::STATUSES))],
            'result' => ['nullable', Rule::in([...array_keys(VD::RESULTS), 'none'])],
            'stage' => ['nullable', Rule::in([...array_keys(VskCall::STAGES), 'general'])],
            'q' => ['nullable', 'string', 'max:100'],
        ]);
        // 10-12-2026: a period gives the dates; dates alone (older links) are a custom period; nothing = this month
        $f['period'] ??= ($f['from'] ?? $f['to'] ?? null) ? 'custom' : 'month';
        if ($f['period'] !== 'custom') {
            $f['from'] = match ($f['period']) {
                'today' => now()->toDateString(),
                'week' => now()->startOfWeek(Carbon::MONDAY)->toDateString(),
                'year' => now()->startOfYear()->toDateString(),
                default => now()->startOfMonth()->toDateString(),
            };
            $f['to'] = now()->toDateString();
        }
        $f['from'] ??= now()->startOfMonth()->toDateString();
        $f['to'] ??= now()->toDateString();
        // the Call about / Verification / school filters are the VSK user's call list only (hidden for the others)
        if (! $request->user()->level->isVsk()) {
            unset($f['stage'], $f['result'], $f['q']);
        }

        return $f;
    }

    /** The calls the user may see, with the VSK user's submitted verification of the call's inspection joined in. */
    private function query(User $user, array $f): Builder
    {
        $q = VskCall::query()->select('vsk_calls.*')
            ->leftJoin('inspection_verifications as v', fn ($j) => $j->on('v.inspection_id', '=', 'vsk_calls.inspection_id')
                ->on('v.user_id', '=', 'vsk_calls.vsk_user_id')->where('v.status', InspectionVerification::SUBMITTED))
            ->addSelect(['v.id as v_id', 'v.result as v_result', 'v.correct_count as v_correct', 'v.incorrect_count as v_incorrect', 'v.unchecked_count as v_unchecked'])
            ->selectSub(fn ($s) => $s->from('inspection_verification_items')->whereColumn('verification_id', 'v.id')->where('item_key', 'VER_14')->select('value')->limit(1), 'v_satisfaction')
            ->whereBetween('vsk_calls.scheduled_at', [Carbon::parse($f['from'])->startOfDay(), Carbon::parse($f['to'])->endOfDay()]);

        // scope, never from the client
        if ($user->level->isVsk()) {
            $q->where('vsk_calls.vsk_user_id', $user->id);
        } elseif (! $user->level->isStateWide()) {
            $q->whereIn('vsk_calls.crcc_user_id', $this->j->users($user)->select('users.id'));
        }
        if ($f['district_id'] ?? null) {
            $q->whereIn('vsk_calls.crcc_user_id', fn ($s) => $s->from('user_jurisdictions')->whereNull('end_date')->where('district_id', $f['district_id'])->select('user_id'));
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

    /** The CRCCs the user may filter by (those with a call in their scope). */
    private function crccChoices(User $user)
    {
        $ids = VskCall::query()->when($user->level->isVsk(), fn ($q) => $q->where('vsk_user_id', $user->id),
            fn ($q) => $user->level->isStateWide() ? $q : $q->whereIn('crcc_user_id', $this->j->users($user)->select('users.id')))
            ->distinct()->pluck('crcc_user_id');

        return User::query()->whereIn('id', $ids)->orderBy('name')->get(['id', 'name']);
    }

    private function fileName(array $f, string $ext): string
    {
        return 'video-call-verification-'.$f['from'].'-to-'.$f['to'].'.'.$ext;
    }
}
