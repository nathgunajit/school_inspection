// 09-12-2026: VSK Inspection Verification form (verifications/form):
//  - Not correct opens the row's "correct value / what is not correct" boxes; Correct / Not checked close them
//  - "All correct" marks every unchecked item of a section Correct (items already marked stay as they are)
//  - extra questions with data-show-if appear only for the right answer (a hidden one sends nothing)
//  - the bottom bar counts the checked items
const form = document.querySelector('[data-verify-form]');

if (form) {
    const rows = [...form.querySelectorAll('[data-vf-row]')];
    const done = form.querySelector('[data-vf-done]');
    const bar = form.querySelector('[data-vf-bar]');

    const syncRow = (row) => {
        const st = row.querySelector('input[type="radio"]:checked')?.value || '';
        row.classList.toggle('is-correct', st === 'correct');
        row.classList.toggle('is-incorrect', st === 'incorrect');
        row.classList.toggle('is-not_checked', st === 'not_checked');
        const fix = row.querySelector('[data-vf-fix]');
        if (fix) fix.hidden = st !== 'incorrect';
        return st !== '';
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
        const n = rows.filter(syncRow).length;
        if (done) done.textContent = String(n);
        if (bar) bar.style.width = `${rows.length ? Math.round((n * 100) / rows.length) : 100}%`;
        syncExtra();
    };

    form.addEventListener('change', sync);

    form.addEventListener('click', (e) => {
        const btn = e.target.closest('[data-vf-all-correct]');
        if (!btn) return;
        const box = form.querySelector(btn.dataset.vfAllCorrect);
        box?.querySelectorAll('[data-vf-row]').forEach((row) => {
            if (!row.querySelector('input[type="radio"]:checked')) {
                const ok = row.querySelector('input[value="correct"]');
                if (ok) ok.checked = true;
            }
        });
        sync();
    });

    // the row of the first error into view
    form.querySelector('.border-danger, .is-invalid')?.scrollIntoView({ block: 'center' });
    sync();
}
