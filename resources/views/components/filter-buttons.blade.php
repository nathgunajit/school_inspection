{{-- 23-11-2026: the Apply / Reset pair of every filter bar, one fixed size everywhere (.btn-filter, app.scss).
     14-12-2026 (round 24): apply = false hid the button for bars whose fields applied themselves. Since round 42 (15-12-2026,
     user request "All filter should after apply button click") every filter bar shows Apply and nothing applies on change. --}}
@props(['reset' => null, 'label' => 'Apply', 'icon' => 'bi-funnel', 'resetLabel' => 'Reset', 'apply' => true])
<div {{ $attributes->merge(['class' => 'filter-actions']) }}>
    <button class="btn btn-primary btn-filter {{ $apply ? '' : 'visually-hidden' }}" data-loading-text="Loading…" @unless ($apply) tabindex="-1" @endunless><i class="bi {{ $icon }}"></i>{{ $label }}</button>
    @if ($reset !== false)
        <a href="{{ $reset ?? url()->current() }}" class="btn btn-light btn-filter-reset" aria-label="Reset filters" title="Reset filters"><i class="bi bi-arrow-counterclockwise"></i><span class="d-none d-md-inline">{{ $resetLabel }}</span></a>
    @endif
</div>
