<x-layouts.app :title="$school->name" :back="route('schools.index')">
    <div class="row g-4">
        <div class="col-lg-7">
            <div class="card card-elevated overflow-hidden">
                <div class="bg-grad text-white p-4">
                    <div class="d-flex align-items-start gap-3">
                        <span class="d-grid rounded-4 bg-white bg-opacity-25" style="width:52px;height:52px;place-items:center"><i class="bi bi-building fs-4"></i></span>
                        <div class="min-w-0 flex-grow-1">
                            <h2 class="h4 text-white mb-1">{{ $school->name }}</h2>
                            <div class="font-monospace text-white-50">UDISE {{ $school->udise_code }}</div>
                        </div>
                        {{-- V6 Module 9: the school's current rating, with the change since the rating before it --}}
                        @if (config('inspection.rating.display') && ($current = $school->latestRating())) {{-- V9: hidden unless RATING_DISPLAY=true --}}
                            @php
                                $previous = $history->first(fn ($h) => $h->id !== $school->latestRatedInspection->id && $h->rating?->score_percent !== null
                                    && $h->inspection_date->lte($school->latestRatedInspection->inspection_date));
                                $change = $previous ? round($current->score_percent - $previous->rating->score_percent, 1) : null;
                            @endphp
                            <div class="school-rating-box text-end flex-shrink-0">
                                <div class="text-white-50 text-xs">Rating</div>
                                <div class="school-rating-score">{{ rtrim(rtrim(number_format($current->score_percent, 1), '0'), '.') }}%</div>
                                <span class="school-rating-band"><span class="rating-swatch rating-{{ $current->color }}"></span>{{ $current->band }}</span>
                                <div class="text-white-50 text-xs mt-1">
                                    {{ $school->latestRatedInspection->inspection_date->format('d M Y') }}
                                    @if ($change !== null)
                                        · <span class="text-white" title="Change since the rating of {{ $previous->inspection_date->format('d M Y') }}"><i class="bi {{ $change >= 0 ? 'bi-arrow-up' : 'bi-arrow-down' }}"></i>{{ rtrim(rtrim(number_format(abs($change), 1), '0'), '.') }} pts</span>
                                    @endif
                                </div>
                            </div>
                        @endif
                    </div>
                </div>
                <div class="card-body">
                    <dl class="kv mb-0">
                        <dt>District</dt><dd>{{ $school->district?->label }}</dd>
                        <dt>Block</dt><dd>{{ $school->block?->label }}</dd>
                        <dt>Cluster</dt><dd>{{ $school->cluster?->label }}</dd>
                        <dt>Category</dt><dd>{{ $school->category?->label ?? '—' }}</dd>
                        {{-- 04-12-2026 (user request): Management, School type, Rural / Urban and Lok Sabha (PC) are not shown --}}
                        @if ($school->streams_label)<dt>HS streams</dt><dd>{{ $school->streams_label }}</dd>@endif
                        @if ($school->ac)<dt>Assembly (AC)</dt><dd>{{ $school->ac->label }}</dd>@endif
                        <dt>Address</dt><dd>{{ $school->address ?: '—' }}@if ($school->pincode) <span class="text-secondary">· PIN {{ $school->pincode }}</span>@endif</dd>
                        <dt>Coordinates</dt><dd>{{ $school->hasCoordinates() ? number_format($school->latitude, 5).', '.number_format($school->longitude, 5) : 'Not available' }}
                            @if ($school->location_source === 'captured')<span class="badge-soft badge-soft-info ms-1" title="Saved from the CRCC's GPS when the inspection started">Captured by CRCC · {{ $school->location_captured_at?->format('d-m-Y') }}</span>@endif</dd>
                        {{-- 28-11-2026: internet connectivity recorded against the school (latest NET_01 answer, ConnectivitySurvey) --}}
                        <dt>Internet</dt><dd>
                            @if (($net['state'] ?? null) === 'no')
                                <span class="net-pill net-no"><i class="bi bi-wifi-off"></i>No internet</span>
                                <span class="text-sm text-secondary">reported {{ $net['reports'] }}× · last {{ \Illuminate\Support\Carbon::parse($net['last_date'])->format('d M Y') }}@if ($net['last_remark']) · “{{ $net['last_remark'] }}”@endif · signed declaration {{ $net['signed_pdf'] ? 'attached' : 'missing' }}</span>
                            @elseif (($net['state'] ?? null) === 'ok')
                                <span class="net-pill net-ok"><i class="bi bi-wifi"></i>Internet available</span>
                                <span class="text-sm text-secondary">checked {{ \Illuminate\Support\Carbon::parse($net['last_checked'])->format('d M Y') }}@if ($net['reports']) · no internet reported {{ $net['reports'] }}× before @endif</span>
                            @else
                                <span class="net-pill net-none"><i class="bi bi-question-lg"></i>Not surveyed</span>
                            @endif
                            @can('view_reports')<a href="{{ route('map.index', ['colour' => 'net']) }}#mapCard" class="text-sm ms-1">Map</a>@endcan
                        </dd>
                        <dt>Status</dt><dd><span class="badge-soft badge-soft-{{ $school->isActive() ? 'success' : 'secondary' }}">{{ ucfirst($school->status) }}</span></dd>
                    </dl>
                </div>
            </div>

            {{-- V6 Module 8: where the school is, how far it is from me, and the road route --}}
            @if ($mapConfig)
                <div class="card mt-4">
                    <div class="card-header d-flex align-items-center justify-content-between">
                        <span><i class="bi bi-signpost-split me-2 text-primary"></i>Location &amp; route</span>
                        <button type="button" class="btn btn-sm btn-soft-primary" data-locate-me><i class="bi bi-crosshair"></i>My location</button>
                    </div>
                    {{-- 05-12-2026 (user request): the Map View's Layers button on the school map --}}
                    <div class="map-layers-host">
                        <div id="schoolMap" class="si-map school-map" data-config='@json($mapConfig)' role="region" aria-label="Map of {{ $school->name }}"></div>
                        @include('partials.map-layers', ['layers' => $mapConfig['layers'], 'googleRoads' => (bool) $mapConfig['googleRoads']])
                    </div>
                    <div class="card-body pt-2" id="schoolDir"></div>
                </div>
            @endif
        </div>

        <div class="col-lg-5">
            <div class="card card-elevated mb-4">
                <div class="card-body p-4">
                    @php $si = $start['inspection'] ?? null; $sType = $start['type'] ?? null; @endphp
                    @if ($sType === \App\Services\InspectionStartGuard::OWN_DRAFT)
                        <div class="d-flex align-items-center gap-2 mb-2"><i class="bi bi-pencil-square text-warning fs-5"></i>
                            <strong>{{ $si->inspection_date->isToday() ? 'You have a draft for today' : 'You have a draft from '.$si->inspection_date->format('d M Y') }}</strong></div>
                        @unless ($si->inspection_date->isToday())<p class="text-secondary text-sm mb-2">Finish this draft before starting a new inspection of this school.</p>@endunless
                        <div class="progress-thin progress mb-3"><div class="progress-bar" style="width: {{ $si->completion_pct }}%"></div></div>
                        <a href="{{ route('inspections.step', [$si, 1]) }}" class="btn btn-primary btn-lg w-100"><i class="bi bi-arrow-right-circle"></i>Continue inspection</a>
                    @elseif ($sType === \App\Services\InspectionStartGuard::OWN_TODAY)
                        <div class="d-flex align-items-center gap-2 mb-3"><i class="bi bi-check-circle-fill text-success fs-5"></i><strong>Inspected by you today</strong></div>
                        <a href="{{ route('inspections.show', $si) }}" class="btn btn-soft-primary w-100"><i class="bi bi-file-earmark-text"></i>View report {{ $si->inspection_no }}</a>
                    @elseif ($sType === \App\Services\InspectionStartGuard::OTHER_DRAFT)
                        <div class="start-block is-draft">
                            <div class="sb-head"><i class="bi bi-hourglass-split"></i><strong>Inspection in progress by another officer</strong></div>
                            <div class="sb-officer"><span class="avatar">{{ $si->officer?->initials() }}</span>
                                <div class="min-w-0"><div class="fw-semibold text-truncate">{{ $si->officer?->name }}</div>
                                    <div class="text-xs text-secondary text-truncate">{{ $si->officer?->designation_label ?? $si->officer?->level?->label() }}</div></div></div>
                            <div class="sb-meta"><i class="bi bi-calendar3"></i>Draft started {{ $si->started_at->format('d M Y, h:i A') }}</div>
                            <p class="sb-note">You cannot start another inspection of this school while this draft is open.</p>
                        </div>
                    @elseif ($sType === \App\Services\InspectionStartGuard::OTHER_MONTH)
                        <div class="start-block is-done">
                            <div class="sb-head"><i class="bi bi-patch-check-fill"></i><strong>Already inspected {{ \App\Models\InspectionStartSetting::current()->windowLabel() ?? 'this month' }}</strong></div>
                            <div class="sb-officer"><span class="avatar">{{ $si->officer?->initials() }}</span>
                                <div class="min-w-0"><div class="fw-semibold text-truncate">{{ $si->officer?->name }}</div>
                                    <div class="text-xs text-secondary text-truncate">{{ $si->officer?->designation_label ?? $si->officer?->level?->label() }}</div></div></div>
                            <div class="sb-meta"><i class="bi bi-calendar-check"></i>Inspected on {{ $si->inspection_date->format('d M Y') }}@if ($si->inspection_no) · <span class="font-monospace">{{ $si->inspection_no }}</span>@endif</div>
                            <p class="sb-note">It can be inspected again from <strong>{{ \App\Services\InspectionStartGuard::reopensOn()->format('d M Y') }}</strong>.</p>
                            @can('view', $si)<a href="{{ route('inspections.show', $si) }}" class="btn btn-soft-primary w-100"><i class="bi bi-file-earmark-text"></i>View report</a>@endcan
                        </div>
                    @elseif ($sType === \App\Services\InspectionStartGuard::OTHER_LEVEL_TODAY)
                        {{-- 26-11-2026: the State Admin does not allow two levels on the same school on the same day --}}
                        <div class="start-block is-draft">
                            <div class="sb-head"><i class="bi bi-people-fill"></i><strong>Inspected today by an officer of another level</strong></div>
                            <div class="sb-officer"><span class="avatar">{{ $si->officer?->initials() }}</span>
                                <div class="min-w-0"><div class="fw-semibold text-truncate">{{ $si->officer?->name }}</div>
                                    <div class="text-xs text-secondary text-truncate">{{ $si->officer?->designation_label ?? $si->officer?->level?->label() }}</div></div></div>
                            <p class="sb-note">Officers of different levels cannot inspect the same school on the same day. You can inspect it from <strong>{{ today()->addDay()->format('d M Y') }}</strong>.</p>
                        </div>
                    @elseif (! $school->isActive())
                        <div class="alert alert-secondary border-0 mb-0"><i class="bi bi-slash-circle me-1"></i>This school is {{ $school->status === 'inactive' ? 'inactive' : 'closed' }} and cannot be inspected.</div>
                    @else
                        <h3 class="h6 mb-1">Ready to inspect?</h3>
                        <p class="text-secondary text-sm">The date and time are recorded from the server. Your location is captured when you start, so allow location access when asked.</p>
                        {{-- 04-12-2026 (user request): the paper form is offered before the inspection starts --}}
                        <a href="{{ route('schools.blank-form', $school) }}" class="btn btn-outline-secondary w-100 mb-2 paper-form-btn" download data-no-loader>
                            <i class="bi bi-file-earmark-pdf"></i>No internet? Download the paper form (PDF)</a>
                        <form method="POST" action="{{ route('inspections.start', $school) }}" id="start-form" @if ($startGate) data-start-gate='@json($startGate)' @endif>
                            @csrf
                            <input type="hidden" name="lat"><input type="hidden" name="lng"><input type="hidden" name="accuracy">
                            <button class="btn btn-primary btn-lg w-100" id="start-btn"><i class="bi bi-play-circle"></i>Start inspection</button>
                            <div class="text-xs text-secondary text-center mt-2" id="loc-status"><i class="bi bi-geo-alt"></i> Location will be captured on start</div>
                            @if ($startGate)<div class="start-gate" id="start-gate" role="status" aria-live="polite"></div>@endif
                        </form>
                    @endif
                    @if ($school->isActive() && $sType)
                        {{-- Modification V11 item 2: paper form for a school without internet (Start blocked: shown here) --}}
                        <a href="{{ route('schools.blank-form', $school) }}" class="btn btn-light w-100 mt-2" download data-no-loader>
                            <i class="bi bi-file-earmark-arrow-down"></i>No internet? Download the paper form (PDF)</a>
                    @endif
                </div>
            </div>

            <div class="card">
                <div class="card-header"><i class="bi bi-clock-history me-2 text-primary"></i>Inspection history</div>
                <div class="list-card">
                    @forelse ($history as $h)
                        @php $canView = auth()->user()->can('view', $h); @endphp
                        <a @if ($canView) href="{{ route('inspections.show', $h) }}" @endif class="list-item text-decoration-none">
                            <div class="flex-grow-1">
                                <div class="fw-semibold text-sm">{{ $h->inspection_date->format('d M Y') }}</div>
                                <div class="text-xs text-secondary">{{ $h->officer_id === auth()->id() ? 'You' : $h->officer->name }} · {{ $h->inspection_no }}</div>
                            </div>
                            @php $prev = $history->slice($loop->index + 1)->first(fn ($x) => $x->rating?->score_percent !== null); $diff = $h->rating?->score_percent !== null && $prev ? $h->rating->score_percent - $prev->rating->score_percent : null; @endphp
                            @if (config('inspection.rating.display') && $h->rating?->score_percent !== null)
                                <span class="text-end"><x-rating-badge :rating="$h->rating" />
                                    @if ($diff !== null)<span class="d-block text-xs {{ $diff >= 0 ? 'text-success' : 'text-danger' }}" title="Change since the previous rated inspection"><i class="bi {{ $diff >= 0 ? 'bi-arrow-up' : 'bi-arrow-down' }}"></i>{{ rtrim(rtrim(number_format(abs($diff), 1), '0'), '.') }} pts</span>@endif</span>
                            @else
                                <x-status-badge :status="$h->status" />
                            @endif
                        </a>
                    @empty
                        <x-empty-state icon="bi-calendar-x" title="No previous inspections" />
                    @endforelse
                </div>
            </div>
        </div>
    </div>

    @push('scripts')
    @if ($mapConfig) @vite(['resources/js/school-map.js']) @endif
    <script>
        // 01-12-2026: outside the school's verification radius (Coverage settings) Start inspection is greyed out, with
        // the distance; a school without a map location cannot be started here. The server checks again (StartRadius).
        (function () {
            const f = document.getElementById('start-form');
            if (!f || !f.dataset.startGate) return;
            const g = JSON.parse(f.dataset.startGate);
            const btn = document.getElementById('start-btn');
            const box = document.getElementById('start-gate');
            const fmt = (m) => (m >= 1000 ? `${+(m / 1000).toFixed(1)} km` : `${Math.round(m)} m`);
            const lock = (cls, html) => { btn.disabled = true; btn.classList.add('is-gated'); box.className = `start-gate ${cls}`; box.innerHTML = html; };
            const open = (html) => { btn.disabled = false; btn.classList.remove('is-gated'); box.className = 'start-gate is-ok'; box.innerHTML = html; };
            const retry = ' <button type="button" class="btn btn-link btn-sm p-0 align-baseline" data-gate-retry>Try again</button>';
            // 10-12-2026 (round 6): a CRCC at a school without a map location: their GPS becomes its location (server: SchoolLocationCapture)
            if ((g.lat === null || g.lng === null) && g.capture) {
                const cap = () => {
                    lock('is-wait', '<span class="spinner-border spinner-border-sm"></span> Getting your location for this school…');
                    if (!window.isSecureContext || !navigator.geolocation) { lock('is-locked', '<i class="bi bi-lock"></i> Location works only over HTTPS (or on localhost).'); return; }
                    navigator.geolocation.getCurrentPosition((p) => {
                        const acc = Math.round(p.coords.accuracy);
                        if (acc <= g.maxAcc) open(`<i class="bi bi-geo-alt"></i> This school has no location yet: your position (± ${acc} m) will be saved as its location.`);
                        else lock('is-locked', `<i class="bi bi-lock"></i> GPS accuracy is ± ${acc} m; it must be within ${g.maxAcc} m to save the school's location. Move to open sky.${retry}`);
                    }, () => lock('is-locked', `<i class="bi bi-lock"></i> Your location is needed to save this school's location. Allow location and turn on GPS.${retry}`),
                    { enableHighAccuracy: true, timeout: 15000, maximumAge: 15000 });
                };
                box.addEventListener('click', (e) => { if (e.target.closest('[data-gate-retry]')) cap(); });
                cap();
                return;
            }
            if (g.lat === null || g.lng === null) {
                lock('is-locked', '<i class="bi bi-lock"></i> This school has no map location in the School Master, so an inspection cannot be started here. Ask the State Administrator to add its location.');
                return;
            }
            const dist = (lat, lng) => {
                const r = (d) => d * Math.PI / 180;
                const h = Math.sin(r(g.lat - lat) / 2) ** 2 + Math.cos(r(lat)) * Math.cos(r(g.lat)) * Math.sin(r(g.lng - lng) / 2) ** 2;
                return 2 * 6371000 * Math.asin(Math.min(1, Math.sqrt(h)));
            };
            let watch = null;
            function check() {
                lock('is-wait', '<span class="spinner-border spinner-border-sm"></span> Checking your distance from the school…');
                if (!window.isSecureContext || !navigator.geolocation) {
                    lock('is-locked', '<i class="bi bi-lock"></i> Location works only over HTTPS (or on localhost), so your distance cannot be checked.');
                    return;
                }
                if (watch !== null) navigator.geolocation.clearWatch(watch);
                watch = navigator.geolocation.watchPosition((p) => {
                    const d = dist(p.coords.latitude, p.coords.longitude);
                    if (d <= g.radius) open(`<i class="bi bi-check-circle"></i> You are ${fmt(d)} from the school, within the ${fmt(g.radius)} radius.`);
                    else lock('is-locked', `<i class="bi bi-lock"></i> Outside the ${fmt(g.radius)} radius · you are ${fmt(d)} from the school. Go to the school to start the inspection.`);
                }, (err) => {
                    navigator.geolocation.clearWatch(watch); watch = null;
                    const why = err.code === 1 ? 'Location permission is blocked. Allow location for this site.'
                        : err.code === 3 ? 'Getting your location took too long. Turn on GPS or move to open sky.'
                            : 'Your location is not available. Turn on GPS / location services.';
                    lock('is-locked', `<i class="bi bi-lock"></i> ${why} Start inspection needs your location.${retry}`);
                }, { enableHighAccuracy: true, timeout: 15000, maximumAge: 15000 });
            }
            box.addEventListener('click', (e) => { if (e.target.closest('[data-gate-retry]')) check(); });
            check();
        })();
        document.getElementById('start-form')?.addEventListener('submit', function (e) {
            const f = this;
            if (f.dataset.located) return;
            e.preventDefault();
            const btn = document.getElementById('start-btn'), st = document.getElementById('loc-status');
            window.SI_BUSY ? window.SI_BUSY.setBusy(btn, 'Getting location…') : (btn.disabled = true);
            const go = () => { f.dataset.located = 1; const t = btn.querySelector('.btn-busy-text'); if (t) t.textContent = 'Starting inspection…'; f.submit(); };
            if (!navigator.geolocation) { st.textContent = 'Location not supported on this device'; return go(); }
            navigator.geolocation.getCurrentPosition((p) => {
                f.lat.value = p.coords.latitude; f.lng.value = p.coords.longitude; f.accuracy.value = Math.round(p.coords.accuracy);
                go();
            }, () => { st.textContent = 'Location unavailable – starting without it'; go(); }, { enableHighAccuracy: true, timeout: 12000, maximumAge: 30000 });
        });
    </script>
    @endpush
</x-layouts.app>
