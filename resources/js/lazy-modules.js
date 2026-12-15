// 15-12-2026 (round 40, faster loading): page-specific modules are no longer in the main app.js bundle.
// Each one is fetched only when the page has its marker, so most pages download about 60 KB less JS
// (flatpickr and its CSS alone are ~65 KB). A module set up this way must work when it runs after
// DOMContentLoaded (they all check document.readyState or query the DOM at once).
const MODULES = [
    // date boxes (flatpickr); filter-partial.js loads it too when a swapped region brings a date box
    ['input[type="date"]', () => import('./date-picker')],
    ['[data-vf-split]', () => import('./call-frame')], // the call inside the page (Verify form, Call room)
    ['#holiday-day', () => import('./holiday-day')], // Holiday Calendar / dashboard calendar day popup
    ['[data-rating-settings]', () => import('./rating-settings')],
    ['[data-imports]', () => import('./imports')], // Excel master uploads
    ['[data-loc-gate]', () => import('./location-gate')], // CRCC sign-in location page
];

export function lazyModules(root = document) {
    for (const [selector, load] of MODULES) {
        if (root.querySelector(selector)) load();
    }
}

/** The date picker's enhanceDates(), loaded on demand (filter-partial.js after a region swap). */
export async function enhanceDatesIn(root) {
    if (!root.querySelector('input[type="date"]')) return;
    const { enhanceDates } = await import('./date-picker');
    enhanceDates(root);
}
