{{--
    14-12-2026 (round 31, user request "State Admin Dashboard: Frequently CRCC visit daily 0, 1, 2, more than 2 schools,
    cluster count"): the clusters of the area by the schools their CRCCs inspected on one day (DashboardComparison::
    crccVisits()). The day picker reloads #dashMain in place (data-filter, filter-partial.js); the period and the State
    Admin's area view are kept. $cp = DashboardComparison::for(), $vq = the area view query.
--}}
@php
    $v = $cp['visits'];
    $total = max(1, $v['total']);
    $day = \Illuminate\Support\Carbon::parse($v['day']);
    $tiles = [
        ['0', 'No school', 'bi-dash-circle', 'is-none'],
        ['1', '1 school', 'bi-1-circle', 'is-one'],
        ['2', '2 schools', 'bi-2-circle', 'is-two'],
        ['more', 'More than 2', 'bi-check2-all', 'is-more'],
    ];
    $pct = fn (int $n) => rtrim(rtrim(number_format($n * 100 / $total, 1), '0'), '.').'%';
@endphp
<section class="card chart-card dash-visits" aria-labelledby="dashVisitsTitle">
    <header class="chart-head">
        <span class="chart-head-icon"><i class="bi bi-person-walking"></i></span>
        <div class="min-w-0 flex-grow-1">
            <h3 class="chart-title" id="dashVisitsTitle">CRCC school visits in a day</h3>
            <p class="chart-sub">{{ number_format($v['total']) }} clusters by the schools their CRCC visited · {{ $day->isToday() ? 'Today' : $day->format('l') }}</p>
        </div>
        <form method="GET" action="{{ route('dashboard') }}" class="dash-visits-day" data-filter data-loader-text="Loading the dashboard…">
            @if ($cp['view'] !== 'month')<input type="hidden" name="view" value="{{ $cp['view'] }}">@endif
            @foreach ($vq as $k => $val)<input type="hidden" name="{{ $k }}" value="{{ $val }}">@endforeach
            <label class="visually-hidden" for="visitsDay">Day</label>
            <input type="date" id="visitsDay" name="day" value="{{ $v['day'] }}" max="{{ today()->toDateString() }}" min="{{ today()->subYear()->toDateString() }}"
                   class="form-control" data-no-star>
            {{-- 15-12-2026 (round 42): the day applies on Apply only --}}
            <button class="btn btn-primary dash-visits-apply" data-loading-text="Loading…" title="Show this day"><i class="bi bi-funnel"></i><span class="visually-hidden">Apply</span></button>
        </form>
    </header>
    <div class="dash-visits-bar" role="img" aria-label="Clusters: {{ collect($tiles)->map(fn ($t) => $t[1].' '.$v['counts'][$t[0]])->implode(', ') }}">
        @foreach ($tiles as [$k, $label, $icon, $cls])
            @if ($v['counts'][$k])<span class="{{ $cls }}" style="width: {{ $v['counts'][$k] * 100 / $total }}%" title="{{ $label }}: {{ number_format($v['counts'][$k]) }}"></span>@endif
        @endforeach
    </div>
    <div class="row g-2 dash-visits-tiles">
        @foreach ($tiles as [$k, $label, $icon, $cls])
            <div class="col-6 col-lg-3">
                <div class="dash-visits-tile {{ $cls }}">
                    <span class="dvt-ic"><i class="bi {{ $icon }}"></i></span>
                    <span class="dvt-body">
                        <span class="dvt-n">{{ number_format($v['counts'][$k]) }}</span>
                        <span class="dvt-l">{{ $label }}</span>
                        <span class="dvt-p">{{ $pct($v['counts'][$k]) }} of clusters</span>
                    </span>
                </div>
            </div>
        @endforeach
    </div>
</section>
