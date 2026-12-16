{{--
    09-12-2026: VSK Verification Desk (VskController::index).
    10-12-2026 (user requests "VSK dashboard more attractive", then "more clean and elegant", choice: light & calm): a white
    header (greeting, Verify next, four quiet stats on one line), the CRCCs online, then CRCC Today's Schools (cards, 8 a
    page, ?ts=), To verify (10 a page, ?tv=), Today's calls (timeline) and Recent verifications. Each row shows one main
    action; the rest is in a "⋯" menu. One chip per row at most (at school > call time > online).
    Ids kept for tests and JS: #vsk-today[data-calls-live] (vsk-calls.js refresh), #vsk-to-verify, #vsk-recent,
    #vsk-calls-panel, #vsk-today-schools, #vsk-schedule-modal.
    10-12-2026 (later, user request "on opening, the VSK understands the work of today for calling and monitoring"): under
    the header, "Today's work": 1 Calls (next call, Join / Schedule a call), 2 Monitor now (CRCCs online, at a school
    first; Video call now; the online avatars moved here), 3 Verify (Verify next, moved from the header). The schedule
    popup asks the CRCC and the school only.
    10-12-2026 (later, user requests "VSK dashboard more attractive, clean and elegant" and "focus on the CRCC Today's
    Schools, Active within the radius or video call the CRCC"; choice: a live spotlight on top): the header gets a soft
    brand band, an icon per stat and "Updated hh:mm"; under it "Live at schools now" (#vsk-live, data-calls-live): one card
    per CRCC within the radius of a Today's School (school, distance, inspection state, Video call / Join); nobody there:
    the online CRCCs with Video call now. CRCC Today's Schools gets tabs (All / At school / Online / Inspection started /
    Not started; vsk-calls.js, [data-ts-tags] from VskController).
    10-12-2026 (later, user request "VSK dashboard like a support system CRM"; choice: help-desk queue): a KPI ribbon with
    Verify next, the CRCC queue (#vsk-today-schools: one row per CRCC, status, inspection, Today's schools progress, next
    call, actions; its schools in a <details>, open for a CRCC at a school), To verify, Today's calls and an Activity feed
    (#vsk-recent: verifications + today's finished calls). The Today's work strip and #vsk-live are gone.
    10-12-2026 (round 6, user requests "no need to verify the school inspection, only video calling", "To verify removed
    from the dashboard", "total CRCCs and logged-in CRCCs", "headings and figures clearer, short text", "online and within
    200 m: instant call"): the KPIs are CRCCs / Logged in / At school / Calls today / Verified (short labels, big
    figures); Verify next and To verify are gone; "Near now" lists the CRCCs online within the radius with Instant call.
    10-12-2026 (round 7, user requests "only the active and online CRCCs, inspection started, with pagination", "Today's list
    as a separate list", "CRCC queue: a clearer name", "Desk like a CRM", "the schedule button is not understood"): the CRCC
    queue becomes Active CRCCs (#vsk-active: online or inspecting today, contact cards, ?ac=); Today's Schools is its own
    list (#vsk-today-schools: one row per school, ?tsf= filter, ?ts=); panel heads get an icon chip; the header button is
    "New call".
    11-12-2026 (round 12, user requests): the button is "New Video Call"; Active CRCCs and Today's Schools 10 a page; the
    Today's Schools table highlights the CRCC (status ring, bold name, At school / Online / Offline pill); each Active CRCC
    card lists the CRCC's Today's Schools (vsk.partials.crcc-today-list, 3 then "+n more"); Activity links "Call Report".
    11-12-2026 (round 15, user requests "Dashboard look like a call centre page", "Active CRCC include Near Now tabs, all list
    view", "all dashboard data auto populated without reloading the url", "phone call icon remove"): a dark call-centre
    header with live counters (#vsk-kpis), Active CRCCs as a list (one row per CRCC) with the tabs All / Near now / Online /
    Inspecting (the Near now panel is now that tab), the Call queue and Activity in the right rail; every panel is a live
    region (data-calls-live, vsk-calls.js: on change + every 60 s); no Phone buttons.
    14-12-2026 (round 21, user requests "Desk clear and elegant, not hassle the background", "Today's Schools background
    identifies the active, inspected, near-by school"): a white header with light KPI tiles, plain white panels; Today's
    Schools colours only Live at school / At school / Inspecting (other rows white); no colour key on Active CRCCs.
--}}
@php
    $me = auth()->user();
    $crccById = $crccs->keyBy('id');
    // the video call popup's CRCC list: online first (marked ●), then by cluster (App\Support\VskCrccs, 11-12-2026)
    $choices = \App\Support\VskCrccs::choices($crccs, $clusterById, $online);
    $satTone = ['satisfactory' => 'badge-soft-success', 'needs_improvement' => 'badge-soft-warning', 'not_satisfactory' => 'badge-soft-danger'];
    $VD = \App\Verification\VerificationDefinition::class;
    $hour = (int) now()->format('G');
    $greet = $hour < 12 ? 'Good morning' : ($hour < 17 ? 'Good afternoon' : 'Good evening');
    $statusTone = ['pending' => 'is-pending', 'visited' => 'is-visited', 'skipped' => 'is-skipped'];
@endphp
<x-layouts.app title="VSK Desk" icon="bi-headset">
    <x-slot:actions>
        <a href="{{ route('vsk.clusters') }}" class="btn btn-light"><i class="bi bi-diagram-3"></i><span class="d-none d-sm-inline">Clusters &amp; CRCCs</span></a>
        <a href="{{ route('vsk-calls.index') }}" class="btn btn-light"><i class="bi bi-camera-video"></i><span class="d-none d-sm-inline">Video calls</span> @if ($totals['upcoming'])<span class="badge rounded-pill text-bg-primary">{{ $totals['upcoming'] }}</span>@endif</a>
    </x-slot:actions>

    @include('vsk.partials.call-errors')

    {{-- 10-12-2026 (user request "VSK dashboard more attractive like a support system CRM"; choice: a help-desk queue): a KPI
         ribbon (Live at school, CRCCs online, Open calls today, Pending verification, Verified this month) with Verify next,
         then the CRCC queue (one row per CRCC with a list today), To verify, and in the right rail Today's calls and the
         Activity feed. The Today's work strip and the separate Live at schools now band are folded into these. --}}
    {{-- 11-12-2026 (round 15): the call-centre header; the counters are a live region (#vsk-kpis) --}}
    <section class="vsk-cc-head mb-3">
        <div class="vsk-cc-top">
            <span class="vsk-cc-ic" aria-hidden="true"><i class="bi bi-headset"></i></span>
            <div class="min-w-0 flex-grow-1">
                <h2 class="vsk-cc-title">VSK Call Centre</h2>
                <div class="vsk-cc-hi">{{ $greet }}, {{ \Illuminate\Support\Str::before($me->name, ' ') }} · {{ now()->format('l, d M') }} · {{ $districts->map->label->implode(' · ') }}</div>
            </div>
            <span class="vsk-cc-live"><span class="vsk-live-dot" aria-hidden="true"></span>Live · <span data-vsk-updated>{{ now()->format('h:i A') }}</span></span>
            {{-- 14-12-2026 (round 23): the New Video Call button (vsk.partials.new-call-btn) --}}
            @if ($choices->isNotEmpty())@include('vsk.partials.new-call-btn')@endif
        </div>
        <div class="vsk-cc-kpis" id="vsk-kpis" data-calls-live>
            <a href="{{ route('vsk.clusters') }}" class="vsk-cc-kpi k-slate"><i class="bi bi-people-fill"></i><b>{{ $crccs->count() }}</b><span>CRCCs</span></a>
            <a href="#vsk-active" class="vsk-cc-kpi k-blue" data-ts-jump="online"><i class="bi bi-broadcast-pin"></i><b>{{ $totals['online'] }}</b><span>Logged in</span></a>
            <a href="#vsk-active" class="vsk-cc-kpi k-green {{ $totals['nearnow'] ? 'is-live' : '' }}" data-ts-jump="nearnow"><i class="bi bi-lightning-charge-fill"></i><b>{{ $totals['nearnow'] }}</b><span>Near now</span></a>
            <a href="#vsk-active" class="vsk-cc-kpi k-amber" data-ts-jump="started"><i class="bi bi-pencil-square"></i><b>{{ $totals['inspecting'] }}</b><span>Inspecting</span></a>
            <a href="#vsk-calls-panel" class="vsk-cc-kpi k-violet"><i class="bi bi-camera-video-fill"></i><b>{{ $todayCalls->count() }}</b><span>Calls today</span></a>
            <a href="#vsk-recent" class="vsk-cc-kpi k-teal"><i class="bi bi-check2-circle"></i><b>{{ $totals['completed_today'] }}</b><span>Completed today</span></a>
        </div>
    </section>

    <div class="row g-3">
        <div class="col-xl-8 d-flex flex-column gap-3">
            {{-- 10-12-2026 (round 7, user requests "only the active and online CRCCs, inspection started, with pagination" and
                 "CRCC queue: a different name, clearer, responsive"): Active CRCCs = online now or inspecting today; one
                 contact card each (at a school green, online blue, inspecting only amber), 10 a page (?ac=, 11-12-2026; was 8) --}}
            {{-- 10-12-2026 (round 8): tabs and pagers of #vsk-active / #vsk-today-schools load in place (filter-partial.js) --}}
            <section class="card vsk-panel vsk-crm" id="vsk-active" data-calls-live data-filter-region data-filter-results data-filter-links>
                @php $inProgress = $todayInsp['by_crcc']->filter(fn ($i) => $i->status === \App\Enums\InspectionStatus::Draft)->count(); @endphp
                <div class="vsk-panel-head"><span class="vsk-ph-ic is-blue" aria-hidden="true"><i class="bi bi-person-badge-fill"></i></span><h3>Active CRCCs</h3><span class="vsk-count">{{ $activePanel->total() }}</span>
                    @if ($inProgress)<span class="ts-insp is-started"><i class="bi bi-pencil-square"></i>{{ $inProgress }} {{ $inProgress === 1 ? 'inspection' : 'inspections' }} in progress</span>@endif
                    <a href="{{ route('vsk.clusters') }}" class="btn btn-sm btn-link px-0 ms-auto">All CRCCs</a></div>
                @if ($activePanel->isEmpty())
                    <div class="vsk-empty"><i class="bi bi-moon-stars"></i>No CRCC online or inspecting now.</div>
                @else
                    <div class="vsk-ts-tabs" role="toolbar" aria-label="Show" data-tab-scope>
                        @foreach (['all' => ['All', 'bi-grid'], 'nearnow' => ['Near now', 'bi-lightning-charge-fill'], 'online' => ['Online', 'bi-broadcast'], 'started' => ['Inspecting', 'bi-pencil-square']] as $tk => [$tl, $ti])
                            <button type="button" class="vsk-ts-tab t-{{ $tk }} {{ $tk === 'all' ? 'is-active' : '' }}" data-ts-filter="{{ $tk }}" aria-pressed="{{ $tk === 'all' ? 'true' : 'false' }}"><i class="bi {{ $ti }}"></i>{{ $tl }}<b>{{ $acCounts[$tk] ?? 0 }}</b></button>
                        @endforeach
                        @if ($nearRadius)<span class="text-xs text-secondary ms-auto align-self-center">Near = within {{ $nearRadius }} m</span>@endif
                    </div>
                    <div class="vsk-empty" data-ts-none hidden>No CRCC on this page matches.</div>
                    {{-- 11-12-2026 (round 15, user request "all are list view, proper design, info display attractive and elegant"):
                         one row per CRCC: who, where, inspection, Today's schools, next call, one action --}}
                    <div class="vsk-ac-list">
                        <div class="vsk-ac-row vsk-ac-head d-none d-lg-grid" aria-hidden="true"><span>CRCC</span><span>Where now</span><span>Inspection</span><span>Today's schools</span><span class="text-end">Call</span></div>
                        @foreach ($activePanel as $ac)
                            @php
                                $rows = $todayLists->get($ac->id, collect());
                                $isOn = isset($online[$ac->id]);
                                $nr = $near[$ac->id] ?? null;
                                $crccCall = $openCalls['by_crcc']->get($ac->id);
                                $qIns = $todayInsp['by_crcc']->get($ac->id);
                                $qStarted = $qIns && $qIns->status === \App\Enums\InspectionStatus::Draft;
                                $qDone = $rows->where('status', 'visited')->count();
                                $qPct = $rows->count() ? round($qDone * 100 / $rows->count()) : 0;
                                $tone = $nr && $isOn ? 'is-near' : ($qStarted ? 'is-inspecting' : ($isOn ? 'is-online' : 'is-off'));
                            @endphp
                            <article class="vsk-ac-row {{ $tone }} {{ $nr && $isOn && $qStarted ? 'is-live' : '' }}" data-ts-tags="{{ $acTags[$ac->id] ?? '' }}">
                                <div class="vsk-ac-who" data-label="CRCC">
                                    <span class="vsk-avatar vsk-ring {{ $nr ? 'is-near' : ($isOn ? 'is-online' : 'is-off') }}"><x-user-avatar :user="$ac" />@if ($isOn)<span class="online-dot" aria-hidden="true"></span>@endif</span>
                                    <div class="min-w-0">
                                        <div class="vsk-ac-name text-truncate">{{ $ac->name }}</div>
                                        <div class="text-xs text-secondary text-truncate">{{ $clusterById->get($ac->cluster_id)?->label }}</div>
                                    </div>
                                </div>
                                <div class="vsk-ac-where" data-label="Where now">
                                    @if ($nr)<x-near-chip :near="$nr" />
                                    @elseif ($isOn)<span class="vsk-pill is-blue"><span class="online-dot" aria-hidden="true"></span>Online</span>
                                    @else<span class="vsk-pill {{ $qStarted ? 'is-amber' : '' }}">{{ $qStarted ? 'Offline · inspecting' : 'Offline' }}</span>@endif
                                    @include('vsk.partials.crcc-where', ['loc' => $locs[$ac->id] ?? null, 'online' => $isOn])
                                </div>
                                <div class="vsk-ac-insp" data-label="Inspection">
                                    @if ($qStarted)<span class="ts-insp is-started"><i class="bi bi-pencil-square"></i>Started {{ $qIns->started_at?->format('h:i A') }}</span>@if ($qIns->school_name)<div class="text-xs text-secondary text-truncate">{{ $qIns->school_name }}</div>@endif
                                    @elseif ($qIns)<span class="ts-insp is-done"><i class="bi bi-check2-circle"></i>Submitted {{ $qIns->submitted_at?->format('h:i A') }}</span>
                                    @else<span class="ts-insp is-none"><i class="bi bi-hourglass"></i>Not started</span>@endif
                                    @if ($qIns)<div>@include('vsk.partials.insp-distance', ['insp' => $qIns, 'radius' => $startRadius])</div>@endif
                                </div>
                                <div class="vsk-ac-prog" data-label="Today's schools">
                                    @if ($rows->isNotEmpty())
                                        <span class="text-xs"><b>{{ $qDone }}</b><span class="text-secondary">/{{ $rows->count() }} visited</span></span>
                                        <div class="vcr-meter"><i style="width: {{ $qPct }}%"></i></div>
                                    @else<span class="text-xs text-secondary">No list</span>@endif
                                </div>
                                <div class="vsk-ac-act" data-label="Call">
                                    @if ($crccCall && ! $crccCall->canJoinNow())<x-call-time :at="$crccCall->scheduled_at" class="is-chip" />@endif
                                    @if ($crccCall?->canJoinNow())
                                        <x-call-btn size="sm" :href="route('vsk-calls.room', $crccCall)" :near="(bool) $nr" :data-call-side="$crccCall->canEmbed() ? null : route('vsk-calls.join', $crccCall)" />
                                    @elseif ($isOn)
                                        @include('vsk.partials.call-now', ['with' => $ac, 'target' => '#vsk-schedule-modal', 'near' => $nr, 'online' => $isOn, 'schoolKey' => $nr ? \App\Models\School::routeKeyFor($nr['school_id']) : null, 'inspection' => $qStarted && $nr && (int) $nr['school_id'] === (int) $qIns->school_id ? $qIns : null])
                                    @elseif ($choices->isNotEmpty())
                                        <button type="button" class="btn btn-sm btn-soft-primary" data-vsk-schedule data-crcc="{{ $ac->getRouteKey() }}" @if ($qIns?->school_id) data-school="{{ \App\Models\School::routeKeyFor($qIns->school_id) }}" @endif><i class="bi bi-calendar-plus"></i>Schedule</button>
                                    @endif
                                </div>
                                {{-- 11-12-2026 (round 12, kept in round 15): the CRCC's Today's Schools, open when at one of them --}}
                                @if ($rows->isNotEmpty())
                                    <details class="vsk-ac-today" @if ($nr) open @endif>
                                        <summary><i class="bi bi-signpost-split"></i>Today's Schools <b>{{ $qDone }}/{{ $rows->count() }}</b> visited</summary>
                                        @include('vsk.partials.crcc-today-list', ['rows' => $rows, 'near' => $nr, 'insp' => $todayInsp['by_school'], 'show' => 3, 'online' => $isOn])
                                    </details>
                                @endif
                            </article>
                        @endforeach
                    </div>
                @endif
                @php $offline = $crccs->count() - $activePanel->total(); @endphp
                <div class="vsk-pager">
                    @if ($activePanel->total())<span class="text-xs text-secondary">{{ $activePanel->firstItem() }}–{{ $activePanel->lastItem() }} of {{ $activePanel->total() }}</span>@endif
                    @if ($offline > 0)<a href="{{ route('vsk.clusters') }}" class="text-xs text-secondary text-decoration-none"><i class="bi bi-moon"></i> {{ $offline }} offline</a>@endif
                    @if ($activePanel->hasPages())<div class="ms-auto">{{ $activePanel->onEachSide(1)->links('pagination.compact') }}</div>@endif
                </div>
            </section>
        </div>

        <div class="col-xl-4 d-flex flex-column gap-3">
            {{-- Today's calls (vsk-calls.js refreshes it when today's calls change) --}}
            <div id="vsk-today" data-calls-live>
                <section class="card vsk-panel" id="vsk-calls-panel">
                    <div class="vsk-panel-head"><span class="vsk-ph-ic is-violet" aria-hidden="true"><i class="bi bi-camera-video-fill"></i></span><h3>Today's calls</h3>
                        @if ($choices->isNotEmpty())<span class="ms-auto">@include('vsk.partials.new-call-btn', ['size' => 'sm'])</span>@endif
                    </div>
                    @if ($todayCalls->isEmpty())
                        <div class="vsk-empty">No calls today.</div>
                    @else
                        <div class="vsk-timeline">
                            @foreach ($todayCalls as $tc)
                                @php $tcNear = $near[$tc->crcc_user_id] ?? null; $tcSchool = $tc->school ?? $tc->inspection?->school; @endphp
                                <div class="vsk-tl-item {{ $tc->isLive() ? 'is-live' : '' }} {{ $tcNear ? 'is-near' : '' }}">
                                    <x-call-time :at="$tc->scheduled_at" :block="true" />
                                    <div class="vsk-tl-main min-w-0">
                                        <x-call-party :user="$tc->crcc" :online="isset($online[$tc->crcc_user_id])" />
                                        <div class="text-xs text-secondary text-truncate">{{ $tc->subjectLabel() }}@if ($tcSchool) · {{ $tcSchool->name }}@endif</div>
                                        <x-near-chip :near="$tcNear" />
                                        <div class="vsk-tl-actions">
                                            @if ($tc->canJoinNow())
                                                <x-call-btn size="sm" :href="route('vsk-calls.room', $tc)" :near="(bool) $tcNear" :data-call-side="$tc->canEmbed() ? null : route('vsk-calls.join', $tc)" />
                                            @endif
                                            @include('vsk.partials.resched-button', ['call' => $tc, 'other' => $tc->crcc, 'icon' => true])
                                            @if (($to = $tc->otherParty($me))?->mobile)
                                                <a href="{{ $tc->whatsappUrl($to, $me) }}" target="_blank" rel="noopener" class="btn btn-sm btn-icon btn-ghost" data-no-loader title="Send the link on WhatsApp" aria-label="Send the link on WhatsApp"><i class="bi bi-whatsapp"></i></a>
                                            @endif
                                        </div>
                                    </div>
                                </div>
                            @endforeach
                        </div>
                    @endif
                </section>
            </div>

            {{-- 10-12-2026 (user request "like a support system CRM"): Activity: the latest verifications and today's finished
                 calls, newest first (#vsk-recent kept) --}}
            @php
                $feed = collect($recent)->map(fn ($rv) => ['at' => $rv->submitted_at, 'icon' => $VD::RESULT_ICONS[$rv->result] ?? 'bi-patch-check',
                    'tone' => 'vf-result-'.$rv->result, 'title' => $rv->school_name, 'sub' => ($VD::RESULTS[$rv->result] ?? 'Verified'),
                    'url' => route('verifications.show', $rv), 'sat' => $rv->satisfaction])
                    ->concat($callEvents->map(fn ($ce) => ['at' => $ce->updated_at, 'icon' => $ce->status === \App\Models\VskCall::COMPLETED ? 'bi-camera-video' : 'bi-camera-video-off', // round 15: no phone icons
                        'tone' => $ce->status === \App\Models\VskCall::COMPLETED ? 'is-call' : 'is-cancel',
                        'title' => ($ce->status === \App\Models\VskCall::COMPLETED ? 'Call with ' : 'Call cancelled · ').($ce->crcc?->name ?? 'CRCC'),
                        'sub' => trim(($ce->school?->name ?? 'General call').($ce->duration_seconds !== null ? ' · '.\App\Support\CallTime::duration($ce->duration_seconds) : '')),
                        'url' => null, 'sat' => null]))
                    ->sortByDesc(fn ($e) => $e['at']?->getTimestamp() ?? 0)->take(8)->values();
            @endphp
            <section class="card vsk-panel" id="vsk-recent" data-calls-live>
                <div class="vsk-panel-head"><span class="vsk-ph-ic is-teal" aria-hidden="true"><i class="bi bi-activity"></i></span><h3>Activity</h3>
                    @can('view_reports')<a href="{{ route('reports.vsk-calls') }}" class="btn btn-sm btn-link ms-auto px-0"><i class="bi bi-clipboard2-data"></i>Call Report</a>@endcan</div>
                @if ($feed->isEmpty())
                    <div class="vsk-empty">No activity yet.</div>
                @else
                    <ol class="vsk-feed">
                        @foreach ($feed as $ev)
                            <li>
                                <span class="vsk-feed-ic vsk-recent-icon {{ $ev['tone'] }}"><i class="bi {{ $ev['icon'] }}"></i></span>
                                <div class="min-w-0 flex-grow-1">
                                    @if ($ev['url'])<a href="{{ $ev['url'] }}" class="vsk-feed-title text-reset text-decoration-none">{{ $ev['title'] }}</a>
                                    @else<span class="vsk-feed-title">{{ $ev['title'] }}</span>@endif
                                    <div class="vsk-feed-sub">{{ $ev['sub'] }} · {{ $ev['at'] ? \App\Support\CallTime::label($ev['at']) : '' }}</div>
                                </div>
                                @if ($sat = $VD::SATISFACTION[$ev['sat']] ?? null)<span class="badge-soft {{ $satTone[$ev['sat']] }}">{{ $sat }}</span>@endif
                            </li>
                        @endforeach
                    </ol>
                @endif
            </section>
        </div>
    </div>

    {{-- 10-12-2026 (round 9, user request "view all the columns properly"): full width under the two columns (in the 8/12 column the
         five columns needed ~860 px and the Call column was cut off) --}}
    <div class="mt-3">
    {{-- 10-12-2026 (round 7, user request "Today's list as a separate list: online, near the school, schedule, inspection
         started and not started"): one row per school of the CRCCs' lists today; server filter ?tsf=, 10 a page ?ts= (11-12-2026; was 15) --}}
    <section class="card vsk-panel vsk-crm" id="vsk-today-schools" data-calls-live data-filter-region data-filter-results>
        <div class="vsk-panel-head"><span class="vsk-ph-ic is-green" aria-hidden="true"><i class="bi bi-list-check"></i></span><h3>Today's Schools</h3><span class="vsk-count">{{ $tsCounts['all'] }}</span>
            <span class="text-xs text-secondary ms-auto d-none d-md-inline">The CRCCs' lists · live</span></div>
        @if (! $tsCounts['all'])
            <div class="vsk-empty"><i class="bi bi-calendar-x"></i>No Today's Schools lists yet.</div>
        @else
            <nav class="vsk-ts-tabs" aria-label="Show">
                @foreach (['all' => ['All', 'bi-grid'], 'near' => ['At school', 'bi-geo-alt-fill'], 'started' => ['Started', 'bi-pencil-square'], 'none' => ['Not started', 'bi-hourglass'], 'scheduled' => ['Call set', 'bi-calendar-check']] as $tk => [$tl, $ti])
                    <a href="{{ request()->fullUrlWithQuery(['tsf' => $tk === 'all' ? null : $tk, 'ts' => null]) }}#vsk-today-schools" class="vsk-ts-tab t-{{ $tk }} {{ $tsf === $tk ? 'is-active' : '' }}" data-tsf="{{ $tk }}" @if ($tsf === $tk) aria-current="true" @endif><i class="bi {{ $ti }}"></i>{{ $tl }}<b>{{ $tsCounts[$tk] ?? 0 }}</b></a>
                @endforeach
            </nav>
            {{-- 11-12-2026 (round 16): what the row colours mean; 14-12-2026 (round 21): three coloured states only;
                 14-12-2026 (round 23, user request "Live at school, at school and inspections in different colours, no dot
                 before the school name"): four states (Inspected added), shown by the row background only --}}
            <div class="vsk-tsl-legend" aria-label="Row colours">
                <span><i class="sw st-live"></i>Live at school</span><span><i class="sw st-near"></i>At school</span>
                <span><i class="sw st-insp"></i>Inspecting</span><span><i class="sw st-done"></i>Inspected</span>
            </div>
            @if ($todayPanel->isEmpty())
                <div class="vsk-empty">No school matches.</div>
            @else
                {{-- 10-12-2026 (round 11, user request "Today's Schools listing alignment issue: find and fix"): a real table
                     (table-layout fixed + colgroup), so every column lines up in every row; each row was its own CSS grid and
                     the Call cell (time + Call + Reschedule, no wrap) spilled out of its track --}}
                <div class="vsk-tsl-wrap">
                <table class="vsk-tsl-table">
                    <colgroup><col class="c-school"><col class="c-crcc"><col class="c-near"><col class="c-insp"><col class="c-call"></colgroup>
                    <thead class="vsk-tsl-head"><tr><th scope="col">School</th><th scope="col">CRCC</th><th scope="col">At school</th><th scope="col">Inspection</th><th scope="col" class="text-end">Call</th></tr></thead>
                    <tbody>
                    @foreach ($todayPanel as $row)
                        @php
                            ['near' => $rNear, 'online' => $rOn, 'insp' => $ti, 'call' => $sCall] = $row->vsk;
                            $rc = $crccById->get($row->officer_id);
                            // round 9: is-live = at the school, online and inspecting (first in the list)
                            $rLive = $rNear && $rOn && $ti && $ti->status === \App\Enums\InspectionStatus::Draft;
                            // 11-12-2026 (round 16, user request "Today's Schools: a different colour for active, near the school,
                            // inspection"): one state colour per row
                            $rDraft = $ti && $ti->status === \App\Enums\InspectionStatus::Draft;
                            // 14-12-2026 (round 21, user requests "background identifies the active, inspected, near-by school" and
                            // "Desk clean, not hassle the background"): only three states are coloured; every other row is white
                            $rState = match (true) {
                                $rLive => 'st-live',
                                (bool) $rNear => 'st-near',
                                $rDraft => 'st-insp',
                                (bool) $ti => 'st-done', // 14-12-2026 (round 23): inspected (submitted) is coloured too
                                default => '',
                            };
                        @endphp
                        {{-- 11-12-2026 (round 14, user request "Today's Schools: online, at school, inspecting are green and can be called directly"):
                             is-live (online + at school + inspecting) is a green row; online + at school a lighter green (is-here) --}}
                        <tr class="vsk-tsl-row {{ $rState }} {{ $rNear ? 'is-active' : '' }} {{ $rNear && $rOn && ! $rLive ? 'is-here' : '' }} {{ $rLive ? 'is-live' : '' }}">
                            <td class="vsk-tsl-school" data-label="School">
                                <div class="vsk-tsl-name"><span class="text-truncate">{{ $row->school->name }}</span>@if ($rLive)<span class="vsk-live-tag"><span class="online-dot" aria-hidden="true"></span>Live · At school</span>@endif</div>
                                <div class="vsk-tsl-sub text-truncate">{{ $row->school->udise_code }} · <span class="ts-status {{ $statusTone[$row->status] ?? '' }}">{{ ['pending' => 'To visit', 'visited' => 'Visited', 'skipped' => 'Not visited'][$row->status] ?? ucfirst($row->status) }}</span></div>
                            </td>
                            {{-- 11-12-2026 (user request "Today's Schools: highlight the CRCC"): a status ring on the avatar, the name in bold
                                 and a pill (At school · m green / Online blue / Offline grey) --}}
                            @php $rcState = $rNear ? 'is-near' : ($rOn ? 'is-online' : 'is-off'); @endphp
                            <td class="vsk-tsl-crcc {{ $rcState }}" data-label="CRCC">
                                <div class="vsk-tsl-person">
                                    <span class="vsk-avatar vsk-ring {{ $rcState }}"><x-user-avatar :user="$rc" size="sm" />@if ($rOn)<span class="online-dot" aria-hidden="true"></span>@endif</span>
                                    <div class="min-w-0"><div class="vsk-tsl-cname text-truncate" title="{{ $rc?->name }}{{ $rc ? ' · '.$clusterById->get($rc->cluster_id)?->label : '' }}">{{ $rc?->name }}</div>
                                        @if ($rNear)<span class="vsk-cpill is-near"><i class="bi bi-geo-alt-fill"></i>At school · {{ $rNear['m'] }} m</span>
                                        @elseif ($rOn)<span class="vsk-cpill is-online"><span class="online-dot" aria-hidden="true"></span>Online</span>
                                        @else<span class="vsk-cpill is-off">Offline</span>@endif</div>
                                </div>
                            </td>
                            <td class="vsk-tsl-near" data-label="At school">
                                @if ($nearRadius)<span class="ts-active {{ $rNear ? 'is-on' : '' }}" title="{{ $rNear ? 'CRCC at the school · '.$rNear['m'].' m' : 'CRCC not within '.$nearRadius.' m' }}">{{ $rNear ? 'Active' : 'Inactive' }}</span>@endif
                                @if ($rNear)<span class="text-xs text-success d-block mt-1">{{ $rNear['m'] }} m</span>
                                {{-- 11-12-2026 (round 13, user request "display away from the school distance if inspection"): inspecting this
                                     school but outside the radius: how far away now --}}
                                @elseif (($rAway = $locs[$row->officer_id] ?? null) && ! empty($rAway['insp']) && $rAway['state'] === 'away' && ($rAway['school_id'] ?? 0) === (int) $row->school_id)<span class="ts-away" title="CRCC's position now, from this school"><i class="bi bi-sign-turn-right"></i>Away · {{ $rAway['m'] >= 1000 ? round($rAway['m'] / 1000, 1).' km' : $rAway['m'].' m' }}</span>@endif
                            </td>
                            <td class="vsk-tsl-insp" data-label="Inspection">
                                @if ($ti && $ti->status === \App\Enums\InspectionStatus::Draft)<span class="ts-insp is-started" title="Inspection started"><i class="bi bi-pencil-square"></i>Started {{ $ti->started_at?->format('h:i A') }}</span>
                                @elseif ($ti)<span class="ts-insp is-done"><i class="bi bi-check2-circle"></i>Submitted {{ $ti->submitted_at?->format('h:i A') }}</span>
                                @else<span class="ts-insp is-none"><i class="bi bi-hourglass"></i>Not started</span>@endif
                                @if ($ti)<div class="mt-1">@include('vsk.partials.insp-distance', ['insp' => $ti, 'radius' => $startRadius])</div>@endif
                            </td>
                            <td class="vsk-tsl-call" data-label="Call">
                                <div class="vsk-tsl-acts">
                                @if ($sCall)
                                    <x-call-time :at="$sCall->scheduled_at" class="is-chip" />
                                    <span class="vsk-tsl-btns">
                                    @if ($sCall->canJoinNow())
                                        <x-call-btn size="sm" label="Call" class="vsk-ts-call" :href="route('vsk-calls.room', $sCall)" :near="(bool) $rNear" :data-call-side="$sCall->canEmbed() ? null : route('vsk-calls.join', $sCall)" />
                                    @else
                                        {{-- 16-12-2026 (round 56, test report: this Call skipped the Call room): a call that can be shown in
                                             the page opens the Call room here (open=room), like the Instant call; else Jitsi in a new tab --}}
                                        <form method="POST" action="{{ route('vsk-calls.store') }}" @unless ($sCall->canEmbed()) target="_blank" @endunless class="d-inline" data-no-loader data-call-once>
                                            @csrf
                                            @if ($sCall->canEmbed())<input type="hidden" name="open" value="room">@endif
                                            <input type="hidden" name="with" value="{{ $rc?->getRouteKey() }}">
                                            <input type="hidden" name="school" value="{{ $row->school->getRouteKey() }}">
                                            <input type="hidden" name="when" value="now">
                                            {{-- an open call is only moved to now (it keeps its own platform); jitsi here just passes validation --}}<input type="hidden" name="platform" value="jitsi">
                                            <x-call-btn size="sm" label="Call" soft class="vsk-ts-call" :near="(bool) $rNear" title="Call now (the scheduled call moves to now)" />
                                        </form>
                                    @endif
                                    @include('vsk.partials.resched-button', ['call' => $sCall, 'other' => $rc, 'icon' => true])
                                    </span>
                                @elseif ($rc && $rNear && $rOn)
                                    {{-- round 14: online at the school: one tap (about this school; the draft inspection makes it a During call) --}}
                                    <span class="vsk-tsl-btns">
                                    @include('vsk.partials.call-now', ['with' => $rc, 'target' => '#vsk-schedule-modal', 'near' => $rNear, 'online' => true, 'schoolKey' => $row->school->getRouteKey(), 'inspection' => $ti && $ti->status === \App\Enums\InspectionStatus::Draft ? $ti : null])
                                    @if ($choices->isNotEmpty())<button type="button" class="btn btn-sm btn-light vsk-ts-sched-ic" data-vsk-schedule data-crcc="{{ $rc->getRouteKey() }}" data-school="{{ $row->school->getRouteKey() }}" title="Schedule a video call about {{ $row->school->name }}" aria-label="Schedule a video call"><i class="bi bi-calendar-plus"></i></button>@endif
                                    </span>
                                @elseif ($rc && $choices->isNotEmpty())
                                    <button type="button" class="btn btn-sm {{ $rNear && $rOn ? 'btn-call-near' : 'btn-soft-primary' }} vsk-ts-sched" data-vsk-schedule data-crcc="{{ $rc->getRouteKey() }}" data-school="{{ $row->school->getRouteKey() }}"
                                            title="Schedule a video call about {{ $row->school->name }}"><i class="bi bi-calendar-plus-fill"></i>Schedule</button>
                                @endif
                                </div>
                            </td>
                        </tr>
                    @endforeach
                    </tbody>
                </table>
                </div>
            @endif
            @if ($todayPanel->hasPages())
                <div class="vsk-pager">
                    <span class="text-xs text-secondary">{{ $todayPanel->firstItem() }}–{{ $todayPanel->lastItem() }} of {{ $todayPanel->total() }}</span>
                    <div class="ms-auto">{{ $todayPanel->onEachSide(1)->links('pagination.compact') }}</div>
                </div>
            @endif
        @endif
    </section>
    </div>

    @if ($choices->isNotEmpty())@include('vsk.partials.schedule-modal', ['choices' => $choices, 'pick' => true, 'todaySchools' => $todayLists])@endif
    @include('vsk.partials.reschedule-modal')
</x-layouts.app>
