{{-- 04-12-2026 (later): "Coverage, last 6 months" card ($ch = DashboardCharts::for()), shared by admin-charts and mis-charts.
     Always the last 6 months (not the Block MIS period filter). --}}
@php $pct = fn ($v) => $v === null ? '—' : rtrim(rtrim(number_format($v, 1), '0'), '.').'%'; @endphp
<section class="card chart-card h-100" data-chart="dash-trend">
    <header class="chart-head">
        <span class="chart-head-icon"><i class="bi bi-calendar-month"></i></span>
        <div class="min-w-0"><h3 class="chart-title">Coverage, last 6 months</h3><p class="chart-sub">schools inspected each month ÷ schools</p></div>
        @if ($ch['period']['key'] === 'month')<div class="dash-chart-total"><b>{{ $pct($ch['coverage_total']['pct']) }}</b><span>this month</span></div>@endif
    </header>
    <x-chart.columns class="is-green" :points="$ch['trend']" unit="coverage" :max="100" suffix="%" :every="1" height="10rem" :values="true" />
    <a href="{{ route('reports.coverage') }}" class="chart-link">Open the Coverage Report <i class="bi bi-arrow-right"></i></a>
</section>
