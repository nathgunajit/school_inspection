// 10-12-2026: the state pill of a settings switch (<x-setting-switch>) follows the switch at once:
// On / Off, Enabled / Disabled or Shown / Hidden. One delegated handler, set up once.
document.addEventListener('change', (e) => {
    const input = e.target.closest?.('[data-set-switch]');
    if (!input) return;
    const pill = input.closest('.set-row')?.querySelector('.set-state');
    if (!pill) return;
    pill.textContent = input.checked ? pill.dataset.on : pill.dataset.off;
    pill.classList.toggle('is-on', input.checked);
    pill.classList.toggle('is-off', !input.checked);
});
