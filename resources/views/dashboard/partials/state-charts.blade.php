{{--
    04-12-2026 (later, user request "State Admin: Schools inspected this month duplicate, District-wise summary repeats the
    header cards, Inspections by officer level more creative, default month with a Year filter, arrange the reports one by
    one"): the State Admin dashboard ($ch = DashboardCharts::for() with DashboardCharts::adminPeriod()). One period bar on
    top (Year select, month chips, Whole year; ?year=&month=, default this month) that every card, the tiles, the Top 10
    and the district list follow. The order reads from the whole to the detail:
      1 Overview   school inspection status · inspections by officer level · coverage by month
      2 Districts  district-wise inspection (drills into blocks and clusters)
      3 Top 10     the drill-down Top 10 · cluster coverage + no internet
      4 Schools    how often schools were inspected · rating bands (when shown)
      5 Activity   inspections per day of the month / per month of the year
      6 Calendar & notices
    The District Programmer keeps admin-charts, the Block MIS mis-charts.
--}}
@php
    $p = $ch['period'];
    $pc = $ch['admin_periods'];
    $act = $ch['activity'];
    $st = $ch['status'];
    $share = fn ($v, $all) => $all ? round($v * 100 / $all).'%' : '0%';
    $pct = fn ($v) => $v === null ? '—' : rtrim(rtrim(number_format($v, 1), '0'), '.').'%';
    $section = fn ($n, $icon, $title, $hint) => '<header class="dash-section-title"><span class="dash-section-icon"><i class="bi '.$icon.'"></i></span><h2><span class="dash-section-no">'.$n.'</span>'.e($title).'</h2><span class="dash-section-hint">'.e($hint).'</span></header>';
@endphp
<div class="dash-admin dash-state" data-admin-charts>

    {{-- ================= Period: Year + month (default this month) ================= --}}
    <nav class="dash-period dash-period-year" aria-label="Period">
        <span class="dash-period-label"><i class="bi bi-calendar-range"></i> Period</span>
        <label class="visually-hidden" for="dash-year">Year</label>
        <select id="dash-year" class="form-select form-select-sm dash-year" data-period-year>
            @foreach ($pc['years'] as $y => $href)<option value="{{ $href }}" @selected($y === $p['year'])>{{ $y }}</option>@endforeach
        </select>
        <div class="top-tabs dash-months" role="group" aria-label="Month">
            <a href="{{ $pc['whole'] }}" class="is-year {{ $p['whole'] ? 'active' : '' }}" @if ($p['whole']) aria-current="page" @endif>Whole year</a>
            @foreach ($pc['months'] as $m => $mo)
                @if ($mo['href'])
                    <a href="{{ $mo['href'] }}" class="{{ $mo['active'] ? 'active' : '' }}" title="{{ $mo['name'] }}" @if ($mo['active']) aria-current="page" @endif>{{ $mo['label'] }}</a>
                @else
                    <span class="is-future" title="{{ $mo['name'] }} has not started" aria-disabled="true">{{ $mo['label'] }}</span>
                @endif
            @endforeach
        </div>
        <span class="dash-period-dates"><i class="bi bi-calendar3"></i> {{ $p['title'] }}</span>
    </nav>

    {{-- ================= 1 Overview ================= --}}
    <section class="dash-section" data-section="overview">
        {!! $section(1, 'bi-speedometer2', 'Overview', $p['label'].' · schools, officers and coverage') !!}
        <div class="row g-4">
            <div class="col-lg-6 col-xl-4">
                <section class="card chart-card h-100" data-chart="dash-status">
                    <header class="chart-head">
                        <span class="chart-head-icon"><i class="bi bi-pie-chart"></i></span>
                        <div class="min-w-0"><h3 class="chart-title">School inspection status</h3><p class="chart-sub">{{ number_format($st['schools']) }} schools · {{ $p['when'] }}</p></div>
                    </header>
                    @if ($st['schools'])
                        @php $stParts = [['label' => 'Inspected', 'value' => $st['inspected'], 'class' => 'cv-done', 'key' => 'inspected'], ['label' => 'In progress', 'value' => $st['in_progress'], 'class' => 'cv-progress', 'key' => 'in_progress'], ['label' => 'Not inspected', 'value' => $st['not_inspected'], 'class' => 'cv-left', 'key' => 'not_inspected']]; @endphp
                        <div class="chart-pie-stack">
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
            <div class="col-lg-6 col-xl-4">@include('dashboard.partials.level-card')</div>
            <div class="col-lg-12 col-xl-4">@include('dashboard.partials.trend-card')</div>
        </div>
    </section>

    {{-- ================= 2 Districts ================= --}}
    <section class="dash-section" data-section="districts">
        {!! $section(2, 'bi-geo-alt', 'Districts', $p['label'].' · every district, tap a name for its blocks and clusters') !!}
        <div class="row g-4">
            <div class="col-12">@include('dashboard.partials.area-card', ['a' => $ch['areas'], 'month' => $p['label']])</div>
        </div>
    </section>

    {{-- ================= 3 Top 10 ================= --}}
    <section class="dash-section" data-section="top">
        {!! $section(3, 'bi-trophy', 'Top 10 & clusters', $p['label'].' · highest coverage, cluster coverage and network problems') !!}
        <div class="row g-4">
            <div class="col-xl-8">@include('dashboard.partials.top-card', ['t' => $ch['drill'], 'month' => $p['label']])</div>
            <div class="col-xl-4">
                <div class="dash-stack dash-cov-stack">
                    @include('dashboard.partials.cluster-cov-card')
                    @include('dashboard.partials.network-card')
                </div>
            </div>
        </div>
    </section>

    {{-- ================= 4 Schools (the "Schools inspected" gauge is gone: the Overview status says it) ================= --}}
    <section class="dash-section" data-section="schools">
        {!! $section(4, 'bi-building', $ch['bands'] !== null ? 'Schools & ratings' : 'Schools', $p['label'].' · '.number_format($ch['schools']['inspected']).' of '.number_format($ch['schools']['total']).' schools inspected') !!}
        <div class="row g-4">
            <div class="{{ $ch['bands'] !== null ? 'col-lg-6' : 'col-12' }}">@include('dashboard.partials.school-counts-card')</div>
            @if ($ch['bands'] !== null)
                <div class="col-lg-6">
                    <section class="card chart-card h-100" data-chart="dash-bands">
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
            @endif
        </div>
    </section>

    {{-- ================= 5 Activity ================= --}}
    <section class="dash-section" data-section="activity">
        {!! $section(5, 'bi-activity', 'Activity', 'submitted inspections '.($act['whole'] ? 'per month' : 'per day').' · '.$p['label']) !!}
        <div class="row g-4">
            <div class="col-12">
                <section class="card chart-card h-100" data-chart="dash-days">
                    <header class="chart-head">
                        <span class="chart-head-icon"><i class="bi bi-bar-chart-line"></i></span>
                        <div class="min-w-0"><h3 class="chart-title">{{ $act['title'] }}</h3><p class="chart-sub">{{ $act['hint'] }} · tap a column for the figure</p></div>
                        <div class="dash-chart-total"><b>{{ number_format($act['total']) }}</b><span>{{ $p['when'] }}</span></div>
                    </header>
                    @if ($act['total'])
                        <x-chart.columns :points="$act['points']" unit="inspection(s)" :every="$act['every']" :values="$act['whole']" />
                    @else
                        <div class="dash-empty"><i class="bi bi-inbox"></i>No inspection submitted {{ $p['when'] }}.</div>
                    @endif
                </section>
            </div>
        </div>
    </section>

    {{-- ================= 6 Calendar & notices ================= --}}
    <section class="dash-section" data-section="calendar">
        {!! $section(6, 'bi-calendar3', 'Calendar & notices', 'holidays and the latest notices') !!}
        <div class="row g-4">
            <div class="col-lg-6">@include('dashboard.partials.calendar')</div>
            <div class="col-lg-6">@include('dashboard.partials.notices')</div>
        </div>
    </section>
</div>
