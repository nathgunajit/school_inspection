// 03-12-2026: the State Admin dashboard's Top 10 drill-down report (District → Block → Cluster). The level tabs, the
// breadcrumb, a drill name (district → its blocks, block → its clusters) and the District / Block filters fetch the card
// from dashboard.top (DashboardTopController) and swap it in place: no page reload. Delegated, so a swapped card works
// again without setup. A newer request cancels the older one; a failure keeps the card and says so under the header.

import { loadPartial } from './filter-partial';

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

// 04-12-2026 (later, user request): the Block MIS cluster-wise list, Descending / Ascending by coverage % (ties: more
// schools inspected, then the name); the rows are reordered in place and the rank badges renumbered.
document.addEventListener('click', (e) => {
    const btn = e.target.closest('[data-top-card] [data-area-sort]');
    if (!btn) return;
    const card = btn.closest('[data-top-card]');
    const list = card.querySelector('.area-bars');
    if (!list) return;
    const asc = btn.dataset.areaSort === 'asc';
    card.querySelectorAll('[data-area-sort]').forEach((b) => { b.classList.toggle('active', b === btn); b.setAttribute('aria-pressed', String(b === btn)); });
    const rows = [...list.querySelectorAll('.area-bar-row[data-pct]')];
    const name = (r) => r.dataset.name || '';
    rows.sort((a, b) => {
        const d = (+a.dataset.pct - +b.dataset.pct) || (+a.dataset.done - +b.dataset.done);
        return (asc ? d : -d) || name(a).localeCompare(name(b), undefined, { numeric: true, sensitivity: 'base' });
    });
    rows.forEach((r, i) => { list.appendChild(r); const rank = r.querySelector('.area-rank'); if (rank) rank.textContent = String(i + 1); });
    list.scrollTop = 0;
});

// 04-12-2026 (later): the Block MIS "School inspections" graph, Day / Week / Month (all three are on the page)
document.addEventListener('click', (e) => {
    const tab = e.target.closest('[data-graph] [data-graph-tab]');
    if (!tab) return;
    const card = tab.closest('[data-graph]');
    card.querySelectorAll('[data-graph-tab]').forEach((b) => { b.classList.toggle('active', b === tab); b.setAttribute('aria-pressed', String(b === tab)); });
    card.querySelectorAll('[data-graph-pane]').forEach((p) => { p.hidden = p.dataset.graphPane !== tab.dataset.graphTab; });
    const hint = card.querySelector('[data-graph-hint]');
    if (hint) hint.textContent = tab.dataset.hint;
});

// 04-12-2026 (later): the State Admin's period bar: the Year select opens that year (its options are the page addresses);
// 05-12-2026 (later): by AJAX inside the dashboard region (#dashMain), no page reload
document.addEventListener('change', (e) => {
    const select = e.target.closest('[data-period-year]');
    if (!select?.value) return;
    if (select.closest('[data-filter-region]')) loadPartial(select.value);
    else location.assign(select.value);
});

// 05-12-2026 (user request "Period filter ajax based without reload"): a month / Whole year / year arrow is marked at once
// while filter-partial.js reloads #dashMain (the new bar replaces it); on phones the chosen month is scrolled into view
document.addEventListener('click', (e) => {
    const a = e.target.closest('[data-period-bar] .dash-months a, [data-period-bar] .dash-year-arrow[href]');
    if (!a || e.button !== 0 || e.metaKey || e.ctrlKey || e.shiftKey || e.altKey) return;
    const bar = a.closest('[data-period-bar]');
    if (a.closest('.dash-months')) {
        bar.querySelectorAll('.dash-months a').forEach((x) => { x.classList.toggle('active', x === a); x.toggleAttribute('aria-current', x === a); });
    }
    bar.classList.add('is-busy');
});
const showActiveMonth = () => {
    const track = document.querySelector('[data-period-bar] .dash-months');
    const a = track?.querySelector('a.active');
    if (!a || track.scrollWidth <= track.clientWidth) return; // only when the track scrolls (phones, narrow screens); the page itself never moves
    track.scrollLeft = a.offsetLeft - (track.clientWidth - a.offsetWidth) / 2;
};
document.addEventListener('si:content', showActiveMonth);
if (document.readyState === 'loading') document.addEventListener('DOMContentLoaded', showActiveMonth); else showActiveMonth();
