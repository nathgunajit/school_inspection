{{-- 10-12-2026 (user request "VSK user: report for video call verification"): VskCallReportController. KPI tiles, filters
     (query string), the calls with their verification, Excel / PDF of the same filters.
     10-12-2026: period tabs (links, filter-partial.js); a VSK user-wise summary for State-wide viewers; talk time.
     10-12-2026 (later, user request "VSK user: the list of calls with filters"): a VSK user gets "My calls" with the school
     search.
     14-12-2026 (round 33, user request "ALL USER CALL REPORT DRILL DOWN – No unnecessary data, only a clean view, easy to
     understand"; choice: area drill-down): one clean page for every user: the period tabs, four tiles, a breadcrumb and ONE
     table: districts → blocks → clusters → CRCCs (each name opens the next level) → that CRCC's calls (read only; a VSK
     user keeps My calls with its actions). Removed from the screen: the hero band, the calls-per-day chart, the status
     donut, the verification bar, the district select and the large leaderboard (now a compact "VSK user-wise" table that
     opens on demand). Every part is a filter region, so drilling, the breadcrumb, tabs and pages load by Ajax. --}}
@php
    $CT = \App\Support\CallTime::class;
    $q = request()->except('page');
    $vFix = (int) ($results['verified_with_corrections'] ?? 0);
    $vBad = (int) ($results['not_verified'] ?? 0);
    $donePct = $kpi['calls'] ? round($kpi['completed'] * 100 / $kpi['calls']) : 0;
    $from = \Illuminate\Support\Carbon::parse($f['from']);
    $to = \Illuminate\Support\Carbon::parse($f['to']);
    // what every drill link keeps: the period (and its dates when custom), the call status, the VSK user, the school search
    $keep = array_filter(['period' => $f['period'], 'status' => $f['status'] ?? null, 'vsk' => $f['vsk'] ?? null, 'q' => $f['q'] ?? null]
        + ($f['period'] === 'custom' ? ['from' => $f['from'], 'to' => $f['to']] : []), fn ($v) => $v !== null && $v !== '');
    $path = array_filter(\Illuminate\Support\Arr::only($f, ['district_id', 'block_id', 'cluster_id']));
    $periodQ = fn ($p) => array_filter(['period' => $p] + ($p === 'custom' ? ['from' => $f['from'], 'to' => $f['to']] : []) + \Illuminate\Support\Arr::except($q, ['period', 'from', 'to']), fn ($v) => $v !== null && $v !== '');
    $vskQ = fn ($id) => array_filter(['vsk' => $id] + \Illuminate\Support\Arr::except($keep, ['vsk']) + $path, fn ($v) => $v !== null && $v !== '');
    $levelName = ['district' => 'District', 'block' => 'Block', 'cluster' => 'Cluster', 'crcc' => 'CRCC'];
    $level = $drill['level'];
    $topCalls = max(1, (int) $drill['rows']->max('calls'));
@endphp
<x-layouts.app title="Video Call Verification Report" icon="bi-clipboard2-data" clean>
    <x-slot:actions>
        @can('export_excel')<span id="vcr-actions" class="d-contents" data-filter-region>
            <x-download-btn kind="excel" :href="route('reports.vsk-calls.export', $q)" download />
            <x-download-btn kind="pdf" check :href="route('reports.vsk-calls.export-pdf', $q)" />
        </span>@endcan
    </x-slot:actions>

    {{-- Period tabs and the dates --}}
    <nav id="vcr-periods" class="vcr-periods vcr-periods-flat mb-3" data-filter-region aria-label="Period">
        @foreach (\App\Http\Controllers\VskCallReportController::PERIODS as $pk => $pl)
            <a href="{{ route('reports.vsk-calls', $periodQ($pk)) }}" class="{{ $f['period'] === $pk ? 'is-active' : '' }}" @if ($f['period'] === $pk) aria-current="page" @endif>{{ $pl }}</a>
        @endforeach
        <span class="vcr-period-dates"><i class="bi bi-calendar3"></i>{{ $from->format('d M Y') }}@if ($f['from'] !== $f['to']) – {{ $to->format('d M Y') }}@endif</span>
    </nav>

    <div id="vcr-stats" data-filter-region data-filter-results>
        <div class="vcr-tiles vcr-tiles-4 mb-3">
            <div class="vcr-tile t-blue"><i class="bi bi-camera-video"></i><b>{{ number_format($kpi['calls']) }}</b><span>Calls</span><em>{{ number_format($kpi['open']) }} open · {{ number_format($kpi['cancelled']) }} cancelled{{ ($kpi['missed'] ?? 0) ? ' · '.number_format($kpi['missed']).' missed' : '' }}</em></div>
            <div class="vcr-tile t-green"><i class="bi bi-check2-circle"></i><b>{{ $donePct }}<small>%</small></b><span>Completed</span><em>{{ number_format($kpi['completed']) }} of {{ number_format($kpi['calls']) }}</em></div>
            <div class="vcr-tile t-orange"><i class="bi bi-stopwatch"></i><b>{{ $kpi['talk'] ? $CT::duration($kpi['talk']) : '—' }}</b><span>Talk time</span><em>{{ number_format($kpi['timed']) }} {{ $kpi['timed'] === 1 ? 'call' : 'calls' }} timed</em></div>
            <div class="vcr-tile t-teal"><i class="bi bi-patch-check"></i><b>{{ number_format($kpi['verified']) }}</b><span>Verified</span><em>With corrections {{ number_format($vFix) }} · not {{ number_format($vBad) }}</em></div>
        </div>
    </div>

    <form method="GET" id="vcr-form" class="filter-bar mb-3" data-filter data-filter-region data-loader-text="Loading video calls…">
        <input type="hidden" name="period" value="{{ $f['period'] }}">
        {{-- 14-12-2026 (round 33): the drill path and the VSK user stay while the other filters change --}}
        @foreach ($path + array_filter(['crcc' => $f['crcc'] ?? null, 'vsk' => $f['vsk'] ?? null]) as $hk => $hv)<input type="hidden" name="{{ $hk }}" value="{{ $hv }}">@endforeach
        <div class="row g-2 align-items-end">
            @if ($f['period'] === 'custom')
                <div class="col-6 col-md-2"><label class="form-label text-sm" for="vf_from">From</label><input id="vf_from" type="date" name="from" value="{{ $f['from'] }}" class="form-control"></div>
                <div class="col-6 col-md-2"><label class="form-label text-sm" for="vf_to">To</label><input id="vf_to" type="date" name="to" value="{{ $f['to'] }}" class="form-control"></div>
            @endif
            <div class="col-6 col-md-2"><label class="form-label text-sm" for="vf_s">Call status</label>
                <select id="vf_s" name="status" class="form-select"><option value="">All</option>
                    @foreach (\App\Models\VskCall::STATUSES as $k => $l)<option value="{{ $k }}" @selected(($f['status'] ?? '') === $k)>{{ $l }}</option>@endforeach</select></div>
            @if (auth()->user()->level->isVsk())
                <div class="col-12 col-md-3"><label class="form-label text-sm" for="vf_q">School</label>
                    <input id="vf_q" name="q" value="{{ $f['q'] ?? '' }}" maxlength="100" class="form-control" placeholder="School name or UDISE" autocomplete="off"></div>
            @endif
            <div class="col-12 col-md-auto"><x-filter-buttons /></div>
        </div>
    </form>

    {{-- The drill-down: breadcrumb + one table --}}
    <div id="vcr-drill-wrap" data-filter-region data-filter-results>
        <nav class="vcr-crumbs mb-2" aria-label="Drill-down">
            @foreach ($drill['crumbs'] as $i => $c)
                @if ($i)<i class="bi bi-chevron-right" aria-hidden="true"></i>@endif
                @if ($loop->last)
                    <span aria-current="page">{{ $c['label'] }}</span>
                @else
                    <a href="{{ route('reports.vsk-calls', $keep + $c['params']) }}">{{ $c['label'] }}</a>
                @endif
            @endforeach
            @if ($f['vsk'] ?? null)<a href="{{ route('reports.vsk-calls', $vskQ(null)) }}" class="vcr-crumb-chip" title="Show every VSK user"><i class="bi bi-person-video3"></i>{{ \App\Models\User::find($f['vsk'], ['id', 'name'])?->name }}<i class="bi bi-x"></i></a>@endif
        </nav>
        @if ($level !== 'calls')
            <section id="vcr-drill" class="card vcr-drill mb-3">
                <div class="vcr-drill-row vcr-drill-head" aria-hidden="true"><span>{{ $levelName[$level] }}</span><span>Calls</span><span>Completed</span><span>Talk time</span><span>Verified</span><span></span></div>
                @forelse ($drill['rows'] as $r)
                    @php $pct = $r->calls ? round($r->completed * 100 / $r->calls) : 0; @endphp
                    <a class="vcr-drill-row" href="{{ route('reports.vsk-calls', $keep + $path + [$r->key => $r->id]) }}">
                        <span class="vcr-drill-name min-w-0">
                            @if ($r->user)<x-user-avatar :user="$r->user" />@else<span class="vcr-drill-ic" aria-hidden="true"><i class="bi {{ ['district' => 'bi-map', 'block' => 'bi-grid-3x3-gap', 'cluster' => 'bi-diagram-3'][$r->level] ?? 'bi-geo' }}"></i></span>@endif
                            <span class="min-w-0"><b class="text-truncate d-block">{{ $r->name }}</b>@if ($r->sub)<small class="text-secondary text-truncate d-block">{{ $r->sub }}</small>@endif</span>
                        </span>
                        <span class="vcr-drill-n" data-label="Calls"><b>{{ number_format($r->calls) }}</b><i class="vcr-spark" aria-hidden="true"><i style="width: {{ round($r->calls * 100 / $topCalls) }}%"></i></i></span>
                        <span class="vcr-drill-n" data-label="Completed"><span class="vcr-meter" aria-hidden="true"><i style="width: {{ $pct }}%"></i></span><b>{{ $pct }}%</b></span>
                        <span class="vcr-drill-n" data-label="Talk time">{{ $r->talk ? $CT::duration($r->talk) : '—' }}</span>
                        <span class="vcr-drill-n" data-label="Verified">{{ number_format($r->verified) }}</span>
                        <span class="vcr-drill-go" aria-hidden="true"><i class="bi bi-chevron-right"></i></span>
                    </a>
                @empty
                    <x-empty-state icon="bi-camera-video" title="No video calls in this period" />
                @endforelse
            </section>
        @endif
    </div>

    {{-- VSK user-wise (State-wide viewers): compact, opens on demand; a name filters the page by that VSK user --}}
    <div id="vcr-by-vsk-wrap" data-filter-region>
    @if ($byVsk->isNotEmpty())
        <details id="vcr-by-vsk" class="card vcr-byvsk mb-3" @if ($f['vsk'] ?? null) open @endif>
            <summary><i class="bi bi-person-video3 text-primary"></i><b>VSK user-wise</b><span class="vsk-count">{{ $byVsk->count() }}</span><i class="bi bi-chevron-down ms-auto"></i></summary>
            <div class="vcr-drill">
                <div class="vcr-drill-row vcr-drill-head" aria-hidden="true"><span>VSK user</span><span>Calls</span><span>Completed</span><span>Talk time</span><span>Verified</span><span></span></div>
                @foreach ($byVsk as $b)
                    @php $bPct = $b->calls ? round($b->completed * 100 / $b->calls) : 0; @endphp
                    <a class="vcr-drill-row {{ (int) ($f['vsk'] ?? 0) === $b->id ? 'is-active' : '' }}" href="{{ route('reports.vsk-calls', $vskQ($b->id)) }}">
                        <span class="vcr-drill-name min-w-0">@if ($b->user)<x-user-avatar :user="$b->user" />@endif<b class="text-truncate">{{ $b->user?->name ?? 'User #'.$b->id }}</b></span>
                        <span class="vcr-drill-n" data-label="Calls"><b>{{ $b->calls }}</b></span>
                        <span class="vcr-drill-n" data-label="Completed"><span class="vcr-meter" aria-hidden="true"><i style="width: {{ $bPct }}%"></i></span><b>{{ $bPct }}%</b></span>
                        <span class="vcr-drill-n" data-label="Talk time">{{ $b->talk ? $CT::duration($b->talk) : '—' }}</span>
                        <span class="vcr-drill-n" data-label="Verified">{{ $b->verified }}</span>
                        <span class="vcr-drill-go" aria-hidden="true"><i class="bi bi-chevron-right"></i></span>
                    </a>
                @endforeach
            </div>
        </details>
    @endif
    </div>

    <div id="vcr-results-wrap" data-filter-region data-filter-results>
    @if ($rows)
        @php $mine = auth()->user()->level->isVsk(); @endphp
        <section id="vcr-results" class="card vcr-list vcl-list">
            <div class="vsk-panel-head"><span class="vsk-ph-ic is-violet" aria-hidden="true"><i class="bi bi-camera-video-fill"></i></span><h3>{{ $mine ? 'My calls' : 'Calls' }}</h3><span class="vsk-count">{{ $rows->total() }}</span></div>
            @if ($mine)
                {{-- 11-12-2026 (round 15): aligned columns with the VSK user's actions (vsk.partials.call-row) --}}
                @if ($rows->isNotEmpty())@include('vsk.partials.call-row-head')@endif
                @forelse ($rows as $c)
                    @include('vsk.partials.call-row', ['c' => $c, 'me' => auth()->user()])
                @empty
                    <x-empty-state icon="bi-camera-video" title="No video calls match" />
                @endforelse
            @else
                {{-- 14-12-2026 (round 33): read only, the same for every other viewer --}}
                @forelse ($rows as $c)
                    @include('reports.vsk-calls.partials.call-line', ['c' => $c])
                @empty
                    <x-empty-state icon="bi-camera-video" title="No video calls match" />
                @endforelse
            @endif
            @if ($rows->total())
                <div class="vsk-pager">
                    <span class="text-xs text-secondary">{{ $rows->firstItem() }}–{{ $rows->lastItem() }} of {{ $rows->total() }}</span>
                    @if ($rows->hasPages())<div class="ms-auto">{{ $rows->onEachSide(1)->links('pagination.compact') }}</div>@endif
                </div>
            @endif
        </section>
    @endif
    </div>
</x-layouts.app>
