// 23-11-2026: filtered lists and reports load inside their results section, not the whole page.
//
//  <form method="GET" data-filter data-loader-text="Calculating coverage…" id="…" data-filter-region>
//  <div id="…" data-filter-region data-filter-results> … </div>
//
// A filter submit (or a same-page link inside a region: pagination, sort, drill-down) fetches the page,
// swaps every [data-filter-region][id] with the one in the response and shows a spinner over the
// [data-filter-results] boxes only. The URL is updated, Back / Forward work. Anything unexpected
// (error, redirect such as an expired session, a missing region) falls back to a normal page load.
import { enhanceDatesIn, lazyModules } from './lazy-modules'; // 15-12-2026 (round 40): the date picker loads on demand
import { setBusy, clearBusy } from './button-busy';

const regions = () => [...document.querySelectorAll('[data-filter-region][id]')];
let current = null;

function showLoading(text) {
    document.querySelectorAll('[data-filter-results]').forEach((box) => {
        box.classList.add('is-section-loading');
        box.setAttribute('aria-busy', 'true');
        if (!box.querySelector(':scope > .section-loader')) {
            const l = document.createElement('div');
            l.className = 'section-loader';
            l.innerHTML = '<div class="sl-box" role="status"><span class="sl-spin" aria-hidden="true"></span><span class="sl-text"></span></div>';
            l.querySelector('.sl-text').textContent = text || 'Loading…';
            box.appendChild(l);
        }
    });
}

function hideLoading() {
    document.querySelectorAll('[data-filter-results]').forEach((box) => {
        box.classList.remove('is-section-loading');
        box.removeAttribute('aria-busy');
        box.querySelector(':scope > .section-loader')?.remove();
    });
}

async function load(url, { push = true, text } = {}) {
    current?.abort();
    const ctl = new AbortController();
    current = ctl;
    showLoading(text);
    try {
        const res = await fetch(url, { headers: { 'X-Filter-Partial': '1', Accept: 'text/html' }, cache: 'no-store', credentials: 'same-origin', signal: ctl.signal });
        const finalUrl = new URL(res.url);
        if (!res.ok || res.redirected && finalUrl.pathname !== new URL(url, location.href).pathname) throw new Error('fallback');
        const doc = new DOMParser().parseFromString(await res.text(), 'text/html');
        const mine = regions();
        // 14-12-2026 (round 21, user request "filter page reloads the URL: find and fix"): a region that only shows for some
        // filters (an @if section such as the Call Report's By VSK) used to force a full page load; now it is emptied and
        // hidden, and only a response with none of the page's regions falls back
        if (!mine.length || !mine.some((r) => doc.getElementById(r.id))) throw new Error('fallback');
        mine.filter((r) => !doc.getElementById(r.id)).forEach((r) => {
            const empty = r.cloneNode(false);
            empty.hidden = true;
            doc.body.appendChild(empty);
        });
        // 09-12-2026: typing in a live search box: keep the focus, the caret and what was typed meanwhile
        const active = document.activeElement?.matches?.('input[data-live-search][id]') ? document.activeElement : null;
        const typed = active ? { id: active.id, value: active.value, pos: active.selectionStart } : null;
        mine.forEach((r) => {
            const fresh = document.importNode(doc.getElementById(r.id), true);
            r.replaceWith(fresh);
        });
        // a region the new page has and this one lacks (the placeholder was left out of an earlier page): full load
        if ([...doc.querySelectorAll('[data-filter-region][id]')].some((r) => !r.hidden && !document.getElementById(r.id))) {
            location.href = res.url;
            return;
        }
        if (typed) {
            const box = document.getElementById(typed.id);
            if (box) {
                box.value = typed.value;
                box.focus({ preventScroll: true });
                try { box.setSelectionRange(typed.pos, typed.pos); } catch { /* type=search in old browsers */ }
            }
        }
        if (doc.title) document.title = doc.title;
        if (push) history.pushState({ siFilter: true }, '', res.url);
        regions().forEach((r) => init(r));
        document.dispatchEvent(new CustomEvent('si:content', { detail: { url: res.url } }));
    } catch (e) {
        if (e.name === 'AbortError') return;
        location.href = url;
    } finally {
        if (current === ctl) {
            current = null;
            hideLoading();
            document.querySelectorAll('form[data-filter] [data-si-busy]').forEach(clearBusy);
        }
    }
}

function init(root) {
    enhanceDatesIn(root);
    lazyModules(root); // 16-12-2026 (round 54): a swapped region may bring a lazy part or another page module
    root.querySelectorAll('[data-bs-toggle="tooltip"]').forEach((el) => window.bootstrap?.Tooltip.getOrCreateInstance(el));
}

// 05-12-2026: for a control that is not a link or a submit (the dashboard's Year select): load a same-page URL into the
// regions; a normal page load when the page has no filter regions
export function loadPartial(url) {
    if (!document.querySelector('form[data-filter]') || !regions().length) {
        location.assign(url);
        return;
    }
    load(new URL(url, location.href).toString(), { text: document.querySelector('form[data-filter]')?.dataset.loaderText });
}

const sameList = (a) =>a.origin === location.origin && a.pathname === location.pathname;

// 10-12-2026 (round 8, user request "Desk Today's Schools tabs by Ajax without refreshing the page"): a page without a
// filter form opts in with [data-filter-links] (tabs and pagers inside its regions load in place)
if (document.querySelector('form[data-filter], [data-filter-links]')) {
    history.replaceState({ siFilter: true }, '', location.href);

    document.addEventListener('submit', (e) => {
        const f = e.target.closest('form[data-filter]');
        if (!f || (f.method || 'get').toLowerCase() !== 'get' || e.defaultPrevented) return;
        e.preventDefault();
        const url = new URL(f.action || location.href, location.href);
        url.search = new URLSearchParams(new FormData(f)).toString();
        const btn = e.submitter || f.querySelector('.btn-filter');
        if (btn && !btn.matches('[data-no-busy]')) setBusy(btn);
        load(url.toString(), { text: f.dataset.loaderText });
    });

    // 09-12-2026 (user request "search Ajax based, without refreshing the page"): <input data-live-search> searches as you
    // type (after a short pause, 2+ characters or empty), through the same partial load as Apply
    let typing = null;
    document.addEventListener('input', (e) => {
        const box = e.target.closest?.('form[data-filter] input[data-live-search]');
        if (!box) return;
        clearTimeout(typing);
        const v = box.value.trim();
        if (v.length === 1) return;
        typing = setTimeout(() => {
            const url = new URL(box.form.action || location.href, location.href);
            const params = new URLSearchParams(new FormData(box.form));
            params.delete('page');
            url.search = params.toString();
            load(url.toString(), { text: box.form.dataset.loaderText });
        }, 450);
    });

    document.addEventListener('click', (e) => {
        const a = e.target.closest('[data-filter-region] a[href]');
        if (!a || e.defaultPrevented || e.button !== 0 || e.metaKey || e.ctrlKey || e.shiftKey || e.altKey) return;
        if (a.target || a.hasAttribute('download') || a.closest('[data-no-loader], [data-no-partial]') || a.hasAttribute('data-bs-toggle')) return;
        const href = a.getAttribute('href') || '';
        if (href.startsWith('#') || href.startsWith('javascript:') || !sameList(a)) return;
        e.preventDefault();
        load(a.href, { text: document.querySelector('form[data-filter]')?.dataset.loaderText });
    });

    window.addEventListener('popstate', (e) => {
        if (e.state?.siFilter) load(location.href, { push: false });
    });
}
