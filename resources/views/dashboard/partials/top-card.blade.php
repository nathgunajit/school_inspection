{{--
    03-12-2026: one Top 10 card of the State Admin dashboard (clusters, blocks or districts), $t = DashboardCharts::topList().
    Rendered with the page and again by DashboardTopController when a District / Block is chosen: resources/js/dashboard-top.js
    swaps the card by AJAX, so the dashboard is not reloaded. Clusters: District + Block filter; blocks: District filter.
--}}
@php
    $kind = $t['kind'];
    $cfg = [
        'clusters' => ['Top 10 clusters', 'Cluster', 'bi-trophy'],
        'blocks' => ['Top 10 blocks', 'Block', 'bi-diagram-3'],
        'districts' => ['Top 10 districts', 'District', 'bi-geo-alt'],
    ][$kind];
    $pct = fn ($v) => $v === null ? '—' : rtrim(rtrim(number_format($v, 1), '0'), '.').'%';
    $medal = fn ($rank) => match ($rank) { 1 => 'is-gold', 2 => 'is-silver', 3 => 'is-bronze', default => '' };
    $place = $kind !== 'districts';
    $fl = $t['filter'];
    $area = $fl['label'];
@endphp
<section class="card chart-card h-100 top-card" id="dash-top-{{ $kind }}" data-top-card data-top-url="{{ route('dashboard.top', $kind) }}" data-chart="dash-{{ $kind }}-top">
    <header class="chart-head">
        <span class="chart-head-icon"><i class="bi {{ $cfg[2] }}"></i></span>
        <div class="min-w-0"><h3 class="chart-title">{{ $cfg[0] }}</h3>
            <p class="chart-sub">highest coverage · {{ $month ?? today()->format('F Y') }}{{ $area ? ' · '.$area : '' }} · tap a name for its report</p></div>
        @if ($kind !== 'districts')
            <form class="top10-filter" data-top-filter onsubmit="return false">
                <label class="visually-hidden" for="t10-{{ $kind }}-d">District</label>
                <select id="t10-{{ $kind }}-d" name="district_id" class="form-select form-select-sm" data-top-district>
                    <option value="">All districts</option>
                    @foreach ($fl['districts'] as $id => $name)<option value="{{ $id }}" @selected($fl['district_id'] === $id)>{{ $name }}</option>@endforeach
                </select>
                @if ($kind === 'clusters' && $fl['district_id'])
                    <label class="visually-hidden" for="t10-{{ $kind }}-b">Block</label>
                    <select id="t10-{{ $kind }}-b" name="block_id" class="form-select form-select-sm">
                        <option value="">All blocks</option>
                        @foreach ($fl['blocks'] as $id => $name)<option value="{{ $id }}" @selected($fl['block_id'] === $id)>{{ $name }}</option>@endforeach
                    </select>
                @endif
            </form>
        @endif
    </header>
    @if ($t['top'])
        <table class="top-clusters{{ $kind !== 'clusters' ? ' top-'.$kind : '' }}">
            <colgroup><col class="tc-rank"><col class="tc-name">@if ($place)<col class="tc-place">@endif<col class="tc-cov"><col class="tc-n"></colgroup>
            <thead><tr><th>#</th><th>{{ $cfg[1] }}</th>@if ($kind === 'clusters')<th>Block / District</th>@elseif ($kind === 'blocks')<th>District</th>@endif<th>Coverage</th><th class="text-end">Schools</th></tr></thead>
            <tbody>
            @foreach ($t['top'] as $i => $c)
                <tr>
                    <td class="tc-rank"><span class="rank-badge {{ $medal($i + 1) }}">{{ $i + 1 }}</span></td>
                    <td class="tc-name" data-label="{{ $cfg[1] }}"><a href="{{ $c['url'] }}" title="{{ $c['name'] }}">{{ $c['name'] }}</a></td>
                    @if ($kind === 'clusters')
                        <td class="tc-place" data-label="Block / District" title="Block: {{ $c['block'] }} · District: {{ $c['district'] }}"><span><em>Block</em>{{ $c['block'] ?: '—' }}</span><span><em>District</em>{{ $c['district'] ?: '—' }}</span></td>
                    @elseif ($kind === 'blocks')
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
    @else
        <div class="dash-empty"><i class="bi {{ $cfg[2] }}"></i>{{ $area ? 'Nothing in '.$area.' has an inspection this month yet.' : 'No inspection submitted this month yet.' }}</div>
    @endif
</section>
