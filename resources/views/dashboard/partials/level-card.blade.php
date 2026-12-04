{{--
    04-12-2026 (later, user request "Inspections by officer level more creative, clean and elegant"): submitted inspections
    in the period by the inspecting officer's level ($ch['levels'], the State Admin counted with State).
    05-12-2026 (user request "a pie chart if it looks good; level-wise inspections, officers registered and officers who
    started an inspection"): a donut with its legend, then one row per level: officers registered, officers who started an
    inspection in the period (share of the registered, a bar in the level colour) and inspections
    ($ch['level_officers'], DashboardCharts::officerLevels()).
--}}
@php
    $levels = $ch['levels'];
    $officers = $ch['level_officers'] ?? [];
    $total = (int) $ch['total'];
    $names = \App\Services\DashboardCharts::LEVELS;
    $icons = ['state' => 'bi-bank', 'district' => 'bi-geo-alt', 'block' => 'bi-diagram-3', 'cluster' => 'bi-people'];
    $share = fn ($n, $all) => $all ? min(100, round($n * 100 / $all)) : 0; // never above 100% (an officer made Inactive after starting)
    $sum = fn ($key) => array_sum(array_column($officers, $key));
    $p = $ch['period'];
@endphp
<section class="card chart-card h-100 level-card" data-chart="dash-levels">
    <header class="chart-head">
        <span class="chart-head-icon"><i class="bi bi-person-badge"></i></span>
        <div class="min-w-0"><h3 class="chart-title">Inspections by officer level</h3><p class="chart-sub">{{ $p['when'] }} · by the inspecting officer's level</p></div>
        <div class="dash-chart-total"><b>{{ number_format($total) }}</b><span>inspections</span></div>
    </header>
    @if ($total)
        <div class="level-donut">
            <x-chart.pie unit="inspection(s)" :center="number_format($total)" caption="inspections"
                :parts="collect($levels)->map(fn ($n, $k) => ['label' => $names[$k], 'value' => $n, 'class' => 'lv-'.$k])->values()->all()" />
            <ul class="chart-legend-list">
                @foreach ($levels as $k => $n)
                    <li class="{{ $n ? '' : 'is-empty' }}"><i class="chart-key lv-{{ $k }}"></i><span class="text-truncate">{{ $names[$k] }}</span><b>{{ number_format($n) }}</b><small>{{ $share($n, $total) }}%</small></li>
                @endforeach
            </ul>
        </div>
    @else
        <div class="dash-empty level-empty"><i class="bi bi-person-badge"></i>No inspection submitted {{ $p['when'] }}.</div>
    @endif
    @if ($officers)
        <table class="level-officers">
            <caption class="visually-hidden">Officers by level: registered, started an inspection {{ $p['when'] }}, inspections</caption>
            <thead><tr><th scope="col">Level</th><th scope="col" class="text-end">Officers</th><th scope="col">Started</th><th scope="col" class="text-end">Insp.</th></tr></thead>
            <tbody>
                @foreach ($officers as $k => $o)
                    <tr class="lv-{{ $k }} {{ $o['registered'] || $o['started'] ? '' : 'is-empty' }}">
                        <th scope="row"><span class="level-officers-icon"><i class="bi {{ $icons[$k] }}"></i></span>{{ $names[$k] }}</th>
                        <td class="text-end" title="{{ number_format($o['registered']) }} {{ $names[$k] }} officer(s) registered">{{ number_format($o['registered']) }}</td>
                        <td title="{{ number_format($o['started']) }} of {{ number_format($o['registered']) }} {{ $names[$k] }} officer(s) started an inspection {{ $p['when'] }}">
                            <span class="level-officers-started"><b>{{ number_format($o['started']) }}</b><span class="level-officers-bar"><i style="width: {{ min(100, $share($o['started'], $o['registered'])) }}%"></i></span><small>{{ $share($o['started'], $o['registered']) }}%</small></span>
                        </td>
                        <td class="text-end">{{ number_format($o['inspections']) }}</td>
                    </tr>
                @endforeach
            </tbody>
            <tfoot><tr><th scope="row">Total</th><td class="text-end">{{ number_format($sum('registered')) }}</td>
                <td><span class="level-officers-started"><b>{{ number_format($sum('started')) }}</b><span class="level-officers-bar is-total"><i style="width: {{ min(100, $share($sum('started'), $sum('registered'))) }}%"></i></span><small>{{ $share($sum('started'), $sum('registered')) }}%</small></span></td>
                <td class="text-end">{{ number_format($sum('inspections')) }}</td></tr></tfoot>
        </table>
    @endif
    <a href="{{ route('inspections.area', ['from' => $p['from']->toDateString(), 'to' => $p['to']->toDateString()]) }}" class="chart-link">Open the inspections <i class="bi bi-arrow-right"></i></a>
</section>
