{{--
    11-12-2026 (round 13, user request "Verify inspection: one side the video frame within the website, the other side the
    questions"): the video side of the Verify page when no call is open here. The CRCC, online or not, and the call actions
    (moved from the page hero, round 10): Join call / Reschedule when a call is booked, else Video call now (online, office
    hours; the #vf-callnow form) and Schedule call (#vsk-schedule-modal), Phone. Joining opens the page again with the call
    inside this panel (meet.element.io allows framing). $inspection, $online, $openCall.
--}}
@php $crcc = $inspection->officer; @endphp
<aside class="vf-call-panel is-idle" data-vf-call-panel aria-label="Video call">
    <div class="vf-call-tools">
        <span class="fw-semibold text-truncate"><i class="bi bi-camera-video me-1"></i>Video call</span>
        <button type="button" class="btn btn-sm btn-light ms-auto d-none d-lg-inline-flex" data-vf-swap title="Move the video to the other side"><i class="bi bi-arrow-left-right"></i><span class="visually-hidden">Swap side</span></button>
    </div>
    <div class="vf-idle">
        <span class="vf-idle-avatar vsk-ring {{ $online ? 'is-online' : 'is-off' }}"><x-user-avatar :user="$crcc" />@if ($online)<span class="online-dot" aria-hidden="true"></span>@endif</span>
        <div class="vf-idle-name">{{ $crcc->name }}</div>
        <div class="vf-idle-sub">CRCC · {{ $inspection->cluster?->label }}</div>
        @if ($online)<span class="vsk-cpill is-online"><span class="online-dot" aria-hidden="true"></span>Online now</span>
        @else<span class="vsk-cpill is-off">Not signed in</span>@endif

        {{-- 10-12-2026 (round 10): Schedule a call if none, else Join / Reschedule --}}
        <div class="vf-call-actions vf-idle-actions" data-vf-call-actions>
            @if ($openCall)
                <x-call-time :at="$openCall->scheduled_at" class="is-chip" />
                <div class="d-flex flex-wrap justify-content-center gap-2">
                    @if ($openCall->canJoinNow())
                        <a href="{{ route('vsk-calls.room', $openCall) }}" class="btn btn-success" data-vf-join><i class="bi bi-camera-video-fill"></i>Join call</a>
                    @endif
                    @include('vsk.partials.resched-button', ['call' => $openCall, 'other' => $crcc])
                </div>
            @else
                <div class="d-flex flex-wrap justify-content-center gap-2">
                    {{-- the Now call form is outside the verification form (#vf-callnow, no nested forms); the button points at it --}}
                    @if (! \App\Models\SessionSetting::inOfficeHours())
                        <span class="btn btn-light disabled" aria-disabled="true"><i class="bi bi-clock"></i>Office hours {{ \App\Models\SessionSetting::officeLabel() }}</span>
                    @elseif ($online && \App\Models\VideoCallSetting::current()->default_platform === 'meet' && ! app(\App\Services\GoogleMeetService::class)->connected())
                        <button type="button" class="btn btn-success" data-call-now="#vsk-schedule-modal" data-crcc="{{ $crcc->getRouteKey() }}" @if ($inspection->school) data-school="{{ $inspection->school->getRouteKey() }}" @endif><i class="bi bi-camera-video-fill"></i>Video call now</button>
                    @elseif ($online)
                        <button type="submit" form="vf-callnow" class="btn btn-success" title="{{ $crcc->name }} is alerted at once"><i class="bi bi-camera-video-fill"></i>Video call now</button>
                    @endif
                    <button type="button" class="btn btn-soft-primary" data-vsk-schedule data-crcc="{{ $crcc->getRouteKey() }}" @if ($inspection->school) data-school="{{ $inspection->school->getRouteKey() }}" @endif><i class="bi bi-calendar-plus-fill"></i>Schedule call</button>
                </div>
            @endif
            @if ($crcc->mobile)
                <a href="tel:+91{{ $crcc->mobile }}" class="btn btn-sm btn-ghost mt-1" data-no-loader title="Phone {{ $crcc->name }}"><i class="bi bi-telephone-fill"></i>Phone</a>
            @endif
        </div>
        <p class="vf-idle-tip"><i class="bi bi-info-circle"></i>The call opens on this side; ask the questions on the other.</p>
    </div>
</aside>
