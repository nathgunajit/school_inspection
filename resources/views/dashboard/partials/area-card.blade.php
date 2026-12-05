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
    04-12-2026 (later, user request "Block MIS: cluster-wise inspection, a more creative list, ascending and descending"):
    $a['sortable'] (the Block MIS): a rank badge in the band colour on each row and a Descending / Ascending switch
    (coverage %, ties: more schools inspected, then the name); dashboard-top.js reorders the rows and renumbers them.
    05-12-2026 (user request "District-wise inspection clean and elegant"): the State Admin's card ($a['summary'] === false,
    on the dashboard and the drill) is a grid (.is-grid): name and % on top, the school count and n / m under them, one
    full-width bar (every area the same length, only the green fill = coverage), 1 / 2 / 3 columns, no inner scroll; the %
    is plain text in its band colour (0 in grey); a small key in the header.
    05-12-2026 (later, user request "District-wise inspection more attractive, elegant and clean"): each area is a tile (light
    background, a left accent in its coverage band tone, the % as a soft pill), "n schools" | "inspected n / m" under the
    bar; 2 / 3 / 4 columns (md / xl / xxl).
--}}
@php
    $pct = fn ($v) => $v === null ? '—' : rtrim(rtrim(number_format($v, 1), '0'), '.').'%';
    $max = max(1, collect($a['rows'])->max('schools') ?? 1);
    $names = ['district' => 'District', 'block' => 'Block', 'cluster' => 'Cluster'];
    $allPct = $a['schools'] ? round($a['inspected'] * 100 / $a['schools'], 1) : null;
    $tone = fn ($p) => \App\Services\CoverageReportService::band($p)['tone']; // the Coverage Report's bands
    $sortable = ($a['sortable'] ?? false) && count($a['rows']) > 1;
    $grid = ($a['summary'] ?? true) === false; // the State Admin
    if ($a['sortable'] ?? false) { // highest coverage first (the Descending switch)
        $a['rows'] = collect($a['rows'])->sortBy([fn ($x, $y) => ($y['pct'] ?? 0) <=> ($x['pct'] ?? 0), fn ($x, $y) => $y['inspected'] <=> $x['inspected'],
            fn ($x, $y) => strnatcasecmp($x['name'], $y['name'])])->values()->all();
    }
@endphp
<section class="card chart-card h-100 area-card{{ ($a['sortable'] ?? false) ? ' is-ranked' : '' }}{{ $grid ? ' is-grid' : '' }}" data-top-card data-no-partial data-chart="dash-areas" data-area-level="{{ $a['level'] }}">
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
        @if ($grid && $a['rows'])
            <div class="area-key" aria-hidden="true"><span><i class="chart-key cv-done"></i>Inspected</span><span><i class="chart-key cv-left"></i>Not inspected</span></div>
        @endif
        @if ($sortable)
            <div class="top-tabs area-sort" role="group" aria-label="Order by coverage">
                <button type="button" class="active" data-area-sort="desc" aria-pressed="true" title="Highest coverage first"><i class="bi bi-sort-down"></i> Descending</button>
                <button type="button" data-area-sort="asc" aria-pressed="false" title="Lowest coverage first"><i class="bi bi-sort-up"></i> Ascending</button>
            </div>
        @endif
    </header>
    @if ($a['rows'])
        {{-- 04-12-2026 (later, user request): not for the State Admin (the tiles at the top give the same four figures) --}}
        @if ($a['summary'] ?? true)
        <div class="area-sum">
            <div><span>Schools</span><b>{{ number_format($a['schools']) }}</b></div>
            <div><span><i class="chart-key cv-done"></i>Inspected</span><b>{{ number_format($a['inspected']) }}</b></div>
            <div><span><i class="chart-key cv-progress"></i>Not inspected</span><b>{{ number_format($a['schools'] - $a['inspected']) }}</b></div>
            <div><span>Coverage</span><b class="area-pct tone-{{ $tone($allPct) }}">{{ $pct($allPct) }}</b></div>
        </div>
        @endif
        @php $two = ! $grid && count($a['rows']) > 12; $n = count($a['rows']); @endphp
        <figure class="area-bars m-0 {{ $two ? 'is-two' : '' }}" @if ($two) style="--rows: {{ (int) ceil($n / 2) }}" @elseif ($grid) style="--rows2: {{ (int) ceil($n / 2) }}; --rows3: {{ (int) ceil($n / 3) }}; --rows4: {{ (int) ceil($n / 4) }}" @endif role="img" aria-label="{{ collect($a['rows'])->map(fn ($r) => $r['name'].' '.$r['inspected'].' of '.$r['schools'].' inspected')->implode(', ') }}">
            @foreach ($a['rows'] as $r)
                <div class="area-bar-row{{ $grid ? ' tone-'.(($r['pct'] ?? 0) ? $r['tone'] : 'none') : '' }}" @if ($a['sortable'] ?? false) data-pct="{{ (float) ($r['pct'] ?? 0) }}" data-done="{{ $r['inspected'] }}" data-name="{{ $r['name'] }}" @endif>
                    @if ($a['sortable'] ?? false)<span class="area-rank tone-{{ $r['tone'] }}" aria-hidden="true">{{ $loop->iteration }}</span>@endif
                    <div class="area-bar-name" title="{{ $r['name'] }}">
                        @if ($r['drill_href'])<button type="button" data-top-href="{{ $r['drill_href'] }}">{{ $r['name'] }}<i class="bi bi-chevron-right" aria-hidden="true"></i></button>@else<span>{{ $r['name'] }}</span>@endif
                        <small>{{ number_format($r['schools']) }} {{ \Illuminate\Support\Str::plural('school', $r['schools']) }}</small>
                    </div>
                    <div class="area-bar-line">
                        <div class="area-bar-track" @unless ($grid) style="width: {{ max(10, round($r['schools'] * 100 / $max, 1)) }}%" @endunless
                             data-bs-toggle="tooltip" tabindex="0" title="{{ $r['name'] }} · {{ number_format($r['inspected']) }} inspected, {{ number_format($r['pending']) }} not inspected of {{ number_format($r['schools']) }} schools">
                            <i class="is-done" style="width: {{ $r['schools'] ? round($r['inspected'] * 100 / $r['schools'], 1) : 0 }}%"></i>
                        </div>
                    </div>
                    <div class="area-bar-val"><b class="area-pct tone-{{ $r['tone'] }}{{ $grid && ! ($r['pct'] ?? 0) ? ' is-zero' : '' }}">{{ $pct($r['pct']) }}</b><small>@if ($grid)<span class="area-insp-lbl">inspected </span>@endif{{ number_format($r['inspected']) }} / {{ number_format($r['schools']) }}</small></div>
                </div>
            @endforeach
        </figure>
    @else
        <div class="dash-empty"><i class="bi bi-building"></i>No school in this area.</div>
    @endif
</section>
