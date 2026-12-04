{{--
    03-12-2026: State Admin dashboard graphs, this month over the whole state ($ch = App\Services\DashboardCharts::for()).
    04-12-2026 (later): the Block MIS has its own layout with a period filter (mis-charts); the shared cards are partials.
    03-12-2026 (later, redesign): full width in sections, each with a small title.
    03-12-2026 (later, user request "focus cluster and school inspection using graphs"): Schools first (inspected, how many
    times, the last 6 months), then Clusters (Top 10 with Block and District, filterable by District / Block, and No
    internet), then Activity (inspections per day, top officers), Ratings & calendar. Removed as not relevant: coverage by
    district, inspections by level, officers active by level, clusters by coverage band. Colours: blue / green series, grey for "not yet", the coverage band tones, the
    validated level colours, the rating band colours.
--}}
@php
    $pct = fn ($v) => $v === null ? '—' : rtrim(rtrim(number_format($v, 1), '0'), '.').'%';
    $month = $ch['from']->format('F Y');
    $share = fn ($v, $all) => $all ? round($v * 100 / $all).'%' : '0%';
    // 05-12-2026 (user request "all section titles clean and elegant"): the State Admin's badge style, the icon only
    $section = fn ($icon, $title, $hint) => '<header class="dash-section-title"><span class="dash-section-badge"><i class="bi '.$icon.'"></i></span><div class="dash-section-text"><h2>'.e($title).'</h2><p class="dash-section-hint">'.e($hint).'</p></div></header>';
    $sc = $ch['schools'];
    $cl = $ch['clusters'];
    $st = $ch['status'];
    $cc = $ch['cluster_cov'];   // the 10 lowest clusters (District Programmer)
    $levelNames = \App\Services\DashboardCharts::LEVELS;
    $childNames = ['district' => 'districts', 'block' => 'blocks', 'cluster' => 'clusters'];
    $admin = (bool) $ch['drill'];   // the State Admin (Top 10 drill-down)
@endphp
<div class="dash-admin" data-admin-charts>

    {{-- ================= Monitoring (04-12-2026, user request: graphs of cluster and school inspection) ================= --}}
    <section class="dash-section" data-section="monitoring">
        {!! $section('bi-speedometer2', 'Monitoring', $month.' · schools by '.rtrim($childNames[$ch['child']], 's').' and cluster coverage') !!}
        <div class="row g-4">
            <div class="col-xl-8">@include('dashboard.partials.area-card', ['a' => $ch['areas'], 'month' => $month])</div>
            <div class="col-xl-4">
                <section class="card chart-card h-100" data-chart="dash-status">
                    <header class="chart-head">
                        <span class="chart-head-icon"><i class="bi bi-pie-chart"></i></span>
                        <div class="min-w-0"><h3 class="chart-title">School inspection status</h3><p class="chart-sub">{{ number_format($st['schools']) }} schools · this month</p></div>
                    </header>
                    @if ($st['schools'])
                        @php $stParts = [['label' => 'Inspected', 'value' => $st['inspected'], 'class' => 'cv-done', 'key' => 'inspected'], ['label' => 'In progress', 'value' => $st['in_progress'], 'class' => 'cv-progress', 'key' => 'in_progress'], ['label' => 'Not inspected', 'value' => $st['not_inspected'], 'class' => 'cv-left', 'key' => 'not_inspected']]; @endphp
                        <div class="chart-pie-stack">
                            <x-chart.pie unit="school(s)" :center="$share($st['inspected'], $st['schools'])" caption="inspected" :parts="$stParts" />
                            <ul class="chart-legend-list">
                                @foreach ($stParts as $p)
                                    <li class="{{ $p['value'] ? '' : 'is-empty' }}" data-status="{{ $p['key'] }}"><i class="chart-key {{ $p['class'] }}"></i><span class="text-truncate">{{ $p['label'] }}</span><b>{{ number_format($p['value']) }}</b><small>{{ $share($p['value'], $st['schools']) }}</small></li>
                                @endforeach
                            </ul>
                        </div>
                        @if ($ch['total'])
                            <h4 class="chart-subhead">Inspections by officer level</h4>
                            <div class="chart-pie-stack is-small">
                                <x-chart.pie unit="inspection(s)" :center="number_format($ch['total'])" caption="inspections"
                                    :parts="collect($ch['levels'])->map(fn ($n, $k) => ['label' => $levelNames[$k], 'value' => $n, 'class' => 'lv-'.$k])->values()->all()" />
                                <ul class="chart-legend-list">
                                    @foreach ($ch['levels'] as $k => $n)
                                        <li class="{{ $n ? '' : 'is-empty' }}"><i class="chart-key lv-{{ $k }}"></i><span class="text-truncate">{{ $levelNames[$k] }}</span><b>{{ number_format($n) }}</b><small>{{ $share($n, $ch['total']) }}</small></li>
                                    @endforeach
                                </ul>
                            </div>
                        @endif
                    @else
                        <div class="dash-empty"><i class="bi bi-building"></i>Load the School Master first.</div>
                    @endif
                </section>
            </div>
            {{-- 04-12-2026 (later): District Programmer / Block MIS: Cluster coverage with No internet under it, beside the
                 10 lowest clusters. 04-12-2026 (later, user request): the State Admin has no "10 lowest clusters"; the Top 10
                 drill-down takes that place (its own section is gone), Cluster coverage + No internet beside it. --}}
            @if ($admin)
                <div class="col-xl-8">@include('dashboard.partials.top-card', ['t' => $ch['drill'], 'month' => $month])</div>
                <div class="col-xl-4">
            @else
                <div class="col-lg-6 col-xl-5">
            @endif
                <div class="dash-stack dash-cov-stack">
                    @include('dashboard.partials.cluster-cov-card')
                    @include('dashboard.partials.network-card')
                </div>
            </div>
            @unless ($admin)
                <div class="col-lg-6 col-xl-7">
                    <x-chart.meter-list class="h-100" data-chart="dash-lowest" title="10 lowest clusters" icon="bi-flag" subtitle="lowest coverage this month · need attention first"
                        :series="[['key' => 'pct', 'label' => 'Coverage', 'class' => 's-gray']]" :limit="10" more=""
                        :rows="collect($cc['lowest'])->map(fn ($r) => ['name' => $r['name'], 'sub' => $r['sub'], 'href' => $r['href'], 'values' => ['pct' => $r['pct']],
                            'text' => ['pct' => $pct($r['pct'])], 'tips' => ['pct' => $r['name'].' · '.$pct($r['pct']).' · '.$r['inspected'].' of '.$r['schools'].' schools']])->all()" />
                </div>
            @endunless
        </div>
    </section>

    {{-- ================= Schools (03-12-2026, later: only what was done; no "not inspected" figure) ================= --}}
    <section class="dash-section" data-section="schools">
        {!! $section('bi-building', 'Schools', $month.' · '.number_format($sc['inspected']).' of '.number_format($sc['total']).' schools inspected') !!}
        <div class="row g-4">
            <div class="col-lg-6 col-xl-4">@include('dashboard.partials.schools-card')</div>
            <div class="col-lg-6 col-xl-4">@include('dashboard.partials.school-counts-card')</div>
            <div class="col-lg-12 col-xl-4">@include('dashboard.partials.trend-card')</div>
        </div>
    </section>

    {{-- ================= Activity (03-12-2026, later: inspections by level, coverage by district and officers by level removed;
         04-12-2026, later: Top officers removed) ================= --}}
    <section class="dash-section" data-section="activity">
        {!! $section('bi-activity', 'Activity', 'submitted inspections, the last 30 days') !!}
        <div class="row g-4">
            <div class="col-12">{{-- 04-12-2026 (later, user request): Top officers removed, full width --}}
                <section class="card chart-card h-100" data-chart="dash-days">
                    <header class="chart-head">
                        <span class="chart-head-icon"><i class="bi bi-bar-chart-line"></i></span>
                        <div class="min-w-0"><h3 class="chart-title">Inspections per day</h3><p class="chart-sub">the last 30 days · tap a column for the day</p></div>
                        <div class="dash-chart-total"><b>{{ number_format($ch['days_total']) }}</b><span>last 30 days</span></div>
                    </header>
                    @if ($ch['days_total']){{-- 04-12-2026: the last 30 days (was the 1st to today) --}}
                        <x-chart.columns :points="$ch['days']" unit="inspection(s)" />
                    @else
                        <div class="dash-empty"><i class="bi bi-inbox"></i>No inspection submitted in the last 30 days.</div>
                    @endif
                </section>
            </div>
        </div>
    </section>

    {{-- ================= Ratings, Calendar & Notices ================= --}}
    <section class="dash-section">
        {!! $section('bi-calendar3', $ch['bands'] !== null ? 'Ratings & calendar' : 'Calendar & notices', $ch['bands'] !== null ? 'rating bands this month, holidays and notices' : 'holidays and the latest notices') !!}
        <div class="row g-4">
            @if ($ch['bands'] !== null)
                <div class="col-lg-6 col-xl-4">
                    <section class="card chart-card h-100" data-chart="dash-bands">
                        <header class="chart-head">
                            <span class="chart-head-icon"><i class="bi bi-award"></i></span>
                            <div class="min-w-0"><h3 class="chart-title">Rating bands</h3><p class="chart-sub">{{ number_format($ch['bands']['rated']) }} rated inspection(s)</p></div>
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
