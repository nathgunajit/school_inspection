{{--
    15-12-2026 (round 49): the popup body of a top total (Districts / Blocks / Clusters): every one of that level in the
    viewer's area with its figures (DashboardComparison::areaList()), searchable by name or code, 50 a page; a name opens
    its own popup. In: $l, $level (districts | blocks | clusters), $vq.
--}}
@php
    $kindName = ['district' => 'District', 'block' => 'Block', 'cluster' => 'Cluster'][$l['kind']];
    $when = ['week' => 'this week', 'month' => 'this month', 'year' => 'this year'][$l['view']];
    $p = $l['rows'];
@endphp
<div class="dap" data-area-list data-area-title="{{ \Illuminate\Support\Str::plural($kindName) }} · {{ number_format($p->total()) }}">
    <form method="GET" action="{{ route('dashboard.areas') }}" class="dap-search" data-area-form role="search">
        <input type="hidden" name="level" value="{{ $level }}">
        @foreach ($vq as $k => $v)<input type="hidden" name="{{ $k }}" value="{{ $v }}">@endforeach
        <label class="visually-hidden" for="dapSearch">Search {{ strtolower($kindName) }}</label>
        <input type="search" id="dapSearch" name="q" value="{{ $l['q'] }}" class="form-control" placeholder="Search {{ strtolower($kindName) }} name or code" maxlength="60" data-no-star>
        <button class="btn btn-primary"><i class="bi bi-search"></i><span>Search</span></button>
    </form>
    <p class="dap-sub mb-2">{{ number_format($p->total()) }} {{ \Illuminate\Support\Str::plural(strtolower($kindName), $p->total()) }}@if ($l['q'] !== '') matching “{{ $l['q'] }}”@endif · {{ $when }}@if ($p->lastPage() > 1) · page {{ $p->currentPage() }} of {{ $p->lastPage() }}@endif · tap a name to open it</p>
    @if ($p->isEmpty())
        <div class="dash-empty"><i class="bi bi-search"></i>No {{ strtolower($kindName) }} found.</div>
    @else
        <div class="dat-scroll dash-area-table is-popup">@include('dashboard.partials.area-rows', ['rows' => $p->items(), 'kindName' => $kindName, 'numFrom' => $p->firstItem()])</div>
        @if ($p->lastPage() > 1)
            <nav class="dap-pages" aria-label="Pages">
                @if ($p->onFirstPage())<span class="btn btn-light disabled"><i class="bi bi-chevron-left"></i>Previous</span>@else<a href="{{ $p->previousPageUrl() }}" class="btn btn-light" data-area-open data-area-replace><i class="bi bi-chevron-left"></i>Previous</a>@endif
                <span class="dap-page-no">{{ $p->currentPage() }} / {{ $p->lastPage() }}</span>
                @if ($p->hasMorePages())<a href="{{ $p->nextPageUrl() }}" class="btn btn-light" data-area-open data-area-replace>Next<i class="bi bi-chevron-right"></i></a>@else<span class="btn btn-light disabled">Next<i class="bi bi-chevron-right"></i></span>@endif
            </nav>
        @endif
    @endif
</div>
