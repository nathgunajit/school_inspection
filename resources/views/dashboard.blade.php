<x-layouts.app title="Dashboard">
    {{-- 25-11-2026: Map view button (opens the Map View at the map) --}}
    {{-- 05-12-2026 (later, user request "VIEW filter on the header top"): the State Admin's District / Block / Cluster picker
         sits in the top bar (its own AJAX region #dashView, swapped with #dashMain by filter-partial.js) --}}
    @if ($areaPick || $user->can('view_reports'))
        <x-slot:actions>
            @if ($areaPick)@include('dashboard.partials.area-view-bar')@endif
            @can('view_reports')
                {{-- 09-12-2026 (user request "Mobile Screen - Top Map View Hide"): desktop / large tablet only; phones use Map in the bottom menu --}}
                <a href="{{ route('map.index') }}#mapCard" class="btn btn-primary d-none d-lg-inline-flex" data-map-view><i class="bi bi-map"></i><span>Map view</span></a>
            @endcan
            @can('state_admin'){{-- 09-12-2026: the State Admin adds a user of any type (VSK included) --}}
                <a href="{{ route('admin.users.create') }}" class="btn btn-soft-primary dash-topbtn"><i class="bi bi-person-plus"></i><span>Add user</span></a>
            @endcan
        </x-slot:actions>
    @endif
    {{-- 14-12-2026 (round 27, user request "Dashboard only comparison of inspected schools and VSK video calls, monthly, weekly
         and yearly; unnecessary reporting removed"): the graph dashboards show only the comparison (DashboardComparison) --}}
    @if ($compare)
        @include('dashboard.partials.compare', ['cp' => $compare])
    @else
        @php
            $hour = now()->hour;
            $greet = $hour < 12 ? 'Good morning' : ($hour < 17 ? 'Good afternoon' : 'Good evening');
            $first = \Illuminate\Support\Str::of($user->name)->before(' ');
            // 03-12-2026: the State Admin has no My Inspections: the tiles open In My Area (all inspections)
            $mineUrl = fn ($q = []) => $user->can('own_lists') ? route('inspections.mine', $q) : ($user->can('view_reports') ? route('inspections.area', $q) : null);
            // 15-12-2026 (round 35, user requests "CRCC user dashboard Submitted replace This Week Months" and "Dashboard only
            // unique school inspected months, week and today for all users"): every officer sees the schools they inspected
            // Today / This week / This month (distinct schools, submitted) and Drafts; no all-time Submitted tile. Each tile
            // opens My Inspections for that period.
            $todayStr = now()->toDateString();
            $period = fn ($from) => $mineUrl(['from' => $from, 'to' => $todayStr]);
            $cards = [
                // 10-12-2026 (round 6, user request "figures more clear, short text"): one-word tile labels
                ['Schools', $stats['schools'], 'bi-building', 'primary',
                    $user->can('conduct_inspections') ? route('schools.index') : null, $stats['schools_inspected_month'].' inspected this month'],
                ['Today', $stats['today'], 'bi-calendar-check', 'primary', $period($todayStr), 'schools inspected'],
                ['This week', $stats['week'], 'bi-calendar-week', 'info',
                    $period(now()->startOfWeek(\Carbon\Carbon::MONDAY)->toDateString()), 'schools inspected'],
                ['This month', $stats['month'], 'bi-bar-chart-line', 'success', $period(now()->startOfMonth()->toDateString()), 'schools inspected'],
                ['Drafts', $stats['my_drafts'], 'bi-pencil-square', 'warning', $mineUrl(['status' => 'draft'])],
                // 04-12-2026 (user request): no "Pending approvals" tile (it is in the notification bell)
            ];
            // 25-11-2026: quick links in the welcome banner, by permission
            $quick = array_filter([
                $user->can('own_lists') && \App\Models\DailyDisplaySetting::moduleOn() ? ["Today's schools", route('today.index'), 'bi-signpost-2', null] : null,
                ['Notices', route('notices.index'), 'bi-megaphone', 'notices'], // 25-11-2026: live counter (notice-badge.js)
                ['Holidays', route('holidays.index'), 'bi-calendar-heart', null],
            ]);
        @endphp

        @if ($ticker->isNotEmpty())
            @include('dashboard.partials.ticker')
        @endif

        {{-- Welcome banner (officers; 14-12-2026, round 27: the graph dashboards use dashboard.partials.compare) --}}
        <section class="dash-hero">
            <div class="dash-hero-pattern" aria-hidden="true"><i class="bi bi-mortarboard"></i><i class="bi bi-book"></i><i class="bi bi-building"></i></div>
            <div class="dash-hero-body">
                <div class="min-w-0">
                    <div class="dash-date"><i class="bi bi-calendar3 me-1"></i>{{ now()->format('l, d F Y') }}</div>
                    <h2 class="dash-title">{{ $greet }}, {{ $first }}</h2>
                    <div class="dash-sub"><i class="bi bi-geo-alt me-1"></i>{{ $jurisdiction?->areaLabel() ?: $user->level->label() }}@if ($xc = max(0, count($user->clusterIds()) - 1)) · +{{ $xc }} extra {{ \Illuminate\Support\Str::plural('cluster', $xc) }}@endif</div>
                    <nav class="dash-hero-actions" aria-label="Quick links">
                        @foreach ($quick as [$qLabel, $qHref, $qIcon, $qBadge])
                            <a href="{{ $qHref }}" class="dash-hero-pill"><i class="bi {{ $qIcon }}"></i>{{ $qLabel }}@if ($qBadge === 'notices')<span class="badge rounded-pill text-bg-warning" data-notice-count @if (! $noticeUnread) hidden @endif>{{ $noticeUnread }}</span>@elseif ($qBadge)<span class="badge rounded-pill text-bg-warning">{{ $qBadge }}</span>@endif</a>
                        @endforeach
                    </nav>
                </div>
                @can('conduct_inspections')
                    <a href="{{ route('schools.index') }}" class="dash-hero-btn"><i class="bi bi-plus-lg"></i>Start inspection</a>
                @endcan
            </div>
        </section>

        {{-- Key figures --}}
        <div class="row g-3 mb-4">
            @foreach ($cards as $card)
                @php [$label, $value, $icon, $tone, $href] = $card; $hint = $card[5] ?? null; @endphp
                <div class="{{ $loop->first ? 'col-12 col-md-4' : 'col-6 col-md-4' }} col-xl">
                    <a @if ($href) href="{{ $href }}" @endif class="kpi-card kpi-{{ $tone }} {{ $href ? '' : 'is-static' }}">
                        <span class="kpi-icon"><i class="bi {{ $icon }}"></i></span>
                        <span class="kpi-body"><span class="kpi-value">{{ $value }}</span><span class="kpi-label">{{ $label }}</span>@if ($hint)<span class="kpi-hint">{{ $hint }}</span>@endif</span>
                    </a>
                </div>
            @endforeach
        </div>

        {{-- 25-11-2026: work on the left, Calendar & Notices in the right rail (officers; the graph dashboards are dashboard.partials.compare since 14-12-2026) --}}
        <div class="row g-4">
            <div class="col-xl-8">
                <div class="dash-stack dash-stack-fill">
                    {{-- V14 item 5: Today's schools --}}
                    @if ($todaySchools)
                        <div class="dash-panel dash-panel-flex tone-success" id="today-schools">
                            <div class="dash-panel-head">
                                <h3><i class="bi bi-signpost-2"></i>Today's schools</h3>
                                @if ($todaySchools['state'] === 'list')<span class="dash-count">{{ $tsAll->where('status', 'visited')->count() }} of {{ $tsAll->count() }} visited</span>@endif
                                <a href="{{ route('today.index') }}">Open <i class="bi bi-arrow-right"></i></a>
                            </div>
                            {{-- 10-12-2026 (user request "CRCC: if every school is inspected, show schools again") --}}
                            @if (! empty($todaySchools['repeated']))
                                <div class="today-alldone mx-3 mt-2"><i class="bi bi-trophy"></i><span><b>All of today's schools are inspected.</b> The next schools were added.</span></div>
                            @endif
                            @if (! empty($todaySchools['refreshed']))
                                <div class="text-xs text-secondary px-3 pt-2"><i class="bi bi-info-circle me-1"></i>List updated after a settings change.</div>
                            @endif
                            @if ($todaySchools['state'] === 'off')
                                <div class="dash-empty"><i class="bi bi-calendar-heart"></i>{{ $todaySchools['reason'] }}. No schools today.</div>
                            @else
                                <div class="dash-panel-body is-5">
                                @forelse ($tsPage as $r)
                                    <a href="{{ route('today.index') }}" class="dash-row">
                                        <span class="plan-no {{ $r->status === 'visited' ? 'is-done' : ($r->status === 'skipped' ? 'is-skipped' : '') }}">{{ $tsPage->firstItem() + $loop->index }}</span>
                                        <span class="flex-grow-1 min-w-0">
                                            <span class="d-block fw-semibold text-sm text-truncate text-body">{{ $r->school->name }}</span>
                                            <span class="d-block text-xs text-secondary">@if ($r->status === 'pending' && ($dr = $todayDrafts->get($r->school_id)))<span class="badge-soft badge-soft-warning">Draft {{ (int) $dr->completion_pct }}%</span> @endif{{ $r->reasonLabel() }} · {{ ['pending' => 'To visit', 'visited' => 'Visited', 'skipped' => 'Not visited'][$r->status] ?? ucfirst($r->status) }}</span>
                                        </span>
                                        <i class="bi bi-chevron-right text-secondary"></i>
                                    </a>
                                @empty
                                    <div class="dash-empty"><i class="bi bi-check2-all"></i>No schools listed for today.</div>
                                @endforelse
                                </div>
                                {{-- 04-12-2026 (user request): 5 per page; the pager sits at the bottom of the box --}}
                                @if ($tsPage->hasPages())<div class="dash-pager px-3 pt-2">{{ $tsPage->onEachSide(1)->links() }}</div>@endif
                            @endif
                        </div>
                    @endif

                    {{-- 10-12-2026 (user request "Cluster user: today's scheduled call list on the dashboard"): the CRCC's video
                         calls of today with a VSK user, by time; Join while the call is open --}}
                    @if ($todayCalls !== null)
                        <div class="dash-panel" id="today-calls">
                            <div class="dash-panel-head">
                                <h3><i class="bi bi-camera-video"></i>Today's video calls</h3>
                                <span class="dash-count">{{ $todayCalls->count() }}</span>
                                @can('video_calls')<a href="{{ route('vsk-calls.index') }}">Open <i class="bi bi-arrow-right"></i></a>@endcan
                            </div>
                            @forelse ($todayCalls as $c)
                                @php
                                    $cSchool = $c->school ?? $c->inspection?->school;
                                    $cDone = $c->status === \App\Models\VskCall::COMPLETED;
                                    $cLive = ! $cDone && $c->isLive();
                                @endphp
                                <div class="dash-row dash-call {{ $cLive ? 'is-live' : '' }} {{ $cDone ? 'is-done' : '' }}">
                                    <span class="dash-row-icon {{ $cDone ? 'bg-success-subtle text-success' : ($cLive ? 'bg-danger-subtle text-danger' : 'bg-primary-subtle text-primary') }}"><i class="bi {{ $cDone ? 'bi-check2' : 'bi-camera-video' }}"></i></span>
                                    <span class="flex-grow-1 min-w-0">
                                        <span class="d-block fw-semibold text-sm text-truncate text-body">{{ $cSchool?->name ?? 'General call' }}</span>
                                        <span class="d-block text-xs text-secondary text-truncate">With {{ $c->vsk?->name }} (VSK) · <x-call-time :at="$c->scheduled_at" :open="! $cDone" /></span>
                                    </span>
                                    @if ($cDone)
                                        <span class="badge-soft badge-soft-success text-nowrap">Completed</span>
                                    @elseif ($c->canJoinNow())
                                        <x-call-btn size="sm" label="Join" :href="route('vsk-calls.join', $c)" target="_blank" rel="noopener" data-no-loader />
                                    @else
                                        <span class="badge-soft badge-soft-primary text-nowrap">Scheduled</span>
                                    @endif
                                </div>
                            @empty
                                <div class="dash-empty"><i class="bi bi-camera-video-off"></i>No video calls scheduled for today.</div>
                            @endforelse
                        </div>
                    @endif


                    <div class="row g-4">
                        {{-- Recent submissions --}}
                        <div class="col-md-6">
                            <div class="dash-panel dash-panel-flex tone-success h-100">
                                <div class="dash-panel-head">
                                    <h3><i class="bi bi-clock-history"></i>Recent submissions</h3>
                                    <a href="{{ route($user->can('own_lists') ? 'inspections.mine' : 'inspections.area') }}">View all <i class="bi bi-arrow-right"></i></a>
                                </div>
                                @forelse ($recent as $r)
                                    <a href="{{ route('inspections.show', $r) }}" class="dash-row">
                                        <span class="dash-row-icon bg-success-subtle text-success"><i class="bi bi-check2"></i></span>
                                        <span class="flex-grow-1 min-w-0">
                                            <span class="d-block fw-semibold text-sm text-truncate text-body">{{ $r->school->name }}</span>
                                            <span class="d-block text-xs text-secondary text-truncate">{{ $r->inspection_no }}</span>
                                        </span>
                                        <span class="text-xs text-secondary text-nowrap">{{ $r->submitted_at?->format('d M') }}</span>
                                    </a>
                                @empty
                                    <div class="dash-empty"><i class="bi bi-inbox"></i>No submitted inspections yet.</div>
                                @endforelse
                            </div>
                        </div>

                        {{-- Drafts --}}
                        <div class="col-md-6">
                            <div class="dash-panel dash-panel-flex h-100">
                                <div class="dash-panel-head">
                                    <h3><i class="bi bi-pencil-square"></i>Continue where you left off</h3>
                                    <a href="{{ route('inspections.mine', ['status' => 'draft']) }}">View all <i class="bi bi-arrow-right"></i></a>
                                </div>
                                @forelse ($drafts as $d)
                                    <a href="{{ route('inspections.step', [$d, 1]) }}" class="dash-row">
                                        <span class="dash-ring" style="--p: {{ (int) $d->completion_pct }}"><span>{{ (int) $d->completion_pct }}%</span></span>
                                        <span class="flex-grow-1 min-w-0">
                                            <span class="d-block fw-semibold text-sm text-truncate text-body">{{ $d->school->name }}</span>
                                            <span class="d-block text-xs text-secondary">UDISE {{ $d->school->udise_code }} · {{ $d->inspection_date->format('d M') }}</span>
                                        </span>
                                        <i class="bi bi-chevron-right text-secondary"></i>
                                    </a>
                                @empty
                                    <div class="dash-empty"><i class="bi bi-check2-all"></i>No drafts pending. You're all caught up.</div>
                                @endforelse
                            </div>
                        </div>
                    </div>
                </div>
            </div>

            {{-- Right rail: Calendar & Notices --}}
            <div class="col-xl-4">
                <div class="dash-stack dash-stack-fill">
                    @include('dashboard.partials.calendar')
                    @include('dashboard.partials.notices')
                </div>
            </div>
        </div>
    @endif {{-- $compare (round 27) --}}
</x-layouts.app>
