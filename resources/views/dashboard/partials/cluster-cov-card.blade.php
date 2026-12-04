{{-- 04-12-2026 (later): "Cluster coverage" card ($ch = DashboardCharts::for()), shared by admin-charts and mis-charts; the
     Block MIS counts in their period filter ($ch['period']). --}}
@php $cc = $ch['cluster_cov']; @endphp
<section class="card chart-card h-100" data-chart="dash-cluster-cov">
    <header class="chart-head">
        <span class="chart-head-icon"><i class="bi bi-diagram-3"></i></span>
        <div class="min-w-0"><h3 class="chart-title">Cluster coverage</h3><p class="chart-sub">{{ number_format($cc['total']) }} clusters by the share of their schools inspected {{ $ch['period']['when'] }}</p></div>
    </header>
    @if ($cc['total'])
        <x-chart.columns :points="$cc['buckets']" unit="clusters" :every="1" height="10rem" :values="true" />
        <a href="{{ route('reports.coverage', ['level' => 'cluster', 'sort' => 'pct'] + $ch['coverage_args']) }}" class="chart-link">Open the Coverage Report <i class="bi bi-arrow-right"></i></a>
    @else
        <div class="dash-empty"><i class="bi bi-diagram-3"></i>No cluster with schools in this area.</div>
    @endif
</section>
