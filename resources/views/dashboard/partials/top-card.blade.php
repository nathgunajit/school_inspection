{{--
    03-12-2026: the Top 10 drill-down report of the State Admin dashboard, $t = DashboardCharts::drill(): one card for the
    District, Block and Cluster levels. Level tabs, a breadcrumb back up, District / Block filters and the drill names all
    move it by AJAX (resources/js/dashboard-top.js, dashboard.top): the page is not reloaded. A drill name is a real link to
    the Coverage Report too (used without JS); a cluster name opens its schools there. Full report: same view. Excel / PDF (04-12-2026 fix): this Top 10 only (dashboard.top.export).
--}}
@php
    $level = $t['level'];
    $cfg = [
        'districts' => ['District', 'bi-geo-alt'],
        'blocks' => ['Block', 'bi-diagram-3'],
        'clusters' => ['Cluster', 'bi-trophy'],
    ];
    $pct = fn ($v) => $v === null ? '—' : rtrim(rtrim(number_format($v, 1), '0'), '.').'%';
    $medal = fn ($rank) => match ($rank) { 1 => 'is-gold', 2 => 'is-silver', 3 => 'is-bronze', default => '' };
    $fl = $t['filter'];
    $tabLabels = ['districts' => 'Districts', 'blocks' => 'Blocks', 'clusters' => 'Clusters'];
    $next = ['districts' => 'blocks', 'blocks' => 'clusters'][$level] ?? null;
@endphp
<section class="card chart-card h-100 top-card" id="dash-top" data-top-card data-no-partial data-top-level="{{ $level }}" data-chart="dash-top-{{ $level }}">
    <header class="chart-head top-head">
        <span class="chart-head-icon"><i class="bi {{ $cfg[$level][1] }}"></i></span>
        <div class="min-w-0 flex-grow-1">
            <h3 class="chart-title">Top 10 {{ strtolower($tabLabels[$level]) }}</h3>
            <nav class="top-crumbs" aria-label="Drill-down">
                @foreach ($t['crumbs'] as $c)
                    @if ($loop->last)<span aria-current="true">{{ $c['label'] }}</span>@else<button type="button" data-top-href="{{ $c['href'] }}">{{ $c['label'] }}</button><i class="bi bi-chevron-right" aria-hidden="true"></i>@endif
                @endforeach
                <span class="top-crumbs-month">· {{ $month ?? today()->format('F Y') }} · highest coverage</span>
            </nav>
        </div>
        <div class="top-actions">
            <a href="{{ $t['report_url'] }}" class="btn btn-sm btn-light" title="The full list in the Coverage Report"><i class="bi bi-box-arrow-up-right"></i>Full report</a>
            @can('export_excel')
                <a href="{{ $t['export_url'] }}" class="btn btn-sm btn-soft-primary" download data-no-loader title="Download this Top 10 as Excel"><i class="bi bi-file-earmark-excel"></i>Excel</a>
                <a href="{{ $t['pdf_url'] }}" class="btn btn-sm btn-soft-primary" download data-no-loader title="Download this Top 10 as PDF"><i class="bi bi-file-earmark-pdf"></i>PDF</a>
            @endcan
        </div>
    </header>

    <div class="top-bar">
        <div class="top-tabs" role="tablist" aria-label="Level">
            {{-- 05-12-2026 (later): only the viewer's levels (District Programmer: Blocks / Clusters, Block MIS: Clusters) --}}
            @foreach ($t['tabs'] as $k => $tabHref)
                <button type="button" role="tab" aria-selected="{{ $k === $level ? 'true' : 'false' }}" class="{{ $k === $level ? 'active' : '' }}" data-top-href="{{ $tabHref }}">{{ $tabLabels[$k] }}</button>
            @endforeach
        </div>
        {{-- 05-12-2026 (later): a filter with one choice only (the viewer's own district / block) is not shown --}}
        @if ($level !== 'districts' && (count($fl['districts']) > 1 || count($fl['blocks']) > 1))
            <form class="top10-filter" data-top-filter data-top-action="{{ $t['action'] }}" onsubmit="return false">
                @if (count($fl['districts']) > 1)
                <label class="visually-hidden" for="t10-d">District</label>
                <select id="t10-d" name="district_id" class="form-select form-select-sm" data-top-district>
                    <option value="">All districts</option>
                    @foreach ($fl['districts'] as $id => $name)<option value="{{ $id }}" @selected($fl['district_id'] === $id)>{{ $name }}</option>@endforeach
                </select>
                @else
                <input type="hidden" name="district_id" value="{{ $fl['district_id'] }}" data-top-district>
                @endif
                @if ($level === 'clusters' && $fl['district_id'] && count($fl['blocks']) > 1)
                    <label class="visually-hidden" for="t10-b">Block</label>
                    <select id="t10-b" name="block_id" class="form-select form-select-sm">
                        <option value="">All blocks</option>
                        @foreach ($fl['blocks'] as $id => $name)<option value="{{ $id }}" @selected($fl['block_id'] === $id)>{{ $name }}</option>@endforeach
                    </select>
                @endif
            </form>
        @endif
    </div>

    @if ($t['top'])
        <table class="top-clusters{{ $level !== 'clusters' ? ' top-'.$level : '' }}">
            <colgroup><col class="tc-rank"><col class="tc-name">@if ($level !== 'districts')<col class="tc-place">@endif<col class="tc-cov"><col class="tc-n"></colgroup>
            <thead><tr><th>#</th><th>{{ $cfg[$level][0] }}</th>@if ($level === 'clusters')<th>Block / District</th>@elseif ($level === 'blocks')<th>District</th>@endif<th>Coverage</th><th class="text-end">Schools</th></tr></thead>
            <tbody>
            @foreach ($t['top'] as $i => $c)
                <tr>
                    <td class="tc-rank"><span class="rank-badge {{ $medal($i + 1) }}">{{ $i + 1 }}</span></td>
                    <td class="tc-name" data-label="{{ $cfg[$level][0] }}">
                        @if ($c['drill_href'])
                            <a href="{{ $c['url'] }}" data-top-href="{{ $c['drill_href'] }}" title="Show the top {{ $next }} of {{ $c['name'] }}">{{ $c['name'] }}<i class="bi bi-chevron-right tc-drill" aria-hidden="true"></i></a>
                        @else
                            <a href="{{ $c['url'] }}" title="Open the schools of {{ $c['name'] }} in the Coverage Report">{{ $c['name'] }}</a>
                        @endif
                    </td>
                    @if ($level === 'clusters')
                        <td class="tc-place" data-label="Block / District" title="Block: {{ $c['block'] }} · District: {{ $c['district'] }}"><span><em>Block</em>{{ $c['block'] ?: '—' }}</span><span><em>District</em>{{ $c['district'] ?: '—' }}</span></td>
                    @elseif ($level === 'blocks')
                        <td class="tc-place" data-label="District" title="{{ $c['district'] }}"><span>{{ $c['district'] ?: '—' }}</span></td>
                    @endif
                    <td class="tc-cov" data-label="Coverage">
                        <span class="tc-cov-in"><span class="chart-track band-{{ $c['tone'] }}" data-bs-toggle="tooltip" tabindex="0" title="{{ $c['name'] }} · {{ $pct($c['pct']) }} · {{ number_format($c['inspected']) }} of {{ number_format($c['schools']) }} schools inspected"><i style="width: {{ min(100, $c['pct'] ?? 0) }}%"></i></span><b>{{ $pct($c['pct']) }}</b></span>
                    </td>
                    <td class="tc-n text-end" data-label="Schools">{{ number_format($c['inspected']) }}<small> of {{ number_format($c['schools']) }}</small></td>
                </tr>
            @endforeach
            </tbody>
        </table>
        @if ($next)<p class="chart-foot top-hint"><i class="bi bi-hand-index"></i> Tap a {{ strtolower($cfg[$level][0]) }} to see its top {{ $next }}.</p>@endif
    @else
        <div class="dash-empty"><i class="bi {{ $cfg[$level][1] }}"></i>{{ $fl['label'] ? 'Nothing in '.$fl['label'].' has an inspection in '.($month ?? 'this month').' yet.' : 'No inspection submitted in '.($month ?? 'this month').' yet.' }}</div>
    @endif
</section>
