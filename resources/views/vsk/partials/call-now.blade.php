{{--
    09-12-2026: "Video call now". Jitsi chosen first (Video Call Settings): one tap books a Now call and opens the room in
    a new tab (low bandwidth, no sign-in, no waiting); the other person is alerted at once. Google Meet chosen first:
    opens the booking form $target set to Now (paste the Meet link). $with = the other person, $inspection optional.
--}}
@if (\App\Models\VideoCallSetting::current()->default_platform === 'jitsi')
    <form method="POST" action="{{ route('vsk-calls.store') }}" target="_blank" class="d-inline" data-no-loader>
        @csrf
        <input type="hidden" name="with" value="{{ $with->getRouteKey() }}">
        @isset($inspection)<input type="hidden" name="inspection" value="{{ $inspection->getRouteKey() }}">@endisset
        <input type="hidden" name="when" value="now">
        <input type="hidden" name="platform" value="jitsi">
        <input type="hidden" name="agenda" value="{{ \App\Models\VskCall::agendaFor($inspection ?? null) }}">
        <button class="btn btn-sm btn-soft-primary" title="Opens the call in a new tab; {{ $with->name }} is alerted at once"><i class="bi bi-camera-video"></i>Video call now</button>
    </form>
@else
    <button type="button" class="btn btn-sm btn-soft-primary" data-call-now="{{ $target }}" aria-controls="{{ ltrim($target, '#') }}"><i class="bi bi-camera-video"></i>Video call now</button>
@endif
