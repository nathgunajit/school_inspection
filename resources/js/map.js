/*
 * Interactive Map View (New Module 1).
 * Leaflet + OpenStreetMap, bundled by Vite. One level is loaded at a time
 * (districts → blocks → clusters → schools), so it stays light on slow connections.
 */
import L from './leaflet-global';
import 'leaflet/dist/leaflet.css';
import 'leaflet.markercluster';
import 'leaflet.markercluster/dist/MarkerCluster.css';
import 'leaflet.heat'; // 04-12-2026: heat map of the schools (extends the global L like markercluster)
import { createMap, schoolIcon, officeIcon, OFFICE, haversineKm, fmtKm, esc, coverageClass, coverageColors, fitTo, drawDistrictOutline, createDirections, directionsPanelHtml, bindDirectionsPanel, bindGroupTips } from './map-common';

const el = document.getElementById('map');
if (el) {
    const cfg = JSON.parse(el.dataset.config);
    const start = JSON.parse(el.dataset.start);
    const map = createMap(el, cfg);

    /* ---- 04-12-2026 (user request "attractive layer"): base maps (Street / Light / Satellite / Terrain), from the panel
       buttons or the layer control on the map; the choice is remembered in localStorage si-map-base-v2 ---- */
    const bases = {};
    Object.entries(cfg.layers || {}).forEach(([key, l]) => {
        // 04-12-2026 (later): Google layers use the subdomains mt0–mt3 (Leaflet's default is a, b, c)
        const base = L.tileLayer(l.url, { maxZoom: l.maxZoom || 18, maxNativeZoom: l.maxZoom || 18, attribution: l.attribution, crossOrigin: true, zIndex: 1,
            ...(l.subdomains ? { subdomains: l.subdomains } : {}) });
        bases[key] = l.labels ? L.layerGroup([base, L.tileLayer(l.labels, { maxZoom: l.maxZoom || 18, zIndex: 2 })]) : base;
    });
    const baseKeys = Object.keys(bases);
    let baseNow = null;
    const paintBase = (key) => {
        document.querySelectorAll('[data-map-layer]').forEach((b) => {
            const on = b.dataset.mapLayer === key;
            b.classList.toggle('active', on);
            b.setAttribute('aria-pressed', on ? 'true' : 'false');
        });
        // the Layers button shows the current base map's picture
        const thumb = document.querySelector('[data-layer-thumb]');
        if (thumb) thumb.parentElement.className = `map-layers-fab ml-${key}`;
    };
    const baseChosen = (key) => {
        baseNow = key;
        paintBase(key);
        try { localStorage.setItem('si-map-base-v2', key); } catch { /* private mode */ }
    };
    const setBase = (key) => {
        if (!bases[key] || key === baseNow) return;
        if (baseNow) map.removeLayer(bases[baseNow]);
        bases[key].addTo(map);
        baseChosen(key);
    };
    if (baseKeys.length) {
        let saved = null;
        try { saved = localStorage.getItem('si-map-base-v2'); } catch { /* private mode */ }
        // 05-12-2026 (user request): Terrain by default (cfg.defaultLayer, else OpenTopoMap); the key became si-map-base-v2 so
        // everyone opens on Terrain once, then their own choice is remembered again
        const first = [saved, cfg.defaultLayer, 'terrain'].find((k) => k && bases[k]) || baseKeys[0];
        bases[first].addTo(map);
        baseNow = first;
        paintBase(first);
        document.querySelectorAll('[data-map-layer]').forEach((b) => b.addEventListener('click', () => setBase(b.dataset.mapLayer)));
    }

    /* ---- 04-12-2026 (later, user request): the Layers button on the map opens the base maps (Google first), the Heat
       map and the Assam layer; closes on a click outside or Esc ---- */
    const layersBox = document.getElementById('mapLayers');
    const layersPop = document.getElementById('mapLayersPop');
    const layersBtn = document.getElementById('mapLayersBtn');
    const showLayers = (open) => {
        if (!layersPop) return;
        layersPop.hidden = !open;
        layersBtn.setAttribute('aria-expanded', open ? 'true' : 'false');
        layersBox.classList.toggle('is-open', open);
    };
    if (layersBox) {
        L.DomEvent.disableClickPropagation(layersBox);
        L.DomEvent.disableScrollPropagation(layersBox);
        layersBtn.addEventListener('click', () => showLayers(layersPop.hidden));
        layersBox.querySelector('[data-layers-close]')?.addEventListener('click', () => showLayers(false));
        document.addEventListener('click', (e) => { if (!layersPop.hidden && !layersBox.contains(e.target)) showLayers(false); });
        document.addEventListener('keydown', (e) => { if (e.key === 'Escape' && !layersPop.hidden) { showLayers(false); layersBtn.focus(); } });
    }

    // 25-11-2026: /map#mapCard (the dashboard's Map view button) opens with the map in view
    const showMap = (smooth = true) => {
        window.bootstrap?.Offcanvas.getInstance(document.getElementById('mapFilters'))?.hide();
        document.getElementById('mapCard')?.scrollIntoView({ behavior: smooth ? 'smooth' : 'auto', block: 'start' });
        setTimeout(() => { map.invalidateSize(); el.focus({ preventScroll: true }); }, smooth ? 450 : 50);
    };
    if (location.hash === '#mapCard') showMap(false);
    const areaLayer = L.layerGroup().addTo(map);
    // 23-11-2026: zoomed out, grouped schools show a school icon with the count (coloured by the main status / average rating)
    const schoolLayer = L.markerClusterGroup({
        showCoverageOnHover: false, maxClusterRadius: 45, disableClusteringAtZoom: 16,
        iconCreateFunction: (cluster) => clusterIcon(cluster.getAllChildMarkers(), cluster.getChildCount()),
    }).addTo(map);
    const directions = createDirections(map, cfg); // V6 Module 8: My location, distance and road route
    let boundaries = null;
    const geo = { state: null, districts: null };
    // 26-11-2026 performance: the district polygons (about 186 KB) are needed only in the state-wide view, so they are
    // fetched the first time that view is drawn (officers below the State never download them)
    let districtsLoading = null;
    const loadDistricts = () => (districtsLoading ??= cfg.geojson?.districts
        ? getJson(cfg.geojson.districts).then((d) => { geo.districts = d; }).catch(() => { geo.districts = null; })
        : Promise.resolve());
    let stateLayer = null;
    let outline = null; // V6 Module 7: { url, layer, bounds } of the district in view
    let current = { ...start };
    let lastRows = [];
    const markers = new Map();
    // 23-11-2026: District / Block offices, drawn above the schools, with distances in the school popups
    map.createPane('offices').style.zIndex = 645; // 04-12-2026 (later): on top of every pin and group, below tooltips (650)
    const officeLayer = L.layerGroup().addTo(map);
    let offices = [];
    const officeOf = (type, id) => offices.find((o) => o.type === type && o.id === id);

    const $ = (id) => document.getElementById(id);
    // 04-12-2026 (user request): + LAC, status (inspected / pending) and No internet only
    // 04-12-2026 (later): Status is a segmented control (radios mfStatus)
    const statusVal = () => document.querySelector('input[name="mfStatus"]:checked')?.value || '';
    const setStatus = (v) => { const r = document.querySelector(`input[name="mfStatus"][value="${v}"]`); if (r) r.checked = true; };
    const filters = () => ({ from: $('fFrom').value, to: $('fTo').value, officer: $('fOfficer').value,
        ac: $('fAc')?.value, status: statusVal(), nonet: $('fNoNet')?.checked ? 1 : null });
    const qs = (o) => new URLSearchParams(Object.fromEntries(Object.entries(o).filter(([, v]) => v !== null && v !== '' && v !== undefined))).toString();
    const loading = (on) => $('mapLoading').classList.toggle('d-none', !on);
    const fmt = (n) => Number(n || 0).toLocaleString('en-IN');
    const nextLevel = { district: 'block', block: 'cluster', cluster: 'school' };
    const levelName = { district: 'District', block: 'Block', cluster: 'Cluster', school: 'School', ac: 'LAC' };
    // V6 Module 9: school ratings
    let colourBy = document.querySelector('input[name="colourBy"]:checked')?.value || 'status'; // V13: ?colour=rating from the Rating Report
    const showRating = cfg.showRating !== false; // Modification V9: ratings hidden unless RATING_DISPLAY=true
    const pct = (v) => `${Number(v).toFixed(1).replace(/\.0$/, '')}%`;
    const ratingPill = (r) => (r ? `<span class="rating-pill rating-${esc(r.color || 'none')}">${pct(r.score ?? r.avg)} · ${esc(r.band || '')}</span>` : '');
    // 28-11-2026: one small standard size for every Map View marker
    const PIN = 24; const AREA = 26; const GROUP = 30; const OFFICE_PX = 28; // 04-12-2026 (later, user request): offices larger with the HQ / B badge, clearly on top
    const pinBox = { iconSize: [PIN, PIN + 8], iconAnchor: [PIN / 2, PIN + 6], popupAnchor: [0, -(PIN + 2)] };
    const ratingIcon = (r) => L.divIcon({ className: '', ...pinBox,
        html: `<span class="si-pin rt-${esc(r?.color || 'none')}" style="--pin:${PIN}px">${r ? `<b>${Math.round(r.score)}</b>` : '<i class="bi bi-dash"></i>'}</span>` });
    // 28-11-2026: internet connectivity (ConnectivitySurvey): 'no' = no internet, 'ok' = available, null = not surveyed
    const NET = { no: { label: 'No internet', icon: 'bi-wifi-off', cls: 'net-no' }, ok: { label: 'Internet OK', icon: 'bi-wifi', cls: 'net-ok' }, none: { label: 'Not surveyed', icon: 'bi-question-lg', cls: 'net-none' } };
    const netOf = (s) => NET[s?.net?.state || 'none'];
    const netIcon = (s) => L.divIcon({ className: '', ...pinBox,
        html: `<span class="si-pin ${netOf(s).cls}" style="--pin:${PIN}px"><i class="bi ${netOf(s).icon}"></i></span>` });
    const netPill = (s) => `<span class="net-pill ${netOf(s).cls}"><i class="bi ${netOf(s).icon}"></i>${netOf(s).label}</span>`;
    // an area: red when half or more of the surveyed schools have no internet, orange from a quarter, green below, grey when none surveyed
    const netColors = (n) => {
        if (!n || n.no_pct === null || n.no_pct === undefined) return { fillColor: '#94a3b8', color: '#64748b' };
        return n.no_pct >= 50 ? { fillColor: '#d93025', color: '#a8231b' } : n.no_pct >= 25 ? { fillColor: '#f39223', color: '#c96f0c' } : { fillColor: '#1e9b4b', color: '#167a3a' };
    };
    // 28-11-2026: an area (district / block / cluster) is a round icon in its coverage / internet colour, no text
    const areaIcon = (colour) => L.divIcon({ className: '', iconSize: [AREA, AREA], iconAnchor: [AREA / 2, AREA / 2],
        html: `<span class="si-area-pin" style="--c:${esc(colour)};width:${AREA}px;height:${AREA}px"><i class="bi bi-buildings"></i></span>` });
    const areaColors = (r) => (colourBy === 'net' ? netColors(r.net) : coverageColors(r.coverage));
    const pinIcon = (s) => (colourBy === 'rating' ? ratingIcon(s.rating) : colourBy === 'net' ? netIcon(s) : schoolIcon(s.status, '', PIN));

    function clusterIcon(children, count) {
        let cls;
        if (colourBy === 'rating') {
            const rated = children.map((m) => m.options.siRating).filter(Boolean);
            const avg = rated.length ? rated.reduce((a, r) => a + Number(r.score || 0), 0) / rated.length : null;
            // the band of the school closest to the average score
            const near = avg === null ? null : rated.reduce((b, r) => (Math.abs(r.score - avg) < Math.abs(b.score - avg) ? r : b));
            cls = `rt-${near?.color || 'none'}`;
        } else if (colourBy === 'net') {
            const n = {};
            children.forEach((m) => { const k = m.options.siNet || 'none'; n[k] = (n[k] || 0) + 1; });
            cls = NET[Object.keys(n).sort((a, b) => n[b] - n[a])[0] || 'none'].cls;
        } else {
            const n = {};
            children.forEach((m) => { const s = m.options.siStatus || 'pending'; n[s] = (n[s] || 0) + 1; });
            cls = `st-${Object.keys(n).sort((a, b) => n[b] - n[a])[0] || 'pending'}`;
        }
        // 28-11-2026: one standard size for every group; the count is in the badge
        return L.divIcon({
            className: '', iconSize: [GROUP, GROUP], iconAnchor: [GROUP / 2, GROUP / 2],
            html: `<span class="si-cluster si-cluster-std ${cls}"><i class="bi bi-building"></i><b>${count.toLocaleString('en-IN')}</b></span>`,
        });
    }

    async function getJson(url) {
        const r = await fetch(url, { headers: { Accept: 'application/json', 'X-Requested-With': 'XMLHttpRequest' }, credentials: 'same-origin' });
        if (!r.ok) {
            let msg = 'Could not load the map data.';
            try { msg = (await r.json()).message || msg; } catch (e) { /* not JSON */ }
            throw new Error(msg);
        }
        return r.json();
    }

    // 04-12-2026 (later, user request): an LAC crosses district borders, so once one is picked (or the map is
    // grouped LAC-wise) no district lines are drawn: no polygons, no dashed lines, no district outline
    const lacMode = () => !!$('fAc')?.value || current.level === 'ac';

    async function load(level, parent, focusSchool = null) {
        loading(true);
        try {
            const data = level === 'school'
                ? await getJson(cfg.urls.schools + '?' + qs({ cluster: parent, ...filters() }))
                : await getJson(cfg.urls.areas.replace('__L__', level) + '?' + qs({ parent, ...filters() }));
            current = { level, parent };
            lastRows = data.rows;
            const g = $(level === 'ac' ? 'fGroupAc' : 'fGroupArea'); if (g) g.checked = true; // 04-12-2026: Group by follows the view
            offices = data.offices || [];
            renderStats(data.totals);
            renderCrumbs(data.breadcrumb, level);
            level === 'school' ? renderSchools(data.rows, focusSchool) : renderAreas(data.rows, level);
            paintDistrictLines();
            renderOffices();
            renderTable(data.rows, level); // 26-11-2026: the report list below the map
            syncSelects(data.breadcrumb);
            crumbsNow = data.breadcrumb;
            if (focusSchool === null) picked = null; // a school chip only for the school picked in the search
            renderChips();
            syncOutline(data.outline || null, level);
            refreshHeat(data.totals?.schools ?? data.rows.length);
        } catch (e) {
            window.toast?.(e.message, 'danger');
        } finally {
            loading(false);
        }
    }

    /**
     * V6 Module 7: outline the district being viewed (from its KML), greying the land outside it.
     * The district view (its blocks) zooms to the outline; deeper levels keep their own zoom.
     */
    // 04-12-2026 (later, user request "filter the district, block and LAC then display the district"): the district
    // area(s) to outline: a chosen LAC at district level → its district(s); otherwise the server's outline (District →
    // blocks, Block → clusters, Cluster → schools); none for the state view and the LAC-wise list
    function outlineUrls(dataOutline, level) {
        const ac = $('fAc')?.selectedOptions?.[0];
        if (level === 'district' && ac?.value) {
            const ids = (ac.dataset.districts || '').split(',').filter(Boolean).map(Number);
            return [...new Set(ids.map((id) => districtOutline.get(id)).filter(Boolean))];
        }
        return level === 'ac' || !dataOutline ? [] : [dataOutline];
    }

    async function syncOutline(dataOutline, level) {
        const urls = outlineUrls(dataOutline, level);
        const key = urls.join('|') || null;
        if (outline && outline.url !== key) { map.removeLayer(outline.layer); outline = null; }
        if (key && !outline) {
            // one district: the land outside it greyed; an LAC across districts: lines only (masks would grey each other)
            const parts = (await Promise.all(urls.map((u) => drawDistrictOutline(map, u, { mask: urls.length === 1 })))).filter(Boolean);
            if (!parts.length) return;
            if (current.level !== level || outlineUrls(dataOutline, level).join('|') !== key) { parts.forEach((p) => map.removeLayer(p.layer)); return; } // the user moved on meanwhile
            const layer = L.featureGroup(parts.map((p) => p.layer)).addTo(map); // already on the map: only grouped, so one removeLayer clears them
            const bounds = L.latLngBounds(parts[0].bounds.getSouthWest(), parts[0].bounds.getNorthEast());
            parts.slice(1).forEach((p) => bounds.extend(p.bounds));
            outline = { url: key, layer, bounds };
            outline.layer.bringToBack();
            boundaries?.bringToBack();
        }
        // the whole district in view: a District pick (its blocks), a Block pick (its clusters) or an LAC pick
        if (outline && (level === 'block' || level === 'cluster' || (level === 'district' && $('fAc')?.value))) {
            const pts = [...markers.values()].map((m) => m.getLatLng());
            const box = L.latLngBounds(outline.bounds.getSouthWest(), outline.bounds.getNorthEast()); // a copy: extend() mutates
            if (pts.length) box.extend(L.latLngBounds(pts));
            map.fitBounds(box, { padding: [20, 20], maxZoom: 11 });
        }
    }

    // 04-12-2026 (user request): the schools with a blank Lat / Long as a clear badge above the map (0 too)
    function showNoGps(n, title) {
        const el = $('mapNoGps');
        if (!el) return;
        el.innerHTML = `<i class="bi bi-geo-alt"></i>No Lat/Long: <b>${fmt(n)}</b>`;
        el.title = title;
        el.classList.toggle('is-zero', !n);
        el.hidden = false;
    }

    function renderStats(t) {
        // Modification V8 item 2: the colour key above the map carries the counts (26-11-2026: the count tiles were removed)
        const key = (k, v) => { const n = document.querySelector(`[data-key="${k}"]`); if (n) n.textContent = fmt(v); };
        key('inspected', t.inspected);
        key('in_progress', t.in_progress || 0);
        key('pending', t.pending);
        key('net_no', t.net_no || 0); // 28-11-2026: internet connectivity
        key('net_ok', t.net_ok || 0);
        key('net_unknown', t.net_unknown || 0);
        const cov = document.querySelector('[data-key="coverage"]');
        if (cov) cov.textContent = `${t.coverage ?? 0}% of ${fmt(t.schools)}`;
        const day = (v) => (v ? new Date(`${v}T00:00:00`).toLocaleDateString('en-IN', { day: '2-digit', month: 'short' }) : '');
        // 04-12-2026 (later): no dates = all time
        $('mapKeyPeriod').innerHTML = `<i class="bi bi-calendar3"></i>${!$('fFrom').value && !$('fTo').value ? 'All time'
            : `${$('fFrom').value ? day($('fFrom').value) : 'Start'} – ${$('fTo').value ? day($('fTo').value) : 'Today'}`}`;
        noGpsCount = t.no_gps || 0;
        showNoGps(noGpsCount, 'Schools of this area without latitude / longitude: counted but not drawn on the map');
    }

    function renderCrumbs(crumbs, level) {
        const ol = $('mapCrumbs');
        ol.innerHTML = '';
        crumbs.forEach((c, i) => {
            const li = document.createElement('li');
            li.className = 'breadcrumb-item';
            const last = i === crumbs.length - 1;
            const order = ['district', 'block', 'cluster', 'school'];
            // areas above the user's own jurisdiction are shown but not clickable
            if (last || order.indexOf(c.level) < order.indexOf(start.level)) {
                li.classList.add('active');
                li.textContent = c.name;
            } else {
                const a = document.createElement('a');
                a.href = '#';
                a.textContent = c.name;
                a.addEventListener('click', (e) => { e.preventDefault(); load(c.level, c.parent); });
                li.appendChild(a);
            }
            ol.appendChild(li);
        });
        const tail = document.createElement('li');
        tail.className = 'breadcrumb-item text-muted';
        tail.textContent = level === 'school' ? 'Schools' : `${levelName[level]}s`;
        ol.appendChild(tail);
    }

    // Modification V8 item 1: popups with a coloured header, count tiles and clear actions
    function areaPopup(r, level) {
        const cov = Math.max(0, Math.min(100, Number(r.coverage) || 0));
        return `<div class="map-pop map-pop-area">
            <div class="mp-head"><div class="mp-icon"><i class="bi bi-diagram-3"></i></div>
                <div class="min-w-0"><div class="mp-title">${esc(r.label ?? r.name)}</div><div class="mp-sub">${levelName[level]}</div></div></div>
            <div class="mp-body">
                <div class="mp-tiles">
                    <div class="mp-tile st-inspected"><b>${fmt(r.inspected)}</b><span>Inspected</span></div>
                    <div class="mp-tile st-in_progress"><b>${fmt(r.in_progress)}</b><span>In progress</span></div>
                    <div class="mp-tile st-pending"><b>${fmt(r.pending)}</b><span>Not inspected</span></div>
                </div>
                <div class="mp-cov"><div class="d-flex justify-content-between"><span>${fmt(r.schools)} schools</span><b>${r.coverage} % covered</b></div>
                    <div class="mp-bar"><span class="${coverageClass(cov)}" style="width:${cov}%"></span></div></div>
                ${showRating && r.rating ? `<div class="mp-row"><i class="bi bi-star-half"></i><span>Rating</span><span class="ms-auto">${ratingPill(r.rating)}</span></div>` : ''}
                ${r.net?.no ? `<div class="mp-row"><i class="bi bi-wifi-off"></i><span>No internet</span><b class="ms-auto text-danger">${fmt(r.net.no)}</b></div>` : ''}
                <button type="button" class="btn btn-primary btn-sm w-100 mt-2" data-drill="${r.id}"><i class="bi bi-zoom-in"></i>${level === 'ac' ? 'Show this LAC' : `Open ${levelName[nextLevel[level]].toLowerCase()}s`}</button>
            </div></div>`;
    }

    function renderAreas(rows, level) {
        if (level === 'district' && !geo.districts && cfg.geojson?.districts) { // 04-12-2026: also when the Assam layer started the download
            loadDistricts().then(() => { if (geo.districts && current.level === 'district' && colourBy !== 'net') renderAreas(rows, level); }); // never over the Internet pins
        }
        schoolLayer.clearLayers();
        areaLayer.clearLayers();
        markers.clear();
        if (boundaries) { map.removeLayer(boundaries); boundaries = null; }
        if (colourBy === 'net') return; // 28-11-2026: Internet shows no districts / area icons, only the school pins (renderNetPins)
        const pts = [];

        // District polygons (from `php artisan map:boundaries`), coloured by the coverage of the matching District Master row
        let matched = null;
        if (level === 'district' && geo.districts && !lacMode()) {
            const norm = (v) => String(v ?? '').toLowerCase().replace(/[^a-z0-9]/g, '');
            const byCode = new Map(rows.map((r) => [String(r.code), r]));
            const byName = new Map(rows.map((r) => [norm(r.name), r]));
            // V6 Module 7: a District Master row linked to a KML outline (boundary_name) wins over name matching
            const byBoundary = new Map(rows.filter((r) => r.boundary).map((r) => [norm(r.boundary), r]));
            const find = (p) => {
                const n = norm(p.name ?? p.district);
                return byBoundary.get(n) || byCode.get(String(p.code ?? p.district_code ?? '')) || byName.get(n)
                    || (n.length >= 5 ? rows.find((r) => norm(r.name).startsWith(n) || n.startsWith(norm(r.name))) : undefined);
            };
            matched = L.featureGroup();
            boundaries = L.geoJSON(geo.districts, {
                style: (f) => {
                    const r = find(f.properties);
                    // 04-12-2026 (later, user request): a clean map: outline with a faint tint (no red layer); the
                    // coverage colour shows on hover and on the area pins
                    return r ? { ...areaColors(r), color: '#475569', weight: 0.8, opacity: 0.6, fillOpacity: 0.06 }
                        : { fillColor: '#94a3b8', color: '#94a3b8', weight: 0.6, fillOpacity: 0.04 };
                },
                onEachFeature: (f, layer) => {
                    const r = find(f.properties);
                    layer.bindTooltip(esc(f.properties.name), { sticky: true, className: 'si-area-label' });
                    if (r) {
                        layer.on('mouseover', () => layer.setStyle({ fillOpacity: 0.3 }));
                        layer.on('mouseout', () => layer.setStyle({ fillOpacity: 0.06 }));
                    }
                    if (r) { layer.bindPopup(areaPopup(r, level)); matched.addLayer(L.polygon(layer.getLatLngs())); }
                },
            }).addTo(map);
            boundaries.bringToBack();
        }
        rows.forEach((r) => {
            if (r.lat === null || r.lng === null) return;
            // 28-11-2026: icons only; the name / figures show on hover (tooltip) and the details on click (popup)
            const m = L.marker([r.lat, r.lng], { icon: areaIcon(areaColors(r).fillColor), alt: r.label ?? r.name, riseOnHover: true })
                .bindTooltip(colourBy === 'net' && r.net
                    ? `${esc(r.label ?? r.name)} · ${fmt(r.net.no)} of ${fmt(r.net.no + r.net.ok)} surveyed: no internet`
                    : `${esc(r.label ?? r.name)} · ${fmt(r.inspected)} of ${fmt(r.schools)} inspected (${r.coverage} %)${r.rating ? ` · ★ ${pct(r.rating.avg)}` : ''}`,
                { direction: 'top', offset: [0, -AREA / 2], className: 'si-area-label' })
                .bindPopup(areaPopup(r, level), { offset: [0, -AREA / 2 + 6] });
            m.addTo(areaLayer);
            markers.set(r.id, m);
            pts.push([r.lat, r.lng]);
        });
        // the whole state at district level when the outline is available, otherwise the areas drawn
        if (level === 'district' && stateLayer) fitTo(map, stateLayer.getBounds(), cfg);
        else if (pts.length) fitTo(map, matched && matched.getLayers().length ? matched.getBounds().extend(L.latLngBounds(pts)) : pts, cfg);
        else fitTo(map, stateLayer ? stateLayer.getBounds() : [], cfg);
    }

    /* ---- 23-11-2026: District / Block offices ---- */
    const officeName = (o) => OFFICE[o.type].name;
    const schoolPts = () => (current.level === 'school' ? lastRows.filter((s) => s.lat !== null && s.lng !== null) : []);

    function officePopup(o) {
        const pts = schoolPts().filter((s) => (o.type === 'district' ? s.district_id === o.id : s.block_id === o.id))
            .map((s) => ({ s, km: haversineKm([o.lat, o.lng], [s.lat, s.lng]) })).sort((a, b) => a.km - b.km);
        const span = pts.length
            ? `<div class="mp-row"><i class="bi bi-rulers"></i><span>${fmt(pts.length)} schools · ${fmtKm(pts[0].km)} – ${fmtKm(pts[pts.length - 1].km)} away</span></div>`
            : '';
        return `<div class="map-pop map-pop-office office-${o.type}">
            <div class="mp-head"><div class="mp-icon"><i class="bi ${OFFICE[o.type].icon}"></i></div>
                <div class="min-w-0"><div class="mp-title">${esc(officeName(o))}</div><div class="mp-sub">${esc(o.label)}</div></div></div>
            <div class="mp-body">
                ${o.address ? `<div class="mp-row"><i class="bi bi-signpost"></i><span>${esc(o.address)}</span></div>` : ''}
                ${span}
                ${directionsPanelHtml(o.lat, o.lng, { compact: true })}
            </div></div>`;
    }

    function renderOffices() {
        officeLayer.clearLayers();
        const on = $('fOffices')?.checked !== false;
        // 04-12-2026 (later, user request): no District HQ icons once an LAC is chosen (an LAC crosses district borders)
        const shown = lacMode() ? offices.filter((o) => o.type !== 'district') : offices;
        // 04-12-2026 (later): the key-bar button stays while the view has offices; pressed = shown
        const key = document.querySelector('[data-office-key]');
        if (key) { key.classList.toggle('d-none', !shown.length); key.setAttribute('aria-pressed', on ? 'true' : 'false'); key.classList.toggle('is-off', !on); }
        // V14: offices without a location are never listed, and the panel hides when the view has none
        document.querySelector('[data-office-panel]')?.classList.toggle('d-none', !shown.length);
        const note = $('officeNote');
        if (note) note.textContent = shown.length ? `${shown.length} office(s) in this view` : '';
        if (!on) return;
        shown.forEach((o) => {
            L.marker([o.lat, o.lng], { icon: officeIcon(o.type, OFFICE_PX, true), pane: 'offices', riseOnHover: true, alt: `${officeName(o)} · ${o.label}` })
                .bindTooltip(`${OFFICE[o.type].short} · ${esc(o.name)}`, { direction: 'bottom', offset: [0, 4], className: `si-office-label office-${o.type}` })
                .bindPopup(officePopup(o))
                .addTo(officeLayer);
        });
    }

    function schoolPopup(s) {
        const status = { inspected: 'Inspected', in_progress: 'In progress', pending: 'Not inspected' }[s.status];
        const icon = { inspected: 'bi-check2-circle', in_progress: 'bi-hourglass-split', pending: 'bi-clock' }[s.status] || 'bi-building';
        // 04-12-2026 (later, user request): only the needed text: status, area, last visit, actions and one icon row
        // (the internet details, school info, address and office distances are on the school page)
        const last = s.last
            ? `<div class="mp-row"><i class="bi bi-calendar-check"></i><span class="min-w-0 text-truncate">Last ${esc(s.last.date)}${s.last.officer ? ` · ${esc(s.last.officer)}` : ''}</span></div>`
            : '<div class="mp-row text-muted"><i class="bi bi-calendar-x"></i><span>Never inspected</span></div>';
        const actions = [
            cfg.canOpenSchool ? `<a class="btn btn-primary btn-sm" href="${cfg.urls.school.replace('__ID__', s.key)}"><i class="bi bi-building"></i>School</a>` : '',
            s.last ? `<a class="btn btn-soft-primary btn-sm" href="${cfg.urls.report.replace('__ID__', s.last.key)}"><i class="bi bi-file-earmark-text"></i>Report</a>` : '',
        ].filter(Boolean).join('');
        return `<div class="map-pop map-pop-school is-${s.status}">
            <div class="mp-head"><div class="mp-icon"><i class="bi ${icon}"></i></div>
                <div class="min-w-0"><div class="mp-title">${esc(s.name)}</div><div class="mp-sub">UDISE ${esc(s.udise)}</div></div></div>
            <div class="mp-body">
                <div class="mp-chips"><span class="mp-status st-${s.status}"><span class="dot st-${s.status}"></span>${status}</span>
                    ${showRating && s.rating ? ratingPill(s.rating) : ''}${netPill(s)}</div>
                <div class="mp-row"><i class="bi bi-geo-alt"></i><span class="min-w-0 text-truncate" title="${esc(s.area)}">${esc(s.area)}</span></div>
                ${last}
                ${actions ? `<div class="mp-actions">${actions}</div>` : ''}
                ${s.lat !== null && s.lng !== null ? directionsPanelHtml(s.lat, s.lng, { compact: true }) : ''}
            </div></div>`;
    }

    function renderSchools(rows, focus) {
        areaLayer.clearLayers();
        schoolLayer.clearLayers();
        markers.clear();
        if (boundaries) { map.removeLayer(boundaries); boundaries = null; }
        if (colourBy === 'net') return; // 28-11-2026: the Internet list draws the cluster's surveyed schools (renderNetPins)
        const pts = [];
        rows.forEach((s) => {
            if (s.lat === null || s.lng === null) return;
            // 28-11-2026: icon only; name + what the colour means on hover, the details on click
            const hint = colourBy === 'net' ? netOf(s).label
                : colourBy === 'rating' ? (s.rating ? `${pct(s.rating.score)} · ${s.rating.band || ''}` : 'Not rated yet')
                    : { inspected: 'Inspected', in_progress: 'In progress', pending: 'Not inspected' }[s.status];
            const m = L.marker([s.lat, s.lng], { icon: pinIcon(s), alt: s.name, siStatus: s.status, siRating: s.rating, siNet: s.net?.state || 'none', siArea: [s.district_id, s.block_id, s.cluster_id] })
                .bindTooltip(`${esc(s.name)} · ${esc(hint || '')}`, { direction: 'top', offset: [0, -(PIN + 2)], className: 'si-area-label' })
                .bindPopup(schoolPopup(s));
            schoolLayer.addLayer(m);
            markers.set(s.id, m);
            pts.push([s.lat, s.lng]);
        });
        fitTo(map, pts, cfg, 15);
        if (focus && markers.has(focus)) {
            setTimeout(() => schoolLayer.zoomToShowLayer(markers.get(focus), () => markers.get(focus).openPopup()), 300);
        }
    }

    /* ---- 28-11-2026: Internet colour → the list is the surveyed schools of the area in view, No internet first ---- */
    let netSeq = 0;
    let noGpsCount = 0; // the level's own count (renderStats), put back when leaving the Internet colour
    // Excel / PDF of the list on screen (same level, parent and filters); hidden for the other colours
    const netDownloads = (show, empty = false) => {
        const box = document.querySelector('[data-net-downloads]');
        if (!box) return;
        box.classList.toggle('d-none', !show);
        if (!show) return;
        const q = qs({ level: current.level, parent: current.parent, ...filters() });
        box.querySelectorAll('[data-net-dl]').forEach((a) => {
            a.href = `${a.dataset.netDl === 'pdf' ? cfg.urls.netPdf : cfg.urls.netExport}?${q}`;
            a.classList.toggle('disabled', empty);
            a.setAttribute('aria-disabled', empty ? 'true' : 'false');
        });
    };
    // 28-11-2026: with the Internet colour the map shows only the schools of this list (red = no internet, green = OK)
    function netPopup(s) {
        const no = s.state === 'no';
        return `<div class="map-pop">
            <div class="mp-head"><div class="mp-icon"><i class="bi ${netOf({ net: s }).icon}"></i></div>
                <div class="min-w-0"><div class="mp-title">${esc(s.name)}</div><div class="mp-sub">UDISE ${esc(s.udise)}</div></div></div>
            <div class="mp-body">
                <div class="mp-chips">${netPill({ net: s })}</div>
                ${no ? `<div class="mp-row"><i class="bi bi-wifi-off text-danger"></i><span>No internet reported ${fmt(s.reports)}× · last ${esc(s.last_date || '')}${s.last_remark ? ` · “${esc(s.last_remark)}”` : ''} · signed declaration ${s.signed_pdf ? 'attached' : 'missing'}</span></div>`
                    : `<div class="mp-row"><i class="bi bi-wifi text-success"></i><span>Internet available (checked ${esc(s.checked)})${s.reports ? ` · no internet reported ${fmt(s.reports)}× before` : ''}</span></div>`}
                <div class="mp-row"><i class="bi bi-geo-alt"></i><span>${esc(s.area)}</span></div>
                <div class="mp-actions">
                    ${cfg.canOpenSchool ? `<a class="btn btn-primary btn-sm" href="${cfg.urls.school.replace('__ID__', s.key)}"><i class="bi bi-building"></i>Open school</a>` : ''}
                    ${current.level !== 'school' ? `<button type="button" class="btn btn-soft-primary btn-sm" data-net-cluster="${s.cluster_id}" data-net-id="${s.id}"><i class="bi bi-zoom-in"></i>Show cluster</button>` : ''}
                </div>
            </div></div>`;
    }
    function renderNetPins(rows) {
        areaLayer.clearLayers();
        schoolLayer.clearLayers();
        markers.clear();
        const pts = [];
        let noGps = 0;
        rows.forEach((s) => {
            if (s.lat === null || s.lng === null) { noGps++; return; }
            const m = L.marker([s.lat, s.lng], { icon: netIcon({ net: s }), alt: s.name, siNet: s.state || 'none' })
                .bindTooltip(`${esc(s.name)} · ${esc(netOf({ net: s }).label)}`, { direction: 'top', offset: [0, -(PIN + 2)], className: 'si-area-label' })
                .bindPopup(netPopup(s));
            schoolLayer.addLayer(m);
            markers.set(s.id, m);
            pts.push([s.lat, s.lng]);
        });
        showNoGps(noGps, 'Surveyed schools without latitude / longitude: listed but not drawn on the map');
        if (pts.length) fitTo(map, pts, cfg, 15);
        else if (current.level === 'district' && stateLayer) fitTo(map, stateLayer.getBounds(), cfg);
        if (picked && markers.has(picked.id)) { const m = markers.get(picked.id); setTimeout(() => schoolLayer.zoomToShowLayer(m, () => m.openPopup()), 300); }
    }

    async function renderNetTable() {
        const seq = ++netSeq;
        netDownloads(true, true);
        const where = $('mapCrumbs').lastElementChild?.textContent?.trim() || 'this area';
        const head = $('mapTableHead');
        const body = $('mapTableBody');
        $('mapTableTitle').textContent = `Schools surveyed for internet · ${where}`;
        head.innerHTML = '<tr><th>School</th><th class="d-none d-md-table-cell">Area</th><th>Internet</th><th class="text-end" title="Times reported without internet">Reported</th><th class="text-nowrap">Last reported</th><th class="d-none d-lg-table-cell">Remark</th><th>Declaration</th><th class="text-nowrap d-none d-sm-table-cell">Last checked</th></tr>';
        body.innerHTML = '<tr><td colspan="8" class="text-muted p-3">Loading…</td></tr>';
        let data;
        try {
            data = await getJson(cfg.urls.netSchools + '?' + qs({ level: current.level, parent: current.parent, ...filters() }));
        } catch (e) {
            if (seq === netSeq) body.innerHTML = `<tr><td colspan="8" class="text-danger p-3">${esc(e.message)}</td></tr>`;
            return;
        }
        if (seq !== netSeq || colourBy !== 'net') return; // a newer view or the colour changed meanwhile
        netDownloads(true, !data.rows.length);
        renderNetPins(data.rows);
        $('mapTableTitle').innerHTML = `Schools surveyed for internet · ${esc(where)}
            <span class="text-xs text-muted fw-normal ms-1"><b class="text-danger">${fmt(data.no)}</b> no internet · <b class="text-success">${fmt(data.ok)}</b> OK${data.total > data.rows.length ? ` · showing the first ${fmt(data.rows.length)} of ${fmt(data.total)}` : ''}</span>`;
        const decl = (s) => (s.state !== 'no' && !s.last_date ? '—'
            : s.signed_pdf ? '<span class="badge text-bg-success">Signed PDF</span>'
                : s.declared ? '<span class="badge text-bg-warning">Ticked, no PDF</span>' : '<span class="badge text-bg-light">Missing</span>');
        body.innerHTML = data.rows.length ? data.rows.map((s) => `<tr data-net-school="${s.id}" data-cluster="${s.cluster_id}" class="cursor-pointer">
            <td><div class="fw-semibold">${esc(s.name)}</div><div class="text-xs text-muted">UDISE ${esc(s.udise)}</div></td>
            <td class="d-none d-md-table-cell text-sm">${esc(s.area)}</td>
            <td>${netPill({ net: s })}</td>
            <td class="text-end">${fmt(s.reports)}</td>
            <td class="text-nowrap">${s.last_date ? esc(s.last_date) : '—'}</td>
            <td class="d-none d-lg-table-cell map-net-remark text-sm">${s.last_remark ? esc(s.last_remark) : '—'}</td>
            <td>${decl(s)}</td>
            <td class="text-nowrap d-none d-sm-table-cell">${esc(s.checked)}</td></tr>`).join('')
            : '<tr><td colspan="8" class="text-muted p-3">No school in this area was asked about internet in the period.</td></tr>';
    }

    function renderTable(rows, level) {
        if (colourBy === 'net') { renderNetTable(); return; }
        netSeq++; // drop a list still loading
        netDownloads(false);
        showNoGps(noGpsCount, 'Schools of this area without latitude / longitude: counted but not drawn on the map');
        $('mapTableTitle').textContent = level === 'school' ? 'Schools in this cluster' : level === 'ac' ? 'LAC-wise coverage' : `${levelName[level]}-wise coverage and registered officers`;
        const head = $('mapTableHead');
        const body = $('mapTableBody');
        if (level === 'school') {
            // 23-11-2026: straight-line distance to the school's Block office, when its location is set
            const hasBlockOffice = offices.some((o) => o.type === 'block');
            const blockKm = (s) => {
                const o = officeOf('block', s.block_id);
                return o && s.lat !== null && s.lng !== null ? fmtKm(haversineKm([o.lat, o.lng], [s.lat, s.lng])) : '—';
            };
            // 28-11-2026: merged columns: School + UDISE, Last inspection + officer
            const heads = ['<th>School</th>', '<th>Status</th>', showRating && '<th>Rating</th>', '<th>Internet</th>',
                hasBlockOffice && '<th class="text-end text-nowrap">Block office</th>', '<th class="text-nowrap">Last inspection</th>'].filter(Boolean);
            head.innerHTML = `<tr>${heads.join('')}</tr>`;
            body.innerHTML = rows.length ? rows.map((s) => `<tr data-row="${s.id}" class="cursor-pointer">
                <td><div class="fw-semibold">${esc(s.name)}${s.lat === null ? ' <span class="badge text-bg-light">no GPS</span>' : ''}</div><div class="map-cell-sub">UDISE ${esc(s.udise)}</div></td>
                <td><span class="badge st-badge st-${s.status}">${{ inspected: 'Inspected', in_progress: 'In progress', pending: 'Not inspected' }[s.status]}</span></td>
                ${showRating ? `<td>${s.rating ? ratingPill(s.rating) : '—'}</td>` : ''}
                <td>${netPill(s)}</td>
                ${hasBlockOffice ? `<td class="text-end text-nowrap">${blockKm(s)}</td>` : ''}
                <td class="text-nowrap">${s.last ? `${esc(s.last.date)}<div class="map-cell-sub">${esc(s.last.officer || '—')}</div>` : '—'}</td></tr>`).join('')
                : `<tr><td colspan="${heads.length}" class="text-muted p-3">No schools match the filters.</td></tr>`;
        } else {
            // 28-11-2026: merged columns: Inspected = count · % with the bar; Not done = pending (+ in progress); Officers = total (D · B · C)
            const heads = [`<th>${levelName[level]}</th>`, '<th class="text-end">Schools</th>', '<th class="map-cov-head">Inspected</th>',
                '<th class="text-end" title="Not inspected yet in the period (of them, in progress shown below)">Not done</th>', showRating && '<th class="text-end">Avg rating</th>',
                '<th class="text-end" title="Schools with no internet (of the schools surveyed)">No internet</th>', level !== 'ac' && '<th class="text-end">Officers</th>'].filter(Boolean);
            const officers = (o) => [['D', o.district], ['B', o.block], ['C', o.cluster]].filter(([, n]) => n).map(([k, n]) => `${k} ${fmt(n)}`).join(' · ');
            head.innerHTML = `<tr>${heads.join('')}</tr>`;
            body.innerHTML = rows.length ? rows.map((r) => `<tr data-row="${r.id}" class="cursor-pointer">
                <td><a href="#" data-drill="${r.id}" class="fw-semibold">${esc(r.label ?? r.name)}</a></td>
                <td class="text-end">${fmt(r.schools)}</td>
                <td class="map-cov"><div class="d-flex justify-content-between gap-2"><b>${fmt(r.inspected)}</b><span class="cov-pill ${coverageClass(r.coverage)}">${r.coverage} %</span></div>
                    <div class="mp-bar"><span class="${coverageClass(r.coverage)}" style="width:${Math.min(100, r.coverage)}%"></span></div></td>
                <td class="text-end">${fmt(r.pending + r.in_progress)}${r.in_progress ? `<div class="map-cell-sub">${fmt(r.in_progress)} in progress</div>` : ''}</td>
                ${showRating ? `<td class="text-end">${r.rating ? ratingPill(r.rating) : '—'}</td>` : ''}
                <td class="text-end">${r.net ? `<span class="${r.net.no ? 'text-danger fw-semibold' : ''}">${fmt(r.net.no)}</span><span class="text-muted"> / ${fmt(r.net.no + r.net.ok)}</span>` : '—'}</td>
                ${level === 'ac' ? '' : `<td class="text-end"><b>${fmt(r.officers.total)}</b>${officers(r.officers) ? `<div class="map-cell-sub">${officers(r.officers)}</div>` : ''}</td>`}</tr>`).join('')
                : `<tr><td colspan="${heads.length}" class="text-muted p-3">No areas with schools here.</td></tr>`;
        }
    }

    /* ---- the District / Block / Cluster selects follow the current drill-down ----
       04-12-2026 (later, user request): every option of the jurisdiction is listed from the start (config.areas):
       blocks grouped by district, clusters by block and LACs by district; a chosen parent narrows the list */
    const areas = cfg.areas || { districts: [], blocks: [], clusters: [] };
    const districtLabel = new Map(areas.districts.map((d) => [d.id, d.label]));
    // 05-12-2026 (user request): hovering a group of schools shows the count and its District / Block / Cluster
    const clusterLabel = new Map(areas.clusters.map((c) => [c.id, c.label]));
    const blockLabel = new Map(areas.blocks.map((b) => [b.id, b.label]));
    bindGroupTips(schoolLayer, (m) => {
        const [d, b, c] = m.options.siArea || [];
        return d || b || c ? { district: districtLabel.get(d), block: blockLabel.get(b), cluster: clusterLabel.get(c) } : null;
    }, GROUP / 2);
    const districtOutline = new Map(areas.districts.filter((d) => d.outline).map((d) => [d.id, d.outline]));
    const blockOf = new Map(areas.blocks.map((b) => [b.id, b]));
    const opt = (r) => `<option value="${r.id}">${esc(r.label ?? r.name)}</option>`;
    // rows → options; with groupOf (row → [key, label]) and more than one group, inside <optgroup>s (in the rows' order)
    function fill(select, rows, value, placeholder, groupOf = null) {
        let html = '';
        if (groupOf) {
            const groups = new Map();
            rows.forEach((r) => {
                const [k, label] = groupOf(r);
                if (!groups.has(k)) groups.set(k, { label, rows: [] });
                groups.get(k).rows.push(r);
            });
            html = groups.size > 1
                ? [...groups.values()].map((g) => `<optgroup label="${esc(g.label)}">${g.rows.map(opt).join('')}</optgroup>`).join('')
                : rows.map(opt).join('');
        } else html = rows.map(opt).join('');
        select.innerHTML = `<option value="">${placeholder}</option>${html}`;
        select.value = value ?? '';
        select.disabled = rows.length === 0;
    }
    // an area above the user's jurisdiction is shown as a single fixed choice
    function lock(select, crumb) {
        if (!crumb) { select.disabled = true; return; }
        select.innerHTML = `<option value="${crumb.parent}">${esc(crumb.name)}</option>`;
        select.disabled = true;
    }
    // what the user may choose: State-wide → districts, a District officer → blocks, a Block officer → clusters
    const may = { district: start.level === 'district', block: ['district', 'block'].includes(start.level), cluster: start.level !== 'school' };
    const byDistrict = (b) => [b.district_id, districtLabel.get(b.district_id) || 'District'];
    // clusters in district → block order, so each block's group stays together
    const districtOrder = new Map(areas.districts.map((d, n) => [d.id, n]));
    const blockOrder = new Map(areas.blocks.map((b, n) => [b.id, n]));
    const clustersSorted = [...areas.clusters].sort((x, y) => {
        const bx = blockOf.get(x.block_id); const by = blockOf.get(y.block_id);
        return (districtOrder.get(bx?.district_id) ?? 0) - (districtOrder.get(by?.district_id) ?? 0) || (blockOrder.get(x.block_id) ?? 0) - (blockOrder.get(y.block_id) ?? 0);
    });
    const blocksSorted = [...areas.blocks].sort((x, y) => (districtOrder.get(x.district_id) ?? 0) - (districtOrder.get(y.district_id) ?? 0));
    function syncSelects(crumbs) {
        const crumb = (l) => crumbs.find((x) => x.level === l);
        const d = crumb('block')?.parent ?? null;
        const b = crumb('cluster')?.parent ?? null;
        const c = crumb('school')?.parent ?? null;
        if (may.district) fill($('fDistrict'), areas.districts, d, 'All districts');
        else lock($('fDistrict'), crumb('block'));
        syncAcs(d ?? (+$('fDistrict').value || null));
        if (may.block) {
            const rows = d ? blocksSorted.filter((x) => x.district_id === d) : blocksSorted;
            fill($('fBlock'), rows, b, 'All blocks', d ? null : byDistrict);
        } else if (b) lock($('fBlock'), crumb('cluster'));
        else fill($('fBlock'), [], null, 'All blocks');
        if (may.cluster) {
            const rows = b ? clustersSorted.filter((x) => x.block_id === b)
                : d ? clustersSorted.filter((x) => blockOf.get(x.block_id)?.district_id === d) : clustersSorted;
            fill($('fCluster'), rows, c, 'All clusters', b ? null : (x) => [x.block_id, blockOf.get(x.block_id)?.label || 'Block']);
        } else if (c) lock($('fCluster'), crumb('school'));
        else fill($('fCluster'), [], null, 'All clusters');
    }
    // a block or cluster may be picked without its parent; the breadcrumb then sets the parent selects
    const upFromBlock = () => { const d = +$('fDistrict').value; return d && may.district ? load('block', d) : load(start.level, start.parent); };
    const upFromCluster = () => { const b = +$('fBlock').value; return b && may.block ? load('cluster', b) : upFromBlock(); };

    $('fDistrict').addEventListener('change', (e) => (e.target.value ? load('block', +e.target.value) : load('district', null)));
    $('fBlock').addEventListener('change', (e) => (e.target.value ? load('cluster', +e.target.value) : upFromBlock()));
    $('fCluster').addEventListener('change', (e) => (e.target.value ? load('school', +e.target.value) : upFromCluster()));
    ['fOfficer', 'fFrom', 'fTo', 'fAc', 'fStatus', 'fNoNet'].forEach((id) => $(id)?.addEventListener('change', () => load(current.level, current.parent)));
    // 04-12-2026 (later): Group by District-wise (the officer's own start view) or LAC-wise
    // 04-12-2026 (later, user request "District-wise then zoom out"): a click, not a change (District-wise is already
    // ticked while a block / cluster is open, so a change never fired); District-wise clears the LAC and the picked areas
    // and goes back to the start view (state-wide: the whole of Assam)
    ['fGroupArea', 'fGroupAc'].forEach((id) => $(id)?.addEventListener('click', () => {
        if (id === 'fGroupAc') { load('ac', null).then(renderChips); return; }
        if ($('fAc')) $('fAc').value = '';
        $('fSchool').value = '';
        picked = null;
        load(start.level, start.parent).then(renderChips);
    }));

    /* ---- 04-12-2026 (user request): the LAC select lists the LACs of the district in view (all when none);
       (later) grouped by district ---- */
    const acList = $('fAc') ? [...$('fAc').options].filter((o) => o.value).map((o) => ({ id: +o.value, label: o.textContent.trim(),
        districts: (o.dataset.districts || '').split(',').filter(Boolean).map(Number) })) : [];
    const acsSorted = [...acList].sort((x, y) => (districtOrder.get(x.districts[0]) ?? 999) - (districtOrder.get(y.districts[0]) ?? 999) || x.label.localeCompare(y.label));
    function syncAcs(districtId) {
        const sel = $('fAc');
        if (!sel || !acList.length) return;
        const was = +sel.value || null;
        const rows = districtId ? acsSorted.filter((a) => a.districts.includes(districtId)) : acsSorted;
        fill(sel, rows, null, 'All LACs', districtId ? null : (a) => [a.districts[0] ?? 0, districtLabel.get(a.districts[0]) || 'Other']);
        [...sel.options].forEach((o) => { const a = acList.find((x) => x.id === +o.value); if (a) o.dataset.districts = a.districts.join(','); });
        if (was && rows.some((a) => a.id === was)) sel.value = String(was);
        else if (was) { sel.value = ''; load(current.level, current.parent); }
    }

    /* ---- 04-12-2026 (user request): Year / Month set From / To (To never after today); typed dates = Custom ---- */
    const iso = (d) => `${d.getFullYear()}-${String(d.getMonth() + 1).padStart(2, '0')}-${String(d.getDate()).padStart(2, '0')}`;
    const setDates = (from, to) => {
        $('fFrom').value = from; $('fTo').value = to;
        ['fFrom', 'fTo'].forEach((id) => $(id).dispatchEvent(new Event('fp-sync')));
    };
    // 04-12-2026 (later): From / To are shown only for a Custom period (Year = Custom dates); Month needs a year
    const paintDates = () => {
        const y = $('fYear')?.value;
        const box = $('mfDates'); if (box) box.hidden = y !== '';
        if ($('fMonth')) $('fMonth').disabled = y === 'all';
    };
    const defaultOf = (sel) => [...sel.options].find((o) => o.defaultSelected)?.value ?? '';
    function applyYearMonth(e) {
        const ySel = $('fYear'); const mSel = $('fMonth');
        if (e.target === mSel && (!ySel.value || ySel.value === 'all') && mSel.value) ySel.value = String(new Date().getFullYear());
        if (ySel.value === 'all') mSel.value = '';
        paintDates();
        if (ySel.value === 'all') { // 04-12-2026 (later, user request): no period = all time
            setDates('', '');
            load(current.level, current.parent);
            renderChips();
            return;
        }
        const y = +ySel.value;
        if (!y) return; // Custom: the dates stay as typed
        const m = +mSel.value;
        const today = new Date(); today.setHours(0, 0, 0, 0);
        const from = new Date(y, m ? m - 1 : 0, 1);
        let to = m ? new Date(y, m, 0) : new Date(y, 11, 31);
        if (from > today) { window.toast?.('That period has not started yet.', 'warning'); return; }
        if (to > today) to = today;
        setDates(iso(from), iso(to));
        load(current.level, current.parent);
        renderChips();
    }
    ['fYear', 'fMonth'].forEach((id) => $(id)?.addEventListener('change', applyYearMonth));
    ['fFrom', 'fTo'].forEach((id) => $(id).addEventListener('change', () => { if ($('fYear')) { $('fYear').value = ''; $('fMonth').value = ''; paintDates(); } }));
    const resetPeriod = () => {
        setDates($('fFrom').defaultValue, $('fTo').defaultValue);
        if ($('fYear')) { $('fYear').value = defaultOf($('fYear')); $('fMonth').value = defaultOf($('fMonth')); }
        paintDates();
    };
    paintDates();

    // 04-12-2026 (later, user request "Reset does not remove the filters"): Reset clears every filter (also the picked
    // school, the colour and the LAC-wise grouping), redraws the start view and its chips, and closes the phone panel
    function resetFilters() {
        if ($('fOfficer')) $('fOfficer').value = '';
        resetPeriod();
        if ($('fAc')) $('fAc').value = '';
        setStatus('');
        if ($('fNoNet')) $('fNoNet').checked = false;
        if ($('fSchool')) $('fSchool').value = '';
        $('fSchoolResults')?.classList.add('d-none');
        picked = null;
        const r = $('colourStatus');
        if (r && colourBy !== 'status') { r.checked = true; r.dispatchEvent(new Event('change', { bubbles: true })); }
        if ($('fGroupArea')) $('fGroupArea').checked = true;
        window.bootstrap?.Offcanvas.getInstance($('mapFilters'))?.hide();
        return load(start.level, start.parent).then(() => { renderChips(); window.toast?.('Filters cleared.', 'success'); });
    }
    $('fReset').addEventListener('click', resetFilters);

    /* ---- school search ---- */
    let timer;
    const results = $('fSchoolResults');
    $('fSchool').addEventListener('input', (e) => {
        clearTimeout(timer);
        const q = e.target.value.trim();
        if (q.length < 3) { results.classList.add('d-none'); return; }
        timer = setTimeout(async () => {
            try {
                const data = await getJson(cfg.urls.schools + '?' + qs({ q, ...filters() }));
                results.innerHTML = data.rows.length
                    ? data.rows.slice(0, 15).map((s) => `<button type="button" class="list-group-item list-group-item-action" data-school="${s.id}" data-cluster="${s.cluster_id}">
                        <div class="fw-semibold text-truncate">${esc(s.name)}</div><div class="text-xs text-muted">${esc(s.udise)} · ${esc(s.area)}</div></button>`).join('')
                    : '<div class="list-group-item text-muted">No school found</div>';
                results.classList.remove('d-none');
            } catch (err) { window.toast?.(err.message, 'danger'); }
        }, 350);
    });
    results.addEventListener('click', (e) => {
        const b = e.target.closest('[data-school]');
        if (!b) return;
        results.classList.add('d-none');
        window.bootstrap?.Offcanvas.getInstance($('mapFilters'))?.hide();
        picked = { id: +b.dataset.school, name: b.querySelector('.fw-semibold')?.textContent || '' };
        load('school', +b.dataset.cluster, +b.dataset.school);
    });

    /* ---- V6 Module 9: colour school pins by status or by rating band ---- */
    document.querySelectorAll('input[name="colourBy"]').forEach((r) => r.addEventListener('change', (e) => {
        colourBy = e.target.value;
        document.querySelectorAll('[data-legend]').forEach((l) => l.classList.toggle('d-none', l.dataset.legend !== colourBy));
        if (current.level === 'school') renderSchools(lastRows);
        else renderAreas(lastRows, current.level); // 28-11-2026: area colours follow the switch (coverage / internet)
        renderTable(lastRows, current.level); // 28-11-2026: Internet → surveyed schools list, else the usual table
    }));

    $('fOffices')?.addEventListener('change', renderOffices);
    document.querySelector('[data-office-key]')?.addEventListener('click', () => { // 04-12-2026 (later)
        const sw = $('fOffices');
        if (sw) { sw.checked = !sw.checked; renderOffices(); }
    });

    /* ---- drill-down from popups and table rows ---- */
    const drill = (id) => {
        if (current.level === 'school') return null;
        // 04-12-2026: an LAC → the usual District → Block → Cluster view, filtered to that LAC
        if (current.level === 'ac') {
            const ac = $('fAc');
            if (ac) { ac.value = String(id); }
            return load(start.level, start.parent).then(renderChips);
        }
        return load(nextLevel[current.level], id);
    };
    map.on('popupopen', (e) => {
        e.popup.getElement()?.querySelector('[data-drill]')?.addEventListener('click', (ev) => drill(+ev.currentTarget.dataset.drill));
        bindDirectionsPanel(e.popup.getElement()?.querySelector('.si-dir'), directions);
        // 28-11-2026: Internet pin popup → open the school's cluster with that school focused
        e.popup.getElement()?.querySelector('[data-net-cluster]')?.addEventListener('click', (ev) => {
            const b = ev.currentTarget;
            picked = { id: +b.dataset.netId, name: e.popup.getElement().querySelector('.mp-title')?.textContent || '' };
            load('school', +b.dataset.netCluster, +b.dataset.netId);
        });
    });
    $('mapTableBody').addEventListener('click', (e) => {
        const a = e.target.closest('[data-drill]');
        if (a) { e.preventDefault(); drill(+a.dataset.drill); return; }
        // 28-11-2026: a surveyed school (Internet list) opens on the map, like a school picked in the search
        const ns = e.target.closest('[data-net-school]');
        if (ns) {
            const id = +ns.dataset.netSchool;
            document.getElementById('mapCard')?.scrollIntoView({ behavior: 'smooth', block: 'start' });
            const m = markers.get(id); // the Internet pins are drawn at every level
            if (m) { schoolLayer.zoomToShowLayer(m, () => m.openPopup()); return; }
            picked = { id, name: ns.querySelector('.fw-semibold')?.textContent || '' };
            load('school', +ns.dataset.cluster, id);
            return;
        }
        const tr = e.target.closest('[data-row]');
        const m = tr && markers.get(+tr.dataset.row);
        if (!m) return;
        document.getElementById('mapCard')?.scrollIntoView({ behavior: 'smooth', block: 'start' }); // 26-11-2026: from the list back to the map
        current.level === 'school' ? schoolLayer.zoomToShowLayer(m, () => m.openPopup()) : m.openPopup();
    });

    /* ---- 26-11-2026: what is selected, as chips above the map; × clears one, Clear all resets ---- */
    let crumbsNow = [];
    let picked = null; // { id, name } of the school picked in the search
    const order = ['district', 'block', 'cluster', 'school'];
    const areaKind = { block: 'District', cluster: 'Block', school: 'Cluster' }; // crumb level -> the area it names
    const longDay = (v) => (v ? new Date(`${v}T00:00:00`).toLocaleDateString('en-IN', { day: '2-digit', month: 'short', year: 'numeric' }) : '…');
    function renderChips() {
        const box = $('mapChips');
        if (!box) return;
        const chips = [];
        // the area path (from the map data's breadcrumb): crumb i names the area whose list is shown
        crumbsNow.forEach((c, i) => {
            if (!i || !areaKind[c.level]) return;
            const back = crumbsNow[i - 1];
            const locked = order.indexOf(back.level) < order.indexOf(start.level); // above the officer's own area
            if (!locked) chips.push({ cls: 'area', label: areaKind[c.level], value: c.name, clear: () => load(back.level, back.parent) }); // 04-12-2026: fixed areas are in the breadcrumb only
        });
        if (picked) chips.push({ cls: 'school', label: 'School', value: picked.name, clear: () => { picked = null; $('fSchool').value = ''; renderChips(); } });
        const off = $('fOfficer');
        if (off.value) chips.push({ cls: 'officer', label: 'Officer', value: off.selectedOptions[0]?.textContent.trim(), clear: () => { off.value = ''; off.dispatchEvent(new Event('change')); } });
        const changedDates = !!($('fFrom').value || $('fTo').value); // 04-12-2026 (later): the default is all time (no dates)
        // 04-12-2026: the period is always on the map (key bar); a chip only when it was changed
        if (changedDates) chips.push({ cls: 'period', label: 'Period', value: `${$('fFrom').value ? longDay($('fFrom').value) : 'Start'} – ${$('fTo').value ? longDay($('fTo').value) : 'Today'}`,
            clear: () => { resetPeriod(); load(current.level, current.parent); } });
        // 04-12-2026: LAC, status, No internet
        const ac = $('fAc');
        if (ac?.value) chips.push({ cls: 'area', label: 'LAC', value: ac.selectedOptions[0]?.textContent.trim(), clear: () => { ac.value = ''; ac.dispatchEvent(new Event('change')); } });
        if (statusVal()) chips.push({ cls: 'officer', label: 'Status', value: statusVal() === 'inspected' ? 'Inspected' : 'Pending', clear: () => { setStatus(''); $('fStatus').dispatchEvent(new Event('change')); } });
        if (current.level === 'ac') chips.push({ cls: 'area', label: 'Group', value: 'LAC-wise', clear: () => load(start.level, start.parent) });
        const nn = $('fNoNet');
        if (nn?.checked) chips.push({ cls: 'net', label: 'Internet', value: 'No internet only', clear: () => { nn.checked = false; nn.dispatchEvent(new Event('change')); } });
        if (colourBy === 'rating' || colourBy === 'net') chips.push({ cls: colourBy === 'net' ? 'net' : 'rating', label: 'Colour', value: colourBy === 'net' ? 'Internet' : 'Rating', clear: () => { const r = $('colourStatus'); if (r) { r.checked = true; r.dispatchEvent(new Event('change', { bubbles: true })); } } });
        const anything = chips.some((c) => c.clear) || current.level !== start.level || current.parent !== start.parent;
        // 04-12-2026 (later): the number of active filters on the panel header; the chips row only when there is a chip
        const n = chips.filter((c) => c.clear).length;
        const cnt = $('mfCount');
        if (cnt) { cnt.textContent = String(n); cnt.hidden = !n; }
        box.hidden = !chips.length;
        box.innerHTML = '<span class="map-chips-label"><i class="bi bi-funnel"></i>Showing</span>'
            + chips.map((c, i) => `<span class="map-chip is-${c.cls}"><span class="map-chip-k">${esc(c.label)}</span><b>${esc(c.value || '')}</b>${c.clear
                ? `<button type="button" class="map-chip-x" data-chip="${i}" aria-label="Clear ${esc(c.label)}" title="Clear"><i class="bi bi-x-lg"></i></button>` : ''}</span>`).join('')
            + (anything ? '<button type="button" class="btn btn-link btn-sm map-chips-clear" data-chip-all><i class="bi bi-arrow-counterclockwise"></i>Clear all</button>' : '');
        box.onclick = (e) => {
            const x = e.target.closest('[data-chip]');
            if (x) { chips[+x.dataset.chip]?.clear?.(); return; }
            if (e.target.closest('[data-chip-all]')) resetFilters();
        };
    }
    ['fOfficer', 'fFrom', 'fTo', 'fAc', 'fStatus', 'fNoNet'].forEach((id) => $(id)?.addEventListener('change', renderChips));
    document.querySelectorAll('input[name="colourBy"]').forEach((r) => r.addEventListener('change', renderChips));

    /* ---- 04-12-2026 (user request): the filter panel on the left (shown by default); Hide / Show filters on desktop ---- */
    const filtersBtn = document.querySelector('[data-map-filters]');
    const paintFilters = (on) => {
        $('mapLayout').classList.toggle('filters-off', !on);
        if (filtersBtn) {
            filtersBtn.setAttribute('aria-pressed', on ? 'true' : 'false');
            filtersBtn.innerHTML = on ? '<i class="bi bi-layout-sidebar-inset"></i><span class="visually-hidden">Hide filters</span>' : '<i class="bi bi-funnel"></i><span class="visually-hidden">Show filters</span>';
            filtersBtn.title = on ? 'Hide the filter panel' : 'Show the filter panel';
        }
        setTimeout(() => map.invalidateSize(), 60);
    };
    let filtersOn = true;
    try { filtersOn = localStorage.getItem('si-map-filters') !== 'off'; } catch { /* private mode */ }
    paintFilters(filtersOn);
    filtersBtn?.addEventListener('click', () => {
        filtersOn = !filtersOn;
        try { localStorage.setItem('si-map-filters', filtersOn ? 'on' : 'off'); } catch { /* private mode */ }
        paintFilters(filtersOn);
    });

    /* ---- 26-11-2026: Full screen (filters and map together); a fixed overlay where the browser has no Fullscreen API ---- */
    const layout = $('mapLayout');
    const fullBtn = document.querySelector('[data-map-full]');
    const isFull = () => document.fullscreenElement === layout || layout.classList.contains('map-full-fixed');
    const paintFull = () => {
        const on = isFull();
        layout.classList.toggle('is-full', on);
        document.body.classList.toggle('map-full-open', on);
        if (fullBtn) {
            fullBtn.setAttribute('aria-pressed', on ? 'true' : 'false');
            fullBtn.innerHTML = on ? '<i class="bi bi-fullscreen-exit"></i><span class="visually-hidden">Exit full screen</span>' : '<i class="bi bi-arrows-fullscreen"></i><span class="visually-hidden">Full screen</span>';
            fullBtn.title = on ? 'Exit full screen' : 'Show the map on the full screen';
        }
        setTimeout(() => map.invalidateSize(), 120);
    };
    fullBtn?.addEventListener('click', async () => {
        if (isFull()) {
            if (document.fullscreenElement) await document.exitFullscreen().catch(() => {});
            layout.classList.remove('map-full-fixed');
        } else if (layout.requestFullscreen) {
            try { await layout.requestFullscreen(); } catch { layout.classList.add('map-full-fixed'); }
        } else {
            layout.classList.add('map-full-fixed');
        }
        paintFull();
    });
    document.addEventListener('fullscreenchange', paintFull);
    // 28-11-2026: in Full screen the layout never scrolls on wide screens (the map focusing itself after a zoom used to
    // scroll the header with Exit full screen out of sight); phones keep their own scrolling for the filter panel
    layout.addEventListener('scroll', () => {
        if (isFull() && window.matchMedia('(min-width: 992px)').matches && layout.scrollTop) layout.scrollTop = 0;
    }, { passive: true });
    // the map's height follows the chips / key bar above it (they wrap to more lines when a level is picked)
    if (window.ResizeObserver) new ResizeObserver(() => { if (isFull()) map.invalidateSize(); }).observe($('map'));
    document.addEventListener('keydown', (e) => { if (e.key === 'Escape' && layout.classList.contains('map-full-fixed')) { layout.classList.remove('map-full-fixed'); paintFull(); } });
    window.addEventListener('resize', () => map.invalidateSize());

    /* ---- 04-12-2026 (user request): heat map of the schools in view (on by itself above cfg.heatAuto schools, unless the
       user chose; localStorage si-map-heat) ---- */
    const heatLayer = L.heatLayer([], { radius: 18, blur: 15, maxZoom: 12, minOpacity: 0.3,
        gradient: { 0.2: '#1e9b4b', 0.45: '#c0ca33', 0.65: '#f39223', 0.85: '#e8590c', 1: '#d93025' } });
    let heatPref = null;
    try { heatPref = localStorage.getItem('si-map-heat'); } catch { /* private mode */ }
    let heatSeq = 0;
    const heatWanted = (n) => (heatPref ? heatPref === 'on' : n > (cfg.heatAuto || 2000));
    const paintHeat = (on) => {
        if ($('fHeat')) $('fHeat').checked = on;
        document.querySelector('[data-heat-legend]')?.classList.toggle('d-none', !on);
    };
    async function refreshHeat(n) {
        const on = heatWanted(n);
        paintHeat(on);
        if (!on) { map.removeLayer(heatLayer); return; }
        const seq = ++heatSeq;
        try {
            const data = await getJson(cfg.urls.heat + '?' + qs({ level: current.level, parent: current.parent, ...filters() }));
            if (seq !== heatSeq) return;
            heatLayer.setLatLngs(data.points);
            if (!map.hasLayer(heatLayer)) heatLayer.addTo(map);
        } catch (e) { /* the map works without the heat layer */ }
    }
    const lastCount = () => Number(document.querySelector('[data-key="coverage"]')?.textContent.split('of ')[1]?.replace(/,/g, '')) || 0;
    const chooseHeat = (on) => {
        heatPref = on ? 'on' : 'off';
        try { localStorage.setItem('si-map-heat', heatPref); } catch { /* private mode */ }
        refreshHeat(lastCount());
    };
    $('fHeat')?.addEventListener('change', (e) => chooseHeat(e.target.checked));

    /* ---- 04-12-2026 (user request): Assam layer for everyone: the land outside Assam greyed, the district lines
       (the State-wide view keeps its coloured districts on top); localStorage si-map-assam ---- */
    map.createPane('assamMask').style.zIndex = 350;
    map.getPane('assamMask').style.pointerEvents = 'none';
    const assamLayer = L.featureGroup();
    const districtLines = L.featureGroup(); // the dashed district lines, kept apart so an LAC view can hide them
    function paintDistrictLines() {
        const show = assamOn && !lacMode();
        if (show && !map.hasLayer(districtLines)) districtLines.addTo(map);
        else if (!show && map.hasLayer(districtLines)) map.removeLayer(districtLines);
    }
    let assamOn = true;
    try { assamOn = localStorage.getItem('si-map-assam') !== 'off'; } catch { /* private mode */ }
    let assamDrawn = false;
    function drawAssam() {
        if (assamDrawn || !geo.state) return;
        assamDrawn = true;
        const rings = [];
        (geo.state.features || [geo.state]).forEach((f) => {
            const g = f.geometry || f;
            const polys = g.type === 'MultiPolygon' ? g.coordinates : g.type === 'Polygon' ? [g.coordinates] : [];
            polys.forEach((p) => rings.push(p[0].map(([lng, lat]) => [lat, lng])));
        });
        if (rings.length) {
            L.polygon([[[-89, -179], [-89, 179], [89, 179], [89, -179]], ...rings],
                { pane: 'assamMask', interactive: false, stroke: false, fillColor: '#334155', fillOpacity: 0.18 }).addTo(assamLayer);
        }
        loadDistricts().then(() => {
            if (!geo.districts) return;
            L.geoJSON(geo.districts, {
                interactive: false,
                style: { color: '#1565c0', weight: 0.8, opacity: 0.55, fill: false, dashArray: '3 3' },
            }).addTo(districtLines);
        });
    }
    const paintAssam = () => {
        if ($('fAssam')) $('fAssam').checked = assamOn;
        if (assamOn) { drawAssam(); if (!map.hasLayer(assamLayer)) assamLayer.addTo(map); } else map.removeLayer(assamLayer);
        paintDistrictLines();
    };
    const chooseAssam = (on) => {
        assamOn = on;
        try { localStorage.setItem('si-map-assam', on ? 'on' : 'off'); } catch { /* private mode */ }
        paintAssam();
    };
    $('fAssam')?.addEventListener('change', (e) => chooseAssam(e.target.checked));

    /* ---- 04-12-2026 (later, user request): Google roads and place names over any base map; localStorage si-map-groads ---- */
    if (cfg.googleRoads && $('fGRoads')) {
        const g = cfg.googleRoads;
        const roads = L.tileLayer(g.url, { maxZoom: g.maxZoom || 20, maxNativeZoom: g.maxZoom || 20, subdomains: g.subdomains || 'abc', zIndex: 3 });
        const paintRoads = (on) => { $('fGRoads').checked = on; if (on) roads.addTo(map); else map.removeLayer(roads); };
        let roadsOn = false;
        try { roadsOn = localStorage.getItem('si-map-groads') === 'on'; } catch { /* private mode */ }
        paintRoads(roadsOn);
        $('fGRoads').addEventListener('change', (e) => {
            try { localStorage.setItem('si-map-groads', e.target.checked ? 'on' : 'off'); } catch { /* private mode */ }
            paintRoads(e.target.checked);
        });
    }

    (async () => {
        // boundaries are optional: the map works without them. The state outline is drawn first; the district
        // polygons load alongside it only when the map opens state-wide (otherwise on first use, see renderAreas)
        if (start.level === 'district') loadDistricts();
        if (cfg.geojson?.state) {
            try { geo.state = await getJson(cfg.geojson.state); } catch (e) { geo.state = null; }
        }
        if (geo.state) {
            // 04-12-2026 (user request "attractive border"): deep blue on a white casing
            L.geoJSON(geo.state, { interactive: false, style: { color: '#ffffff', weight: 6, fill: false, opacity: 0.85, lineJoin: 'round' } }).addTo(map);
            stateLayer = L.geoJSON(geo.state, { interactive: false, style: { color: '#0d47a1', weight: 2.5, fill: false, opacity: 0.95, lineJoin: 'round' } }).addTo(map);
        }
        paintAssam();
        // state-wide users also get the district list for the select, other users start lower
        if (start.level !== 'district') {
            $('fDistrict').disabled = true;
        }
        load(start.level, start.parent);
    })();
}
