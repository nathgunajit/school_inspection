{{--
    04-12-2026 (later, user request "State Admin: Schools inspected this month duplicate, District-wise summary repeats the
    header cards, Inspections by officer level more creative, default month with a Year filter, arrange the reports one by
    one"): the State Admin dashboard ($ch = DashboardCharts::for() with DashboardCharts::adminPeriod()). One period bar on
    top (partials/period-bar, above the KPI tiles in dashboard.blade.php; Year select, month chips, Whole year;
    ?year=&month=, default this month) that every card, the tiles, the Top 10 and the district list follow. Later the same
    day (user request "remove unnecessary space; How often 1/3 and Inspections per day 2/3 on one line"): tighter gaps
    (.dash-state), Schools and Activity in one section. The order reads from the whole to the detail:
      1 Overview   school inspection status | inspections by officer level (1/2 each) · coverage by month (full width)
      2 Schools    how often schools were inspected (+ rating bands when shown) | inspections per day / month
      3 Districts  district-wise inspection (drills into blocks and clusters)
      4 Top 10     the drill-down Top 10 · cluster coverage + no internet
      5 Calendar & notices
    05-12-2026 (user request): Schools & activity before Districts; the status card wider (1/2) with a larger donut.
    05-12-2026 (later, user request "State Admin dashboard design and report for the District Programmer and the Block MIS,
    by their level"): their dashboards use this layout too, over their own district / block (admin-charts and mis-charts
    removed): section 3 lists their blocks / clusters, the Top 10 opens on their child level, the officer-level card shows
    the levels below them.
--}}
@php
    $p = $ch['period'];
    $act = $ch['activity'];
    $st = $ch['status'];
    $share = fn ($v, $all) => $all ? round($v * 100 / $all).'%' : '0%';
    $pct = fn ($v) => $v === null ? '—' : rtrim(rtrim(number_format($v, 1), '0'), '.').'%';
    // 05-12-2026 (user request "section titles clean, elegant and attractive"): a badge (icon + number), the title in sentence case, the hint under it
    $section = fn ($n, $icon, $title, $hint) => '<header class="dash-section-title"><span class="dash-section-badge"><i class="bi '.$icon.'"></i><b>'.sprintf('%02d', $n).'</b></span><div class="dash-section-text"><h2>'.e($title).'</h2><p class="dash-section-hint">'.e($hint).'</p></div></header>';
@endphp
<div class="dash-admin dash-state" data-admin-charts>

    {{-- ================= 1 Overview ================= --}}
    <section class="dash-section" data-section="overview">
        {!! $section(1, 'bi-speedometer2', 'Overview', $p['label'].' · schools, officers and coverage') !!}
        <div class="row g-3">
            <div class="col-lg-6">
                <section class="card chart-card h-100" data-chart="dash-status">
                    <header class="chart-head">
                        <span class="chart-head-icon"><i class="bi bi-pie-chart"></i></span>
                        <div class="min-w-0"><h3 class="chart-title">School inspection status</h3><p class="chart-sub">{{ number_format($st['schools']) }} schools · {{ $p['when'] }}</p></div>
                    </header>
                    @if ($st['schools'])
                        @php $stParts = [['label' => 'Inspected', 'value' => $st['inspected'], 'class' => 'cv-done', 'key' => 'inspected'], ['label' => 'In progress', 'value' => $st['in_progress'], 'class' => 'cv-progress', 'key' => 'in_progress'], ['label' => 'Not inspected', 'value' => $st['not_inspected'], 'class' => 'cv-left', 'key' => 'not_inspected']]; @endphp
                        <div class="chart-pie-row is-large">
                            <x-chart.pie unit="school(s)" :center="$share($st['inspected'], $st['schools'])" caption="inspected" :parts="$stParts" />
                            <ul class="chart-legend-list">
                                @foreach ($stParts as $sp)
                                    <li class="{{ $sp['value'] ? '' : 'is-empty' }}" data-status="{{ $sp['key'] }}"><i class="chart-key {{ $sp['class'] }}"></i><span class="text-truncate">{{ $sp['label'] }}</span><b>{{ number_format($sp['value']) }}</b><small>{{ $share($sp['value'], $st['schools']) }}</small></li>
                                @endforeach
                            </ul>
                        </div>
                        <a href="{{ route('reports.coverage', $ch['coverage_args']) }}" class="chart-link">Open the Coverage Report <i class="bi bi-arrow-right"></i></a>
                    @else
                        <div class="dash-empty"><i class="bi bi-building"></i>Load the School Master first.</div>
                    @endif
                </section>
            </div>
            <div class="col-lg-6">@include('dashboard.partials.level-card')</div>
            <div class="col-12">@include('dashboard.partials.trend-card')</div>
        </div>
    </section>

    {{-- ================= 2 Schools & activity: how often (1/3) | inspections per day or month (2/3), one line ================= --}}
    <section class="dash-section" data-section="schools">
        {!! $section(2, 'bi-building', $ch['bands'] !== null ? 'Schools, ratings & activity' : 'Schools & activity', $p['label'].' · '.number_format($ch['schools']['inspected']).' of '.number_format($ch['schools']['total']).' schools inspected · inspections '.($act['whole'] ? 'per month' : 'per day')) !!}
        <div class="row g-3">
            <div class="col-xl-4">
                @if ($ch['bands'] !== null)
                    <div class="dash-stack dash-cov-stack">
                        @include('dashboard.partials.school-counts-card')
                        <section class="card chart-card" data-chart="dash-bands">
                            <header class="chart-head">
                                <span class="chart-head-icon"><i class="bi bi-award"></i></span>
                                <div class="min-w-0"><h3 class="chart-title">Rating bands</h3><p class="chart-sub">{{ number_format($ch['bands']['rated']) }} rated inspection(s) · {{ $p['when'] }}</p></div>
                            </header>
                            @if ($ch['bands']['rated'])
                                <div class="chart-pie-stack">
                                    <x-chart.pie unit="inspection(s)" :center="$pct($ch['bands']['avg'])" caption="average"
                                        :parts="collect($ch['bands']['list'])->map(fn ($b) => ['label' => $b['label'], 'value' => $b['count'], 'class' => 'rt-'.($b['color'] ?? 'none')])->all()" />
                                    <ul class="chart-legend-list">
                                        @foreach ($ch['bands']['list'] as $b)
                                            <li class="{{ $b['count'] ? '' : 'is-empty' }}"><i class="chart-key rt-{{ $b['color'] ?? 'none' }}"></i><span class="text-truncate">{{ $b['label'] }}</span><b>{{ number_format($b['count']) }}</b><small>{{ $share($b['count'], $ch['bands']['rated']) }}</small></li>
                                        @endforeach
                                    </ul>
                                </div>
                            @else
                                <div class="dash-empty"><i class="bi bi-award"></i>No rated inspection {{ $p['when'] }}.</div>
                            @endif
                        </section>
                    </div>
                @else
                    @include('dashboard.partials.school-counts-card')
                @endif
            </div>
            <div class="col-xl-8">
                <section class="card chart-card h-100" data-chart="dash-days">
                    <header class="chart-head">
                        <span class="chart-head-icon"><i class="bi bi-bar-chart-line"></i></span>
                        <div class="min-w-0"><h3 class="chart-title">{{ $act['title'] }}</h3><p class="chart-sub">{{ $act['hint'] }} · tap a column for the figure</p></div>
                        <div class="dash-chart-total"><b>{{ number_format($act['total']) }}</b><span>{{ $p['when'] }}</span></div>
                    </header>
                    @if ($act['total'])
                        <x-chart.columns :points="$act['points']" unit="inspection(s)" :every="$act['every']" :values="$act['whole']" height="10rem" />
                    @else
                        <div class="dash-empty"><i class="bi bi-inbox"></i>No inspection submitted {{ $p['when'] }}.</div>
                    @endif
                </section>
            </div>
        </div>
    </section>

    {{-- ================= 3 Districts (a District Programmer: Blocks, a Block MIS: Clusters) ================= --}}
    @php
        [$areaTitle, $areaIcon, $areaHint] = match ($ch['child']) {
            'block' => ['Blocks', 'bi-diagram-3', 'every block, tap a name for its clusters'],
            'cluster' => ['Clusters', 'bi-grid-3x3-gap', 'every cluster, sort by coverage'],
            default => ['Districts', 'bi-geo-alt', 'every district, tap a name for its blocks and clusters'],
        };
    @endphp
    <section class="dash-section" data-section="districts">
        {!! $section(3, $areaIcon, $areaTitle, $p['label'].' · '.$areaHint) !!}
        <div class="row g-3">
            <div class="col-12">@include('dashboard.partials.area-card', ['a' => $ch['areas'], 'month' => $p['label']])</div>
        </div>
    </section>

    {{-- ================= 4 Top 10 ================= --}}
    <section class="dash-section" data-section="top">
        {!! $section(4, 'bi-trophy', 'Top 10 & clusters', $p['label'].' · highest coverage, cluster coverage and network problems') !!}
        <div class="row g-3">
            <div class="col-xl-8">@include('dashboard.partials.top-card', ['t' => $ch['drill'], 'month' => $p['label']])</div>
            <div class="col-xl-4">
                <div class="dash-stack dash-cov-stack">
                    @include('dashboard.partials.cluster-cov-card')
                    @include('dashboard.partials.network-card')
                </div>
            </div>
        </div>
    </section>

    {{-- ================= 5 Calendar & notices ================= --}}
    <section class="dash-section" data-section="calendar">
        {!! $section(5, 'bi-calendar3', 'Calendar & notices', 'holidays and the latest notices') !!}
        <div class="row g-3">
            <div class="col-lg-6">@include('dashboard.partials.calendar')</div>
            <div class="col-lg-6">@include('dashboard.partials.notices')</div>
        </div>
    </section>
</div>
