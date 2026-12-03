{{--
    03-12-2026: State Admin dashboard graphs, this month over the whole state ($ch = App\Services\DashboardCharts::for()).
    03-12-2026 (later, redesign): full width in four sections, each with a small title: Activity (inspections per day,
    by level), Coverage (by district, last 6 months), Officers (active by level, top officers, 'no internet' reports),
    then Ratings (when shown) with the Calendar and Notices. Colours: blue / green series, the validated level colours,
    the rating band colours.
--}}
@php
    $pct = fn ($v) => $v === null ? '—' : rtrim(rtrim(number_format($v, 1), '0'), '.').'%';
    $month = $ch['from']->format('F Y');
    $share = fn ($v, $all) => $all ? round($v * 100 / $all).'%' : '0%';
    $levelNames = \App\Services\DashboardCharts::LEVELS;
    $medal = fn ($rank) => match ($rank) { 1 => 'is-gold', 2 => 'is-silver', 3 => 'is-bronze', default => '' };
    $topMax = max(1, collect($ch['top'])->max('count') ?? 1);
    $netMax = max(1, collect($ch['network'])->max('count') ?? 1);
    $section = fn ($icon, $title, $hint) => '<header class="dash-section-title"><span class="dash-section-icon"><i class="bi '.$icon.'"></i></span><h2>'.e($title).'</h2><span class="dash-section-hint">'.e($hint).'</span></header>';
@endphp
<div class="dash-admin" data-admin-charts>

    {{-- ================= Activity ================= --}}
    <section class="dash-section">
        {!! $section('bi-activity', 'Activity', $month.' · submitted inspections') !!}
        <div class="row g-4">
            <div class="col-xl-8">
                <section class="card chart-card h-100" data-chart="dash-days">
                    <header class="chart-head">
                        <span class="chart-head-icon"><i class="bi bi-bar-chart-line"></i></span>
                        <div class="min-w-0"><h3 class="chart-title">Inspections per day</h3><p class="chart-sub">1st to today · tap a column for the day</p></div>
                        <div class="dash-chart-total"><b>{{ number_format($ch['total']) }}</b><span>this month</span></div>
                    </header>
                    @if ($ch['total'])
                        <x-chart.columns :points="$ch['days']" unit="inspection(s)" />
                    @else
                        <div class="dash-empty"><i class="bi bi-inbox"></i>No inspection submitted this month yet.</div>
                    @endif
                </section>
            </div>
            <div class="col-xl-4">
                <section class="card chart-card h-100" data-chart="dash-levels">
                    <header class="chart-head">
                        <span class="chart-head-icon"><i class="bi bi-diagram-3"></i></span>
                        <div class="min-w-0"><h3 class="chart-title">Inspections by level</h3><p class="chart-sub">who submitted them</p></div>
                    </header>
                    @if ($ch['total'])
                        <div class="chart-pie-stack">
                            <x-chart.pie unit="inspection(s)" :center="number_format($ch['total'])" caption="inspections"
                                :parts="collect($ch['levels'])->map(fn ($n, $lv) => ['label' => $levelNames[$lv], 'value' => $n, 'class' => 'lv-'.$lv])->values()->all()" />
                            <ul class="chart-legend-list">
                                @foreach ($ch['levels'] as $lv => $n)
                                    <li class="{{ $n ? '' : 'is-empty' }}" data-level="{{ $lv }}"><i class="chart-key lv-{{ $lv }}"></i><span>{{ $levelNames[$lv] }} officers</span><b>{{ number_format($n) }}</b><small>{{ $share($n, $ch['total']) }}</small></li>
                                @endforeach
                            </ul>
                        </div>
                    @else
                        <div class="dash-empty"><i class="bi bi-diagram-3"></i>No inspection submitted this month yet.</div>
                    @endif
                </section>
            </div>
        </div>
    </section>

    {{-- ================= Coverage ================= --}}
    <section class="dash-section">
        {!! $section('bi-patch-check', 'Coverage', 'schools with a submitted inspection ÷ schools · state '.$pct($ch['coverage_total']['pct']).' this month') !!}
        <div class="row g-4">
            <div class="col-xl-8">
                @if ($ch['coverage']->isNotEmpty())
                    <x-chart.meter-list class="h-100" data-chart="dash-coverage" icon="bi-geo-alt" :limit="10" more="in the Coverage Report"
                        title="Coverage by district" :subtitle="$month.' · highest first · tap a name to open it'"
                        :series="[['key' => 'pct', 'label' => 'Coverage', 'class' => 's-green']]"
                        :rows="$ch['coverage']->map(fn ($r) => [
                            'name' => $r['name'],
                            'href' => route('reports.coverage', ['district_id' => $r['id']]),
                            'values' => ['pct' => $r['pct']],
                            'text' => ['pct' => $pct($r['pct'])],
                            'tips' => ['pct' => $r['name'].' · Coverage '.$pct($r['pct']).' · '.number_format($r['inspected']).' of '.number_format($r['schools']).' schools'],
                        ])->all()" />
                @else
                    <section class="card chart-card h-100"><div class="dash-empty"><i class="bi bi-geo-alt"></i>Load the Location Master and School Master first.</div></section>
                @endif
            </div>
            <div class="col-xl-4">
                <section class="card chart-card h-100" data-chart="dash-trend">
                    <header class="chart-head">
                        <span class="chart-head-icon"><i class="bi bi-calendar-month"></i></span>
                        <div class="min-w-0"><h3 class="chart-title">Coverage, last 6 months</h3><p class="chart-sub">schools inspected each month ÷ schools</p></div>
                        <div class="dash-chart-total"><b>{{ $pct($ch['coverage_total']['pct']) }}</b><span>this month</span></div>
                    </header>
                    <x-chart.columns class="is-green" :points="$ch['trend']" unit="coverage" :max="100" suffix="%" :every="1" height="10rem" />
                    <a href="{{ route('reports.coverage') }}" class="chart-link">Open the Coverage Report <i class="bi bi-arrow-right"></i></a>
                </section>
            </div>
        </div>
    </section>

    {{-- ================= Officers ================= --}}
    <section class="dash-section">
        {!! $section('bi-people', 'Officers', $month.' · who is inspecting, and where the internet failed') !!}
        <div class="row g-4">
            <div class="col-lg-6 col-xl-4">
                <x-chart.meter-list class="h-100" data-chart="dash-officers" icon="bi-person-check" :limit="4"
                    title="Officers active by level" subtitle="submitted at least one inspection ÷ active officers"
                    :series="[['key' => 'active', 'label' => 'Active', 'class' => 's-blue']]"
                    :rows="collect($ch['officers'])->map(fn ($o) => [
                        'name' => $o['label'],
                        'values' => ['active' => $o['total'] ? $o['active'] * 100 / $o['total'] : 0],
                        'text' => ['active' => number_format($o['active']).' of '.number_format($o['total'])],
                        'tips' => ['active' => $o['label'].' officers · '.number_format($o['active']).' of '.number_format($o['total']).' submitted this month'],
                    ])->values()->all()" />
            </div>
            <div class="col-lg-6 col-xl-4">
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
            <div class="col-lg-12 col-xl-4">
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
