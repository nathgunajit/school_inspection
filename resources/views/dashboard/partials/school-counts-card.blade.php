{{-- 04-12-2026 (later): "How often schools were inspected" card ($ch = DashboardCharts::for()), shared by admin-charts and
     mis-charts; the Block MIS counts in their period filter. --}}
@php
    $sc = $ch['schools'];
    $countLabels = ['1' => 'Once', '2' => 'Twice', '3+' => '3+ times'];
    $share = fn ($v, $all) => $all ? round($v * 100 / $all).'%' : '0%';
@endphp
<section class="card chart-card h-100" data-chart="dash-school-counts">
    <header class="chart-head">
        <span class="chart-head-icon"><i class="bi bi-bar-chart"></i></span>
        <div class="min-w-0"><h3 class="chart-title">How often schools were inspected</h3><p class="chart-sub">among the {{ number_format($sc['inspected']) }} schools inspected {{ $ch['period']['when'] }}</p></div>
    </header>
    @if ($sc['inspected'])
        <x-chart.columns :points="collect($sc['by_count'])->map(fn ($n, $k) => ['label' => $countLabels[$k], 'value' => $n,
            'tip' => $countLabels[$k].' · '.number_format($n).' school'.($n === 1 ? '' : 's').' ('.$share($n, $sc['inspected']).')'])->values()->all()"
            unit="schools" :every="1" height="10rem" :values="true" />
    @else
        <div class="dash-empty"><i class="bi bi-bar-chart"></i>No inspection submitted {{ $ch['period']['when'] }} yet.</div>
    @endif
</section>
