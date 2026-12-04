{{--
    03-12-2026: State Admin dashboard graphs, this month over the whole state ($ch = App\Services\DashboardCharts::for()).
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
    $medal = fn ($rank) => match ($rank) { 1 => 'is-gold', 2 => 'is-silver', 3 => 'is-bronze', default => '' };
    $topMax = max(1, collect($ch['top'])->max('count') ?? 1);
    $netMax = max(1, collect($ch['network'])->max('count') ?? 1);
    $section = fn ($icon, $title, $hint) => '<header class="dash-section-title"><span class="dash-section-icon"><i class="bi '.$icon.'"></i></span><h2>'.e($title).'</h2><span class="dash-section-hint">'.e($hint).'</span></header>';
    $sc = $ch['schools'];
    $cl = $ch['clusters'];
    $countLabels = ['1' => 'Once', '2' => 'Twice', '3+' => '3+ times'];
    $st = $ch['status'];
    $cc = $ch['cluster_cov'];
    $levelNames = \App\Services\DashboardCharts::LEVELS;
    $childNames = ['district' => 'districts', 'block' => 'blocks', 'cluster' => 'clusters'];
@endphp
<div class="dash-admin" data-admin-charts>

    {{-- ================= Monitoring (04-12-2026, user request: graphs of cluster and school inspection) ================= --}}
    <section class="dash-section" data-section="monitoring">
        {!! $section('bi-speedometer2', 'Monitoring', $month.' · schools by '.rtrim($childNames[$ch['child']], 's').', their status, cluster coverage and the last 30 days') !!}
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
            <div class="col-lg-6 col-xl-5">
                <section class="card chart-card h-100" data-chart="dash-cluster-cov">
                    <header class="chart-head">
                        <span class="chart-head-icon"><i class="bi bi-diagram-3"></i></span>
                        <div class="min-w-0"><h3 class="chart-title">Cluster coverage</h3><p class="chart-sub">{{ number_format($cc['total']) }} clusters by the share of their schools inspected this month</p></div>
                    </header>
                    @if ($cc['total'])
                        <x-chart.columns :points="$cc['buckets']" unit="clusters" :every="1" height="10rem" :values="true" />
                        <a href="{{ route('reports.coverage', ['level' => 'cluster', 'sort' => 'pct']) }}" class="chart-link">Open the Coverage Report <i class="bi bi-arrow-right"></i></a>
                    @else
                        <div class="dash-empty"><i class="bi bi-diagram-3"></i>No cluster with schools in this area.</div>
                    @endif
                </section>
            </div>
            <div class="col-lg-6 col-xl-7">
                <x-chart.meter-list class="h-100" data-chart="dash-lowest" title="10 lowest clusters" icon="bi-flag" subtitle="lowest coverage this month · need attention first"
                    :series="[['key' => 'pct', 'label' => 'Coverage', 'class' => 's-gray']]" :limit="10" more=""
                    :rows="collect($cc['lowest'])->map(fn ($r) => ['name' => $r['name'], 'sub' => $r['sub'], 'href' => $r['href'], 'values' => ['pct' => $r['pct']],
                        'text' => ['pct' => $pct($r['pct'])], 'tips' => ['pct' => $r['name'].' · '.$pct($r['pct']).' · '.$r['inspected'].' of '.$r['schools'].' schools']])->all()" />
            </div>
        </div>
    </section>

    {{-- ================= Schools (03-12-2026, later: only what was done; no "not inspected" figure) ================= --}}
    <section class="dash-section" data-section="schools">
        {!! $section('bi-building', 'Schools', $month.' · '.number_format($sc['inspected']).' of '.number_format($sc['total']).' schools inspected') !!}
        <div class="row g-4">
            <div class="col-lg-6 col-xl-4">
                <section class="card chart-card h-100" data-chart="dash-schools">
                    <header class="chart-head">
                        <span class="chart-head-icon"><i class="bi bi-patch-check"></i></span>
                        <div class="min-w-0"><h3 class="chart-title">Schools inspected this month</h3><p class="chart-sub">a submitted inspection since the 1st</p></div>
                    </header>
                    @if ($sc['total'])
                        <div class="chart-gauge">
                            <x-chart.pie unit="school(s)" :total="$sc['total']" :center="$pct($sc['pct'])" caption="coverage"
                                :parts="[['label' => 'Inspected', 'value' => $sc['inspected'], 'class' => 'cv-done']]" />
                            <div class="chart-gauge-sub">
                                <b>{{ number_format($sc['inspected']) }}</b> of {{ number_format($sc['total']) }} schools
                                <span class="cov-band tone-{{ $sc['band']['tone'] }}">{{ $sc['band']['label'] }}</span>
                            </div>
                        </div>
                        <a href="{{ route('reports.coverage') }}" class="chart-link">Open the Coverage Report <i class="bi bi-arrow-right"></i></a>
                    @else
                        <div class="dash-empty"><i class="bi bi-building"></i>Load the School Master first.</div>
                    @endif
                </section>
            </div>
            <div class="col-lg-6 col-xl-4">
                <section class="card chart-card h-100" data-chart="dash-school-counts">
                    <header class="chart-head">
                        <span class="chart-head-icon"><i class="bi bi-bar-chart"></i></span>
                        <div class="min-w-0"><h3 class="chart-title">How often schools were inspected</h3><p class="chart-sub">among the {{ number_format($sc['inspected']) }} schools inspected this month</p></div>
                    </header>
                    @if ($sc['inspected'])
                        <x-chart.columns :points="collect($sc['by_count'])->map(fn ($n, $k) => ['label' => $countLabels[$k], 'value' => $n,
                            'tip' => $countLabels[$k].' · '.number_format($n).' school'.($n === 1 ? '' : 's').' ('.$share($n, $sc['inspected']).')'])->values()->all()"
                            unit="schools" :every="1" height="10rem" :values="true" />
                    @else
                        <div class="dash-empty"><i class="bi bi-bar-chart"></i>No inspection submitted this month yet.</div>
                    @endif
                </section>
            </div>
            <div class="col-lg-12 col-xl-4">
                <section class="card chart-card h-100" data-chart="dash-trend">
                    <header class="chart-head">
                        <span class="chart-head-icon"><i class="bi bi-calendar-month"></i></span>
                        <div class="min-w-0"><h3 class="chart-title">Coverage, last 6 months</h3><p class="chart-sub">schools inspected each month ÷ schools</p></div>
                        <div class="dash-chart-total"><b>{{ $pct($ch['coverage_total']['pct']) }}</b><span>this month</span></div>
                    </header>
                    <x-chart.columns class="is-green" :points="$ch['trend']" unit="coverage" :max="100" suffix="%" :every="1" height="10rem" :values="true" />
                    <a href="{{ route('reports.coverage') }}" class="chart-link">Open the Coverage Report <i class="bi bi-arrow-right"></i></a>
                </section>
            </div>
        </div>
    </section>

    {{-- ================= Clusters (03-12-2026, later: Top 10 with Block and District, filterable; "No internet" beside it) ================= --}}
    <section class="dash-section" data-section="clusters">
        {!! $section('bi-trophy', 'Top 10 · drill-down', $month.' · district › block › cluster · '.number_format($cl['inspected']).' of '.number_format($cl['total']).' clusters inspected · '.number_format($cl['full']).' fully covered') !!}
        <div class="row g-4">
            <div class="col-xl-8">
                {{-- 03-12-2026 (later): one Top 10 drill-down report (District → Block → Cluster), moved by AJAX (dashboard-top.js) --}}
                @include('dashboard.partials.top-card', ['t' => $ch['drill'], 'month' => $month])
            </div>
            <div class="col-xl-4">
                <section class="card chart-card h-100" data-chart="dash-network">
                    <header class="chart-head">
                        <span class="chart-head-icon"><i class="bi bi-wifi-off"></i></span>
                        <div class="min-w-0"><h3 class="chart-title">No internet at the school</h3><p class="chart-sub">inspections reporting it, by district</p></div>
                        <div class="dash-chart-total"><b>{{ number_format(collect($ch['network'])->sum('count')) }}</b><span>this month</span></div>
                    </header>
                    @if ($ch['network'])
                        <figure class="chart-meters m-0" role="img" aria-label="No internet by district: {{ collect($ch['network'])->map(fn ($n) => $n['name'].' '.$n['count'])->implode(', ') }}">
                            @foreach (array_slice($ch['network'], 0, 6) as $n)
                                <div class="chart-meter-row is-compact">
                                    <div class="chart-meter-name"><span class="chart-meter-label">{{ $n['name'] }}</span></div>
                                    <div class="chart-meter-line">
                                        <span class="chart-track s-gray" data-bs-toggle="tooltip" tabindex="0" title="{{ $n['name'] }} · {{ $n['count'] }} inspection(s) with no internet"><i style="width: {{ round($n['count'] * 100 / $netMax) }}%"></i></span>
                                        <b class="chart-meter-val">{{ number_format($n['count']) }}</b>
                                    </div>
                                </div>
                            @endforeach
                        </figure>
                        <a href="{{ route('reports.network', ['from' => $ch['from']->toDateString(), 'to' => $ch['to']->toDateString()]) }}" class="chart-link">Open the Network report <i class="bi bi-arrow-right"></i></a>
                    @else
                        <div class="dash-empty"><i class="bi bi-wifi"></i>No school reported a network problem this month.</div>
                    @endif
                </section>
            </div>
        </div>
    </section>

    {{-- ================= Activity (03-12-2026, later: inspections by level, coverage by district and officers by level removed) ================= --}}
    <section class="dash-section" data-section="activity">
        {!! $section('bi-activity', 'Activity', $month.' · submitted inspections and who did the most') !!}
        <div class="row g-4">
            <div class="col-xl-8">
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
            <div class="col-xl-4">
                <section class="card chart-card h-100" data-chart="dash-top">
                    <header class="chart-head">
                        <span class="chart-head-icon"><i class="bi bi-trophy"></i></span>
                        <div class="min-w-0"><h3 class="chart-title">Top officers</h3><p class="chart-sub">most inspections submitted this month</p></div>
                    </header>
                    @forelse ($ch['top'] as $i => $o)
                        @if ($loop->first)<ol class="top-officers">@endif
                        <li>
                            <span class="rank-badge {{ $medal($i + 1) }}">{{ $i + 1 }}</span>
                            <span class="top-officer-body">
                                <span class="top-officer-name">{{ $o['name'] }}</span>
                                <small>{{ $o['level'] }}@if ($o['place']) · {{ $o['place'] }}@endif</small>
                                <span class="chart-track s-blue" aria-hidden="true"><i style="width: {{ round($o['count'] * 100 / $topMax) }}%"></i></span>
                            </span>
                            <b class="top-officer-count">{{ number_format($o['count']) }}</b>
                        </li>
                        @if ($loop->last)</ol>@endif
                    @empty
                        <div class="dash-empty"><i class="bi bi-trophy"></i>No inspection submitted this month yet.</div>
                    @endforelse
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
