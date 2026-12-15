{{--
    14-12-2026 (round 27, user request "Dashboard only comparison of inspected schools and VSK user video calls, monthly,
    weekly and yearly; unnecessary reporting removed"): the whole graph dashboard (State Admin, District Programmer, Block
    MIS, the State Admin's area view). $cp = DashboardComparison::for(). A Weekly / Monthly / Yearly switch (?view=, loads
    #dashMain in place, filter-partial.js), four tiles for the current week / month / year with the change against the
    one before, and one chart: schools inspected and video calls side by side.
    14-12-2026 (round 31): then the CRCC visits of a day (crcc-visits) and the Top 10 areas (top10); the period links keep
    the chosen day.
--}}
@php
    $cur = $cp['current'];
    $prev = $cp['previous'];
    $vq = $viewQuery ?? [];
    $dq = $cp['visits']['day'] !== today()->toDateString() ? ['day' => $cp['visits']['day']] : []; // round 31: the CRCC visits day
    $when = ['week' => 'this week', 'month' => 'this month', 'year' => 'this year'][$cp['view']];
    $prevWhen = ['week' => 'last week', 'month' => 'last month', 'year' => 'last year'][$cp['view']];
    $delta = function (string $k) use ($cur, $prev, $prevWhen) {
        if (! $prev) {
            return '';
        }
        $d = $cur[$k] - $prev[$k];
        $cls = $d > 0 ? 'is-up' : ($d < 0 ? 'is-down' : 'is-same');
        $ic = $d > 0 ? 'bi-arrow-up' : ($d < 0 ? 'bi-arrow-down' : 'bi-dash');

        return '<span class="dash-cmp-delta '.$cls.'" title="'.e($prev[$k].' '.$prevWhen).'"><i class="bi '.$ic.'"></i>'.number_format(abs($d)).' vs '.$prevWhen.'</span>';
    };
    $pct = $cp['pct'] === null ? '—' : rtrim(rtrim(number_format($cp['pct'], 1), '0'), '.').'%';
@endphp
@unless ($areaPick)
    <form method="GET" action="{{ route('dashboard') }}" data-filter data-loader-text="Loading the dashboard…" hidden aria-hidden="true"></form>
@endunless
<div id="dashMain" class="dash-main dash-cmp" data-filter-region data-filter-results>
    @if ($areaView)
        <div class="dash-areaview-now"><i class="bi {{ $areaView['kind'] === 'district' ? 'bi-bank2' : 'bi-diagram-3' }}"></i>
            <span><b>{{ $areaView['label'] }}</b> · as the {{ $areaView['kind'] === 'district' ? 'District Programmer' : 'Block MIS' }} sees it{{ $areaView['kind'] === 'cluster' ? ', this cluster only' : '' }}</span>
            <a href="{{ route('dashboard', $cp['view'] === 'month' ? [] : ['view' => $cp['view']]) }}" class="dash-areaview-back"><i class="bi bi-arrow-left"></i>Back to state</a></div>
    @endif

    {{-- 15-12-2026 (round 43, user request "Total Cluster, Block and District on the right side"): title and period switch
         on the left, the area totals (districts / blocks / clusters with active schools) on the right --}}
    <div class="dash-cmp-bar">
        <div class="dash-cmp-lead">
            <h2 class="dash-cmp-title">Inspected schools &amp; video calls</h2>
            <nav class="dash-cmp-switch" aria-label="Period">
                @foreach (\App\Services\DashboardComparison::VIEWS as $vk => $vl)
                    <a href="{{ route('dashboard', ($vk === 'month' ? [] : ['view' => $vk]) + $vq + $dq) }}" class="{{ $cp['view'] === $vk ? 'active' : '' }}" @if ($cp['view'] === $vk) aria-current="page" @endif>{{ $vl }}</a>
                @endforeach
            </nav>
        </div>
        @isset($cp['areas'])
            <ul class="dash-cmp-areas" aria-label="Areas in view" data-area-totals>
                @foreach ([['districts', 'Districts', 'bi-bank2', 'is-d'], ['blocks', 'Blocks', 'bi-diagram-3', 'is-b'], ['clusters', 'Clusters', 'bi-grid-3x3-gap', 'is-c']] as [$ak, $al, $ai, $ac])
                    <li class="{{ $ac }}"><span class="dash-cmp-area-ic"><i class="bi {{ $ai }}"></i></span><span class="dash-cmp-area-tx"><b>{{ number_format($cp['areas'][$ak]) }}</b><small>{{ $al }}</small></span></li>
                @endforeach
            </ul>
        @endisset
    </div>

    <div class="row g-3 mb-3">
        <div class="col-6 col-lg-3">
            <div class="kpi-card kpi-primary is-static dash-cmp-tile">
                <span class="kpi-icon"><i class="bi bi-building"></i></span>
                <span class="kpi-body"><span class="kpi-value">{{ number_format($cp['schools']) }}</span><span class="kpi-label">Schools</span><span class="kpi-hint">{{ $areaView ? $areaView['label'] : 'in your area' }}</span></span>
            </div>
        </div>
        <div class="col-6 col-lg-3">
            <a href="{{ $cp['links']['coverage'] }}" class="kpi-card kpi-info dash-cmp-tile is-insp">
                <span class="kpi-icon"><i class="bi bi-patch-check"></i></span>
                <span class="kpi-body"><span class="kpi-value">{{ number_format($cur['inspected']) }}</span><span class="kpi-label">Schools inspected</span><span class="kpi-hint">{{ $pct }} coverage {{ $when }}</span>{!! $delta('inspected') !!}</span>
            </a>
        </div>
        <div class="col-6 col-lg-3">
            <a href="{{ $cp['links']['calls'] }}" class="kpi-card kpi-success dash-cmp-tile is-call">
                <span class="kpi-icon"><i class="bi bi-camera-video"></i></span>
                <span class="kpi-body"><span class="kpi-value">{{ number_format($cur['calls']) }}</span><span class="kpi-label">Video calls</span><span class="kpi-hint">completed {{ $when }}</span>{!! $delta('calls') !!}</span>
            </a>
        </div>
        <div class="col-6 col-lg-3">
            <a href="{{ $cp['links']['calls'] }}" class="kpi-card kpi-success dash-cmp-tile is-call">
                <span class="kpi-icon"><i class="bi bi-people"></i></span>
                <span class="kpi-body"><span class="kpi-value">{{ number_format($cur['crccs']) }}</span><span class="kpi-label">CRCCs on a call</span><span class="kpi-hint">{{ $when }}</span>{!! $delta('crccs') !!}</span>
            </a>
        </div>
    </div>

    <section class="card chart-card dash-cmp-card" data-chart="dash-compare">
        <header class="chart-head">
            <span class="chart-head-icon"><i class="bi bi-bar-chart-line"></i></span>
            <div class="min-w-0"><h3 class="chart-title">{{ ['week' => 'Last 12 weeks', 'month' => 'Last 12 months', 'year' => 'By year'][$cp['view']] }}</h3></div>
            <div class="dash-cmp-legend" aria-hidden="true"><span class="is-insp"><i></i>Schools inspected</span><span class="is-call"><i></i>Video calls</span></div>
        </header>
        <x-chart.grouped-columns :buckets="$cp['buckets']" />
        @if ($cp['per100'] !== null)
            <p class="dash-cmp-note"><i class="bi bi-info-circle"></i><b>{{ $cp['per100'] }}</b> video calls per 100 schools inspected {{ $when }}</p>
        @endif
    </section>

    <div class="row g-3 mt-0">
        <div class="col-xl-7">@include('dashboard.partials.crcc-visits')</div>
        <div class="col-xl-5">@include('dashboard.partials.top10')</div>
    </div>
</div>
