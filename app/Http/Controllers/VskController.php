<?php

namespace App\Http\Controllers;

use App\Enums\InspectionStatus;
use App\Enums\UserLevel;
use App\Enums\UserStatus;
use App\Models\Block;
use App\Models\Cluster;
use App\Models\InspectionVerification;
use App\Models\User;
use App\Models\VskCall;
use App\Services\JurisdictionService;
use App\Support\UserPresence;
use Illuminate\Http\Request;

/**
 * 09-12-2026: the VSK user's pages. Everything is limited to the VSK user's own districts (JurisdictionService).
 *  - index() (vsk.desk): the Verification Desk. 09-12-2026 (later, user request "VSK dashboard clean, elegant, clear, no
 *    unnecessary data, only what is required for verification"): pending CRCC inspections (online CRCCs first), who is
 *    online, today's call schedule with Add schedule, recent verifications.
 *  - clusters() (vsk.clusters): Clusters & CRCCs, the directory that was on the Desk: blocks → clusters → the CRCC (the
 *    one active Cluster officer, CLAUDE.md rule 15) with Call / Video call now / Schedule, this month's inspections.
 */
class VskController extends Controller
{
    public function __construct(private JurisdictionService $j) {}

    /** 09-12-2026: the Desk's "To verify" list covers CRCC inspections of the last this many days. */
    public const VERIFY_DAYS = 30;

    /** 09-12-2026 (user request "To verify: only 10, with pagination"): pending inspections per Desk page (?tv=). */
    public const VERIFY_PAGE = 10;

    public function index(Request $request)
    {
        $user = $request->user();
        VskCall::maybeCloseMissed(); // 16-12-2026 (round 56): calls whose time passed are closed as Missed
        $districtIds = $this->districtIds($user);
        $districts = \App\Models\District::query()->select(['id', 'name', 'code'])->whereIn('id', $districtIds)->orderBy('name')->get();
        // every cluster of the districts (one query) and their CRCCs (11-12-2026, round 15: App\Support\VskCrccs)
        $clusters = \App\Support\VskCrccs::clusters($districtIds);
        $crccs = $this->crccs($clusters->keys());

        // the CRCCs online now (one query, with the CRCCs of today's calls); today's calls once (the view used to ask again)
        $due = \App\Support\VskCallsDue::for($user);
        $online = UserPresence::onlineIds($crccs->pluck('id')->merge($due['calls']->pluck('crcc_user_id')));
        $onlineIds = array_keys($online);
        // 10-12-2026 (round 6, user request "no need to verify the inspection; To verify removed from the Desk"): the
        // To verify list is no longer queried here
        // this VSK user's last 5 submitted verifications (school, VER_14, classes not satisfactory) and this month's count: one query
        $recent = InspectionVerification::query()->from('inspection_verifications as v')
            ->join('inspections', 'inspections.id', '=', 'v.inspection_id')->join('schools', 'schools.id', '=', 'inspections.school_id')
            ->where('v.user_id', $user->id)->where('v.status', InspectionVerification::SUBMITTED)
            ->where('schools.status', 'active') // 15-12-2026 (round 36): Inactive / Closed schools are not shown
            ->select(['v.id', 'v.inspection_id', 'v.result', 'v.submitted_at', 'v.incorrect_count', 'inspections.inspection_date', 'schools.name as school_name', 'schools.udise_code as school_udise'])
            ->selectSub(fn ($q) => $q->from('inspection_verification_items')->whereColumn('verification_id', 'v.id')->where('item_key', 'VER_14')->select('value')->limit(1), 'satisfaction')
            ->selectSub(fn ($q) => $q->from('inspection_verification_items')->whereColumn('verification_id', 'v.id')->where('item_key', 'like', 'mon:%')
                ->where('value', 'not_satisfactory')->selectRaw('count(*)'), 'classes_bad')
            ->selectSub(fn ($q) => $q->from('inspection_verifications')->where('user_id', $user->id)->where('status', InspectionVerification::SUBMITTED)
                ->where('submitted_at', '>=', now()->startOfMonth())->selectRaw('count(*)'), 'month_verified')
            ->orderByDesc('v.submitted_at')->orderByDesc('v.id')->limit(5)->get();

        // 10-12-2026 (user request "display the Today's Schools of the CRCC"; "already scheduled: only reschedule"; "online and
        // within 100 m: highlight the call"): the CRCCs' lists today (read only), this user's open calls, who is at a school
        $crccIds = $crccs->pluck('id');
        $todayLists = \App\Support\CrccTodaySchools::for($crccIds);
        $openCalls = $this->openCalls($user, $crccIds);
        $near = \App\Support\CallNearness::for($crccIds, $openCalls['by_crcc_school'], $todayLists);
        // 10-12-2026 (user request "know the CRCCs' school visits today, Active within the radius, the inspection started;
        // their location school in real time"): today's inspections of the CRCCs and where each online CRCC is
        $todayInsp = \App\Support\VskMonitor::inspections($crccIds);
        $locs = \App\Support\VskMonitor::locations(array_intersect_key($online, $crccIds->flip()->all()), $todayLists, $todayInsp['by_crcc']); // 11-12-2026: inspecting = from that school
        // 10-12-2026 (round 7, user requests "VSK dashboard only the active and online CRCCs, inspection started, with
        // pagination" and "CRCC queue: a clearer name"): Active CRCCs = online now OR an inspection started (draft) today;
        // at a school first, then online, then inspecting, then by name; ACTIVE_PAGE a page (?ac=)
        $Draft = \App\Enums\InspectionStatus::Draft;
        $inspecting = fn ($u) => $todayInsp['by_crcc']->get($u->id)?->status === $Draft;
        $active = $crccs->filter(fn ($u) => isset($online[$u->id]) || $inspecting($u))
            // 10-12-2026 (round 9, user request "first priority: active, near the school and started"): at a school and
            // inspecting, then at a school, then inspecting, then online
            ->sortBy(fn ($u) => [match (true) {
                isset($near[$u->id]) && $inspecting($u) => 0,
                isset($near[$u->id]) => 1,
                $inspecting($u) => 2,
                isset($online[$u->id]) => 3,
                default => 4,
            }, $u->name])->values();
        $acPage = \Illuminate\Pagination\Paginator::resolveCurrentPage('ac');
        $activePanel = new \Illuminate\Pagination\LengthAwarePaginator($active->forPage($acPage, self::ACTIVE_PAGE)->values(), $active->count(),
            self::ACTIVE_PAGE, $acPage, ['path' => $request->url(), 'pageName' => 'ac', 'fragment' => 'vsk-active']);
        $activePanel->appends($request->except('ac'));
        // the tabs (All / At school / Online / Inspecting): each card carries its tags, the counts are over every page
        // 11-12-2026 (round 15, user request "Active CRCC include Near Now tabs"): Near now = at a school AND online (the
        // separate Near now panel is folded into this tab)
        $acTags = $active->mapWithKeys(fn ($u) => [$u->id => implode(' ', array_filter([
            isset($near[$u->id]) && isset($online[$u->id]) ? 'nearnow' : null,
            isset($near[$u->id]) ? 'near' : null,
            isset($online[$u->id]) ? 'online' : null,
            $inspecting($u) ? 'started' : null,
        ]))]);
        $acCounts = ['all' => $active->count()] + collect(['nearnow', 'near', 'online', 'started'])
            ->mapWithKeys(fn ($t) => [$t => $acTags->filter(fn ($s) => in_array($t, explode(' ', $s), true))->count()])->all();

        // 10-12-2026 (round 7, user request "Today's list as a separate list: online, near the school, schedule, inspection
        // started and not started"): one row per school of every CRCC's list today; the filter (?tsf=) is on the server so
        // paging stays right; near first, then started, then the CRCC online, then to visit; TODAY_PAGE a page (?ts=)
        $crccByUid = $crccs->keyBy('id');
        $tsRows = $todayLists->flatten(1)->filter(fn ($r) => $r->school && $crccByUid->has($r->officer_id))->map(function ($r) use ($near, $online, $todayInsp, $openCalls, $Draft) {
            $key = $r->officer_id.':'.$r->school_id;
            $nr = $near[$r->officer_id] ?? null;
            $ins = $todayInsp['by_school']->get($key);
            $v = [
                'near' => $nr && (int) ($nr['school_id'] ?? 0) === (int) $r->school_id ? $nr : null,
                'online' => isset($online[$r->officer_id]),
                'insp' => $ins,
                'call' => $openCalls['by_school']->get($key),
            ];
            $v['tags'] = array_values(array_filter([
                $v['near'] ? 'near' : null,
                $ins?->status === $Draft ? 'started' : null,
                $ins ? null : 'none',
                $v['call'] ? 'scheduled' : null,
            ]));
            $r->setAttribute('vsk', $v); // a computed bag for the view; the row is never saved

            return $r;
        });
        $tsCounts = ['all' => $tsRows->count()] + collect(['near', 'started', 'none', 'scheduled'])
            ->mapWithKeys(fn ($t) => [$t => $tsRows->filter(fn ($r) => in_array($t, $r->vsk['tags'], true))->count()])->all();
        $tsf = in_array($request->query('tsf'), ['near', 'started', 'none', 'scheduled'], true) ? $request->query('tsf') : 'all';
        $tsList = $tsRows->when($tsf !== 'all', fn ($c) => $c->filter(fn ($r) => in_array($tsf, $r->vsk['tags'], true)))
            // 10-12-2026 (round 9): active at the school and started, then at the school, then started, then the CRCC online,
            // then to visit
            ->sortBy(fn ($r) => [match (true) {
                $r->vsk['near'] && $r->vsk['online'] && in_array('started', $r->vsk['tags'], true) => 0,
                (bool) $r->vsk['near'] => 1,
                in_array('started', $r->vsk['tags'], true) => 2,
                $r->vsk['online'] => 3,
                $r->status === 'pending' => 4,
                default => 5,
            }, (string) $crccByUid->get($r->officer_id)?->name, (int) $r->position])->values();
        $tsPage = \Illuminate\Pagination\Paginator::resolveCurrentPage('ts');
        $todayPanel = new \Illuminate\Pagination\LengthAwarePaginator($tsList->forPage($tsPage, self::TODAY_PAGE)->values(), $tsList->count(),
            self::TODAY_PAGE, $tsPage, ['path' => $request->url(), 'pageName' => 'ts', 'fragment' => 'vsk-today-schools']);
        $todayPanel->appends($request->except('ts'));

        return view('vsk.desk', [
            'districts' => $districts,
            'clusterById' => $clusters,
            'crccs' => $crccs,
            'online' => $online,
            'nearRadius' => \App\Models\VideoCallSetting::current()->nearRadius(), // 10-12-2026: Active / Inactive on each school
            'startRadius' => \App\Support\StartRadius::radiusFor(), // 11-12-2026 (round 13): started N m / km away
            'near' => $near,
            'openCalls' => $openCalls,
            'todayLists' => $todayLists,
            'todayPanel' => $todayPanel,
            'tsCounts' => $tsCounts,
            'tsf' => $tsf,
            'activePanel' => $activePanel,
            'acTags' => $acTags,
            'acCounts' => $acCounts,
            'todayInsp' => $todayInsp,
            'locs' => $locs,
            'recent' => $recent,
            'todayCalls' => $due['calls'],
            // 10-12-2026 (user request "VSK dashboard like a support system CRM"): the activity feed also lists today's
            // finished calls (completed / cancelled) of this VSK user
            'callEvents' => VskCall::query()->where('vsk_user_id', $user->id)->whereIn('status', [VskCall::COMPLETED, VskCall::CANCELLED])
                ->where('updated_at', '>=', today())->with(['crcc:id,name', 'school:id,name'])->latest('updated_at')->limit(6)
                ->get(['id', 'crcc_user_id', 'school_id', 'status', 'duration_seconds', 'updated_at']),
            'totals' => [
                'online' => count(array_intersect_key($online, $crccs->pluck('id')->flip()->all())),
                'verified_month' => (int) ($recent->first()?->month_verified ?? 0),
                // 16-12-2026 (round 56): only calls still joinable or to come (was every open call, even of days before)
                'upcoming' => VskCall::query()->where('vsk_user_id', $user->id)->where('status', VskCall::SCHEDULED)
                    ->where('scheduled_at', '>=', now()->subMinutes(VskCall::OVERDUE_MINUTES))->count(),
                'near' => count($near),
                // 11-12-2026 (round 15, call-centre counters)
                'nearnow' => count(array_intersect_key($near, $online)),
                'inspecting' => $todayInsp['by_crcc']->filter(fn ($i) => $i->status === $Draft)->count(),
                'completed_today' => VskCall::query()->where('vsk_user_id', $user->id)->where('status', VskCall::COMPLETED)
                    ->where('completed_at', '>=', today())->count(),
            ],
        ]);
    }

    /** 10-12-2026 (round 7): school rows per page in the Desk's Today's Schools list (?ts=); 11-12-2026 (user request): 10 (was 15). */
    public const TODAY_PAGE = 10;

    /** 10-12-2026 (round 7): CRCC cards per page in the Desk's "Active CRCCs" (?ac=); 11-12-2026 (user request): 10 (was 8). */
    public const ACTIVE_PAGE = 10;

    /**
     * 10-12-2026 (user request "already scheduled: do not display schedule, only reschedule"): this VSK user's open calls with
     * the CRCCs (from an hour ago, so a live one counts), first by time, looked up by inspection, by school and by CRCC.
     *
     * @return array{by_inspection: \Illuminate\Support\Collection, by_school: \Illuminate\Support\Collection, by_crcc: \Illuminate\Support\Collection, by_crcc_school: array}
     */
    private function openCalls(User $user, $crccIds): array
    {
        $calls = collect($crccIds)->isEmpty() ? collect() : VskCall::query()->where('vsk_user_id', $user->id)->where('status', VskCall::SCHEDULED)
            ->where('scheduled_at', '>=', now()->subMinutes(VskCall::OVERDUE_MINUTES))->whereIn('crcc_user_id', $crccIds)
            ->orderBy('scheduled_at')->get(['id', 'vsk_user_id', 'crcc_user_id', 'inspection_id', 'school_id', 'stage', 'scheduled_at', 'status', 'platform']);

        return [
            'by_inspection' => $calls->whereNotNull('inspection_id')->unique('inspection_id')->keyBy('inspection_id'),
            'by_school' => $calls->whereNotNull('school_id')->unique(fn ($c) => $c->crcc_user_id.':'.$c->school_id)->keyBy(fn ($c) => $c->crcc_user_id.':'.$c->school_id),
            'by_crcc' => $calls->unique('crcc_user_id')->keyBy('crcc_user_id'),
            // the school each CRCC's next call is about (CallNearness: near that school rather than any of their list)
            'by_crcc_school' => $calls->whereNotNull('school_id')->filter(fn ($c) => $c->scheduled_at->isToday())
                ->unique('crcc_user_id')->mapWithKeys(fn ($c) => [$c->crcc_user_id => $c->school_id])->all(),
        ];
    }

    /** Clusters & CRCCs: the directory (search, district / block filter), each cluster's CRCC, this month's inspections, the next call. */
    public function clusters(Request $request)
    {
        $user = $request->user();
        $districtIds = $this->districtIds($user);
        // 11-12-2026 (round 15, user request "Clusters and CRCCs report: default Monthly; Daily, Monthly, Yearly and Custom
        // From and To"): the figures are for the period (App\Support\ReportPeriod)
        $p = \App\Support\ReportPeriod::resolve($request, self::CLUSTER_PERIODS, 'month');
        $f = ['district' => $request->integer('district') ?: null, 'block' => $request->integer('block') ?: null, 'q' => trim((string) $request->query('q', ''))] + $p;
        if ($f['district'] && ! in_array($f['district'], $districtIds, true)) {
            $f['district'] = null; // never trust an area id from the client
        }

        $districts = \App\Models\District::query()->select(['id', 'name', 'code'])->whereIn('id', $districtIds)->orderBy('name')->get();
        $blocks = Block::query()->select(['id', 'name', 'code', 'district_id'])->whereIn('district_id', $f['district'] ? [$f['district']] : $districtIds)
            ->orderBy('name')->get();
        $clusters = Cluster::query()->select(['clusters.id', 'clusters.name', 'clusters.code', 'clusters.block_id'])
            ->whereIn('clusters.block_id', $blocks->pluck('id'))
            ->when($f['block'], fn ($q, $b) => $q->where('clusters.block_id', $b))
            ->orderBy('clusters.name')->get();
        // 16-12-2026 (round 59): a cluster with no CRCC shows the CRCC holding it as an extra charge
        $crccs = \App\Support\VskCrccs::withExtra($this->crccs($clusters->pluck('id')), $clusters->pluck('id'));

        if ($f['q'] !== '') {
            $needle = mb_strtolower($f['q']);
            $clusters = $clusters->filter(fn ($c) => str_contains(mb_strtolower($c->name.' '.$c->code), $needle)
                || str_contains(mb_strtolower((string) $crccs->get($c->id)?->name), $needle)
                || str_contains((string) $crccs->get($c->id)?->mobile, $f['q']))->values();
        }

        // Submitted CRCC inspections per cluster: this month, the last date and how many of the last VERIFY_DAYS this VSK
        // user has not verified yet (JurisdictionService: own districts, Cluster level only)
        $stats = $this->j->reportInspections($user)
            ->whereIn('inspections.status', [InspectionStatus::Submitted->value, InspectionStatus::Unlocked->value])
            ->whereIn('inspections.cluster_id', $clusters->pluck('id'))
            // 10-12-2026 (user request "Clusters and CRCCs: Total visit, Last visit, Video call, Verification"): + all-time total
            // and how many this VSK user verified, in the same query
            // 11-12-2026 (round 15): visits of the period (total_count), the last visit ever
            ->selectRaw('inspections.cluster_id, sum(case when inspections.inspection_date between ? and ? then 1 else 0 end) as total_count, max(inspections.inspection_date) as last_date,'
                .' sum(case when inspections.inspection_date >= ? and inspections.officer_level = ? and not exists (select 1 from inspection_verifications iv'
                .' where iv.inspection_id = inspections.id and iv.user_id = ? and iv.status = ?) then 1 else 0 end) as to_verify',
                [$p['from'], $p['to'], now()->subDays(self::VERIFY_DAYS)->toDateString(), UserLevel::Cluster->value, $user->id, InspectionVerification::SUBMITTED])
            ->groupBy('inspections.cluster_id')->get()->keyBy('cluster_id');

        // The VSK user's next open call with each CRCC (from an hour ago, so a live one is still shown)
        $calls = VskCall::query()->where('vsk_user_id', $user->id)->where('status', VskCall::SCHEDULED)
            ->where('scheduled_at', '>=', now()->subMinutes(VskCall::OVERDUE_MINUTES))
            ->whereIn('crcc_user_id', $crccs->pluck('id')->unique()->values())->orderBy('scheduled_at')->get()
            ->unique('crcc_user_id')->keyBy('crcc_user_id');
        // 10-12-2026 (user request "Clusters and CRCCs: Video call"): this VSK user's completed video calls with each CRCC
        // 11-12-2026 (round 13, user request "Clusters & CRCCs: the last video call report icon on the list"): + the last one's id
        $callAgg = $crccs->isEmpty() ? collect() : VskCall::query()->where('vsk_user_id', $user->id)->where('status', VskCall::COMPLETED)
            ->whereIn('crcc_user_id', $crccs->pluck('id')->unique()->values())->groupBy('crcc_user_id')
            // 11-12-2026 (round 15): calls of the period; the last call ever
            ->selectRaw('crcc_user_id, sum(case when scheduled_at >= ? and scheduled_at < ? then 1 else 0 end) as n, max(id) as last_id',
                [$p['from'].' 00:00:00', \Illuminate\Support\Carbon::parse($p['to'])->addDay()->toDateString().' 00:00:00'])
            ->get()->keyBy('crcc_user_id');
        $callCounts = $callAgg->map(fn ($r) => (int) $r->n);
        // the last completed call with each CRCC and this VSK user's submitted verification made on it (one query)
        $lastCalls = $callAgg->isEmpty() ? collect() : VskCall::query()->whereIn('id', $callAgg->pluck('last_id'))
            ->select(['id', 'crcc_user_id', 'scheduled_at', 'started_at', 'ended_at', 'duration_seconds', 'checklist'])
            ->selectSub(fn ($q) => $q->from('inspection_verifications as lv')->whereColumn('lv.vsk_call_id', 'vsk_calls.id')->where('lv.user_id', $user->id)
                ->where('lv.status', InspectionVerification::SUBMITTED)->select('lv.id')->limit(1), 'verification_id')
            ->get()->keyBy('crcc_user_id');

        $online = UserPresence::onlineIds($crccs->pluck('id')->unique()->values());
        // 10-12-2026: each CRCC's Today's Schools (read only) and who is at a school now
        $todayLists = \App\Support\CrccTodaySchools::for($crccs->pluck('id')->unique()->values());
        $near = \App\Support\CallNearness::for($crccs->pluck('id')->unique()->values(), [], $todayLists);
        $unverified = $stats->map(fn ($s) => (int) $s->to_verify)->filter();
        // 10-12-2026 (round 8, user request "Clusters & CRCCs more attractive, clean and aligned"): status chips All / Online /
        // At school / Not inspected (?show=); the tiles and chip counts are over every cluster of the search
        // 10-12-2026 (round 10, user request "Not inspected figure not matching: all schools, with or without a CRCC, where no
        // inspection was started"): per cluster, the active schools and those with a CRCC inspection (draft or submitted)
        // this month; not inspected = the rest (any cluster, CRCC or not)
        $schoolCounts = $clusters->isEmpty() ? collect() : \App\Models\School::query()->whereIn('cluster_id', $clusters->pluck('id'))->where('status', 'active')
            ->groupBy('cluster_id')
            ->selectRaw('cluster_id, count(*) as total, sum(case when exists (select 1 from inspections i where i.school_id = schools.id and i.officer_level = ?'
                .' and i.status in (?, ?, ?) and i.inspection_date between ? and ?) then 1 else 0 end) as inspected',
                [UserLevel::Cluster->value, InspectionStatus::Draft->value, InspectionStatus::Submitted->value, InspectionStatus::Unlocked->value, $p['from'], $p['to']])
            ->get()->keyBy('cluster_id');
        $notInspected = $schoolCounts->map(fn ($r) => ['total' => (int) $r->total, 'visited' => (int) $r->inspected, 'left' => (int) $r->total - (int) $r->inspected]);
        $is = [
            'online' => fn ($c) => ($u = $crccs->get($c->id)) && isset($online[$u->id]),
            'near' => fn ($c) => ($u = $crccs->get($c->id)) && isset($near[$u->id]),
            // 11-12-2026 (round 17, user request "Not inspected removed"): no Not inspected chip
        ];
        $showCounts = ['all' => $clusters->count()] + collect($is)->map(fn ($test) => $clusters->filter($test)->count())->all();
        $f['show'] = array_key_exists((string) $request->query('show'), $is) ? (string) $request->query('show') : 'all';
        $allClusters = $clusters;
        // 11-12-2026 (round 17, user request "Total Cluster, Registered Cluster User, Total School, Video Call Percentage, Total
        // Block (if more than one district); tabs district-wise and Total"): the figures of the search, in total and per
        // district (no new query). Video call % = CRCCs with a completed call in the period / registered CRCCs.
        $districtOfBlock = $blocks->pluck('district_id', 'id');
        $figures = function ($cs, string $label) use ($crccs, $callCounts, $notInspected) {
            $reg = $cs->map(fn ($c) => $crccs->get($c->id))->filter();

            return [
                'label' => $label,
                'blocks' => $cs->pluck('block_id')->unique()->count(),
                'clusters' => $cs->count(),
                'crccs' => $reg->count(),
                'called' => $reg->filter(fn ($u) => ($callCounts[$u->id] ?? 0) > 0)->count(),
                'schools' => $cs->sum(fn ($c) => $notInspected->get($c->id)['total'] ?? 0),
                'visited' => $cs->sum(fn ($c) => $notInspected->get($c->id)['visited'] ?? 0),
            ];
        };
        $scopes = ['all' => $figures($allClusters, 'Total')];
        if ($districts->count() > 1) {
            foreach ($districts as $d) {
                $scopes['d'.$d->id] = $figures($allClusters->filter(fn ($c) => (int) ($districtOfBlock[$c->block_id] ?? 0) === $d->id), $d->label);
            }
        }
        if ($f['show'] !== 'all') {
            $clusters = $clusters->filter($is[$f['show']])->values();
        }
        // Inside each block: the CRCC online with an inspection to verify, then clusters with a completed inspection
        // (newest first), then the rest by name
        $clusters = $clusters->sortBy(function ($c) use ($crccs, $online, $unverified, $stats) {
            $crccId = $crccs->get($c->id)?->id;
            $last = $stats->get($c->id)?->last_date;
            $rank = ($crccId && isset($online[$crccId]) && $unverified->has($c->id)) ? 0 : ($last ? 1 : 2);

            return [$rank, $last ? -strtotime((string) $last) : 0, $c->name];
        })->values();

        return view('vsk.clusters', [
            'districts' => $districts,
            'blocks' => $blocks,
            'byBlock' => $clusters->groupBy('block_id'),
            'crccs' => $crccs,
            'stats' => $stats,
            'calls' => $calls,
            'callCounts' => $callCounts,
            'lastCalls' => $lastCalls,
            'online' => $online,
            'near' => $near,
            'todayLists' => $todayLists,
            // 11-12-2026 (round 19): today's CRCC inspections for the school-list colours (Inspecting / Submitted)
            'todayInsp' => $crccs->isEmpty() ? collect() : \App\Support\VskMonitor::inspections($crccs->pluck('id')->unique()->values())['by_school'],
            'unverified' => $unverified,
            'filters' => $f,
            'showCounts' => $showCounts,
            'notInspected' => $notInspected,
            'scopes' => $scopes,
            // 10-12-2026 (round 11, user request "Clusters & CRCCs: total schools and total unique schools visited"): this
            // month, so Schools = Visited + Not inspected
            'totalSchools' => $allClusters->sum(fn ($c) => $notInspected->get($c->id)['total'] ?? 0),
            'visitedSchools' => $allClusters->sum(fn ($c) => $notInspected->get($c->id)['visited'] ?? 0),
            'totals' => [
                'clusters' => $allClusters->count(),
                'crccs' => $allClusters->filter(fn ($c) => $crccs->has($c->id))->count(),
                'online' => count($online),
            ],
        ]);
    }

    /**
     * 09-12-2026 (user request "Clusters & CRCCs: Inspections opens a popup list"): the last CRCC inspections of one cluster
     * or one block (HTML for the shared popup, vsk-calls.js). The area must lie in the VSK user's districts, else 404.
     */
    public function inspectionsPopup(Request $request)
    {
        $user = $request->user();
        $districtIds = $this->districtIds($user);
        $cluster = $request->integer('cluster') ?: null;
        $block = $request->integer('block') ?: null;
        $area = $cluster
            ? Cluster::query()->join('blocks', 'blocks.id', '=', 'clusters.block_id')->whereIn('blocks.district_id', $districtIds)
                ->where('clusters.id', $cluster)->first(['clusters.id', 'clusters.name', 'clusters.code', 'clusters.block_id', 'blocks.district_id'])
            : ($block ? Block::query()->whereIn('district_id', $districtIds)->whereKey($block)->first(['id', 'name', 'code', 'district_id']) : null);
        abort_unless($area, 404);

        $rows = $this->j->reportInspections($user)
            ->join('schools', 'schools.id', '=', 'inspections.school_id')
            ->leftJoin('users as o', 'o.id', '=', 'inspections.officer_id')
            ->where('inspections.officer_level', UserLevel::Cluster->value)
            ->where('inspections.status', '!=', InspectionStatus::Cancelled->value)
            ->when($cluster, fn ($q) => $q->where('inspections.cluster_id', $area->id), fn ($q) => $q->where('inspections.block_id', $area->id))
            ->select(['inspections.id', 'inspections.status', 'inspections.inspection_date', 'inspections.officer_id',
                'schools.name as school_name', 'schools.udise_code as school_udise', 'o.name as officer_name',
                // 11-12-2026 (round 13): turned into the start / submit distance from the school (never shown as coordinates)
                'inspections.start_lat', 'inspections.start_lng', 'inspections.submit_lat', 'inspections.submit_lng', 'schools.latitude as school_lat', 'schools.longitude as school_lng'])
            ->selectSub(fn ($q) => $q->from('inspection_verifications as iv')->whereColumn('iv.inspection_id', 'inspections.id')
                ->where('iv.user_id', $user->id)->where('iv.status', InspectionVerification::SUBMITTED)->selectRaw('count(*)'), 'verified')
            ->orderByDesc('inspections.inspection_date')->orderByDesc('inspections.id')->limit(self::POPUP_LIST)->get();
        foreach ($rows as $r) {
            $r->setAttribute('start_m', \App\Support\VskMonitor::metres($r->start_lat, $r->start_lng, $r->school_lat, $r->school_lng));
            $r->setAttribute('submit_m', \App\Support\VskMonitor::metres($r->submit_lat, $r->submit_lng, $r->school_lat, $r->school_lng));
        }

        return response()->view('vsk.partials.inspections-popup', [
            'rows' => $rows,
            'startRadius' => \App\Support\StartRadius::radiusFor(),
            'fullList' => route('inspections.area', array_filter(['district_id' => $area->district_id,
                'block_id' => $cluster ? $area->block_id : $area->id, 'cluster_id' => $cluster ? $area->id : null])),
        ])->header('Cache-Control', 'no-store');
    }

    /**
     * 10-12-2026 (round 6, user request "VSK: school and CRCC within the radius displayed on a map"): the Near map. The
     * schools of the CRCCs' Today's Schools (and today's inspections), each pin with its CRCC; a CRCC online within the
     * near radius (CallNearness) is drawn ON THE SCHOOL's pin with the distance. The CRCC's own coordinates are never
     * sent (CLAUDE.md rule 16). Data from mapData() (polled every 60 s).
     */
    public function map(Request $request)
    {
        $data = $this->nearMapData($request->user());
        $first = collect($data['schools'])->first();
        $cfg = [
            'tiles' => config('inspection.map.tiles'), 'attribution' => config('inspection.map.attribution'),
            'center' => $first ? [$first['lat'], $first['lng']] : [26.2, 92.9], 'zoom' => $first ? 11 : 7,
            'dataUrl' => route('vsk.map-data'),
            'storeUrl' => route('vsk-calls.store'),
            'platform' => \App\Models\VideoCallSetting::current()->default_platform,
            'oneTap' => \App\Models\VideoCallSetting::current()->default_platform === 'jitsi' || app(\App\Services\GoogleMeetService::class)->connected(),
            'deskUrl' => route('vsk.desk'),
            ...MapController::layerConfig(config('inspection.map.school_layer')),
        ];

        return view('vsk.map', ['cfg' => $cfg, 'data' => $data]);
    }

    /** JSON for the Near map (school coordinates only, never a CRCC's). */
    public function mapData(Request $request)
    {
        return response()->json($this->nearMapData($request->user()));
    }

    /** @return array{radius: ?int, office: bool, schools: list<array>, near: list<array>, crccs: int, online: int} */
    private function nearMapData(User $user): array
    {
        $districtIds = $this->districtIds($user);
        $clusters = Cluster::query()->join('blocks', 'blocks.id', '=', 'clusters.block_id')->whereIn('blocks.district_id', $districtIds)
            ->get(['clusters.id', 'clusters.name', 'clusters.code'])->keyBy('id');
        $crccs = $this->crccs($clusters->keys());
        $crccIds = $crccs->pluck('id');
        $online = UserPresence::onlineIds($crccIds);
        $todayLists = \App\Support\CrccTodaySchools::for($crccIds);
        $openCalls = $this->openCalls($user, $crccIds);
        $near = \App\Support\CallNearness::for($crccIds, $openCalls['by_crcc_school'], $todayLists);
        $todayInsp = \App\Support\VskMonitor::inspections($crccIds);
        $byId = $crccs->keyBy('id');
        // 11-12-2026 (round 15, user request "map: if near the school a different colour, and the distance"): how far each
        // online CRCC is from the school they are inspecting / the nearest of their list (distance only, never coordinates)
        $locs = \App\Support\VskMonitor::locations(array_intersect_key($online, $crccIds->flip()->all()), $todayLists, $todayInsp['by_crcc']);

        // school id => the CRCCs with it today (list or inspection)
        $owners = [];
        foreach ($todayLists as $cid => $rows) {
            foreach ($rows as $r) {
                $owners[$r->school_id][$cid] = ['status' => $r->status];
            }
        }
        foreach ($todayInsp['by_school'] as $ins) {
            $owners[$ins->school_id][$ins->officer_id] = ($owners[$ins->school_id][$ins->officer_id] ?? []) + ['status' => 'pending'];
            $owners[$ins->school_id][$ins->officer_id]['insp'] = $ins->status === InspectionStatus::Draft ? 'started' : 'submitted';
        }
        foreach ($near as $cid => $n) {
            $owners[$n['school_id']][$cid] = ($owners[$n['school_id']][$cid] ?? ['status' => 'pending']);
        }
        $schools = \App\Models\School::query()->whereIn('id', array_keys($owners))->whereNotNull('latitude')->whereNotNull('longitude')
            ->get(['id', 'name', 'udise_code', 'latitude', 'longitude']);

        $out = [];
        foreach ($schools as $s) {
            $people = [];
            foreach ($owners[$s->id] as $cid => $o) {
                $u = $byId->get($cid);
                if (! $u) {
                    continue;
                }
                $n = $near[$cid] ?? null;
                $here = $n && (int) $n['school_id'] === (int) $s->id;
                $loc = $locs[$cid] ?? null;
                $away = ! $here && isset($online[$cid]) && $loc && $loc['m'] !== null && (int) ($loc['school_id'] ?? 0) === (int) $s->id ? (int) $loc['m'] : null;
                $people[] = ['key' => $u->getRouteKey(), 'name' => $u->name, 'cluster' => $clusters->get($u->cluster_id)?->name,
                    'online' => isset($online[$cid]), 'near_m' => $here ? (int) $n['m'] : null, 'away_m' => $away,
                    'status' => $o['status'] ?? null, 'insp' => $o['insp'] ?? null];
            }
            usort($people, fn ($a, $b) => [$a['near_m'] === null, ! $a['online']] <=> [$b['near_m'] === null, ! $b['online']]);
            $out[] = ['key' => $s->getRouteKey(), 'name' => $s->name, 'udise' => $s->udise_code,
                'lat' => (float) $s->latitude, 'lng' => (float) $s->longitude,
                'near' => collect($people)->contains(fn ($p) => $p['near_m'] !== null),
                'inspecting' => collect($people)->contains(fn ($p) => $p['insp'] === 'started'), 'crccs' => $people];
        }
        usort($out, fn ($a, $b) => [! $a['near'], $a['name']] <=> [! $b['near'], $b['name']]);
        $nearList = collect($near)->filter(fn ($n, $cid) => isset($online[$cid]) && $byId->has($cid))->sortBy('m')
            ->map(fn ($n, $cid) => ['key' => $byId[$cid]->getRouteKey(), 'name' => $byId[$cid]->name, 'school' => $n['school'],
                'school_key' => \App\Models\School::routeKeyFor($n['school_id']), 'm' => (int) $n['m']])->values()->all();

        return [
            'radius' => \App\Models\VideoCallSetting::current()->nearRadius(),
            'office' => \App\Models\SessionSetting::inOfficeHours(),
            'schools' => $out,
            'near' => $nearList,
            'crccs' => $crccs->count(),
            'online' => count(array_intersect_key($online, $crccIds->flip()->all())),
            'updated' => now()->format('h:i A'),
        ];
    }

    /**
     * 10-12-2026 (user request "Video call schedule: CRCC and school, remove inspection wise"): the schools of a CRCC's
     * cluster for the schedule popup (vsk-calls.js fills "Other schools of the cluster" when the CRCC is chosen; the
     * CRCC's Today's Schools are already in the page). The CRCC must be an active Cluster officer of the VSK user's
     * districts, else 404. JSON: [{key, name, udise, today}].
     */
    public function crccSchools(Request $request, User $user)
    {
        $vsk = $request->user();
        abort_unless($user->level === UserLevel::Cluster && $user->isActive() && $this->j->contains($vsk, $this->j->current($user)), 404);
        $today = \App\Support\CrccTodaySchools::for([$user->id])->get($user->id, collect())->pluck('school_id')->map(fn ($id) => (int) $id)->all();

        $rows = $this->j->schools($user)->where('schools.status', 'active')->orderBy('schools.name')->limit(self::CLUSTER_SCHOOLS_MAX) // round 28b: active schools only
            ->get(['schools.id', 'schools.name', 'schools.udise_code']);

        return response()->json($rows->map(fn ($s) => ['key' => $s->getRouteKey(), 'name' => $s->name, 'udise' => $s->udise_code,
            'today' => in_array((int) $s->id, $today, true)])->values())->header('Cache-Control', 'no-store');
    }

    /** 10-12-2026: at most this many schools of a cluster in the schedule popup. */
    public const CLUSTER_SCHOOLS_MAX = 500;

    /** 11-12-2026 (round 15): the Clusters & CRCCs period tabs (ReportPeriod::LABELS), Monthly by default. */
    public const CLUSTER_PERIODS = ['today', 'month', 'year', 'custom'];

    /** How many inspections the Inspections popup lists (the rest: Inspections in My Area). */
    public const POPUP_LIST = 25;

    /** The VSK user's districts (several since 09-12-2026); none assigned: 403. */
    private function districtIds(User $user): array
    {
        $ids = $user->vskDistrictIds();
        abort_unless($ids, 403, 'No district is assigned to your account. Please ask the State Administrator.');

        return $ids;
    }

    /** The CRCC of each cluster (App\Support\VskCrccs, 11-12-2026), keyed by cluster_id. */
    private function crccs($clusterIds)
    {
        return \App\Support\VskCrccs::crccs($clusterIds);
    }
}
