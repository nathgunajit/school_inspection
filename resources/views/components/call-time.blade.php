{{-- 10-12-2026 (user request "upcoming call timing displayed properly"): "Today · 3:30 PM" and, for an open call, "in 25 min"
     (App\Support\CallTime). [data-call-at] lets vsk-calls.js refresh the relative part every 30 s. $block = a big time block. --}}
@props(['at', 'open' => true, 'block' => false])
@php
    $rel = \App\Support\CallTime::relative($at, $open);
    $tone = $rel === 'missed' ? 'is-missed' : (str_starts_with($rel, 'in ') ? '' : ($rel !== '' ? 'is-live' : ''));
@endphp
@if ($at)
    @if ($block)
        <span {{ $attributes->class(['call-time-block', $tone]) }} @if ($open) data-call-at="{{ $at->toIso8601String() }}" @endif>
            <span class="ctb-day">{{ \Illuminate\Support\Str::before(\App\Support\CallTime::label($at), ' · ') }}</span>
            <span class="ctb-clock">{{ \App\Support\CallTime::clock($at) }}</span>
            @if ($rel !== '')<span class="ctb-rel" data-call-rel>{{ $rel }}</span>@endif
        </span>
    @else
        <span {{ $attributes->class(['call-time', $tone]) }} @if ($open) data-call-at="{{ $at->toIso8601String() }}" @endif>
            <i class="bi bi-clock" aria-hidden="true"></i><span>{{ \App\Support\CallTime::label($at) }}</span>@if ($rel !== '')<span class="ct-rel" data-call-rel>{{ $rel }}</span>@endif
        </span>
    @endif
@endif
