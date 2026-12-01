/*
 * 01-12-2026: Find School ("+ New inspection") map. It always shows the schools of the officer's jurisdiction
 * (schools.nearby, SchoolController::nearby): the area's schools at once, then, when the browser gives the position,
 * the nearest ones with the distance (tooltip on hover, popup on click / tap, with Open & inspect and Directions).
 * The Find School search sends `find:search` events and the map follows it. Never import from './app'.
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
    const directions = createDirections(map, cfg);
    const status = document.getElementById('nearStatus');
    const touch = window.matchMedia('(hover: none)').matches;
    const layer = L.markerClusterGroup({
        showCoverageOnHover: false, maxClusterRadius: 40, spiderfyOnMaxZoom: true, disableClusteringAtZoom: 15, chunkedLoading: true,
        iconCreateFunction: (c) => L.divIcon({ html: `<span>${c.getChildCount()}</span>`, className: 'near-cluster', iconSize: [36, 36] }),
    }).addTo(map);
    let fetchedAt = null; // position of the last "near" load
    let markers = [];
    let ctrl = null;
    let query = '';
    let locationState = 'waiting'; // waiting | ok | off

    const say = (text, tone = '') => {
        status.textContent = text;
        status.className = `near-status${tone ? ` is-${tone}` : ''}`;
    };
    const distText = (s) => {
        const p = directions.position;
        return p ? `${fmtKm(haversineKm(p, [s.lat, s.lng]))} away` : '';
    };
    const noDistance = () => (locationState === 'off' ? 'Turn on location to see the distance' : 'Finding your location…');
    const tooltipHtml = (s) => `<b>${esc(s.name)}</b><span class="near-tip-dist">${esc(distText(s) || noDistance())}</span>`;
    const popupHtml = (s) => `<div class="near-pop">
        <div class="near-pop-name">${esc(s.name)}</div>
        <div class="near-pop-meta"><span class="udise">${esc(s.udise)}</span>${s.area ? ` · ${esc(s.area)}` : ''}</div>
        <div class="near-pop-dist${distText(s) ? '' : ' is-off'}"><i class="bi bi-geo-alt"></i> ${esc(distText(s) || noDistance())}</div>
        <div class="near-pop-tags">${s.tags.map((t) => `<span class="school-tag">${esc(t)}</span>`).join('')}</div>
        <div class="near-pop-actions">
            <a class="btn btn-primary" href="${esc(s.url)}"><i class="bi bi-clipboard-check"></i>${s.blocked ? 'Open school' : 'Open &amp; inspect'}</a>
            <a class="btn btn-outline-secondary" href="${esc(directionsUrl([s.lat, s.lng], directions.position))}" target="_blank" rel="noopener"><i class="bi bi-sign-turn-right"></i>Directions</a>
        </div>
    </div>`;

    function draw(list) {
        layer.clearLayers();
        markers = list.map((s) => {
            const m = L.marker([s.lat, s.lng], { icon: schoolIcon(s.status, '', 28), title: s.name, keyboard: true, riseOnHover: true });
            if (!touch) m.bindTooltip(() => tooltipHtml(s), { direction: 'top', offset: [0, -30], className: 'near-tip' });
            m.bindPopup(() => popupHtml(s), { maxWidth: 300, minWidth: 220, className: 'near-popup', autoPanPadding: [16, 16] });
            return { m, s };
        });
        layer.addLayers(markers.map(({ m }) => m));
    }

    /** Near mode: me + the closest pins; area / search: every pin. */
    function frame(near) {
        const p = directions.position;
        const pts = (near ? markers.slice(0, 12) : markers).map(({ s }) => [s.lat, s.lng]);
        if (near && p) pts.unshift(p);
        if (pts.length === 0) { if (p) map.setView(p, 13); return; }
        if (pts.length === 1) { map.setView(pts[0], 15); return; }
        map.fitBounds(L.latLngBounds(pts), { padding: [36, 36], maxZoom: 15 });
    }

    function summary(d) {
        const n = (x, one, many) => `${x} ${x === 1 ? one : many}`;
        const hint = touch ? 'Tap a school for the distance.' : 'Point at a school to see the distance.';
        if (d.q) {
            if (!d.total) return [`No school on the map matches “${d.q}”.`, 'muted'];
            return [`${n(d.total, 'school matches', 'schools match')} “${d.q}”${d.nearest_km !== null ? `, nearest ${fmtKm(d.nearest_km)} away` : ''}.`, ''];
        }
        if (d.mode === 'area') {
            if (!d.total) return ['No school of your area has a map location yet. Search by name or UDISE Code below.', 'muted'];
            return [`Showing ${n(d.total, 'school', 'schools')} of your area. ${locationState === 'off' ? 'Turn on location to see the distance.' : 'Finding your location…'}`, locationState === 'off' ? 'warn' : ''];
        }
        if (!d.total) return ['No school of your area has a map location yet. Search by name or UDISE Code below.', 'muted'];
        if (d.within) return [`${n(d.within, 'school', 'schools')} within ${d.radius_km} km · nearest ${fmtKm(d.nearest_km)}. ${hint}`, ''];
        return [`No school of your area within ${d.radius_km} km. Showing the ${n(d.total, 'nearest school', 'nearest schools')} (nearest ${fmtKm(d.nearest_km)} away).`, 'muted'];
    }

    async function load() {
        const pos = directions.position;
        ctrl?.abort();
        ctrl = new AbortController();
        const q = new URLSearchParams();
        if (pos) { q.set('lat', pos[0].toFixed(6)); q.set('lng', pos[1].toFixed(6)); }
        if (query) q.set('q', query);
        fetchedAt = pos;
        try {
            const r = await fetch(`${cfg.nearby}?${q}`, { headers: { Accept: 'application/json', 'X-Requested-With': 'XMLHttpRequest' }, credentials: 'same-origin', signal: ctrl.signal });
            if (r.status === 401 || r.status === 419) { location.reload(); return; }
            if (!r.ok) throw new Error(String(r.status));
            const d = await r.json();
            draw(d.schools);
            frame(d.mode === 'near' && !d.q);
            say(...summary(d));
        } catch (e) {
            if (e.name === 'AbortError') return;
            fetchedAt = null;
            say('Could not load the schools. Check the connection and press My location.', 'warn');
        }
    }

    directions.onChange((pos) => {
        locationState = 'ok';
        // reload when the position first arrives or after moving more than 1 km; open boxes follow the new distance
        if (!fetchedAt || haversineKm(fetchedAt, pos) > 1) { load(); return; }
        markers.forEach(({ m, s }) => {
            if (m.isTooltipOpen()) m.setTooltipContent(tooltipHtml(s));
            if (m.isPopupOpen()) m.setPopupContent(popupHtml(s));
        });
    });

    function locationOff() {
        if (locationState === 'ok') return;
        locationState = 'off';
        if (!query && !fetchedAt) load(); // refresh the wording of the area view
    }

    const locate = () => {
        if (!window.isSecureContext || !navigator.geolocation) { locationOff(); return; }
        if (directions.position) {
            if (!fetchedAt) load(); else frame(!query);
            return;
        }
        directions.start({ centre: false });
        // no answer (permission refused, GPS off): createDirections shows the reason as a toast
        setTimeout(() => { if (!directions.position) locationOff(); }, 16000);
    };

    // the Find School search (schools/index.blade.php) tells the map what is being searched
    document.addEventListener('find:search', (e) => {
        const q = String(e.detail?.q || '').trim();
        if (q === query) return;
        query = q;
        load();
    });

    document.getElementById('nearLocate')?.addEventListener('click', locate);
    query = (document.getElementById('q')?.value || '').trim();
    load(); // the area's schools at once
    locate();
}
