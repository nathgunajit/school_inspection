/**
 * V15 (26-11-2026): the bell in the top bar ([data-alerts]).
 * 04-12-2026 (user request): the bell is the one notification icon: its dot is the total of the unread alerts, the
 * unread notices and the pending approvals; the menu shows a row for the notices / approvals (when any), then the alerts.
 * notice-badge.js sends si:notice-count when a notice is read on the page, so the total drops at once.
 * - The unread dot ([data-alert-count]) is fetched again every minute while the tab is visible, on focus and on Back.
 * - Opening the menu loads the latest alerts (alerts.count?items=1); a click opens the alert (marked read by the server).
 * - 15-12-2026 (round 34): unread / read rows have their own colours; × removes one alert, Mark all read / Clear all in the
 *   menu's Alerts row (alerts.destroy / alerts.read-all / alerts.clear, JSON).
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
    const acts = box.querySelector('[data-alert-acts]');
    if (acts) acts.hidden = !(items && items.length);
    const readAll = box.querySelector('[data-alert-readall]');
    if (readAll) readAll.hidden = !(items || []).some((a) => a.unread);
    if (!items || !items.length) {
        // 04-12-2026: nothing at all waiting (no notices / approvals / mobile rows either)
        const nothing = ROWS.every((k) => counts[k] === 0);
        list.appendChild(el('div', 'alert-menu-empty', nothing ? "You're all caught up. No new notifications." : 'No alerts yet.'));
        return;
    }
    // 15-12-2026 (round 34): unread / read colours (is-unread / is-read), a New pill and a × to remove the alert
    items.forEach((a) => {
        const row = el('div', `alert-menu-item is-alert ${a.unread ? 'is-unread' : 'is-read'}`);
        const go = el('a', 'alert-go');
        go.href = a.url;
        const ico = el('span', 'alert-ico');
        ico.appendChild(el('i', `bi ${/^bi-[a-z0-9-]+$/.test(a.icon) ? a.icon : 'bi-bell'}`));
        const text = el('span', 'min-w-0 flex-grow-1');
        text.appendChild(el('span', 't', a.title));
        if (a.body) text.appendChild(el('span', 'b', a.body));
        text.appendChild(el('span', 'w', a.when || ''));
        go.append(ico, text);
        if (a.unread) go.appendChild(el('span', 'alert-new', 'New'));
        row.appendChild(go);
        if (a.del) {
            const del = el('button', 'alert-del');
            del.type = 'button';
            del.dataset.alertDel = a.del;
            del.title = 'Remove this alert';
            del.setAttribute('aria-label', `Remove alert: ${a.title}`);
            del.appendChild(el('i', 'bi bi-x-lg'));
            row.appendChild(del);
        }
        list.appendChild(row);
    });
}

/** 15-12-2026 (round 34): Mark all read, Clear all and the × of one alert (user actions: no X-Background). */
async function send(method, href) {
    const token = document.querySelector('meta[name="csrf-token"]')?.content || '';
    const res = await fetch(href, { method, credentials: 'same-origin', headers: { Accept: 'application/json', 'X-Requested-With': 'XMLHttpRequest', 'X-CSRF-TOKEN': token } });
    if (!res.ok) throw new Error(String(res.status));
    return res.json();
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
            if (typeof data.notices === 'number') {
                counts.notices = Math.max(0, data.notices);
                document.dispatchEvent(new CustomEvent('si:notice-sync', { detail: { n: counts.notices } })); // 14-12-2026: the notice counters (notice-badge.js)
            }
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
    // 15-12-2026 (round 34, user request "remove all from the list"): × of one alert, Mark all read, Clear all
    box.addEventListener('click', async (e) => {
        const del = e.target.closest('[data-alert-del]');
        const readAll = e.target.closest('[data-alert-readall]');
        const clear = e.target.closest('[data-alert-clear]');
        if (!del && !readAll && !clear) return;
        e.preventDefault();
        e.stopPropagation();
        try {
            if (del) {
                const data = await send('DELETE', del.dataset.alertDel);
                del.closest('.alert-menu-item')?.remove();
                setCount(data.count);
                if (!box.querySelector('.alert-menu-item.is-alert')) render([]);
            } else if (readAll) {
                await send('POST', readAll.dataset.url);
                setCount(0);
                load(true);
            } else if (clear) {
                if (!window.confirm('Remove every alert from your list?')) return;
                await send('DELETE', clear.dataset.url);
                setCount(0);
                render([]);
            }
        } catch (_) {
            window.toast?.('Could not update the alerts. Try again.', 'danger');
        }
    });
    document.addEventListener('si:notice-count', (e) => { if (box.querySelector('[data-bell-row="notices"]')) setCount(e.detail?.n, 'notices'); });
    window.addEventListener('pageshow', (e) => { if (e.persisted) load(); });
    document.addEventListener('visibilitychange', () => { if (document.visibilityState === 'visible') load(); });
    setInterval(() => { if (document.visibilityState === 'visible') load(); }, 60000);
}
