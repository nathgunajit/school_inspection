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
    14-12-2026 (round 25): the button is <x-call-btn> (soft outline pill; near: solid with the lightning chip).
    14-12-2026 (round 33, user request "VSK user: if near the school, call the CRCC directly"): near the school the Instant
    call is always one tap (Jitsi when Google Meet is chosen first but no Google account is connected, so no booking form)
    and, when the call can be shown in the page, it opens the Call room in this tab (open=room), not a new tab.
--}}
@php
    $nowPf = \App\Models\VideoCallSetting::current()->default_platform;
    $oneTap = $nowPf === 'jitsi' || app(\App\Services\GoogleMeetService::class)->connected();
    if (! empty($near) && ! $oneTap) {
        [$nowPf, $oneTap] = ['jitsi', true];
    }
    // 16-12-2026 (round 56, test report: two ways into a call): every Jitsi "Video call now" opens the Call room when the
    // server allows embedding (was only the near-school Instant call), so the checklist and the call clock are always there
    $inRoom = $nowPf === 'jitsi' && \App\Models\VideoCallSetting::current()->embeddable();
    $nearTip = ! empty($near) ? 'At '.$near['school'].' · '.$near['m'].' m: ' : '';
    $nowLabel = ! empty($near) ? 'Instant call · '.$near['m'].' m' : 'Video call now';
    $nowIcon = ! empty($near) ? 'bi-lightning-charge-fill' : null;
@endphp
@if (isset($online) && ! $online)
    {{-- offline: no instant call --}}
@elseif (! \App\Models\SessionSetting::inOfficeHours())
    <span class="btn btn-sm btn-light disabled" aria-disabled="true" title="Video calls are made in office hours"><i class="bi bi-clock"></i>Office hours {{ \App\Models\SessionSetting::officeLabel() }}</span>
@elseif ($oneTap)
    <form method="POST" action="{{ route('vsk-calls.store') }}" @unless ($inRoom) target="_blank" @endunless class="d-inline" data-no-loader data-call-once>
        @csrf
        @if ($inRoom)<input type="hidden" name="open" value="room">@endif
        <input type="hidden" name="with" value="{{ $with->getRouteKey() }}">
        @isset($inspection)<input type="hidden" name="inspection" value="{{ $inspection->getRouteKey() }}">@endisset
        @isset($schoolKey)<input type="hidden" name="school" value="{{ $schoolKey }}">@endisset
        <input type="hidden" name="when" value="now">
        <input type="hidden" name="platform" value="{{ $nowPf }}">
        <input type="hidden" name="agenda" value="{{ \App\Models\VskCall::agendaFor($inspection ?? null) }}">
        <x-call-btn size="sm" soft :near="! empty($near)" :label="$nowLabel" :icon="$nowIcon ?? ($nowPf === 'meet' ? 'bi-google' : null)" :title="$nearTip.$with->name.' is alerted at once'" />
    </form>
@else
    <x-call-btn type="button" size="sm" soft :near="! empty($near)" :label="$nowLabel" :title="$nearTip.'Video call now'" :data-call-now="$target" :aria-controls="ltrim($target, '#')" :data-crcc="$with->getRouteKey()" :data-inspection="isset($inspection) ? $inspection->getRouteKey() : null" :data-school="$schoolKey ?? null" />
@endif
