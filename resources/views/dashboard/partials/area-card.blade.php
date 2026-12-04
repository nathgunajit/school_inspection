{{--
    04-12-2026 (user request "graphs of cluster and school inspection for easy monitoring"): area-wise bars, $a =
    DashboardCharts::areaCard(). One row per area of the level in view (State: districts, District Programmer: blocks,
    Block MIS: clusters): a bar split into inspected (green) and not inspected (orange) schools this month, the coverage %
    at the end. A district / block name drills into its blocks / clusters by AJAX (dashboard-top.js swaps the whole
    [data-top-card]); the breadcrumb goes back up.
    04-12-2026 (later, user request "more attractive, clean and elegant, less unused space"): a summary strip (schools,
    inspected, not inspected, coverage) and list rows: name over its school count, a soft bar, the % in its band colour.
    04-12-2026 (later, user request "District-wise inspection more attractive, clean figures"): four figures in the strip (the
    area count moved to the subtitle), slimmer bars, and more than 12 rows sit in two columns on wide screens (top to bottom).
--}}
@php
    $pct = fn ($v) => $v === null ? '—' : rtrim(rtrim(number_format($v, 1), '0'), '.').'%';
    $max = max(1, collect($a['rows'])->max('schools') ?? 1);
    $names = ['district' => 'District', 'block' => 'Block', 'cluster' => 'Cluster'];
    $allPct = $a['schools'] ? round($a['inspected'] * 100 / $a['schools'], 1) : null;
    $tone = fn ($p) => \App\Services\CoverageReportService::band($p)['tone']; // the Coverage Report's bands
@endphp
<section class="card chart-card h-100 area-card" data-top-card data-chart="dash-areas" data-area-level="{{ $a['level'] }}">
    <header class="chart-head top-head">
        <span class="chart-head-icon"><i class="bi bi-bar-chart-steps"></i></span>
        <div class="min-w-0 flex-grow-1">
            <h3 class="chart-title">{{ $names[$a['level']] }}-wise inspection</h3>
            <nav class="top-crumbs" aria-label="Drill-down">
                @foreach ($a['crumbs'] as $c)
                    @if ($loop->last)<span aria-current="true">{{ $c['label'] }}</span>@else<button type="button" data-top-href="{{ $c['href'] }}">{{ $c['label'] }}</button><i class="bi bi-chevron-right" aria-hidden="true"></i>@endif
                @endforeach
                <span class="top-crumbs-month">· @if ($a['rows']){{ number_format(count($a['rows'])) }} {{ \Illuminate\Support\Str::plural(strtolower($names[$a['level']]), count($a['rows'])) }} · @endif{{ $month ?? today()->format('F Y') }}@if ($a['next']) · tap a name for its {{ strtolower($names[$a['next']]) }}s @endif</span>
            </nav>
        </div>
    </header>
    @if ($a['rows'])
        <div class="area-sum">
            <div><span>Schools</span><b>{{ number_format($a['schools']) }}</b></div>
            <div><span><i class="chart-key cv-done"></i>Inspected</span><b>{{ number_format($a['inspected']) }}</b></div>
            <div><span><i class="chart-key cv-progress"></i>Not inspected</span><b>{{ number_format($a['schools'] - $a['inspected']) }}</b></div>
            <div><span>Coverage</span><b class="area-pct tone-{{ $tone($allPct) }}">{{ $pct($allPct) }}</b></div>
        </div>
        @php $two = count($a['rows']) > 12; @endphp
        <figure class="area-bars m-0 {{ $two ? 'is-two' : '' }}" @if ($two) style="--rows: {{ (int) ceil(count($a['rows']) / 2) }}" @endif role="img" aria-label="{{ collect($a['rows'])->map(fn ($r) => $r['name'].' '.$r['inspected'].' of '.$r['schools'].' inspected')->implode(', ') }}">
            @foreach ($a['rows'] as $r)
                <div class="area-bar-row">
                    <div class="area-bar-name" title="{{ $r['name'] }}">
                        @if ($r['drill_href'])<button type="button" data-top-href="{{ $r['drill_href'] }}">{{ $r['name'] }}<i class="bi bi-chevron-right" aria-hidden="true"></i></button>@else<span>{{ $r['name'] }}</span>@endif
                        <small>{{ number_format($r['schools']) }} {{ \Illuminate\Support\Str::plural('school', $r['schools']) }}</small>
                    </div>
                    <div class="area-bar-line">
                        <div class="area-bar-track" style="width: {{ max(10, round($r['schools'] * 100 / $max, 1)) }}%"
                             data-bs-toggle="tooltip" tabindex="0" title="{{ $r['name'] }} · {{ number_format($r['inspected']) }} inspected, {{ number_format($r['pending']) }} not inspected of {{ number_format($r['schools']) }} schools">
                            <i class="is-done" style="width: {{ $r['schools'] ? round($r['inspected'] * 100 / $r['schools'], 1) : 0 }}%"></i>
                        </div>
                    </div>
                    <div class="area-bar-val"><b class="area-pct tone-{{ $r['tone'] }}">{{ $pct($r['pct']) }}</b><small>{{ number_format($r['inspected']) }} / {{ number_format($r['schools']) }}</small></div>
                </div>
            @endforeach
        </figure>
    @else
        <div class="dash-empty"><i class="bi bi-building"></i>No school in this area.</div>
    @endif
</section>
