// 09-12-2026 (user request): VSK ↔ CRCC video calls, live.
//  - polls vsk-calls.live (body[data-vsk-calls-url]): every 10 s while the user has an open call today or used the page
//    in the last 10 minutes, else every 30 s; also while the tab is in the background (30 s), so a CRCC with the app
//    behind another tab still gets the call. Stops once signed out (401 / 419 / redirect).
//  - an incoming open call (booked by the other person) pops up (#vskCallPopup) once per call, with the caller's type
//    and name; while it "rings" (live.ring) it also plays a ring tone, vibrates and shows a system notification
//    (Notification API; click = open the call). Permission is asked from a small "Allow call alerts" bar, on a tap.
//  - today's call count updates the Video Calls badge
//  - when today's calls change, every [data-calls-live][id] region of the page reloads quietly (live calls at the top)
//  - [data-call-now="#collapse"] ("Video call now" with Google Meet chosen first): opens that booking form set to Now
import { Modal, Collapse } from './bootstrap-lite';

const url = document.body?.dataset.vskCallsUrl;
const FAST_MS = 10000;
const SLOW_MS = 30000;
const ACTIVE_MS = 10 * 60000;
const SEEN_KEY = 'si-call-popup-seen';
const ASK_KEY = 'si-call-alerts-asked';

function seen() {
    try { return JSON.parse(sessionStorage.getItem(SEEN_KEY) || '[]'); } catch { return []; }
}
function markSeen(key) {
    try { sessionStorage.setItem(SEEN_KEY, JSON.stringify([...seen(), key].slice(-30))); } catch { /* private mode */ }
}

/* ---------- ring: a short two-tone generated in the browser (no sound file), 3 rings ---------- */
let audioCtx = null;
let ringTimer = null;
function unlockAudio() {
    // browsers allow sound only after the user has tapped the page once
    try {
        audioCtx ??= new (window.AudioContext || window.webkitAudioContext)();
        if (audioCtx.state === 'suspended') audioCtx.resume();
    } catch { audioCtx = null; }
}
function beep(at, freq) {
    const o = audioCtx.createOscillator();
    const g = audioCtx.createGain();
    o.type = 'sine';
    o.frequency.value = freq;
    g.gain.setValueAtTime(0.0001, at);
    g.gain.exponentialRampToValueAtTime(0.25, at + 0.03);
    g.gain.exponentialRampToValueAtTime(0.0001, at + 0.38);
    o.connect(g).connect(audioCtx.destination);
    o.start(at);
    o.stop(at + 0.4);
}
function ring() {
    stopRing();
    let n = 0;
    const once = () => {
        if (audioCtx && audioCtx.state === 'running') {
            const t = audioCtx.currentTime;
            beep(t, 880); beep(t + 0.45, 660); beep(t + 1.1, 880); beep(t + 1.55, 660);
        }
        try { navigator.vibrate?.([400, 200, 400]); } catch { /* not supported */ }
        if (++n >= 3) stopRing();
    };
    once();
    ringTimer = setInterval(once, 4000);
}
function stopRing() {
    clearInterval(ringTimer);
    ringTimer = null;
}

/* ---------- system notification ---------- */
let note = null;
function notify(live) {
    if (!('Notification' in window) || Notification.permission !== 'granted') return;
    try {
        note?.close();
        note = new Notification(`${live.with} (${live.role || 'call'}) is calling`, {
            body: `${live.platform} · ${live.time}${live.agenda ? ` · ${live.agenda}` : ''}\nTap to join`,
            tag: `vsk-call-${live.key}`,
            renotify: true,
            requireInteraction: true,
            icon: document.querySelector('link[rel~="icon"]')?.href,
        });
        note.onclick = () => {
            window.focus();
            window.open(live.join, '_blank', 'noopener');
            note.close();
            stopRing();
            const el = document.getElementById('vskCallPopup');
            if (el) Modal.getOrCreateInstance(el).hide();
        };
    } catch { /* some phones allow notifications only through a service worker */ }
}

function askBar() {
    if (!('Notification' in window) || Notification.permission !== 'default') return;
    try { if (localStorage.getItem(ASK_KEY)) return; } catch { return; }
    const bar = document.createElement('div');
    bar.className = 'call-alert-ask shadow';
    bar.setAttribute('role', 'region');
    bar.setAttribute('aria-label', 'Video call alerts');
    bar.innerHTML = '<i class="bi bi-bell-fill" aria-hidden="true"></i><span>Get a ring and a phone notification when a video call comes in.</span>'
        + '<button type="button" class="btn btn-sm btn-primary" data-allow>Allow call alerts</button>'
        + '<button type="button" class="btn btn-sm btn-link" data-later aria-label="Not now">Not now</button>';
    const done = () => { try { localStorage.setItem(ASK_KEY, '1'); } catch { /* private mode */ } bar.remove(); };
    bar.querySelector('[data-allow]').addEventListener('click', () => {
        unlockAudio();
        Promise.resolve(Notification.requestPermission()).finally(done);
    });
    bar.querySelector('[data-later]').addEventListener('click', done);
    document.body.appendChild(bar);
}

/* ---------- pop-up ---------- */
function popup(live) {
    const el = document.getElementById('vskCallPopup');
    if (!el) return;
    const first = !seen().includes(live.key);
    if (live.ring && first) { ring(); notify(live); }
    if (!first) return;
    markSeen(live.key);
    el.querySelector('[data-call-with]').textContent = live.with;
    const role = el.querySelector('[data-call-role]');
    if (role) {
        role.className = `lvl-badge lvl-${live.tone || 'cluster'}`;
        role.querySelector('i').className = `bi ${live.icon || 'bi-person'}`;
        role.querySelector('span').textContent = live.role || '';
    }
    el.querySelector('[data-call-platform]').textContent = live.platform;
    el.querySelector('[data-call-time]').textContent = live.time;
    el.querySelector('[data-call-agenda]').textContent = live.agenda || '';
    const tip = el.querySelector('[data-call-tip]');
    if (tip) tip.hidden = !live.meet;
    const join = el.querySelector('[data-call-join]');
    join.href = live.join;
    join.onclick = () => { stopRing(); note?.close(); Modal.getOrCreateInstance(el).hide(); };
    el.addEventListener('hidden.bs.modal', () => { stopRing(); }, { once: true });
    Modal.getOrCreateInstance(el).show();
}

function badge(today, isLive) {
    const link = document.querySelector('.app-sidebar a[href$="/video-calls"]');
    if (!link) return;
    let b = link.querySelector('.badge');
    if (!today) { b?.remove(); return; }
    if (!b) { b = document.createElement('span'); link.appendChild(b); }
    b.className = `badge rounded-pill ${isLive ? 'text-bg-success call-badge-live' : 'text-bg-primary'}`;
    b.textContent = today;
}

// reload the live regions in the background; skipped while the user is typing or has a form open inside one
async function refreshRegions() {
    const mine = [...document.querySelectorAll('[data-calls-live][id]')];
    if (!mine.length) return;
    if (mine.some((r) => r.contains(document.activeElement) && document.activeElement.matches('input, textarea, select')
        || r.querySelector('.collapse.show'))) return;
    try {
        const res = await fetch(location.href, { headers: { 'X-Filter-Partial': '1', Accept: 'text/html' }, cache: 'no-store', credentials: 'same-origin' });
        if (!res.ok || res.redirected) return;
        const doc = new DOMParser().parseFromString(await res.text(), 'text/html');
        mine.forEach((r) => {
            const fresh = doc.getElementById(r.id);
            if (fresh) r.replaceWith(document.importNode(fresh, true));
        });
    } catch { /* offline: try again next time */ }
}

let stamp = null;
let timer = null;
let stopped = false;
let fast = false;
let lastInput = Date.now();

async function poll() {
    if (stopped) return;
    try {
        const res = await fetch(url, { headers: { Accept: 'application/json' }, cache: 'no-store', credentials: 'same-origin', redirect: 'manual' });
        // signed out (or the session expired): stop until the next page load
        if (res.status === 401 || res.status === 419 || res.type === 'opaqueredirect' || res.redirected) { stopped = true; clearTimeout(timer); return; }
        if (!res.ok) return;
        const data = await res.json();
        fast = !!data.fast;
        badge(data.today, !!data.live);
        if (data.live?.incoming && !location.pathname.endsWith('/video-calls')) popup(data.live);
        else if (data.live?.incoming && data.live.ring && !seen().includes(data.live.key)) { markSeen(data.live.key); ring(); notify(data.live); }
        if (stamp !== null && data.stamp !== stamp) refreshRegions();
        stamp = data.stamp;
    } catch { /* offline: the next poll tries again */ }
}

function schedule() {
    clearTimeout(timer);
    if (stopped) return;
    const visible = document.visibilityState === 'visible';
    const active = Date.now() - lastInput < ACTIVE_MS;
    const wait = visible && (fast || active) ? FAST_MS : SLOW_MS;
    timer = setTimeout(async () => {
        await poll();
        schedule();
    }, wait);
}

function onInput() {
    unlockAudio();
    const wasIdle = Date.now() - lastInput > ACTIVE_MS;
    lastInput = Date.now();
    if (wasIdle) { poll(); schedule(); }
}

if (url) {
    poll();
    schedule();
    document.addEventListener('visibilitychange', () => { if (document.visibilityState === 'visible') { poll(); schedule(); } });
    ['keydown', 'pointerdown', 'scroll'].forEach((ev) => window.addEventListener(ev, onInput, { passive: true }));
    askBar();
}

// "Video call now" (Google Meet chosen first): open the booking form with When = Now and focus the Meet link
document.addEventListener('click', (e) => {
    const btn = e.target.closest('[data-call-now]');
    if (!btn) return;
    const box = document.querySelector(btn.dataset.callNow);
    if (!box) return;
    const now = box.querySelector('input[name="when"][value="now"]');
    if (now) now.checked = true;
    Collapse.getOrCreateInstance(box, { toggle: false }).show();
    const meet = box.querySelector('input[name="platform"][value="meet"]');
    if (meet?.checked) setTimeout(() => box.querySelector('input[name="meet_url"]')?.focus(), 350);
});
