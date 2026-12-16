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
    ['[data-sort-table]', () => import('./table-sort')], // dashboard area table (round 48)
    ['[data-area-open]', () => import('./area-modal')], // dashboard area popups (round 49)
    ['[data-visits-form]', () => import('./dash-visits')], // dashboard CRCC visits day, loaded in place (round 53)
    ['[data-lazy-part]', () => import('./lazy-parts')], // dashboard cards loaded on scroll (round 54)
    // 16-12-2026 (round 54): were in app.js for every user; now only where used
    // video calls: the live poll (body[data-vsk-calls-url], users with video_calls) and the call / schedule controls
    ['body[data-vsk-calls-url], [data-vsk-schedule], form.vsk-schedule, form[data-vsk-book], [data-call-now], [data-calls-live], [data-vsk-resched], [data-vsk-insp-pop], [data-ts-filter], [data-ts-jump], [data-call-side], [data-vsk-agenda-pick], .modal[data-vsk-reopen], [data-call-at]', () => import('./vsk-calls')],
    ['meta[name="share-position"]', () => import('./position-share')], // a CRCC's position (Cluster officers only)
    ['[data-location-prompt]', () => import('./location-prompt')], // the "Allow your location" card after sign-in
    ['input[data-school-suggest]', () => import('./school-suggest')], // school name / UDISE suggestions
    ['[data-msel]', () => import('./multi-select')], // report multi-selects (round 39)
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
