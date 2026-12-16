{{--
    14-12-2026 (round 31, user request "State Admin Dashboard: Frequently CRCC visit daily 0, 1, 2, more than 2 schools,
    cluster count"): the clusters of the area by the schools their CRCCs inspected on one day (DashboardComparison::
    crccVisits()). The day picker reloads #dashMain in place (data-filter, filter-partial.js); the period and the State
    Admin's area view are kept. $cp = DashboardComparison::for(), $vq = the area view query.
    15-12-2026 (round 46, user request "CRCC school visits in a day not clear, make it clear with graph or figure"): one
    plain sentence (X of Y CRCCs went out, N schools in all), a ring of the CRCCs who went out and a column chart of the
    clusters by the number of schools their CRCC visited (0, 1, 2, more than 2), each column with its count and share.
    15-12-2026 (round 49, user request "CRCC school visits in a day: a more understandable heading"): "Schools visited by
    CRCCs in a day", CRCC spelt out, and a line saying what a column means.
    16-12-2026 (round 53, user request "Number of schools visited by CRCCs per day: Ajax without refresh / URL"): the day
    picker, the previous / next day arrows and Today load only this card (dashboard.visits, resources/js/dash-visits.js);
    the page and its URL stay. Without JS the form and links still open the dashboard with ?day=. $vq = the area view query.
--}}
@php
    $v = $cp['visits'];
    $total = max(1, $v['total']);
    $day = \Illuminate\Support\Carbon::parse($v['day']);
    $dayText = $day->isToday() ? 'Today' : ($day->isYesterday() ? 'Yesterday' : $day->format('j M Y'));
    $visited = $v['visited'] ?? ($v['total'] - $v['counts']['0']);
    $schools = $v['schools'] ?? null;
    // key, axis figure, name, column class (literal for the CSS purge)
    $cols = [
        ['0', '0', 'No school visited', 'is-none'],
        ['1', '1', '1 school', 'is-one'],
        ['2', '2', '2 schools', 'is-two'],
        ['more', '3+', 'More than 2', 'is-more'],
    ];
    $top = max(1, ...array_values($v['counts']));
    $keepQ = $vq + ($cp['view'] !== 'month' ? ['view' => $cp['view']] : []);
    $prevDay = $day->copy()->subDay();
    $nextDay = $day->copy()->addDay();
    $hasPrev = $prevDay->gte(today()->subYear());
    $hasNext = $nextDay->lte(today());
    $dayHref = fn ($d) => route('dashboard', $keepQ + ($d->isToday() ? [] : ['day' => $d->toDateString()]));
    $pct = fn (int $n) => rtrim(rtrim(number_format($n * 100 / $total, 1), '0'), '.').'%';
@endphp
<section class="card chart-card dash-visits card-fill" aria-labelledby="dashVisitsTitle" aria-live="polite" data-dash-visits data-visits-url="{{ route('dashboard.visits', $keepQ) }}">
    <header class="chart-head">
        <span class="chart-head-icon"><i class="bi bi-person-walking"></i></span>
        <div class="min-w-0 flex-grow-1">
            <h3 class="chart-title" id="dashVisitsTitle">Number of Schools Visited by CRCCs per Day</h3>
            <p class="chart-sub">{{ $dayText }}: how many schools each cluster's CRCC (Cluster Resource Centre Coordinator) inspected</p>
        </div>
        <form method="GET" action="{{ route('dashboard') }}" class="dash-visits-day" data-visits-form data-no-loader>
            @foreach ($keepQ as $k => $val)<input type="hidden" name="{{ $k }}" value="{{ $val }}">@endforeach
            @if ($hasPrev)
                <a href="{{ $dayHref($prevDay) }}" class="dv-step" data-visits-day="{{ $prevDay->toDateString() }}" data-no-partial data-no-loader title="Previous day ({{ $prevDay->format('j M') }})" aria-label="Previous day"><i class="bi bi-chevron-left"></i></a>
            @else
                <span class="dv-step is-off" aria-hidden="true"><i class="bi bi-chevron-left"></i></span>
            @endif
            <label class="visually-hidden" for="visitsDay">Day</label>
            <input type="date" id="visitsDay" name="day" value="{{ $v['day'] }}" max="{{ today()->toDateString() }}" min="{{ today()->subYear()->toDateString() }}"
                   class="form-control" data-no-star>
            {{-- 15-12-2026 (round 42): a picked day applies on Apply only --}}
            <button class="btn btn-primary dash-visits-apply" title="Show this day"><i class="bi bi-funnel"></i><span class="visually-hidden">Apply</span></button>
            @if ($hasNext)
                <a href="{{ $dayHref($nextDay) }}" class="dv-step" data-visits-day="{{ $nextDay->toDateString() }}" data-no-partial data-no-loader title="Next day ({{ $nextDay->format('j M') }})" aria-label="Next day"><i class="bi bi-chevron-right"></i></a>
            @else
                <span class="dv-step is-off" aria-hidden="true"><i class="bi bi-chevron-right"></i></span>
            @endif
            @unless ($day->isToday())
                <a href="{{ $dayHref(today()) }}" class="dv-today" data-visits-day="{{ today()->toDateString() }}" data-no-partial data-no-loader>Today</a>
            @endunless
        </form>
    </header>

    @if ($v['total'] === 0)
        <div class="dash-empty card-grow"><i class="bi bi-grid-3x3-gap"></i>No cluster with an active school in this area.</div>
    @else
        <p class="dv-lead">
            <i class="bi bi-info-circle"></i>
            <span>{{ $dayText }}, <b>{{ number_format($visited) }}</b> of <b>{{ number_format($v['total']) }}</b> CRCCs ({{ $pct($visited) }}) visited at least one school{{ $schools !== null ? ', ' : '' }}@if ($schools !== null)<b>{{ number_format($schools) }}</b> {{ \Illuminate\Support\Str::plural('school', $schools).' in all' }}@endif.
                <b>{{ number_format($v['counts']['0']) }}</b> {{ \Illuminate\Support\Str::plural('cluster', $v['counts']['0']) }} had no visit.</span>
        </p>
        <div class="dv-body card-grow">
            <div class="dv-ring">
                <x-chart.pie :parts="[
                        ['label' => '1 school', 'value' => $v['counts']['1'], 'class' => 'dv-one'],
                        ['label' => '2 schools', 'value' => $v['counts']['2'], 'class' => 'dv-two'],
                        ['label' => 'More than 2', 'value' => $v['counts']['more'], 'class' => 'dv-more'],
                    ]" :total="$v['total']" :center="$pct($visited)" caption="CRCC visited" unit="clusters" />
                <small>{{ number_format($visited) }} of {{ number_format($v['total']) }} clusters</small>
            </div>
            <div class="dv-chart">
                <div class="dv-hist" role="img" aria-label="Clusters by schools their CRCC visited: {{ collect($cols)->map(fn ($c) => $c[2].' '.$v['counts'][$c[0]])->implode(', ') }}">
                    @foreach ($cols as [$k, $x, $label, $cls])
                        @php $n = $v['counts'][$k]; @endphp
                        <div class="dv-col {{ $cls }}" title="{{ $label }}: {{ number_format($n) }} {{ \Illuminate\Support\Str::plural('cluster', $n) }} ({{ $pct($n) }})">
                            <span class="dv-val"><b>{{ number_format($n) }}</b><small>{{ $pct($n) }}</small></span>
                            <span class="dv-bar"><i style="height: {{ $n ? max(3, round($n * 100 / $top, 1)) : 0 }}%"></i></span>
                            <span class="dv-x"><b>{{ $x }}</b><small>{{ $label }}</small></span>
                        </div>
                    @endforeach
                </div>
                <p class="dv-axis">Each column = the clusters whose CRCC visited that many schools <i class="bi bi-arrow-right"></i> · taller column, more clusters</p>
            </div>
        </div>
    @endif
</section>
