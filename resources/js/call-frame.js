/*
 * 11-12-2026 (round 15, user requests "Video call section: increase the width" and "Jitsi end and web end call / cancel
 * call"): the call inside the page (vsk/partials/call-pane), shared by the Call room and the Verify form.
 *  - Jitsi IFrame API ({server}/external_api.js, settings from JitsiConfig::api() in [data-jitsi]); when the script cannot
 *    load, the plain iframe (vsk-calls.join, camera / mic allowed by VskCall::frameAllow()) as before.
 *  - Jitsi joined → POST vsk-calls.frame joined (the time on the call starts).
 *  - Hung up inside Jitsi → POST left (the clock stops), the frame closes, "Call ended · 4 min" with Rejoin, and the
 *    page's finish panel opens ([data-call-finish-open] / pulse on [data-vf-finish]).
 *  - The page's End / Completed / Cancel call (forms [data-call-end]) hang Jitsi up first, then submit.
 *  - Hide / Show, Pop out (a window, vsk-calls.js [data-call-side]), Rejoin.
 * Only on lg and up (the phone opens the call in its own tab).
 */
import { Collapse } from './bootstrap-lite';

const loaded = {};
function loadScript(src) {
    loaded[src] ??= new Promise((resolve, reject) => {
        const s = document.createElement('script');
        s.src = src;
        s.async = true;
        s.onload = () => (window.JitsiMeetExternalAPI ? resolve() : reject(new Error('no api')));
        s.onerror = () => reject(new Error('load failed'));
        document.head.appendChild(s);
        setTimeout(() => reject(new Error('timeout')), 12000);
    });
    return loaded[src];
}

export function setupCallFrame(split) {
    const panel = split?.querySelector('[data-vf-call-panel]');
    const host = panel?.querySelector('[data-vf-host]');
    if (!panel || !host) return null;
    const frame = host.querySelector('.vf-call-frame');
    const showBtn = split.querySelector('[data-vf-show]');
    const ended = panel.querySelector('[data-vf-ended]');
    const wide = window.matchMedia('(min-width: 992px)');
    const csrf = document.querySelector('meta[name="csrf-token"]')?.content ?? '';
    let cfg = null;
    try { cfg = panel.dataset.jitsi ? JSON.parse(panel.dataset.jitsi) : null; } catch { cfg = null; }
    let api = null;
    let on = false;
    let hungUpHere = false;

    const post = (event) => (panel.dataset.frameUrl ? fetch(panel.dataset.frameUrl, {
        method: 'POST', credentials: 'same-origin', keepalive: true,
        headers: { Accept: 'application/json', 'Content-Type': 'application/json', 'X-CSRF-TOKEN': csrf, 'X-Requested-With': 'XMLHttpRequest' },
        body: JSON.stringify({ event }),
    }).then((r) => {
        // 14-12-2026 (round 22, user request "video call End then Not Found"): the call was removed or replaced (410): leave
        // for the Video Calls list instead of staying on a dead call
        if (r.status === 410 && panel.dataset.callsUrl) { dispose(); location.href = panel.dataset.callsUrl; return null; }
        return r.ok ? r.json() : null;
    }).catch(() => null) : Promise.resolve(null));

    const setOn = (v) => { on = v; split.dataset.callOn = v ? '1' : '0'; };
    const setHidden = (h) => {
        panel.hidden = h;
        if (showBtn) showBtn.hidden = !h;
        split.classList.toggle('is-call-hidden', h);
    };
    const dispose = () => {
        try { api?.dispose(); } catch { /* already gone */ }
        api = null;
        if (frame) frame.removeAttribute('src');
        setOn(false);
    };

    const onLeft = async () => {
        if (!on) return;
        const fromPage = hungUpHere;
        dispose();
        if (fromPage) return; // the page's own End / Cancel is submitting
        const d = await post('left');
        if (ended) {
            ended.hidden = false;
            const t = ended.querySelector('[data-vf-ended-time]');
            if (t) t.textContent = d?.duration ? ` · ${d.duration}` : '';
        }
        host.hidden = true;
        // the finish panel: Call room (collapse) or the Verify form's Finish call (pulse)
        const fin = document.querySelector('[data-call-finish-open]');
        if (fin) Collapse.getOrCreateInstance(fin).show();
        document.querySelector('[data-vf-finish] button')?.classList.add('is-pulse');
    };

    const startPlain = () => {
        if (!frame) return;
        frame.hidden = false;
        frame.src = frame.dataset.src;
        setOn(true);
    };

    const start = async () => {
        if (on || !wide.matches || split.classList.contains('is-popped')) return;
        hungUpHere = false;
        host.hidden = false;
        if (ended) ended.hidden = true;
        if (!cfg) { startPlain(); return; }
        setOn(true);
        try {
            await loadScript(cfg.script);
            if (frame) frame.hidden = true;
            api = new window.JitsiMeetExternalAPI(cfg.domain, {
                roomName: cfg.room, parentNode: host, width: '100%', height: '100%',
                configOverwrite: cfg.configOverwrite, interfaceConfigOverwrite: cfg.interfaceConfigOverwrite, userInfo: cfg.userInfo,
            });
            api.getIFrame()?.classList.add('vf-call-frame', 'is-api');
            api.addListener('videoConferenceJoined', () => post('joined'));
            api.addListener('videoConferenceLeft', onLeft);
            api.addListener('readyToClose', onLeft);
        } catch {
            api = null;
            startPlain(); // the server's script did not load: the plain frame (no hang-up events)
        }
    };

    start();
    wide.addEventListener?.('change', start);
    split.querySelector('[data-vf-hide]')?.addEventListener('click', () => setHidden(true));
    showBtn?.addEventListener('click', () => setHidden(false));
    document.querySelectorAll('[data-vf-rejoin]').forEach((b) => b.addEventListener('click', () => {
        split.classList.remove('is-popped');
        setHidden(false);
        dispose();
        start();
    }));
    // Pop out: the window opens (vsk-calls.js); the panel stops its copy of the call
    document.addEventListener('click', (e) => {
        if (!e.target.closest('[data-vf-popout]')) return;
        hungUpHere = true;
        dispose();
        split.classList.add('is-popped');
        setHidden(true);
    });
    // the page's End / Completed / Cancel call: hang Jitsi up first, then send the form
    document.querySelectorAll('form[data-call-end]').forEach((f) => f.addEventListener('submit', (e) => {
        if (!api || f.dataset.hungUp === '1') return;
        // the Verify form's Finish call saves the draft first (verification.js), then submits again
        if (f.hasAttribute('data-vf-finish') && f.dataset.ready !== '1') return;
        e.preventDefault();
        hungUpHere = true;
        try { api.executeCommand('hangup'); } catch { /* gone */ }
        const submitter = e.submitter;
        setTimeout(() => {
            dispose();
            f.dataset.hungUp = '1';
            f.requestSubmit ? f.requestSubmit(submitter && f.contains(submitter) ? submitter : undefined) : f.submit();
        }, 400);
    }));

    return { isOn: () => on && !panel.hidden && wide.matches };
}

// the side of the call (Call room and Verify form share it): Swap side
export function setupCallSide(split, fallback = 'right') {
    if (!split) return;
    const KEY = 'vf-call-side';
    let side = fallback;
    try { const s = localStorage.getItem(KEY); if (s === 'left' || s === 'right') side = s; } catch { /* private mode */ }
    const place = () => split.classList.toggle('is-call-left', side === 'left');
    place();
    split.querySelector('[data-vf-swap]')?.addEventListener('click', () => {
        side = side === 'left' ? 'right' : 'left';
        try { localStorage.setItem(KEY, side); } catch { /* private mode */ }
        place();
    });
}

// set up every call pane of the page (the Verify form reads split.dataset.callOn for its quiet Save draft)
function init() {
    document.querySelectorAll('[data-vf-split]').forEach((split) => {
        if (split.dataset.callFrame) return;
        split.dataset.callFrame = '1';
        if (split.hasAttribute('data-room')) setupCallSide(split, 'right');
        setupCallFrame(split);
    });
}
if (document.readyState === 'loading') document.addEventListener('DOMContentLoaded', init);
else init();
