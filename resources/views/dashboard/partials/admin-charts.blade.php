{{--
    03-12-2026: State Admin dashboard graphs (in place of "Recent submissions" / "Continue where you left off"): this month,
    the whole state. $ch = App\Services\DashboardCharts::for(). Coverage = schools with a submitted inspection ÷ schools
    (the Coverage Report's figure); inspections per day; inspections by officer level; rating bands.
--}}
@php
    $pct = fn ($v) => $v === null ? '—' : rtrim(rtrim(number_format($v, 1), '0'), '.').'%';
    $month = $ch['from']->format('F Y');
    $share = fn ($v, $all) => $all ? round($v * 100 / $all).'%' : '0%';
    $levelNames = \App\Services\DashboardCharts::LEVELS;
@endphp
<div class="dash-charts d-grid gap-4" data-admin-charts>
    {{-- 1. Coverage by district (meter list) --}}
    @if ($ch['coverage']->isNotEmpty())
        <x-chart.meter-list data-chart="dash-coverage" icon="bi-patch-check" :limit="12" more="in the Coverage Report"
            title="Coverage by district"
            :subtitle="$month.' · schools with a submitted inspection ÷ schools · state '.$pct($ch['coverage_total']['pct'])"
            :series="[['key' => 'pct', 'label' => 'Coverage', 'class' => 's-green']]"
            :rows="$ch['coverage']->map(fn ($r) => [
                'name' => $r['name'],
                'href' => route('reports.coverage', ['district_id' => $r['id']]),
                'values' => ['pct' => $r['pct']],
                'text' => ['pct' => $pct($r['pct'])],
                'tips' => ['pct' => $r['name'].' · Coverage '.$pct($r['pct']).' · '.number_format($r['inspected']).' of '.number_format($r['schools']).' schools'],
            ])->all()" />
    @endif

    {{-- 2. Inspections per day (columns) --}}
    <section class="card chart-card" data-chart="dash-days">
        <header class="chart-head">
            <span class="chart-head-icon"><i class="bi bi-bar-chart-line"></i></span>
            <div class="min-w-0"><h3 class="chart-title">Inspections per day</h3><p class="chart-sub">{{ $month }} · submitted inspections, 1st to today</p></div>
            <div class="dash-chart-total"><b>{{ number_format($ch['total']) }}</b><span>this month</span></div>
        </header>
        @if ($ch['total'])
            <x-chart.columns :points="$ch['days']" unit="inspection(s)" />
        @else
            <div class="dash-empty"><i class="bi bi-inbox"></i>No inspection submitted this month yet.</div>
        @endif
    </section>

    {{-- 3. Two pies: rating bands, inspections by level --}}
    <div class="row g-4">
        @if ($ch['bands'] !== null)
            <div class="col-md-6">
                <section class="card chart-card h-100" data-chart="dash-bands">
                    <header class="chart-head">
                        <span class="chart-head-icon"><i class="bi bi-award"></i></span>
                        <div class="min-w-0"><h3 class="chart-title">Rating bands</h3><p class="chart-sub">{{ $month }} · {{ number_format($ch['bands']['rated']) }} rated inspection(s)</p></div>
                    </header>
                    @if ($ch['bands']['rated'])
                        <div class="chart-pie-row">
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
        <div class="{{ $ch['bands'] !== null ? 'col-md-6' : 'col-12' }}">
            <section class="card chart-card h-100" data-chart="dash-levels">
                <header class="chart-head">
                    <span class="chart-head-icon"><i class="bi bi-diagram-3"></i></span>
                    <div class="min-w-0"><h3 class="chart-title">Inspections by level</h3><p class="chart-sub">{{ $month }} · who submitted them</p></div>
                </header>
                @if ($ch['total'])
                    <div class="chart-pie-row">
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
</div>
