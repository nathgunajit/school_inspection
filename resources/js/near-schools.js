/*
 * 01-12-2026: Find School ("+ New inspection") map. Gets the officer's position (person icon), then shows the
 * nearest schools of their jurisdiction (schools.nearby, SchoolController::nearby) with the distance: tooltip on
 * hover, popup on click / tap with Open & inspect and Directions. Each school says whether the officer is inside its
 * visit verification radius (Coverage settings). Without a position no school is shown: the reason is (location
 * blocked, HTTPS, GPS off, no internet, server error). The map follows the Find School search (`find:search`).
 * Never import from './app'.
 */
import L from './leaflet-global';
import 'leaflet/dist/leaflet.css';
import 'leaflet.markercluster';
import 'leaflet.markercluster/dist/MarkerCluster.css';
import { createMap, schoolIcon, esc, createDirections, haversineKm, fmtKm, directionsUrl } from './map-common';

const el = document.getElementById('nearMap');
if (el) {
    const cfg = JSON.parse(el.dataset.config);
    const map = createMap(el, cfg);
    const directions = createDirections(map, { ...cfg, meIcon: 'person' });
    const status = document.getElementById('nearStatus');
    const touch = window.matchMedia('(hover: none)').matches;
    // 01-12-2026: the same pins and groups as the Map View (map.js): 24 px status pins; grouped schools = a school
    // badge with the count, coloured by the main status
    const PIN = 24; const GROUP = 30;
    const clusterIcon = (children, count) => {
        const n = {};
        children.forEach((m) => { const k = m.options.siStatus || 'pending'; n[k] = (n[k] || 0) + 1; });
        const cls = `st-${Object.keys(n).sort((a, b) => n[b] - n[a])[0] || 'pending'}`;
        return L.divIcon({ className: '', iconSize: [GROUP, GROUP], iconAnchor: [GROUP / 2, GROUP / 2],
            html: `<span class="si-cluster si-cluster-std ${cls}" title="${count} schools"><i class="bi bi-building"></i><b>${count.toLocaleString('en-IN')}</b></span>` });
    };
    const layer = L.markerClusterGroup({
        showCoverageOnHover: false, maxClusterRadius: 45, disableClusteringAtZoom: 16, chunkedLoading: true,
        iconCreateFunction: (c) => clusterIcon(c.getAllChildMarkers(), c.getChildCount()),
    }).addTo(map);
    let fetchedAt = null; // position of the last load
    let markers = [];
    let ctrl = null;
    let query = '';
    let waitTimer = null;

    const say = (html, tone = '') => {
        status.innerHTML = html;
        status.className = `near-status${tone ? ` is-${tone}` : ''}`;
    };
    const fail = (text) => {
        layer.clearLayers();
        markers = [];
        say(`<i class="bi bi-exclamation-triangle-fill"></i> ${esc(text)}`, 'error');
    };
    const fmtM = (m) => (m >= 1000 ? `${+(m / 1000).toFixed(1)} km` : `${m} m`);
    const km = (s) => {
        const p = directions.position;
        return p ? haversineKm(p, [s.lat, s.lng]) : s.km;
    };
    const inside = (s) => km(s) * 1000 <= s.radius_m;
    const tooltipHtml = (s) => `<b>${esc(s.name)}</b><span class="near-tip-dist">${esc(fmtKm(km(s)))} away</span>`
        + (inside(s) ? `<span class="near-tip-in">Within the ${esc(fmtM(s.radius_m))} radius</span>` : `<span class="near-tip-out">Outside the ${esc(fmtM(s.radius_m))} radius</span>`);
    const popupHtml = (s) => `<div class="near-pop">
        <div class="near-pop-name">${esc(s.name)}</div>
        <div class="near-pop-meta"><span class="udise">${esc(s.udise)}</span>${s.area ? ` · ${esc(s.area)}` : ''}</div>
        <div class="near-pop-dist"><i class="bi bi-geo-alt"></i> ${esc(fmtKm(km(s)))} away</div>
        ${inside(s)
        ? `<div class="near-pop-note is-in"><i class="bi bi-check-circle-fill"></i> You are within the ${esc(fmtM(s.radius_m))} radius of this school.</div>`
        : `<div class="near-pop-note is-out"><i class="bi bi-exclamation-circle-fill"></i> You are outside the ${esc(fmtM(s.radius_m))} radius of this school (${esc(fmtKm(km(s)))} away).</div>`}
        <div class="near-pop-tags">${s.tags.map((t) => `<span class="school-tag">${esc(t)}</span>`).join('')}</div>
        <div class="near-pop-actions">
            <a class="btn btn-primary" href="${esc(s.url)}"><i class="bi bi-clipboard-check"></i>${s.blocked ? 'Open school' : 'Open &amp; inspect'}</a>
            <a class="btn btn-outline-secondary" href="${esc(directionsUrl([s.lat, s.lng], directions.position))}" target="_blank" rel="noopener"><i class="bi bi-sign-turn-right"></i>Directions</a>
        </div>
    </div>`;
    const icon = (s) => {
        const i = schoolIcon(s.status, '', PIN);
        if (!inside(s)) i.options.html = i.options.html.replace('class="si-pin', 'class="si-pin is-outside');
        return i;
    };

    function draw(list) {
        layer.clearLayers();
        markers = list.map((s) => {
            const m = L.marker([s.lat, s.lng], { icon: icon(s), title: s.name, keyboard: true, riseOnHover: true, siStatus: s.status });
            if (!touch) m.bindTooltip(() => tooltipHtml(s), { direction: 'top', offset: [0, -(PIN + 2)], className: 'si-area-label near-tip' });
            m.bindPopup(() => popupHtml(s), { maxWidth: 300, minWidth: 220, className: 'near-popup', autoPanPadding: [16, 16] });
            return { m, s };
        });
        layer.addLayers(markers.map(({ m }) => m));
    }

    /** Me + the closest pins (a search: every match). */
    function frame() {
        const p = directions.position;
        if (!p) return;
        const pts = [p, ...(query ? markers : markers.slice(0, 12)).map(({ s }) => [s.lat, s.lng])];
        if (pts.length === 1) { map.setView(p, 15); return; }
        map.fitBounds(L.latLngBounds(pts), { padding: [36, 36], maxZoom: 16 });
    }

    function summary(d) {
        const n = (x, one, many) => `${x} ${x === 1 ? one : many}`;
        const r = fmtM(d.radius_m);
        const hint = touch ? 'Tap a school for details.' : 'Point at a school to see the distance.';
        if (d.q) {
            if (!d.total) return [`No school of your area matches “${esc(d.q)}”.`, 'muted'];
            return [`${n(d.total, 'school matches', 'schools match')} “${esc(d.q)}”, nearest ${fmtKm(d.nearest_km)} away.`, ''];
        }
        if (!d.total) return ['No school of your area has a map location yet. Search by name or UDISE Code below.', 'muted'];
        if (d.within) return [`<b>${n(d.within, 'school', 'schools')}</b> within the ${r} radius · nearest ${fmtKm(d.nearest_km)}. ${hint}`, 'ok'];
        return [`You are outside the ${r} radius of every school. Nearest school: <b>${fmtKm(d.nearest_km)}</b> away. ${hint}`, 'warn'];
    }

    async function load() {
        const pos = directions.position;
        if (!pos) return; // no school without a position
        ctrl?.abort();
        ctrl = new AbortController();
        fetchedAt = pos;
        say('Looking for schools near you…');
        try {
            const q = new URLSearchParams({ lat: pos[0].toFixed(6), lng: pos[1].toFixed(6) });
            if (query) q.set('q', query);
            const r = await fetch(`${cfg.nearby}?${q}`, { headers: { Accept: 'application/json', 'X-Requested-With': 'XMLHttpRequest' }, credentials: 'same-origin', signal: ctrl.signal });
            if (r.status === 401 || r.status === 419) { location.reload(); return; }
            if (r.status === 429) throw Object.assign(new Error('busy'), { busy: true });
            if (!r.ok) throw new Error(String(r.status));
            const d = await r.json();
            draw(d.schools);
            frame();
            say(...summary(d));
        } catch (e) {
            if (e.name === 'AbortError') return;
            fetchedAt = null;
            if (!navigator.onLine || e instanceof TypeError) fail('No internet connection. The schools could not be loaded. Check the connection and press My location.');
            else if (e.busy) fail('Too many requests. Wait a minute, then press My location.');
            else fail('The schools could not be loaded (server error). Please try again with My location.');
        }
    }

    directions.onChange((pos) => {
        clearTimeout(waitTimer);
        // load when the position first arrives or after moving more than 1 km; open boxes follow the new distance
        if (!fetchedAt || haversineKm(fetchedAt, pos) > 1) { load(); return; }
        markers.forEach(({ m, s }) => {
            m.setIcon(icon(s));
            if (m.isTooltipOpen()) m.setTooltipContent(tooltipHtml(s));
            if (m.isPopupOpen()) m.setPopupContent(popupHtml(s));
        });
    });
    // blocked, HTTPS, GPS off / timeout: no school is shown, the reason is
    directions.onError(({ message }) => { clearTimeout(waitTimer); fail(`${message} Schools are shown once your location is known.`); });

    const locate = () => {
        if (directions.position) {
            if (!fetchedAt) load(); else frame();
            return;
        }
        say('Finding your location…');
        directions.start({ centre: true });
        clearTimeout(waitTimer);
        waitTimer = setTimeout(() => {
            if (!directions.position) fail('Your location could not be found. Turn on GPS / location services and allow location for this site, then press My location.');
        }, 20000);
    };

    // the Find School search (schools/index.blade.php) tells the map what is being searched
    document.addEventListener('find:search', (e) => {
        const q = String(e.detail?.q || '').trim();
        if (q === query) return;
        query = q;
        load();
    });
    window.addEventListener('offline', () => { if (!directions.position) fail('No internet connection. Check the connection, then press My location.'); });

    document.getElementById('nearLocate')?.addEventListener('click', locate);
    query = (document.getElementById('q')?.value || '').trim();
    locate();
}
