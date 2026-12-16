{{--
    09-12-2026: Video Calls (VSK ↔ CRCC, Google Meet or Jitsi Meet): upcoming with Join, past with the outcome.
    10-12-2026 (user request "video call page more attractive, clean and elegant, no unnecessary text"; "upcoming call
    timing displayed properly"; "reschedule icon"; "online and within 100 m: highlight"): upcoming calls as cards with a
    big time block (<x-call-time>: "Today · 3:30 PM · in 25 min"), the other person, what the call is about, one main
    action (Join & verify → Call room for the VSK, Join for the CRCC), Reschedule, and More (send link, complete / cancel).
    #calls-upcoming[data-calls-live] is refreshed by vsk-calls.js.
    11-12-2026 (round 15, user requests "Video Calls page: add video call also", "active user background colour: near
    school and start inspection", "phone call icon remove", "all lists in VSK user clear and elegant"): New Video Call (the
    Desk's popup) for the VSK; a card is green when its CRCC is at the school (is-near), amber when inspecting now
    (is-inspecting); no Phone; Past calls in the shared aligned rows (vsk.partials.call-row).
    14-12-2026 (round 21, user requests "Past and Upcoming filter by Ajax", "Video Call: filter without reloading the page"):
    the filter form, the Upcoming / Past tabs, search (as you type), CRCC and the pager load in place (filter-partial.js);
    the URL follows, so the 60 s live refresh keeps the filters.
--}}
@php $me = auth()->user(); $isVsk = $me->level->isVsk(); @endphp
<x-layouts.app title="Video Calls" icon="bi-camera-video">
    <x-slot:actions>
        @if ($isVsk)
            {{-- 14-12-2026 (round 23): the New Video Call button (vsk.partials.new-call-btn) --}}
            @if ($choices->isNotEmpty())@include('vsk.partials.new-call-btn')@endif
            @can('view_reports')<a href="{{ route('reports.vsk-calls') }}" class="btn btn-light"><i class="bi bi-clipboard2-data"></i><span class="d-none d-sm-inline">Call Report</span></a>@endcan
            <a href="{{ route('vsk.desk') }}" class="btn btn-soft-primary"><i class="bi bi-headset"></i><span class="d-none d-sm-inline">VSK Desk</span></a>
        @endif
    </x-slot:actions>

    @include('vsk.partials.call-errors')
    @unless ($isVsk)
        {{-- 09-12-2026 (user request "VSK user books a call, not the CRCC"): the CRCC joins and cancels, never schedules --}}
        <div class="alert alert-primary text-sm py-2 mb-3" id="calls-crcc-info"><i class="bi bi-headset me-1"></i>Your <b>VSK</b> schedules the calls. Join here when the call opens.</div>
    @endunless
    <p class="text-sm text-secondary mb-3"><i class="bi bi-info-circle me-1"></i>{{ $isVsk ? 'Video Call' : 'Join' }} opens {{ \App\Models\VskCall::JOIN_EARLY_MINUTES }} min before the time.
        <button type="button" class="btn btn-link btn-sm p-0 align-baseline" data-bs-toggle="collapse" data-bs-target="#calls-weak" aria-expanded="false" aria-controls="calls-weak">Weak network?</button></p>
    <div class="collapse" id="calls-weak"><div class="text-sm text-secondary border rounded-3 p-2 mb-3">Turn the camera off: voice needs very little data. Google Meet: ⋮ → Settings → Video → Standard (360p) or Audio only.</div></div>

    {{-- 11-12-2026 (round 19, user request "Upcoming and Past call filter also"): search, CRCC (VSK), From–To (past calls);
         the Upcoming / Past tabs below keep these (VskCallController::index()) --}}
    <form method="GET" action="{{ route('vsk-calls.index') }}" class="card vsk-cl-toolbar vsk-calls-filter mb-3" id="calls-filter" data-filter data-filter-region data-loader-text="Loading calls…">
        @if ($filters['up'] !== 'all')<input type="hidden" name="up" value="{{ $filters['up'] }}">@endif
        @if ($filters['st'] !== 'all')<input type="hidden" name="st" value="{{ $filters['st'] }}">@endif
        <div class="vsk-cl-bar">
            <div class="input-group vsk-cl-search">
                <span class="input-group-text bg-white"><i class="bi bi-search"></i></span>
                <input name="q" id="calls-q" value="{{ $filters['q'] }}" class="form-control" placeholder="School, UDISE, {{ $isVsk ? 'CRCC' : 'VSK' }} name or mobile" aria-label="Search calls" autocomplete="off">
            </div>
            @if ($isVsk && $choices->isNotEmpty())
                <select name="crcc" class="form-select vsk-cl-sel" aria-label="CRCC">
                    <option value="">All CRCCs</option>
                    @foreach ($choices as [$cLabel, $cUser])<option value="{{ $cUser->getRouteKey() }}"{{ $filters['crcc'] === $cUser->id ? ' selected' : '' }}>{{ $cLabel }}</option>@endforeach
                </select>
            @endif
            <div class="vsk-calls-dates" title="Past calls between these dates">
                <label class="visually-hidden" for="calls-from">From</label><input id="calls-from" type="date" name="from" value="{{ $filters['from'] }}" max="{{ now()->toDateString() }}" class="form-control">
                <span class="text-secondary text-sm">to</span>
                <label class="visually-hidden" for="calls-to">To</label><input id="calls-to" type="date" name="to" value="{{ $filters['to'] }}" class="form-control">
            </div>
            <div class="vsk-cl-btns"><x-filter-buttons /></div>
        </div>
    </form>

    <div id="calls-upcoming" data-calls-live data-filter-region data-filter-results>
        <div class="d-flex align-items-center gap-2 mb-2">
            <h2 class="h6 fw-bold mb-0"><i class="bi bi-camera-video text-primary me-1"></i>Upcoming</h2>
            <span class="badge rounded-pill text-bg-light border">{{ $upcoming->count() }}</span>
            <nav class="vsk-ts-tabs vsk-calls-tabs" aria-label="Show">
                @foreach (\App\Http\Controllers\VskCallController::UP_TABS as $tk => $tl)
                    <a href="{{ request()->fullUrlWithQuery(['up' => $tk === 'all' ? null : $tk, 'page' => null]) }}#calls-upcoming" class="vsk-ts-tab t-{{ $tk }} {{ $filters['up'] === $tk ? 'is-active' : '' }}" data-up="{{ $tk }}" @if ($filters['up'] === $tk) aria-current="true" @endif>{{ $tl }}<b>{{ $upCounts[$tk] ?? 0 }}</b></a>
                @endforeach
            </nav>
        </div>
        @forelse ($upcoming as $c)
            @php
                $other = $c->otherParty($me);
                $mine = $c->vsk_user_id === $me->id;
                $state = $c->isLive() ? 'live' : ($c->isOverdue() ? 'overdue' : ($c->scheduled_at->isToday() ? 'today' : null));
                $school = $c->school ?? $c->inspection?->school;
                $cNear = $near[$c->crcc_user_id] ?? null;
                $cInsp = $isVsk ? $inspecting->get($c->crcc_user_id) : null; // round 15: a draft today
            @endphp
            <div class="call-card {{ $state ? 'call-'.$state : '' }} {{ $cNear ? 'is-near' : '' }} {{ $cInsp ? 'is-inspecting' : '' }}">
                <x-call-time :at="$c->scheduled_at" :block="true" />
                <div class="call-card-main min-w-0">
                    {{-- 10-12-2026 (user request "remove the line 'For school inspection review' / 'School visit'; the school above,
                         more attractive"): the school is the card's title; a typed agenda is the only extra line --}}
                    <div class="call-card-school {{ $school ? '' : 'is-general' }}">
                        <span class="call-card-school-ic"><i class="bi {{ $school ? 'bi-building' : 'bi-chat-dots' }}"></i></span>
                        <span class="call-card-school-name" title="{{ $school?->name ?? 'General call' }}">{{ $school?->name ?? 'General call' }}</span>
                        @if ($school?->udise_code)<small>{{ $school->udise_code }}</small>@endif
                    </div>
                    <div class="d-flex align-items-center gap-2 flex-wrap">
                        @if ($other)<x-user-avatar :user="$other" />@endif
                        <x-call-party :user="$other" :online="$other && isset($online[$other->id])" :cluster="$mine ? $c->crcc?->currentJurisdiction?->cluster?->label : null" />
                    </div>
                    <div class="call-card-what">
                        @if ($state === 'live')<span class="call-chip is-live"><span class="call-dot"></span>Live now</span>@endif
                        @if ($c->stage || $school)<span class="call-chip {{ $c->stage === 'during' ? 'is-live' : 'is-today' }}"><i class="bi {{ $c->stage === 'during' ? 'bi-binoculars' : ($c->stage ? 'bi-clipboard-check' : 'bi-geo-alt') }}"></i>{{ $c->stage ? $c->subjectLabel() : 'School visit' }}</span>@endif
                        <span class="text-secondary text-nowrap"><i class="bi {{ $c->platformIcon() }}"></i> {{ $c->platformLabel() }}</span>
                        {{-- 10-12-2026 (round 6, user request "no need to verify the inspection; only video calling"): no "To verify" chip --}}
                        @if ($state === 'overdue')<span class="call-chip is-overdue"><i class="bi bi-exclamation-triangle"></i>Missed?</span>@endif
                        {{-- 10-12-2026: time on the call (VskCall::markJoined() / stopClock()) --}}
                        @if ($c->duration_seconds !== null)<span class="call-chip"><i class="bi bi-stopwatch"></i>Talked {{ \App\Support\CallTime::duration($c->duration_seconds) }}</span>
                        @elseif ($c->started_at)<span class="call-chip is-live"><i class="bi bi-stopwatch"></i>On call since {{ \App\Support\CallTime::clock($c->started_at) }}</span>@endif
                        <x-near-chip :near="$cNear" />
                        @if ($cInsp)<span class="call-chip is-insp"><i class="bi bi-pencil-square"></i>Inspecting · {{ $cInsp->school_name ?? 'school' }} · since {{ $cInsp->started_at?->format('h:i A') }}</span>@endif
                    </div>
                    @if ($agenda = $c->customAgenda())<div class="call-card-agenda text-truncate"><i class="bi bi-chat-left-text"></i>{{ $agenda }}</div>@endif
                </div>
                <div class="call-card-actions">
                    @if ($c->canJoinNow() && $isVsk && $mine)
                        <x-call-btn :href="route('vsk-calls.room', $c)" :near="(bool) $cNear" :data-call-side="$c->canEmbed() ? null : route('vsk-calls.join', $c)" />
                    @elseif ($c->canJoinNow())
                        <x-call-btn :href="route('vsk-calls.join', $c)" label="Join" target="_blank" rel="noopener" data-no-loader />
                    @else
                        <x-call-btn wait :label="'Opens '.\App\Support\CallTime::clock($c->scheduled_at->copy()->subMinutes(\App\Models\VskCall::JOIN_EARLY_MINUTES))" />
                    @endif
                    @include('vsk.partials.resched-button', ['call' => $c, 'other' => $mine ? $c->crcc : $c->vsk])
                    <div class="dropdown">
                        <button type="button" class="btn btn-sm btn-light" data-bs-toggle="dropdown" aria-expanded="false" aria-label="More"><i class="bi bi-three-dots"></i></button>
                        <div class="dropdown-menu dropdown-menu-end">
                            @if ($mine && ($to = $c->otherParty($me))?->mobile)<a href="{{ $c->whatsappUrl($to, $me) }}" target="_blank" rel="noopener" class="dropdown-item" data-no-loader><i class="bi bi-whatsapp me-2"></i>Send link</a>@endif
                            @if ($c->inspection)<a href="{{ route('inspections.show', $c->inspection) }}" class="dropdown-item"><i class="bi bi-file-earmark-text me-2"></i>Inspection report</a>@endif
                            <button type="button" class="dropdown-item" data-bs-toggle="collapse" data-bs-target="#call-{{ $c->id }}" aria-controls="call-{{ $c->id }}"><i class="bi bi-check2-square me-2"></i>{{ $mine ? 'Complete / cancel' : 'Cancel' }}</button>
                        </div>
                    </div>
                </div>
                <div class="collapse w-100" id="call-{{ $c->id }}">
                    <form method="POST" action="{{ route('vsk-calls.update', $c) }}" class="pt-2">
                        @csrf @method('PATCH')
                        <input type="hidden" name="return" value="calls">{{-- 14-12-2026 (round 22) --}}
                        <label class="form-label text-sm mb-1" for="call-{{ $c->id }}-out">{{ $mine ? 'Outcome' : 'Reason (optional)' }}</label>
                        <textarea id="call-{{ $c->id }}-out" name="outcome" rows="2" maxlength="2000" class="form-control mb-2"></textarea>
                        <div class="d-flex gap-2 justify-content-end">
                            <button name="action" value="cancel" class="btn btn-sm btn-light"><i class="bi bi-x-lg"></i>Cancel call</button>
                            @if (($c->vsk_joined_at || $c->crcc_joined_at) && ! $c->ended_at)<button name="action" value="end" class="btn btn-sm btn-light" formnovalidate><i class="bi bi-stopwatch"></i>End call</button>@endif
                            @if ($mine)<button name="action" value="complete" class="btn btn-sm btn-primary"><i class="bi bi-check2"></i>Mark completed</button>@endif
                        </div>
                    </form>
                </div>
            </div>
        @empty
            <div class="card mb-3"><x-empty-state icon="bi-camera-video" :title="$filters['on'] || $filters['up'] !== 'all' ? 'No upcoming calls match the filters' : 'No upcoming calls'" /></div>
        @endforelse
    </div>

    {{-- 14-12-2026 (round 21): the past calls and their pager are one filter region (loaded in place) --}}
    <div id="calls-past-wrap" data-filter-region data-filter-results>
    <section class="card vcr-list vcl-list mt-4" id="calls-past">
        <div class="vsk-panel-head"><span class="vsk-ph-ic is-violet" aria-hidden="true"><i class="bi bi-clock-history"></i></span><h3>Past calls</h3><span class="vsk-count">{{ $past->total() }}</span>
            <nav class="vsk-ts-tabs vsk-calls-tabs" aria-label="Show">
                @foreach (\App\Http\Controllers\VskCallController::PAST_TABS as $tk => $tl)
                    <a href="{{ request()->fullUrlWithQuery(['st' => $tk === 'all' ? null : $tk, 'page' => null]) }}#calls-past" class="vsk-ts-tab t-{{ $tk }} {{ $filters['st'] === $tk ? 'is-active' : '' }}" data-st="{{ $tk }}" @if ($filters['st'] === $tk) aria-current="true" @endif>{{ $tl }}<b>{{ $pastCounts[$tk] ?? 0 }}</b></a>
                @endforeach
            </nav></div>
        @if ($past->isNotEmpty())@include('vsk.partials.call-row-head')@endif
        @forelse ($past as $c)
            @include('vsk.partials.call-row', ['c' => $c, 'me' => $me])
        @empty
            <x-empty-state icon="bi-clock-history" :title="$filters['on'] || $filters['st'] !== 'all' ? 'No past calls match the filters' : 'No past calls'" />
        @endforelse
    </section>
    <div class="mt-3">{{ $past->links() }}</div>
    </div>
    @include('vsk.partials.reschedule-modal')
    @if ($choices->isNotEmpty())@include('vsk.partials.schedule-modal', ['choices' => $choices, 'pick' => true, 'todaySchools' => $todayLists])@endif
</x-layouts.app>
