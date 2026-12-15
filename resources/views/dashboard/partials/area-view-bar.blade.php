{{-- 05-12-2026 (user request "State Admin dashboard like the District Programmer's for district-level data and the Block
     MIS's for block-level data"): the State Admin's District / Block picker. A district shows the District Programmer's
     dashboard of that district, a block the Block MIS dashboard of that block (DashboardCharts::areaViewer()); "Whole
     state" goes back to the state view.
     05-12-2026 (later, user request): a Cluster select too (the Block MIS dashboard narrowed to that cluster), and the form
     works by AJAX: data-filter (filter-partial.js) swaps #dashMain, a change submits it (data-autosubmit, app.js; data-clears empties the lower selects). --}}
{{-- 05-12-2026 (later, user request "VIEW filter on the header top"): in the top bar (dashboard actions slot); its own
     region (id dashView) so the Block / Cluster selects follow a pick; the "as the … sees it" line is in #dashMain --}}
<form method="GET" action="{{ route('dashboard') }}" id="dashView" class="dash-areaview {{ $areaView ? 'is-on' : '' }}" data-area-view data-filter data-filter-region data-loader-text="Loading the dashboard…">
    <span class="dash-areaview-label"><i class="bi bi-geo-alt"></i> View</span>
    {{-- 14-12-2026 (round 27): keeps the Weekly / Yearly comparison when the area changes --}}
    @if (($cmpView = \App\Services\DashboardComparison::view(request()->query('view'))) !== 'month')<input type="hidden" name="view" value="{{ $cmpView }}">@endif
    <label class="visually-hidden" for="viewDistrict">District</label>
    {{-- 15-12-2026 (round 42, user request "All filter should after apply button click"): nothing applies on change; the Block
         / Cluster lists refill on the page (data-cascade-child) and Apply shows the dashboard --}}
    <select id="viewDistrict" name="view_district" class="form-select" data-no-star data-cascade-child="#viewBlock" data-cascade-url="{{ route('locations', 'blocks') }}">
        <option value="">Whole state</option>
        @foreach ($areaPick['districts'] as $d)
            <option value="{{ $d->id }}" @selected($areaPick['district'] === $d->id)>{{ $d->label }}</option>
        @endforeach
    </select>
        <label class="visually-hidden" for="viewBlock">Block</label>
        <select id="viewBlock" name="view_block" class="form-select" data-no-star data-placeholder="Whole district" data-cascade-child="#viewCluster" data-cascade-url="{{ route('locations', 'clusters') }}" @disabled(! $areaPick['district'])>
            <option value="">Whole district</option>
            @foreach ($areaPick['blocks'] as $b)
                <option value="{{ $b->id }}" @selected($areaPick['block'] === $b->id)>{{ $b->label }}</option>
            @endforeach
        </select>
        <label class="visually-hidden" for="viewCluster">Cluster</label>
        <select id="viewCluster" name="view_cluster" class="form-select" data-no-star data-placeholder="Whole block" @disabled(! $areaPick['block'])>
            <option value="">Whole block</option>
            @foreach ($areaPick['clusters'] as $c)
                <option value="{{ $c->id }}" @selected($areaPick['cluster'] === $c->id)>{{ $c->label }}</option>
            @endforeach
        </select>
    <button class="btn btn-primary dash-areaview-apply" data-loading-text="Loading…" title="Show this area"><i class="bi bi-funnel"></i><span>Apply</span></button>
    @if ($areaView)
        <a href="{{ route('dashboard') }}" class="btn btn-light dash-areaview-reset" title="Back to the whole state" aria-label="Back to the whole state"><i class="bi bi-x-lg"></i></a>
    @endif
    <noscript><button class="btn btn-primary btn-sm">Show</button></noscript>
</form>
