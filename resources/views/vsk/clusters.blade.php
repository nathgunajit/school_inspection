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
--}}
@php
    // clusters with a CRCC and no inspection this month ("Not inspected this month")
    // 09-12-2026 (user request "schedule from a popup"): one booking popup for the page (CRCCs online first)
    $clusterLabel = collect($byBlock)->flatten(1)->mapWithKeys(fn ($c) => [$c->id => $c->label]);
    $choices = $crccs->map(fn ($u, $cid) => [(isset($online[$u->id]) ? '● ' : '').$u->name.' · '.($clusterLabel[$cid] ?? 'Cluster'), $u, isset($online[$u->id]) ? 0 : 1, (string) ($clusterLabel[$cid] ?? '')])
        ->sortBy(fn ($r) => [$r[2], $r[3]])->map(fn ($r) => [$r[0], $r[1]])->values();
    // 10-12-2026 (round 10): no school of the cluster inspected this month (draft or submitted, CRCC or not)
    $noVisit = collect($byBlock)->flatten(1)->filter(fn ($c) => ($t = $notInspected->get($c->id)) && $t['total'] && $t['left'] === $t['total'])->pluck('id')->flip();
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
        {{-- 10-12-2026 (round 11): + Schools and Visited (unique schools this month; Schools = Visited + Not inspected) --}}
        <div class="vsk-crm-kpis is-6">
            <div class="vsk-kpi k-slate"><i class="bi bi-people-fill"></i><b>{{ $totals['crccs'] }}<small>/{{ $totals['clusters'] }}</small></b><span>CRCCs</span></div>
            <div class="vsk-kpi k-blue"><i class="bi bi-broadcast-pin"></i><b>{{ $totals['online'] }}</b><span>Logged in</span></div>
            <div class="vsk-kpi k-green {{ $showCounts['near'] ? 'is-live' : '' }}"><i class="bi bi-geo-alt-fill"></i><b>{{ $showCounts['near'] }}</b><span>At school</span></div>
            <div class="vsk-kpi k-violet"><i class="bi bi-building-fill"></i><b>{{ $totalSchools }}</b><span>Schools</span></div>
            <div class="vsk-kpi k-teal" title="Schools with a CRCC inspection started or submitted this month (each school once)"><i class="bi bi-building-check"></i><b>{{ $visitedSchools }}</b><span>Visited</span></div>
            <div class="vsk-kpi k-orange"><i class="bi bi-calendar-x-fill"></i><b>{{ $notInspectedSchools }}</b><span>Not inspected</span></div>
        </div>
    </section>
    <form method="GET" id="vsk-form" class="card vsk-cl-toolbar mb-3" data-filter data-filter-region data-loader-text="Loading clusters…">
        <input type="hidden" name="show" value="{{ $filters['show'] === 'all' ? '' : $filters['show'] }}">
        <div class="vsk-cl-bar">
            <div class="input-group vsk-cl-search">
                <span class="input-group-text bg-white"><i class="bi bi-search"></i></span>
                <input name="q" id="vsk-q" value="{{ $filters['q'] }}" class="form-control" placeholder="Cluster, CRCC name or mobile" aria-label="Search" data-live-search autocomplete="off">
            </div>
            @if ($districts->count() > 1)
                <select name="district" class="form-select vsk-cl-sel" data-autosubmit data-clears="block" aria-label="District">
                    <option value="">All my districts</option>
                    @foreach ($districts as $d)<option value="{{ $d->id }}" @selected($filters['district'] === $d->id)>{{ $d->label }}</option>@endforeach
                </select>
            @endif
            <select name="block" class="form-select vsk-cl-sel" data-autosubmit aria-label="Block">
                <option value="">All blocks</option>
                @foreach ($blocks as $b)<option value="{{ $b->id }}" @selected($filters['block'] === $b->id)>{{ $b->label }}</option>@endforeach
            </select>
            <div class="vsk-cl-btns"><x-filter-buttons /></div>
        </div>
        <div class="vsk-ts-tabs vsk-cl-chips" role="toolbar" aria-label="Show">
            @foreach (['all' => ['All', 'bi-grid'], 'online' => ['Online', 'bi-broadcast'], 'near' => ['At school', 'bi-geo-alt-fill'], 'novisit' => ['Not inspected', 'bi-calendar-x']] as $sk => [$sl, $si])
                <a href="{{ request()->fullUrlWithQuery(['show' => $sk === 'all' ? null : $sk]) }}" class="vsk-ts-tab t-{{ $sk }} {{ $filters['show'] === $sk ? 'is-active' : '' }}" @if ($filters['show'] === $sk) aria-current="true" @endif><i class="bi {{ $si }}"></i>{{ $sl }}<b>{{ $showCounts[$sk] }}</b></a>
            @endforeach
        </div>
    </form>

    <div id="vsk-results" data-filter-region data-filter-results>
    @forelse ($blocks->filter(fn ($b) => $byBlock->has($b->id)) as $b)
        @php
            $bSchools = $byBlock[$b->id]->sum(fn ($c) => $notInspected->get($c->id)['total'] ?? 0);
            $bVisited = $byBlock[$b->id]->sum(fn ($c) => $notInspected->get($c->id)['visited'] ?? 0);
            $bOpen = $loop->first || $filters['block'] || $filters['q'] !== '';
            $bOnline = $byBlock[$b->id]->filter(fn ($c) => ($u = $crccs->get($c->id)) && isset($online[$u->id]))->count();
            $bNoVisit = $byBlock[$b->id]->sum(fn ($c) => $notInspected->get($c->id)['left'] ?? 0); // schools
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
                    <span class="vsk-pill is-blue"><i class="bi bi-building"></i>{{ $bSchools }} schools · {{ $bVisited }} visited</span>
                    @if ($bNoVisit)<span class="vsk-pill is-bad" title="Schools with no inspection started this month"><i class="bi bi-building-x"></i>{{ $bNoVisit }} {{ $bNoVisit === 1 ? 'school' : 'schools' }} not inspected</span>@endif
                </div>
                {{-- 11-12-2026 (user request "Clusters & CRCCs more elegant"): the block's schools visited this month as a meter --}}
                @php $bPct = $bSchools ? (int) round($bVisited * 100 / $bSchools) : 0; @endphp
                <div class="vsk-block-meter" title="{{ $bVisited }} of {{ $bSchools }} schools visited this month"><span>{{ $bPct }}%</span><div class="vcr-meter"><i style="width: {{ $bPct }}%"></i></div></div>
                <button type="button" class="btn btn-sm btn-soft-primary ms-auto" data-vsk-insp-pop="{{ route('vsk.inspections-popup', ['block' => $b->id]) }}" data-title="CRCC inspections · {{ $b->label }}"><i class="bi bi-clipboard-check"></i>Inspections</button>
            </div>
            <div class="collapse {{ $bOpen ? 'show' : '' }}" id="vsk-b-{{ $b->id }}"><div class="card-body">
                {{-- 10-12-2026 (user request "Clusters and CRCCs: less space; Total visit, Last visit, Video call, Verification, if
                     scheduled: more clear and compact"): one row per cluster (CRCC, five figures, actions) instead of tall tiles --}}
                <div class="vsk-crow-head d-none d-lg-grid" aria-hidden="true">
                    <span><i class="bi bi-person-badge"></i>Cluster · CRCC</span><span><i class="bi bi-building"></i>Schools</span><span><i class="bi bi-clipboard-check"></i>Total visits</span><span><i class="bi bi-calendar-event"></i>Last visit</span><span><i class="bi bi-camera-video"></i>Video calls</span><span><i class="bi bi-clipboard2-data"></i>Last call</span><span><i class="bi bi-patch-check"></i>Verified</span><span><i class="bi bi-alarm"></i>Scheduled</span><span></span>
                </div>
                <div class="vsk-crows">
                    @foreach ($byBlock[$b->id] as $c)
                        @php $crcc = $crccs->get($c->id); $st = $stats->get($c->id); $call = $crcc ? $calls->get($crcc->id) : null; $cOnline = $crcc && isset($online[$crcc->id]); $cTodo = (int) $unverified->get($c->id);
                            $cNear = $crcc ? ($near[$crcc->id] ?? null) : null; $cList = $crcc ? $todayLists->get($crcc->id, collect()) : collect();
                            $total = (int) ($st->total_count ?? 0); $verified = (int) ($st->verified_count ?? 0); $nCalls = $crcc ? (int) ($callCounts[$crcc->id] ?? 0) : 0; @endphp
                        <div class="vsk-tile vsk-crow {{ $call?->isLive() ? 'call-live' : ($call?->scheduled_at->isToday() ? 'call-today' : '') }} {{ $cOnline ? 'is-online' : '' }} {{ $cNear ? 'is-near' : '' }} {{ $crcc ? '' : 'is-empty' }} {{ $noVisit->has($c->id) ? 'is-novisit' : '' }}">
                            <div class="vsk-crow-who">
                                @if ($crcc)
                                    <span class="vsk-avatar vsk-ring {{ $cNear ? 'is-near' : ($cOnline ? 'is-online' : 'is-off') }}"><x-user-avatar :user="$crcc" />@if ($cOnline)<span class="online-dot" aria-hidden="true"></span>@endif</span>
                                @else
                                    <span class="vsk-crow-noone"><i class="bi bi-person-dash"></i></span>
                                @endif
                                <div class="min-w-0">
                                    {{-- 11-12-2026 (round 13, user request "Clusters and CRCCs: cluster name with an icon by the title, and the
                                         Inspection icon"): an icon chip before the name, the Inspections popup icon right after it --}}
                                    <div class="vsk-crow-cluster"><span class="vsk-crow-cic" aria-hidden="true"><i class="bi bi-diagram-3-fill"></i></span><span class="text-truncate">{{ $c->label }}</span>
                                        <button type="button" class="vsk-crow-insp" data-vsk-insp-pop="{{ route('vsk.inspections-popup', ['cluster' => $c->id]) }}" data-title="CRCC inspections · {{ $c->label }}" title="Inspections" aria-label="Inspections of {{ $c->label }}"><i class="bi bi-clipboard-check-fill"></i></button>
                                        @if (($ni = $notInspected->get($c->id)) && $ni['left'])<span class="vsk-crow-flag {{ $noVisit->has($c->id) ? '' : 'is-part' }}" title="Schools with no inspection started this month">{{ $ni['left'] }} of {{ $ni['total'] }} schools not inspected</span>@endif</div>
                                    @if ($crcc)
                                        <div class="vsk-crow-crcc text-truncate"><span class="vsk-crow-name">{{ $crcc->name }}</span><span class="vsk-crow-mob">{{ $crcc->mobile }}</span></div>
                                        <div class="vsk-crow-crcc">
                                            @if ($cNear)<span class="vsk-pill is-ok" title="Within {{ $cNear['m'] }} m of {{ $cNear['school'] }}"><i class="bi bi-geo-alt-fill"></i>At school · {{ $cNear['m'] }} m</span>
                                            @elseif ($cOnline)<span class="vsk-pill is-blue" title="Signed in now"><span class="online-dot" aria-hidden="true"></span>Online</span>
                                            @else<span class="vsk-pill">Offline</span>@endif
                                        </div>
                                    @else
                                        <div class="vsk-crow-crcc text-secondary">No active CRCC</div>
                                    @endif
                                </div>
                            </div>
                            @php $ni = $notInspected->get($c->id) ?? ['total' => 0, 'visited' => 0, 'left' => 0]; @endphp
                            <div class="vsk-crow-fig" title="Unique schools visited this month / schools of the cluster"><small>Schools</small><b class="{{ $ni['total'] ? '' : 'is-none' }}">{{ $ni['visited'] }}<span>/{{ $ni['total'] }}</span></b><em>visited this month</em></div>
                            <div class="vsk-crow-fig"><small>Total visits</small><b>{{ $total }}</b>@if ((int) ($st->month_count ?? 0))<em>{{ (int) $st->month_count }} this month</em>@endif</div>
                            <div class="vsk-crow-fig"><small>Last visit</small><b class="{{ $st?->last_date ? '' : 'is-none' }}">{{ $st?->last_date ? \Illuminate\Support\Carbon::parse($st->last_date)->format('d M') : '—' }}</b>@if ($st?->last_date)<em>{{ \Illuminate\Support\Carbon::parse($st->last_date)->diffForHumans(['parts' => 1, 'short' => true]) }}</em>@endif</div>
                            <div class="vsk-crow-fig"><small>Video calls</small><b class="{{ $nCalls ? '' : 'is-none' }}">{{ $nCalls }}</b></div>
                            {{-- 11-12-2026 (round 13, user request "the last video call report icon on the list"): when, how long, the Call
                                 Report of that day for this CRCC, and the verification made on it --}}
                            @php $lc = $crcc ? $lastCalls->get($crcc->id) : null; @endphp
                            <div class="vsk-crow-fig vsk-crow-last"><small>Last call</small>
                                @if ($lc)
                                    <b title="{{ $lc->scheduled_at->format('d-m-Y h:i A') }}">{{ $lc->scheduled_at->format('d M') }}</b>
                                    <em>{{ $lc->duration_seconds ? \App\Support\CallTime::duration($lc->duration_seconds) : $lc->scheduled_at->format('h:i A') }}</em>
                                    <span class="vsk-crow-lcic">
                                        <a href="{{ route('reports.vsk-calls', ['period' => 'custom', 'from' => $lc->scheduled_at->toDateString(), 'to' => $lc->scheduled_at->toDateString(), 'crcc' => $crcc->id]) }}" class="is-report" title="Last video call report" aria-label="Last video call report for {{ $crcc->name }}"><i class="bi bi-clipboard2-data"></i></a>
                                        @if ($lc->verification_id)<a href="{{ route('verifications.show', \App\Models\InspectionVerification::routeKeyFor($lc->verification_id)) }}" class="is-verify" title="Verification made on this call" aria-label="Verification made on the last call"><i class="bi bi-patch-check-fill"></i></a>@endif
                                        @if ($cq = \App\Verification\CallChecklist::summary($lc->checklist))<span class="is-cq" title="Call checklist: {{ $cq }}"><i class="bi bi-list-check"></i></span>@endif
                                    </span>
                                @else<b class="is-none">—</b>@endif
                            </div>
                            <div class="vsk-crow-fig"><small>Verified</small><b>{{ $verified }}<span>/{{ $total }}</span></b></div>
                            <div class="vsk-crow-fig vsk-crow-sched"><small>Scheduled</small>
                                @if ($call?->isLive())<a href="{{ route('vsk-calls.join', $call) }}" target="_blank" rel="noopener" class="call-chip is-live text-decoration-none" data-no-loader><span class="call-dot"></span>Live · Join</a>
                                @elseif ($call)<x-call-time :at="$call->scheduled_at" class="is-chip" />
                                @else<b class="is-none">—</b>@endif
                            </div>
                            <div class="vsk-crow-actions vsk-actions">
                                @if ($crcc)
                                    {{-- 10-12-2026 (user request "already scheduled: only reschedule") --}}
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
                                    @include('vsk.partials.crcc-today-list', ['rows' => $cList, 'near' => $cNear])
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
