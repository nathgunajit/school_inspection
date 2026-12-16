// 15-12-2026 (round 49, user request "click cluster, block and district: display the list and the inspection and video
// call report"): a[data-area-open] (dashboard area names, the Districts / Blocks / Clusters totals, the links inside the
// popup) loads its HTML (DashboardAreaController) into #dashAreaModal instead of leaving the page; Back returns to the
// popup before. form[data-area-form] (the search in a list) loads the same way. Delegated, so it keeps working after
// filter-partial.js swaps the dashboard region. The popup's tables sort through table-sort.js.
import { Modal } from './bootstrap-lite';
import './table-sort';

if (!window.__siAreaModal) {
    window.__siAreaModal = true;
    const stack = [];
    let current = null;
    let seq = 0;

    const els = () => {
        const modal = document.getElementById('dashAreaModal');
        return modal && {
            modal,
            body: modal.querySelector('[data-area-modal-body]'),
            title: modal.querySelector('[data-area-modal-title]'),
            back: modal.querySelector('[data-area-back]'),
        };
    };

    async function load(url, mode) {
        const m = els();
        if (!m) { location.href = url; return; }
        if (mode === 'open') { stack.length = 0; current = null; }
        if (mode !== 'back' && mode !== 'replace' && current) stack.push(current);
        current = url;
        m.back.hidden = stack.length === 0;
        m.body.innerHTML = '<div class="dam-loading"><span class="spinner-border spinner-border-sm"></span>Loading…</div>';
        Modal.getOrCreateInstance(m.modal).show();
        const mine = ++seq;
        try {
            const res = await fetch(url, { headers: { 'X-Requested-With': 'XMLHttpRequest', Accept: 'text/html' }, credentials: 'same-origin' });
            if (mine !== seq) return; // a newer click won
            if (res.status === 401 || res.status === 419) { location.reload(); return; }
            if (!res.ok) throw new Error(String(res.status));
            m.body.innerHTML = await res.text();
            const root = m.body.querySelector('[data-area-title]');
            m.title.textContent = root?.dataset.areaTitle || 'Area';
            m.body.scrollTop = 0;
        } catch {
            if (mine !== seq) return;
            m.body.innerHTML = '<div class="dash-empty"><i class="bi bi-exclamation-triangle"></i>Could not load. Try again.</div>';
        }
    }

    document.addEventListener('click', (e) => {
        if (e.button !== 0 || e.metaKey || e.ctrlKey || e.shiftKey || e.altKey) return;
        const back = e.target.closest('[data-area-back]');
        if (back) {
            e.preventDefault();
            if (stack.length) load(stack.pop(), 'back');
            return;
        }
        const a = e.target.closest('a[data-area-open]');
        if (!a) return;
        e.preventDefault();
        const inModal = !!a.closest('#dashAreaModal');
        load(a.href, !inModal ? 'open' : (a.hasAttribute('data-area-replace') ? 'replace' : 'push'));
    });

    document.addEventListener('submit', (e) => {
        const form = e.target.closest?.('form[data-area-form]');
        if (!form) return;
        e.preventDefault();
        const url = new URL(form.action, location.href);
        new FormData(form).forEach((v, k) => { if (String(v).trim() !== '') url.searchParams.set(k, String(v)); });
        load(url.toString(), 'replace');
    });
}
