<x-layouts.app title="Find School">
    <x-page-tabs group="schools" />
    {{-- 04-12-2026: every section (search, map, results) uses the full width and grows with the screen; the results add columns --}}
    <div class="find-page">
        <form method="GET" class="find-hero" id="find-form" role="search" data-live-url="{{ route('schools.index') }}">
            <div class="find-hero-top">
                <span class="find-hero-icon"><i class="bi bi-building-check"></i></span>
                <div class="min-w-0">
                    <h2 class="find-hero-title">Find a school</h2>
                    <p class="find-hero-sub">Search by school name or UDISE Code. Results update as you type. @can('own_lists')<a href="{{ route('schools.mine') }}" class="find-hero-link">See all my schools <i class="bi bi-arrow-right"></i></a>@endcan</p>
                </div>
                {{-- 04-12-2026 (user request): the area's Total schools (and blank Lat / Long) on top, in the free space beside the title; filled by near-schools.js --}}
                <div id="nearCounts" class="near-counts" aria-live="polite" hidden></div>
            </div>
            <div class="find-box">
                <label class="visually-hidden" for="q">School name or UDISE Code</label>
                <div class="find-input">
                    <i class="bi bi-search"></i>
                    <input id="q" name="q" value="{{ $q }}" type="search" class="form-control" placeholder="School name or 11-digit UDISE Code"
                           autocomplete="off" inputmode="search" maxlength="100" aria-describedby="find-tips">
                    <span class="find-actions">
                        <span class="spinner-border find-spin d-none" id="find-spin" role="status" aria-label="Searching"></span>
                        <button type="button" class="find-clear {{ $q === '' ? 'd-none' : '' }}" id="find-clear" aria-label="Clear search"><i class="bi bi-x-lg"></i></button>
                        <button class="btn btn-primary find-go"><span class="d-none d-sm-inline">Search</span><i class="bi bi-arrow-right d-sm-none"></i></button>
                    </span>
                </div>
                <div class="find-tips" id="find-tips">
                    <span><i class="bi bi-check2-circle"></i>Type 2+ letters of the name</span>
                    <span><i class="bi bi-check2-circle"></i>Or the first digits of the UDISE Code</span>
                    <span><i class="bi bi-check2-circle"></i>Full 11-digit code + Enter opens the school</span>
                </div>
            </div>
        </form>

        {{-- 01-12-2026: schools around the officer's current position (resources/js/near-schools.js)
         04-12-2026: full width on every screen (like Map View) --}}
        <section class="near-card" aria-labelledby="near-title">
            <div class="near-head">
                <div class="min-w-0">
                    <h2 class="near-title" id="near-title"><i class="bi bi-geo-alt-fill"></i>Schools near you</h2>
                    <p class="near-status" id="nearStatus" aria-live="polite">Finding your location…</p>
                </div>
                <button type="button" class="btn btn-outline-primary near-locate" id="nearLocate"><i class="bi bi-crosshair"></i><span>My location</span></button>
            </div>
            {{-- 05-12-2026 (user request "all map layers like Map View"): the Layers button (base maps, Google roads) --}}
            <div class="map-layers-host">
                <div id="nearMap" class="si-map near-map" data-config='@json($nearConfig)' role="region" aria-label="Map of the schools near you"></div>
                @include('partials.map-layers', ['layers' => $nearConfig['layers'], 'googleRoads' => (bool) $nearConfig['googleRoads']])
            </div>
            <div class="near-legend" aria-hidden="true">
                {{-- 05-12-2026 (user request): Inspection day (Today's Schools) and Inspected this week have their own colours --}}
                <span><i class="dot st-today"></i>Inspection day (Today's Schools)</span>
                <span><i class="dot st-pending"></i>Not inspected</span>
                <span><i class="dot st-week"></i>Inspected this week</span>
                <span><i class="dot st-inspected"></i>Inspected before this week</span>
                <span><i class="dot st-in_progress"></i>Your inspection today</span>
                <span><i class="dot st-available"></i>Taken by another officer</span>
                @if ($nearConfig['gate'])<span><i class="dot is-outside"></i>Faded: outside the verification radius</span>@endif {{-- 05-12-2026: not while the near-school rule is Off --}}
                <span><i class="near-me-pin" aria-hidden="true"></i>You</span>
                {{-- 04-12-2026 (later, user request): the keys match the map: the district line is orange on a white casing
                     with a soft glow (drawDistrictOutline), the state line blue --}}
                @if ($nearConfig['outline'])<span><i class="near-bound-key"></i>Your district boundary</span>
                @elseif ($nearConfig['stateOutline'])<span><i class="near-bound-key is-state"></i>State boundary</span>@endif
            </div>
        </section>

        <div id="find-results" aria-live="polite">
            @include('schools._results')
        </div>
    </div>

    @vite(['resources/js/near-schools.js'])

    @push('scripts')
    <script>
        (function () {
            const form = document.getElementById('find-form');
            const input = document.getElementById('q');
            const out = document.getElementById('find-results');
            const spin = document.getElementById('find-spin');
            const clear = document.getElementById('find-clear');
            let timer, ctrl, last = null, near = null;

            const params = () => {
                const p = new URLSearchParams(new FormData(form));
                for (const [k, v] of [...p.entries()]) if (!v) p.delete(k);
                return p;
            };
            // 03-12-2026: with the position known (near-schools.js), the list is nearest first; the address bar keeps only q
            const withNear = (p) => {
                const n = new URLSearchParams(p);
                if (near) { n.set('lat', near.lat); n.set('lng', near.lng); }
                return n.toString();
            };
            const skeleton = () => { out.innerHTML = '<div class="school-list">' + '<div class="find-skeleton"></div>'.repeat(4) + '</div>'; };

            async function search() {
                const p = params();
                const q = (p.get('q') || '').trim();
                // wait for 2 letters (or 3 digits)
                if (q && q.length < (/^\d+$/.test(q) ? 3 : 2)) return;
                const qs = p.toString();
                const fetchQs = withNear(p);
                if (fetchQs === last) return;
                last = fetchQs;
                document.dispatchEvent(new CustomEvent('find:search', { detail: { q } })); // 01-12-2026: the map follows the search (it ignores an unchanged q)
                ctrl?.abort();
                ctrl = new AbortController();
                spin.classList.remove('d-none');
                const slow = setTimeout(skeleton, 250);
                try {
                    const r = await fetch(form.dataset.liveUrl + (fetchQs ? '?' + fetchQs : ''), {
                        headers: { 'X-Requested-With': 'XMLHttpRequest', Accept: 'application/json' }, signal: ctrl.signal, credentials: 'same-origin',
                    });
                    if (r.status === 401 || r.status === 419) { location.reload(); return; }
                    if (!r.ok) throw new Error(r.status);
                    const d = await r.json();
                    out.innerHTML = d.html;
                    history.replaceState(null, '', form.dataset.liveUrl + (qs ? '?' + qs : ''));
                } catch (e) {
                    if (e.name !== 'AbortError') { last = null; window.toast('Search failed. Please check your connection and try again.', 'danger'); }
                } finally {
                    clearTimeout(slow);
                    spin.classList.add('d-none');
                }
            }

            input.addEventListener('input', () => {
                clear.classList.toggle('d-none', !input.value);
                clearTimeout(timer);
                timer = setTimeout(search, 300);
            });
            clear.addEventListener('click', () => { input.value = ''; clear.classList.add('d-none'); input.focus(); search(); });
            // 03-12-2026: position known or moved > 1 km (near-schools.js): reload the list nearest first
            // a page opened from a nearest-first page link already carries lat / lng: keep that page until the officer moves
            const u = new URLSearchParams(location.search);
            if (u.get('lat') && u.get('lng')) near = { lat: u.get('lat'), lng: u.get('lng') };
            last = withNear(params());
            document.addEventListener('find:near', (e) => {
                const { lat, lng } = e.detail;
                if (near && Math.abs(near.lat - lat) < 0.002 && Math.abs(near.lng - lng) < 0.002) return; // about 200 m: GPS jitter
                near = { lat, lng };
                search();
            });
            // Enter = normal search (an exact 11-digit UDISE Code opens the school directly)
            form.addEventListener('submit', () => { ctrl?.abort(); });
        })();
    </script>
    @endpush
</x-layouts.app>
