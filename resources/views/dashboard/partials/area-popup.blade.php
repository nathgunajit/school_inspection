{{--
    15-12-2026 (round 49, user request "click cluster, block and district: display the list and the inspection and video
    call report"): the popup body of one area (DashboardAreaController::area(), DashboardComparison::areaDetail()): its
    figures, the two donuts, the areas under it (sortable, each opens its own popup) or a cluster's schools, and the
    buttons to the Coverage and Video call reports of the area and period.
    In: $d, $vq (query kept in the links).
--}}
@php
    $kindName = ['district' => 'District', 'block' => 'Block', 'cluster' => 'Cluster'][$d['kind']];
    $t = $d['totals'] ?? ['schools' => 0, 'inspected' => 0, 'pct' => 0, 'change' => null, 'calls' => 0];
    $when = ['week' => 'this week', 'month' => 'this month', 'year' => 'this year'][$d['view']];
    $fmt = fn ($v) => rtrim(rtrim(number_format(abs($v), 1), '0'), '.');
    $range = $d['period']['from']->format('d-m-Y').' to '.$d['period']['to']->format('d-m-Y');
    $canReports = auth()->user()?->can('view_reports');
@endphp
<div class="dap" data-area-popup data-area-title="{{ $d['label'] }}">
    <div class="dap-head">
        <span class="dap-kind is-{{ $d['kind'] }}"><i class="bi {{ ['district' => 'bi-bank2', 'block' => 'bi-diagram-3', 'cluster' => 'bi-grid-3x3-gap'][$d['kind']] }}"></i>{{ $kindName }}</span>
        <div class="min-w-0">
            <h3 class="dap-name">{{ $d['label'] }}</h3>
            <p class="dap-sub">@if ($d['parent']){{ $d['parent'] }} · @endif{{ ucfirst($when) }} ({{ $range }})</p>
        </div>
    </div>

    <div class="dap-stats">
        <div class="dap-stat is-schools"><i class="bi bi-building"></i><b>{{ number_format($t['schools']) }}</b><span>Active schools</span></div>
        <div class="dap-stat is-insp"><i class="bi bi-patch-check"></i><b>{{ number_format($t['inspected']) }}</b><span>Inspected · {{ $fmt($t['pct']) }}%</span></div>
        <div class="dap-stat is-chg"><i class="bi bi-graph-up-arrow"></i>
            <b>@if ($t['change'] === null)—@else{{ $t['change'] > 0 ? '+' : ($t['change'] < 0 ? '−' : '') }}{{ $fmt($t['change']) }}@endif</b><span>Change (pts)</span></div>
        <div class="dap-stat is-calls"><i class="bi bi-camera-video"></i><b>{{ number_format($t['calls']) }}</b><span>Video calls done</span></div>
    </div>

    @include('dashboard.partials.donuts', ['dSchools' => $t['schools'], 'dInspected' => $t['inspected'], 'dCalls' => $d['callStatus'], 'dWhen' => $when])

    @if ($d['child'])
        @php $childName = ['block' => 'Block', 'cluster' => 'Cluster'][$d['child']]; @endphp
        <h4 class="dap-section"><i class="bi bi-table"></i>{{ count($d['children']) }} {{ \Illuminate\Support\Str::plural(strtolower($childName), count($d['children'])) }} in {{ $d['label'] }}<small>tap a name to open it</small></h4>
        @if ($d['children'])
            <div class="dat-scroll dash-area-table is-popup">@include('dashboard.partials.area-rows', ['rows' => $d['children'], 'kindName' => $childName])</div>
        @else
            <div class="dash-empty"><i class="bi bi-table"></i>No {{ strtolower($childName) }} with an active school.</div>
        @endif
    @else
        <h4 class="dap-section"><i class="bi bi-building"></i>{{ count($d['schools']) }} active {{ \Illuminate\Support\Str::plural('school', count($d['schools'])) }} in this cluster</h4>
        <div class="dat-scroll dash-area-table is-popup">
            <table class="table align-middle mb-0 dap-schools" data-sort-table>
                <thead><tr>
                    <th scope="col" class="dat-h-no">#</th>
                    <th scope="col" aria-sort="ascending"><button type="button" class="dat-sort is-asc" data-sort-key="name" data-sort-type="text">School<span class="dat-arrows" aria-hidden="true"></span></button></th>
                    <th scope="col" aria-sort="none"><button type="button" class="dat-sort" data-sort-key="date" data-sort-type="text">Inspected on<span class="dat-arrows" aria-hidden="true"></span></button></th>
                    <th scope="col" class="text-end" aria-sort="none"><button type="button" class="dat-sort" data-sort-key="calls" data-sort-type="num">Video calls<span class="dat-arrows" aria-hidden="true"></span></button></th>
                </tr></thead>
                <tbody>
                    @foreach ($d['schools'] as $s)
                        <tr>
                            <td class="dat-no"><b class="{{ ['dat-c0', 'dat-c1', 'dat-c2', 'dat-c3', 'dat-c4', 'dat-c5'][$loop->index % 6] }}">{{ $loop->iteration }}</b></td>
                            <td class="dat-name" data-k="name" data-v="{{ $s['name'] }}">{{ $s['name'] }}<small class="d-block text-muted fw-normal">UDISE {{ $s['udise'] }}</small></td>
                            <td data-k="date" data-v="{{ $s['date'] ?? '' }}">
                                @if ($s['date'])
                                    <span class="dap-done"><i class="bi bi-check-circle-fill"></i>{{ \Illuminate\Support\Carbon::parse($s['date'])->format('d-m-Y') }}</span>@if ($s['inspections'] > 1)<small class="text-muted"> · {{ $s['inspections'] }} inspections</small>@endif
                                @else
                                    <span class="dap-todo">Not inspected {{ $when }}</span>
                                @endif
                            </td>
                            <td class="text-end dat-num" data-k="calls" data-v="{{ $s['calls'] }}">{{ number_format($s['calls']) }}</td>
                        </tr>
                    @endforeach
                </tbody>
            </table>
        </div>
    @endif

    @if ($canReports)
        <div class="dap-actions">
            <a href="{{ $d['links']['coverage'] }}" class="btn btn-primary" data-area-report><i class="bi bi-clipboard-data"></i>Inspection report</a>
            <a href="{{ $d['links']['calls'] }}" class="btn btn-success" data-area-report><i class="bi bi-camera-video"></i>Video call report</a>
        </div>
    @endif
</div>
