{{--
    14-12-2026 (round 25, user requests "Video Call button more clear and elegant", "Join button clear and elegant"): one
    button for every start / join of a video call (VSK Video Call, CRCC Join, Video call now, Instant call): a green pill,
    the camera in a white round chip and a bold label.
    href   renders <a>; without it a <button> (type submit unless given)
    near   CRCC at the school (CallNearness): lightning chip and glow; keeps btn-call-near
    soft   white outline pill (start a new call now), filled on hover
    wait   grey "not open yet" pill (no link)
    size   md (default) | sm | lg
    Other attributes (data-call-side, data-call-join, target, form, title…) pass through.
--}}
@props(['href' => null, 'label' => 'Video Call', 'near' => false, 'soft' => false, 'wait' => false, 'size' => 'md', 'icon' => null])
@php
    $ic = $icon ?? ($wait ? 'bi-hourglass' : ($near ? 'bi-lightning-charge-fill' : 'bi-camera-video-fill'));
    $cls = $wait ? 'btn btn-vcall-wait' : 'btn btn-vcall';
    $cls .= $near && ! $wait ? ' is-near btn-call-near' : '';
    $cls .= $soft && ! $near && ! $wait ? ' is-soft' : '';
    $cls .= $size !== 'md' ? ' is-'.$size : '';
    $inner = '<span class="vc-ic" aria-hidden="true"><i class="bi '.e($ic).'"></i></span><span class="vc-t">'.e($label).'</span>';
@endphp
@if ($wait)
<span {{ $attributes->merge(['class' => $cls.' disabled', 'aria-disabled' => 'true']) }}>{!! $inner !!}</span>
@elseif ($href)
<a href="{{ $href }}" {{ $attributes->merge(['class' => $cls]) }}>{!! $inner !!}</a>
@else
<button {{ $attributes->merge(['class' => $cls, 'type' => 'submit']) }}>{!! $inner !!}</button>
@endif
