/**
 * V15 (26-11-2026): the bell in the top bar ([data-alerts]).
 * 04-12-2026 (user request): the bell is the one notification icon: its dot is the total of the unread alerts, the
 * unread notices and the pending approvals; the menu shows a row for the notices / approvals (when any), then the alerts.
 * notice-badge.js sends si:notice-count when a notice is read on the page, so the total drops at once.
 * - The unread dot ([data-alert-count]) is fetched again every minute while the tab is visible, on focus and on Back.
 * - Opening the menu loads the latest alerts (alerts.count?items=1); a click opens the alert (marked read by the server).
 * Text is set with textContent only.
 */
const box = document.querySelector('[data-alerts]');
const url = box?.dataset.alertsUrl;

const counts = {
    alerts: Number(box?.dataset.bellAlerts) || 0,
    notices: Number(box?.dataset.bellNotices) || 0,
    approvals: Number(box?.dataset.bellApprovals) || 0,
    mobile: Number(box?.dataset.bellMobile) || 0, // 04-12-2026: pending mobile number changes
};
const ROWS = ['notices', 'approvals', 'mobile'];

function paint() {
    const total = counts.alerts + counts.notices + counts.approvals + counts.mobile;
    document.querySelectorAll('[data-alert-count]').forEach((el) => {
        el.textContent = total > 9 ? '9+' : String(total);
        el.hidden = total === 0;
    });
    ROWS.forEach((k) => {
        const row = box?.querySelector(`[data-bell-row="${k}"]`);
        if (!row) return;
        row.hidden = counts[k] === 0;
        const pill = row.querySelector(`[data-bell-count="${k}"]`);
        if (pill) pill.textContent = String(counts[k]);
    });
}

function setCount(n, key = 'alerts') {
    counts[key] = Math.max(0, Number(n) || 0);
    paint();
}

function el(tag, cls, text) {
    const e = document.createElement(tag);
    if (cls) e.className = cls;
    if (text != null) e.textContent = text;
    return e;
}

function render(items) {
    const list = box.querySelector('[data-alert-items]');
    list.replaceChildren();
    if (!items || !items.length) {
        // 04-12-2026: nothing at all waiting (no notices / approvals / mobile rows either)
        const nothing = ROWS.every((k) => counts[k] === 0);
        list.appendChild(el('div', 'alert-menu-empty', nothing ? "You're all caught up. No new notifications." : 'No alerts yet.'));
        return;
    }
    items.forEach((a) => {
        const row = el('a', `alert-menu-item${a.unread ? ' is-unread' : ''}`);
        row.href = a.url;
        const ico = el('span', 'alert-ico');
        ico.appendChild(el('i', `bi ${/^bi-[a-z0-9-]+$/.test(a.icon) ? a.icon : 'bi-bell'}`));
        const text = el('span', 'min-w-0 flex-grow-1');
        text.appendChild(el('span', 't', a.title));
        if (a.body) text.appendChild(el('span', 'b', a.body));
        text.appendChild(el('span', 'w', a.when || ''));
        row.append(ico, text);
        list.appendChild(row);
    });
}

let busy = false;
async function load(withItems = false) {
    if (!url || busy || !navigator.onLine) return;
    busy = true;
    try {
        const res = await fetch(withItems ? `${url}?items=1` : url, { cache: 'no-store', credentials: 'same-origin', headers: { Accept: 'application/json', 'X-Requested-With': 'XMLHttpRequest', 'X-Background': '1' } });
        if (res.ok && (res.headers.get('content-type') || '').includes('json')) {
            const data = await res.json();
            if (typeof data.count === 'number') counts.alerts = Math.max(0, data.count);
            if (typeof data.notices === 'number') counts.notices = Math.max(0, data.notices);
            if (typeof data.approvals === 'number') counts.approvals = Math.max(0, data.approvals);
            if (typeof data.mobile === 'number') counts.mobile = Math.max(0, data.mobile);
            paint();
            if (withItems) render(data.items);
        }
    } catch (_) {
        /* offline or signed out: keep what is shown */
    } finally {
        busy = false;
    }
}

if (box && url) {
    box.addEventListener('show.bs.dropdown', () => load(true));
    document.addEventListener('si:notice-count', (e) => { if (box.querySelector('[data-bell-row="notices"]')) setCount(e.detail?.n, 'notices'); });
    window.addEventListener('pageshow', (e) => { if (e.persisted) load(); });
    document.addEventListener('visibilitychange', () => { if (document.visibilityState === 'visible') load(); });
    setInterval(() => { if (document.visibilityState === 'visible') load(); }, 60000);
}
