{{-- 10-12-2026 (user request "VSK user: report for video call verification"): VskCallReportController. KPI tiles, filters
     (query string), the calls with their verification, Excel / PDF of the same filters.
     10-12-2026 (user request "State Admin: VSK user wise call report, latest call list, daily / weekly / monthly / yearly"):
     period tabs (links, filter-partial.js), a VSK user filter and the "VSK user-wise" card (State-wide viewers).
     10-12-2026 (later, user request "more creative, clean, elegant and attractive VSK-wise call report; how much time spent
     on the call"): a hero band (title, dates, period tabs), five KPI tiles (calls, completed %, verified, talk time,
     average call), calls per day / month (<x-chart.columns>) and the call status donut (<x-chart.pie>) with the
     verification bar, a VSK user-wise leaderboard (rank, avatar, districts, completion meter, calls, verified, talk time,
     last call) and the latest calls with the time on each call. The verification shows the item counts again.
     10-12-2026 (later, user request): the "Latest calls" list and the "Call about" / "Verification" filters are hidden;
     every call is still in the Excel / PDF.
     10-12-2026 (later, user request "VSK user: the list of calls with filters"): a VSK user ($rows set) gets "My calls" with
     the Call about / Verification / school filters; the State Admin's report stays without the list. --}}
@php
    $CT = \App\Support\CallTime::class;
    $VD = \App\Verification\VerificationDefinition::class;
    $resTone = ['verified' => 'is-ok', 'verified_with_corrections' => 'is-warn', 'not_verified' => 'is-bad'];
    $resIcon = ['verified' => 'bi-patch-check-fill', 'verified_with_corrections' => 'bi-patch-exclamation-fill', 'not_verified' => 'bi-x-octagon-fill'];
    $satTone = ['satisfactory' => 'badge-soft-success', 'needs_improvement' => 'badge-soft-warning', 'not_satisfactory' => 'badge-soft-danger'];
    $stTone = ['completed' => 'is-ok', 'cancelled' => 'is-muted', 'scheduled' => 'is-open'];
    $q = request()->except('page');
    $vOk = (int) ($results['verified'] ?? 0);
    $vFix = (int) ($results['verified_with_corrections'] ?? 0);
    $vBad = (int) ($results['not_verified'] ?? 0);
    $vAll = max(1, $vOk + $vFix + $vBad);
    $pct = fn ($n) => round($n * 100 / $vAll, 1);
    $donePct = $kpi['calls'] ? round($kpi['completed'] * 100 / $kpi['calls']) : 0;
    $avg = $kpi['timed'] ? intdiv($kpi['talk'], $kpi['timed']) : null;
    $from = \Illuminate\Support\Carbon::parse($f['from']);
    $to = \Illuminate\Support\Carbon::parse($f['to']);
    $periodQ = fn ($p) => array_filter(['period' => $p] + ($p === 'custom' ? ['from' => $f['from'], 'to' => $f['to']] : []) + \Illuminate\Support\Arr::except($q, ['period', 'from', 'to']), fn ($v) => $v !== null && $v !== '');
    $vskQ = fn ($id) => array_filter(['vsk' => $id, 'period' => $f['period']] + ($f['period'] === 'custom' ? ['from' => $f['from'], 'to' => $f['to']] : []) + \Illuminate\Support\Arr::except($q, ['vsk', 'period', 'from', 'to']), fn ($v) => $v !== null && $v !== '');
    $statusParts = [
        ['label' => 'Completed', 'value' => $kpi['completed'], 'class' => 'vc-done'],
        ['label' => 'Open', 'value' => $kpi['open'], 'class' => 'vc-open'],
        ['label' => 'Cancelled', 'value' => $kpi['cancelled'], 'class' => 'vc-cancel'],
    ];
    $topCalls = max(1, (int) $byVsk->max('calls'));
@endphp
<x-layouts.app title="Video Call Verification Report" icon="bi-clipboard2-data">
    <x-slot:actions>
        @can('export_excel')<span id="vcr-actions" class="d-contents" data-filter-region>
            <a href="{{ route('reports.vsk-calls.export', $q) }}" class="btn btn-soft-success" download data-no-loader><i class="bi bi-file-earmark-excel"></i><span class="d-none d-sm-inline">Excel</span></a>
            <a href="{{ route('reports.vsk-calls.export-pdf', $q) }}" class="btn btn-soft-danger" download data-no-loader><i class="bi bi-file-earmark-pdf"></i><span class="d-none d-sm-inline">PDF</span></a>
        </span>@endcan
    </x-slot:actions>

    {{-- Hero: what the report is, the dates and the period tabs --}}
    <section class="vcr-hero mb-3">
        <div class="vcr-hero-text">
            <span class="vcr-hero-ic"><i class="bi bi-clipboard2-data"></i></span>
            <div class="min-w-0">
                <h2>Video calls · VSK ↔ CRCC</h2>
                <p>Who called whom, how long they talked and what was verified.</p>
            </div>
        </div>
        <nav id="vcr-periods" class="vcr-periods" data-filter-region aria-label="Period">
            @foreach (\App\Http\Controllers\VskCallReportController::PERIODS as $pk => $pl)
                <a href="{{ route('reports.vsk-calls', $periodQ($pk)) }}" class="{{ $f['period'] === $pk ? 'is-active' : '' }}" @if ($f['period'] === $pk) aria-current="page" @endif>{{ $pl }}</a>
            @endforeach
            <span class="vcr-period-dates"><i class="bi bi-calendar3"></i>{{ $from->format('d M Y') }}@if ($f['from'] !== $f['to']) – {{ $to->format('d M Y') }}@endif</span>
        </nav>
    </section>

    <div id="vcr-stats" data-filter-region data-filter-results>
        <div class="vcr-tiles mb-3">
            <div class="vcr-tile t-blue"><i class="bi bi-camera-video"></i><b>{{ number_format($kpi['calls']) }}</b><span>Calls</span><em>{{ number_format($kpi['open']) }} still open</em></div>
            <div class="vcr-tile t-green"><i class="bi bi-check2-circle"></i><b>{{ $donePct }}<small>%</small></b><span>Completed</span><em>{{ number_format($kpi['completed']) }} of {{ number_format($kpi['calls']) }} · {{ number_format($kpi['cancelled']) }} cancelled</em></div>
            <div class="vcr-tile t-teal"><i class="bi bi-patch-check"></i><b>{{ number_format($kpi['verified']) }}</b><span>Verified</span><em>{{ number_format($vFix) }} with corrections · {{ number_format($vBad) }} not</em></div>
            <div class="vcr-tile t-orange"><i class="bi bi-stopwatch"></i><b>{{ $kpi['talk'] ? $CT::duration($kpi['talk']) : '—' }}</b><span>Talk time</span><em>{{ number_format($kpi['timed']) }} {{ $kpi['timed'] === 1 ? 'call' : 'calls' }} timed</em></div>
            <div class="vcr-tile t-violet"><i class="bi bi-hourglass-split"></i><b>{{ $avg !== null ? $CT::duration($avg) : '—' }}</b><span>Average call</span><em>from joining to the end</em></div>
        </div>

        @if ($kpi['calls'])
            <div class="row g-3 mb-3">
                <div class="col-lg-8">
                    <section class="card chart-card h-100">
                        <header class="chart-head">
                            <span class="chart-head-icon"><i class="bi bi-bar-chart"></i></span>
                            <div class="min-w-0"><h3 class="chart-title">Calls {{ $from->diffInDays($to) > 62 ? 'per month' : 'per day' }}</h3>
                                <p class="chart-sub">Every call scheduled in the period, any status</p></div>
                        </header>
                        <x-chart.columns :points="$trend" unit="calls" :every="count($trend) > 16 ? 5 : 1" height="9rem" :values="count($trend) <= 12" />
                    </section>
                </div>
                <div class="col-lg-4">
                    <section class="card chart-card h-100">
                        <header class="chart-head">
                            <span class="chart-head-icon"><i class="bi bi-pie-chart"></i></span>
                            <div class="min-w-0"><h3 class="chart-title">Call status</h3></div>
                        </header>
                        <div class="chart-pie-row">
                            <x-chart.pie unit="call(s)" :center="number_format($kpi['calls'])" caption="calls" :parts="$statusParts" />
                            <ul class="chart-legend-list">
                                @foreach ($statusParts as $p)
                                    <li class="{{ $p['value'] ? '' : 'is-empty' }}"><span class="chart-key {{ $p['class'] }}"></span>{{ $p['label'] }}<b>{{ number_format($p['value']) }}</b><small>{{ $kpi['calls'] ? round($p['value'] * 100 / $kpi['calls']) : 0 }}%</small></li>
                                @endforeach
                            </ul>
                        </div>
                        @if ($kpi['verified'])
                            <div class="vcr-bar-wrap">
                                <div class="text-xs text-secondary mb-1">Verification of the inspections</div>
                                <div class="vcr-bar" role="img" aria-label="Verified {{ $vOk }}, with corrections {{ $vFix }}, not verified {{ $vBad }}">
                                    @if ($vOk)<span class="is-ok" style="width: {{ $pct($vOk) }}%"></span>@endif
                                    @if ($vFix)<span class="is-warn" style="width: {{ $pct($vFix) }}%"></span>@endif
                                    @if ($vBad)<span class="is-bad" style="width: {{ $pct($vBad) }}%"></span>@endif
                                </div>
                                <div class="vcr-legend">
                                    <span><i class="is-ok"></i>Verified {{ $vOk }}</span>
                                    <span><i class="is-warn"></i>With corrections {{ $vFix }}</span>
                                    <span><i class="is-bad"></i>Not verified {{ $vBad }}</span>
                                </div>
                            </div>
                        @endif
                    </section>
                </div>
            </div>
        @endif
    </div>

    <form method="GET" id="vcr-form" class="filter-bar mb-3" data-filter data-filter-region data-loader-text="Loading video calls…">
        <input type="hidden" name="period" value="{{ $f['period'] }}">
        <div class="row g-2 align-items-end">
            @if ($f['period'] === 'custom')
                <div class="col-6 col-md-2"><label class="form-label text-sm" for="vf_from">From</label><input id="vf_from" type="date" name="from" value="{{ $f['from'] }}" class="form-control"></div>
                <div class="col-6 col-md-2"><label class="form-label text-sm" for="vf_to">To</label><input id="vf_to" type="date" name="to" value="{{ $f['to'] }}" class="form-control"></div>
            @endif
            @if ($vskUsers->isNotEmpty())
                <div class="col-12 col-md-3"><label class="form-label text-sm" for="vf_v">VSK user</label>
                    <select id="vf_v" name="vsk" class="form-select"><option value="">All VSK users</option>
                        @foreach ($vskUsers as $vu)<option value="{{ $vu->id }}" @selected((int) ($f['vsk'] ?? 0) === $vu->id)>{{ $vu->name }}</option>@endforeach</select></div>
            @endif
            @if ($districts->isNotEmpty())
                <div class="col-12 col-md-3"><label class="form-label text-sm" for="vf_d">District</label>
                    <select id="vf_d" name="district_id" class="form-select"><option value="">All districts</option>
                        @foreach ($districts as $d)<option value="{{ $d->id }}" @selected((int) ($f['district_id'] ?? 0) === $d->id)>{{ $d->label }}</option>@endforeach</select></div>
            @endif
            <div class="col-12 col-md-3"><label class="form-label text-sm" for="vf_c">CRCC</label>
                <select id="vf_c" name="crcc" class="form-select"><option value="">All CRCCs</option>
                    @foreach ($crccs as $c)<option value="{{ $c->id }}" @selected((int) ($f['crcc'] ?? 0) === $c->id)>{{ $c->name }}</option>@endforeach</select></div>
            <div class="col-6 col-md-2"><label class="form-label text-sm" for="vf_s">Call status</label>
                <select id="vf_s" name="status" class="form-select"><option value="">All</option>
                    @foreach (\App\Models\VskCall::STATUSES as $k => $l)<option value="{{ $k }}" @selected(($f['status'] ?? '') === $k)>{{ $l }}</option>@endforeach</select></div>
            @if ($rows)
                <div class="col-6 col-md-2"><label class="form-label text-sm" for="vf_st">Call about</label>
                    <select id="vf_st" name="stage" class="form-select"><option value="">All</option>
                        @foreach (\App\Models\VskCall::STAGES + ['general' => 'General call'] as $k => $l)<option value="{{ $k }}" @selected(($f['stage'] ?? '') === $k)>{{ $l }}</option>@endforeach</select></div>
                <div class="col-6 col-md-2"><label class="form-label text-sm" for="vf_r">Verification</label>
                    <select id="vf_r" name="result" class="form-select"><option value="">All</option>
                        @foreach ($VD::RESULTS + ['none' => 'Not verified yet'] as $k => $l)<option value="{{ $k }}" @selected(($f['result'] ?? '') === $k)>{{ $l }}</option>@endforeach</select></div>
                <div class="col-12 col-md-3"><label class="form-label text-sm" for="vf_q">School</label>
                    <input id="vf_q" name="q" value="{{ $f['q'] ?? '' }}" maxlength="100" class="form-control" placeholder="School name or UDISE" autocomplete="off"></div>
            @endif
            <div class="col-12 col-md-auto"><x-filter-buttons /></div>
        </div>
    </form>

    {{-- VSK user-wise leaderboard (State-wide viewers): the latest caller first; the name filters the list --}}
    @if ($byVsk->isNotEmpty() || $vskUsers->isNotEmpty())
        <section id="vcr-by-vsk" class="card vcr-list mb-3" data-filter-region>
            <div class="vsk-panel-head"><h3><i class="bi bi-trophy text-warning me-1"></i>VSK user-wise</h3><span class="vsk-count">{{ $byVsk->count() }}</span>
                @if ($f['vsk'] ?? null)<a href="{{ route('reports.vsk-calls', $vskQ(null)) }}" class="ms-auto text-sm">All VSK users</a>@endif</div>
            @if ($byVsk->isEmpty())
                <div class="text-sm text-secondary px-3 pb-3">No calls by a VSK user in this period.</div>
            @else
                <div class="vcr-leads">
                    <div class="vcr-lead vcr-lead-head" aria-hidden="true"><span></span><span>VSK user</span><span>Completed</span><span>Calls</span><span>Verified</span><span>Talk time</span><span>Last call</span></div>
                    @foreach ($byVsk as $i => $b)
                        @php $bPct = $b->calls ? round($b->completed * 100 / $b->calls) : 0; @endphp
                        <div class="vcr-lead {{ (int) ($f['vsk'] ?? 0) === $b->id ? 'is-active' : '' }}">
                            <span class="vcr-rank {{ $i < 3 ? 'r'.($i + 1) : '' }}">{{ $i + 1 }}</span>
                            <div class="vcr-lead-who min-w-0">
                                @if ($b->user)<x-user-avatar :user="$b->user" />@endif
                                <div class="min-w-0">
                                    <a href="{{ route('reports.vsk-calls', $vskQ($b->id)) }}" class="fw-semibold text-decoration-none">{{ $b->user?->name ?? 'User #'.$b->id }}</a>
                                    <div class="text-xs text-secondary text-truncate">{{ $b->user?->vskDistricts->map(fn ($d) => $d->label)->implode(', ') }}</div>
                                </div>
                            </div>
                            <div class="vcr-lead-meter" title="{{ $b->completed }} completed · {{ $b->open }} open · {{ $b->cancelled }} cancelled">
                                <div class="vcr-meter"><i style="width: {{ $bPct }}%"></i></div>
                                <span class="text-xs"><b>{{ $bPct }}%</b> <span class="text-secondary">· {{ $b->completed }} done · {{ $b->open }} open · {{ $b->cancelled }} cancelled</span></span>
                            </div>
                            <div class="vcr-lead-n"><b>{{ $b->calls }}</b><span class="d-lg-none"> calls</span><div class="vcr-spark" aria-hidden="true"><i style="width: {{ round($b->calls * 100 / $topCalls) }}%"></i></div></div>
                            <div class="vcr-lead-n"><b>{{ $b->verified }}</b><span class="d-lg-none"> verified</span></div>
                            <div class="vcr-lead-n"><i class="bi bi-stopwatch text-secondary"></i> {{ $b->talk ? $CT::duration($b->talk) : '—' }}</div>
                            <div class="vcr-lead-last text-sm">{{ $b->last_at ? $CT::label($b->last_at) : '—' }}</div>
                        </div>
                    @endforeach
                </div>
            @endif
        </section>
    @endif

    @if ($rows)
        <section id="vcr-results" class="card vcr-list" data-filter-region data-filter-results>
            <div class="vsk-panel-head"><h3>My calls</h3><span class="vsk-count">{{ $rows->total() }}</span></div>
            @forelse ($rows as $c)
                @php
                    $school = $c->school ?? $c->inspection?->school;
                    $chk = (int) $c->v_correct + (int) $c->v_incorrect + (int) $c->v_unchecked;
                    $clSum = \App\Verification\CallChecklist::summary($c->checklist);
                @endphp
                <article class="vcr-row">
                    <div class="vcr-date">
                        <b>{{ $c->scheduled_at->format('d') }}</b><span>{{ $c->scheduled_at->format('M') }}</span><em>{{ $CT::clock($c->scheduled_at) }}</em>
                    </div>
                    <div class="vcr-main">
                        <div class="vcr-school">{{ $school?->name ?? 'General call' }}@if ($school)<small>{{ $school->udise_code }}</small>@endif</div>
                        <div class="vcr-sub">
                            <span><i class="bi bi-person"></i>{{ $c->crcc?->name }}</span>
                            @if ($cl = $c->crcc?->currentJurisdiction?->cluster?->label)<span class="text-truncate">{{ $cl }}</span>@endif
                            <span class="vcr-chip">{{ $c->stage ? $c->subjectLabel() : ($school ? 'School visit' : 'General call') }}</span>
                            <span class="vcr-chip {{ $stTone[$c->status] ?? '' }}">{{ \App\Models\VskCall::STATUSES[$c->status] ?? $c->status }}</span>
                            @if ($c->duration_seconds !== null)<span class="vcr-chip is-time"><i class="bi bi-stopwatch"></i>{{ $CT::duration($c->duration_seconds) }}</span>@endif
                            @if ($clSum)<span class="vcr-chip"><i class="bi bi-ui-checks"></i>{{ $clSum }}</span>@endif
                        </div>
                        @if ($c->outcome)<div class="vcr-outcome"><i class="bi bi-chat-left-text"></i>{{ \Illuminate\Support\Str::limit($c->outcome, 140) }}</div>@endif
                    </div>
                    <div class="vcr-verify">
                        @if ($c->v_id)
                            <div class="vcr-result {{ $resTone[$c->v_result] ?? '' }}"><i class="bi {{ $resIcon[$c->v_result] ?? 'bi-patch-check' }}"></i>{{ $VD::RESULTS[$c->v_result] ?? $c->v_result }}</div>
                            @if ($chk)
                                <div class="vcr-checks" aria-hidden="true">
                                    <span class="is-ok" style="width: {{ round((int) $c->v_correct * 100 / $chk, 1) }}%"></span><span class="is-bad" style="width: {{ round((int) $c->v_incorrect * 100 / $chk, 1) }}%"></span>
                                </div>
                                <div class="text-xs text-secondary">{{ (int) $c->v_correct }} correct · {{ (int) $c->v_incorrect }} not correct · {{ (int) $c->v_unchecked }} not checked</div>
                            @endif
                            @if ($sat = $VD::SATISFACTION[$c->v_satisfaction] ?? null)<span class="badge-soft {{ $satTone[$c->v_satisfaction] }}">{{ $sat }}</span>@endif
                        @else
                            <span class="vcr-result is-none">{{ $c->inspection_id ? 'Not verified yet' : 'No inspection' }}</span>
                        @endif
                    </div>
                    <div class="vcr-open">
                        @if ($c->v_id)<a href="{{ route('verifications.show', \App\Models\InspectionVerification::routeKeyFor($c->v_id)) }}" class="btn btn-sm btn-ghost" title="Open the verification" aria-label="Open the verification"><i class="bi bi-patch-check"></i></a>
                        @elseif ($c->inspection)<a href="{{ route('inspections.show', $c->inspection) }}" class="btn btn-sm btn-ghost" title="Open the inspection report" aria-label="Open the inspection report"><i class="bi bi-file-earmark-text"></i></a>@endif
                    </div>
                </article>
            @empty
                <x-empty-state icon="bi-camera-video" title="No video calls match" />
            @endforelse
            @if ($rows->total())
                {{-- 10-12-2026 (round 8): the count always, the page links when there is more than one page (Ajax: the region) --}}
                <div class="vsk-pager">
                    <span class="text-xs text-secondary">{{ $rows->firstItem() }}–{{ $rows->lastItem() }} of {{ $rows->total() }}</span>
                    @if ($rows->hasPages())<div class="ms-auto">{{ $rows->onEachSide(1)->links('pagination.compact') }}</div>@endif
                </div>
            @endif
        </section>
    @endif
</x-layouts.app>
