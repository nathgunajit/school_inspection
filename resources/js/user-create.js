// 09-12-2026: Admin → Add user. The chosen user type shows only the areas it needs (District / Block / Cluster for
// officers, a list of districts for VSK) and makes them required; required-star.js follows the `required` changes.
// After a validation error the chosen state / district / block / cluster are restored (window.siCascade, app.js).
document.addEventListener('DOMContentLoaded', () => {
    const form = document.querySelector('[data-user-create]');
    if (!form) return;

    const officer = form.querySelector('[data-uc-officer]');
    const vskBox = form.querySelector('[data-uc-vsk]');
    const state = form.querySelector('#state_id');
    const desig = form.querySelector('#uc-desig');
    const desigOpt = form.querySelector('[data-uc-desig-opt]');
    const locs = ['district', 'block', 'cluster'].map((k) => [k, form.querySelector(`[data-loc="${k}"]`)]);

    function applyLevel() {
        const r = form.querySelector('input[name="level"]:checked');
        const isVsk = r?.dataset.vsk === '1';
        officer.classList.toggle('d-none', !r || isVsk);
        vskBox.classList.toggle('d-none', !isVsk);
        state.required = !!r && !isVsk;
        for (const [k, wrap] of locs) {
            const need = !!r && !isVsk && r.dataset[`needs${k[0].toUpperCase()}${k.slice(1)}`] === '1';
            wrap.classList.toggle('d-none', !need);
            wrap.querySelector('select').required = need;
        }
        desig.required = !isVsk;
        desigOpt?.classList.toggle('d-none', !isVsk);
    }
    form.querySelectorAll('input[name="level"]').forEach((r) => r.addEventListener('change', applyLevel));
    applyLevel();

    // a VSK user needs at least one district
    form.addEventListener('submit', (e) => {
        const r = form.querySelector('input[name="level"]:checked');
        if (r?.dataset.vsk === '1' && !form.querySelector('input[name="district_ids[]"]:checked')) {
            e.preventDefault();
            vskBox.scrollIntoView({ behavior: 'smooth', block: 'center' });
            alert('Tick at least one district for the VSK user.');
        }
    });

    // restore the chain after a validation error (or load the districts of the only state)
    (async () => {
        const chain = ['#state_id', '#district_id', '#block_id', '#cluster_id'].map((s) => form.querySelector(s));
        for (let i = 0; i < chain.length - 1; i++) {
            const parent = chain[i];
            const child = chain[i + 1];
            if (!parent.value || !window.siCascade) break;
            await window.siCascade(parent);
            if (child.dataset.old) child.value = child.dataset.old;
            else break;
        }
    })();
});
