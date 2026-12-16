{{--
    09-12-2026 (later, user request "VSK dashboard only what is required for verification"): Clusters & CRCCs, the directory
    that was on the VSK Desk (VskController::clusters): search, district / block filter, each block folds; each cluster's
    CRCC with Online, to verify, this month's inspections, last date, next call; Video call now / Schedule / Inspections.
    09-12-2026 (later, user request "Call hidden, Inspections opens a popup list; not for mobile users"): no phone Call (the
    VSK works at a desk); Inspections (block and cluster) opens #vsk-insp-modal (VskController::inspectionsPopup, vsk-calls.js);
    Schedule books by inspection (During / After) in one popup (#vsk-schedule-modal, 09-12-2026: no form per tile).
    10-12-2026 (later, user request "Clusters and CRCCs more attractive, easy to understand, clean and aligned"): a header
    band with four figure tiles (clusters with a CRCC, online, to verify, not inspected this month) instead of loose
    badges; each block header is one aligned line (name, small pills, Inspections); each row: the cluster, the CRCC with a
    status pill (At school / Online / Offline) and Today x/y, the figures in fixed columns, zebra rows, a red bar for a
    cluster not inspected this month.
    10-12-2026 (round 8, user request "more attractive, clean, elegant and aligned"): the Desk's header and KPI tiles, one
    filter toolbar with status chips All / Online / At school / Not inspected (?show=, VskController::clusters()), blocks as
    CRM panels with an icon chip, aligned rows.
    10-12-2026 (round 6, user requests "no need to verify the inspection; only video calling", "figures more clear, short
    text"): the tiles are CRCCs / Logged in / At school / Not inspected (short labels); the "to verify" tile and pills
    are gone; Call now only for a CRCC online ("Instant call · m" within the radius).
    11-12-2026 (round 12, user requests "Clusters & CRCCs more elegant and attractive", "Today's Schools also list"): each block
    head has a visited meter, the column heads have icons, the CRCC avatar a status ring (green at school / blue online /
    grey offline), and the CRCC's Today's Schools open under the row (vsk.partials.crcc-today-list; open when at a school).
    11-12-2026 (round 15, user requests "Clusters and CRCCs more clear, easy to understand, no unnecessary data, as an
    analytical expert suggests" and "report default Monthly; Daily, Monthly, Yearly and Custom From and To"): period tabs
    (?period=, App\Support\ReportPeriod), every figure for the period; the columns are only what drives action: Cluster ·
    CRCC, Coverage (schools visited / schools, meter), Visits, Video calls, Last visit, Last call, Action (Verified and
    Scheduled columns and the "not inspected" flag text are gone; a scheduled call is a chip by the action). The results
    refresh in place (data-calls-live).
    11-12-2026 (round 18, user request "Cluster list: no repeated text and figures, clean; alignment issue found and fixed"):
    the View / Report buttons carry no count (Visits / Video calls have it), the cluster line no school count (Coverage), the
    coverage no % (in its title), no Offline pill or avatar dot (the ring), the block's visited pill folded into its meter;
    a fixed action column (is-r18) so every row lines up with the heads.
    14-12-2026 (round 21, user request "CRCC column: name and photo only; Schedule and Reschedule video call icons large"):
    the CRCC cell is the ringed photo and the name; Schedule / Reschedule are 44 px icon buttons.
    14-12-2026 (round 22, user request "Daily, Monthly, Yearly and Custom in the filter; cleaner; recommend the option"): one
    Period select in the filter bar (Monthly (recommended) first, From / To only for Custom); the period strip is gone; the
    period dates and the colour key sit in the status-chip row.
--}}
@php
    // clusters with a CRCC and no inspection this month ("Not inspected this month")
    // 09-12-2026 (user request "schedule from a popup"): one booking popup for the page (CRCCs online first)
    $clusterLabel = collect($byBlock)->flatten(1)->mapWithKeys(fn ($c) => [$c->id => $c->label]);
    $choices = $crccs->map(fn ($u, $cid) => [(isset($online[$u->id]) ? '● ' : '').$u->name.' · '.($clusterLabel[$cid] ?? 'Cluster'), $u, isset($online[$u->id]) ? 0 : 1, (string) ($clusterLabel[$cid] ?? '')])
        ->sortBy(fn ($r) => [$r[2], $r[3]])->map(fn ($r) => [$r[0], $r[1]])->values();
    $periodLabel = \App\Support\ReportPeriod::label($filters);
@endphp
<x-layouts.app title="Clusters and CRCCs" icon="bi-diagram-3">
    <x-slot:actions>
        <a href="{{ route('vsk.desk') }}" class="btn btn-soft-primary"><i class="bi bi-headset"></i>VSK Desk</a>
    </x-slot:actions>

    @include('vsk.partials.call-errors')
    {{-- 10-12-2026 (round 8, user request "Clusters & CRCCs more attractive, clean, elegant and aligned"): the Desk's white
         header with KPI tiles, one filter toolbar with status chips (?show=), blocks as CRM panels --}}
    <section class="vsk-hero vsk-crm-head mb-3" id="vsk-clusters">
        <div class="vsk-crm-top">
            <span class="vsk-hero-ic" aria-hidden="true"><i class="bi bi-diagram-3"></i></span>
            <div class="min-w-0 flex-grow-1">
                <h2 class="vsk-hero-title">Clusters &amp; CRCCs</h2>
                <div class="vsk-hero-hi"><i class="bi bi-geo-alt"></i> {{ $districts->map->label->implode(' · ') }}</div>
            </div>
            <span class="vsk-hero-live"><span class="vsk-live-dot" aria-hidden="true"></span>Live · {{ now()->format('h:i A') }}</span>
        </div>
        {{-- 11-12-2026 (round 17, user request "Not inspected removed; Total Cluster, Registered Cluster User, Total School,
             Video Call Percentage, Total Block if more than one district; tabs district-wise and Total"): the figures of the
             search for the period; with more than one district, tabs Total | each district (switched in the page) --}}
        @php $multi = count($scopes) > 1; @endphp
        @if ($multi)
            <nav class="nav vsk-cl-scope-tabs" role="tablist" aria-label="District">
                @foreach ($scopes as $sk => $sc)
                    <button type="button" class="vsk-cl-scope {{ $loop->first ? 'active' : '' }}" data-bs-toggle="pill" data-bs-target="#vsk-scope-{{ $sk }}" role="tab" aria-controls="vsk-scope-{{ $sk }}" aria-selected="{{ $loop->first ? 'true' : 'false' }}"><i class="bi {{ $sk === 'all' ? 'bi-collection-fill' : 'bi-geo-alt-fill' }}"></i>{{ $sc['label'] }}</button>
                @endforeach
            </nav>
        @endif
        <div class="tab-content">
            @foreach ($scopes as $sk => $sc)
                @php $scCover = $sc['schools'] ? (int) round($sc['visited'] * 100 / $sc['schools']) : 0; $scCall = $sc['crccs'] ? (int) round($sc['called'] * 100 / $sc['crccs']) : 0; @endphp
                <div class="tab-pane fade {{ $loop->first ? 'show active' : '' }}" id="vsk-scope-{{ $sk }}" role="tabpanel" data-scope="{{ $sk }}">
                    {{-- 14-12-2026 (round 25, user request "merge the cards into one sum card for easy understanding"): one card,
                         the area's figures on the left (one colour) and the period's two percentages as bars on the right --}}
                    <div class="vsk-clsum">
                        <div class="vsk-clsum-area">
                            <div class="vsk-clsum-h"><i class="bi bi-geo-alt"></i>Your area</div>
                            <div class="vsk-clsum-figs {{ $multi ? 'is-4' : 'is-3' }}">
                                @if ($multi)<div><b>{{ $sc['blocks'] }}</b><span>Blocks</span></div>@endif
                                <div><b>{{ $sc['clusters'] }}</b><span>Clusters</span></div>
                                <div><b>{{ $sc['crccs'] }}</b><span>Registered CRCCs</span></div>
                                <div><b>{{ $sc['schools'] }}</b><span>Schools</span></div>
                            </div>
                        </div>
                        <div class="vsk-clsum-period">
                            <div class="vsk-clsum-h"><i class="bi bi-calendar3"></i>{{ $periodLabel }}</div>
                            <div class="vsk-clsum-bar is-cover" title="{{ $sc['visited'] }} of {{ $sc['schools'] }} schools with a CRCC inspection in the period (each school once)">
                                <div class="vsk-clsum-bl"><span><i class="bi bi-building-check"></i>Coverage</span><b>{{ $scCover }}%</b></div>
                                <div class="vsk-clsum-meter"><i style="width: {{ min(100, $scCover) }}%"></i></div>
                                <small>{{ $sc['visited'] }} of {{ $sc['schools'] }} schools visited</small>
                            </div>
                            <div class="vsk-clsum-bar is-call" title="{{ $sc['called'] }} of {{ $sc['crccs'] }} registered CRCCs with a completed video call in the period">
                                <div class="vsk-clsum-bl"><span><i class="bi bi-camera-video"></i>Video calls</span><b>{{ $scCall }}%</b></div>
                                <div class="vsk-clsum-meter"><i style="width: {{ min(100, $scCall) }}%"></i></div>
                                <small>{{ $sc['called'] }} of {{ $sc['crccs'] }} CRCCs on a video call</small>
                            </div>
                        </div>
                    </div>
                </div>
            @endforeach
        </div>
    </section>
    <form method="GET" id="vsk-form" class="card vsk-cl-toolbar mb-3" data-filter data-filter-region data-loader-text="Loading clusters…">
        <input type="hidden" name="show" value="{{ $filters['show'] === 'all' ? '' : $filters['show'] }}">
        @if ($errors->has('to') || $errors->has('from'))<div class="text-danger text-sm px-3 pt-2">{{ $errors->first('to') ?: $errors->first('from') }}</div>@endif
        <div class="vsk-cl-bar">
            <div class="input-group vsk-cl-search">
                <span class="input-group-text bg-white"><i class="bi bi-search"></i></span>
                <input name="q" id="vsk-q" value="{{ $filters['q'] }}" class="form-control" placeholder="Cluster, CRCC name or mobile" aria-label="Search" autocomplete="off">
            </div>
            @if ($districts->count() > 1)
                {{-- 15-12-2026 (round 42): filters apply on Apply only; the Block list refills on the page --}}
                <select name="district" id="vsk-d" class="form-select vsk-cl-sel" aria-label="District" data-cascade-child="#vsk-b" data-cascade-url="{{ route('locations', 'blocks') }}">
                    <option value="">All my districts</option>
                    @foreach ($districts as $d)<option value="{{ $d->id }}" @selected($filters['district'] === $d->id)>{{ $d->label }}</option>@endforeach
                </select>
            @endif
            <select name="block" id="vsk-b" class="form-select vsk-cl-sel" aria-label="Block" data-placeholder="All blocks">
                <option value="">All blocks</option>
                @foreach ($blocks as $b)<option value="{{ $b->id }}" @selected($filters['block'] === $b->id)>{{ $b->label }}</option>@endforeach
            </select>
            {{-- 14-12-2026 (round 22, user request "Daily, Monthly, Yearly and Custom in the filter; not confusing; recommend the
                 option"): one Period select, Monthly (recommended) first and the default; From / To only for Custom --}}
            <select name="period" id="vsk-period" class="form-select vsk-cl-sel" aria-label="Period" data-reveal="#vsk-dates" data-reveal-value="custom">
                @foreach (array_unique(array_merge(['month'], \App\Http\Controllers\VskController::CLUSTER_PERIODS)) as $pk)
                    <option value="{{ $pk === 'month' ? '' : $pk }}" @selected($filters['period'] === $pk)>{{ $pk === 'month' ? 'Monthly (recommended)' : ($pk === 'custom' ? 'Custom range' : \App\Support\ReportPeriod::LABELS[$pk]) }}</option>
                @endforeach
            </select>
            {{-- 15-12-2026 (round 42): always in the form, shown when Custom is picked (data-reveal, app.js) --}}
                <div class="vsk-cl-dates" id="vsk-dates" @if ($filters['period'] !== 'custom') hidden @endif>
                    <label class="visually-hidden" for="vsk-from">From</label><input id="vsk-from" type="date" name="from" value="{{ $filters['from'] }}" max="{{ now()->toDateString() }}" class="form-control" @disabled($filters['period'] !== 'custom')>
                    <span class="text-secondary">to</span>
                    <label class="visually-hidden" for="vsk-to">To</label><input id="vsk-to" type="date" name="to" value="{{ $filters['to'] }}" max="{{ now()->toDateString() }}" class="form-control" @disabled($filters['period'] !== 'custom')>
                </div>
            <div class="vsk-cl-btns"><x-filter-buttons /></div>
        </div>
        <div class="vsk-cl-chips-row">
        <div class="vsk-ts-tabs vsk-cl-chips" role="toolbar" aria-label="Show">
            @foreach (['all' => ['All', 'bi-grid'], 'online' => ['Online', 'bi-broadcast'], 'near' => ['At school', 'bi-geo-alt-fill']] as $sk => [$sl, $si])
                <a href="{{ request()->fullUrlWithQuery(['show' => $sk === 'all' ? null : $sk]) }}" class="vsk-ts-tab t-{{ $sk }} {{ $filters['show'] === $sk ? 'is-active' : '' }}" @if ($filters['show'] === $sk) aria-current="true" @endif><i class="bi {{ $si }}"></i>{{ $sl }}<b>{{ $showCounts[$sk] }}</b></a>
            @endforeach
        </div>
            <span class="vsk-cl-when" title="Period of every figure"><i class="bi bi-calendar3"></i>{{ $periodLabel }}</span>
            @include('vsk.partials.tdl-legend')
        </div>
    </form>

    <div id="vsk-results" data-filter-region data-filter-results data-calls-live>
    @forelse ($blocks->filter(fn ($b) => $byBlock->has($b->id)) as $b)
        @php
            $bSchools = $byBlock[$b->id]->sum(fn ($c) => $notInspected->get($c->id)['total'] ?? 0);
            $bVisited = $byBlock[$b->id]->sum(fn ($c) => $notInspected->get($c->id)['visited'] ?? 0);
            $bOpen = $loop->first || $filters['block'] || $filters['q'] !== '';
            $bOnline = $byBlock[$b->id]->filter(fn ($c) => ($u = $crccs->get($c->id)) && isset($online[$u->id]))->count();
        @endphp
        <div class="card vsk-panel vsk-crm vsk-block mb-3">
            <div class="card-header vsk-block-head">
                {{-- 09-12-2026 (user request "clean"): a block opens on tap (the first, or a filtered one, is open) --}}
                <button type="button" class="vsk-block-toggle {{ $bOpen ? '' : 'collapsed' }}" data-bs-toggle="collapse" data-bs-target="#vsk-b-{{ $b->id }}" aria-expanded="{{ $bOpen ? 'true' : 'false' }}" aria-controls="vsk-b-{{ $b->id }}"><i class="bi bi-chevron-down"></i></button>
                <span class="vsk-ph-ic is-blue" aria-hidden="true"><i class="bi bi-grid-3x3-gap-fill"></i></span>
                <div class="vsk-block-name min-w-0">
                    <span class="fw-semibold text-truncate">{{ $b->label }}</span>
                    @if ($districts->count() > 1)<small class="text-secondary text-truncate">{{ $districts->firstWhere('id', $b->district_id)?->label }}</small>@endif
                </div>
                <div class="vsk-block-pills">
                    <span class="vsk-pill"><i class="bi bi-grid-3x3-gap"></i>{{ $byBlock[$b->id]->count() }} cluster{{ $byBlock[$b->id]->count() === 1 ? '' : 's' }}</span>
                    @if ($bOnline)<span class="vsk-pill is-ok"><span class="online-dot" aria-hidden="true"></span>{{ $bOnline }} online</span>@endif
                    </div>
                {{-- 11-12-2026 (user request "Clusters & CRCCs more elegant"): the block's schools visited this month as a meter --}}
                @php $bPct = $bSchools ? (int) round($bVisited * 100 / $bSchools) : 0; @endphp
                <div class="vsk-block-meter" title="{{ $bVisited }} of {{ $bSchools }} schools visited · {{ $periodLabel }}"><span>{{ $bVisited }}/{{ $bSchools }} visited · {{ $bPct }}%</span><div class="vcr-meter"><i style="width: {{ $bPct }}%"></i></div></div>
                <button type="button" class="btn btn-sm btn-soft-primary ms-auto" data-vsk-insp-pop="{{ route('vsk.inspections-popup', ['block' => $b->id]) }}" data-title="CRCC inspections · {{ $b->label }}"><i class="bi bi-clipboard-check"></i>Inspections</button>
            </div>
            <div class="collapse {{ $bOpen ? 'show' : '' }}" id="vsk-b-{{ $b->id }}"><div class="card-body">
                {{-- 10-12-2026 (user request "Clusters and CRCCs: less space; Total visit, Last visit, Video call, Verification, if
                     scheduled: more clear and compact"): one row per cluster (CRCC, five figures, actions) instead of tall tiles --}}
                {{-- 11-12-2026 (round 16, user request "Clusters and CRCCs more clean and elegant; Video Call Report and Inspection in
                     separate columns; clean display of the school name and the CRCC name and details"): Cluster | CRCC | Coverage |
                     Visits (+ last) | Video calls (+ last) | Inspection | Call report | Action --}}
                <div class="vsk-crow-head is-r16 is-r18 d-none d-lg-grid" aria-hidden="true">
                    <span><i class="bi bi-diagram-3"></i>Cluster</span><span><i class="bi bi-person-badge"></i>CRCC</span><span><i class="bi bi-building-check"></i>Coverage</span><span><i class="bi bi-clipboard-check"></i>Visits</span><span><i class="bi bi-camera-video"></i>Video calls</span><span><i class="bi bi-clipboard-check-fill"></i>Inspection</span><span><i class="bi bi-clipboard2-data"></i>Call report</span><span></span>
                </div>
                <div class="vsk-crows is-r15 is-r16 is-r18">
                    @foreach ($byBlock[$b->id] as $c)
                        @php $crcc = $crccs->get($c->id); $st = $stats->get($c->id); $call = $crcc ? $calls->get($crcc->id) : null; $cOnline = $crcc && isset($online[$crcc->id]); $cTodo = (int) $unverified->get($c->id);
                            $cNear = $crcc ? ($near[$crcc->id] ?? null) : null; $cList = $crcc ? $todayLists->get($crcc->id, collect()) : collect();
                            $total = (int) ($st->total_count ?? 0); $nCalls = $crcc ? (int) ($callCounts[$crcc->id] ?? 0) : 0;
                            $ni = $notInspected->get($c->id) ?? ['total' => 0, 'visited' => 0, 'left' => 0];
                            $cPct = $ni['total'] ? (int) round($ni['visited'] * 100 / $ni['total']) : 0;
                            $lc = $crcc ? $lastCalls->get($crcc->id) : null; @endphp
                        <div class="vsk-tile vsk-crow {{ $call?->isLive() ? 'call-live' : ($call?->scheduled_at->isToday() ? 'call-today' : '') }} {{ $cOnline ? 'is-online' : '' }} {{ $cNear ? 'is-near' : '' }} {{ $crcc ? '' : 'is-empty' }}">
                            {{-- Cluster --}}
                            <div class="vsk-crow-cl min-w-0" data-label="Cluster">
                                <span class="vsk-crow-cic" aria-hidden="true"><i class="bi bi-diagram-3-fill"></i></span>
                                <div class="min-w-0">
                                    <div class="vsk-crow-clname text-truncate" title="{{ $c->label }}">{{ $c->name }}</div>
                                    <div class="vsk-crow-meta">{{ $c->code }}</div>
                                </div>
                            </div>
                            {{-- CRCC --}}
                            {{-- 14-12-2026 (round 21, user request "CRCC column: if a CRCC is assigned, name and photo only"): the status is
                                 the avatar ring (green at school, blue online, grey offline); mobile and designation in the tooltip --}}
                            <div class="vsk-crow-who is-r20 min-w-0" data-label="CRCC">
                                @if ($crcc)
                                    <span class="vsk-avatar vsk-ring {{ $cNear ? 'is-near' : ($cOnline ? 'is-online' : 'is-off') }}" title="{{ $cNear ? 'At '.$cNear['school'].' · '.$cNear['m'].' m' : ($cOnline ? 'Online' : 'Offline') }}"><x-user-avatar :user="$crcc" /></span>
                                    <div class="min-w-0">
                                        <div class="vsk-crow-name text-truncate" title="{{ $crcc->name }} · {{ $crcc->mobile }}{{ $crcc->designation_label ? ' · '.$crcc->designation_label : '' }}">{{ $crcc->name }}@if ($crcc->extra_charge)<small class="text-secondary"> (extra charge)</small>@endif</div>
                                    </div>
                                @else
                                    <span class="vsk-crow-noone"><i class="bi bi-person-dash"></i></span><div class="vsk-crow-meta">No active CRCC</div>
                                @endif
                            </div>
                            <div class="vsk-crow-fig vsk-crow-cover {{ $cPct >= 100 ? 'is-full' : ($cPct === 0 ? 'is-zero' : '') }}" title="{{ $ni['visited'] }} of {{ $ni['total'] }} schools visited ({{ $cPct }}%) · {{ $periodLabel }}"><small>Coverage</small>
                                <b class="{{ $ni['total'] ? '' : 'is-none' }}">{{ $ni['visited'] }}<span>/{{ $ni['total'] }}</span></b>
                                <div class="vcr-meter"><i style="width: {{ $cPct }}%"></i></div></div>
                            <div class="vsk-crow-fig"><small>Visits</small><b class="{{ $total ? '' : 'is-none' }}">{{ $total }}</b>
                                <em>{{ $st?->last_date ? 'last '.\Illuminate\Support\Carbon::parse($st->last_date)->format('d M') : 'no visit yet' }}</em></div>
                            <div class="vsk-crow-fig"><small>Video calls</small><b class="{{ $nCalls ? '' : 'is-none' }}">{{ $nCalls }}</b>
                                <em title="{{ $lc?->scheduled_at->format('d-m-Y h:i A') }}">{{ $lc ? 'last '.$lc->scheduled_at->format('d M').($lc->duration_seconds ? ' · '.\App\Support\CallTime::duration($lc->duration_seconds) : '') : 'no call yet' }}</em></div>
                            {{-- Inspection: the CRCC inspections popup --}}
                            <div class="vsk-crow-col" data-label="Inspection">
                                <button type="button" class="vsk-crow-btn is-insp" data-vsk-insp-pop="{{ route('vsk.inspections-popup', ['cluster' => $c->id]) }}" data-title="CRCC inspections · {{ $c->label }}" aria-label="Inspections of {{ $c->label }}"><i class="bi bi-clipboard-check-fill"></i>View</button>
                            </div>
                            {{-- Call report: this CRCC's calls of the page's period --}}
                            <div class="vsk-crow-col" data-label="Call report">
                                @if ($crcc && $lc)
                                    <a href="{{ route('reports.vsk-calls', ['period' => 'custom', 'from' => $filters['from'], 'to' => $filters['to'], 'crcc' => $crcc->id]) }}" class="vsk-crow-btn is-report" aria-label="Video call report for {{ $crcc->name }}"><i class="bi bi-clipboard2-data"></i>Report</a>
                                    @if ($lc->verification_id)<a href="{{ route('verifications.show', \App\Models\InspectionVerification::routeKeyFor($lc->verification_id)) }}" class="vsk-crow-vic" title="Verification made on the last call" aria-label="Verification made on the last call"><i class="bi bi-patch-check-fill"></i></a>@endif
                                @else<span class="vsk-crow-meta">—</span>@endif
                            </div>
                            <div class="vsk-crow-actions vsk-actions">
                                @if ($crcc)
                                    {{-- 10-12-2026 (user request "already scheduled: only reschedule"); 11-12-2026 (round 15): the scheduled call is a chip here --}}
                                    @if ($call?->isLive())<a href="{{ route('vsk-calls.room', $call) }}" class="call-chip is-live text-decoration-none"><span class="call-dot"></span>Live · Video Call</a>
                                    @elseif ($call)<x-call-time :at="$call->scheduled_at" class="is-chip" />@endif
                                    @if ($call)
                                        @include('vsk.partials.resched-button', ['call' => $call, 'other' => $crcc, 'icon' => true])
                                    @else
                                        @include('vsk.partials.call-now', ['with' => $crcc, 'target' => '#vsk-schedule-modal', 'near' => $cNear, 'online' => $cOnline])
                                        <button type="button" class="btn btn-sm btn-icon btn-ghost" data-vsk-schedule data-crcc="{{ $crcc->getRouteKey() }}" title="Schedule a video call" aria-label="Schedule a video call with {{ $crcc->name }}"><i class="bi bi-calendar-plus"></i></button>
                                    @endif
                                @endif
                            </div>
                            {{-- 11-12-2026 (user request "Today's Schools also list"): the CRCC's Today's Schools under the row, open when
                                 the CRCC is at one of them (was a "Today x/y" chip with the names in a tooltip) --}}
                            @if ($cList->isNotEmpty())
                                <details class="vsk-crow-todayd" @if ($cNear) open @endif>
                                    <summary><i class="bi bi-signpost-split"></i>Today's Schools <b>{{ $cList->where('status', 'visited')->count() }}/{{ $cList->count() }}</b> visited
                                        @if ($cNear)<span class="vsk-tdl-here"><i class="bi bi-geo-alt-fill"></i>{{ $cNear['school'] }}</span>@endif</summary>
                                    @include('vsk.partials.crcc-today-list', ['rows' => $cList, 'near' => $cNear, 'insp' => $todayInsp, 'online' => $cOnline])
                                </details>
                            @endif
                        </div>
                    @endforeach
                </div>
            </div></div>
        </div>
    @empty
        <div class="card"><div class="card-body"><x-empty-state icon="bi-pin-map" title="No clusters found" /></div></div>
    @endforelse
    </div>

    {{-- Inspections popup (filled by vsk-calls.js) --}}
    <div class="modal fade" id="vsk-insp-modal" tabindex="-1" aria-labelledby="vsk-insp-title" aria-hidden="true">
        <div class="modal-dialog modal-lg modal-dialog-scrollable modal-fullscreen-sm-down">
            <div class="modal-content">
                <div class="modal-header"><h5 class="modal-title" id="vsk-insp-title"><i class="bi bi-clipboard-check me-2 text-primary"></i><span data-vsk-insp-title>Inspections</span></h5>
                    <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button></div>
                <div class="modal-body" data-vsk-insp-body></div>
            </div>
        </div>
    </div>
    @if ($choices->isNotEmpty())@include('vsk.partials.schedule-modal', ['choices' => $choices, 'pick' => true, 'todaySchools' => $todayLists])@endif
</x-layouts.app>
