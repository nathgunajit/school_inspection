{{-- 04-12-2026 (later): "Schools inspected this month" gauge ($ch = DashboardCharts::for()); in the Schools section, and for the
     Block MIS in the Monitoring row in place of the School inspection status card (user request).
     04-12-2026 (later, user request): the Block MIS counts in their period filter ($ch['period']) and gets a pie legend
     (inspected / not inspected, $legend = true). --}}
@php
    $sc = $ch['schools'];
    $legend ??= false;
    $share = fn ($v, $all) => $all ? round($v * 100 / $all).'%' : '0%';
    $pct = fn ($v) => $v === null ? '—' : rtrim(rtrim(number_format($v, 1), '0'), '.').'%';
@endphp
<section class="card chart-card h-100" data-chart="dash-schools">
    <header class="chart-head">
        <span class="chart-head-icon"><i class="bi bi-patch-check"></i></span>
        <div class="min-w-0"><h3 class="chart-title">Schools inspected {{ $ch['period']['when'] }}</h3><p class="chart-sub">a submitted inspection {{ $ch['period']['since'] }}</p></div>
    </header>
    @if ($sc['total'])
        <div class="chart-gauge flex-grow-1 align-content-center">
            <x-chart.pie unit="school(s)" :total="$sc['total']" :center="$pct($sc['pct'])" caption="coverage"
                :parts="[['label' => 'Inspected', 'value' => $sc['inspected'], 'class' => 'cv-done']]" />
            @if ($legend)
                <ul class="chart-legend-list schools-legend">
                    <li class="{{ $sc['inspected'] ? '' : 'is-empty' }}"><i class="chart-key cv-done"></i><span class="text-truncate">Inspected</span><b>{{ number_format($sc['inspected']) }}</b><small>{{ $share($sc['inspected'], $sc['total']) }}</small></li>
                    @php $left = max(0, $sc['total'] - $sc['inspected']); @endphp
                    <li class="{{ $left ? '' : 'is-empty' }}"><i class="chart-key cv-left"></i><span class="text-truncate">Not inspected</span><b>{{ number_format($left) }}</b><small>{{ $share($left, $sc['total']) }}</small></li>
                </ul>
            @endif
            <div class="chart-gauge-sub">
                <b>{{ number_format($sc['inspected']) }}</b> of {{ number_format($sc['total']) }} schools
                <span class="cov-band tone-{{ $sc['band']['tone'] }}">{{ $sc['band']['label'] }}</span>
            </div>
        </div>
        <a href="{{ route('reports.coverage', $ch['coverage_args']) }}" class="chart-link">Open the Coverage Report <i class="bi bi-arrow-right"></i></a>
    @else
        <div class="dash-empty"><i class="bi bi-building"></i>Load the School Master first.</div>
    @endif
</section>
