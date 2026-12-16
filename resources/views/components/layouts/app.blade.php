<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1, viewport-fit=cover">
    <meta name="csrf-token" content="{{ csrf_token() }}">
    <meta name="theme-color" content="#1565c0">
    @include('partials.password-key')
    @include('partials.page-user')
    {{-- Idle sign-out warning (Modification V3): minutes of inactivity before the session ends; 10-12-2026: the idle
         sign-out minutes of Session & Office Hours (IdleLogout) when it is on --}}
    <meta name="session-lifetime" content="{{ (int) (config('session.idle_minutes') ?? config('session.lifetime')) }}">
    <meta name="session-ping" content="{{ route('session.ping') }}">
    <meta name="logout-url" content="{{ route('logout') }}">
    @if (\App\Http\Controllers\PositionController::shares(auth()->user()))@php $oh = \App\Models\SessionSetting::current(); @endphp<meta name="share-position" content="{{ route('me.position') }}" @if ($oh->office_hours) data-office-start="{{ $oh->office_start }}" data-office-end="{{ $oh->office_end }}" @endif>@endif
    <meta name="session-expired-url" content="{{ route('login', ['expired' => 1]) }}">
    @include('partials.seo', ['pageTitle' => $title ?? 'Dashboard'])
    <link rel="icon" type="image/png" href="{{ asset('logo/SSA LOGO.png') }}">
    {{-- 04-12-2026 (Map View): no sidebar; Home + Menu (overlay) in the top bar --}}
    @php
        $noSidebar = isset($noSidebar) && $noSidebar;
    @endphp
    @unless ($noSidebar)
    <script>try { if (localStorage.getItem('si-sidebar') !== 'full') document.documentElement.classList.add('sidebar-mini'); } catch (e) { document.documentElement.classList.add('sidebar-mini'); }</script>
    @endunless
    {{-- 25-11-2026, faster loading: the icon font starts downloading with the page --}}
    <link rel="preload" as="font" type="font/woff2" crossorigin href="{{ \Illuminate\Support\Facades\Vite::asset('node_modules/bootstrap-icons/font/fonts/bootstrap-icons.woff2') }}">
    {{-- 16-12-2026 (round 54, user request "use lazy loading"): the full stylesheet only with video calls or a VSK part on
         the page, else the lighter app-lite (App\Support\PageCss) --}}
    @vite([app(\App\Support\PageCss::class)->forApp(auth()->user()), 'resources/js/app.js'])
    @stack('head')
</head>
{{-- 14-12-2026 (round 31): the unread notice counters follow the bell check (alert-badge.js, alerts.count) --}}
<body @class(['page-no-sidebar' => $noSidebar]) @if (auth()->user()?->can('video_calls')) data-vsk-calls-url="{{ route('vsk-calls.live') }}" @endif>
<x-page-loader />
@php
    $u = auth()->user();
    $pageIcon = $icon ?? null; // 11-12-2026: the page title icon (the nav loops below reuse $icon)
    // 25-11-2026: sibling pages merged into one item each (tabs on the pages: <x-page-tabs>); the gate is a closure
    $can = fn (...$p) => fn ($u) => collect($p)->contains(fn ($x) => $u->can($x));
    $nav = [
        ['Dashboard', 'dashboard', 'bi-grid-1x2', 'dashboard', fn ($u) => ! $u->level->isVsk()], // 09-12-2026: VSK opens on the VSK Desk
        ['VSK Desk', 'vsk.desk', 'bi-headset', 'vsk.desk', $can('vsk')], // 09-12-2026
        ['Clusters & CRCCs', 'vsk.clusters', 'bi-diagram-3', 'vsk.clusters', $can('vsk')], // 09-12-2026 (later): the directory, off the Desk
        ['Near Map', 'vsk.map', 'bi-pin-map', 'vsk.map', $can('vsk')], // 10-12-2026 (round 6): schools + CRCCs within the radius
        // 16-12-2026 (round 58, test report L1): not for a Cluster officer the settings give no list (higher officers keep it: they assign)
        \App\Models\DailyDisplaySetting::moduleOn() ? ['Today\'s Schools', 'today.index', 'bi-signpost-2', ['today.index', 'today.assign*'],
            fn ($u) => $u->can('own_lists') && ($u->level !== \App\Enums\UserLevel::Cluster || app(\App\Services\DailySchoolListService::class)->appliesTo($u))] : null, // V14 item 5; 01-12-2026: hidden when the module is off; 04-12-2026: not for the State Admin (no list of their own)
        ['Schools', 'schools.index', 'bi-buildings', ['schools.index', 'schools.show', 'schools.blank-form', 'schools.mine*'], $can('conduct_inspections')], // Find School | My Schools
        // 04-12-2026 (user request): Map View is no longer in the sidebar; it opens from the dashboard "Map view" button
        ['Inspections', $u->can('own_lists') ? 'inspections.mine' : 'inspections.area', 'bi-clipboard-check', ['inspections.mine', 'inspections.area'], fn ($u) => ! $u->level->isVsk() && ($u->can('conduct_inspections') || $u->can('view_reports'))], // Mine | In My Area (the VSK's is lower, round 21)
        ['Reports', $u->can('view_reports') ? 'reports.coverage' : 'reports.ratings', 'bi-bar-chart-line', ['reports.coverage', 'reports.coverage.export*', 'reports.ratings*', 'reports.network*', 'reports.ranking*'], fn ($u) => ! $u->level->isVsk() && ($u->can('view_reports') || $u->can('state_admin'))], // Coverage | Rating (State Admin) | Network Issues
        ['Video Calls', 'vsk-calls.index', 'bi-camera-video', 'vsk-calls.*', $can('video_calls')], // 09-12-2026: VSK and CRCC (Jitsi)
        // 10-12-2026: Video Call Verification report (VSK users, State Admin and State officers)
        // 11-12-2026 (user request "proper icon"): bi-clipboard2-data (a report, not the Video Calls camera)
        ['Call Report', 'reports.vsk-calls', 'bi-clipboard2-data', 'reports.vsk-calls*', fn ($u) => $u->can('view_reports') && ($u->level->isVsk() || $u->level->isStateWide())],
        // 11-12-2026 (round 20, user request "VSK: Inspection menu before the notice and orders")
        ['Inspections', 'inspections.area', 'bi-clipboard-check', ['inspections.mine', 'inspections.area'], fn ($u) => $u->level->isVsk() && $u->can('view_reports')],
        ['Notices & Orders', 'notices.index', 'bi-megaphone', 'notices.*', null], // V14 item 1 (after Reports since 01-12-2026)
        ['Holiday Calendar', 'holidays.index', 'bi-calendar-heart', 'holidays.*', null], // V14 (25-11-2026)
    ];
    $nav = array_values(array_filter($nav)); // 01-12-2026: an item switched off (Today's Schools) is null
    $usersNav = array_values(array_filter([
        $u->can('approve_registrations') ? ['admin.approvals.index', 'admin.approvals.*', 'bi-person-check', 'Pending Approvals', 'pending'] : null,
        $u->can('manage_users') ? ['admin.users.index', 'admin.users.*', 'bi-people', 'User List', null] : null,
        $u->can('manage_users') ? ['admin.mobile-requests.index', 'admin.mobile-requests.*', 'bi-phone', 'Mobile Changes', 'mobile'] : null,
    ]));
    // 25-11-2026: Masters (data) and Admin Settings (settings and monitoring) are separate groups
    // V16 (27-11-2026): District Programmers / Block MIS see the Location and School Master of their area (read-only)
    $mastersNav = $u->can('manage_masters') ? [
        ['admin.locations.index', 'admin.locations.*', 'bi-geo-alt', 'Location Master', null],
        ['admin.constituencies.index', 'admin.constituencies.*', 'bi-bank', 'AC / PC Master', null],
        ['admin.schools.index', 'admin.schools.*', 'bi-building', 'School Master', null],
        ['admin.tlm.index', 'admin.tlm.*', 'bi-box-seam', 'TLM Master', null],
        ['admin.notice-types.index', 'admin.notice-types.*', 'bi-tags', 'Notice Types', null], // 25-11-2026
        ['admin.imports.index', 'admin.imports.*', 'bi-file-earmark-spreadsheet', 'Excel Upload', null],
    ] : ($u->can('view_masters') ? [
        ['admin.locations.index', 'admin.locations.*', 'bi-geo-alt', 'Location Master', null],
        ['admin.schools.index', 'admin.schools.*', 'bi-building', 'School Master', null],
    ] : []);
    // 03-12-2026: the settings by importance (14-12-2026, round 31: no Settings Overview page); duplicates merged (Coverage Settings removed:
    // the coverage report uses the Inspection Rules radius; weekly off days are on the Holiday Calendar)
    $settingsNav = array_values(array_filter([
        $u->can('state_admin') ? ['admin.inspection-rules', 'admin.inspection-rules*', 'bi-shield-lock', 'Inspection Rules', null] : null, // 26-11-2026
        $u->can('state_admin') ? ['admin.video-call-settings', 'admin.video-call-settings*', 'bi-camera-video', 'Video Call Settings', null] : null, // 09-12-2026
        $u->can('state_admin') ? ['admin.session-settings', 'admin.session-settings*', 'bi-hourglass-split', 'Session & Office Hours', null] : null, // 10-12-2026
        $u->can('manage_holidays') ? ['today.settings', 'today.settings*', 'bi-signpost-split', 'Today\'s Schools Settings', null] : null,
        $u->can('manage_masters') ? ['admin.rating.index', 'admin.rating.*', 'bi-star-half', 'Rating Settings', null] : null,
        $u->can('state_admin') ? ['admin.login-report.index', 'admin.login-report.*', 'bi-person-lock', 'Login Monitoring', null] : null,
        $u->can('state_admin') ? ['admin.audit.index', 'admin.audit.*', 'bi-shield-check', 'Audit Log', null] : null,
        // 25-11-2026: local server only (never production; TEST_DATA_CLEANUP)
        $u->can('state_admin') && \App\Services\TestDataCleaner::enabled() ? ['admin.test-data.index', 'admin.test-data.*', 'bi-trash3', 'Clean Test Data', null] : null,
    ]));
    $pendingCount = $u->can('approve_registrations') ? app(\App\Services\ApproverResolver::class)->pendingCountFor($u) : 0;
    $noticeCount = app(\App\Services\NoticeService::class)->unreadCount($u); // V14 item 1
    $alertCount = app(\App\Services\AlertService::class)->unreadCount($u);   // V15: the bell (next-day schools, reminders, list changes)
    $mobileCount = \App\Support\MobileRequestCount::for($u);                 // 04-12-2026: pending mobile number changes (user managers)
    // 25-11-2026: always rendered (hidden at 0) so notice-badge.js can update it live
    $navBadge = ['notices.index' => '<span class="badge rounded-pill text-bg-warning" data-notice-count'.($noticeCount ? '' : ' hidden').'>'.$noticeCount.'</span>'];
    // 09-12-2026: today's open video calls (VSK / CRCC): the Video Calls badge and the "call open now" banner
    $callsDue = $u->can('video_calls') ? \App\Support\VskCallsDue::for($u) : null;
    if ($callsDue && $callsDue['today']) {
        $navBadge['vsk-calls.index'] = '<span class="badge rounded-pill '.($callsDue['live'] ? 'text-bg-success call-badge-live' : 'text-bg-primary').'" title="Video calls today">'.$callsDue['today'].'</span>';
    }
@endphp

{{-- 14-12-2026 (round 31, user request "Sidebar more clean, elegant and attractive for all screens"): brand card, close button
     on phones (and on pages without the sidebar), the Government of Assam footer; styles in app.scss "Sidebar" --}}
<aside class="app-sidebar" aria-label="Main navigation">
    <div class="brand">
        <a href="{{ route('dashboard') }}" class="brand-mark" title="{{ config('app.name') }}"><img src="{{ asset('logo/SSA LOGO.png') }}" alt="Samagra Shiksha Axom" decoding="async"></a>
        <a href="{{ route('dashboard') }}" class="brand-text text-white text-decoration-none" title="{{ config('app.name') }}">{{ config('app.short_name') }}<small>Samagra Shiksha Axom</small></a>
        @unless ($noSidebar)<button type="button" class="sidebar-toggle d-none d-lg-grid" data-sidebar-mini data-mini-tip title="Collapse menu" aria-label="Collapse menu" aria-expanded="true"><i class="bi bi-chevron-double-left"></i></button>@endunless
        <button type="button" @class(['sidebar-close', 'd-lg-none' => ! $noSidebar]) data-toggle-sidebar aria-label="Close menu" title="Close menu"><i class="bi bi-x-lg"></i></button>
    </div>
    {{-- 04-12-2026 (user request): "New inspection" for everyone who inspects, except the State Admin --}}
    @if ($u->can('conduct_inspections') && ! $u->isStateAdmin())
        <div class="sidebar-cta">
            <a href="{{ route('schools.index') }}" class="btn-new" title="New inspection" data-mini-tip><i class="bi bi-plus-lg"></i><span>New inspection</span></a>
        </div>
    @endif
    @php
        $link = fn ($route, $pattern, $icon, $label, $extra = '') => '<a href="'.route($route).'" class="nav-link '.(request()->routeIs($pattern) ? 'active' : '').'" title="'.e($label).'" data-mini-tip><i class="bi '.$icon.'"></i><span>'.e($label).'</span>'.$extra.'</a>';
    @endphp
    <nav class="flex-grow-1 overflow-auto py-1">
        <div class="nav-section">Inspection</div>
        @foreach ($nav as [$label, $route, $icon, $pattern, $perm])
            @if (! $perm || $perm($u)){!! $link($route, $pattern, $icon, $label, $navBadge[$route] ?? '') !!}@endif
        @endforeach

        @if ($usersNav || $mastersNav || $settingsNav)<div class="nav-section">Administration</div>@endif
        {{-- 25-11-2026: Users, Masters and Admin Settings fold away; a group is open while one of its pages is open --}}
        @foreach ([['nav-users', 'Users', 'bi-people', $usersNav], ['nav-masters', 'Masters', 'bi-database', $mastersNav], ['nav-settings', 'Admin Settings', 'bi-gear', $settingsNav]] as [$gid, $glabel, $gicon, $items])
            @continue(empty($items))
            @php $open = collect($items)->contains(fn ($i) => request()->routeIs($i[1])); @endphp
            <button type="button" class="nav-link nav-group-toggle {{ $open ? '' : 'collapsed' }}" data-bs-toggle="collapse" data-bs-target="#{{ $gid }}" aria-expanded="{{ $open ? 'true' : 'false' }}" aria-controls="{{ $gid }}">
                <i class="bi {{ $gicon }}"></i><span>{{ $glabel }}</span>
                @if ($gid === 'nav-users' && $pendingCount + $mobileCount)<span class="badge rounded-pill text-bg-warning">{{ $pendingCount + $mobileCount }}</span>@endif
                <i class="bi bi-chevron-down nav-group-caret"></i>
            </button>
            <div class="collapse nav-group {{ $open ? 'show' : '' }}" id="{{ $gid }}">
                @foreach ($items as [$route, $pattern, $icon, $label, $badge])
                    {!! $link($route, $pattern, $icon, $label, $badge === 'pending' && $pendingCount ? '<span class="badge rounded-pill text-bg-warning">'.$pendingCount.'</span>'
                        : ($badge === 'mobile' && $mobileCount ? '<span class="badge rounded-pill text-bg-warning">'.$mobileCount.'</span>' : '')) !!}
                @endforeach
            </div>
        @endforeach
    </nav>
    {{-- 15-12-2026 (round 47, user request "Logout button sidebar bottom"): outside the scrolling nav, always at the bottom --}}
    <form method="POST" action="{{ route('logout') }}" class="sidebar-signout" data-si-signout>@csrf
        <button type="submit" class="nav-link is-signout" title="Sign out" data-mini-tip><i class="bi bi-box-arrow-right"></i><span>Sign out</span></button></form>
    <div class="sidebar-note"><img src="{{ asset('logo/ASSAM GOVT LOGO.png') }}" alt="" decoding="async" loading="lazy"><span>Government of Assam</span></div>
</aside>

<div class="app-main">
    <header class="app-topbar">
        @if ($noSidebar)
            {{-- 04-12-2026 (user request): a page without the sidebar offers the menu (as an overlay) and the way home --}}
            <button type="button" class="btn btn-light topbar-nav-btn" data-toggle-sidebar aria-label="Open menu" title="Open the menu"><i class="bi bi-list fs-5"></i><span class="d-none d-lg-inline">Menu</span></button>
            <a href="{{ route('dashboard') }}" class="btn btn-light topbar-nav-btn" data-home-link aria-label="Home" title="Go to the home page (dashboard)"><i class="bi bi-house"></i><span class="d-none d-lg-inline">Home</span></a>
            {{-- 04-12-2026 (user request): the logos in the top bar of a page without the sidebar --}}
            <a href="{{ route('dashboard') }}" class="topbar-brand" data-topbar-brand title="{{ config('app.name') }}">
                {{-- 15-12-2026 (round 43): Samagra Shiksha left, Government of Assam right --}}
                <img src="{{ asset('logo/SSA LOGO.png') }}" alt="Samagra Shiksha Axom" decoding="async">
                <img src="{{ asset('logo/ASSAM GOVT LOGO.png') }}" alt="Government of Assam" decoding="async">
                <span class="topbar-brand-text d-none d-md-flex">{{ config('app.short_name') }}<small>Samagra Shiksha Axom</small></span>
            </a>{{-- 04-12-2026 (later, user request): logos with the project name; the page title is for screen readers only --}}
        @else
            <button class="btn btn-light btn-icon d-lg-none" data-toggle-sidebar aria-label="Open menu"><i class="bi bi-list fs-5"></i></button>
        @endif
        @isset($back)
            <a href="{{ $back }}" class="btn btn-light btn-icon" aria-label="Back"><i class="bi bi-arrow-left"></i></a>
        @endisset
        {{-- 11-12-2026 (user request "proper icons"): an optional :icon (bi-…) before the page title --}}
        <h1 class="page-title flex-grow-1">@if ($noSidebar)<span class="visually-hidden">{{ $title ?? 'Dashboard' }}</span>@else{!! $pageIcon ? '<i class="bi '.e($pageIcon).' page-title-ic" aria-hidden="true"></i>' : '' !!}{{ $title ?? 'Dashboard' }}@endif</h1>
        {{ $actions ?? '' }}
        <div class="topbar-right">
            {{-- 04-12-2026 (user request): one notification bell for everything: unread notices, pending approvals and the
                 in-app alerts (were three icons). The badge is the total; alert-badge.js keeps it live (alerts.count). --}}
            @php
                $bellNotices = $u->isStateAdmin() ? 0 : $noticeCount;
                $bellTotal = $alertCount + $bellNotices + $pendingCount + $mobileCount;
            @endphp
            <div class="dropdown" data-alerts data-alerts-url="{{ route('alerts.count') }}" data-bell-alerts="{{ $alertCount }}" data-bell-notices="{{ $bellNotices }}" data-bell-approvals="{{ $pendingCount }}" data-bell-mobile="{{ $mobileCount }}">
                <button type="button" class="topbar-icon" data-bs-toggle="dropdown" data-bs-auto-close="outside" aria-expanded="false" aria-label="Notifications" title="Notifications">
                    <i class="bi bi-bell"></i><span class="dot" data-alert-count @if (! $bellTotal) hidden @endif>{{ $bellTotal > 9 ? '9+' : $bellTotal }}</span>
                </button>
                <div class="dropdown-menu dropdown-menu-end alert-menu">
                    <div class="alert-menu-head"><b>Notifications</b><a href="{{ route('alerts.index') }}" class="text-xs">See all alerts</a></div>
                    <div class="alert-menu-summary" data-alert-summary>
                        @unless ($u->isStateAdmin())
                            <a href="{{ route('notices.index', ['unread' => 1]) }}" class="alert-menu-item is-summary" data-bell-row="notices" @if (! $bellNotices) hidden @endif>
                                <span class="alert-ico is-notice"><i class="bi bi-megaphone"></i></span>
                                <span class="min-w-0 flex-grow-1"><span class="t">Unread notices &amp; orders</span><span class="b">Open the notices you have not read yet</span></span>
                                <span class="alert-pill" data-bell-count="notices">{{ $bellNotices }}</span>
                            </a>
                        @endunless
                        @can('approve_registrations')
                            <a href="{{ route('admin.approvals.index') }}" class="alert-menu-item is-summary" data-bell-row="approvals" @if (! $pendingCount) hidden @endif>
                                <span class="alert-ico is-approval"><i class="bi bi-person-check"></i></span>
                                <span class="min-w-0 flex-grow-1"><span class="t">Pending approvals</span><span class="b">Registrations waiting for you</span></span>
                                <span class="alert-pill" data-bell-count="approvals">{{ $pendingCount }}</span>
                            </a>
                        @endcan
                        @can('manage_users')
                            <a href="{{ route('admin.mobile-requests.index') }}" class="alert-menu-item is-summary" data-bell-row="mobile" @if (! $mobileCount) hidden @endif>
                                <span class="alert-ico is-mobile"><i class="bi bi-phone"></i></span>
                                <span class="min-w-0 flex-grow-1"><span class="t">Mobile number changes</span><span class="b">Requests waiting for your decision</span></span>
                                <span class="alert-pill" data-bell-count="mobile">{{ $mobileCount }}</span>
                            </a>
                        @endcan
                    </div>
                    {{-- 15-12-2026 (round 34): Mark all read / Clear all (alert-badge.js, hidden while there are no alerts) --}}
                    <div class="alert-menu-sub"><span class="flex-grow-1">Alerts</span>
                        <span class="alert-menu-acts" data-alert-acts hidden>
                            <button type="button" class="alert-menu-act" data-alert-readall data-url="{{ route('alerts.read-all') }}"><i class="bi bi-check2-all"></i>Mark all read</button>
                            <button type="button" class="alert-menu-act is-danger" data-alert-clear data-url="{{ route('alerts.clear') }}"><i class="bi bi-trash3"></i>Clear all</button>
                        </span>
                    </div>
                    <div data-alert-items><div class="alert-menu-empty">Loading…</div></div>
                </div>
            </div>
            @php
                $hour = (int) now()->format('G');
                $greet = $hour < 12 ? 'Good morning' : ($hour < 17 ? 'Good afternoon' : 'Good evening');
                $firstName = \Illuminate\Support\Str::of($u->name)->explode(' ')->first();
            @endphp
            <div class="dropdown">
                {{-- Account pill (Modification V3 item 2): photo with status ring, greeting, name and role --}}
                <button class="account-btn" data-bs-toggle="dropdown" aria-expanded="false" aria-label="Account menu for {{ $u->name }}">
                    <span class="account-avatar-wrap"><x-user-avatar :user="$u" class="account-avatar" /><span class="account-online" title="Signed in"></span></span>
                    <span class="account-text d-none d-md-block">
                        <span class="g d-none d-xl-block">{{ $greet }},</span>
                        <span class="n">{{ $u->name }}</span>
                        <span class="r">{{ $u->designation_label ?? 'Officer' }} · {{ $u->level->label() }}</span>
                    </span>
                    <i class="bi bi-chevron-down account-caret d-none d-md-inline"></i>
                </button>
                <div class="dropdown-menu dropdown-menu-end account-menu">
                    <div class="account-head">
                        <x-user-avatar :user="$u" size="lg" />
                        <div class="min-w-0">
                            <div class="account-hi">{{ $greet }}, {{ $firstName }}</div>
                            <div class="account-name text-truncate">{{ $u->name }}</div>
                            <div class="account-role text-truncate">{{ $u->designation_label ?? 'Officer' }}</div>
                            <span class="account-level"><i class="bi bi-diagram-3"></i>{{ $u->level->label() }} level</span>
                        </div>
                    </div>
                    <div class="account-meta">
                        {{-- 04-12-2026 (user request): no state name ("Assam"); State-level users have no area line --}}
                        @if ($area = $u->currentJurisdiction?->areaLabel())<div><i class="bi bi-geo-alt"></i><span class="text-truncate">{{ $area }}</span></div>@endif
                        <div><i class="bi bi-phone"></i><span>+91 {{ $u->mobile }}</span></div>
                    </div>
                    <div class="account-links">
                        <a class="account-link" href="{{ route('profile') }}"><span class="al-icon"><i class="bi bi-person-circle"></i></span><span><b>My Profile</b><small>Photo, details and postings</small></span></a>
                        <a class="account-link" href="{{ route('password.change') }}"><span class="al-icon"><i class="bi bi-key"></i></span><span><b>Change Password</b><small>Keep your account secure</small></span></a>
                        <form method="POST" action="{{ route('logout') }}" data-si-signout>@csrf
                            <button class="account-link is-danger"><span class="al-icon"><i class="bi bi-box-arrow-right"></i></span><span><b>Sign out</b><small>End this session</small></span></button></form>
                    </div>
                    <div class="account-foot"><i class="bi bi-clock-history"></i>Signed in {{ $u->last_login_at?->format('d M Y, h:i A') ?? '—' }}</div>
                </div>
            </div>
        </div>
    </header>

    {{-- 14-12-2026 (round 24, V17 "simple and clean"): <x-layouts.app clean> = the plain white report look (.report-clean) --}}
    <main @class(['app-content', 'report-clean' => ! empty($clean)])>
        @include('partials.flash')
        @if ($callsDue !== null && ! request()->routeIs('vsk-calls.index') && ! $u->level->isVsk())
            {{-- 09-12-2026: always present for CRCC users, so vsk-calls.js can refresh it when a call opens. 09-12-2026 (later,
                 user request "VSK Desk top: 'Video call with … is open now' remove"): not for the VSK user, who books the calls
                 and has them on the Desk (Today's video call schedule, Join & verify) and on Video Calls --}}
            <div id="call-banner-region" data-calls-live>@if ($callsDue['live'])@include('partials.vsk-call-banner', ['call' => $callsDue['live']])@endif</div>
        @endif
        {{ $slot }}
    </main>
</div>
@include('partials.password-prompt')
@include('partials.location-prompt')

<nav class="bottom-nav" aria-label="Quick navigation">
    <a href="{{ route('dashboard') }}" class="{{ request()->routeIs('dashboard') ? 'active' : '' }}"><i class="bi bi-house{{ request()->routeIs('dashboard') ? '-fill' : '' }}"></i>Home</a>
    @can('own_lists'){{-- 03-12-2026: not for the State Admin --}}
    <a href="{{ route('inspections.mine') }}" class="{{ request()->routeIs('inspections.mine') ? 'active' : '' }}"><i class="bi bi-clipboard-check"></i>My Visits</a>
    @endcan
    @if (! $u->isStateAdmin() && $u->can('conduct_inspections')){{-- 04-12-2026: as the sidebar button; 09-12-2026: not for VSK --}}
    <a href="{{ route('schools.index') }}" class="fab" aria-label="New inspection"><i class="bi bi-plus-lg"></i></a>
    @endif
    @can('vsk')
    <a href="{{ route('vsk.desk') }}" class="{{ request()->routeIs('vsk.desk') ? 'active' : '' }}"><i class="bi bi-headset"></i>Desk</a>
    @endcan
    @can('view_reports')
        {{-- 09-12-2026 (user request): Map View one tap away on phones. Area removed from the bottom menu (later the same
             day, user request "Mobile Screen Menu - Area Hide"); Inspections in My Area stays in the side menu. --}}
        @if ($u->level->isVsk()){{-- 10-12-2026 (round 6): the VSK's map is the Near map --}}
        <a href="{{ route('vsk.map') }}" class="{{ request()->routeIs('vsk.map') ? 'active' : '' }}"><i class="bi bi-pin-map{{ request()->routeIs('vsk.map') ? '-fill' : '' }}"></i>Map</a>
        @else
        <a href="{{ route('map.index') }}" class="{{ request()->routeIs('map.*') ? 'active' : '' }}" data-bottom-map><i class="bi bi-geo-alt{{ request()->routeIs('map.*') ? '-fill' : '' }}"></i>Map</a>
        @endif
    @endcan
    <a href="{{ route('profile') }}" class="{{ request()->routeIs('profile') ? 'active' : '' }}"><i class="bi bi-person{{ request()->routeIs('profile') ? '-fill' : '' }}"></i>Profile</a>
</nav>

@if ($callsDue !== null)@include('partials.vsk-call-popup')@endif{{-- 09-12-2026: incoming video call pop-up (vsk-calls.js) --}}
@stack('scripts')
</body>
</html>
