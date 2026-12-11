{{-- 10-12-2026 (user request "every setting clearly on/off, shown/hidden, enabled/disabled, no unnecessary text"):
     one settings switch = a short label, at most one short hint line, and a state pill that follows the switch
     (resources/js/setting-switch.js). kind: onoff (rules, options) · enable (modules) · show (things on screen).
     The hidden 0 makes an unticked switch post false; controllers read it with $request->boolean(). --}}
@props(['name', 'id' => null, 'checked' => false, 'label', 'hint' => null, 'kind' => 'onoff', 'zero' => true, 'disabled' => false])
@php
    $id ??= 'sw-'.str_replace(['[', ']', '_'], '-', $name);
    [$onWord, $offWord] = \App\Support\SettingState::words($kind);
    $on = (bool) $checked;
@endphp
<div {{ $attributes->class('set-row') }}>
    <label class="set-text" for="{{ $id }}">
        <span class="set-label">{{ $label }}</span>
        @if ($hint)<span class="set-hint">{{ $hint }}</span>@endif
        @if (! $slot->isEmpty())<span class="set-extra">{{ $slot }}</span>@endif
    </label>
    <div class="set-control">
        <span class="set-state {{ $on ? 'is-on' : 'is-off' }}" data-on="{{ $onWord }}" data-off="{{ $offWord }}" aria-hidden="true">{{ $on ? $onWord : $offWord }}</span>
        <div class="form-check form-switch m-0">
            @if ($zero)<input type="hidden" name="{{ $name }}" value="0" @disabled($disabled)>@endif
            <input class="form-check-input" type="checkbox" role="switch" name="{{ $name }}" value="1" id="{{ $id }}" data-set-switch @checked($on) @disabled($disabled)
                   aria-label="{{ $label }}">
        </div>
    </div>
</div>
