// 03-12-2026: the State Admin dashboard's Top 10 drill-down report (District → Block → Cluster). The level tabs, the
// breadcrumb, a drill name (district → its blocks, block → its clusters) and the District / Block filters fetch the card
// from dashboard.top (DashboardTopController) and swap it in place: no page reload. Delegated, so a swapped card works
// again without setup. A newer request cancels the older one; a failure keeps the card and says so under the header.

const pending = new WeakMap(); // card -> AbortController

async function refresh(card, url, focusSelector) {
    pending.get(card)?.abort();
    const ctl = new AbortController();
    pending.set(card, ctl);
    card.classList.add('is-loading');
    card.setAttribute('aria-busy', 'true');
    try {
        const res = await fetch(url, { headers: { 'X-Requested-With': 'XMLHttpRequest', Accept: 'text/html' }, credentials: 'same-origin', cache: 'no-store', signal: ctl.signal });
        if (!res.ok) throw new Error(String(res.status));
        const tpl = document.createElement('template');
        tpl.innerHTML = (await res.text()).trim();
        const fresh = tpl.content.querySelector('[data-top-card]');
        if (!fresh) throw new Error('no card'); // e.g. the session ended and the login page came back
        card.replaceWith(fresh);
        (focusSelector && fresh.querySelector(focusSelector) || fresh.querySelector('.top-tabs .active'))?.focus({ preventScroll: true });
        document.dispatchEvent(new CustomEvent('si:content', { detail: { url: String(url) } }));
    } catch (e) {
        if (e.name === 'AbortError') return;
        card.classList.remove('is-loading');
        card.removeAttribute('aria-busy');
        if (!card.querySelector('.top-card-error')) {
            card.querySelector('.chart-head')?.insertAdjacentHTML('afterend', '<p class="top-card-error" role="alert">Could not load the list. Check the connection and try again.</p>');
        }
    } finally {
        if (pending.get(card) === ctl) pending.delete(card);
    }
}

// tabs, breadcrumb and drill names
document.addEventListener('click', (e) => {
    const el = e.target.closest('[data-top-card] [data-top-href]');
    if (!el || e.defaultPrevented || e.button !== 0 || e.metaKey || e.ctrlKey || e.shiftKey || e.altKey) return;
    e.preventDefault();
    refresh(el.closest('[data-top-card]'), el.dataset.topHref);
});

// District / Block filters
document.addEventListener('change', (e) => {
    const select = e.target.closest('[data-top-card] [data-top-filter] select');
    if (!select) return;
    const form = select.form;
    const url = new URL(form.dataset.topAction, location.href);
    const district = form.querySelector('[data-top-district]')?.value || '';
    if (district) url.searchParams.set('district_id', district);
    // a new district clears the block (its blocks are different)
    if (!select.hasAttribute('data-top-district') && select.value) url.searchParams.set('block_id', select.value);
    refresh(select.closest('[data-top-card]'), url.toString(), '#' + select.id);
});
