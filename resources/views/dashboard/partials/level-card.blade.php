{{--
    04-12-2026 (later, user request "Inspections by officer level more creative, clean and elegant"): submitted inspections
    in the period by the inspecting officer's level ($ch['levels'], the State Admin counted with State).
    05-12-2026 (user request "a pie chart if it looks good; level-wise inspections, officers registered and officers who
    started an inspection"): a donut with its legend, then one row per level: officers registered, officers who started an
    inspection in the period (share of the registered, a bar in the level colour) and inspections
    ($ch['level_officers'], DashboardCharts::officerLevels()).
    05-12-2026 (later, user request "simple and clean, in a pie chart"): three totals on top (officers registered, started an
    inspection, inspections), then the donut by level; the per-level table is gone (each legend row's title names its officers).
    05-12-2026 (later, user request "officer level wise officers registered"): the legend is a small table, per level: Officers
    registered · Started · Insp. (+ %), also shown under the empty text when there is no inspection.
    05-12-2026 (later): a District Programmer / Block MIS sees the levels below them only ($ch['levels']), their area's officers.
--}}
@php
    $levels = $ch['levels'];
    $officers = $ch['level_officers'] ?? [];
    $total = (int) $ch['total'];
    $names = \App\Services\DashboardCharts::LEVELS;
    $share = fn ($n, $all) => $all ? min(100, round($n * 100 / $all)) : 0; // never above 100% (an officer made Inactive after starting)
    $sum = fn ($key) => array_sum(array_column($officers, $key));
    $p = $ch['period'];
@endphp
<section class="card chart-card h-100 level-card" data-chart="dash-levels">
    <header class="chart-head">
        <span class="chart-head-icon"><i class="bi bi-person-badge"></i></span>
        <div class="min-w-0"><h3 class="chart-title">Inspections by officer level</h3><p class="chart-sub">{{ $p['when'] }} · officers and inspections by level</p></div>
    </header>
    @if ($officers)
        @php $reg = $sum('registered'); $started = $sum('started'); @endphp
        <dl class="level-totals">
            <div class="is-reg"><dt>Officers registered</dt><dd>{{ number_format($reg) }}</dd></div>
            <div class="is-started"><dt>Started inspection</dt><dd>{{ number_format($started) }}<small>{{ $share($started, $reg) }}% of registered</small></dd></div>
            <div class="is-insp"><dt>Inspections</dt><dd>{{ number_format($total) }}</dd></div>
        </dl>
    @endif
    @php
        $fig = fn ($k, $key) => isset($officers[$k]) ? number_format($officers[$k][$key]) : '—';
        // 05-12-2026 (later, user request "inspection count and percentage look different"): the count and its share in
        // two columns of the same style (Insp. | Share), the share a soft pill in the level colour
        $legend = '<table class="level-legend"><caption class="visually-hidden">Officers registered, officers who started an inspection, inspections and their share by level, '.e($p['when']).'</caption>'
            .'<thead><tr><th scope="col">Level</th><th scope="col">Officers</th><th scope="col">Started</th><th scope="col">Insp.</th><th scope="col">Share</th></tr></thead><tbody>';
        foreach ($levels as $k => $n) {
            $quiet = ! $n && empty($officers[$k]['registered']) && empty($officers[$k]['started']);
            $legend .= '<tr class="lv-'.$k.($quiet ? ' is-empty' : '').'"><th scope="row"><i class="chart-key lv-'.$k.'"></i>'.e($names[$k]).'</th>'
                .'<td>'.$fig($k, 'registered').'</td><td>'.$fig($k, 'started').'</td>'
                .'<td>'.number_format($n).'</td><td><span class="level-share'.($n ? '' : ' is-zero').'">'.$share($n, $total).'%</span></td></tr>';
        }
        $legend .= '</tbody></table>';
    @endphp
    @if ($total)
        <div class="level-donut">
            <x-chart.pie unit="inspection(s)" :center="number_format($total)" caption="inspections"
                :parts="collect($levels)->map(fn ($n, $k) => ['label' => $names[$k], 'value' => $n, 'class' => 'lv-'.$k])->values()->all()" />
            {!! $legend !!}
        </div>
    @else
        <div class="dash-empty level-empty"><i class="bi bi-person-badge"></i>No inspection submitted {{ $p['when'] }}.</div>
        {!! $legend !!}
    @endif
    <a href="{{ route('inspections.area', ['from' => $p['from']->toDateString(), 'to' => $p['to']->toDateString()] + ($ch['area_args'] ?? [])) }}" class="chart-link">Open the inspections <i class="bi bi-arrow-right"></i></a>
</section>
