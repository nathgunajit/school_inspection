{{--
    09-12-2026: book a video call (VSK ↔ CRCC). $with = the other person (User), $fid = unique id prefix, $inspection = optional.
    Platform: the one chosen first on Video Call Settings is listed and ticked first. Jitsi: the app makes the room on a
    server without host sign-in, low bandwidth. Google Meet: paste a link ("Create a Google Meet link" opens meet.google.com/new).
    With Meet chosen first, "Video call now" ([data-call-now], vsk-calls.js) opens this form with When = Now.
    When: now or at a date and time. The server checks the combinations (VskCallController::store()).
--}}
<form method="POST" action="{{ route('vsk-calls.store') }}" class="vsk-schedule">
    @csrf
    <input type="hidden" name="with" value="{{ $with->getRouteKey() }}">
    @isset($inspection)<input type="hidden" name="inspection" value="{{ $inspection->getRouteKey() }}">@endisset
    <div class="row g-2">
        <div class="col-12 col-md-6">
            <div class="form-label text-sm mb-1">Platform</div>
            <div class="d-flex flex-wrap gap-3">
                @php
                    $firstPf = \App\Models\VideoCallSetting::current()->default_platform;
                    $pfs = collect(\App\Models\VskCall::PLATFORMS)->sortBy(fn ($l, $k) => $k === $firstPf ? 0 : 1);
                @endphp
                @foreach ($pfs as $pk => $pl)
                    <div class="form-check">
                        <input class="form-check-input" type="radio" name="platform" value="{{ $pk }}" id="{{ $fid }}-p-{{ $pk }}" @checked($pk === $firstPf)>
                        <label class="form-check-label text-sm" for="{{ $fid }}-p-{{ $pk }}"><i class="bi {{ $pk === 'meet' ? 'bi-google' : 'bi-camera-video' }} me-1"></i>{{ $pl }}@if ($pk === $firstPf) <span class="text-secondary">(default)</span>@endif
                            <span class="text-secondary">{{ $pk === 'jitsi' ? '(link made for you, low bandwidth, no sign-in)' : '(paste a Meet link)' }}</span></label>
                    </div>
                @endforeach
            </div>
        </div>
        <div class="col-12 col-md-6">
            <div class="form-label text-sm mb-1">When</div>
            <div class="d-flex flex-wrap gap-3">
                <div class="form-check"><input class="form-check-input" type="radio" name="when" value="later" id="{{ $fid }}-w-later" checked><label class="form-check-label text-sm" for="{{ $fid }}-w-later">At a date and time</label></div>
                <div class="form-check"><input class="form-check-input" type="radio" name="when" value="now" id="{{ $fid }}-w-now"><label class="form-check-label text-sm" for="{{ $fid }}-w-now">Now</label></div>
            </div>
        </div>
        <div class="col-12 col-md-6">
            <label class="form-label text-sm mb-1" for="{{ $fid }}-meet">Google Meet link <span class="text-secondary fw-normal">(for Google Meet)</span></label>
            <div class="input-group">
                <input id="{{ $fid }}-meet" name="meet_url" type="url" maxlength="200" class="form-control" placeholder="https://meet.google.com/abc-defg-hij" inputmode="url">
                <a href="https://meet.google.com/new" target="_blank" rel="noopener" class="btn btn-soft-primary" data-no-loader title="Opens Google Meet in a new tab; copy the link and paste it here"><i class="bi bi-google"></i><span class="d-none d-sm-inline">Create a Google Meet link</span></a>
            </div>
        </div>
        <div class="col-12 col-md-6">
            <label class="form-label text-sm mb-1" for="{{ $fid }}-at">Date and time <span class="text-secondary fw-normal">(for "At a date and time")</span></label>
            <input type="datetime-local" id="{{ $fid }}-at" name="scheduled_at" class="form-control"
                   min="{{ now()->format('Y-m-d\TH:i') }}" value="{{ now()->addHour()->startOfHour()->format('Y-m-d\TH:i') }}">
        </div>
        <div class="col-12 col-md-9">
            <label class="form-label text-sm mb-1" for="{{ $fid }}-agenda">Agenda <span class="text-secondary fw-normal">(you can change it)</span></label>
            {{-- 09-12-2026 (user request): filled in with "For school inspection review" (and the school when booked from a report); editable --}}
            <input id="{{ $fid }}-agenda" name="agenda" maxlength="500" class="form-control" value="{{ \App\Models\VskCall::agendaFor($inspection ?? null) }}">
        </div>
        <div class="col-12 col-md-3 d-flex align-items-end"><button class="btn btn-primary w-100"><i class="bi bi-calendar-plus"></i>Book call</button></div>
    </div>
</form>
