{{-- 09-12-2026: Video Calls (VSK ↔ CRCC, Google Meet or Jitsi Meet): upcoming with Join, past with the outcome; the other person's type and name --}}
@php $me = auth()->user(); $isVsk = $me->level->isVsk(); @endphp
<x-layouts.app title="Video Calls">
    @if ($isVsk)
        <x-slot:actions><a href="{{ route('vsk.desk') }}" class="btn btn-soft-primary"><i class="bi bi-headset"></i>VSK Desk</a></x-slot:actions>
    @endif

    @include('vsk.partials.call-errors')
    <div class="alert alert-light border text-sm mb-3">
        <i class="bi bi-info-circle me-1"></i>Calls open in Jitsi Meet or Google Meet, in the browser, from {{ \App\Models\VskCall::JOIN_EARLY_MINUTES }} minutes before the time.
        Jitsi calls open straight in (no sign-in) in low-bandwidth mode. <b>Weak network?</b> Turn the camera off: voice needs very little data. In Google Meet also ⋮ → Settings → Video → Send / Receive resolution: Standard (360p) or Audio only.
        @if ($isVsk) To book a call, use <a href="{{ route('vsk.desk') }}">VSK Desk</a> or an inspection report.@endif
    </div>

    @if (! $isVsk)
        <div class="card mb-3">
            <div class="card-header"><i class="bi bi-calendar-plus me-2 text-primary"></i>Book a video call with VSK</div>
            <div class="card-body">
                @forelse ($vskUsers as $v)
                    <div class="d-flex align-items-center gap-2 mb-2"><x-user-avatar :user="$v" /><x-call-party :user="$v" class="text-sm" /></div>
                    @include('vsk.partials.schedule-form', ['with' => $v, 'fid' => 'vsku-'.$v->id])
                    @if (! $loop->last)<hr>@endif
                @empty
                    <div class="text-sm text-secondary">No VSK user is assigned to your district yet.</div>
                @endforelse
            </div>
        </div>
    @endif

    {{-- 09-12-2026: refreshed in the background by vsk-calls.js when today's calls change; calls open now first --}}
    <div id="calls-upcoming" data-calls-live>
    <div class="card mb-3">
        <div class="card-header"><i class="bi bi-camera-video me-2 text-primary"></i>Upcoming calls <span class="text-xs text-secondary fw-normal ms-1"><i class="bi bi-arrow-repeat"></i> updates by itself</span></div>
        <div class="list-card">
            @forelse ($upcoming as $c)
                @php
                    $other = $c->otherParty($me);
                    // 09-12-2026: highlight live (joinable now), today, and overdue (still open an hour after its time)
                    $state = $c->isLive() ? 'live' : ($c->isOverdue() ? 'overdue' : ($c->scheduled_at->isToday() ? 'today' : null));
                @endphp
                <div class="list-item flex-wrap {{ $state ? 'call-'.$state : '' }}">
                    @if ($other)<x-user-avatar :user="$other" />@endif
                    <div class="flex-grow-1 min-w-0">
                        <div><x-call-party :user="$other" :cluster="$c->vsk_user_id === $me->id ? $c->crcc?->currentJurisdiction?->cluster?->label : null" /></div>
                        <div class="d-flex flex-wrap gap-1 my-1">
                            @if ($state === 'live')<span class="call-chip is-live"><span class="call-dot"></span>Live now</span>@endif
                            @if ($state === 'today')<span class="call-chip is-today"><i class="bi bi-calendar-day"></i>Today {{ $c->scheduled_at->format('H:i') }}</span>@endif
                            @if ($state === 'overdue')<span class="call-chip is-overdue"><i class="bi bi-exclamation-triangle"></i>Missed? Mark completed or cancel</span>@endif
                            <span class="call-chip is-today"><i class="bi {{ $c->platformIcon() }}"></i>{{ $c->platformLabel() }}</span>
                        </div>
                        <div class="text-xs text-secondary"><i class="bi bi-clock me-1"></i>{{ $c->scheduled_at->format('d-m-Y H:i') }}
                            @if ($c->inspection) · <a href="{{ route('inspections.show', $c->inspection) }}">{{ $c->inspection->school?->name }} ({{ $c->inspection->inspection_date?->format('d-m-Y') }})</a>
                                @if ($isVsk) · <a href="{{ route('verifications.edit', ['inspection' => $c->inspection, 'call' => $c->getRouteKey()]) }}"><i class="bi bi-patch-check"></i> Verify</a>@endif
                            @endif</div>
                        @if ($c->agenda)<div class="text-sm mt-1">{{ $c->agenda }}</div>@endif
                    </div>
                    <div class="d-flex flex-wrap gap-2">
                        @if ($c->canJoinNow())
                            <a href="{{ route('vsk-calls.join', $c) }}" target="_blank" rel="noopener" class="btn btn-sm btn-success" data-no-loader><i class="bi bi-camera-video"></i>Join</a>
                        @else
                            <span class="btn btn-sm btn-light disabled" aria-disabled="true"><i class="bi bi-hourglass"></i>Opens {{ $c->scheduled_at->copy()->subMinutes(\App\Models\VskCall::JOIN_EARLY_MINUTES)->format('d-m H:i') }}</span>
                        @endif
                        @if ($c->vsk_user_id === $me->id && $c->crcc)
                            <a href="tel:+91{{ $c->crcc->mobile }}" class="btn btn-sm btn-soft-success" data-no-loader><i class="bi bi-telephone"></i>Call</a>
                        @endif
                        <button type="button" class="btn btn-sm btn-light" data-bs-toggle="collapse" data-bs-target="#call-{{ $c->id }}" aria-expanded="false" aria-controls="call-{{ $c->id }}"><i class="bi bi-check2-square"></i>{{ $c->vsk_user_id === $me->id ? 'Complete / cancel' : 'Cancel' }}</button>
                    </div>
                    <div class="collapse w-100" id="call-{{ $c->id }}">
                        <form method="POST" action="{{ route('vsk-calls.update', $c) }}" class="pt-2">
                            @csrf @method('PATCH')
                            <label class="form-label text-sm mb-1" for="call-{{ $c->id }}-out">{{ $c->vsk_user_id === $me->id ? 'Outcome (what was discussed and agreed)' : 'Reason (optional)' }}</label>
                            <textarea id="call-{{ $c->id }}-out" name="outcome" rows="2" maxlength="2000" class="form-control mb-2"></textarea>
                            <div class="d-flex gap-2 justify-content-end">
                                <button name="action" value="cancel" class="btn btn-sm btn-light"><i class="bi bi-x-lg"></i>Cancel call</button>
                                @if ($c->vsk_user_id === $me->id)<button name="action" value="complete" class="btn btn-sm btn-primary"><i class="bi bi-check2"></i>Mark completed</button>@endif
                            </div>
                        </form>
                    </div>
                </div>
            @empty
                <x-empty-state icon="bi-camera-video" title="No upcoming calls" />
            @endforelse
        </div>
    </div>
    </div>

    <div class="card">
        <div class="card-header"><i class="bi bi-clock-history me-2 text-primary"></i>Past calls</div>
        <div class="list-card">
            @forelse ($past as $c)
                @php $other = $c->otherParty($me); @endphp
                <div class="list-item">
                    @if ($other)<x-user-avatar :user="$other" />@endif
                    <div class="flex-grow-1 min-w-0">
                        <div><x-call-party :user="$other" /> <span class="text-xs text-secondary fw-normal">· {{ $c->scheduled_at->format('d-m-Y H:i') }} · <i class="bi {{ $c->platformIcon() }}"></i> {{ $c->platformLabel() }}</span></div>
                        @if ($c->inspection)<div class="text-xs"><a href="{{ route('inspections.show', $c->inspection) }}">{{ $c->inspection->school?->name }}</a>
                            @if ($isVsk && $c->status === \App\Models\VskCall::COMPLETED) · <a href="{{ route('verifications.edit', ['inspection' => $c->inspection, 'call' => $c->getRouteKey()]) }}"><i class="bi bi-patch-check"></i> Verify</a>@endif</div>@endif
                        @if ($c->outcome)<div class="text-sm mt-1">{{ $c->outcome }}</div>@endif
                    </div>
                    <span class="badge-soft {{ $c->status === 'completed' ? 'badge-soft-success' : 'badge-soft-secondary' }}">{{ \App\Models\VskCall::STATUSES[$c->status] ?? $c->status }}</span>
                </div>
            @empty
                <x-empty-state icon="bi-clock-history" title="No past calls" />
            @endforelse
        </div>
    </div>
    <div class="mt-3">{{ $past->links() }}</div>
</x-layouts.app>
