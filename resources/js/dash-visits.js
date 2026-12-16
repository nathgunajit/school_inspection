// 16-12-2026 (round 53, user request "Number of schools visited by CRCCs per day: Ajax without refresh / URL"): the
// dashboard card section[data-dash-visits] changes its day in place. The form[data-visits-form] (picker + Apply) and the
// a[data-visits-day] links (previous / next day, Today) fetch only the card (dashboard.visits, its data-visits-url) and
// swap it; the page is not reloaded and the address bar does not change. The period tabs (a[data-keep-day]) take the
// new day, so a later period change keeps it. Delegated, so it keeps working after filter-partial.js swaps #dashMain.
// Without JS the form and links open the dashboard with ?day= as before.
import { enhanceDatesIn } from './lazy-modules';

if (!window.__siDashVisits) {
    window.__siDashVisits = true;
    let seq = 0;

    async function load(card, day, focusSel) {
        const url = new URL(card.dataset.visitsUrl, location.href);
        url.searchParams.set('day', day);
        const mine = ++seq;
        card.classList.add('is-loading');
        card.setAttribute('aria-busy', 'true');
        try {
            const res = await fetch(url, { headers: { 'X-Requested-With': 'XMLHttpRequest', Accept: 'text/html' }, credentials: 'same-origin' });
            if (mine !== seq) return; // a newer pick won
            if (res.status === 401 || res.status === 419) { location.reload(); return; }
            if (!res.ok) throw new Error(String(res.status));
            const tpl = document.createElement('template');
            tpl.innerHTML = (await res.text()).trim();
            const fresh = tpl.content.querySelector('[data-dash-visits]');
            if (!fresh) throw new Error('no card');
            card.replaceWith(fresh);
            enhanceDatesIn(fresh);
            keepDay(fresh.querySelector('#visitsDay')?.value || day);
            const f = focusSel && fresh.querySelector(focusSel);
            (f || fresh.querySelector('#visitsDay'))?.focus({ preventScroll: true });
        } catch {
            if (mine !== seq) return;
            card.classList.remove('is-loading');
            card.removeAttribute('aria-busy');
            window.toast?.('Could not load that day. Try again.', 'danger');
        }
    }

    // the period tabs keep the card's day (today = no ?day=)
    function keepDay(day) {
        const today = document.querySelector('#visitsDay')?.max;
        document.querySelectorAll('a[data-keep-day]').forEach((a) => {
            const u = new URL(a.href, location.href);
            if (!day || day === today) u.searchParams.delete('day'); else u.searchParams.set('day', day);
            a.href = u.toString();
        });
    }

    document.addEventListener('submit', (e) => {
        const form = e.target.closest?.('form[data-visits-form]');
        const card = form?.closest('[data-dash-visits]');
        if (!card) return;
        e.preventDefault();
        e.stopImmediatePropagation();
        const day = form.querySelector('[name="day"]')?.value;
        if (day) load(card, day, '.dash-visits-apply');
    }, true);

    document.addEventListener('click', (e) => {
        if (e.button !== 0 || e.metaKey || e.ctrlKey || e.shiftKey || e.altKey) return;
        const a = e.target.closest('a[data-visits-day]');
        const card = a?.closest('[data-dash-visits]');
        if (!card) return;
        e.preventDefault();
        e.stopImmediatePropagation();
        const step = a.getAttribute('aria-label') ? `a[aria-label="${a.getAttribute('aria-label')}"]` : null;
        load(card, a.dataset.visitsDay, step);
    }, true);
}
