<x-layouts.app title="Map View" :no-sidebar="true">
    {{-- 04-12-2026 (user request): no app sidebar on this page; the top bar has Menu (overlay) and Home --}}
    {{-- 04-12-2026 (later): the Filters button for phones is in the map toolbar only (the top bar has the logos) --}}

    {{-- 04-12-2026 (user request, later): the map as tall as the screen, a cleaner filter panel (sections, segmented
         Status), Group by District / LAC, Heat map and Assam districts switches; the colour key and the legend float on
         the map. Hide / Show filters is remembered in localStorage si-map-filters (map.js) --}}
    <div class="row g-2 g-lg-3 map-layout map-page" id="mapLayout">
        <div class="col-lg-3">
            <div class="offcanvas-lg offcanvas-start" tabindex="-1" id="mapFilters" aria-labelledby="mapFiltersLabel">
                <div class="offcanvas-header">
                    <h5 class="offcanvas-title" id="mapFiltersLabel">Map filters</h5>
                    <button type="button" class="btn-close" data-bs-dismiss="offcanvas" data-bs-target="#mapFilters" aria-label="Close"></button>
                </div>
                <div class="offcanvas-body">
                    <form class="card w-100 map-filters map-panel" id="mapFilterForm" onsubmit="return false" aria-label="Map filters">
                        <div class="mp-panel-head">
                            <span class="mp-panel-icon"><i class="bi bi-sliders"></i></span>
                            <span class="flex-grow-1">Filters <span class="mf-count" id="mfCount" hidden>0</span></span>
                            <button type="button" class="mp-reset" id="fReset" title="Reset filters"><i class="bi bi-arrow-counterclockwise"></i><span>Reset</span></button>
                        </div>
                        {{-- 04-12-2026 (later, user request): fits the screen without scrolling: an icon in each field instead of a
                             label above it (the label stays for screen readers), From / To only for a custom period; the base maps,
                             Heat map and Assam layer are in the Layers button on the map --}}
                        <div class="card-body">
                            <section class="mf-sec">
                                <h6 class="mf-cap"><i class="bi bi-geo-alt"></i>Area</h6>
                                <div class="mf-seg" id="fGroup" role="group" aria-label="Group the map by">
                                    <input type="radio" class="btn-check" name="mfGroup" id="fGroupArea" value="area" checked><label for="fGroupArea"><i class="bi bi-diagram-3"></i>District-wise</label>
                                    <input type="radio" class="btn-check" name="mfGroup" id="fGroupAc" value="ac" @disabled(! count($acs))><label for="fGroupAc"><i class="bi bi-bank"></i>LAC-wise</label>
                                </div>
                                <div class="mf-two mf-area">{{-- 04-12-2026 (later): one per row on phones --}}
                                    <div class="mf-field" title="District"><i class="bi bi-geo-alt"></i><label class="visually-hidden" for="fDistrict">District</label>
                                        <select id="fDistrict" class="form-select" data-level="district"><option value="">All districts</option></select></div>
                                    <div class="mf-field" title="LAC (Assembly constituency)"><i class="bi bi-bank"></i><label class="visually-hidden" for="fAc">LAC</label>
                                        <select id="fAc" class="form-select" @disabled(! count($acs))><option value="">All LACs</option>
                                            @foreach ($acs as $a)<option value="{{ $a['id'] }}" data-districts="{{ implode(',', $a['districts']) }}">{{ $a['label'] }}</option>@endforeach
                                        </select></div>{{-- 04-12-2026 (later): map.js groups the LACs, blocks and clusters (optgroups) from config.areas --}}
                                    <div class="mf-field" title="Block"><i class="bi bi-grid-3x3-gap"></i><label class="visually-hidden" for="fBlock">Block</label>
                                        <select id="fBlock" class="form-select" data-level="block"><option value="">All blocks</option></select></div>
                                    <div class="mf-field" title="Cluster"><i class="bi bi-diagram-3"></i><label class="visually-hidden" for="fCluster">Cluster</label>
                                        <select id="fCluster" class="form-select" data-level="cluster"><option value="">All clusters</option></select></div>
                                </div>
                                <div class="position-relative">
                                    <div class="mf-field" title="School name or UDISE"><i class="bi bi-search"></i><label class="visually-hidden" for="fSchool">School / UDISE</label>
                                        <input id="fSchool" class="form-control" placeholder="School name or UDISE" autocomplete="off"></div>
                                    <div class="list-group map-search-results shadow-sm d-none" id="fSchoolResults"></div>
                                </div>
                            </section>

                            <section class="mf-sec">
                                <h6 class="mf-cap"><i class="bi bi-calendar3"></i>Period</h6>
                                <div class="mf-two">
                                    {{-- 04-12-2026 (later, user request): no period by default (All time); Custom dates shows From / To --}}
                                    <div class="mf-field" title="Year (Custom dates = choose From / To)"><i class="bi bi-calendar3"></i><label class="visually-hidden" for="fYear">Year</label>
                                        <select id="fYear" class="form-select"><option value="all" selected>All time</option>
                                            @for ($y = now()->year; $y >= 2024; $y--)<option value="{{ $y }}">{{ $y }}</option>@endfor
                                            <option value="">Custom dates</option>
                                        </select></div>
                                    <div class="mf-field" title="Month"><i class="bi bi-calendar-month"></i><label class="visually-hidden" for="fMonth">Month</label>
                                        <select id="fMonth" class="form-select" disabled><option value="" selected>All months</option>
                                            @foreach (range(1, 12) as $m)<option value="{{ $m }}">{{ \Illuminate\Support\Carbon::create(2000, $m, 1)->format('F') }}</option>@endforeach
                                        </select></div>
                                </div>
                                <div class="mf-two mf-dates" id="mfDates" hidden>
                                    <div><label class="mf-mini" for="fFrom">From</label><input type="date" id="fFrom" class="form-control" value=""></div>
                                    <div><label class="mf-mini" for="fTo">To</label><input type="date" id="fTo" class="form-control" value=""></div>
                                </div>
                            </section>

                            <section class="mf-sec">
                                <h6 class="mf-cap"><i class="bi bi-clipboard-check"></i>Inspection</h6>
                                <div class="mf-field" title="Officer"><i class="bi bi-person-badge"></i><label class="visually-hidden" for="fOfficer">Officer</label>
                                    <select id="fOfficer" class="form-select"><option value="">All officers</option>
                                        {{-- 04-12-2026 (later): grouped by level --}}
                                        @php($lvlOrder = ['State Level', 'District Level', 'Block Level', 'Cluster Level'])
                                        @foreach (collect($officers)->groupBy('level')->sortBy(fn ($g, $lvl) => array_search($lvl, $lvlOrder, true) === false ? 9 : array_search($lvl, $lvlOrder, true)) as $lvl => $group)
                                            <optgroup label="{{ $lvl }}">@foreach ($group as $o)<option value="{{ $o['id'] }}">{{ $o['name'] }} · {{ $o['area'] }}</option>@endforeach</optgroup>
                                        @endforeach
                                    </select></div>
                                <div class="mf-seg mf-seg-3" id="fStatus" role="group" aria-label="Inspection status">
                                    <input type="radio" class="btn-check" name="mfStatus" id="fStatusAll" value="" checked><label for="fStatusAll">All</label>
                                    <input type="radio" class="btn-check" name="mfStatus" id="fStatusDone" value="inspected"><label for="fStatusDone">Inspected</label>
                                    <input type="radio" class="btn-check" name="mfStatus" id="fStatusPending" value="pending"><label for="fStatusPending" title="Pending (not inspected) in the period">Pending</label>
                                </div>
                                <div class="form-check form-switch mf-switch">
                                    <input class="form-check-input" type="checkbox" role="switch" id="fNoNet">
                                    <label class="form-check-label" for="fNoNet"><i class="bi bi-wifi-off text-danger"></i>No internet schools only</label>
                                </div>
                            </section>

                            {{-- V6 Module 9 / 28-11-2026: colour the school pins by status, rating (when shown) or internet --}}
                            <section class="mf-sec">
                                <h6 class="mf-cap"><i class="bi bi-palette"></i>Colour schools by</h6>
                                <div class="mf-seg mf-seg-3 map-colour-switch" role="group" aria-label="Colour schools by">
                                    <input type="radio" class="btn-check" name="colourBy" id="colourStatus" value="status" @checked($colour === 'status')>
                                    <label for="colourStatus">Status</label>
                                    @if ($showRating)
                                    <input type="radio" class="btn-check" name="colourBy" id="colourRating" value="rating" @checked($colour === 'rating')>
                                    <label for="colourRating">Rating</label>
                                    @endif
                                    <input type="radio" class="btn-check" name="colourBy" id="colourNet" value="net" @checked($colour === 'net')>
                                    <label for="colourNet" title="Internet connectivity at the schools"><i class="bi bi-wifi"></i>Internet</label>
                                </div>
                            </section>
                        </div>
                    </form>
                </div>
            </div>
        </div>

        <div class="col-lg-9 map-main">
            <div class="card map-card map-card-full" id="mapCard">{{-- the dashboard's Map view button links to /map#mapCard --}}
                <div class="card-body">
                    <div class="map-toolbar">
                        <nav aria-label="Map level" class="flex-grow-1 min-w-0"><ol class="breadcrumb mb-0 map-crumbs" id="mapCrumbs"></ol></nav>
                        <span class="map-nogps" id="mapNoGps" hidden></span>{{-- 04-12-2026: No Lat/Long count (map.js showNoGps) --}}
                        <button type="button" class="btn btn-sm btn-soft-primary d-lg-none map-filters-btn" data-bs-toggle="offcanvas" data-bs-target="#mapFilters" aria-controls="mapFilters" aria-label="Filters"><i class="bi bi-funnel"></i><span>Filters</span></button>
                        <button type="button" class="btn btn-sm btn-soft-primary btn-icon-sm d-none d-lg-inline-flex" data-map-filters aria-controls="mapFilters" aria-pressed="true" title="Hide the filter panel"><i class="bi bi-layout-sidebar-inset"></i><span class="visually-hidden">Hide filters</span></button>
                        <button type="button" class="btn btn-sm btn-light btn-icon-sm" data-map-full aria-pressed="false" title="Show the map on the full screen"><i class="bi bi-arrows-fullscreen"></i><span class="visually-hidden">Full screen</span></button>
                    </div>
                    {{-- 26-11-2026: what is selected (area, school, officer, period, colour), each with × to clear --}}
                    <div class="map-chips" id="mapChips" aria-live="polite" aria-label="Selected filters"></div>
                    <div class="map-stage">
                        <div id="map" class="si-map" role="region" tabindex="-1" aria-label="Inspection coverage map"
                             data-config='@json($config)' data-start='@json($start)'></div>
                        {{-- Modification V8 item 2: colour key with the live counts of the current level (04-12-2026: floating on the map) --}}
                        <div class="map-keybar map-float-key" aria-label="Map colour key">
                            <span class="key key-cov" title="Coverage: inspected schools of all schools in view"><i class="bi bi-pie-chart-fill"></i><b data-key="coverage">—</b></span>
                            <div class="map-keybar-items {{ $colour === 'status' ? '' : 'd-none' }}" data-legend="status">
                                <span class="key st-inspected" title="Inspected"><span class="dot st-inspected"></span>Inspected <b data-key="inspected">—</b></span>
                                <span class="key st-in_progress" title="In progress"><span class="dot st-in_progress"></span>In progress <b data-key="in_progress">—</b></span>
                                <span class="key st-pending" title="Not inspected"><span class="dot st-pending"></span>Pending <b data-key="pending">—</b></span>
                            </div>
                            <div class="map-keybar-items {{ $colour === 'rating' ? '' : 'd-none' }}" data-legend="rating">
                                @foreach ($bands as $b)<span class="key"><span class="dot rt-{{ $b['color'] }}"></span>{{ $b['label'] }}</span>@endforeach
                                <span class="key"><span class="dot rt-none"></span>Not rated</span>
                            </div>
                            {{-- 28-11-2026: internet connectivity, with the live counts of the current level --}}
                            <div class="map-keybar-items {{ $colour === 'net' ? '' : 'd-none' }}" data-legend="net">
                                <span class="key"><span class="dot net-no"></span>No internet <b data-key="net_no">—</b></span>
                                <span class="key"><span class="dot net-ok"></span>OK <b data-key="net_ok">—</b></span>
                                <span class="key"><span class="dot net-none"></span>Not surveyed <b data-key="net_unknown">—</b></span>
                            </div>
                            {{-- 04-12-2026 (later, user request): District HQ / Block office icons on top of the map; a click shows / hides them (synced with fOffices); hidden by default --}}
                            <button type="button" class="key key-offices is-off d-none" data-office-key aria-pressed="false" title="Show / hide the District HQ and Block offices">
                                <span class="office-dot office-district"><i class="bi bi-bank2"></i></span>District HQ
                                <span class="office-dot office-block ms-1"><i class="bi bi-house-door-fill"></i></span>Block office</button>
                            <span class="key key-period" id="mapKeyPeriod"></span>
                        </div>
                        <details class="map-legend-box map-float-legend" id="mapLegend">
                            <summary><i class="bi bi-info-circle"></i>Legend</summary>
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
                                </div>
                                {{-- 04-12-2026: heat map scale (shown while the heat map is on) --}}
                                <div class="d-none" data-heat-legend>
                                    <div class="mf-legend-cap">Heat map</div>
                                    <div class="heat-scale"></div>
                                    <div class="d-flex justify-content-between text-xs text-muted"><span>Fewer schools</span><span>More</span></div>
                                </div>
                                {{-- 23-11-2026: District / Block offices (Location Master office location), with distances in the school popups.
                                     V14: shown only when the view has an office with a location; an office without one is never displayed. --}}
                                <div class="d-none" data-office-panel>
                                    <div class="d-flex align-items-center justify-content-between gap-2">
                                        <span class="mf-legend-cap">Offices</span>
                                        <div class="form-check form-switch m-0"><input class="form-check-input" type="checkbox" role="switch" id="fOffices">
                                            <label class="form-check-label text-xs" for="fOffices">Show</label></div>
                                    </div>
                                    <div><span class="office-dot office-district"><i class="bi bi-bank2"></i></span>District HQ office</div>
                                    <div><span class="office-dot office-block"><i class="bi bi-house-door-fill"></i></span>Block office</div>
                                    <div class="text-xs text-muted" id="officeNote"></div>
                                </div>
                                <div class="mf-legend-cap">Area coverage</div>
                                <div><span class="dot cov-high"></span>75 % or more</div>
                                <div><span class="dot cov-mid"></span>40 – 74 %</div>
                                <div><span class="dot cov-low"></span>Below 40 %</div>
                            </div>
                        </details>
                        {{-- 04-12-2026 (later, user request): Layers button on the map (base maps incl. Google, Heat map, Assam layer) --}}
                        <div class="map-layers" id="mapLayers">
                            <button type="button" class="map-layers-fab" id="mapLayersBtn" aria-expanded="false" aria-controls="mapLayersPop" title="Map layers">
                                <span class="ml-thumb" data-layer-thumb></span><span class="mlf-name"><i class="bi bi-stack"></i>Layers</span></button>
                            <div class="map-layers-pop" id="mapLayersPop" hidden>
                                <div class="mlp-head"><span><i class="bi bi-stack"></i>Map layers</span>
                                    <button type="button" class="btn-close" data-layers-close aria-label="Close"></button></div>
                                <div class="map-layer-pick" role="group" aria-label="Base map">
                                    @foreach ($layers as $key => $l)
                                        <button type="button" class="map-layer-btn ml-{{ $key }}" data-map-layer="{{ $key }}" aria-pressed="false"><span class="ml-thumb"></span><span class="ml-name">{{ $l['label'] }}</span></button>
                                    @endforeach
                                </div>
                                <div class="mlp-overlays">
                                    <div class="form-check form-switch mf-switch">
                                        <input class="form-check-input" type="checkbox" role="switch" id="fHeat">
                                        <label class="form-check-label" for="fHeat"><i class="bi bi-fire text-warning"></i>Heat map of schools</label>
                                    </div>
                                    <div class="form-check form-switch mf-switch">
                                        <input class="form-check-input" type="checkbox" role="switch" id="fAssam" checked>
                                        <label class="form-check-label" for="fAssam"><i class="bi bi-map text-primary"></i>Assam districts layer</label>
                                    </div>
                                    @if ($googleRoads)
                                    {{-- 04-12-2026 (later): Google roads and place names over any base map (e.g. the Esri satellite) --}}
                                    <div class="form-check form-switch mf-switch">
                                        <input class="form-check-input" type="checkbox" role="switch" id="fGRoads">
                                        <label class="form-check-label" for="fGRoads"><i class="bi bi-signpost-split text-success"></i>Roads &amp; place names (Google)</label>
                                    </div>
                                    @endif
                                </div>
                            </div>
                        </div>
                        <div class="map-loading d-none" id="mapLoading"><span class="spinner-border spinner-border-sm"></span> Loading…</div>
                    </div>
                </div>
            </div>

            {{-- District-, block-, cluster-, LAC- or school-wise table of the current level (below the map; hidden in Full screen) --}}
            <div class="card mt-2 mt-lg-3 map-list">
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
