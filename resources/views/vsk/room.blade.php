{{--
    10-12-2026 (user request "VSK: video frame on one side, the inspection and verification form on the other"): the Call
    room (VskCallController::room) for a call not about a submitted inspection (that one opens the verify form with the
    call beside it). One side: the call (vsk/partials/call-pane: inside the page when the server allows it, else its own
    window). Other side: the CRCC's inspection being filled now (read only, refreshed every 30 s; once submitted the page
    moves to the verify form) or, without an inspection, the school and the CRCC's Today's Schools.
    10-12-2026 (later, user request "video call on one side, a query form on the other during the inspection"): that side
    has two tabs, Questions (the call checklist, vsk/partials/call-checklist, autosaved) and Inspection / School. The
    checklist is outside #room-live, so the 30 s refresh never wipes what was typed.
--}}
@php
    $me = auth()->user();
    $crcc = $call->crcc;
    $school = $call->school ?? $call->inspection?->school;
    $statusTone = ['pending' => 'is-pending', 'visited' => 'is-visited', 'skipped' => 'is-skipped'];
@endphp
<x-layouts.app title="Call room" :back="route('vsk-calls.index')">
    {{-- Call bar --}}
    <div class="vf-callbar">
        <span class="call-dot" aria-hidden="true"></span>
        <div class="min-w-0 flex-grow-1">
            <div class="fw-semibold text-truncate">On call with <x-call-party :user="$crcc" :online="$online" /></div>
            <div class="text-xs vf-callbar-sub"><i class="bi {{ $call->platformIcon() }}"></i> {{ $call->platformLabel() }} · {{ \App\Support\CallTime::label($call->scheduled_at) }} · {{ $call->subjectLabel() }}</div>
        </div>
        <div class="d-flex flex-wrap gap-2">
            <x-near-chip :near="$near" />
            <a href="{{ route('vsk-calls.join', $call) }}" target="_blank" rel="noopener" class="btn btn-sm btn-success d-lg-none" data-no-loader><i class="bi bi-camera-video"></i>Open call</a>
            @if ($crcc?->mobile)<a href="tel:+91{{ $crcc->mobile }}" class="btn btn-sm btn-light" data-no-loader><i class="bi bi-telephone"></i><span class="d-none d-sm-inline">Phone</span></a>@endif
            @include('vsk.partials.call-share', ['call' => $call, 'me' => $me])
            <button type="button" class="btn btn-sm btn-warning" data-bs-toggle="collapse" data-bs-target="#room-finish" aria-controls="room-finish"><i class="bi bi-telephone-x"></i>Finish call</button>
        </div>
        <div class="collapse w-100" id="room-finish">
            <form method="POST" action="{{ route('vsk-calls.update', $call) }}" class="d-flex flex-wrap gap-2 pt-2">
                @csrf @method('PATCH')
                <label class="visually-hidden" for="room-outcome">Outcome</label>
                <input id="room-outcome" name="outcome" maxlength="2000" class="form-control flex-grow-1" style="min-width: 14rem" placeholder="Outcome: what was discussed and agreed">
                {{-- 10-12-2026: End call stops the time on the call; the call stays open for the outcome --}}
                @unless ($call->ended_at)<button name="action" value="end" class="btn btn-outline-light" formnovalidate><i class="bi bi-stopwatch"></i>End call</button>@endunless
                <button name="action" value="complete" class="btn btn-light"><i class="bi bi-check2"></i>Completed</button>
                <button name="action" value="cancel" class="btn btn-outline-light"><i class="bi bi-x-lg"></i>Cancel call</button>
            </form>
        </div>
    </div>

    <div class="vf-split" data-vf-split data-room>
        <div class="vf-page room-side">
            <ul class="nav room-tabs mb-3" role="tablist">
                <li class="nav-item" role="presentation"><button type="button" class="nav-link active" id="room-tab-q" data-bs-toggle="tab" data-bs-target="#room-q" role="tab" aria-controls="room-q" aria-selected="true"><i class="bi bi-ui-checks"></i>Questions</button></li>
                <li class="nav-item" role="presentation"><button type="button" class="nav-link" id="room-tab-live" data-bs-toggle="tab" data-bs-target="#room-live" role="tab" aria-controls="room-live" aria-selected="false">
                    <i class="bi {{ $report ? 'bi-binoculars' : 'bi-building' }}"></i>{{ $report ? 'Inspection' : 'School' }}@if ($report)<span class="room-tab-live" aria-hidden="true"></span>@endif</button></li>
            </ul>
            <div class="tab-content">
            <div class="tab-pane fade show active" id="room-q" role="tabpanel" aria-labelledby="room-tab-q">
                @include('vsk.partials.call-checklist', ['call' => $call])
            </div>
            <div class="tab-pane fade" id="room-live" role="tabpanel" aria-labelledby="room-tab-live" @if ($report) data-room-refresh @endif>
            @if ($report)
                @php
                    extract($report, EXTR_SKIP);
                    $photos = collect(); $suggestions = $inspection->remarks->where('type', 'suggestion')->pluck('body')->filter()->values();
                @endphp
                <section class="room-head mb-3">
                    <span class="room-head-ico"><i class="bi bi-binoculars"></i></span>
                    <div class="min-w-0 flex-grow-1">
                        <div class="fw-bold text-truncate">{{ $inspection->school?->name }} <span class="text-secondary fw-normal text-sm">({{ $inspection->school?->udise_code }})</span></div>
                        <div class="text-xs text-secondary">Being inspected now · {{ (int) $inspection->completion_pct }}% filled · updated {{ \App\Support\CallTime::clock($inspection->updated_at) }}</div>
                    </div>
                    <span class="badge-soft badge-soft-warning"><i class="bi bi-hourglass-split"></i> Verification after submission</span>
                </section>
                <div class="progress room-progress mb-3" role="progressbar" aria-label="Filled"><div class="progress-bar bg-success" style="width: {{ (int) $inspection->completion_pct }}%"></div></div>
                @foreach ($steps as $n => $st)
                    <section class="card rp-card mb-3">
                        <div class="rp-card-head"><span class="rp-card-icon"><i class="bi {{ $st['icon'] }}"></i></span><h3><small>Step {{ $st['no'] }}</small>{{ $st['title'] }}</h3></div>
                        <div class="rp-card-body">@include('inspections.partials.step-answers', ['skipBasic' => true, 'remarks' => $remarks, 'public' => true])</div>
                    </section>
                @endforeach
            @else
                <section class="room-head mb-3">
                    <span class="room-head-ico"><i class="bi {{ $school ? 'bi-building' : 'bi-chat-dots' }}"></i></span>
                    <div class="min-w-0 flex-grow-1">
                        <div class="fw-bold text-truncate">{{ $school ? $school->name : 'General call' }} @if ($school)<span class="text-secondary fw-normal text-sm">({{ $school->udise_code }})</span>@endif</div>
                        <div class="text-xs text-secondary">{{ $crcc?->currentJurisdiction?->cluster?->label }}</div>
                    </div>
                </section>
                @if ($call->agenda)<div class="card mb-3"><div class="card-body text-sm"><b>Agenda</b> · {{ $call->agenda }}</div></div>@endif
                <div class="card vsk-panel">
                    <div class="card-header"><i class="bi bi-signpost-split text-success me-2"></i>{{ $crcc?->name }}'s Today's Schools</div>
                    @if ($today->isEmpty())
                        <div class="card-body text-sm text-secondary">No list today.</div>
                    @else
                        <ul class="vsk-ts-list p-3 m-0">
                            @foreach ($today as $row)
                                <li class="{{ $row->school_id === $call->school_id ? 'is-current' : '' }}">
                                    <span class="ts-dot {{ $statusTone[$row->status] ?? '' }}" aria-hidden="true"></span>
                                    <span class="min-w-0 flex-grow-1 text-truncate">{{ $row->school?->name }}</span>
                                    <span class="ts-status {{ $statusTone[$row->status] ?? '' }}">{{ ucfirst($row->status) }}</span>
                                </li>
                            @endforeach
                        </ul>
                    @endif
                </div>
            @endif
            </div>
            </div>
        </div>
        @include('vsk.partials.call-pane', ['call' => $call, 'other' => $crcc])
    </div>

    @push('scripts')
        <script>
            (() => {
                const split = document.querySelector('[data-room]');
                if (!split) return;
                // the side of the call (shared with the verify form), the call inside on a wide screen
                let side = 'right';
                try { side = localStorage.getItem('vf-call-side') === 'left' ? 'left' : 'right'; } catch { /* private mode */ }
                const place = () => split.classList.toggle('is-call-left', side === 'left');
                place();
                split.querySelector('[data-vf-swap]')?.addEventListener('click', () => {
                    side = side === 'left' ? 'right' : 'left';
                    try { localStorage.setItem('vf-call-side', side); } catch { /* private mode */ }
                    place();
                });
                const frame = split.querySelector('.vf-call-frame');
                const panel = split.querySelector('[data-vf-call-panel]');
                const showBtn = split.querySelector('[data-vf-show]');
                const wide = window.matchMedia('(min-width: 992px)');
                const load = () => { if (frame && wide.matches && !frame.getAttribute('src')) frame.src = frame.dataset.src; };
                load();
                wide.addEventListener?.('change', load);
                const setHidden = (h) => { panel.hidden = h; if (showBtn) showBtn.hidden = !h; split.classList.toggle('is-call-hidden', h); };
                split.querySelector('[data-vf-hide]')?.addEventListener('click', () => setHidden(true));
                showBtn?.addEventListener('click', () => setHidden(false));
                split.querySelector('[data-vf-popout]')?.addEventListener('click', () => { frame?.removeAttribute('src'); setHidden(true); });
                // the call checklist: saved a moment after each change (the whole list each time)
                const cl = document.querySelector('[data-call-checklist]');
                if (cl) {
                    const status = cl.querySelector('[data-cl-status]');
                    const count = cl.querySelector('[data-cl-count]');
                    const tone = { yes: 'is-ok', no: 'is-bad', na: 'is-na' };
                    let timer = null;
                    const save = async () => {
                        status.textContent = 'Saving…';
                        try {
                            const res = await fetch(cl.action, { method: 'POST', body: new FormData(cl), credentials: 'same-origin',
                                headers: { Accept: 'application/json', 'X-Requested-With': 'XMLHttpRequest' } });
                            if (!res.ok) throw new Error(String(res.status));
                            const data = await res.json();
                            status.innerHTML = '<i class="bi bi-cloud-check"></i> Saved ' + data.saved_at;
                        } catch { status.textContent = 'Not saved: press Save'; }
                    };
                    const later = (ms) => { clearTimeout(timer); timer = setTimeout(save, ms); };
                    cl.addEventListener('change', (e) => {
                        const item = e.target.closest('[data-cl-item]');
                        if (item && e.target.type === 'radio') {
                            item.classList.remove('is-ok', 'is-bad', 'is-na');
                            item.classList.add(tone[e.target.value] || '');
                            count.textContent = cl.querySelectorAll('.btn-check:checked').length;
                        }
                        later(e.target.type === 'radio' ? 300 : 800);
                    });
                    cl.addEventListener('input', (e) => { if (e.target.matches('.call-cl-remark')) later(1500); });
                    cl.addEventListener('submit', (e) => { e.preventDefault(); clearTimeout(timer); save(); });
                }
                // the inspection being filled: refreshed every 30 s; once submitted the server sends the verify form
                const live = document.getElementById('room-live');
                if (live?.hasAttribute('data-room-refresh')) {
                    setInterval(async () => {
                        if (document.visibilityState !== 'visible') return;
                        try {
                            const res = await fetch(location.href, { headers: { Accept: 'text/html' }, cache: 'no-store', credentials: 'same-origin' });
                            if (res.redirected) { location.href = res.url; return; }
                            if (!res.ok) return;
                            const fresh = new DOMParser().parseFromString(await res.text(), 'text/html').getElementById('room-live');
                            if (fresh) live.innerHTML = fresh.innerHTML;
                        } catch { /* offline: next time */ }
                    }, 30000);
                }
            })();
        </script>
    @endpush
</x-layouts.app>
