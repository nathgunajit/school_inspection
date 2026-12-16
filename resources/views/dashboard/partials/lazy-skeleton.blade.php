{{--
    16-12-2026 (round 54, user request "use lazy loading"): the place of a dashboard card that loads when it scrolls
    near (lazy-parts.js swaps it for dashboard.part). A fixed height, so the page does not jump. Without JS: a link to
    the whole dashboard (?full=1).
    In: $part, $title, $icon, $url (dashboard.part), $full (the dashboard with everything), $h (height class).
--}}
<section class="card chart-card lazy-part {{ $h ?? '' }}" data-lazy-part="{{ $part }}" data-lazy-url="{{ $url }}" aria-busy="true" aria-label="{{ $title }}: loading">
    <header class="chart-head">
        <span class="chart-head-icon"><i class="bi {{ $icon }}"></i></span>
        <div class="min-w-0 flex-grow-1"><h3 class="chart-title">{{ $title }}</h3><p class="chart-sub lazy-line"></p></div>
    </header>
    <div class="lazy-body" aria-hidden="true"><span></span><span></span><span></span></div>
    <p class="lazy-fail" hidden><i class="bi bi-exclamation-triangle"></i>Could not load. <button type="button" class="btn btn-link btn-sm p-0" data-lazy-retry>Try again</button></p>
    <noscript><a href="{{ $full }}">Show this card</a></noscript>
</section>
