/* Shared Leaflet helpers for the Map View (New Module 1); the schedule planner (New Module 2) was removed 14-12-2026. */
import L from 'leaflet';

export function createMap(el, cfg) {
    const map = L.map(el, { zoomControl: true, preferCanvas: true }).setView(cfg.center, cfg.zoom);
    // 04-12-2026: the Map View passes cfg.layers and adds its own base map (map.js, layer switcher)
    if (!cfg.layers) L.tileLayer(cfg.tiles, { maxZoom: 18, attribution: cfg.attribution, crossOrigin: true }).addTo(map);
    // the map sits in a card that may change size (sidebar collapse, offcanvas)
    new ResizeObserver(() => map.invalidateSize()).observe(el);
    return map;
}

/** Map pin coloured by inspection status (inspected / in_progress / pending), optionally numbered. */
export function schoolIcon(status, label = '', px = 30) {
    // 28-11-2026: optional size (Map View uses a small standard pin; other maps keep 30 px)
    return L.divIcon({
        className: '',
        html: `<span class="si-pin st-${status}"${px !== 30 ? ` style="--pin:${px}px"` : ''}>${label ? `<b>${label}</b>` : '<i class="bi bi-building"></i>'}</span>`,
        iconSize: [px, px + 8],
        iconAnchor: [px / 2, px + 6],
        popupAnchor: [0, -(px + 2)],
    });
}

export function coverageClass(pct) {
    return pct >= 75 ? 'cov-high' : pct >= 40 ? 'cov-mid' : 'cov-low';
}

export function esc(v) {
    return String(v ?? '').replace(/[&<>"']/g, (c) => ({ '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;' }[c]));
}

/**
 * 05-12-2026 (user request): the hover text of a numbered group of schools (Find School map, Map View): the count, then
 * the District / Block / Cluster it covers: the name when there is one, else "3 blocks: A, B +1".
 * `areaOf(marker)` returns { district, block, cluster } labels for one school marker.
 */
export function groupTipHtml(markers, count, areaOf) {
    const sets = { district: new Set(), block: new Set(), cluster: new Set() };
    markers.forEach((m) => {
        const a = areaOf(m);
        if (!a) return;
        Object.keys(sets).forEach((k) => { if (a[k]) sets[k].add(a[k]); });
    });
    const line = (title, many, set) => {
        const n = [...set];
        if (!n.length) return '';
        const v = n.length === 1 ? esc(n[0]) : `${n.length} ${many}: ${n.slice(0, 2).map(esc).join(', ')}${n.length > 2 ? ` +${n.length - 2}` : ''}`;
        return `<span class="grp-tip-row"><em>${title}</em><span>${v}</span></span>`;
    };
    return `<b class="grp-tip-count">${Number(count).toLocaleString('en-IN')} school${count === 1 ? '' : 's'}</b>`
        + line('District', 'districts', sets.district) + line('Block', 'blocks', sets.block) + line('Cluster', 'clusters', sets.cluster);
}

/** Bind the group hover (groupTipHtml) on a markerClusterGroup; not on touch screens (tap zooms in). */
export function bindGroupTips(layer, areaOf, offsetY = 15) {
    if (window.matchMedia('(hover: none)').matches) return;
    layer.on('clustermouseover', (e) => {
        const c = e.layer;
        c.unbindTooltip();
        c.bindTooltip(groupTipHtml(c.getAllChildMarkers(), c.getChildCount(), areaOf), { direction: 'top', offset: [0, -offsetY], className: 'si-area-label grp-tip' }).openTooltip();
    });
    layer.on('clustermouseout', (e) => e.layer.unbindTooltip());
}

/** Fit the view to points or bounds; fall back to the configured centre. */
export function fitTo(map, pts, cfg, maxZoom = 12) {
    if (pts && typeof pts.isValid === 'function') {
        if (pts.isValid()) map.fitBounds(pts, { padding: [24, 24], maxZoom });
        return;
    }
    if (!pts || pts.length === 0) { map.setView(cfg.center, cfg.zoom); return; }
    if (pts.length === 1) { map.setView(pts[0], Math.min(maxZoom, 14)); return; }
    map.fitBounds(L.latLngBounds(pts), { padding: [30, 30], maxZoom });
}

/** Fill / stroke colours for an area's coverage (canvas-rendered layers ignore CSS classes). */
export function coverageColors(pct) {
    if (pct === null || pct === undefined) return { fillColor: '#94a3b8', color: '#64748b' };
    return pct >= 75 ? { fillColor: '#1e9b4b', color: '#167a3a' } : pct >= 40 ? { fillColor: '#f39223', color: '#c96f0c' } : { fillColor: '#d93025', color: '#a8231b' };
}

/*
 * V6 Module 7: a district outline (public/geo/districts/<slug>.geojson, dissolved from the district KML).
 * Drawn as a bold line with the land outside it lightly greyed, so the officer's district stands out.
 * Files are fetched once per page. Returns { layer, bounds } or null when the file cannot be loaded.
 */
const outlineCache = new Map();

export async function drawDistrictOutline(map, url, { mask = true, fit = false, maxZoom = 11 } = {}) {
    if (!url) return null;
    if (!outlineCache.has(url)) {
        outlineCache.set(url, fetch(url, { credentials: 'same-origin' }).then((r) => (r.ok ? r.json() : null)).catch(() => null));
    }
    const geo = await outlineCache.get(url);
    if (!geo) return null;

    // 04-12-2026 (user request "attractive border"): SSA orange on a white glow (a soft wide halo + a white casing)
    const glow = L.geoJSON(geo, { interactive: false, style: { color: '#f39223', weight: 13, opacity: 0.22, fill: false, lineJoin: 'round' } });
    const casing = L.geoJSON(geo, { interactive: false, style: { color: '#ffffff', weight: 7, opacity: 0.9, fill: false, lineJoin: 'round' } });
    const line = L.geoJSON(geo, { interactive: false, style: { color: '#f57c00', weight: 3.5, opacity: 1, fill: false, dashArray: null, lineJoin: 'round' } });
    const layer = L.featureGroup([glow, casing, line]);
    let shade = null;
    if (mask) {
        // a world-sized ring with the district's rings as holes (even-odd fill)
        const rings = [];
        for (const f of geo.features || []) {
            const g = f.geometry || {};
            const polys = g.type === 'MultiPolygon' ? g.coordinates : g.type === 'Polygon' ? [g.coordinates] : [];
            polys.forEach((p) => p.forEach((r) => rings.push(r.map(([lng, lat]) => [lat, lng]))));
        }
        const world = [[-89, -179], [-89, 179], [89, 179], [89, -179]];
        shade = L.polygon([world, ...rings], { interactive: false, stroke: false, fillColor: '#0f172a', fillOpacity: 0.12, fillRule: 'evenodd' }).addTo(layer);
    }
    // a featureGroup sends each child to the back in turn, which would leave the orange line under its white casing:
    // keep shade < glow < casing < line
    layer.bringToBack = function bringToBack() { [line, casing, glow, shade].forEach((l) => l?.bringToBack()); return this; };
    layer.addTo(map);
    line.bringToFront();
    const bounds = line.getBounds();
    if (fit && bounds.isValid()) map.fitBounds(bounds, { padding: [20, 20], maxZoom });
    return { layer, bounds, name: geo.features?.[0]?.properties?.name };
}

/* ------------------------------------------------------------------
 * V6 Module 8: my location, distance to a school and the road route.
 * The position stays in the browser. It is sent to the routing server (OSRM, config inspection.map.routing)
 * only when the officer presses "Show route"; "Google Maps" opens turn-by-turn directions in a new tab.
 * ------------------------------------------------------------------ */

/**
 * 25-11-2026: District HQ office (purple, government building, "HQ") and Block office (teal, house, "B"),
 * coloured apart from the school status / rating colours. Used by the Map View and the Plan Inspections map.
 */
export const OFFICE = {
    district: { name: 'District HQ office', short: 'District HQ', icon: 'bi-bank2', badge: 'HQ' },
    block: { name: 'Block office', short: 'Block office', icon: 'bi-house-door-fill', badge: 'B' },
};

export function officeIcon(type, px = 34, badge = true) {
    const o = OFFICE[type] || OFFICE.block;
    return L.divIcon({
        className: '',
        html: `<span class="si-office office-${type}"${px !== 34 ? ` style="--pin:${px}px"` : ''}${badge ? ` title="${o.name}"` : ''}><i class="bi ${o.icon}"></i>${badge ? `<b>${o.badge}</b>` : ''}</span>`,
        iconSize: [px, px + 6],
        iconAnchor: [px / 2, px + 4],
        popupAnchor: [0, -px],
    });
}

/** Straight-line distance in km between two [lat, lng] points. */
export function haversineKm(a, b) {
    const R = 6371;
    const rad = (d) => (d * Math.PI) / 180;
    const dLat = rad(b[0] - a[0]);
    const dLng = rad(b[1] - a[1]);
    const h = Math.sin(dLat / 2) ** 2 + Math.cos(rad(a[0])) * Math.cos(rad(b[0])) * Math.sin(dLng / 2) ** 2;
    return 2 * R * Math.asin(Math.sqrt(h));
}

export const fmtKm = (km) => (km < 1 ? `${Math.round(km * 1000)} m` : `${km.toFixed(km < 10 ? 1 : 0)} km`);
export const fmtMinutes = (min) => (min < 60 ? `${Math.max(1, Math.round(min))} min` : `${Math.floor(min / 60)} h ${Math.round(min % 60)} min`);

/** Google Maps directions link (from my position when known, otherwise Google Maps uses the device's location). */
export function directionsUrl(to, from = null) {
    const q = new URLSearchParams({ api: '1', destination: `${to[0]},${to[1]}`, travelmode: 'driving' });
    if (from) q.set('origin', `${from[0]},${from[1]}`);
    return `https://www.google.com/maps/dir/?${q}`;
}

/** 04-12-2026 (later, user request): the place on Google Maps, and Google Street View at it (no API key needed). */
export const googleMapsUrl = (lat, lng) => `https://www.google.com/maps/search/?${new URLSearchParams({ api: '1', query: `${lat},${lng}` })}`;
export const streetViewUrl = (lat, lng, heading = null) => `https://www.google.com/maps/@?${new URLSearchParams({ api: '1', map_action: 'pano', viewpoint: `${lat},${lng}`,
    ...(heading === null ? {} : { heading: String(Math.round(heading)) }) })}`;

/** 04-12-2026 (later, user request): compass bearing (0-360) from one [lat, lng] to another, for Street View's heading. */
export function bearing(from, to) {
    const r = Math.PI / 180;
    const [a, b] = [from[0] * r, to[0] * r];
    const d = (to[1] - from[1]) * r;
    const y = Math.sin(d) * Math.cos(b);
    const x = Math.cos(a) * Math.sin(b) - Math.sin(a) * Math.cos(b) * Math.cos(d);
    return (Math.atan2(y, x) / r + 360) % 360;
}

/** Why the position is not available, in words an officer can act on. */
function locationError(err) {
    if (!window.isSecureContext) return 'Your browser shares location only over HTTPS (or on localhost). Open the app with https:// to use My location.';
    if (!navigator.geolocation) return 'This device or browser does not support location.';
    if (err?.code === 1) return 'Location permission is blocked. Allow location for this site in the browser settings, then try again.';
    if (err?.code === 3) return 'Getting your location took too long. Move to open sky or turn on GPS, then try again.';
    return 'Your location is not available right now. Turn on GPS / location services and try again.';
}

const meMeta = (name) => document.querySelector(`meta[name="${name}"]`)?.content || '';

/**
 * 04-12-2026: the "my location" pin: a blue teardrop with the officer's photo (meta si-user-photo, partials/page-user;
 * initials when there is none), a pulsing glow on the ground under the tip and a "You" tag. The tip is the position.
 */
function mePinIcon() {
    const photo = meMeta('si-user-photo');
    const face = photo ? `<img src="${esc(photo)}" alt="" draggable="false">` : `<b>${esc(meMeta('si-user-initials') || '')}</b>`;
    return L.divIcon({
        className: 'si-me-wrap',
        html: `<div class="si-me-pin"><span class="si-me-glow"></span><span class="si-me-drop"><span class="si-me-face">${face}</span></span><span class="si-me-tag">You are here</span></div>`,
        iconSize: [52, 72], iconAnchor: [26, 52], // 15-12-2026 (round 43): bigger; tip = 24 + 20·√2
    });
}

/**
 * Adds a "My location" button to the map and keeps the officer's position (person badge + accuracy circle).
 * routeTo() draws the road route to a school. onChange(position) runs whenever the position changes.
 */
export function createDirections(map, cfg = {}) {
    let pos = null;
    let watch = null;
    let dot = null;
    let ring = null;
    let routeLayer = null;
    let recentre = true;
    let btn = null;
    const listeners = [];
    const errorListeners = [];
    const fail = (code, err, quiet = false) => {
        const message = locationError(err);
        if (!quiet) window.toast?.(message, 'warning'); // 04-12-2026: quiet retries (Find School) only tell the listeners
        errorListeners.forEach((fn) => fn({ code, message }));
    };

    function update(p) {
        pos = [p.coords.latitude, p.coords.longitude];
        const acc = Math.min(p.coords.accuracy || 0, 5000);
        if (!dot) {
            ring = L.circle(pos, { radius: acc, color: '#1a73e8', weight: 1, fillColor: '#1a73e8', fillOpacity: 0.1, interactive: false }).addTo(map);
            // 01-12-2026: a person badge on the Find School map; 04-12-2026 (user request "human icon current location on map"):
            // on every map (Map View, school page, Find School). cfg.meIcon = 'dot' keeps the old blue dot.
            // 04-12-2026 (later, user request "more creative icon"): a blue pin holding the officer's photo, a "You" tag, a pulsing glow
            // 04-12-2026 (later, user request): the pin sits UNDER the school pins and takes no tap (interactive: false,
            // pointer-events: none), so an officer standing at the school can still tap the school to inspect it
            dot = (cfg.meIcon !== 'dot'
                ? L.marker(pos, { icon: mePinIcon(), zIndexOffset: 1000, keyboard: false, interactive: false }) // round 43: above the school pins (still no taps)
                : L.circleMarker(pos, { radius: 8, color: '#ffffff', weight: 3, fillColor: '#1a73e8', fillOpacity: 1 }).bindTooltip('You are here')).addTo(map);
            // a photo that fails to load (e.g. signed out in another tab) falls back to the initials
            dot.getElement?.()?.querySelector('img')?.addEventListener('error', (e) => { e.target.replaceWith(Object.assign(document.createElement('b'), { textContent: meMeta('si-user-initials') || '' })); }, { once: true });
        } else {
            dot.setLatLng(pos);
            ring.setLatLng(pos).setRadius(acc);
        }
        if (recentre) { recentre = false; map.setView(pos, Math.max(map.getZoom(), 13)); }
        listeners.forEach((fn) => fn(pos, acc));
    }

    function start({ centre = true, quiet = false } = {}) {
        if (!window.isSecureContext || !navigator.geolocation) { fail(window.isSecureContext ? 'unsupported' : 'insecure', undefined, quiet); return; }
        if (pos) { if (centre) map.setView(pos, Math.max(map.getZoom(), 13)); return; }
        if (watch !== null) return;
        recentre = centre;
        btn?.classList.add('is-busy');
        watch = navigator.geolocation.watchPosition((p) => {
            btn?.classList.remove('is-busy');
            btn?.classList.add('is-on');
            update(p);
        }, (err) => {
            btn?.classList.remove('is-busy', 'is-on');
            navigator.geolocation.clearWatch(watch);
            watch = null;
            fail(err?.code ?? 'error', err, quiet);
        }, { enableHighAccuracy: true, timeout: 15000, maximumAge: 15000 });
    }

    // the map button, under the zoom buttons
    const Control = L.Control.extend({
        options: { position: 'topleft' },
        onAdd() {
            const wrap = L.DomUtil.create('div', 'leaflet-bar si-locate');
            btn = L.DomUtil.create('a', '', wrap);
            btn.href = '#';
            btn.setAttribute('role', 'button');
            btn.title = 'My location';
            btn.setAttribute('aria-label', 'Show my location');
            btn.innerHTML = '<i class="bi bi-crosshair"></i>';
            L.DomEvent.on(btn, 'click', (e) => { L.DomEvent.stop(e); start(); });
            L.DomEvent.disableClickPropagation(wrap);
            return wrap;
        },
    });
    new Control().addTo(map);

    function clearRoute() {
        if (routeLayer) { map.removeLayer(routeLayer); routeLayer = null; }
    }

    /** Draws the road route to `to`; returns { km, minutes, road } (road=false: straight line, routing unavailable). */
    async function routeTo(to) {
        if (!pos) throw new Error('Tap "My location" first, so the route can start from where you are.');
        clearRoute();
        const r = cfg.routing || {};
        if (r.enabled && r.url) {
            try {
                const ctl = new AbortController();
                const t = setTimeout(() => ctl.abort(), r.timeout || 8000);
                const url = `${r.url}/route/v1/${r.profile || 'driving'}/${pos[1]},${pos[0]};${to[1]},${to[0]}?overview=full&geometries=geojson`;
                const res = await fetch(url, { signal: ctl.signal });
                clearTimeout(t);
                const data = res.ok ? await res.json() : null;
                const route = data?.code === 'Ok' ? data.routes?.[0] : null;
                if (route) {
                    // white casing under a green line (canvas paints in creation order, so the casing is created first)
                    const casing = L.geoJSON(route.geometry, { interactive: false, style: { color: '#ffffff', weight: 9, opacity: 0.9 } });
                    const line = L.geoJSON(route.geometry, { interactive: false, style: { color: '#1e9b4b', weight: 5, opacity: 0.95 } });
                    routeLayer = L.layerGroup([casing, line]).addTo(map);
                    line.bringToFront();
                    dot?.bringToFront?.();
                    map.fitBounds(line.getBounds().extend(pos).extend(to), { padding: [40, 40], maxZoom: 16 });
                    return { km: route.distance / 1000, minutes: route.duration / 60, road: true };
                }
            } catch (e) { /* fall through to the straight line */ }
        }
        routeLayer = L.polyline([pos, to], { color: '#1e9b4b', weight: 4, dashArray: '8 8', interactive: false }).addTo(map);
        map.fitBounds(L.latLngBounds([pos, to]), { padding: [40, 40], maxZoom: 16 });
        return { km: haversineKm(pos, to), minutes: null, road: false };
    }

    return {
        start,
        routeTo,
        clearRoute,
        get position() { return pos; },
        distanceTo: (to) => (pos ? haversineKm(pos, to) : null),
        onChange: (fn) => listeners.push(fn),
        onError: (fn) => errorListeners.push(fn), // 01-12-2026: { code, message } when the position fails
    };
}

/** HTML of the directions panel for a school at [lat, lng]. */
export function directionsPanelHtml(lat, lng, { compact = false } = {}) {
    // 04-12-2026 (later, user request): Map View popups use one row of small icon buttons (same data-* hooks)
    if (compact) {
        const ico = (attrs, icon, label) => `<${attrs.tag} class="mp-ico" ${attrs.extra} title="${label}" aria-label="${label}"><i class="bi ${icon}"></i></${attrs.tag}>`;
        const link = (extra) => ({ tag: 'a', extra: `${extra} target="_blank" rel="noopener noreferrer"` });
        return `<div class="si-dir si-dir-compact" data-lat="${lat}" data-lng="${lng}">
            <div class="mp-icons">
                ${ico({ tag: 'button', extra: 'type="button" data-dir-route' }, 'bi-signpost-split', 'Show route from my location')}
                ${ico(link(`data-dir-google href="${directionsUrl([lat, lng])}"`), 'bi-sign-turn-right', 'Directions (Google Maps)')}
                ${ico(link(`data-google-place href="${googleMapsUrl(lat, lng)}"`), 'bi-google', 'Open on Google Maps')}
                ${ico(link(`data-street-view href="${streetViewUrl(lat, lng)}"`), 'bi-person-walking', 'Street View')}
                <span class="si-dir-distance ms-auto" data-dir-distance></span>
            </div></div>`;
    }
    return `<div class="si-dir" data-lat="${lat}" data-lng="${lng}">
        <div class="si-dir-distance text-xs" data-dir-distance></div>
        <div class="d-flex gap-2 mt-2">
            <button type="button" class="btn btn-soft-primary btn-sm flex-fill" data-dir-route><i class="bi bi-signpost-split"></i>Show route</button>
            <a class="btn btn-light btn-sm flex-fill" data-dir-google target="_blank" rel="noopener noreferrer" href="${directionsUrl([lat, lng])}" title="Turn-by-turn directions in Google Maps"><i class="bi bi-sign-turn-right"></i>Directions</a>
        </div>
        <div class="d-flex gap-2 mt-2 si-dir-google">
            <a class="btn btn-light btn-sm flex-fill" data-google-place target="_blank" rel="noopener noreferrer" href="${googleMapsUrl(lat, lng)}" title="Open this place on Google Maps"><i class="bi bi-google"></i>Google Maps</a>
            <a class="btn btn-light btn-sm flex-fill" data-street-view target="_blank" rel="noopener noreferrer" href="${streetViewUrl(lat, lng)}" title="Google Street View at the school (where Google has imagery)"><i class="bi bi-person-walking"></i>Street View</a>
        </div>
    </div>`;
}

/**
 * Wires a directions panel (see directionsPanelHtml): fills [data-dir-distance], handles [data-dir-route]
 * and keeps [data-dir-google] starting from my position once it is known.
 */
export function bindDirectionsPanel(el, dir) {
    if (!el || el.dataset.dirBound) return;
    el.dataset.dirBound = '1';
    const to = [+el.dataset.lat, +el.dataset.lng];
    const distEl = el.querySelector('[data-dir-distance]');
    const google = el.querySelector('[data-dir-google]');
    const routeBtn = el.querySelector('[data-dir-route]');
    const street = el.querySelector('[data-street-view]');
    const compact = el.classList.contains('si-dir-compact'); // 04-12-2026 (later): short text in the icon row
    const refresh = () => {
        const km = dir.distanceTo(to);
        if (distEl && !distEl.dataset.road) {
            distEl.innerHTML = compact ? (km === null ? '' : `<b>${fmtKm(km)}</b> away`) : km === null
                ? '<i class="bi bi-crosshair"></i> Tap <b>My location</b> to see how far it is'
                : `<i class="bi bi-geo-alt"></i> <b>${fmtKm(km)}</b> from you (straight line)`;
        }
        if (google) google.href = directionsUrl(to, dir.position);
        // 04-12-2026 (later, user request): Street View from where the officer stands, facing the school
        if (street && dir.position) {
            street.href = streetViewUrl(dir.position[0], dir.position[1], bearing(dir.position, to));
            street.title = 'Street View from your location (facing the school)';
            street.setAttribute('aria-label', street.title);
        }
    };
    refresh();
    dir.onChange(() => { if (el.isConnected) refresh(); });
    // the position not known yet: the link opens at the school, and finding the location starts for the next tap
    street?.addEventListener('click', () => { if (!dir.position) dir.start({ centre: false, quiet: true }); });
    routeBtn?.addEventListener('click', async () => {
        if (!dir.position) {
            dir.start({ centre: false });
            window.toast?.('Finding your location. Tap "Show route" again in a moment.', 'info');
            return;
        }
        routeBtn.disabled = true;
        const label = routeBtn.innerHTML;
        routeBtn.innerHTML = compact ? '<span class="spinner-border spinner-border-sm"></span>' : '<span class="spinner-border spinner-border-sm"></span> Route';
        try {
            const r = await dir.routeTo(to);
            if (distEl) {
                distEl.dataset.road = '1';
                distEl.innerHTML = compact ? `<b>${fmtKm(r.km)}</b>${r.road ? ` · ${fmtMinutes(r.minutes)}` : ''}` : r.road
                    ? `<i class="bi bi-signpost-2"></i> <b>${fmtKm(r.km)}</b> by road · about <b>${fmtMinutes(r.minutes)}</b> by car`
                    : `<i class="bi bi-geo-alt"></i> <b>${fmtKm(r.km)}</b> straight line <span class="text-muted">(road route unavailable)</span>`;
            }
        } catch (e) {
            window.toast?.(e.message, 'warning');
        } finally {
            routeBtn.disabled = false;
            routeBtn.innerHTML = label;
        }
    });
}

/**
 * 05-12-2026 (user request "Find School all map layers like Map View"): the base maps of cfg.layers (Google Streets /
 * Hybrid / Satellite, Voyager, Street, Light, Dark, Satellite, Terrain), shared by the Map View, Find School and the
 * school page. Opens on cfg.defaultLayer (11-12-2026: every map opens on Google Simple, no place markers), else Terrain; a pick lasts for the visit. The [data-map-layer] buttons and the
 * [data-layer-thumb] picture inside `root` follow the choice.
 */
export function setupBaseLayers(map, cfg, root = document) {
    const bases = {};
    Object.entries(cfg.layers || {}).forEach(([key, l]) => {
        // Google layers use the subdomains mt0–mt3 (Leaflet's default is a, b, c)
        const base = L.tileLayer(l.url, { maxZoom: l.maxZoom || 18, maxNativeZoom: l.maxZoom || 18, attribution: l.attribution, crossOrigin: true, zIndex: 1,
            ...(l.subdomains ? { subdomains: l.subdomains } : {}) });
        bases[key] = l.labels ? L.layerGroup([base, L.tileLayer(l.labels, { maxZoom: l.maxZoom || 18, zIndex: 2 })]) : base;
    });
    const keys = Object.keys(bases);
    let now = null;
    const paint = (key) => {
        root.querySelectorAll('[data-map-layer]').forEach((b) => {
            const on = b.dataset.mapLayer === key;
            b.classList.toggle('active', on);
            b.setAttribute('aria-pressed', on ? 'true' : 'false');
        });
        // the Layers button shows the current base map's picture
        const thumb = root.querySelector('[data-layer-thumb]');
        if (thumb) thumb.parentElement.className = `map-layers-fab ml-${key}`;
    };
    const setBase = (key) => {
        if (!bases[key] || key === now) return;
        if (now) map.removeLayer(bases[now]);
        bases[key].addTo(map);
        now = key;
        paint(key);
    };
    if (keys.length) {
        setBase([cfg.defaultLayer, 'terrain'].find((k) => k && bases[k]) || keys[0]);
        root.querySelectorAll('[data-map-layer]').forEach((b) => b.addEventListener('click', () => setBase(b.dataset.mapLayer)));
    }

    return { setBase, get current() { return now; } };
}

/** 05-12-2026: the Layers button on a map ([data-map-layers] box): opens the popup; closes on a click outside or Esc. */
export function bindLayersPopup(box) {
    if (!box) return;
    const pop = box.querySelector('[data-layers-pop]');
    const btn = box.querySelector('[data-layers-btn]');
    const show = (open) => {
        pop.hidden = !open;
        btn.setAttribute('aria-expanded', open ? 'true' : 'false');
        box.classList.toggle('is-open', open);
    };
    L.DomEvent.disableClickPropagation(box);
    L.DomEvent.disableScrollPropagation(box);
    btn.addEventListener('click', () => show(pop.hidden));
    box.querySelector('[data-layers-close]')?.addEventListener('click', () => show(false));
    document.addEventListener('click', (e) => { if (!pop.hidden && !box.contains(e.target)) show(false); });
    document.addEventListener('keydown', (e) => { if (e.key === 'Escape' && !pop.hidden) { show(false); btn.focus(); } });
}

/** 05-12-2026: Google roads and place names over any base map (the [data-google-roads] switch); localStorage si-map-groads. */
export function bindGoogleRoads(map, cfg, root = document) {
    const sw = root.querySelector('[data-google-roads]');
    if (!cfg.googleRoads || !sw) return;
    const g = cfg.googleRoads;
    const roads = L.tileLayer(g.url, { maxZoom: g.maxZoom || 20, maxNativeZoom: g.maxZoom || 20, subdomains: g.subdomains || 'abc', zIndex: 3 });
    const paint = (on) => { sw.checked = on; if (on) roads.addTo(map); else map.removeLayer(roads); };
    let on = false;
    try { on = localStorage.getItem('si-map-groads') === 'on'; } catch { /* private mode */ }
    paint(on);
    sw.addEventListener('change', (e) => {
        try { localStorage.setItem('si-map-groads', e.target.checked ? 'on' : 'off'); } catch { /* private mode */ }
        paint(e.target.checked);
    });
}
