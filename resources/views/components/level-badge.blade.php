{{-- 09-12-2026: the user type in its own colour (UserLevel::tone(); app.scss $level-tones). href = a link (legend filter). --}}
@props(['level', 'href' => null, 'off' => false])
@php $cls = 'lvl-badge lvl-'.$level->tone().($off ? ' is-off' : ''); @endphp
@if ($href)
    <a href="{{ $href }}" {{ $attributes->merge(['class' => $cls]) }}><i class="bi {{ $level->icon() }}" aria-hidden="true"></i>{{ $level->shortLabel() }}</a>
@else
    <span {{ $attributes->merge(['class' => $cls]) }}><i class="bi {{ $level->icon() }}" aria-hidden="true"></i>{{ $level->shortLabel() }}</span>
@endif
