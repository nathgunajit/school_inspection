// 03-12-2026: State Admin dashboard Top 10 cards (clusters / blocks / districts). Choosing a District or Block fetches
// just that card from dashboard.top (DashboardTopController) and swaps it in place: no page reload, the other cards
// keep their own filters. Delegated, so a swapped card works again without setup. A failed request leaves the card as
// it was and says so under the header.

const pending = new WeakMap(); // card -> AbortController (a newer choice cancels the older request)

async function refresh(card, params) {
    pending.get(card)?.abort();
    const ctl = new AbortController();
    pending.set(card, ctl);
    const url = new URL(card.dataset.topUrl, location.href);
    url.search = params.toString();
    card.classList.add('is-loading');
    card.setAttribute('aria-busy', 'true');
    try {
        const res = await fetch(url, { headers: { 'X-Requested-With': 'XMLHttpRequest', Accept: 'text/html' }, credentials: 'same-origin', cache: 'no-store', signal: ctl.signal });
        if (!res.ok) throw new Error(String(res.status));
        const tpl = document.createElement('template');
        tpl.innerHTML = (await res.text()).trim();
        const fresh = tpl.content.querySelector('[data-top-card]');
        if (!fresh) throw new Error('no card');
        card.replaceWith(fresh);
        fresh.querySelector('[data-top-filter] select')?.focus({ preventScroll: true });
        document.dispatchEvent(new CustomEvent('si:content', { detail: { url: url.toString() } }));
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

document.addEventListener('change', (e) => {
    const select = e.target.closest('[data-top-card] [data-top-filter] select');
    if (!select) return;
    const card = select.closest('[data-top-card]');
    const params = new URLSearchParams();
    const district = card.querySelector('[data-top-district]')?.value || '';
    if (district) params.set('district_id', district);
    // a new district clears the block (its blocks are different)
    if (!select.hasAttribute('data-top-district')) {
        const block = select.value;
        if (block) params.set('block_id', block);
    }
    refresh(card, params);
});
