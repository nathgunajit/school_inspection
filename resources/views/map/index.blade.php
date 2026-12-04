<x-layouts.app title="Map View" :no-sidebar="true">
    {{-- 04-12-2026 (user request): no sidebar on this page; the top bar has Menu (overlay) and Home --}}
    <x-slot:actions>
        <button type="button" class="btn btn-soft-primary d-lg-none" data-bs-toggle="offcanvas" data-bs-target="#mapFilters" aria-controls="mapFilters"><i class="bi bi-funnel"></i>Filters</button>
    </x-slot:actions>

    {{-- 26-11-2026: map and filters only (no count tiles, no table); Full screen covers this block --}}
    {{-- 04-12-2026 (user request "add filter also"): the filters are a bar above the map (a drawer on phones); the panel
         beside the map holds the legend only (Show / Hide legend, remembered in localStorage si-map-filters, map.js) --}}
    <div class="row g-3 map-layout filters-off" id="mapLayout">
        {{-- Legend: beside the map on desktop (when shown), below the map on phones --}}
        <div class="col-lg-3 order-last order-lg-0">
            <div class="card w-100 map-filters map-legend-card" id="mapLegend">
                <div class="card-body d-grid gap-2">
                    <div class="fw-semibold"><i class="bi bi-info-circle me-1"></i>Legend</div>
                    <div class="map-legend">
                        <div data-legend="status" class="{{ $colour === 'status' ? '' : 'd-none' }}">
                            <div><span class="dot st-inspected"></span>Inspected in the period</div>
                            <div><span class="dot st-in_progress"></span>Inspection in progress</div>
                            <div><span class="dot st-pending"></span>Not yet inspected</div>
                        </div>
                        <div data-legend="rating" class="{{ $colour === 'rating' ? '' : 'd-none' }}">
                            @foreach ($bands as $b)<div><span class="dot rt-{{ $b['color'] }}"></span>{{ $b['label'] }} ({{ $b['min'] }} %+)</div>@endforeach
                            <div><span class="dot rt-none"></span>Not rated yet</div>
                        </div>
                        {{-- 28-11-2026: internet connectivity (latest NET_01 answer of the school's inspections in the period) --}}
                        <div data-legend="net" class="{{ $colour === 'net' ? '' : 'd-none' }}">
                            <div><span class="dot net-no"></span>No internet at the school</div>
                            <div><span class="dot net-ok"></span>Internet available</div>
                            <div><span class="dot net-none"></span>Not surveyed in the period</div>
                            <div class="text-xs text-muted mt-1">From the latest inspection that answered the internet question.</div>
                        </div>
                        {{-- 23-11-2026: District / Block offices (Location Master office location), with distances in the school popups.
                             V14: shown only when the view has an office with a location; an office without one is never displayed. --}}
                        <div class="d-none" data-office-panel>
                            <div class="d-flex align-items-center justify-content-between gap-2 mt-2 mb-1">
                                <span class="fw-semibold text-xs text-uppercase text-muted">Offices</span>
                                <div class="form-check form-switch m-0"><input class="form-check-input" type="checkbox" role="switch" id="fOffices" checked>
                                    <label class="form-check-label text-xs" for="fOffices">Show</label></div>
                            </div>
                            <div><span class="office-dot office-district"><i class="bi bi-bank2"></i></span>District HQ office</div>
                            <div><span class="office-dot office-block"><i class="bi bi-house-door-fill"></i></span>Block office</div>
                            <div class="text-xs text-muted" id="officeNote"></div>
                        </div>
                        <div class="fw-semibold text-xs text-uppercase text-muted mt-2 mb-1">Area coverage</div>
                        <div><span class="dot cov-high"></span>75 % or more</div>
                        <div><span class="dot cov-mid"></span>40 – 74 %</div>
                        <div><span class="dot cov-low"></span>Below 40 %</div>
                    </div>
                </div>
            </div>
        </div>

        <div class="col-lg-9">
            <div class="card map-card map-card-full" id="mapCard">{{-- the dashboard's Map view button links to /map#mapCard --}}
                <div class="card-body p-2 p-md-3">
                    {{-- Filter bar: inline above the map on desktop, a drawer on phones (the Filters buttons) --}}
                    <div class="offcanvas-lg offcanvas-start map-filterbar-wrap" tabindex="-1" id="mapFilters" aria-labelledby="mapFiltersLabel">
                        <div class="offcanvas-header">
                            <h5 class="offcanvas-title" id="mapFiltersLabel">Map filters</h5>
                            <button type="button" class="btn-close" data-bs-dismiss="offcanvas" data-bs-target="#mapFilters" aria-label="Close"></button>
                        </div>
                        <div class="offcanvas-body">
                            <form class="map-filters map-filterbar w-100" id="mapFilterForm" onsubmit="return false" aria-label="Map filters">
                                <div class="mf-field"><label class="form-label" for="fDistrict">District</label><select id="fDistrict" class="form-select form-select-sm" data-level="district"><option value="">All districts</option></select></div>
                                <div class="mf-field"><label class="form-label" for="fBlock">Block</label><select id="fBlock" class="form-select form-select-sm" data-level="block" disabled><option value="">All blocks</option></select></div>
                                <div class="mf-field"><label class="form-label" for="fCluster">Cluster</label><select id="fCluster" class="form-select form-select-sm" data-level="cluster" disabled><option value="">All clusters</option></select></div>
                                <div class="mf-field mf-wide position-relative"><label class="form-label" for="fSchool">School</label>
                                    <input id="fSchool" class="form-control form-control-sm" placeholder="UDISE code or name (3+ letters)" autocomplete="off">
                                    <div class="list-group map-search-results shadow-sm d-none" id="fSchoolResults"></div>
                                </div>
                                <div class="mf-field mf-wide"><label class="form-label" for="fOfficer">Inspection officer</label>
                                    <select id="fOfficer" class="form-select form-select-sm"><option value="">All officers</option>
                                        @foreach ($officers as $o)<option value="{{ $o['id'] }}">{{ $o['name'] }} · {{ $o['level'] }}</option>@endforeach
                                    </select></div>
                                <div class="mf-field"><label class="form-label" for="fFrom">From</label><input type="date" id="fFrom" class="form-control form-control-sm" value="{{ now()->startOfMonth()->toDateString() }}"></div>
                                <div class="mf-field"><label class="form-label" for="fTo">To</label><input type="date" id="fTo" class="form-control form-control-sm" value="{{ now()->toDateString() }}"></div>
                                {{-- V6 Module 9 / 28-11-2026: colour the school pins by status, rating (when shown) or internet --}}
                                <div class="mf-field mf-wide"><span class="form-label d-block">Colour schools by</span>
                                    <div class="btn-group btn-group-sm w-100 map-colour-switch" role="group" aria-label="Colour schools by">
                                        <input type="radio" class="btn-check" name="colourBy" id="colourStatus" value="status" @checked($colour === 'status')>
                                        <label class="btn btn-outline-primary" for="colourStatus">Status</label>
                                        @if ($showRating)
                                        <input type="radio" class="btn-check" name="colourBy" id="colourRating" value="rating" @checked($colour === 'rating')>
                                        <label class="btn btn-outline-primary" for="colourRating">Rating</label>
                                        @endif
                                        <input type="radio" class="btn-check" name="colourBy" id="colourNet" value="net" @checked($colour === 'net')>
                                        <label class="btn btn-outline-primary" for="colourNet" title="Internet connectivity at the schools"><i class="bi bi-wifi"></i>Internet</label>
                                    </div>
                                </div>
                                <div class="mf-field mf-btn"><button type="button" class="btn btn-light btn-sm w-100" id="fReset"><i class="bi bi-arrow-counterclockwise"></i>Reset</button></div>
                            </form>
                        </div>
                    </div>

                    <div class="d-flex flex-wrap align-items-center gap-2 mb-2">
                        <nav aria-label="Map level" class="flex-grow-1 min-w-0"><ol class="breadcrumb mb-0 map-crumbs" id="mapCrumbs"></ol></nav>
                        <span class="map-nogps" id="mapNoGps" hidden></span>{{-- 04-12-2026: No Lat/Long count (map.js showNoGps) --}}
                        <button type="button" class="btn btn-sm btn-soft-primary d-lg-none" data-bs-toggle="offcanvas" data-bs-target="#mapFilters" aria-controls="mapFilters"><i class="bi bi-funnel"></i>Filters</button>
                        <button type="button" class="btn btn-sm btn-soft-primary d-none d-lg-inline-flex" data-map-filters aria-controls="mapLegend" aria-pressed="false" title="Show the legend beside the map"><i class="bi bi-info-circle"></i><span>Show legend</span></button>
                        <button type="button" class="btn btn-sm btn-light" data-map-full aria-pressed="false" title="Show the map on the full screen"><i class="bi bi-arrows-fullscreen"></i><span>Full screen</span></button>
                    </div>
                    {{-- 26-11-2026: what is selected (area, school, officer, period, colour), each with × to clear --}}
                    <div class="map-chips" id="mapChips" aria-live="polite" aria-label="Selected filters"></div>
                    {{-- Modification V8 item 2: colour key on top of the map, with the live counts of the current level --}}
                    <div class="map-keybar" aria-label="Map colour key">
                        <div class="map-keybar-items {{ $colour === 'status' ? '' : 'd-none' }}" data-legend="status">
                            <span class="key st-inspected"><span class="dot st-inspected"></span>Inspected <b data-key="inspected">—</b></span>
                            <span class="key st-in_progress"><span class="dot st-in_progress"></span>In progress <b data-key="in_progress">—</b></span>
                            <span class="key st-pending"><span class="dot st-pending"></span>Not inspected <b data-key="pending">—</b></span>
                        </div>
                        <div class="map-keybar-items {{ $colour === 'rating' ? '' : 'd-none' }}" data-legend="rating">
                            @foreach ($bands as $b)<span class="key"><span class="dot rt-{{ $b['color'] }}"></span>{{ $b['label'] }}</span>@endforeach
                            <span class="key"><span class="dot rt-none"></span>Not rated</span>
                        </div>
                        {{-- 28-11-2026: internet connectivity, with the live counts of the current level --}}
                        <div class="map-keybar-items {{ $colour === 'net' ? '' : 'd-none' }}" data-legend="net">
                            <span class="key"><span class="dot net-no"></span>No internet <b data-key="net_no">—</b></span>
                            <span class="key"><span class="dot net-ok"></span>Internet OK <b data-key="net_ok">—</b></span>
                            <span class="key"><span class="dot net-none"></span>Not surveyed <b data-key="net_unknown">—</b></span>
                        </div>
                        <span class="key d-none" data-office-key><span class="office-dot office-district"><i class="bi bi-bank2"></i></span>District HQ <span class="office-dot office-block ms-1"><i class="bi bi-house-door-fill"></i></span>Block office</span>
                        <span class="map-keybar-period text-xs text-secondary" id="mapKeyPeriod"></span>
                    </div>
                    <div id="map" class="si-map" role="region" tabindex="-1" aria-label="Inspection coverage map"
                         data-config='@json($config)' data-start='@json($start)'></div>
                    <div class="map-loading d-none" id="mapLoading"><span class="spinner-border spinner-border-sm"></span> Loading…</div>
                </div>
            </div>

            {{-- District-, block-, cluster- or school-wise table of the current level (26-11-2026: below the map; hidden in Full screen) --}}
            <div class="card mt-3 map-list">
                <div class="card-header bg-white d-flex flex-wrap align-items-center gap-2">
                    <div class="fw-semibold flex-grow-1 min-w-0" id="mapTableTitle">Areas</div>
                    {{-- 28-11-2026: downloads of the Internet school list (shown with the Internet colour; hrefs set by map.js) --}}
                    @can('export_excel')
                        <div class="d-flex gap-2 d-none" data-net-downloads>
                            <a href="#" class="btn btn-sm btn-soft-success" data-net-dl="excel" download data-no-loader><i class="bi bi-file-earmark-excel"></i>Excel</a>
                            <a href="#" class="btn btn-sm btn-soft-danger" data-net-dl="pdf" download data-no-loader><i class="bi bi-file-earmark-pdf"></i>PDF</a>
                        </div>
                    @endcan
                </div>
                <div class="table-responsive">
                    <table class="table table-sm align-middle mb-0 map-table">
                        <thead id="mapTableHead"></thead>
                        <tbody id="mapTableBody"><tr><td class="text-muted p-3">Loading…</td></tr></tbody>
                    </table>
                </div>
            </div>
        </div>
    </div>

    @push('scripts')
        @vite(['resources/js/map.js'])
    @endpush
</x-layouts.app>
