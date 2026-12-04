{{--
    04-12-2026 (later, user request "Block MIS dashboard: cluster-wise inspection, a more creative list, ascending and
    descending; school inspection graphs, months, week, pie chart; cluster coverage, how often schools were inspected,
    coverage, last 6 months; day in the filter"): the Block MIS dashboard ($ch = DashboardCharts::for(), over their block).
    One period filter on top (Today / This week / This month / Last 6 months, ?period=) for the cluster-wise list, the
    schools pie, Cluster coverage, How often and No internet; the inspections graph switches Day / Week / Month on the page;
    Coverage, last 6 months stays the last 6 months.
--}}
@php
    $p = $ch['period'];
    $g = $ch['graph'];
    // 05-12-2026 (user request "all section titles clean and elegant"): the State Admin's badge style, the icon only
    $section = fn ($icon, $title, $hint) => '<header class="dash-section-title"><span class="dash-section-badge"><i class="bi '.$icon.'"></i></span><div class="dash-section-text"><h2>'.e($title).'</h2><p class="dash-section-hint">'.e($hint).'</p></div></header>';
@endphp
<div class="dash-admin dash-mis" data-admin-charts>

    <nav class="dash-period" aria-label="Period">
        <span class="dash-period-label"><i class="bi bi-calendar-week"></i> Period</span>
        <div class="top-tabs">
            @foreach ($ch['periods'] as $k => $href)
                <a href="{{ $href }}" class="{{ $p['key'] === $k ? 'active' : '' }}" @if ($p['key'] === $k) aria-current="page" @endif>{{ \App\Services\DashboardCharts::PERIODS[$k] }}</a>
            @endforeach
        </div>
        <span class="dash-period-dates">{{ $p['title'] }}</span>
    </nav>

    {{-- ================= Monitoring ================= --}}
    <section class="dash-section" data-section="monitoring">
        {!! $section('bi-speedometer2', 'Monitoring', $p['title'].' · clusters and schools') !!}
        <div class="row g-4">
            <div class="col-xl-8">@include('dashboard.partials.area-card', ['a' => $ch['areas'], 'month' => $p['title']])</div>
            <div class="col-xl-4">@include('dashboard.partials.schools-card', ['legend' => true])</div>
        </div>
    </section>

    {{-- ================= Schools ================= --}}
    <section class="dash-section" data-section="schools">
        {!! $section('bi-building', 'Schools', $p['title'].' · '.number_format($ch['schools']['inspected']).' of '.number_format($ch['schools']['total']).' schools inspected') !!}
        <div class="row g-4">
            <div class="col-lg-6 col-xl-4">@include('dashboard.partials.cluster-cov-card')</div>
            <div class="col-lg-6 col-xl-4">@include('dashboard.partials.school-counts-card')</div>
            <div class="col-lg-12 col-xl-4">@include('dashboard.partials.trend-card')</div>
        </div>
    </section>

    {{-- ================= Activity ================= --}}
    <section class="dash-section" data-section="activity">
        {!! $section('bi-activity', 'Activity', 'submitted inspections by day, week and month') !!}
        <div class="row g-4">
            <div class="col-xl-8">
                <section class="card chart-card h-100" data-chart="dash-graph" data-graph>
                    <header class="chart-head top-head">
                        <span class="chart-head-icon"><i class="bi bi-bar-chart-line"></i></span>
                        <div class="min-w-0 flex-grow-1"><h3 class="chart-title">School inspections</h3><p class="chart-sub" data-graph-hint>{{ $g['day']['hint'] }} · tap a column for the figure</p></div>
                        <div class="top-tabs" role="group" aria-label="Group by">
                            @foreach (['day' => 'Day', 'week' => 'Week', 'month' => 'Month'] as $k => $label)
                                <button type="button" class="{{ $loop->first ? 'active' : '' }}" data-graph-tab="{{ $k }}" data-hint="{{ $g[$k]['hint'] }} · tap a column for the figure" aria-pressed="{{ $loop->first ? 'true' : 'false' }}">{{ $label }}</button>
                            @endforeach
                        </div>
                    </header>
                    @foreach (['day', 'week', 'month'] as $k)
                        <div data-graph-pane="{{ $k }}" @unless ($loop->first) hidden @endunless>
                            <div class="graph-total"><b>{{ number_format($g[$k]['total']) }}</b> inspection{{ $g[$k]['total'] === 1 ? '' : 's' }} · {{ $g[$k]['hint'] }}</div>
                            @if ($g[$k]['total'])
                                <x-chart.columns :points="$g[$k]['points']" unit="inspection(s)" :every="$g[$k]['every']" height="11rem" :values="$k !== 'day'" />
                            @else
                                <div class="dash-empty"><i class="bi bi-inbox"></i>No inspection submitted in the {{ $g[$k]['hint'] }}.</div>
                            @endif
                        </div>
                    @endforeach
                </section>
            </div>
            <div class="col-xl-4">@include('dashboard.partials.network-card')</div>
        </div>
    </section>

    {{-- ================= Calendar & notices (and rating bands when shown) ================= --}}
    <section class="dash-section">
        {!! $section('bi-calendar3', $ch['bands'] !== null ? 'Ratings & calendar' : 'Calendar & notices', $ch['bands'] !== null ? 'rating bands this month, holidays and notices' : 'holidays and the latest notices') !!}
        <div class="row g-4">
            @if ($ch['bands'] !== null)
                @php $pct = fn ($v) => $v === null ? '—' : rtrim(rtrim(number_format($v, 1), '0'), '.').'%'; $share = fn ($v, $all) => $all ? round($v * 100 / $all).'%' : '0%'; @endphp
                <div class="col-lg-6 col-xl-4">
                    <section class="card chart-card h-100" data-chart="dash-bands">
                        <header class="chart-head">
                            <span class="chart-head-icon"><i class="bi bi-award"></i></span>
                            <div class="min-w-0"><h3 class="chart-title">Rating bands</h3><p class="chart-sub">{{ number_format($ch['bands']['rated']) }} rated inspection(s) this month</p></div>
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
                            <div class="dash-empty"><i class="bi bi-award"></i>No rated inspection this month yet.</div>
                        @endif
                    </section>
                </div>
            @endif
            <div class="{{ $ch['bands'] !== null ? 'col-lg-6 col-xl-4' : 'col-lg-6' }}">@include('dashboard.partials.calendar')</div>
            <div class="{{ $ch['bands'] !== null ? 'col-lg-12 col-xl-4' : 'col-lg-6' }}">@include('dashboard.partials.notices')</div>
        </div>
    </section>
</div>
