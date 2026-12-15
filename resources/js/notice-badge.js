/**
 * 25-11-2026: live unread counters for Notices & Orders.
 * - Opening a notice ([data-notice-unread] link) marks it read at once on the page: its "New" tags go and every
 *   counter drops by one. The server marks it read when the notice opens; Back (bfcache) keeps this page state.
 * - 14-12-2026 (round 31, speed): no request of its own any more. The bell check (alert-badge.js, alerts.count: on Back,
 *   tab focus and every minute) already returns the unread notices and sends si:notice-sync with it.
 */
let current = null;

function counters() {
    return document.querySelectorAll('[data-notice-count]');
}

function setCount(n) {
    n = Math.max(0, Number(n) || 0);
    current = n;
    document.dispatchEvent(new CustomEvent('si:notice-count', { detail: { n } })); // 04-12-2026: the bell's total (alert-badge.js)
    counters().forEach((el) => {
        const max = Number(el.dataset.max || 0);
        el.textContent = max && n > max ? `${max}+` : String(n);
        el.hidden = n === 0;
        const wrap = el.closest('[data-notice-count-wrap]');
        if (wrap) {
            wrap.hidden = n === 0;
            wrap.title = n ? `${n} unread notice${n > 1 ? 's' : ''}` : 'Unread notices';
        }
    });
}

function shownCount() {
    if (current !== null) return current;
    const el = [...counters()].find((c) => !c.hidden && !c.dataset.max);
    return el ? parseInt(el.textContent, 10) || 0 : 0;
}

// "auto read": the clicked notice (and every other link to it on the page, e.g. the ticker copies) loses its New tags
document.addEventListener('click', (e) => {
    const link = e.target.closest('a[data-notice-unread]');
    if (!link || e.defaultPrevented) return;
    const href = link.getAttribute('href');
    document.querySelectorAll('a[data-notice-unread]').forEach((a) => {
        if (a.getAttribute('href') !== href) return;
        a.removeAttribute('data-notice-unread');
        a.classList.remove('is-unread');
        a.querySelectorAll('[data-notice-new]').forEach((t) => t.remove());
    });
    setCount(shownCount() - 1);
});

// the bell check's figure from the server (alert-badge.js); setCount() sends si:notice-count back, which the bell ignores when equal
document.addEventListener('si:notice-sync', (e) => setCount(e.detail?.n));
