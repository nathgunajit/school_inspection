<?php

namespace App\Http\Controllers;

use App\Enums\InspectionStatus;
use App\Enums\UserLevel;
use App\Models\Block;
use App\Models\Cluster;
use App\Models\District;
use App\Models\Notice;
use App\Models\User;
use App\Models\VskCall;
use App\Services\ApproverResolver;
use App\Services\DailySchoolListService;
use App\Services\DashboardCharts;
use App\Services\DashboardComparison;
use App\Services\DashboardStats;
use App\Services\HolidayCalendar;
use App\Services\JurisdictionService;
use App\Services\NoticeService;
use Illuminate\Http\Request;
use Illuminate\Pagination\LengthAwarePaginator;
use Illuminate\Pagination\Paginator;

/**
 * The dashboard (Modification V1).
 * 14-12-2026 (round 27): the State Admin, District Programmer and Block MIS see only DashboardComparison;
 * inspecting officers keep their work dashboard.
 * 14-12-2026 (round 30, user request): dead code from the removed graphs taken out.
 * 14-12-2026 (round 31): the officer figures (DashboardStats) are worked out only for the officer dashboard (the graph
 * dashboard never showed them); the graph dashboard adds the CRCC visits of a day (?day=) and the Top 10.
 */
class DashboardController extends Controller
{
    public function __invoke(Request $request, JurisdictionService $j, ApproverResolver $approvers)
    {
        $user = $request->user();
        if ($user->level->isVsk()) {
            return redirect()->route('vsk.desk'); // 09-12-2026: VSK users work from the VSK Desk
        }
        // 05-12-2026: the State Admin's District / Block / Cluster view (?view_district=&view_block=&view_cluster=)
        $areaView = DashboardCharts::areaViewer(
            $user,
            $request->integer('view_district') ?: null,
            $request->integer('view_block') ?: null,
            $request->integer('view_cluster') ?: null,
        );
        $area = [
            'areaView' => $areaView ? ['query' => $areaView[1], 'label' => $areaView[2], 'kind' => $areaView[3]] : null,
            'areaPick' => $this->areaPick($user, $areaView),
        ];

        if ($areaView || DashboardCharts::allowed($user)) {
            // 16-12-2026 (round 54, user request "use lazy loading"): the page shows core() at once; the donuts, CRCC visits
            // and area table load on scroll (dashboard.part, lazy-parts.js). ?full=1 shows everything inline (no JS, checks).
            $cmp = app(DashboardComparison::class);
            $full = $request->boolean('full');
            $viewer = $areaView[0] ?? $user;
            $view = DashboardComparison::view($request->query('view'));
            $compare = $full ? $cmp->for($viewer, $view, DashboardComparison::day($request->query('day')))
                : $cmp->core($viewer, $view) + ['visits' => ['day' => DashboardComparison::day($request->query('day'))->toDateString()]];

            return view('dashboard', $area + [
                'user' => $user,
                'compare' => $compare,
                'lazyParts' => ! $full,
                'viewQuery' => $areaView[1] ?? [],
            ]);
        }

        $stats = app(DashboardStats::class)->for($user); // cached a minute, refreshed on any change

        return view('dashboard', $area + $this->officerData($user, $stats, $j, $approvers));
    }

    /** The inspecting officer's work dashboard. */
    private function officerData(User $user, array $stats, JurisdictionService $j, ApproverResolver $approvers): array
    {
        // 04-12-2026: at most 5 drafts and 5 submissions
        $drafts = $user->inspections()->with('school')
            ->whereIn('status', [InspectionStatus::Draft, InspectionStatus::Unlocked])
            ->latest('updated_at')->take(5)->get();
        $recent = $user->inspections()->with('school')
            ->where('status', InspectionStatus::Submitted)
            ->latest('submitted_at')->take(5)->get();

        $pending = $user->can('approve_registrations') ? $approvers->pendingCountFor($user) : 0;

        // V14 item 1: the latest notices (unread first); the State Admin sees the latest sent ones
        $noticesSent = $user->isStateAdmin();
        $notices = $noticesSent
            ? Notice::query()->with('creator:id,name')
                ->withCount(['reads as read_count' => fn ($r) => $r->whereNotNull('read_at')])
                ->orderByDesc('notice_date')->orderByDesc('id')->take(5)->get()
            : Notice::query()->for($user)
                ->with(['reads' => fn ($r) => $r->where('user_id', $user->id), 'creator:id,name'])
                ->orderByDesc('notice_date')->orderByDesc('id')->take(8)->get()
                ->sortBy(fn ($n) => $n->reads->first()?->read_at ? 1 : 0)->values()->take(5);
        $noticeUnread = app(NoticeService::class)->unreadCount($user); // cached 60 s

        // 25-11-2026: the "Latest notices" ticker (newest pinned, else newest ticked notice); off unless DASHBOARD_TICKER=true
        $ticker = ! config('inspection.dashboard_ticker') ? collect() : ($noticesSent
            ? Notice::query()->where('status', 'published')
                ->where(fn ($w) => $w->whereNull('expires_on')->orWhere('expires_on', '>=', today()->toDateString()))
            : Notice::query()->for($user)->with(['reads' => fn ($r) => $r->where('user_id', $user->id)]))
            ->where('show_on_home', true)
            ->with('creator:id,name')
            ->orderByRaw('pinned_at is null')->orderByDesc('pinned_at')->orderByDesc('notice_date')->orderByDesc('id')
            ->take(1)->get();

        // 25-11-2026: Calendar & Notices (this month's holidays; holiday managers add / remove in the day popup)
        $holidays = app(HolidayCalendar::class);
        $daily = app(DailySchoolListService::class);
        $calendar = [
            'month' => today()->startOfMonth(),
            'byDate' => $holidays->between(today()->startOfMonth(), today()->endOfMonth(), $holidays->districtOf($user))->groupBy('date'),
            'weeklyOff' => $holidays->weeklyOff(),
            'service' => $holidays,
            'canManage' => $user->can('manage_holidays'),
            'editableDistricts' => $user->can('manage_holidays') ? $holidays->editableDistricts($user) : collect(),
        ];

        // V14 item 5: Today's schools, 5 per page (?ts_page=); never for the State Admin (04-12-2026)
        $todaySchools = $user->can('own_lists') && $daily->appliesTo($user) ? $daily->forOfficer($user) : null;
        $todayDrafts = $todaySchools
            ? $daily->openDrafts($user, $todaySchools['rows']->where('status', 'pending')->pluck('school_id'))
            : collect();
        $tsAll = $todaySchools ? $todaySchools['rows']->whereIn('status', ['pending', 'visited', 'skipped'])->values() : collect();
        $page = Paginator::resolveCurrentPage('ts_page');
        $tsPage = new LengthAwarePaginator($tsAll->forPage($page, 5)->values(), $tsAll->count(), 5, $page,
            ['path' => route('dashboard'), 'pageName' => 'ts_page', 'fragment' => 'today-schools']);

        // 10-12-2026: a Cluster officer's video calls of today with a VSK user (not cancelled), by time
        $todayCalls = $user->level === UserLevel::Cluster
            ? VskCall::query()->where('crcc_user_id', $user->id)->where('status', '!=', VskCall::CANCELLED)
                ->whereBetween('scheduled_at', [today()->startOfDay(), today()->endOfDay()])
                ->with(['vsk:id,name,level,mobile,gender,photo_path', 'school:id,name,udise_code',
                    'inspection:id,school_id', 'inspection.school:id,name,udise_code'])
                ->orderBy('scheduled_at')->get()
            : null;

        return compact('user', 'stats', 'drafts', 'recent', 'pending', 'notices', 'noticesSent',
            'noticeUnread', 'ticker', 'todaySchools', 'todayDrafts', 'calendar', 'tsAll', 'tsPage', 'todayCalls') + [
                'jurisdiction' => $j->current($user)?->loadMissing('district', 'block', 'cluster'),
                'compare' => null,
            ];
    }

    /** 05-12-2026: the State Admin's District / Block / Cluster picker. */
    private function areaPick(User $user, ?array $areaView): ?array
    {
        if (! $user->isStateAdmin()) {
            return null;
        }
        $did = $areaView[1]['view_district'] ?? null;
        $bid = $areaView[1]['view_block'] ?? null;

        return [
            'districts' => District::query()->orderBy('name')->get(['id', 'code', 'name']),
            'district' => $did,
            'blocks' => $did ? Block::query()->where('district_id', $did)->orderBy('name')->get(['id', 'code', 'name']) : collect(),
            'block' => $bid,
            'clusters' => $bid ? Cluster::query()->where('block_id', $bid)->orderBy('name')->get(['id', 'code', 'name']) : collect(),
            'cluster' => $areaView[1]['view_cluster'] ?? null,
        ];
    }
}
