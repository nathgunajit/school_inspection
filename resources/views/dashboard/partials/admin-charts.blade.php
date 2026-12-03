{{--
    03-12-2026: State Admin dashboard graphs, this month over the whole state ($ch = App\Services\DashboardCharts::for()).
    03-12-2026 (later, redesign): full width in sections, each with a small title.
    03-12-2026 (later, user request "focus cluster and school inspection using graphs"): Schools first (inspected or not,
    how many times, the last 6 months), then Clusters (by coverage band, needing attention, best covered), then Activity &
    districts, Officers, Ratings & calendar. Colours: blue / green series, grey for "not yet", the coverage band tones, the
    validated level colours, the rating band colours.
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
    $sc = $ch['schools'];
    $cl = $ch['clusters'];
    $countLabels = ['0' => 'Not inspected', '1' => 'Once', '2' => 'Twice', '3+' => '3 times or more'];
@endphp
<div class="dash-admin" data-admin-charts>

    {{-- ================= Schools ================= --}}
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
                        <div class="chart-pie-stack">
                            <x-chart.pie unit="school(s)" :center="$pct($sc['pct'])" caption="covered"
                                :parts="[['label' => 'Inspected', 'value' => $sc['inspected'], 'class' => 'cv-done'], ['label' => 'Not inspected', 'value' => $sc['not_inspected'], 'class' => 'cv-left']]" />
                            <ul class="chart-legend-list">
                                <li><i class="chart-key cv-done"></i><span>Inspected</span><b>{{ number_format($sc['inspected']) }}</b><small>{{ $share($sc['inspected'], $sc['total']) }}</small></li>
                                <li><i class="chart-key cv-left"></i><span>Not inspected</span><b>{{ number_format($sc['not_inspected']) }}</b><small>{{ $share($sc['not_inspected'], $sc['total']) }}</small></li>
                            </ul>
                        </div>
                        <a href="{{ route('reports.coverage', ['sort' => 'due']) }}" class="chart-link">See where they are <i class="bi bi-arrow-right"></i></a>
                    @else
                        <div class="dash-empty"><i class="bi bi-building"></i>Load the School Master first.</div>
                    @endif
                </section>
            </div>
            <div class="col-lg-6 col-xl-4">
                <section class="card chart-card h-100" data-chart="dash-school-counts">
                    <header class="chart-head">
                        <span class="chart-head-icon"><i class="bi bi-bar-chart"></i></span>
                        <div class="min-w-0"><h3 class="chart-title">Schools by number of inspections</h3><p class="chart-sub">how often each school was inspected this month</p></div>
                    </header>
                    <x-chart.columns :points="collect($sc['by_count'])->map(fn ($n, $k) => ['label' => (string) $k, 'value' => $n,
                        'tip' => $countLabels[$k].' · '.number_format($n).' school'.($n === 1 ? '' : 's').' ('.$share($n, $sc['total']).')', 'class' => (string) $k === '0' ? 'is-muted' : ''])->values()->all()"
                        unit="schools" :every="1" height="10rem" />
                    <p class="chart-foot">Columns: inspected 0, 1, 2 and 3+ times this month.</p>
                </section>
            </div>
            <div class="col-lg-12 col-xl-4">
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

    {{-- ================= Clusters ================= --}}
    <section class="dash-section" data-section="clusters">
        {!! $section('bi-diagram-3', 'Clusters', $month.' · '.number_format($cl['full']).' of '.number_format($cl['total']).' clusters fully covered · '.number_format($cl['none']).' with no inspection yet') !!}
        <div class="row g-4">
            <div class="col-lg-6 col-xl-4">
                <section class="card chart-card h-100" data-chart="dash-cluster-bands">
                    <header class="chart-head">
                        <span class="chart-head-icon"><i class="bi bi-bar-chart-line"></i></span>
                        <div class="min-w-0"><h3 class="chart-title">Clusters by coverage</h3><p class="chart-sub">how many clusters are in each band</p></div>
                        <div class="dash-chart-total"><b>{{ number_format($cl['total']) }}</b><span>clusters</span></div>
                    </header>
                    @if ($cl['total'])
                        @php $bandMax = max(1, collect($cl['bands'])->max('count')); $upper = null; @endphp
                        <figure class="chart-meters m-0" role="img" aria-label="Clusters by coverage: {{ collect($cl['bands'])->map(fn ($b) => $b['label'].' '.$b['count'])->implode(', ') }}">
                            @foreach ($cl['bands'] as $b)
                                <div class="chart-meter-row is-compact">
                                    <div class="chart-meter-name"><span class="chart-meter-label">{{ $b['label'] }}<small>{{ $upper === null ? $b['min'].'% and above' : ($b['min'] === 0 ? 'below '.$upper.'%' : $b['min'].'–'.($upper - 1).'%') }}</small></span></div>
                                    <div class="chart-meter-line">
                                        <span class="chart-track band-{{ $b['tone'] }}" data-bs-toggle="tooltip" tabindex="0" title="{{ $b['label'] }} · {{ $b['count'] }} cluster(s) · {{ $share($b['count'], $cl['total']) }}"><i style="width: {{ round($b['count'] * 100 / $bandMax) }}%"></i></span>
                                        <b class="chart-meter-val">{{ number_format($b['count']) }}</b>
                                    </div>
                                </div>
                                @php $upper = $b['min']; @endphp
                            @endforeach
                        </figure>
                    @else
                        <div class="dash-empty"><i class="bi bi-diagram-3"></i>Load the Location Master and School Master first.</div>
                    @endif
                </section>
            </div>
            @foreach ([['attention', 'Clusters needing attention', 'lowest coverage first', 'bi-exclamation-triangle', 'Every cluster has an inspection this month.'],
                       ['best', 'Best covered clusters', 'highest coverage first', 'bi-award', 'No cluster has an inspection this month yet.']] as [$key, $title, $sub, $icon, $empty])
                <div class="col-lg-6 col-xl-4">
                    <section class="card chart-card h-100" data-chart="dash-clusters-{{ $key }}">
                        <header class="chart-head">
                            <span class="chart-head-icon"><i class="bi {{ $icon }}"></i></span>
                            <div class="min-w-0"><h3 class="chart-title">{{ $title }}</h3><p class="chart-sub">{{ $sub }} · tap one for its schools</p></div>
                        </header>
                        @php $list = $key === 'best' ? collect($cl['best'])->filter(fn ($c) => $c['inspected'] > 0) : collect($cl['attention']); @endphp
                        @if ($list->isNotEmpty() && ! ($key === 'attention' && $cl['full'] === $cl['total']))
                            <ol class="top-officers cluster-list">
                                @foreach ($list as $i => $c)
                                    <li>
                                        <span class="rank-badge {{ $key === 'best' ? $medal($i + 1) : '' }}">{{ $i + 1 }}</span>
                                        <span class="top-officer-body">
                                            <a href="{{ $c['url'] }}" class="top-officer-name">{{ $c['name'] }}</a>
                                            <small>{{ $c['parent'] }}</small>
                                            <span class="chart-track band-{{ $c['tone'] }}" aria-hidden="true"><i style="width: {{ min(100, $c['pct'] ?? 0) }}%"></i></span>
                                        </span>
                                        <span class="cluster-figure"><b>{{ $pct($c['pct']) }}</b><small>{{ number_format($c['inspected']) }} of {{ number_format($c['schools']) }}</small></span>
                                    </li>
                                @endforeach
                            </ol>
                        @else
                            <div class="dash-empty"><i class="bi {{ $icon }}"></i>{{ $empty }}</div>
                        @endif
                    </section>
                </div>
            @endforeach
        </div>
    </section>

    {{-- ================= Activity & districts ================= --}}
    <section class="dash-section" data-section="activity">
        {!! $section('bi-activity', 'Activity & districts', $month.' · submitted inspections · state coverage '.$pct($ch['coverage_total']['pct'])) !!}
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
            <div class="col-12">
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
