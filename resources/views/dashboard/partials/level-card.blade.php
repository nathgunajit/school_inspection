{{--
    04-12-2026 (later, user request "Inspections by officer level more creative, clean and elegant"; level tiles + bar
    chosen): submitted inspections in the period by the inspecting officer's level ($ch['levels'], the State Admin counted
    with State). One stacked bar for the whole, then a tile per level: icon, count, share and a small bar in the level colour.
--}}
@php
    $levels = $ch['levels'];
    $total = (int) $ch['total'];
    $names = \App\Services\DashboardCharts::LEVELS;
    $icons = ['state' => 'bi-bank', 'district' => 'bi-geo-alt', 'block' => 'bi-diagram-3', 'cluster' => 'bi-people'];
    $share = fn ($n) => $total ? round($n * 100 / $total) : 0;
    $p = $ch['period'];
@endphp
<section class="card chart-card h-100 level-card" data-chart="dash-levels">
    <header class="chart-head">
        <span class="chart-head-icon"><i class="bi bi-person-badge"></i></span>
        <div class="min-w-0"><h3 class="chart-title">Inspections by officer level</h3><p class="chart-sub">{{ $p['when'] }} · by the inspecting officer's level</p></div>
        <div class="dash-chart-total"><b>{{ number_format($total) }}</b><span>inspections</span></div>
    </header>
    @if ($total)
        <div class="level-stack" role="img" aria-label="{{ collect($levels)->map(fn ($n, $k) => $names[$k].' '.$n)->implode(', ') }}">
            @foreach ($levels as $k => $n)
                @if ($n)<i class="lv-{{ $k }}" style="width: {{ round($n * 100 / $total, 2) }}%" data-bs-toggle="tooltip" title="{{ $names[$k] }} · {{ number_format($n) }} ({{ $share($n) }}%)"></i>@endif
            @endforeach
        </div>
        <div class="level-tiles">
            @foreach ($levels as $k => $n)
                <div class="level-tile lv-{{ $k }} {{ $n ? '' : 'is-empty' }}">
                    <span class="level-tile-icon"><i class="bi {{ $icons[$k] }}"></i></span>
                    <span class="level-tile-name">{{ $names[$k] }}</span>
                    <b class="level-tile-n">{{ number_format($n) }}</b>
                    <span class="level-tile-pct">{{ $share($n) }}%</span>
                    <span class="level-tile-bar"><i style="width: {{ $share($n) }}%"></i></span>
                </div>
            @endforeach
        </div>
        <a href="{{ route('inspections.area', ['from' => $p['from']->toDateString(), 'to' => $p['to']->toDateString()]) }}" class="chart-link">Open the inspections <i class="bi bi-arrow-right"></i></a>
    @else
        <div class="dash-empty"><i class="bi bi-person-badge"></i>No inspection submitted {{ $p['when'] }}.</div>
    @endif
</section>
