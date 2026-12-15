{{--
    10-12-2026 (user request "VSK: video frame on one side, the inspection / verification form on the other"): the call side
    of the split (lg and up), shared by the verify form and the Call room (vsk/room). $call = the open call, $other = the CRCC.
    The call shows inside when the Jitsi server allows framing (VskCall::canEmbed(); iframe loaded by JS on a wide screen);
    otherwise (meet.ffmuc.net, Google Meet refuse framing; meet.element.io, the default since 11-12-2026, allows it) it runs in a window on the left half of the screen, opened by
    the Join click (vsk-calls.js [data-call-side]), and this pane says so with Reopen call.
    11-12-2026 (round 15, user requests "increase the width", "Jitsi end and web end call / cancel call"): the call column is
    wider (56%); a Jitsi call runs through the Jitsi IFrame API (resources/js/call-frame.js, settings JitsiConfig::api() in
    data-jitsi): hung up in Jitsi → vsk-calls.frame left, "Call ended" with Rejoin and the finish panel; the page's End /
    Cancel call hangs Jitsi up. The plain iframe below stays as the fallback when the server's script cannot load.
--}}
@php $embedHere = $call->canEmbed(); @endphp
<aside class="vf-call-panel {{ $embedHere ? '' : 'is-window' }}" data-vf-call-panel aria-label="Video call"
       @if ($embedHere) data-frame-url="{{ route('vsk-calls.frame', $call) }}" data-calls-url="{{ route('vsk-calls.index') }}" @if ($call->platform !== 'meet') data-jitsi='@json(\App\Support\JitsiConfig::api(auth()->user(), $call))' @endif @endif>
    <div class="vf-call-tools">
        <span class="fw-semibold text-truncate"><span class="call-dot" aria-hidden="true"></span>{{ $other?->name }}</span>
        <button type="button" class="btn btn-sm btn-light ms-auto" data-vf-swap title="Move the call to the other side"><i class="bi bi-arrow-left-right"></i><span class="visually-hidden">Swap side</span></button>
        @if ($embedHere)
            <button type="button" class="btn btn-sm btn-light" data-vf-popout data-call-side="{{ route('vsk-calls.join', $call) }}" title="Continue the call in its own window"><i class="bi bi-box-arrow-up-right"></i><span class="visually-hidden">Pop out</span></button>
            <button type="button" class="btn btn-sm btn-light" data-vf-hide title="Hide the call (it keeps running)"><i class="bi bi-eye-slash"></i><span class="visually-hidden">Hide</span></button>
        @endif
    </div>
    @if ($embedHere)
        <div class="vf-call-host" data-vf-host>
            <iframe class="vf-call-frame" title="Video call with {{ $other?->name }}" data-src="{{ route('vsk-calls.join', $call) }}"
                    allow="{{ $call->frameAllow() }}" allowfullscreen></iframe>
        </div>
        <div class="vf-call-ended" data-vf-ended hidden>
            <span class="vf-call-window-ico"><i class="bi bi-camera-video-off"></i></span>
            <div class="fw-semibold">Call ended<span data-vf-ended-time></span></div>
            <div class="text-sm">Write the outcome and finish, or join again.</div>
            <button type="button" class="btn btn-success mt-2" data-vf-rejoin><i class="bi bi-arrow-repeat"></i>Rejoin call</button>
        </div>
        {{-- 11-12-2026 (round 14): camera / mic need https (or localhost) and the site's permission --}}
        <div class="vf-call-hint"><i class="bi bi-mic"></i>Camera or mic not working? Allow them for this site (lock icon in the address bar).</div>
    @else
        <div class="vf-call-window">
            <span class="vf-call-window-ico"><i class="bi {{ $call->platformIcon() }}"></i></span>
            <div class="fw-semibold">The call is open in its own window</div>
            <div class="text-sm">{{ $call->platformLabel() }} · {{ \App\Support\CallTime::label($call->scheduled_at) }}</div>
            <button type="button" class="btn btn-success mt-2" data-call-side="{{ route('vsk-calls.join', $call) }}"><i class="bi bi-camera-video"></i>Reopen call</button>
        </div>
    @endif
</aside>
@if ($embedHere)<button type="button" class="btn btn-success vf-call-show" data-vf-show hidden><i class="bi bi-camera-video"></i>Show call</button>@endif
