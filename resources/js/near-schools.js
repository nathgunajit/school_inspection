/*
 * 01-12-2026: Find School ("+ New inspection") map. Gets the officer's position (person icon) and shows the schools
 * with the distance: tooltip on hover, popup on click / tap with Open & inspect and Directions. Each school says whether
 * the officer is inside its verification radius. The map follows the Find School search (`find:search`).
 * 04-12-2026 (user request):
 *  - every school of the officer's area is on the map from the start (schools.area-pins: State all, District its
 *    district, Block its block, Cluster its cluster), grouped in numbered bubbles; a light pin loads its badges when
 *    its popup opens (schools.pin); the nearest schools (schools.nearby) get theirs as soon as the position is known;
 *  - the area counts above the map (schools, not inspected, inspected today, Today's Schools, within the radius);
 *  - the location stays live: after an error it is tried again quietly every 30 s, when the page is shown again and
 *    when the browser permission becomes "allowed".
 * 05-12-2026 (user request): the Map View's Layers button (base maps, opens on Terrain) and its school popup (icon row with
 * route, Google directions, Google Maps and Street View).
 * Never import from './app'.
 */
import L from './leaflet-global';
import 'leaflet/dist/leaflet.css';
import 'leaflet.markercluster';
import 'leaflet.markercluster/dist/MarkerCluster.css';
import { createMap, schoolIcon, esc, createDirections, haversineKm, fmtKm, drawDistrictOutline, bindGroupTips, directionsPanelHtml, bindDirectionsPanel, setupBaseLayers, bindLayersPopup, bindGoogleRoads } from './map-common';

const el = document.getElementById('nearMap');
if (el) {
    const cfg = JSON.parse(el.dataset.config);
    const map = createMap(el, cfg);
    // 05-12-2026 (user request "all map layers like Map View"): the Layers button (base maps, opens on Terrain; Google roads)
    const layersBox = document.getElementById('mapLayers');
    setupBaseLayers(map, cfg, layersBox || document);
    bindLayersPopup(layersBox);
    bindGoogleRoads(map, cfg, layersBox || document);
    const directions = createDirections(map, cfg);
    const status = document.getElementById('nearStatus');
    const countsBox = document.getElementById('nearCounts');
    const touch = window.matchMedia('(hover: none)').matches;
    let outlineBounds = null;
    // 04-12-2026: the KML boundary: the officer's district outline (land outside greyed; it frames the map until the
    // position is known), else the state outline. Optional: the map works without it.
    if (cfg.outline) {
        drawDistrictOutline(map, cfg.outline).then((o) => {
            if (!o) return;
            o.layer.bringToBack();
            outlineBounds = o.bounds;
            if (!directions.position && !query && o.bounds.isValid()) map.fitBounds(o.bounds, { padding: [20, 20], maxZoom: 11 });
        });
    } else if (cfg.stateOutline) {
        fetch(cfg.stateOutline, { credentials: 'same-origin' }).then((r) => (r.ok ? r.json() : null)).then((g) => {
            if (g) L.geoJSON(g, { interactive: false, style: { color: '#1565c0', weight: 2, fill: false, opacity: 0.8 } }).addTo(map).bringToBack();
        }).catch(() => {});
    }
    // 01-12-2026: the same pins and groups as the Map View (map.js): 24 px status pins; grouped schools = a school
    // badge with the count, coloured by the main status
    const PIN = 24; const GROUP = 30;
    const clusterIcon = (children, count) => {
        const n = {};
        children.forEach((m) => { const k = m.options.siStatus || 'pending'; n[k] = (n[k] || 0) + 1; });
        const cls = `st-${Object.keys(n).sort((a, b) => n[b] - n[a])[0] || 'pending'}`;
        return L.divIcon({ className: '', iconSize: [GROUP, GROUP], iconAnchor: [GROUP / 2, GROUP / 2],
            html: `<span class="si-cluster si-cluster-std ${cls}"><i class="bi bi-building"></i><b>${count.toLocaleString('en-IN')}</b></span>` });
    };
    const layer = L.markerClusterGroup({
        showCoverageOnHover: false, maxClusterRadius: 45, disableClusteringAtZoom: 16, chunkedLoading: true,
        iconCreateFunction: (c) => clusterIcon(c.getAllChildMarkers(), c.getChildCount()),
    }).addTo(map);
    // 05-12-2026 (user request): hovering a group shows the count and its District / Block / Cluster (areaPins `areas`)
    bindGroupTips(layer, (m) => {
        const c = area?.areas?.c?.[m.options.siCluster];
        if (!c) return null;
        const b = area.areas.b?.[c[1]];
        return { cluster: c[0], block: b?.[0], district: b ? area.areas.d?.[b[1]] : null };
    }, GROUP / 2);

    // 05-12-2026 (user request): d = Inspection day (Today's Schools, not started), w = inspected this week
    const ST = { t: 'in_progress', d: 'today', w: 'week', i: 'inspected', p: 'pending' };
    const pins = new Map(); // udise -> { m, s, out }; s.full = badges loaded (nearby / pin)
    let area = null; // the area-pins answer (counts, radius)
    let near = []; // the nearest schools of the last nearby load (with badges)
    let fetchedAt = null; // position of the last nearby load
    let ctrl = null;
    let query = (document.getElementById('q')?.value || '').trim();
    let waitTimer = null;
    let retryTimer = null;

    const say = (html, tone = '') => {
        status.innerHTML = html;
        status.className = `near-status${tone ? ` is-${tone}` : ''}`;
    };
    const fmtM = (m) => (m >= 1000 ? `${+(m / 1000).toFixed(1)} km` : `${m} m`);
    const num = (n) => Number(n || 0).toLocaleString('en-IN');
    const km = (s) => {
        const p = directions.position;
        return p ? haversineKm(p, [s.lat, s.lng]) : null;
    };
    const inside = (s) => { const d = km(s); return d !== null && d * 1000 <= s.radius_m; };
    // a school opens only inside its verification radius (Today's Schools are locked here too; they still open
    // from the Today's Schools page); the server checks the start again (StartRadius)
    const canOpen = (s) => !cfg.gate || inside(s);
    const distHtml = (s) => (km(s) === null ? '' : `<span class="near-tip-dist">${esc(fmtKm(km(s)))} away</span>`);
    // 05-12-2026 (user request "distance On / Off"): with the near-school rule Off (cfg.gate false) the map shows only the
    // distance: no faded pins, no Within / Outside the radius wording, every school opens
    const gated = !!cfg.gate;
    const tooltipHtml = (s) => `<b>${esc(s.name)}</b>${distHtml(s)}`
        + (km(s) === null ? '<span class="near-tip-out">Turn on location to see the distance</span>'
            : !gated ? ''
            : inside(s) ? `<span class="near-tip-in">Within the ${esc(fmtM(s.radius_m))} radius</span>` : `<span class="near-tip-out">Outside the ${esc(fmtM(s.radius_m))} radius</span>`);
    const noteHtml = (s) => (km(s) === null
        ? `<div class="near-pop-note is-out"><i class="bi bi-geo-alt"></i> Turn on location to see the distance${gated ? ' and open the school' : ''}.</div>`
        : !gated ? ''
        : inside(s)
            ? `<div class="near-pop-note is-in"><i class="bi bi-check-circle-fill"></i> You are within the ${esc(fmtM(s.radius_m))} radius of this school.</div>`
            : `<div class="near-pop-note is-out"><i class="bi bi-exclamation-circle-fill"></i> You are outside the ${esc(fmtM(s.radius_m))} radius of this school (${esc(fmtKm(km(s)))} away).</div>`);
    // 05-12-2026 (user request "popup like the Map View, Street View and other options"): the Map View's school popup
    // (coloured header, status chip, area, actions) with its icon row: route, Google directions, Google Maps, Street View
    const STATUS = {
        pending: ['Not inspected', 'bi-clock'], inspected: ['Inspected before this week', 'bi-check2-circle'],
        today: ['Inspection day (Today\'s Schools)', 'bi-calendar-check'], week: ['Inspected this week', 'bi-calendar-week'],
        in_progress: ['Your inspection today', 'bi-hourglass-split'], available: ['Taken by another officer', 'bi-person-lock'],
    };
    const popupHtml = (s) => {
        const [label, ico] = STATUS[s.status] || STATUS.pending;
        const tags = s.full
            ? `${s.today ? '<span class="school-tag today">Today&#39;s school</span>' : ''}${(s.tags || []).map((t) => `<span class="school-tag">${esc(t)}</span>`).join('')}`
            : s.failed ? '<span class="text-danger">The details could not be loaded.</span>'
            : '<span class="spinner-border spinner-border-sm" role="status"></span> Loading…';
        const open = !s.full ? '<span class="btn btn-primary btn-sm disabled" aria-disabled="true"><i class="bi bi-clipboard-check"></i>Open</span>'
            : canOpen(s) ? `<a class="btn btn-primary btn-sm" href="${esc(s.url)}"><i class="bi bi-clipboard-check"></i>${s.blocked ? 'Open school' : 'Open &amp; inspect'}</a>`
            : `<span class="btn btn-primary btn-sm disabled" aria-disabled="true" title="${km(s) === null ? 'Turn on location' : 'Outside the verification radius'}"><i class="bi bi-lock"></i>${km(s) === null ? 'Turn on location' : 'Outside the radius'}</span>`;
        return `<div class="map-pop map-pop-school near-pop is-${esc(s.status)}">
            <div class="mp-head"><div class="mp-icon"><i class="bi ${ico}"></i></div>
                <div class="min-w-0"><div class="mp-title">${esc(s.name)}</div><div class="mp-sub">UDISE ${esc(s.udise)}</div></div></div>
            <div class="mp-body">
                <div class="mp-chips"><span class="mp-status st-${esc(s.status)}"><span class="dot st-${esc(s.status)}"></span>${label}</span></div>
                ${s.area ? `<div class="mp-row"><i class="bi bi-geo-alt"></i><span class="min-w-0 text-truncate" title="${esc(s.area)}">${esc(s.area)}</span></div>` : ''}
                ${noteHtml(s)}
                <div class="near-pop-tags">${tags}</div>
                <div class="mp-actions">${open}</div>
                ${directionsPanelHtml(s.lat, s.lng, { compact: true })}
            </div></div>`;
    };
    // icons are shared per status and in / out of the radius (44,000 pins for the State Admin)
    const iconCache = new Map();
    const icon = (s, out) => {
        const k = `${s.status}|${out ? 1 : 0}`;
        if (!iconCache.has(k)) {
            const i = schoolIcon(s.status, '', PIN);
            if (out) i.options.html = i.options.html.replace('class="si-pin', 'class="si-pin is-outside');
            iconCache.set(k, i);
        }
        return iconCache.get(k);
    };
    // faded = outside the radius once the position is known
    const isOut = (s) => gated && directions.position !== null && !inside(s);

    function addPin(s) {
        const out = isOut(s);
        const m = L.marker([s.lat, s.lng], { icon: icon(s, out), title: s.name, keyboard: true, riseOnHover: true, siStatus: s.status, siCluster: s.cluster });
        m.siUdise = s.udise;
        const p = { m, s, out };
        pins.set(s.udise, p);
        return p;
    }
    /** Badges (nearby / pin) for a pin: colour, tags, link. */
    function enrich(full) {
        let p = pins.get(full.udise);
        const s = { ...full, full: true };
        if (!p) { p = addPin(s); if (visible(p)) layer.addLayer(p.m); return p; }
        p.s = s;
        if (p.m.options.siStatus !== s.status) { p.m.options.siStatus = s.status; layer.refreshClusters(p.m); }
        p.out = isOut(s);
        p.m.setIcon(icon(s, p.out));
        repaintPopup(p);
        return p;
    }

    // an open popup redrawn (badges loaded, position moved) gets its icon row wired again
    const repaintPopup = (p) => {
        if (!p.m.isPopupOpen()) return;
        p.m.setPopupContent(popupHtml(p.s));
        bindDirectionsPanel(p.m.getPopup().getElement()?.querySelector('.si-dir'), directions);
    };
    // 05-12-2026: the popup's icon row (route, distance, Street View from the officer's position); re-bound after a refresh
    map.on('popupopen', (e) => bindDirectionsPanel(e.popup.getElement()?.querySelector('.si-dir'), directions));
    // tooltips and popups are made on first use (cheap for 44,000 pins)
    layer.on('mouseover', (e) => {
        if (touch) return;
        const p = pins.get(e.layer.siUdise);
        if (!p) return;
        if (!e.layer.getTooltip()) e.layer.bindTooltip(() => tooltipHtml(pins.get(e.layer.siUdise).s), { direction: 'top', offset: [0, -(PIN + 2)], className: 'si-area-label near-tip' });
        e.layer.openTooltip();
    });
    layer.on('click', async (e) => {
        const p = pins.get(e.layer.siUdise);
        if (!p) return;
        if (!e.layer.getPopup()) e.layer.bindPopup(() => popupHtml(pins.get(e.layer.siUdise).s), { maxWidth: 300, minWidth: 240, className: 'near-popup', autoPanPadding: [16, 16] });
        e.layer.openPopup();
        if (p.s.full) return;
        try {
            const r = await fetch(`${cfg.pin}?${new URLSearchParams({ udise: p.s.udise })}`, { headers: { Accept: 'application/json', 'X-Requested-With': 'XMLHttpRequest' }, credentials: 'same-origin' });
            if (r.status === 401 || r.status === 419) { location.reload(); return; }
            if (!r.ok) throw new Error(String(r.status));
            enrich(await r.json());
        } catch (err) {
            p.s = { ...p.s, failed: true };
            repaintPopup(p);
        }
    });

    /* ---------- search: only the matching pins (name words or UDISE, as SchoolSearch "split") ---------- */
    const norm = (t) => String(t || '').toLowerCase();
    const matches = (s) => {
        if (!query) return true;
        const q = norm(query);
        if (/^\d+$/.test(q)) return s.udise.includes(q);
        const name = norm(s.name);
        return q.split(/\s+/).filter(Boolean).every((w) => name.includes(w)) || s.udise.includes(q);
    };
    const visible = (p) => matches(p.s);
    function applyFilter() {
        layer.clearLayers();
        layer.addLayers([...pins.values()].filter(visible).map((p) => p.m));
    }

    /* ---------- the area counts above the map ---------- */
    function renderCounts() {
        if (!countsBox || !area) return;
        // 04-12-2026 (later, user request): one card only, the total schools, with how many have a blank Lat / Long
        const c = area.counts;
        const blank = c.no_location || 0;
        // 04-12-2026 (user request): shown on top, beside the "Find a school" title (the space there was unused)
        countsBox.innerHTML = `<div class="near-total" data-stat="schools">
            <span class="near-total-icon"><i class="bi bi-building"></i></span>
            <span class="near-total-body"><b>${num(c.schools)}</b><span>Total schools</span></span>
            <span class="near-total-blank${blank ? ' is-warn' : ''}" data-stat="no_location" title="Schools without latitude / longitude are counted but not drawn on the map"><b>${num(blank)}</b><span>Lat/Long Not Available</span></span></div>`;
        countsBox.hidden = false;
    }

    /** Me + the closest pins (a search: every nearest match); before the position: the boundary or every pin. */
    function frame() {
        const p = directions.position;
        if (!p) {
            const shown = [...pins.values()].filter(visible);
            if (query && shown.length) map.fitBounds(L.latLngBounds(shown.map(({ s }) => [s.lat, s.lng])), { padding: [36, 36], maxZoom: 16 });
            else if (outlineBounds?.isValid()) map.fitBounds(outlineBounds, { padding: [20, 20], maxZoom: 11 });
            else if (shown.length) map.fitBounds(L.latLngBounds(shown.map(({ s }) => [s.lat, s.lng])), { padding: [20, 20], maxZoom: 13 });
            return;
        }
        const pts = [p, ...(query ? near : near.slice(0, 12)).map((s) => [s.lat, s.lng])];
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
        const all = area ? `All ${num(area.total)} schools of your area are on the map. ` : '';
        if (!gated) return [`${all}Nearest school: <b>${fmtKm(d.nearest_km)}</b> away. ${hint}`, 'ok']; // no distance rule
        if (d.within) return [`${all}<b>${n(d.within, 'school', 'schools')}</b> within the ${r} radius · nearest ${fmtKm(d.nearest_km)}. ${hint}`, 'ok'];
        return [`${all}You are outside the ${r} radius of every school. Nearest school: <b>${fmtKm(d.nearest_km)}</b> away. ${hint}`, 'warn'];
    }
    const noPositionText = () => (area
        ? `All ${num(area.total)} schools of your area are on the map. Turn on location to see the nearest${gated ? ' and open a school' : ''}.`
        : 'Finding your location…');

    /** Every school of the area (once). */
    async function loadArea() {
        try {
            const r = await fetch(cfg.areaPins, { headers: { Accept: 'application/json', 'X-Requested-With': 'XMLHttpRequest' }, credentials: 'same-origin' });
            if (r.status === 401 || r.status === 419) { location.reload(); return; }
            if (!r.ok) throw new Error(String(r.status));
            area = await r.json();
            const keep = new Map(pins); // nearest schools that arrived first keep their badges
            pins.clear();
            area.schools.forEach(([name, udise, lat, lng, st, cluster]) => {
                const had = keep.get(udise);
                if (had) { had.m.options.siCluster = cluster; pins.set(udise, had); }
                else addPin({ name, udise, lat, lng, status: ST[st] || 'pending', radius_m: area.radius_m, full: false, cluster });
            });
            applyFilter();
            renderCounts();
            if (!directions.position) { frame(); say(noPositionText(), 'muted'); }
        } catch (e) {
            if (!directions.position) say('The schools of your area could not be loaded. Check the connection and reload the page.', 'error');
        }
    }

    /** The nearest schools with their badges (and the list below, nearest first). */
    async function load() {
        const pos = directions.position;
        if (!pos) return;
        ctrl?.abort();
        ctrl = new AbortController();
        fetchedAt = pos;
        // 03-12-2026: the list below the map reloads nearest first (schools/index.blade.php listens)
        document.dispatchEvent(new CustomEvent('find:near', { detail: { lat: pos[0].toFixed(4), lng: pos[1].toFixed(4) } }));
        say('Looking for schools near you…');
        try {
            const q = new URLSearchParams({ lat: pos[0].toFixed(6), lng: pos[1].toFixed(6) });
            if (query) q.set('q', query);
            const r = await fetch(`${cfg.nearby}?${q}`, { headers: { Accept: 'application/json', 'X-Requested-With': 'XMLHttpRequest' }, credentials: 'same-origin', signal: ctrl.signal });
            if (r.status === 401 || r.status === 419) { location.reload(); return; }
            if (r.status === 429) throw Object.assign(new Error('busy'), { busy: true });
            if (!r.ok) throw new Error(String(r.status));
            const d = await r.json();
            near = d.schools;
            near.forEach(enrich);
            frame();
            say(...summary(d));
        } catch (e) {
            if (e.name === 'AbortError') return;
            fetchedAt = null;
            if (!navigator.onLine || e instanceof TypeError) say('No internet connection. The nearest schools could not be loaded. Check the connection and press My location.', 'error');
            else if (e.busy) say('Too many requests. Wait a minute, then press My location.', 'error');
            else say('The nearest schools could not be loaded (server error). Please try again with My location.', 'error');
        }
    }

    /** Faded or not: only the pins that changed side of the radius get a new icon. */
    function refreshPins() {
        pins.forEach((p) => {
            const out = isOut(p.s);
            if (out !== p.out) { p.out = out; p.m.setIcon(icon(p.s, out)); }
            if (p.m.isTooltipOpen?.()) p.m.setTooltipContent(tooltipHtml(p.s));
            repaintPopup(p);
        });
    }

    let lastRefresh = null;
    directions.onChange((pos) => {
        clearTimeout(waitTimer);
        clearTimeout(retryTimer);
        // load when the position first arrives or after moving more than 1 km
        if (!fetchedAt || haversineKm(fetchedAt, pos) > 1) load();
        // the fading and the Within radius count follow every move of more than about 20 m
        if (!lastRefresh || haversineKm(lastRefresh, pos) > 0.02) { lastRefresh = pos; refreshPins(); renderCounts(); }
    });

    /* ---------- live location: tried again quietly until it works ---------- */
    const retry = () => {
        clearTimeout(retryTimer);
        retryTimer = setTimeout(() => { if (!directions.position) directions.start({ centre: false, quiet: true }); }, 30000);
    };
    // blocked, HTTPS, GPS off / timeout: the schools stay on the map; the line says why
    directions.onError(({ message }) => {
        clearTimeout(waitTimer);
        say(`<i class="bi bi-exclamation-triangle-fill"></i> ${esc(message)} The schools of your area stay on the map; the location is tried again every 30 seconds.`, 'warn');
        retry();
    });
    document.addEventListener('visibilitychange', () => {
        if (document.visibilityState === 'visible' && !directions.position) directions.start({ centre: false, quiet: true });
    });
    navigator.permissions?.query({ name: 'geolocation' }).then((perm) => {
        perm.onchange = () => { if (perm.state === 'granted' && !directions.position) directions.start({ centre: false }); };
    }).catch(() => {});

    const locate = () => {
        if (directions.position) {
            if (!fetchedAt) load(); else frame();
            return;
        }
        say(area ? noPositionText() : 'Finding your location…', area ? 'muted' : '');
        directions.start({ centre: !query });
        clearTimeout(waitTimer);
        waitTimer = setTimeout(() => {
            if (!directions.position) { say('Your location could not be found yet. Turn on GPS / location services and allow location for this site. It is tried again every 30 seconds.', 'warn'); retry(); }
        }, 20000);
    };

    /*
     * 01-12-2026: the list below the map. Outside a school's verification radius (data-radius, Coverage settings) its
     * card does not open; before the location is known no card opens; schools without a map location never do (no
     * distance). Today's Schools (data-today) follow the same rule on this page (user decision); they still open
     * from the Today's Schools page. The server checks the start again (StartRadius).
     */
    const results = document.getElementById('find-results');
    function gateCard(a, state, note) {
        const box = a.querySelector('[data-school-gate]');
        if (state === 'locked') {
            if (!a.dataset.href) a.dataset.href = a.getAttribute('href');
            a.removeAttribute('href');
            a.classList.add('is-gated');
            a.setAttribute('aria-disabled', 'true');
            a.setAttribute('role', 'link');
            a.tabIndex = -1;
        } else {
            if (a.dataset.href) a.setAttribute('href', a.dataset.href);
            a.classList.remove('is-gated');
            a.removeAttribute('aria-disabled');
            a.removeAttribute('tabindex');
        }
        if (box) {
            box.hidden = !note;
            box.className = `school-gate is-${state}`;
            box.innerHTML = note || '';
        }
    }
    function gateList() {
        if (!cfg.gate || !results) return;
        const p = directions.position;
        results.querySelectorAll('[data-school-card]').forEach((a) => {
            // 10-12-2026 (round 6): a CRCC opens it; their GPS becomes its location when they start (SchoolLocationCapture)
            if (!a.dataset.lat && cfg.capture) { gateCard(a, 'ok', '<i class="bi bi-geo-alt"></i> No location yet · saved when you start'); return; }
            if (!a.dataset.lat) { gateCard(a, 'locked', '<i class="bi bi-lock"></i> Lat/Long Not Available'); return; } // locked too (user decision)
            if (!p) { gateCard(a, 'locked', '<i class="bi bi-lock"></i> Turn on location to open'); return; }
            const d = haversineKm(p, [Number(a.dataset.lat), Number(a.dataset.lng)]);
            const r = Number(a.dataset.radius);
            if (d * 1000 <= r) gateCard(a, 'ok', `<i class="bi bi-check-circle"></i> ${esc(fmtKm(d))} away · within ${esc(fmtM(r))}`);
            else gateCard(a, 'locked', `<i class="bi bi-lock"></i> Outside the ${esc(fmtM(r))} radius · ${esc(fmtKm(d))} away`);
        });
    }
    results?.addEventListener('click', (e) => {
        const a = e.target.closest('[data-school-card].is-gated');
        if (!a) return;
        e.preventDefault();
        window.toast?.(!a.dataset.lat
            ? 'This school has no map location in the School Master, so it cannot be opened from here. Ask the State Administrator to add its location.'
            : directions.position
            ? `You are outside this school's verification radius. Go to the school to open it${a.dataset.today ? ', or open it from Today\'s Schools' : ''}.`
            : `Turn on location first: a school opens here only inside its verification radius${a.dataset.today ? ' (or open it from Today\'s Schools)' : ''}.`, 'warning');
    });
    if (results) new MutationObserver(gateList).observe(results, { childList: true }); // live search and pages
    directions.onChange(() => gateList());
    gateList();

    // the Find School search (schools/index.blade.php) tells the map what is being searched
    document.addEventListener('find:search', (e) => {
        const q = String(e.detail?.q || '').trim();
        if (q === query) return;
        query = q;
        applyFilter();
        if (directions.position) load(); else frame();
    });
    window.addEventListener('offline', () => { if (!directions.position) say('No internet connection. Check the connection, then press My location.', 'error'); });

    document.getElementById('nearLocate')?.addEventListener('click', locate);
    loadArea();
    locate();
}
