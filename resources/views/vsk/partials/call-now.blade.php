{{--
    09-12-2026: "Video call now". One tap books a Now call and opens it in a new tab when the link needs no typing: Jitsi
    chosen first (the room is made here), or Google Meet chosen first with a Google account connected (the Meet is made
    automatically, GoogleMeetService). The other person is alerted at once (bell, SMS). Google Meet chosen first without
    a connected account: opens the booking form $target set to Now (a collapse, or the #vsk-schedule-modal popup with the CRCC and inspection chosen) (paste the Meet link). $with = the other person, $inspection optional.
    10-12-2026: $near = ['school' => …, 'm' => …] when the CRCC is online at a school (CallNearness): the button is highlighted.
    10-12-2026: $schoolKey (optional, a School route key) makes the call about that school (Desk "Live at schools now").
    10-12-2026 (user request "video calls during the time slot, like 10-1"): outside the office hours (Session & Office
    Hours) the button is disabled and names the hours; the server refuses too.
    10-12-2026 (round 6, user request "online user and within the 200 m radius: instant call option"): a CRCC online
    within the near radius gets a green "Instant call · 80 m" (one tap); online: "Video call now"; $online = false
    (offline, when the caller passes it) prints nothing (Schedule stays).
--}}
@php
    $nowPf = \App\Models\VideoCallSetting::current()->default_platform;
    $oneTap = $nowPf === 'jitsi' || app(\App\Services\GoogleMeetService::class)->connected();
    $nearCls = ! empty($near) ? 'btn-call-near' : 'btn-soft-primary';
    $nearTip = ! empty($near) ? 'At '.$near['school'].' · '.$near['m'].' m: ' : '';
    $nowLabel = ! empty($near) ? 'Instant call · '.$near['m'].' m' : 'Video call now';
    $nowIcon = ! empty($near) ? 'bi-lightning-charge-fill' : null;
@endphp
@if (isset($online) && ! $online)
    {{-- offline: no instant call --}}
@elseif (! \App\Models\SessionSetting::inOfficeHours())
    <span class="btn btn-sm btn-light disabled" aria-disabled="true" title="Video calls are made in office hours"><i class="bi bi-clock"></i>Office hours {{ \App\Models\SessionSetting::officeLabel() }}</span>
@elseif ($oneTap)
    <form method="POST" action="{{ route('vsk-calls.store') }}" target="_blank" class="d-inline" data-no-loader>
        @csrf
        <input type="hidden" name="with" value="{{ $with->getRouteKey() }}">
        @isset($inspection)<input type="hidden" name="inspection" value="{{ $inspection->getRouteKey() }}">@endisset
        @isset($schoolKey)<input type="hidden" name="school" value="{{ $schoolKey }}">@endisset
        <input type="hidden" name="when" value="now">
        <input type="hidden" name="platform" value="{{ $nowPf }}">
        <input type="hidden" name="agenda" value="{{ \App\Models\VskCall::agendaFor($inspection ?? null) }}">
        <button class="btn btn-sm {{ $nearCls }}" title="{{ $nearTip }}{{ $with->name }} is alerted at once"><i class="bi {{ $nowIcon ?? ($nowPf === 'meet' ? 'bi-google' : 'bi-camera-video') }}"></i>{{ $nowLabel }}</button>
    </form>
@else
    <button type="button" class="btn btn-sm {{ $nearCls }}" title="{{ $nearTip }}Video call now" data-call-now="{{ $target }}" aria-controls="{{ ltrim($target, '#') }}" data-crcc="{{ $with->getRouteKey() }}" @isset($inspection) data-inspection="{{ $inspection->getRouteKey() }}" @endisset @isset($schoolKey) data-school="{{ $schoolKey }}" @endisset><i class="bi {{ $nowIcon ?? 'bi-camera-video' }}"></i>{{ $nowLabel }}</button>
@endif
