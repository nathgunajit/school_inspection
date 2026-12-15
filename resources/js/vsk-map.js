/*
 * 10-12-2026 (round 6, user request "VSK: school and CRCC within the radius displayed on a map"): the VSK Near map.
 * School pins only (the CRCCs' schools today); a CRCC within the near radius is shown on the school's pin with the
 * distance (the server never sends a CRCC's own position). "Near now" list with Instant call. Refreshes every 60 s.
 * 11-12-2026 (round 15, user request "map: school icon, near school a different colour, the distance; within the radius set by
 * the admin"): green pin + a circle of the admin's near radius when a CRCC is at the school, blue pin with "Away · 1.2 km"
 * when the CRCC is online elsewhere, an amber ring while an inspection is going on; the popup gives each distance.
 */
import L from './leaflet-global';
import 'leaflet/dist/leaflet.css';
import { createMap, esc, setupBaseLayers, fitTo } from './map-common';

const el = document.getElementById('vskMap');
if (el) {
    const cfg = JSON.parse(el.dataset.config);
    const map = createMap(el, cfg);
    setupBaseLayers(map, cfg, document);
    const layer = L.layerGroup().addTo(map);
    const csrf = document.querySelector('meta[name="csrf-token"]')?.content ?? '';
    let fitted = false;

    const callForm = (crccKey, schoolKey, office, near = null) => {
        if (!office) return '<span class="btn btn-sm btn-light disabled"><i class="bi bi-clock"></i>Office hours</span>';
        if (!cfg.oneTap) return `<a href="${esc(cfg.deskUrl)}" class="btn btn-sm btn-soft-primary"><i class="bi bi-camera-video"></i>Video call</a>`;
        const label = near !== null ? `Instant call · ${near} m` : 'Video call now';
        return `<form method="POST" action="${esc(cfg.storeUrl)}" target="_blank" class="d-inline" data-no-loader>
            <input type="hidden" name="_token" value="${esc(csrf)}"><input type="hidden" name="with" value="${esc(crccKey)}">
            ${schoolKey ? `<input type="hidden" name="school" value="${esc(schoolKey)}">` : ''}
            <input type="hidden" name="when" value="now"><input type="hidden" name="platform" value="${esc(cfg.platform)}">
            <button class="btn btn-vcall is-sm ${near !== null ? 'is-near btn-call-near' : 'is-soft'}"><span class="vc-ic" aria-hidden="true"><i class="bi ${near !== null ? 'bi-lightning-charge-fill' : 'bi-camera-video-fill'}"></i></span><span class="vc-t">${esc(label)}</span></button></form>`; // 14-12-2026 (round 25): the <x-call-btn> look
    };

    const dist = (m) => (m >= 1000 ? `${(m / 1000).toFixed(1)} km` : `${m} m`);
    const icon = (s) => {
        const top = s.crccs[0];
        const away = s.crccs.find((p) => p.away_m !== null && p.away_m !== undefined);
        // 11-12-2026 (round 17, user request "map icon: the whole icon changes colour"): one fill per state
        const tone = s.near ? 'is-near' : (s.inspecting ? 'is-insp' : (s.crccs.some((p) => p.insp === 'submitted') ? 'is-done'
            : (s.crccs.some((p) => p.online) ? 'is-online' : 'is-off')));
        const tag = s.near && top ? `<span class="vmap-tag">${esc(top.name.split(' ')[0])} · ${dist(top.near_m)}</span>`
            : (away ? `<span class="vmap-tag is-away">${esc(away.name.split(' ')[0])} · Away ${dist(away.away_m)}</span>` : '');
        return L.divIcon({ className: '', html: `<span class="vmap-pin ${tone}"><i class="bi bi-building-fill"></i></span>${tag}`, iconSize: [30, 38], iconAnchor: [15, 36], popupAnchor: [0, -34] });
    };

    const popup = (s, office) => `<div class="vmap-pop"><b>${esc(s.name)}</b><div class="text-xs text-secondary mb-2">${esc(s.udise)}</div>
        ${s.crccs.map((p) => `<div class="vmap-person">
            <span class="vmap-dot ${p.near_m !== null ? 'is-near' : (p.online ? 'is-online' : '')}"></span>
            <div class="flex-grow-1 min-w-0"><div class="fw-semibold text-truncate">${esc(p.name)}</div>
            <div class="text-xs text-secondary">${p.near_m !== null ? `At the school · ${dist(p.near_m)}` : (p.online ? (p.away_m !== null && p.away_m !== undefined ? `Away · ${dist(p.away_m)} from here` : 'Logged in') : 'Offline')}${p.insp ? ` · Inspection ${esc(p.insp)}` : ''}</div></div>
            ${p.online ? callForm(p.key, s.key, office, p.near_m) : ''}</div>`).join('')}</div>`;

    const render = (d) => {
        layer.clearLayers();
        const pts = [];
        d.schools.forEach((s) => {
            pts.push([s.lat, s.lng]);
            if (s.near && d.radius) {
                L.circle([s.lat, s.lng], { radius: d.radius, color: '#1e9b4b', weight: 1, fillColor: '#1e9b4b', fillOpacity: 0.12, interactive: false }).addTo(layer);
            }
            L.marker([s.lat, s.lng], { icon: icon(s), title: s.name, zIndexOffset: s.near ? 1000 : (s.inspecting ? 500 : 0) })
                .bindPopup(popup(s, d.office), { maxWidth: 320 }).addTo(layer);
        });
        if (!fitted && pts.length) { fitTo(map, pts, cfg, 15); fitted = true; }
        const list = document.querySelector('[data-vmap-near]');
        if (list) {
            list.innerHTML = d.near.map((n) => `<div class="vsk-near-item">
                <span class="vsk-near-ic"><i class="bi bi-geo-alt-fill"></i></span>
                <div class="min-w-0 flex-grow-1"><div class="fw-semibold text-truncate">${esc(n.name)}</div>
                <div class="text-xs text-secondary text-truncate">${esc(n.school)} · ${n.m} m</div></div>
                ${callForm(n.key, n.school_key, d.office, n.m)}</div>`).join('');
        }
        document.querySelector('[data-vmap-near-empty]')?.toggleAttribute('hidden', d.near.length > 0);
        const set = (k, v) => { const b = document.querySelector(`[data-vmap-kpis] [data-k="${k}"]`); if (b) b.textContent = v; };
        set('crccs', d.crccs); set('online', d.online); set('near', d.near.length); set('schools', d.schools.length);
        const nc = document.querySelector('[data-vmap-near-count]'); if (nc) nc.textContent = d.near.length;
        const up = document.querySelector('[data-vmap-updated]'); if (up) up.textContent = `Updated ${d.updated}`;
    };

    render(JSON.parse(el.dataset.initial));
    setInterval(async () => {
        if (document.hidden) return;
        try {
            const r = await fetch(cfg.dataUrl, { headers: { Accept: 'application/json', 'X-Background': '1', 'X-Requested-With': 'XMLHttpRequest' } });
            if (r.ok) render(await r.json());
        } catch { /* offline: keep the last view */ }
    }, 60000);
}
