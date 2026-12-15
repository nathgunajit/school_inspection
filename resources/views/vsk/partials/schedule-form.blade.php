{{--
    09-12-2026: book a video call (VSK ↔ CRCC). $with = the other person (User) or null with $choices (a CRCC select), $fid = unique id prefix, $inspection = optional.
    Platform: the one chosen first on Video Call Settings is listed and ticked first. Jitsi: the app makes the room on a
    server without host sign-in, low bandwidth. Google Meet: paste a link ("Create a Google Meet link" opens meet.google.com/new).
    With Meet chosen first, "Video call now" ([data-call-now], vsk-calls.js) opens this form with When = Now.
    When: now or at a date and time. The server checks the combinations (VskCallController::store()).
    09-12-2026 (later, user request "video call for inspection-wise verification: select the school's inspection first,
    during inspection or after inspection, CRCC-wise"): with $pick (was $bookable) the form asks the CRCC
    (when not given), then the inspection (today's drafts = During, submitted = After) and the stage; vsk-calls.js filters
    the inspections by CRCC and sets the stage and the agenda. $compact = one field per row (the Desk's side column).
    $modal = the id of the popup holding the form (schedule-modal: reopened when the server refuses the booking).
    10-12-2026 (user request "Book call → Video call"; "display the CRCC's Today's Schools when scheduling; the school
    inspection not mandatory"): the inspection is optional; without one the VSK may pick a school of the CRCC's Today's
    Schools ($todaySchools = CrccTodaySchools::for(), crcc id => rows) or none (a general call); During / After shows only
    with an inspection. Short labels only.
    10-12-2026 (later, user request "Video call schedule: CRCC and school, remove inspection wise"): the picker asks the
    CRCC and the school only (no inspection, no During / After). The school list: the CRCC's Today's Schools first (in the
    page), then "Other schools of the cluster", loaded when the CRCC is chosen (vsk.crcc-schools, vsk-calls.js). A form
    opened for one inspection ($inspection, e.g. from its report) still books about that inspection.
    10-12-2026 (later, user request "Schedule Call more attractive popup"): numbered steps (Who, When, How, Agenda), When
    and Platform as tap cards (.vsk-opt), the date only for Later and the Meet link only for Google Meet (vsk-calls.js
    syncScheduleUi()); field names and data-vsk-* hooks unchanged.
    10-12-2026 (round 6, user request "Schedule Call popup more attractive, clean and elegant"): in the popup ($modal) a
    summary card on the left (CRCC, school, when, platform; [data-vsk-sum-*], vsk-calls.js syncScheduleUi()) and the
    steps on the right; quiet step headers; agenda quick picks ([data-vsk-agenda-pick]).
--}}
@php
    $compact = ! empty($compact);
    $half = $compact ? 'col-12' : 'col-12 col-md-6';
    $fixedStage = isset($inspection) ? \App\Models\VskCall::stageFor($inspection) : null;
    $pick = ! isset($inspection) && ! empty($pick); // 10-12-2026: the CRCC + school picker (Desk, Clusters & CRCCs)
    $sn = (empty($with) && isset($choices)) || $pick ? 1 : 0; // the step number before When (1 = Who is asked)
    $todaySchools = $pick && isset($todaySchools) ? collect($todaySchools)->flatten(1)->when(! empty($with), fn ($c) => $c->where('officer_id', $with->id)) : collect();
    // 11-12-2026 (round 18, user request "when scheduling a video call fails, show the error properly: not possible at this
    // time as per the settings, and others"): the popup the server refused shows its messages inside, at the top, with the
    // field at fault marked, and keeps what was chosen (was only a box at the top of the page, behind the popup, and an
    // empty form)
    $sent = ! empty($modal) && old('_modal') === $modal;
    $sentErrors = $sent ? collect(['with', 'when', 'scheduled_at', 'platform', 'meet_url', 'inspection', 'school', 'agenda', 'stage'])->flatMap(fn ($k) => $errors->get($k)) : collect();
    $bad = fn ($k) => $sent && $errors->has($k) ? 'is-invalid' : '';
    $SS = \App\Models\SessionSetting::class;
    $ohOn = $SS::officeHoursOn();
    $ohSet = $ohOn ? \App\Models\SessionSetting::current() : null;
@endphp
<form method="POST" action="{{ route('vsk-calls.store') }}" class="vsk-schedule" @if ($ohOn) data-office-start="{{ $ohSet->office_start }}" data-office-end="{{ $ohSet->office_end }}" data-office-label="{{ $SS::officeLabel() }}" @endif @if ($pick) data-vsk-book data-schools-url="{{ route('vsk.crcc-schools', '__ID__') }}" @if (! empty($with)) data-crcc-fixed="{{ $with->getRouteKey() }}" @endif @endif>
    @csrf
    @if (! empty($modal))<input type="hidden" name="_modal" value="{{ $modal }}">@endif
    @if (! empty($with))
        <input type="hidden" name="with" value="{{ $with->getRouteKey() }}">
    @endif
    @if ($sentErrors->isNotEmpty())
        <div class="vsk-sched-err" role="alert" data-vsk-sched-err>
            <i class="bi bi-exclamation-triangle-fill" aria-hidden="true"></i>
            <div><b>The video call could not be scheduled</b>
                @foreach ($sentErrors->unique() as $m)<div>{{ $m }}</div>@endforeach
                @if ($ohOn)<div class="vsk-sched-err-hint"><i class="bi bi-clock"></i>Office hours: {{ $SS::officeLabel() }}</div>@endif
            </div>
        </div>
    @endif
    @isset($inspection)<input type="hidden" name="inspection" value="{{ $inspection->getRouteKey() }}">@endisset
    @if (! empty($modal))
    <div class="vsk-sched-grid">
        <aside class="vsk-sched-sum d-none d-lg-flex" aria-live="polite">
            <span class="vsk-sum-avatar" data-vsk-sum-initials>{{ ! empty($with) ? mb_substr($with->name, 0, 1) : '?' }}</span>
            <div class="vsk-sum-name" data-vsk-sum-who>{{ ! empty($with) ? $with->name : 'Choose the CRCC' }}</div>
            <dl class="vsk-sum-list">
                <div><dt><i class="bi bi-building"></i>School</dt><dd data-vsk-sum-school>General call</dd></div>
                <div><dt><i class="bi bi-clock"></i>When</dt><dd data-vsk-sum-when>Later</dd></div>
                <div><dt><i class="bi bi-camera-video"></i>Platform</dt><dd data-vsk-sum-pf>—</dd></div>
            </dl>
            <div class="vsk-sum-note"><i class="bi bi-bell"></i>The CRCC is alerted by bell and SMS.</div>
        </aside>
    @endif
    <div class="row g-2">
        @if ($sn)<div class="col-12 vsk-step-h">Who</div>@endif
        @if (empty($with) && isset($choices))
            {{-- 09-12-2026 (user request "Add schedule" on the Desk): pick the CRCC; $choices = [label, user] online first --}}
            <div class="col-12">
                <label class="form-label text-sm mb-1" for="{{ $fid }}-with">CRCC</label>
                <select id="{{ $fid }}-with" name="with" class="form-select {{ $bad('with') }}" required data-vsk-crcc>
                    <option value="">Choose the CRCC</option>
                    @foreach ($choices as [$cLabel, $cUser])<option value="{{ $cUser->getRouteKey() }}"{{ $sent && old('with') === $cUser->getRouteKey() ? ' selected' : '' }}>{{ $cLabel }}</option>@endforeach
                </select>
            </div>
        @endif
        @if ($pick)
            {{-- 10-12-2026 (user request "CRCC and school, remove inspection wise"): the school, optional (none = a general call);
                 Today's Schools first, then the other schools of the CRCC's cluster (loaded by vsk-calls.js) --}}
            <div class="col-12" data-vsk-school-box>
                <label class="form-label text-sm mb-1" for="{{ $fid }}-school">School <span class="opt">optional</span></label>
                <select id="{{ $fid }}-school" name="school" class="form-select {{ $bad('school') }}" data-vsk-school @if ($sent && old('school')) data-vsk-school-old="{{ old('school') }}" @endif>
                    <option value="">No school (general call)</option>
                    <optgroup label="Today's Schools" data-vsk-today-group>
                        @foreach ($todaySchools as $ts)
                            @continue(! $ts->school)
                            <option value="{{ $ts->school->getRouteKey() }}" data-crcc="{{ \App\Models\User::routeKeyFor($ts->officer_id) }}">{{ $ts->school->name }} ({{ $ts->school->udise_code }}) · {{ ['pending' => 'To visit', 'visited' => 'Visited', 'skipped' => 'Not visited'][$ts->status] ?? ucfirst($ts->status) }}</option>
                        @endforeach
                    </optgroup>
                    <optgroup label="Other schools of the cluster" data-vsk-cluster-group hidden></optgroup>
                </select>
                <div class="form-text mt-1" data-vsk-school-hint>{{ empty($with) ? 'Choose the CRCC first to list the schools of their cluster.' : 'Loading the schools of the cluster…' }}</div>
            </div>
        @endif
        @if ($fixedStage)
            <div class="col-12" data-vsk-stage-box @if ($pick) hidden @endif>
                <div class="form-label text-sm mb-1">Call held</div>
                <div class="vsk-stage" role="radiogroup" aria-label="Call held">
                    @foreach (\App\Models\VskCall::STAGES as $sk => $sl)
                        <input type="radio" class="btn-check" name="stage" value="{{ $sk }}" id="{{ $fid }}-st-{{ $sk }}" autocomplete="off" data-vsk-stage
                               @checked($fixedStage === $sk) @disabled($fixedStage && $fixedStage !== $sk)>
                        <label class="btn btn-sm btn-outline-primary" for="{{ $fid }}-st-{{ $sk }}"><i class="bi {{ $sk === 'during' ? 'bi-binoculars' : 'bi-clipboard-check' }}"></i>{{ $sl }}
                            <small>{{ $sk === 'during' ? 'at the school' : 'submitted form' }}</small></label>
                    @endforeach
                </div>
            </div>
        @endif
        @php
            $meetAuto = app(\App\Services\GoogleMeetService::class)->connected(); // 09-12-2026: Meet links made automatically
            $firstPf = \App\Models\VideoCallSetting::current()->default_platform;
            $pfs = collect(\App\Models\VskCall::PLATFORMS)->sortBy(fn ($l, $k) => $k === $firstPf ? 0 : 1);
            // 10-12-2026: office hours (Session & Office Hours): the suggested time falls inside them
            $defAt = now()->addHour()->startOfHour();
            if (! $SS::inOfficeHours($defAt)) {
                [$ohS] = $SS::officeWindow($defAt);
                $defAt = $defAt->lt($ohS) ? $ohS : $SS::officeWindow($defAt->copy()->addDay())[0];
            }
            $oldWhen = $sent ? old('when', 'later') : 'later';
        @endphp
        <div class="col-12 vsk-step-h">When</div>
        <div class="col-12">
            <div class="vsk-opts" role="radiogroup" aria-label="When">
                <input class="btn-check" type="radio" name="when" value="later" id="{{ $fid }}-w-later" @checked($oldWhen !== 'now')>
                <label class="vsk-opt" for="{{ $fid }}-w-later"><i class="bi bi-calendar-event"></i><b>Later</b><small>Pick a time</small></label>
                <input class="btn-check" type="radio" name="when" value="now" id="{{ $fid }}-w-now" @checked($oldWhen === 'now')>
                <label class="vsk-opt" for="{{ $fid }}-w-now"><i class="bi bi-lightning-charge"></i><b>Now</b><small>Alert at once</small></label>
            </div>
        </div>
        <div class="col-12" data-vsk-at-box>
            <label class="form-label text-sm mb-1" for="{{ $fid }}-at">Date and time</label>
            <div class="d-flex flex-wrap align-items-center gap-2">
                <input type="datetime-local" id="{{ $fid }}-at" name="scheduled_at" class="form-control vsk-at {{ $bad('scheduled_at') }}"
                       min="{{ now()->format('Y-m-d\TH:i') }}" value="{{ $sent && old('scheduled_at') ? old('scheduled_at') : $defAt->format('Y-m-d\TH:i') }}" aria-describedby="{{ $fid }}-at-msg">
                @if ($ohOn)<span class="vsk-oh-chip"><i class="bi bi-clock"></i>Office hours {{ $SS::officeLabel() }}</span>@endif
            </div>
            {{-- round 18: the server's message, or the check before sending (vsk-calls.js) --}}
            <div class="vsk-field-msg" id="{{ $fid }}-at-msg" data-vsk-at-msg @if (! ($sent && $errors->has('scheduled_at'))) hidden @endif>{{ $sent ? $errors->first('scheduled_at') : '' }}</div>
        </div>
        <div class="col-12 vsk-step-h">Platform</div>
        <div class="col-12">
            <div class="vsk-opts" role="radiogroup" aria-label="Platform">
                @foreach ($pfs as $pk => $pl)
                    <input class="btn-check" type="radio" name="platform" value="{{ $pk }}" id="{{ $fid }}-p-{{ $pk }}" @checked($sent && old('platform') ? old('platform') === $pk : $pk === $firstPf)>
                    <label class="vsk-opt" for="{{ $fid }}-p-{{ $pk }}"><i class="bi {{ $pk === 'meet' ? 'bi-google' : 'bi-camera-video' }}"></i><b>{{ $pl }}</b>
                        <small>{{ $pk === 'jitsi' ? 'Room made for you' : ($meetAuto ? 'Link made for you' : 'Paste a link') }}@if ($pk === $firstPf) · default @endif</small></label>
                @endforeach
            </div>
        </div>
        <div class="col-12" data-vsk-meet-box>
            <label class="form-label text-sm mb-1" for="{{ $fid }}-meet">Google Meet link <span class="opt">{{ $meetAuto ? 'made for you' : 'for Google Meet' }}</span></label>
            <div class="input-group">
                <input id="{{ $fid }}-meet" name="meet_url" type="url" maxlength="200" class="form-control {{ $bad('meet_url') }}" value="{{ $sent ? old('meet_url') : '' }}" placeholder="{{ $meetAuto ? 'Made automatically' : 'https://meet.google.com/abc-defg-hij' }}" inputmode="url">
                <a href="https://meet.google.com/new" target="_blank" rel="noopener" class="btn btn-soft-primary" data-no-loader title="Opens Google Meet in a new tab; copy the link and paste it here"><i class="bi bi-google"></i><span class="d-none d-sm-inline">New Meet link</span></a>
            </div>
            @if ($sent && $errors->has('meet_url'))<div class="vsk-field-msg">{{ $errors->first('meet_url') }}</div>@endif
        </div>
        <div class="col-12 vsk-step-h">Agenda</div>
        <div class="col-12">
            <label class="visually-hidden" for="{{ $fid }}-agenda">Agenda</label>
            {{-- 09-12-2026 (user request): filled in with "For school inspection review" (and the school when booked from a report); editable --}}
            <input id="{{ $fid }}-agenda" name="agenda" maxlength="500" class="form-control" value="{{ $sent ? old('agenda') : \App\Models\VskCall::agendaFor($inspection ?? null) }}" data-vsk-agenda placeholder="What the call is about">
            <div class="vsk-agenda-picks mt-2">
                @foreach (['Inspection review', 'Today\'s school visit', 'Follow-up', 'Classroom observation'] as $ap)
                    <button type="button" class="vsk-agenda-pick" data-vsk-agenda-pick="{{ $ap }}">{{ $ap }}</button>
                @endforeach
            </div>
        </div>
        <div class="col-12 vsk-sched-foot">
            @if (! empty($modal))<button type="button" class="btn btn-light" data-bs-dismiss="modal">Cancel</button>@endif
            {{-- 10-12-2026 (round 7, user request "the schedule button is not understood"): the label follows When (vsk-calls.js):
                 "Start call now" or "Schedule for Thu 11 Dec, 3:00 pm" --}}
            <button class="btn btn-primary vsk-submit" data-vsk-submit><i class="bi bi-calendar-check"></i><span data-vsk-submit-label>Schedule call</span></button>
        </div>
    </div>
    @if (! empty($modal))</div>@endif
</form>
