/*
 * 01-12-2026: Find School ("+ New inspection") map. Asks for the officer's position, shows the schools of their
 * jurisdiction around it (schools.nearby, SchoolController::nearby) and the distance to each one: in the tooltip on
 * hover and in the popup on click / tap, with Open school and Directions. Never import from './app'.
 */
import L from './leaflet-global';
import 'leaflet/dist/leaflet.css';
import { createMap, schoolIcon, esc, createDirections, haversineKm, fmtKm, directionsUrl } from './map-common';

const el = document.getElementById('nearMap');
if (el) {
    const cfg = JSON.parse(el.dataset.config);
    const map = createMap(el, cfg);
    const directions = createDirections(map, cfg);
    const status = document.getElementById('nearStatus');
    const layer = L.layerGroup().addTo(map);
    const touch = window.matchMedia('(hover: none)').matches;
    let fetchedAt = null; // position of the last fetch
    let markers = [];
    let ctrl = null;
    let gotPosition = false;

    const say = (text, tone = '') => {
        status.textContent = text;
        status.className = `near-status${tone ? ` is-${tone}` : ''}`;
    };
    const distText = (s) => {
        const p = directions.position;
        return p ? `${fmtKm(haversineKm(p, [s.lat, s.lng]))} away` : '';
    };
    const tooltipHtml = (s) => `<b>${esc(s.name)}</b><span class="near-tip-dist">${esc(distText(s))}</span>`;
    const popupHtml = (s) => `<div class="near-pop">
        <div class="near-pop-name">${esc(s.name)}</div>
        <div class="near-pop-meta"><span class="udise">${esc(s.udise)}</span>${s.area ? ` · ${esc(s.area)}` : ''}</div>
        <div class="near-pop-dist"><i class="bi bi-geo-alt"></i> ${esc(distText(s) || 'Distance not known')}</div>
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
            m.addTo(layer);
            return { m, s };
        });
    }

    function frame() {
        const p = directions.position;
        if (!p) return;
        const pts = [p, ...markers.slice(0, 15).map(({ s }) => [s.lat, s.lng])];
        if (pts.length === 1) { map.setView(p, 14); return; }
        map.fitBounds(L.latLngBounds(pts), { padding: [36, 36], maxZoom: 15 });
    }

    async function load(pos) {
        ctrl?.abort();
        ctrl = new AbortController();
        fetchedAt = pos;
        say('Looking for schools near you…');
        try {
            const q = new URLSearchParams({ lat: pos[0].toFixed(6), lng: pos[1].toFixed(6) });
            const r = await fetch(`${cfg.nearby}?${q}`, { headers: { Accept: 'application/json', 'X-Requested-With': 'XMLHttpRequest' }, credentials: 'same-origin', signal: ctrl.signal });
            if (r.status === 401 || r.status === 419) { location.reload(); return; }
            if (!r.ok) throw new Error(String(r.status));
            const d = await r.json();
            draw(d.schools);
            frame();
            const km = Number(d.radius_km);
            say(d.total
                ? `${d.total} school${d.total === 1 ? '' : 's'} of your area within ${km} km. ${touch ? 'Tap' : 'Point at'} a school to see the distance.`
                : `No school of your area within ${km} km of you. Search by name or UDISE Code below.`, d.total ? '' : 'muted');
        } catch (e) {
            if (e.name === 'AbortError') return;
            fetchedAt = null;
            say('Could not load the schools near you. Check the connection and press My location.', 'warn');
        }
    }

    directions.onChange((pos) => {
        gotPosition = true;
        // reload after moving more than 1 km; the open tooltips / popups follow the new distance
        if (!fetchedAt || haversineKm(fetchedAt, pos) > 1) { load(pos); return; }
        markers.forEach(({ m, s }) => {
            if (m.isTooltipOpen()) m.setTooltipContent(tooltipHtml(s));
            if (m.isPopupOpen()) m.setPopupContent(popupHtml(s));
        });
    });

    const locate = () => {
        if (!window.isSecureContext || !navigator.geolocation) {
            say('Location works only over HTTPS. Open the app with https:// to see the schools near you, or search below.', 'warn');
            return;
        }
        if (directions.position) {
            if (!fetchedAt) load(directions.position); else frame();
            return;
        }
        say('Finding your location…');
        directions.start({ centre: true });
        // no answer (permission refused or GPS off): createDirections shows the reason as a toast
        setTimeout(() => { if (!gotPosition) say('Your location is not available. Allow location for this site and turn on GPS, then press My location. You can also search below.', 'warn'); }, 16000);
    };

    document.getElementById('nearLocate')?.addEventListener('click', locate);
    locate();
}
