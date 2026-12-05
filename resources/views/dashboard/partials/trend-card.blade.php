{{-- 04-12-2026 (later): "Coverage, last 6 months" card ($ch = DashboardCharts::for()), shared by admin-charts and mis-charts.
     Always the last 6 months (not the Block MIS period filter). 04-12-2026 (later): the State Admin's ends at the chosen
     month, or shows January to the last month of the chosen year.
     05-12-2026 (later, user request "last 6 months → last 12 months"): the State Admin's month view shows 12 months; the
     title follows the column count and the subtitle names the range. --}}
@php
    $pct = fn ($v) => $v === null ? '—' : rtrim(rtrim(number_format($v, 1), '0'), '.').'%';
    $nMonths = count($ch['trend']);
    $range = $nMonths ? \Illuminate\Support\Str::before($ch['trend'][0]['tip'], ' ·').' – '.\Illuminate\Support\Str::before(end($ch['trend'])['tip'], ' ·') : null;
    $title = ($ch['period']['whole'] ?? false) ? 'Coverage by month, '.$ch['period']['year'] : 'Coverage, last '.$nMonths.' months';
@endphp
<section class="card chart-card h-100" data-chart="dash-trend">
    <header class="chart-head">
        <span class="chart-head-icon"><i class="bi bi-calendar-month"></i></span>
        <div class="min-w-0"><h3 class="chart-title">{{ $title }}</h3><p class="chart-sub">@if ($range){{ $range }} · @endif schools inspected each month ÷ schools</p></div>
        @if ($ch['period']['key'] === 'month' || ! empty($ch['admin_periods']))<div class="dash-chart-total"><b>{{ $pct($ch['coverage_total']['pct']) }}</b><span>{{ $ch['period']['when'] }}</span></div>@endif
    </header>
    <x-chart.columns class="is-green" :points="$ch['trend']" unit="coverage" :max="100" suffix="%" :every="1" height="10rem" :values="true" />
    <a href="{{ route('reports.coverage', $ch['coverage_args'] ?? []) }}" class="chart-link">Open the Coverage Report <i class="bi bi-arrow-right"></i></a>
</section>
