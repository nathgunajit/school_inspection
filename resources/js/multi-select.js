// 15-12-2026 (round 39): report multi-selects (<x-multi-select>): the button text follows the ticks, Clear unticks all.
// Delegated, so selects swapped in by filter-partial.js keep working. Nothing is submitted here: the form's Apply does.
const refresh = (box) => {
    const ticked = [...box.querySelectorAll('input[type="checkbox"]:checked')];
    const text = box.querySelector('.msel-text');
    if (!text) return;
    text.textContent = ticked.length === 0 ? box.dataset.all
        : ticked.length === 1 ? ticked[0].dataset.label : `${ticked.length} ${box.dataset.many}`;
};

document.addEventListener('change', (e) => {
    const box = e.target.closest?.('[data-msel]');
    if (box) refresh(box);
});

document.addEventListener('click', (e) => {
    const clear = e.target.closest?.('.msel-clear');
    if (!clear) return;
    const box = clear.closest('[data-msel]');
    box.querySelectorAll('input[type="checkbox"]').forEach((c) => { c.checked = false; });
    refresh(box);
});
