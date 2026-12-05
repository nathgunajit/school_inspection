{{-- 04-12-2026 (later): "No internet at the school" card of the dashboard ($ch = DashboardCharts::for()); beside the Top 10 for
     the State Admin, in the Monitoring row for the District Programmer / Block MIS (no Top 10 there). --}}
@php $netMax = max(1, collect($ch['network'])->max('count') ?? 1); @endphp
<section class="card chart-card h-100" data-chart="dash-network">
    <header class="chart-head">
        <span class="chart-head-icon"><i class="bi bi-wifi-off"></i></span>
        <div class="min-w-0"><h3 class="chart-title">No internet at the school</h3><p class="chart-sub">inspections reporting it, by {{ $ch['child'] }}</p></div>
        <div class="dash-chart-total"><b>{{ number_format(collect($ch['network'])->sum('count')) }}</b><span>{{ $ch['period']['when'] }}</span></div>
    </header>
    @if ($ch['network'])
        <figure class="chart-meters m-0" role="img" aria-label="No internet: {{ collect($ch['network'])->map(fn ($n) => $n['name'].' '.$n['count'])->implode(', ') }}">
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
        <a href="{{ route('reports.network', ['from' => $ch['period']['from']->toDateString(), 'to' => $ch['period']['to']->toDateString()] + ($ch['area_args'] ?? [])) }}" class="chart-link">Open the Network report <i class="bi bi-arrow-right"></i></a>
    @else
        <div class="dash-empty"><i class="bi bi-wifi"></i>No school reported a network problem {{ $ch['period']['when'] }}.</div>
    @endif
</section>
