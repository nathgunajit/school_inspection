// 09-12-2026: VSK Inspection Verification form (verifications/form):
//  - Not correct opens the row's "correct value / what is not correct" boxes; "Add remark" opens a remark on any item
//  - "All correct" marks every unchecked item of a section Correct (items already marked stay as they are)
//  - extra questions with data-show-if appear only for the right answer (a hidden one sends nothing)
//  - the progress ring, the bottom bar and the section tabs count the checked items (and the rated classes)
//  - 09-12-2026: classroom cards ([data-vf-class]) rated Satisfactory / Not satisfactory; the remark is required when Not satisfactory
//  - 09-12-2026 (user request "verify during the call"): [data-autosave] saves the draft quietly (20 s after the last
//    change, and when the page is hidden); "Finish call" saves, then marks the call completed with the overall remark
//  - 09-12-2026 (user request): items start as Not checked; "Add remark" shows once an item is Correct; the Result
//    section shows a live summary, what is missing and a suggested result; Submit opens a confirmation with the summary first
//  - 09-12-2026 (later, user request "tabs shown by default and working properly"): real tabs: one [data-vf-pane] at a
//    time, Previous / Next under each; a field the browser finds invalid (or a server error) opens its tab
import { Modal } from './bootstrap-lite';

const form = document.querySelector('[data-verify-form]');

if (form) {
    const rows = [...form.querySelectorAll('[data-vf-row]')];
    const ring = form.querySelector('[data-vf-ring]');
    const RING = 2 * Math.PI * 52;
    if (ring) ring.style.strokeDasharray = `${RING}`;

    // 09-12-2026: a classroom card (data-vf-class): Satisfactory / Not satisfactory; Not satisfactory needs the remark
    const syncClass = (row) => {
        const st = row.querySelector('.vf-seg input:checked')?.value || '';
        row.classList.toggle('is-correct', st === 'satisfactory');
        row.classList.toggle('is-incorrect', st === 'not_satisfactory');
        const remark = row.querySelector('[data-vf-class-remark]');
        if (remark) remark.required = st === 'not_satisfactory';
        if (st && row.classList.contains('is-error') && (st !== 'not_satisfactory' || remark?.value.trim())) row.classList.remove('is-error');
        return st !== '';
    };

    const syncRow = (row) => {
        if (row.hasAttribute('data-vf-class')) return syncClass(row);
        const st = row.querySelector('.vf-seg input:checked')?.value || '';
        row.classList.toggle('is-correct', st === 'correct');
        row.classList.toggle('is-incorrect', st === 'incorrect');
        row.classList.toggle('is-not_checked', st === 'not_checked');
        const fix = row.querySelector('[data-vf-fix]');
        const remark = fix?.querySelector('input[name$="[remark]"]');
        const value = fix?.querySelector('[data-vf-value]');
        const btn = row.querySelector('[data-vf-remark-btn]');
        const open = st === 'incorrect' || row.dataset.remarkOpen === '1' || (remark && remark.value.trim() !== '');
        if (fix) fix.hidden = !open;
        if (value) value.hidden = st !== 'incorrect';
        if (btn) btn.hidden = open || st !== 'correct';
        const lbl = row.querySelector('[data-vf-remark-label]');
        if (lbl) lbl.textContent = st === 'incorrect' ? 'What is not correct' : 'Remark';
        if (st && row.classList.contains('is-error') && (st !== 'incorrect' || remark?.value.trim())) row.classList.remove('is-error');
        return st === 'correct' || st === 'incorrect'; // reviewed (Not checked is the default)
    };

    const syncExtra = () => {
        form.querySelectorAll('[data-show-if]').forEach((box) => {
            const parent = form.querySelector(`input[name="extra[${box.dataset.showIf}]"]:checked`)?.value || '';
            const show = box.dataset.showValues.split(',').includes(parent);
            box.hidden = !show;
            box.querySelectorAll('input, select, textarea').forEach((el) => { el.disabled = !show; });
        });
    };

    const sync = () => {
        let n = 0;
        form.querySelectorAll('[data-vf-section]').forEach((sec) => {
            const secRows = [...sec.querySelectorAll('[data-vf-row]')];
            const done = secRows.filter(syncRow).length;
            const tab = document.querySelector(`[data-vf-tab="${sec.id}"]`);
            if (tab) {
                tab.querySelector('[data-vf-tab-count]').textContent = `${done}/${secRows.length}`;
                tab.classList.toggle('is-done', secRows.length > 0 && done === secRows.length);
            }
            n += done;
        });
        const pct = rows.length ? n / rows.length : 1;
        form.querySelectorAll('[data-vf-done]').forEach((el) => { el.textContent = String(n); });
        const bar = form.querySelector('[data-vf-bar]');
        if (bar) bar.style.width = `${Math.round(pct * 100)}%`;
        if (ring) ring.style.strokeDashoffset = `${RING * (1 - pct)}`;
        const tally = form.querySelector('[data-vf-class-tally]');
        if (tally) {
            const ok = form.querySelectorAll('[data-vf-class] input[value="satisfactory"]:checked').length;
            const bad = form.querySelectorAll('[data-vf-class] input[value="not_satisfactory"]:checked').length;
            tally.innerHTML = `<b class="is-ok">${ok} satisfactory</b><b class="is-bad">${bad} not satisfactory</b>`;
        }
        syncExtra();
    };

    form.addEventListener('change', sync);

    form.addEventListener('click', (e) => {
        const remarkBtn = e.target.closest('[data-vf-remark-btn]');
        if (remarkBtn) {
            const row = remarkBtn.closest('[data-vf-row]');
            row.dataset.remarkOpen = '1';
            syncRow(row);
            row.querySelector('input[name$="[remark]"]')?.focus();
            return;
        }
        const btn = e.target.closest('[data-vf-all-correct]');
        if (!btn) return;
        const box = form.querySelector(btn.dataset.vfAllCorrect);
        box?.querySelectorAll('[data-vf-row]').forEach((row) => {
            const cur = row.querySelector('.vf-seg input:checked')?.value;
            if (!row.hasAttribute('data-vf-class') && (!cur || cur === 'not_checked')) {
                const ok = row.querySelector('.vf-seg input[value="correct"]');
                if (ok) ok.checked = true;
            }
        });
        sync();
        dirty();
    });

    // ---- tabs: one section at a time ----
    // 10-12-2026 (round 10, user request "no Next option, simple direct form"): without the tab bar (questions only) every
    // section stays on the page and there is no Previous / Next
    const tabsNav = document.getElementById('vf-tabs');
    const panes = tabsNav ? [...form.querySelectorAll('[data-vf-pane]')] : [];
    const tabs = [...document.querySelectorAll('[data-vf-tab]')];
    const showTab = (id, scroll = true) => {
        const pane = panes.find((p) => p.id === id) || panes[0];
        if (!pane) return null;
        panes.forEach((p) => { p.hidden = p !== pane; });
        tabs.forEach((t) => {
            const on = t.dataset.vfTab === pane.id;
            t.classList.toggle('is-active', on);
            t.setAttribute('aria-selected', String(on));
            t.tabIndex = on ? 0 : -1;
            if (on) t.scrollIntoView({ block: 'nearest', inline: 'nearest' });
        });
        if (scroll && tabsNav) {
            const top = tabsNav.getBoundingClientRect().top + window.scrollY - 70;
            if (window.scrollY > top) window.scrollTo({ top, behavior: 'smooth' });
        }
        return pane;
    };
    // Previous / Next under each section
    panes.forEach((p, i) => {
        const nav = document.createElement('div');
        nav.className = 'vf-step-nav';
        const prev = panes[i - 1];
        const next = panes[i + 1];
        nav.innerHTML = `${prev ? `<button type="button" class="btn btn-light" data-vf-go="${prev.id}"><i class="bi bi-chevron-left"></i>Previous</button>` : '<span></span>'}`
            + `${next ? `<button type="button" class="btn btn-primary" data-vf-go="${next.id}">Next: ${String(next.dataset.vfPane).replace(/[&<>"]/g, '')}<i class="bi bi-chevron-right ms-1 me-0"></i></button>` : ''}`;
        p.appendChild(nav);
    });
    document.addEventListener('click', (e) => {
        const t = e.target.closest('[data-vf-tab], [data-vf-go]');
        if (!t || !(form.contains(t) || tabsNav?.contains(t))) return;
        e.preventDefault();
        const id = t.dataset.vfTab || t.dataset.vfGo;
        showTab(id);
        history.replaceState(null, '', `#${id}`);
    });
    tabsNav?.addEventListener('keydown', (e) => {
        if (!['ArrowLeft', 'ArrowRight'].includes(e.key)) return;
        const i = tabs.findIndex((t) => t.classList.contains('is-active'));
        const t = tabs[(i + (e.key === 'ArrowRight' ? 1 : tabs.length - 1)) % tabs.length];
        if (t) { e.preventDefault(); showTab(t.dataset.vfTab); t.focus(); }
    });
    // a field the browser refuses (required, too long…) cannot be shown in a hidden tab: open its tab first
    form.addEventListener('invalid', (e) => {
        const pane = e.target.closest('[data-vf-pane]');
        if (pane?.hidden) {
            showTab(pane.id, false);
            setTimeout(() => { e.target.scrollIntoView({ block: 'center' }); e.target.reportValidity?.(); }, 50);
        }
    }, true);

    // ---- result summary, what is missing, suggested result ----
    const RESULT_LABELS = { verified: 'Verified', verified_with_corrections: 'Verified with corrections', not_verified: 'Not verified' };
    const esc = (t) => String(t).replace(/[&<>"]/g, (c) => ({ '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;' }[c]));
    const summary = () => {
        const n = { correct: 0, incorrect: 0, not_checked: 0, class_ok: 0, class_bad: 0 };
        const todo = [];
        let unrated = 0;
        rows.forEach((row) => {
            const st = row.querySelector('.vf-seg input:checked')?.value || '';
            if (row.hasAttribute('data-vf-class')) {
                if (st === 'satisfactory') n.class_ok++; else if (st === 'not_satisfactory') n.class_bad++; else unrated++;
                if (st === 'not_satisfactory' && !row.querySelector('[data-vf-class-remark]')?.value.trim()) todo.push('Write the remark for a class rated Not satisfactory.');
            } else {
                n[st || 'not_checked'] = (n[st || 'not_checked'] || 0) + 1;
                if (st === 'incorrect' && !row.querySelector('input[name$="[remark]"]')?.value.trim()) todo.push(`Write what is not correct: ${row.querySelector('.vf-q')?.textContent.trim()}`);
            }
        });
        if (unrated) todo.push(`Rate ${unrated} class${unrated === 1 ? '' : 'es'}: Satisfactory or Not satisfactory.`);
        form.querySelectorAll('[data-vf-required]').forEach((q) => {
            if (q.hidden) return;
            const answered = [...q.querySelectorAll('input, textarea, select')].some((el) => ((el.type === 'radio' || el.type === 'checkbox') ? el.checked : el.value.trim() !== ''));
            if (!answered) todo.push(`Answer: ${q.dataset.vfRequired}`);
        });
        const result = form.querySelector('input[name="result"]:checked')?.value || '';
        if (!result) todo.push('Choose the result.');
        else if (result === 'verified' && n.incorrect) todo.push('Some items are Not correct: choose "Verified with corrections" or "Not verified".');
        if (result && result !== 'verified' && !form.querySelector('[data-vf-overall]')?.value.trim()) todo.push('Write the overall remark.');
        const suggest = n.incorrect || n.class_bad ? 'verified_with_corrections' : 'verified';
        return { n, todo, result, suggest };
    };

    const sumHtml = (n) => {
        const parts = [['correct', 'Correct', 'is-ok'], ['incorrect', 'Not correct', 'is-bad'], ['not_checked', 'Not checked', 'is-na']];
        if (form.querySelector('[data-vf-class]')) parts.push(['class_ok', 'Classes satisfactory', 'is-ok'], ['class_bad', 'Classes not satisfactory', 'is-bad']);
        return parts.map(([k, l, c]) => `<div class="vf-sum ${c}"><b>${n[k]}</b><span>${l}</span></div>`).join('');
    };

    const renderSummary = () => {
        const { n, todo, result, suggest } = summary();
        form.querySelectorAll('[data-sum]').forEach((el) => { el.textContent = String(n[el.dataset.sum] ?? 0); });
        const list = form.querySelector('[data-vf-todo]');
        if (list) {
            list.hidden = todo.length === 0;
            list.innerHTML = todo.slice(0, 8).map((t) => `<li><i class="bi bi-exclamation-circle"></i>${esc(t)}</li>`).join('');
        }
        const sug = form.querySelector('[data-vf-suggest]');
        if (sug) {
            sug.hidden = result === suggest || rows.length === 0; // 10-12-2026: questions only, nothing to suggest from
            sug.dataset.value = suggest;
            sug.querySelector('[data-vf-suggest-label]').textContent = RESULT_LABELS[suggest];
        }
        form.querySelectorAll('.vf-result-card').forEach((c) => c.classList.toggle('is-suggested', rows.length > 0 && c.htmlFor === `vr-${suggest}`));
        return { n, todo, result };
    };

    form.addEventListener('click', (e) => {
        const use = e.target.closest('[data-vf-suggest-use]');
        if (!use) return;
        const v = use.closest('[data-vf-suggest]').dataset.value;
        const radio = form.querySelector(`input[name="result"][value="${v}"]`);
        if (radio) { radio.checked = true; radio.dispatchEvent(new Event('change', { bubbles: true })); }
    });
    form.addEventListener('change', renderSummary);
    form.addEventListener('input', renderSummary);
    renderSummary();

    // 10-12-2026 (round 10, user request "view before submit"): every answer by group, as the CRCC would read it
    const previewHtml = () => form.querySelectorAll('[data-vf-group]').length === 0 ? '' : [...form.querySelectorAll('[data-vf-group]')].map((g) => {
        const rowsHtml = [...g.querySelectorAll('[data-vf-extra]')].filter((q) => !q.hidden).map((q) => {
            const label = (q.querySelector('.vf-q')?.childNodes[0]?.textContent || '').trim();
            const picked = [...q.querySelectorAll('input:checked')].map((i) => form.querySelector(`label[for="${i.id}"]`)?.textContent.trim() || i.value);
            const typed = [...q.querySelectorAll('textarea, input[type="text"], input[type="date"]')].map((i) => i.value.trim()).filter(Boolean);
            const ans = picked.concat(typed).join(', ');
            const miss = !ans && q.hasAttribute('data-vf-required');
            // 11-12-2026 (round 13): a single radio answer keeps its colour (Yes green, No red, Partly amber, N/A grey)
            const one = q.querySelectorAll('input[type="radio"]:checked');
            const tone = one.length === 1 ? (form.querySelector(`label[for="${one[0].id}"]`)?.className.match(/\bt-(ok|bad|warn|na)\b/)?.[0] || '') : '';
            return `<div class="vf-pv-row ${miss ? 'is-miss' : ''} ${q.classList.contains('is-key') ? 'is-key' : ''}"><span>${esc(label)}</span><b class="${tone}">${ans ? esc(ans) : (miss ? 'Not answered' : '—')}</b></div>`;
        }).join('');
        return rowsHtml ? `<div class="vf-pv-group"><h6>${esc(g.dataset.vfGroup)}</h6>${rowsHtml}</div>` : '';
    }).join('') + (() => {
        const remark = form.querySelector('[data-vf-overall]')?.value.trim();
        return remark ? `<div class="vf-pv-group"><h6>Overall remark</h6><div class="vf-pv-note">${esc(remark)}</div></div>` : '';
    })();

    // ---- Submit: confirm with the summary first ----
    const modalEl = document.getElementById('vf-confirm');
    const submitBtn = form.querySelector('[data-vf-submit]');
    let confirmed = false;
    form.addEventListener('submit', (e) => {
        if (!modalEl || confirmed || e.submitter !== submitBtn) return;
        e.preventDefault();
        e.stopImmediatePropagation(); // no page loader, autosave keeps running
        const { n, todo, result } = renderSummary();
        modalEl.querySelector('[data-vf-confirm-result]').innerHTML = result
            ? `Result: <b>${esc(RESULT_LABELS[result])}</b>` : '<span class="text-danger">No result chosen yet.</span>';
        modalEl.querySelector('[data-vf-confirm-sum]').innerHTML = sumHtml(n);
        const tl = modalEl.querySelector('[data-vf-confirm-todo]');
        tl.hidden = todo.length === 0;
        tl.innerHTML = todo.slice(0, 8).map((t) => `<li><i class="bi bi-exclamation-circle"></i>${esc(t)}</li>`).join('');
        const pv = modalEl.querySelector('[data-vf-confirm-answers]');
        if (pv) pv.innerHTML = previewHtml();
        const go = modalEl.querySelector('[data-vf-confirm-go]');
        go.innerHTML = todo.length ? '<i class="bi bi-send-check"></i>Submit anyway (the draft is saved)' : '<i class="bi bi-send-check"></i>Submit now';
        Modal.getOrCreateInstance(modalEl).show();
    }, true);
    modalEl?.querySelector('[data-vf-confirm-go]')?.addEventListener('click', () => {
        confirmed = true;
        Modal.getOrCreateInstance(modalEl).hide();
        form.requestSubmit ? form.requestSubmit(submitBtn) : submitBtn.click();
    });

    // ---- autosave (call mode) ----
    const status = form.querySelector('[data-vf-autosave]');
    let timer = null;
    let saving = null;
    let changed = false;

    const save = (keepalive = false) => {
        if (!form.hasAttribute('data-autosave')) return Promise.resolve();
        const body = new FormData(form);
        body.set('action', 'save');
        changed = false;
        if (status) status.innerHTML = '<i class="bi bi-arrow-repeat"></i>Saving…';
        saving = fetch(form.action, {
            method: 'POST', body, keepalive, credentials: 'same-origin',
            headers: { Accept: 'application/json', 'X-Requested-With': 'XMLHttpRequest' },
        }).then((r) => (r.ok ? r.json() : Promise.reject(r)))
            .then((d) => { if (status) status.innerHTML = `<i class="bi bi-cloud-check"></i>Saved ${d.saved_at}`; })
            .catch(() => { changed = true; if (status) status.innerHTML = '<i class="bi bi-cloud-slash"></i>Not saved yet: press Save draft'; })
            .finally(() => { saving = null; });
        return saving;
    };

    function dirty() {
        if (!form.hasAttribute('data-autosave')) return;
        changed = true;
        if (status) status.innerHTML = '<i class="bi bi-pencil"></i>Changed';
        clearTimeout(timer);
        timer = setTimeout(() => save(), 20000);
    }

    form.addEventListener('change', dirty);
    form.addEventListener('input', (e) => { if (e.target.matches('input[type="text"], input:not([type]), textarea, input[type="number"]')) dirty(); });
    document.addEventListener('visibilitychange', () => { if (document.visibilityState === 'hidden' && changed) save(true); });
    form.addEventListener('submit', () => { clearTimeout(timer); changed = false; });

    // "Finish call": save the draft, then complete the call with the overall remark as its outcome
    const finish = document.querySelector('[data-vf-finish]');
    finish?.addEventListener('submit', (e) => {
        if (finish.dataset.ready === '1') return;
        e.preventDefault();
        const remark = form.querySelector('[data-vf-overall]')?.value.trim();
        finish.querySelector('input[name="outcome"]').value = remark || 'Inspection verified with the CRCC on the call.';
        clearTimeout(timer);
        Promise.resolve(saving).then(() => save()).finally(() => {
            finish.dataset.ready = '1';
            finish.requestSubmit ? finish.requestSubmit() : finish.submit();
        });
    });

    // ---- 09-12-2026 (user request "video frame within the page: the form one side, the call the other") ----
    // [data-vf-embed]: the call in an iframe next to the form (lg and up since 10-12-2026). Save draft then saves quietly (no page reload,
    // which would drop the call); Swap side / Pop out (a window, vsk-calls.js [data-call-side]) / Hide / Show.
    const split = document.querySelector('[data-vf-split]');
    // 11-12-2026 (round 13, user request "one side the video frame within the website, the other side the questions"): the
    // split is always there (an idle video panel without a call); the video side starts on the left, Swap side moves it
    if (split) {
        const SIDE_KEY = 'vf-call-side';
        let side = 'left';
        try { side = localStorage.getItem(SIDE_KEY) === 'right' ? 'right' : 'left'; } catch { /* private mode */ }
        const place = () => split.classList.toggle('is-call-left', side === 'left');
        place();
        split.querySelector('[data-vf-swap]')?.addEventListener('click', () => {
            side = side === 'left' ? 'right' : 'left';
            try { localStorage.setItem(SIDE_KEY, side); } catch { /* private mode */ }
            place();
        });
    }
    if (split && form.hasAttribute('data-vf-embed')) {
        const frame = split.querySelector('.vf-call-frame');
        const panel = split.querySelector('[data-vf-call-panel]');
        const showBtn = split.querySelector('[data-vf-show]');
        const wide = window.matchMedia('(min-width: 992px)');
        const embedded = () => wide.matches && !!frame.getAttribute('src') && !panel.hidden;
        const load = () => { if (wide.matches && !frame.getAttribute('src') && !split.classList.contains('is-popped')) frame.src = frame.dataset.src; };
        load();
        wide.addEventListener?.('change', load);
        const setHidden = (h) => {
            panel.hidden = h;
            showBtn.hidden = !h;
            split.classList.toggle('is-call-hidden', h);
        };
        split.querySelector('[data-vf-hide]')?.addEventListener('click', () => setHidden(true));
        showBtn?.addEventListener('click', () => setHidden(false));
        document.querySelector('[data-vf-rejoin]')?.addEventListener('click', () => {
            split.classList.remove('is-popped');
            setHidden(false);
            frame.src = frame.dataset.src;
        });
        // Pop out: the window opens (vsk-calls.js); the panel stops its copy of the call
        document.addEventListener('click', (e) => {
            if (!e.target.closest('[data-vf-popout]')) return;
            frame.removeAttribute('src');
            split.classList.add('is-popped');
            setHidden(true);
        });
        // Save draft: quietly, the call keeps running
        form.addEventListener('submit', (e) => {
            if (e.submitter?.value !== 'save' || !embedded()) return;
            e.preventDefault();
            e.stopImmediatePropagation();
            clearTimeout(timer);
            Promise.resolve(saving).then(() => save());
        }, true);
    }

    // start on the tab of the first error (after a refused submit), else the one in the address, else the first
    const firstError = form.querySelector('.vf-item.is-error, .vf-question.is-error, .is-invalid, [data-vf-err], .alert-danger');
    const hashPane = panes.find((p) => `#${p.id}` === location.hash);
    showTab(firstError?.closest('[data-vf-pane]')?.id || hashPane?.id || panes[0]?.id, false);
    firstError?.scrollIntoView({ block: 'center' });
    sync();
}

