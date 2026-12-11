<?php

namespace App\Http\Controllers;

use App\Enums\InspectionStatus;
use App\Services\ApproverResolver;
use App\Services\JurisdictionService;
use Illuminate\Http\Request;

/** Compact inspector dashboard: daily actions and a short summary (Modification V1). */
class DashboardController extends Controller
{
    public function __invoke(Request $request, JurisdictionService $j, ApproverResolver $approvers)
    {
        $user = $request->user();
        if ($user->level->isVsk()) {
            return redirect()->route('vsk.desk'); // 09-12-2026: VSK users work from the VSK Desk
        }
        $stats = app(\App\Services\DashboardStats::class)->for($user); // cached a minute, refreshed on any change

        // 03-12-2026: the State Admin does not inspect: no "Recent submissions" / "Continue where you left off", graphs instead
        // 03-12-2026 (later): the Top 10 drill-down report (District → Block → Cluster) opens on the districts; it moves by AJAX
        // (DashboardTopController). ?top_level= / ?top_district= / ?top_block= open it at another view (direct links).
        // 04-12-2026 (user request): the District Programmer and the Block MIS get the graphs too (no welcome banner),
        // over their own district / block; the Top 10 opens on their child level
        // 05-12-2026 (user request): the State Admin's District / Block view (?view_district=&view_block=): the dashboard of that
        // area's District Programmer / Block MIS, in their layout (DashboardCharts::areaViewer(), a stand-in viewer)
        // 05-12-2026 (later, user request): also a cluster (?view_cluster=), and the picker works by AJAX (filter-partial.js, #dashMain)
        $areaView = \App\Services\DashboardCharts::areaViewer($user, $request->integer('view_district') ?: null, $request->integer('view_block') ?: null, $request->integer('view_cluster') ?: null);
        // 04-12-2026 (later, user request): the Year / month (?year=2026&month=11, month=all = the whole year); 05-12-2026
        // (later, user request): every graph dashboard (State Admin, District Programmer, Block MIS) has the State Admin's
        // design and period bar, over the viewer's own area
        $period = \App\Services\DashboardCharts::adminPeriod($request->integer('year') ?: null, $request->query('month') === 'all' ? 'all' : ($request->integer('month') ?: null));
        if ($areaView) {
            [$viewer, $viewQuery] = $areaView;
            $charts = app(\App\Services\DashboardCharts::class)->withViewQuery($viewQuery)
                ->for($viewer, ['level' => \App\Services\DashboardCharts::defaultTop($viewer)], $period);
        } else
        $charts = \App\Services\DashboardCharts::allowed($user) ? app(\App\Services\DashboardCharts::class)->for($user, [
            'level' => (string) $request->query('top_level', \App\Services\DashboardCharts::defaultTop($user)),
            'district_id' => $request->integer('top_district') ?: null,
            'block_id' => $request->integer('top_block') ?: null,
        ], $period) : null;

        $drafts = $charts ? collect() : $user->inspections()->with('school')
            ->whereIn('status', [InspectionStatus::Draft, InspectionStatus::Unlocked])
            ->latest('updated_at')->take(5)->get(); // 04-12-2026 (user request): at most 5

        $recent = $charts ? collect() : $user->inspections()->with('school')
            ->where('status', InspectionStatus::Submitted)
            ->latest('submitted_at')->take(5)->get();

        $pending = $user->can('approve_registrations') ? $approvers->pendingCountFor($user) : 0;

        // New Module 2: the officer's published (or completed) plan for today (none while the module is off, 08-12-2026)
        $todayPlan = ! \App\Models\InspectionStartSetting::schedulesOn() ? null : \App\Models\InspectionSchedule::query()->where('officer_id', $user->id)->where('schedule_date', today()->toDateString())
            ->whereIn('status', [\App\Enums\ScheduleStatus::Published, \App\Enums\ScheduleStatus::Completed])->with('items.school:id,name', 'creator:id,name')->first();

        // V14 item 1: the latest notices addressed to the officer (unread first); the State Admin sees the latest sent ones
        $noticesSent = $user->isStateAdmin();
        $notices = $noticesSent
            ? \App\Models\Notice::query()->with('creator:id,name')->withCount(['reads as read_count' => fn ($r) => $r->whereNotNull('read_at')])
                ->orderByDesc('notice_date')->orderByDesc('id')->take(5)->get() // 04-12-2026: at most 5
            : \App\Models\Notice::query()->for($user)
                ->with(['reads' => fn ($r) => $r->where('user_id', $user->id), 'creator:id,name'])
                ->orderByDesc('notice_date')->orderByDesc('id')->take(8)->get()
                ->sortBy(fn ($n) => $n->reads->first()?->read_at ? 1 : 0)->values()->take(5);
        $noticeUnread = app(\App\Services\NoticeService::class)->unreadCount($user); // cached 60 s

        // 25-11-2026: "Latest notices" news ticker at the top: only the newest live notice (published, not expired)
        // 30-11-2026: hidden unless DASHBOARD_TICKER=true (no query then)
        $ticker = ! config('inspection.dashboard_ticker') ? collect() : ($noticesSent
            ? \App\Models\Notice::query()->where('status', 'published')
                ->where(fn ($w) => $w->whereNull('expires_on')->orWhere('expires_on', '>=', today()->toDateString()))
            : \App\Models\Notice::query()->for($user)->with(['reads' => fn ($r) => $r->where('user_id', $user->id)]))
            ->where('show_on_home', true) // ticked "Show in Latest Notice on the homepage"
            // 25-11-2026: the newest pinned Latest Notification first, whatever its date; else the newest ticked one
            ->with('creator:id,name')->orderByRaw('pinned_at is null')->orderByDesc('pinned_at')->orderByDesc('notice_date')->orderByDesc('id')->take(1)->get();

        // 25-11-2026: Calendar & Notices, this month's holidays (all types) and the next ones
        $holidays = app(\App\Services\HolidayCalendar::class);
        $holidayDistrict = $holidays->districtOf($user);
        $calendar = [
            'month' => today()->startOfMonth(),
            'byDate' => $holidays->between(today()->startOfMonth(), today()->endOfMonth(), $holidayDistrict)->groupBy('date'),
            'weeklyOff' => $holidays->weeklyOff(app(\App\Services\DailySchoolListService::class)->settingFor($user)->weekly_off),
            // 25-11-2026: day popup (see a date's holidays; holiday managers add / remove there)
            'service' => $holidays,
            'canManage' => $user->can('manage_holidays'),
            'editableDistricts' => $user->can('manage_holidays') ? $holidays->editableDistricts($user) : collect(),
        ];

        // V14 item 5: Today's schools (generated on the first view of the day)
        $daily = app(\App\Services\DailySchoolListService::class);
        $todaySchools = $user->can('own_lists') && $daily->appliesTo($user) ? $daily->forOfficer($user) : null; // 04-12-2026: never for the State Admin
        $todayDrafts = $todaySchools ? $daily->openDrafts($user, $todaySchools['rows']->where('status', 'pending')->pluck('school_id')) : collect(); // 25-11-2026
        // 04-12-2026 (user request): Today's schools 5 per page (was 10) (?ts_page=); the heading still counts every school
        $tsAll = $todaySchools ? $todaySchools['rows']->whereIn('status', ['pending', 'visited', 'skipped'])->values() : collect();
        $tsPage = new \Illuminate\Pagination\LengthAwarePaginator(
            $tsAll->forPage($p = \Illuminate\Pagination\Paginator::resolveCurrentPage('ts_page'), 5)->values(), $tsAll->count(), 5, $p,
            ['path' => route('dashboard'), 'pageName' => 'ts_page', 'fragment' => 'today-schools'],
        );

        // 10-12-2026 (user request "Cluster user: today's scheduled call list on the dashboard"): the CRCC's video calls of
        // today with a VSK user (not cancelled), by time; Join when the call is open
        $todayCalls = $user->level === \App\Enums\UserLevel::Cluster
            ? \App\Models\VskCall::query()->where('crcc_user_id', $user->id)->where('status', '!=', \App\Models\VskCall::CANCELLED)
                ->whereBetween('scheduled_at', [today()->startOfDay(), today()->endOfDay()])
                ->with(['vsk:id,name,level,mobile,gender,photo_path', 'school:id,name,udise_code', 'inspection:id,school_id', 'inspection.school:id,name,udise_code'])
                ->orderBy('scheduled_at')->get()
            : null;

        return view('dashboard', compact('user', 'stats', 'drafts', 'recent', 'pending', 'todayPlan', 'notices', 'noticesSent', 'noticeUnread', 'ticker', 'todaySchools', 'todayDrafts', 'calendar', 'charts', 'tsAll', 'tsPage', 'todayCalls') + [
            'jurisdiction' => $j->current($user)?->loadMissing('district', 'block', 'cluster'), // 04-12-2026: no state name shown (areaLabel)
            // 05-12-2026: the District / Block picker (State Admin): districts, and the blocks of the district in view
            'areaView' => $areaView ? ['query' => $areaView[1], 'label' => $areaView[2], 'kind' => $areaView[3]] : null,
            'areaPick' => $user->isStateAdmin() ? [
                'districts' => \App\Models\District::query()->orderBy('name')->get(['id', 'code', 'name']),
                'district' => $did = $areaView[1]['view_district'] ?? null,
                'blocks' => $did ? \App\Models\Block::query()->where('district_id', $did)->orderBy('name')->get(['id', 'code', 'name']) : collect(),
                'block' => $bid = $areaView[1]['view_block'] ?? null,
                'clusters' => $bid ? \App\Models\Cluster::query()->where('block_id', $bid)->orderBy('name')->get(['id', 'code', 'name']) : collect(),
                'cluster' => $areaView[1]['view_cluster'] ?? null,
            ] : null,
        ]);
    }
}
