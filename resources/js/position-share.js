// 10-12-2026 (user request "VSK: CRCC online and within 100 m → highlight the call button"): a CRCC's page shares the
// phone's position with the server while the tab is visible (<meta name="share-position" content="url">, printed only
// for Cluster officers while the near-school highlight is on). Only the last position is kept on the server and it is
// deleted at sign-out.
// 10-12-2026 (later, user request "the CRCC's location in real time during the office time, if allowed"): only inside
// the office hours (data-office-start / data-office-end, Session & Office Hours; empty = any time), every 60 s and
// whenever the phone moves (watchPosition while the tab is visible). When the location is blocked, a small banner
// "Location is off" with Turn on (the browser asks again when it can; otherwise the steps to allow it).
// These calls are background calls (X-Background): they never count as activity for the idle sign-out.
const meta = document.querySelector('meta[name="share-position"]');
const url = meta?.content;
const token = document.querySelector('meta[name="csrf-token"]')?.content;
const START = meta?.dataset.officeStart || '';
const END = meta?.dataset.officeEnd || '';
const EVERY_MS = 60000;
let last = 0;
let watchId = null;
let banner = null;
// 16-12-2026 (round 58, test report H2): Hide is kept for the browser session, so tick() no longer brings the banner back
// every minute; on phones it sits at the top (app.scss .loc-banner), away from the wizard's Next bar and the bottom menu
const HIDE_KEY = 'si-loc-banner-hidden';
const hiddenByUser = () => { try { return sessionStorage.getItem(HIDE_KEY) === '1'; } catch { return false; } };

const hm = (d = new Date()) => `${String(d.getHours()).padStart(2, '0')}:${String(d.getMinutes()).padStart(2, '0')}`;
const inOffice = () => !START || !END || (hm() >= START && hm() < END);

function send(pos, force = false) {
    if (!force && Date.now() - last < EVERY_MS - 5000) return;
    last = Date.now();
    hideBanner();
    const body = new URLSearchParams({
        lat: pos.coords.latitude, lng: pos.coords.longitude, accuracy: Math.round(pos.coords.accuracy || 0),
    });
    fetch(url, {
        method: 'POST', body, credentials: 'same-origin', keepalive: true,
        headers: { 'X-CSRF-TOKEN': token || '', Accept: 'application/json', 'X-Requested-With': 'XMLHttpRequest', 'X-Background': '1' },
    }).catch(() => { /* offline: next time */ });
}

function failed(err) {
    if (err && err.code === 1) showBanner(); // PERMISSION_DENIED
}

function hideBanner() { banner?.remove(); banner = null; }

function showBanner() {
    if (banner || !inOffice() || hiddenByUser()) return;
    banner = document.createElement('div');
    banner.className = 'loc-banner';
    banner.setAttribute('role', 'status');
    banner.innerHTML = `<i class="bi bi-geo-alt"></i>
        <div class="loc-banner-text"><strong>Location is off</strong><span>Turn it on so your VSK sees you are at the school during office hours.</span></div>
        <button type="button" class="btn btn-sm btn-light" data-loc-on>Turn on</button>
        <button type="button" class="btn-close btn-close-white" aria-label="Hide"></button>`;
    document.body.appendChild(banner);
    banner.querySelector('.btn-close').addEventListener('click', () => {
        try { sessionStorage.setItem(HIDE_KEY, '1'); } catch { /* private mode: hidden on this page only */ }
        hideBanner();
    });
    banner.querySelector('[data-loc-on]').addEventListener('click', () => {
        navigator.geolocation.getCurrentPosition((p) => send(p, true), () => {
            const t = banner?.querySelector('.loc-banner-text span');
            if (t) t.textContent = 'The browser blocks the location: open the site settings (the lock icon next to the address), allow Location, then reload.';
        }, { enableHighAccuracy: true, maximumAge: 0, timeout: 20000 });
    });
}

function tick() {
    if (!url || !navigator.geolocation) return;
    const on = inOffice() && document.visibilityState === 'visible';
    if (!on) {
        if (watchId !== null) { navigator.geolocation.clearWatch(watchId); watchId = null; }
        if (!inOffice()) hideBanner();
        return;
    }
    if (watchId === null) {
        watchId = navigator.geolocation.watchPosition((p) => send(p), failed, { enableHighAccuracy: true, maximumAge: 30000, timeout: 30000 });
    }
    if (Date.now() - last >= EVERY_MS - 5000) {
        navigator.geolocation.getCurrentPosition((p) => send(p), failed, { enableHighAccuracy: true, maximumAge: 30000, timeout: 20000 });
    }
}

if (url) {
    tick();
    setInterval(tick, EVERY_MS);
    document.addEventListener('visibilitychange', tick);
}
