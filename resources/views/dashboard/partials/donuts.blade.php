{{--
    15-12-2026 (round 49, user request "pie chart or any graph of inspections and video calls"): two donuts for the period:
    schools inspected of the active schools, and the video calls by status (completed / scheduled / cancelled), each with
    its legend (count and share). Used on the dashboard ($cp) and in the area popup.
    In: $dSchools, $dInspected, $dCalls (DashboardComparison::callStatus()), $dWhen ("this month").
--}}
@php
    $dNot = max(0, $dSchools - $dInspected);
    $dShare = fn (int $n, int $of) => $of ? rtrim(rtrim(number_format($n * 100 / $of, 1), '0'), '.').'%' : '—';
    $callParts = [
        ['label' => 'Completed', 'value' => $dCalls['completed'], 'class' => 'vc-done'],
        ['label' => 'Scheduled', 'value' => $dCalls['scheduled'], 'class' => 'vc-open'],
        ['label' => 'Cancelled', 'value' => $dCalls['cancelled'], 'class' => 'vc-cancel'],
        ['label' => 'Missed', 'value' => $dCalls['missed'] ?? 0, 'class' => 'vc-missed'], // 16-12-2026 (round 56)
    ];
@endphp
<div class="dash-donuts">
    <div class="dd-item" data-donut="inspections">
        <h4 class="dd-title"><i class="bi bi-patch-check"></i>Inspections <small>{{ $dWhen }}</small></h4>
        <div class="chart-pie-row">
            <x-chart.pie :parts="[['label' => 'Inspected', 'value' => $dInspected, 'class' => 'di-done']]" :total="$dSchools"
                         :center="$dShare($dInspected, $dSchools)" caption="inspected" unit="schools" />
            <ul class="chart-legend-list">
                <li><i class="chart-key di-done"></i><span>Schools inspected</span><b>{{ number_format($dInspected) }}</b><small>{{ $dShare($dInspected, $dSchools) }}</small></li>
                <li class="{{ $dNot ? '' : 'is-empty' }}"><i class="chart-key di-not"></i><span>Not inspected yet</span><b>{{ number_format($dNot) }}</b><small>{{ $dShare($dNot, $dSchools) }}</small></li>
                <li class="dd-total"><i></i><span>Active schools</span><b>{{ number_format($dSchools) }}</b><small></small></li>
            </ul>
        </div>
    </div>
    <div class="dd-item" data-donut="calls">
        <h4 class="dd-title"><i class="bi bi-camera-video"></i>Video calls <small>{{ $dWhen }}</small></h4>
        <div class="chart-pie-row">
            <x-chart.pie :parts="$callParts" :center="number_format($dCalls['total'])" caption="video calls" unit="calls" />
            <ul class="chart-legend-list">
                @foreach ($callParts as $cpPart)
                    <li class="{{ $cpPart['value'] ? '' : 'is-empty' }}"><i class="chart-key {{ $cpPart['class'] }}"></i><span>{{ $cpPart['label'] }}</span><b>{{ number_format($cpPart['value']) }}</b><small>{{ $dShare($cpPart['value'], $dCalls['total']) }}</small></li>
                @endforeach
                <li class="dd-total"><i></i><span>All video calls</span><b>{{ number_format($dCalls['total']) }}</b><small></small></li>
            </ul>
        </div>
    </div>
</div>
