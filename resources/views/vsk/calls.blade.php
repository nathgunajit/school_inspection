{{--
    09-12-2026: Video Calls (VSK ↔ CRCC, Google Meet or Jitsi Meet): upcoming with Join, past with the outcome.
    10-12-2026 (user request "video call page more attractive, clean and elegant, no unnecessary text"; "upcoming call
    timing displayed properly"; "reschedule icon"; "online and within 100 m: highlight"): upcoming calls as cards with a
    big time block (<x-call-time>: "Today · 3:30 PM · in 25 min"), the other person, what the call is about, one main
    action (Join & verify → Call room for the VSK, Join for the CRCC), Reschedule, and More (send link, complete / cancel).
    #calls-upcoming[data-calls-live] is refreshed by vsk-calls.js.
--}}
@php $me = auth()->user(); $isVsk = $me->level->isVsk(); @endphp
<x-layouts.app title="Video Calls" icon="bi-camera-video">
    <x-slot:actions>
        @if ($isVsk)
            @can('view_reports')<a href="{{ route('reports.vsk-calls') }}" class="btn btn-light"><i class="bi bi-clipboard2-data"></i><span class="d-none d-sm-inline">Call Report</span></a>@endcan
            <a href="{{ route('vsk.desk') }}" class="btn btn-soft-primary"><i class="bi bi-headset"></i><span class="d-none d-sm-inline">VSK Desk</span></a>
        @endif
    </x-slot:actions>

    @include('vsk.partials.call-errors')
    @unless ($isVsk)
        {{-- 09-12-2026 (user request "VSK user books a call, not the CRCC"): the CRCC joins and cancels, never schedules --}}
        <div class="alert alert-primary text-sm py-2 mb-3" id="calls-crcc-info"><i class="bi bi-headset me-1"></i>Your <b>VSK</b> schedules the calls. Join here when the call opens.</div>
    @endunless
    <p class="text-sm text-secondary mb-3"><i class="bi bi-info-circle me-1"></i>Join opens {{ \App\Models\VskCall::JOIN_EARLY_MINUTES }} min before the time.
        <button type="button" class="btn btn-link btn-sm p-0 align-baseline" data-bs-toggle="collapse" data-bs-target="#calls-weak" aria-expanded="false" aria-controls="calls-weak">Weak network?</button></p>
    <div class="collapse" id="calls-weak"><div class="text-sm text-secondary border rounded-3 p-2 mb-3">Turn the camera off: voice needs very little data. Google Meet: ⋮ → Settings → Video → Standard (360p) or Audio only.</div></div>

    <div id="calls-upcoming" data-calls-live>
        <div class="d-flex align-items-center gap-2 mb-2">
            <h2 class="h6 fw-bold mb-0"><i class="bi bi-camera-video text-primary me-1"></i>Upcoming</h2>
            <span class="badge rounded-pill text-bg-light border">{{ $upcoming->count() }}</span>
        </div>
        @forelse ($upcoming as $c)
            @php
                $other = $c->otherParty($me);
                $mine = $c->vsk_user_id === $me->id;
                $state = $c->isLive() ? 'live' : ($c->isOverdue() ? 'overdue' : ($c->scheduled_at->isToday() ? 'today' : null));
                $school = $c->school ?? $c->inspection?->school;
                $cNear = $near[$c->crcc_user_id] ?? null;
            @endphp
            <div class="call-card {{ $state ? 'call-'.$state : '' }} {{ $cNear ? 'is-near' : '' }}">
                <x-call-time :at="$c->scheduled_at" :block="true" />
                <div class="call-card-main min-w-0">
                    {{-- 10-12-2026 (user request "remove the line 'For school inspection review' / 'School visit'; the school above,
                         more attractive"): the school is the card's title; a typed agenda is the only extra line --}}
                    <div class="call-card-school {{ $school ? '' : 'is-general' }}">
                        <span class="call-card-school-ic"><i class="bi {{ $school ? 'bi-building' : 'bi-chat-dots' }}"></i></span>
                        <span class="text-truncate">{{ $school?->name ?? 'General call' }}</span>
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
                    </div>
                    @if ($agenda = $c->customAgenda())<div class="call-card-agenda text-truncate"><i class="bi bi-chat-left-text"></i>{{ $agenda }}</div>@endif
                </div>
                <div class="call-card-actions">
                    @if ($c->canJoinNow() && $isVsk && $mine)
                        <a href="{{ route('vsk-calls.room', $c) }}" @unless ($c->canEmbed()) data-call-side="{{ route('vsk-calls.join', $c) }}" @endunless class="btn {{ $cNear ? 'btn-call-near' : 'btn-success' }}"><i class="bi bi-layout-split"></i>{{ $c->inspection_id ? 'Join & verify' : 'Join' }}</a>
                    @elseif ($c->canJoinNow())
                        <a href="{{ route('vsk-calls.join', $c) }}" target="_blank" rel="noopener" class="btn btn-success" data-no-loader><i class="bi bi-camera-video"></i>Join</a>
                    @else
                        <span class="btn btn-light disabled" aria-disabled="true"><i class="bi bi-hourglass"></i>Opens {{ \App\Support\CallTime::clock($c->scheduled_at->copy()->subMinutes(\App\Models\VskCall::JOIN_EARLY_MINUTES)) }}</span>
                    @endif
                    @include('vsk.partials.resched-button', ['call' => $c, 'other' => $mine ? $c->crcc : $c->vsk])
                    <div class="dropdown">
                        <button type="button" class="btn btn-sm btn-light" data-bs-toggle="dropdown" aria-expanded="false" aria-label="More"><i class="bi bi-three-dots"></i></button>
                        <div class="dropdown-menu dropdown-menu-end">
                            @if ($mine && $c->crcc)<a href="tel:+91{{ $c->crcc->mobile }}" class="dropdown-item" data-no-loader><i class="bi bi-telephone me-2"></i>Phone</a>@endif
                            @if ($mine && ($to = $c->otherParty($me))?->mobile)<a href="{{ $c->whatsappUrl($to, $me) }}" target="_blank" rel="noopener" class="dropdown-item" data-no-loader><i class="bi bi-whatsapp me-2"></i>Send link</a>@endif
                            @if ($c->inspection)<a href="{{ route('inspections.show', $c->inspection) }}" class="dropdown-item"><i class="bi bi-file-earmark-text me-2"></i>Inspection report</a>@endif
                            <button type="button" class="dropdown-item" data-bs-toggle="collapse" data-bs-target="#call-{{ $c->id }}" aria-controls="call-{{ $c->id }}"><i class="bi bi-check2-square me-2"></i>{{ $mine ? 'Complete / cancel' : 'Cancel' }}</button>
                        </div>
                    </div>
                </div>
                <div class="collapse w-100" id="call-{{ $c->id }}">
                    <form method="POST" action="{{ route('vsk-calls.update', $c) }}" class="pt-2">
                        @csrf @method('PATCH')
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
            <div class="card mb-3"><x-empty-state icon="bi-camera-video" title="No upcoming calls" /></div>
        @endforelse
    </div>

    <div class="card mt-4">
        <div class="card-header"><i class="bi bi-clock-history me-2 text-primary"></i>Past calls</div>
        <div class="list-card">
            @forelse ($past as $c)
                @php $other = $c->otherParty($me); $school = $c->school ?? $c->inspection?->school; @endphp
                <div class="list-item call-past">
                    @if ($other)<x-user-avatar :user="$other" />@endif
                    <div class="flex-grow-1 min-w-0">
                        <div class="call-past-school text-truncate">@if ($school && $c->inspection)<a href="{{ route('inspections.show', $c->inspection) }}">{{ $school->name }}</a>@else{{ $school?->name ?? 'General call' }}@endif</div>
                        <div class="d-flex flex-wrap align-items-center gap-2"><x-call-party :user="$other" /><x-call-time :at="$c->scheduled_at" :open="false" class="text-xs" /></div>
                        <div class="text-xs text-secondary text-truncate">{{ $c->stage ? $c->subjectLabel() : ($school ? 'School visit' : 'General call') }}
                            @if ($isVsk && $c->inspection && $c->status === \App\Models\VskCall::COMPLETED) · <a href="{{ route('verifications.edit', ['inspection' => $c->inspection, 'call' => $c->getRouteKey()]) }}"><i class="bi bi-patch-check"></i> Verify</a>@endif</div>
                        @if ($agenda = $c->customAgenda())<div class="text-xs text-secondary text-truncate"><i class="bi bi-chat-left-text"></i> {{ $agenda }}</div>@endif
                        @if ($c->outcome)<div class="text-sm mt-1">{{ $c->outcome }}</div>@endif
                        {{-- 10-12-2026: the call checklist the VSK user filled during the call --}}
                        @if ($clSum = \App\Verification\CallChecklist::summary($c->checklist))
                            <details class="call-cl-done">
                                <summary><i class="bi bi-ui-checks"></i>Checklist · {{ $clSum }}</summary>
                                <ul>
                                    @foreach (\App\Verification\CallChecklist::clean($c->checklist) as $code => $row)
                                        <li><span class="call-cl-a is-{{ $row['a'] ?? 'none' }}">{{ \App\Verification\CallChecklist::ANSWERS[$row['a']] ?? '—' }}</span>
                                            {{ \App\Verification\CallChecklist::QUESTIONS[$code][0] }}@if ($row['r'] !== '')<em>{{ $row['r'] }}</em>@endif</li>
                                    @endforeach
                                </ul>
                            </details>
                        @endif
                    </div>
                    @if ($c->duration_seconds !== null)<span class="text-xs text-secondary text-nowrap"><i class="bi bi-stopwatch"></i> {{ \App\Support\CallTime::duration($c->duration_seconds) }}</span>@endif
                    <span class="badge-soft {{ $c->status === 'completed' ? 'badge-soft-success' : 'badge-soft-secondary' }}">{{ \App\Models\VskCall::STATUSES[$c->status] ?? $c->status }}</span>
                </div>
            @empty
                <x-empty-state icon="bi-clock-history" title="No past calls" />
            @endforelse
        </div>
    </div>
    <div class="mt-3">{{ $past->links() }}</div>
    @include('vsk.partials.reschedule-modal')
</x-layouts.app>
