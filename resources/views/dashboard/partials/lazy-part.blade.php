{{--
    16-12-2026 (round 54, user request "use lazy loading"): one lower card of the graph dashboard. Fetched alone by
    lazy-parts.js (dashboard.part) when it scrolls near, or included by compare.blade.php with ?full=1.
    In: $cp (DashboardComparison::part() / for()), $vq (the area view query), $part (donuts | visits | areas).
--}}
@php
    $vq ??= [];
    $cur = $cp['current'];
    $when = ['week' => 'this week', 'month' => 'this month', 'year' => 'this year'][$cp['view']];
    $prevWhen = ['week' => 'last week', 'month' => 'last month', 'year' => 'last year'][$cp['view']];
    $areaVq = $vq + ($cp['view'] !== 'month' ? ['view' => $cp['view']] : []);
@endphp
@switch ($part)
    @case ('donuts')
        {{-- 15-12-2026 (round 49, user request "pie chart or any graph of inspections and video calls") --}}
        <section class="card chart-card dash-donuts-card mb-3" aria-labelledby="dashDonutsTitle" data-dash-donuts>
            <header class="chart-head">
                <span class="chart-head-icon"><i class="bi bi-pie-chart"></i></span>
                <div class="min-w-0"><h3 class="chart-title" id="dashDonutsTitle">Inspections &amp; video calls · {{ $when }}</h3><p class="chart-sub">Schools inspected out of the active schools, and the video calls by status ({{ $cur['from']->format('d-m-Y') }} to {{ $cur['to']->format('d-m-Y') }})</p></div>
            </header>
            @include('dashboard.partials.donuts', ['dSchools' => $cp['schools'], 'dInspected' => $cur['inspected'], 'dCalls' => $cp['callStatus'], 'dWhen' => $when])
        </section>
        @break
    @case ('visits')
        @include('dashboard.partials.crcc-visits')
        @break
    @case ('areas')
        @include('dashboard.partials.area-table')
        @break
@endswitch
