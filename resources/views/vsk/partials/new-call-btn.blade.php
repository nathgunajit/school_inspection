{{--
    14-12-2026 (round 23, user requests "VSK: New Video Call button more attractive" on the Desk and on Video Calls): one
    button for every "New Video Call": a green gradient pill, the camera in a round chip with a "+" badge, the label and
    a small "Now or later" line. data-vsk-schedule opens the schedule popup (vsk-calls.js), as before.
    $size  'lg' (page heads, default) or 'sm' (panel heads: no second line)
--}}
@php $size ??= 'lg'; @endphp
<button type="button" class="btn btn-new-call is-{{ $size }}" data-vsk-schedule title="Schedule a video call with a CRCC, now or later">
    <span class="bnc-ic" aria-hidden="true"><i class="bi bi-camera-video-fill"></i><i class="bi bi-plus-circle-fill bnc-plus"></i></span>
    <span class="bnc-t"><b>New Video Call</b>@if ($size === 'lg')<small>Now or later</small>@endif</span>
</button>
