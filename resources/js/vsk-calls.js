// 09-12-2026 (user request): VSK ↔ CRCC video calls, live.
//  - polls vsk-calls.live (body[data-vsk-calls-url]): every 10 s while the user has an open call today or used the page
//    in the last 10 minutes, else every 30 s; also while the tab is in the background (30 s), so a CRCC with the app
//    behind another tab still gets the call. Stops once signed out (401 / 419 / redirect).
//  - an incoming open call (booked by the other person) pops up (#vskCallPopup) once per call, with the caller's type
//    and name; while it "rings" (live.ring) it also plays a ring tone, vibrates and shows a system notification
//    (Notification API; click = open the call). Permission is asked from a small "Allow call alerts" bar, on a tap.
//  - today's call count updates the Video Calls badge
//  - when today's calls change, every [data-calls-live][id] region of the page reloads quietly (live calls at the top)
//  - 10-12-2026 (user request "CRCC: notify when a video call is scheduled / rescheduled"): data.alert (the newest unread
//    video call alert of the last 10 minutes) shows once as a small pop-up at the bottom (View opens it, marking it read)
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
            body: `${live.school ? `${live.school}\n` : ''}${live.platform} · ${live.time}${live.agenda ? ` · ${live.agenda}` : ''}\nTap to join`,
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
    // 16-12-2026 (round 56): not over a call (Call room / verify form): it covered the checklist answers
    if (document.querySelector('[data-vf-split]')) return;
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
    // 16-12-2026 (round 56): the school the call is about
    const school = el.querySelector('[data-call-school]');
    if (school) { school.textContent = live.school || ''; school.hidden = !live.school; }
    const tip = el.querySelector('[data-call-tip]');
    if (tip) tip.hidden = !live.meet;
    const join = el.querySelector('[data-call-join]');
    join.href = live.join;
    join.onclick = () => { stopRing(); note?.close(); Modal.getOrCreateInstance(el).hide(); };
    el.addEventListener('hidden.bs.modal', () => { stopRing(); }, { once: true });
    Modal.getOrCreateInstance(el).show();
}

const ALERT_KEY = 'si-call-alert-seen';
function alertToast(a) {
    let done = [];
    try { done = JSON.parse(localStorage.getItem(ALERT_KEY) || '[]'); } catch { /* private mode */ }
    if (!a || done.includes(a.id) || document.querySelector('.call-alert')) return;
    try { localStorage.setItem(ALERT_KEY, JSON.stringify([...done, a.id].slice(-30))); } catch { /* private mode */ }
    const icon = { video_call_cancelled: 'bi-x-circle', video_call_rescheduled: 'bi-calendar-event', video_call_completed: 'bi-check2-circle' }[a.kind] || 'bi-camera-video';
    const box = document.createElement('div');
    box.className = `call-alert is-${a.kind.replace('video_call_', '')}`;
    box.setAttribute('role', 'status');
    box.innerHTML = `<span class="call-alert-ic"><i class="bi ${icon}"></i></span><div class="call-alert-text"><strong></strong><span></span></div>
        <a class="btn btn-sm btn-primary" href="">View</a><button type="button" class="btn-close" aria-label="Close"></button>`;
    box.querySelector('strong').textContent = a.title;
    box.querySelector('.call-alert-text span').textContent = a.body;
    box.querySelector('a').href = a.url;
    box.querySelector('.btn-close').addEventListener('click', () => box.remove());
    document.body.appendChild(box);
    setTimeout(() => box.remove(), 60000);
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
        const res = await fetch(location.href, { headers: { 'X-Filter-Partial': '1', Accept: 'text/html', 'X-Background': '1' }, cache: 'no-store', credentials: 'same-origin' });
        if (!res.ok || res.redirected) return;
        const doc = new DOMParser().parseFromString(await res.text(), 'text/html');
        mine.forEach((r) => {
            const fresh = doc.getElementById(r.id);
            if (fresh) r.replaceWith(document.importNode(fresh, true));
        });
        applyTsFilter();
        // 11-12-2026 (round 15): the header's "Live · hh:mm"
        const up = doc.querySelector('[data-vsk-updated]');
        document.querySelectorAll('[data-vsk-updated]').forEach((el) => { if (up) el.textContent = up.textContent; });
    } catch { /* offline: try again next time */ }
}

// 10-12-2026 (user request "VSK: focus on the CRCC Today's Schools, Active within the radius"): the tabs of the Desk's
// CRCC Today's Schools (All / At school / Online / Inspection started / Not started) show the matching CRCC cards of the
// page ([data-ts-tags] on each card); the choice is kept when the panel reloads by itself.
let tsFilter = 'all';
function applyTsFilter() {
    // 10-12-2026 (round 7): the tabs moved to Active CRCCs (#vsk-active); Today's Schools filters on the server (?tsf=)
    const panel = document.getElementById('vsk-active');
    if (!panel) return;
    panel.querySelectorAll('[data-ts-filter]').forEach((b) => {
        const on = b.dataset.tsFilter === tsFilter;
        b.classList.toggle('is-active', on);
        b.setAttribute('aria-pressed', on ? 'true' : 'false');
    });
    let shown = 0;
    panel.querySelectorAll('[data-ts-tags]').forEach((card) => {
        const ok = tsFilter === 'all' || card.dataset.tsTags.split(' ').includes(tsFilter);
        card.hidden = !ok;
        if (ok) shown++;
    });
    const none = panel.querySelector('[data-ts-none]');
    if (none) none.hidden = shown > 0;
}
document.addEventListener('click', (e) => {
    const b = e.target.closest('#vsk-active [data-ts-filter]');
    // 11-12-2026 (round 15): the header counters (Logged in / Near now / Inspecting) open that tab
    const jump = e.target.closest('[data-ts-jump]');
    if (!b && !jump) return;
    tsFilter = b ? b.dataset.tsFilter : jump.dataset.tsJump;
    applyTsFilter();
});

// 11-12-2026 (round 15, user request "all dashboard data auto populated, refresh without reloading the url"): besides the
// change stamp, the live regions refresh every 60 s while the page is visible
setInterval(() => {
    if (document.visibilityState === 'visible' && document.querySelector('[data-calls-live][id]')) refreshRegions();
}, 60000);

let stamp = null;
let timer = null;
let stopped = false;
let fast = false;
let lastInput = Date.now();

async function poll() {
    if (stopped) return;
    try {
        // 16-12-2026 (round 56): X-Requested-With, so Laravel never keeps this poll as the "previous page" (back() after a
        // refused form landed on its JSON)
        const res = await fetch(url, { headers: { Accept: 'application/json', 'X-Background': '1', 'X-Requested-With': 'XMLHttpRequest' }, cache: 'no-store', credentials: 'same-origin', redirect: 'manual' });
        // signed out (or the session expired): stop until the next page load
        if (res.status === 401 || res.status === 419 || res.type === 'opaqueredirect' || res.redirected) { stopped = true; clearTimeout(timer); return; }
        if (!res.ok) return;
        const data = await res.json();
        fast = !!data.fast;
        badge(data.today, !!data.live);
        const freshCall = !!(data.live?.incoming && !seen().includes(data.live.key)); // before popup() marks it seen
        if (data.live?.incoming && !location.pathname.endsWith('/video-calls')) popup(data.live);
        else if (data.live?.incoming && data.live.ring && !seen().includes(data.live.key)) { markSeen(data.live.key); ring(); notify(data.live); }
        // 16-12-2026 (round 56): an alert (e.g. "completed") shows unless a new incoming call is popping up right now
        if (data.alert && !freshCall) alertToast(data.alert);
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

// 16-12-2026 (round 56, test report: two quick taps booked two calls): a schedule / reschedule / call-now form is sent
// once; its buttons come back after a few seconds (a form opening a new tab leaves the page where it is) or on Back
document.addEventListener('submit', (e) => {
    const f = e.target;
    if (!(f instanceof HTMLFormElement) || !f.matches('form.vsk-schedule, form[data-vsk-resched-form], form[data-call-once]')) return;
    setTimeout(() => {
        if (e.defaultPrevented) return;
        const btns = [...f.querySelectorAll('button[type="submit"], button:not([type])')].filter((b) => !b.disabled);
        btns.forEach((b) => { b.disabled = true; });
        setTimeout(() => btns.forEach((b) => { b.disabled = false; }), 5000);
    }, 0);
});
window.addEventListener('pageshow', (e) => {
    if (e.persisted) document.querySelectorAll('form.vsk-schedule button[disabled], form[data-vsk-resched-form] button[disabled], form[data-call-once] button[disabled]').forEach((b) => { b.disabled = false; });
});

if (url) {
    poll();
    schedule();
    document.addEventListener('visibilitychange', () => { if (document.visibilityState === 'visible') { poll(); schedule(); } });
    ['keydown', 'pointerdown', 'scroll'].forEach((ev) => window.addEventListener(ev, onInput, { passive: true }));
    askBar();
}

// 09-12-2026 (user request "schedule from a popup"): #vsk-schedule-modal, opened by [data-vsk-schedule] / [data-call-now]
// with data-crcc (and data-school): the CRCC and the school are filled (syncBook), When as asked.
// 10-12-2026 (later, user request "CRCC and school, remove inspection wise"): no inspection picker any more.
// 10-12-2026 (user request "Schedule Call more attractive popup"): the date shows only for Later, the Meet link only for
// Google Meet, and the popup header names the CRCC chosen
function syncScheduleUi(form) {
    if (!form) return;
    const later = form.querySelector('input[name="when"][value="later"]');
    const meet = form.querySelector('input[name="platform"][value="meet"]');
    const atBox = form.querySelector('[data-vsk-at-box]');
    const meetBox = form.querySelector('[data-vsk-meet-box]');
    if (atBox) atBox.hidden = !!later && !later.checked;
    if (meetBox) meetBox.hidden = !meet?.checked;
    const who = form.closest('.modal')?.querySelector('[data-vsk-who]');
    const sel = form.querySelector('[data-vsk-crcc]');
    if (who && sel) who.textContent = sel.value ? sel.selectedOptions[0].textContent.replace(/^●\s*/, '') : 'Choose the CRCC';
    // 10-12-2026 (round 6): the popup's summary card (CRCC, school, when, platform)
    const sum = form.querySelector('.vsk-sched-sum');
    if (sum) {
        const put = (k, v) => { const n = sum.querySelector(`[data-vsk-sum-${k}]`); if (n) n.textContent = v; };
        if (sel) {
            const name = sel.value ? sel.selectedOptions[0].textContent.replace(/^●\s*/, '').split(' · ')[0] : 'Choose the CRCC';
            put('who', name);
            put('initials', sel.value ? name.trim().charAt(0).toUpperCase() : '?');
        }
        const sch = form.querySelector('[data-vsk-school]');
        put('school', sch && sch.value ? sch.selectedOptions[0].textContent.split(' (')[0] : 'General call');
        const at = form.querySelector('input[name="scheduled_at"]');
        let when = 'Now';
        if (later?.checked) {
            const d = at?.value ? new Date(at.value) : null;
            when = d && !Number.isNaN(d.getTime()) ? d.toLocaleString('en-IN', { day: '2-digit', month: 'short', hour: '2-digit', minute: '2-digit' }) : 'Later';
        }
        put('when', when);
        const pf = form.querySelector('input[name="platform"]:checked');
        put('pf', pf ? (form.querySelector(`label[for="${pf.id}"] b`)?.textContent ?? pf.value) : '—');
    }
    // 10-12-2026 (round 7, user request "the video call schedule button is not understood"): the button says what happens
    const btn = form.querySelector('[data-vsk-submit]');
    if (btn) {
        const label = btn.querySelector('[data-vsk-submit-label]');
        const icon = btn.querySelector('i');
        const now = !!later && !later.checked;
        let text = 'Schedule call';
        if (now) text = 'Start call now';
        else {
            const at = form.querySelector('input[name="scheduled_at"]');
            const d = at?.value ? new Date(at.value) : null;
            if (d && !Number.isNaN(d.getTime())) text = `Schedule for ${d.toLocaleString('en-IN', { weekday: 'short', day: 'numeric', month: 'short', hour: 'numeric', minute: '2-digit' })}`;
        }
        if (label) label.textContent = text;
        if (icon) icon.className = `bi ${now ? 'bi-lightning-charge-fill' : 'bi-calendar-check'}`;
        btn.classList.toggle('btn-success', now);
        btn.classList.toggle('btn-primary', !now);
    }
}
// 10-12-2026 (round 6): agenda quick picks fill the agenda
document.addEventListener('click', (e) => {
    const b = e.target.closest('[data-vsk-agenda-pick]');
    if (!b) return;
    const input = b.closest('form')?.querySelector('[data-vsk-agenda]');
    if (!input) return;
    input.value = b.dataset.vskAgendaPick;
    input.dataset.touched = '1';
    b.parentElement.querySelectorAll('[data-vsk-agenda-pick]').forEach((x) => x.classList.toggle('is-on', x === b));
});
document.addEventListener('change', (e) => {
    if (e.target.matches('form.vsk-schedule input[name="when"], form.vsk-schedule input[name="platform"], form.vsk-schedule [data-vsk-crcc], form.vsk-schedule [data-vsk-school], form.vsk-schedule input[name="scheduled_at"]')) {
        syncScheduleUi(e.target.form);
    }
});
document.querySelectorAll('form.vsk-schedule').forEach(syncScheduleUi);

function openSchedule(modal, { crcc = '', school = '', now = false } = {}) {
    const form = modal.querySelector('form');
    if (!form) return;
    const sel = form.querySelector('[data-vsk-crcc]');
    const agenda = form.querySelector('[data-vsk-agenda]');
    if (agenda) agenda.dataset.touched = '';
    if (sel) sel.value = crcc;
    syncBook(form, 'open', school);
    const when = form.querySelector(`input[name="when"][value="${now ? 'now' : 'later'}"]`);
    if (when) when.checked = true;
    syncScheduleUi(form);
    Modal.getOrCreateInstance(modal).show();
    const meet = form.querySelector('input[name="platform"][value="meet"]');
    setTimeout(() => (now && meet?.checked ? form.querySelector('input[name="meet_url"]') : (crcc || !sel ? form.querySelector('[data-vsk-school]') : sel))?.focus(), 350);
}
document.addEventListener('click', (e) => {
    const btn = e.target.closest('[data-vsk-schedule]');
    const modal = btn && document.getElementById('vsk-schedule-modal');
    if (!modal) return;
    openSchedule(modal, { crcc: btn.dataset.crcc || '', school: btn.dataset.school || '' });
});

// "Video call now" (Google Meet chosen first): open the booking form with When = Now and focus the Meet link
document.addEventListener('click', (e) => {
    const btn = e.target.closest('[data-call-now]');
    if (!btn) return;
    const box = document.querySelector(btn.dataset.callNow);
    if (!box) return;
    if (box.classList.contains('modal')) {
        openSchedule(box, { crcc: btn.dataset.crcc || '', school: btn.dataset.school || '', now: true });
        return;
    }
    const now = box.querySelector('input[name="when"][value="now"]');
    if (now) now.checked = true;
    syncScheduleUi(box.querySelector('form.vsk-schedule'));
    Collapse.getOrCreateInstance(box, { toggle: false }).show();
    const meet = box.querySelector('input[name="platform"][value="meet"]');
    if (meet?.checked) setTimeout(() => box.querySelector('input[name="meet_url"]')?.focus(), 350);
});

// 09-12-2026 (user request "reschedule, by the CRCC and the VSK"): [data-vsk-resched] fills #vsk-resched-modal
document.addEventListener('click', (e) => {
    const btn = e.target.closest('[data-vsk-resched]');
    const modal = btn && document.getElementById('vsk-resched-modal');
    if (!modal) return;
    const form = modal.querySelector('[data-vsk-resched-form]');
    form.action = btn.dataset.action;
    form.querySelector('[data-vsk-resched-url]').value = btn.dataset.action;
    modal.querySelector('[data-vsk-resched-with]').textContent = btn.dataset.with || '';
    form.querySelector('[data-vsk-resched-with-in]').value = btn.dataset.with || '';
    modal.querySelector('[data-vsk-resched-from]').textContent = btn.dataset.from ? `, now ${btn.dataset.from}` : '';
    const at = form.querySelector('input[name="scheduled_at"]');
    at.value = btn.dataset.when || '';
    at.classList.remove('is-invalid');
    modal.querySelector('[data-vsk-resched-note]').hidden = btn.dataset.stage !== 'during';
    Modal.getOrCreateInstance(modal).show();
    setTimeout(() => at.focus(), 350);
});

// a popup the server refused (validation errors) opens again with the message
document.querySelectorAll('.modal[data-vsk-reopen]').forEach((m) => Modal.getOrCreateInstance(m).show());

// 11-12-2026 (round 18, user request "when scheduling a video call fails, show the error properly: not possible at this
// time as per the settings, and others"): the time is checked before sending (office hours of Session & Office Hours,
// not in the past) and the message shows under the time; the server keeps the final check
const officeMsg = (f) => `Video calls are made in office hours, ${f.dataset.officeLabel}. Choose a time in them.`;
function timeProblem(form) {
    const at = form.querySelector('input[name="scheduled_at"]');
    const later = form.querySelector('input[name="when"][value="later"]');
    if (!at || (later && !later.checked) || !at.value) return '';
    const d = new Date(at.value);
    if (!Number.isNaN(d.getTime()) && d.getTime() < Date.now() - 5 * 60000) return 'Choose a time from now on.';
    const hm = at.value.slice(11, 16);
    const s = (form.dataset.officeStart || '').slice(0, 5);
    const end = (form.dataset.officeEnd || '').slice(0, 5);
    if (s && end && hm && (hm < s || hm >= end)) return officeMsg(form);
    return '';
}
function showTimeMsg(form, msg) {
    const at = form.querySelector('input[name="scheduled_at"]');
    const box = form.querySelector('[data-vsk-at-msg]');
    at?.classList.toggle('is-invalid', !!msg);
    if (box) { box.hidden = !msg; box.textContent = msg; }
}
document.addEventListener('submit', (e) => {
    const form = e.target.closest?.('form.vsk-schedule, form[data-vsk-resched-form]');
    if (!form) return;
    const msg = timeProblem(form);
    showTimeMsg(form, msg);
    if (msg) {
        e.preventDefault();
        e.stopImmediatePropagation();
        form.querySelector('input[name="scheduled_at"]')?.focus();
    }
}, true);
document.addEventListener('change', (e) => {
    const form = e.target.closest?.('form.vsk-schedule, form[data-vsk-resched-form]');
    if (form && e.target.matches('input[name="scheduled_at"], input[name="when"]')) showTimeMsg(form, timeProblem(form));
});
// a new opening starts clean (no message of the last try)
document.addEventListener('show.bs.modal', (e) => {
    e.target.querySelectorAll('[data-vsk-sched-err]').forEach((n) => n.remove());
    e.target.querySelectorAll('form.vsk-schedule, form[data-vsk-resched-form]').forEach((f) => {
        f.querySelectorAll('.is-invalid').forEach((n) => n.classList.remove('is-invalid'));
        showTimeMsg(f, '');
    });
});

// 09-12-2026 (user request "verify the data during the call, the form open on one side"): [data-call-side="join url"]
// opens the call in a side window on the left half of the screen; the link itself (the verification form) opens here.
// On phones (no room for two windows) the call opens in its own tab.
export function openCallSide(joinUrl) {
    const wide = window.screen.availWidth >= 1000;
    const w = Math.round(window.screen.availWidth / 2);
    const h = window.screen.availHeight;
    const win = wide
        ? window.open(joinUrl, 'ssa-call', `popup=yes,left=0,top=0,width=${w},height=${h}`)
        : window.open(joinUrl, '_blank');
    try { win?.focus(); } catch { /* another origin */ }
    return win;
}

document.addEventListener('click', (e) => {
    const a = e.target.closest('[data-call-side]');
    if (!a) return;
    if (!a.getAttribute('href')) e.preventDefault(); // "Rejoin call": only the side window
    openCallSide(a.dataset.callSide);
});

// 10-12-2026 (later, user request "Video call schedule: CRCC and school, remove inspection wise"): form[data-vsk-book] asks
// the CRCC and the school only. The school list: the CRCC's Today's Schools (in the page, filtered by CRCC), then "Other
// schools of the cluster" from vsk.crcc-schools ([data-schools-url], fetched once per CRCC); none = a general call.
const schoolLists = new Map();
const crccOf = (form) => form.querySelector('[data-vsk-crcc]')?.value || form.dataset.crccFixed || '';
function syncBook(form, from, want = '') {
    const sch = form.querySelector('[data-vsk-school]');
    if (!sch) return;
    const key = crccOf(form);
    const todayG = sch.querySelector('[data-vsk-today-group]');
    const clusterG = sch.querySelector('[data-vsk-cluster-group]');
    const hint = form.querySelector('[data-vsk-school-hint]');
    const keep = want || sch.value;
    const has = (v) => !!v && [...sch.options].some((o) => o.value === v && !o.hidden);
    todayG?.querySelectorAll('option[data-crcc]').forEach((o) => { o.hidden = o.disabled = !!key && o.dataset.crcc !== key; });
    if (todayG) todayG.hidden = ![...todayG.querySelectorAll('option')].some((o) => !o.hidden);
    if (clusterG && clusterG.dataset.crcc !== key) { clusterG.innerHTML = ''; clusterG.hidden = true; clusterG.dataset.crcc = key; }
    sch.value = has(keep) ? keep : '';
    if (!clusterG || !form.dataset.schoolsUrl) return;
    if (!key) {
        if (hint) { hint.hidden = false; hint.textContent = 'Choose the CRCC first to list the schools of their cluster.'; }
        return;
    }
    if (clusterG.children.length) { if (hint) hint.hidden = true; return; }
    if (hint) { hint.hidden = false; hint.textContent = 'Loading the schools of the cluster…'; }
    let list = schoolLists.get(key);
    if (!list) {
        list = fetch(form.dataset.schoolsUrl.replace('__ID__', encodeURIComponent(key)), {
            credentials: 'same-origin', headers: { Accept: 'application/json', 'X-Requested-With': 'XMLHttpRequest' },
        }).then((r) => (r.ok ? r.json() : Promise.reject(r)));
        schoolLists.set(key, list);
    }
    list.then((rows) => {
        if (crccOf(form) !== key || clusterG.children.length) return;
        const inToday = new Set([...(todayG?.querySelectorAll('option:not([hidden])') || [])].map((o) => o.value));
        rows.filter((s) => !inToday.has(s.key)).forEach((s) => {
            const o = document.createElement('option');
            o.value = s.key;
            o.textContent = `${s.name} (${s.udise})`;
            clusterG.appendChild(o);
        });
        clusterG.hidden = clusterG.children.length === 0;
        if (has(keep)) sch.value = keep;
        if (hint) {
            hint.hidden = rows.length > 0;
            hint.textContent = 'No schools found in this cluster.';
        }
    }).catch(() => {
        schoolLists.delete(key);
        if (hint) { hint.hidden = false; hint.textContent = 'The other schools could not be loaded: choose from Today\'s Schools, or open the popup again.'; }
    });
}
document.addEventListener('change', (e) => {
    const form = e.target.closest('form[data-vsk-book]');
    if (form && e.target.matches('[data-vsk-crcc]')) syncBook(form, 'crcc');
});
// a form with its CRCC fixed (a CRCC's own page) lists the cluster's schools at once
document.querySelectorAll('form[data-vsk-book][data-crcc-fixed]').forEach((form) => syncBook(form, 'open'));
// 11-12-2026 (round 18): the refused popup keeps its school: list the cluster's schools again and select it
document.querySelectorAll('form[data-vsk-book] [data-vsk-school-old]').forEach((sch) => syncBook(sch.form, 'open', sch.dataset.vskSchoolOld));

// 10-12-2026 (user request "upcoming call timing displayed properly"): <x-call-time> [data-call-at] keeps "in 25 min" /
// "Live now" / "started 8 min ago" fresh (App\Support\CallTime::relative()), every 30 s
function span(mins) {
    if (mins < 60) return `${Math.max(1, mins)} min`;
    if (mins < 1440) { const h = Math.floor(mins / 60); const m = mins % 60; return `${h} h${m ? ` ${m} min` : ''}`; }
    const d = Math.round(mins / 1440);
    return `${d} day${d === 1 ? '' : 's'}`;
}
function relative(iso) {
    const mins = Math.floor((new Date(iso).getTime() - Date.now()) / 60000);
    if (mins > 0) return `in ${span(mins)}`;
    if (mins === 0) return 'Live now';
    return -mins <= 60 ? `started ${span(-mins)} ago` : 'missed';
}
function tickTimes() {
    document.querySelectorAll('[data-call-at]').forEach((el) => {
        const rel = el.querySelector('[data-call-rel]');
        if (!rel) return;
        const text = relative(el.dataset.callAt);
        rel.textContent = text;
        el.classList.toggle('is-live', !text.startsWith('in ') && text !== 'missed');
        el.classList.toggle('is-missed', text === 'missed');
    });
}
setInterval(tickTimes, 30000);
document.addEventListener('input', (e) => {
    if (e.target.matches('form[data-vsk-book] [data-vsk-agenda]')) e.target.dataset.touched = '1';
});

// 09-12-2026 (user request "Clusters & CRCCs: Inspections opens a popup list"): [data-vsk-insp-pop="url"] loads the last
// CRCC inspections of a cluster / block into the shared #vsk-insp-modal.
document.addEventListener('click', async (e) => {
    const btn = e.target.closest('[data-vsk-insp-pop]');
    if (!btn) return;
    const el = document.getElementById('vsk-insp-modal');
    if (!el) return;
    e.preventDefault();
    const body = el.querySelector('[data-vsk-insp-body]');
    el.querySelector('[data-vsk-insp-title]').textContent = btn.dataset.title || 'Inspections';
    body.innerHTML = '<div class="text-center py-5 text-secondary"><span class="spinner-border spinner-border-sm me-2"></span>Loading inspections…</div>';
    Modal.getOrCreateInstance(el).show();
    try {
        const res = await fetch(btn.dataset.vskInspPop, { headers: { Accept: 'text/html', 'X-Requested-With': 'XMLHttpRequest' }, cache: 'no-store', credentials: 'same-origin' });
        if (!res.ok || res.redirected) throw new Error(String(res.status));
        body.innerHTML = await res.text();
    } catch {
        body.innerHTML = '<div class="text-center py-4 text-danger"><i class="bi bi-exclamation-triangle me-1"></i>The inspections could not be loaded. Please try again.</div>';
    }
});
