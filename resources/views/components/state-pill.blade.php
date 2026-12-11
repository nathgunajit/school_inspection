{{-- 10-12-2026: a setting's state as a pill: On / Off, Enabled / Disabled or Shown / Hidden (App\Support\SettingState), with an optional extra ("On · 800 m"). --}}
@props(['on' => false, 'kind' => 'onoff', 'extra' => null])
@php [$onWord, $offWord] = \App\Support\SettingState::words($kind); @endphp
<span {{ $attributes->class(['set-state', 'is-on' => $on, 'is-off' => ! $on]) }}>{{ $on ? $onWord.($extra !== null && $extra !== '' ? ' · '.$extra : '') : $offWord }}</span>
