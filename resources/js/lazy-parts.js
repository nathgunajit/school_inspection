// 16-12-2026 (round 54, user request "use lazy loading"): a section[data-lazy-part] (dashboard skeleton card) is fetched
// from its data-lazy-url (dashboard.part) once it comes within 400 px of the screen, and replaced by the card. The modules
// the card needs (table sort, area popups, CRCC day picker, date picker) load through lazyModules(). User-driven, so no
// X-Background header (the idle sign-out counts it as activity, like any page load). After filter-partial.js swaps a
// region (si:content) the new skeletons are watched too. A failed load shows "Try again".
import { lazyModules, enhanceDatesIn } from './lazy-modules';

if (!window.__siLazyParts) {
    window.__siLazyParts = true;

    async function load(box) {
        if (box.dataset.lazyState === 'loading' || !box.isConnected) return;
        box.dataset.lazyState = 'loading';
        box.querySelector('.lazy-fail')?.setAttribute('hidden', '');
        try {
            const res = await fetch(box.dataset.lazyUrl, { headers: { 'X-Requested-With': 'XMLHttpRequest', Accept: 'text/html' }, credentials: 'same-origin' });
            if (res.status === 401 || res.status === 419) { location.reload(); return; }
            if (!res.ok) throw new Error(String(res.status));
            const tpl = document.createElement('template');
            tpl.innerHTML = (await res.text()).trim();
            if (!box.isConnected) return; // the region was swapped meanwhile
            const nodes = [...tpl.content.children];
            if (!nodes.length) throw new Error('empty');
            box.replaceWith(...nodes);
            nodes.forEach((n) => { lazyModules(n); enhanceDatesIn(n); });
            document.dispatchEvent(new CustomEvent('si:lazy-part', { detail: { part: box.dataset.lazyPart } }));
        } catch {
            if (!box.isConnected) return;
            box.dataset.lazyState = 'failed';
            box.querySelector('.lazy-fail')?.removeAttribute('hidden');
        }
    }

    const io = 'IntersectionObserver' in window
        ? new IntersectionObserver((entries) => {
            entries.forEach((e) => {
                if (!e.isIntersecting) return;
                io.unobserve(e.target);
                load(e.target);
            });
        }, { rootMargin: '400px 0px' })
        : null;

    function watch(root = document) {
        root.querySelectorAll('[data-lazy-part]:not([data-lazy-state])').forEach((box) => {
            box.dataset.lazyState = 'waiting';
            if (io) io.observe(box); else load(box);
        });
    }

    document.addEventListener('click', (e) => {
        const btn = e.target.closest('[data-lazy-retry]');
        const box = btn?.closest('[data-lazy-part]');
        if (box) load(box);
    });
    document.addEventListener('si:content', () => watch());
    watch();
}
