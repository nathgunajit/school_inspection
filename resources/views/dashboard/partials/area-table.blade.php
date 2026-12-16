{{--
    15-12-2026 (round 45, user request "more comparison analytics"): one row per district (State), block (District
    Programmer) or cluster (Block MIS): active schools, schools inspected this period, coverage and its change in points
    against the last period, and completed video calls (DashboardComparison::areaTable()).
    15-12-2026 (round 47, user request "District-wise comparison: scroll remove, display properly, free space remove"): full
    width, every row (no row limit); on phones each row is a two-line card (data-label captions).
    15-12-2026 (round 48, user request "column arrows ascending / descending, more colourful, less compact, alphabetic by
    default, fixed height with scroll"): name A→Z from the server; every heading sorts (table-sort.js, data-v values,
    a missing change always last); a coloured number badge per row (stays with its row), the coverage bar coloured by band;
    the list scrolls inside a fixed height with a sticky heading; on phones the headings are sort chips.
    15-12-2026 (round 49, user request "click a district / block / cluster: its list, inspection and video call report"):
    the rows are the shared area-rows partial; each name opens the area popup.
--}}
@php
    $at = $cp['areaTable'];
    $kindName = ['district' => 'District', 'block' => 'Block', 'cluster' => 'Cluster'][$at['kind']];
@endphp
<section class="card chart-card dash-area-table" aria-labelledby="dashAreaTitle" data-dash-area-table>
    <header class="chart-head">
        <span class="chart-head-icon"><i class="bi bi-table"></i></span>
        <div class="min-w-0"><h3 class="chart-title" id="dashAreaTitle">{{ $kindName }}-wise comparison</h3><p class="chart-sub">{{ count($at['rows']) }} {{ \Illuminate\Support\Str::plural(strtolower($kindName), count($at['rows'])) }} · coverage {{ $when }}, change vs {{ $prevWhen }} · tap a heading to sort, a name to open it</p></div>
    </header>
    @if (! $at['rows'])
        <div class="dash-empty"><i class="bi bi-table"></i>No active school in this area.</div>
    @else
        <div class="dat-scroll" tabindex="0" role="region" aria-label="{{ $kindName }}-wise comparison list">
            @include('dashboard.partials.area-rows', ['rows' => $at['rows'], 'vq' => $areaVq])
        </div>
    @endif
</section>
