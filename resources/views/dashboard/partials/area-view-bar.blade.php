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
    <label class="visually-hidden" for="viewDistrict">District</label>
    <select id="viewDistrict" name="view_district" class="form-select" data-no-star data-autosubmit data-clears="view_block,view_cluster">
        <option value="">Whole state</option>
        @foreach ($areaPick['districts'] as $d)
            <option value="{{ $d->id }}" @selected($areaPick['district'] === $d->id)>{{ $d->label }}</option>
        @endforeach
    </select>
    @if ($areaPick['district'])
        <label class="visually-hidden" for="viewBlock">Block</label>
        <select id="viewBlock" name="view_block" class="form-select" data-no-star data-autosubmit data-clears="view_cluster">
            <option value="">Whole district</option>
            @foreach ($areaPick['blocks'] as $b)
                <option value="{{ $b->id }}" @selected($areaPick['block'] === $b->id)>{{ $b->label }}</option>
            @endforeach
        </select>
    @endif
    @if ($areaPick['block'])
        <label class="visually-hidden" for="viewCluster">Cluster</label>
        <select id="viewCluster" name="view_cluster" class="form-select" data-no-star data-autosubmit>
            <option value="">Whole block</option>
            @foreach ($areaPick['clusters'] as $c)
                <option value="{{ $c->id }}" @selected($areaPick['cluster'] === $c->id)>{{ $c->label }}</option>
            @endforeach
        </select>
    @endif
    @if ($areaView)
        <a href="{{ route('dashboard') }}" class="btn btn-light dash-areaview-reset" title="Back to the whole state" aria-label="Back to the whole state"><i class="bi bi-x-lg"></i></a>
    @endif
    <noscript><button class="btn btn-primary btn-sm">Show</button></noscript>
</form>
