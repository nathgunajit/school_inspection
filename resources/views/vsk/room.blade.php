{{--
    10-12-2026 (user request "VSK: video frame on one side, the inspection and verification form on the other"): the Call
    room (VskCallController::room) for a call not about a submitted inspection (that one opens the verify form with the
    call beside it). One side: the call (vsk/partials/call-pane: inside the page when the server allows it, else its own
    window). Other side: the CRCC's inspection being filled now (read only, refreshed every 30 s; once submitted the page
    moves to the verify form) or, without an inspection, the school and the CRCC's Today's Schools.
    10-12-2026 (later, user request "video call on one side, a query form on the other during the inspection"): that side
    has two tabs, Questions (the call checklist, vsk/partials/call-checklist, autosaved) and Inspection / School. The
    checklist is outside #room-live, so the 30 s refresh never wipes what was typed.
    11-12-2026 (round 15): no Phone button (video calls only); Finish opens by itself when the call is hung up in Jitsi, and
    its End / Completed / Cancel call hang Jitsi up first (call-frame.js, [data-call-end], [data-call-finish-open]).
--}}
@php
    $me = auth()->user();
    $crcc = $call->crcc;
    $school = $call->school ?? $call->inspection?->school;
    $statusTone = ['pending' => 'is-pending', 'visited' => 'is-visited', 'skipped' => 'is-skipped'];
@endphp
<x-layouts.app title="Call room" :back="route('vsk-calls.index')">
    {{-- 14-12-2026 (round 22): the outcome / call errors (Finish opens again on a missing outcome) --}}
    @include('vsk.partials.call-errors')
    {{-- Call bar --}}
    {{-- 16-12-2026 (round 56): call-frame.js sets the title to "Call ended with" and hides End call after a hang-up --}}
    <div class="vf-callbar" data-callbar>
        <span class="call-dot" aria-hidden="true"></span>
        <div class="min-w-0 flex-grow-1">
            <div class="fw-semibold text-truncate"><span data-callbar-title>On call with</span> <x-call-party :user="$crcc" :online="$online" /></div>
            <div class="text-xs vf-callbar-sub"><i class="bi {{ $call->platformIcon() }}"></i> {{ $call->platformLabel() }} · {{ \App\Support\CallTime::label($call->scheduled_at) }} · {{ $call->subjectLabel() }}</div>
        </div>
        <div class="d-flex flex-wrap gap-2">
            <x-near-chip :near="$near" />
            <a href="{{ route('vsk-calls.join', $call) }}" target="_blank" rel="noopener" class="btn btn-sm btn-success d-lg-none" data-no-loader><i class="bi bi-camera-video"></i>Open call</a>
            @include('vsk.partials.call-share', ['call' => $call, 'me' => $me])
            <button type="button" class="btn btn-sm btn-warning" data-bs-toggle="collapse" data-bs-target="#room-finish" aria-controls="room-finish"><i class="bi bi-camera-video-off"></i>Finish call</button>
        </div>
        <div class="collapse w-100 {{ $errors->has('outcome') ? 'show' : '' }}" id="room-finish" data-call-finish-open>
            <form method="POST" action="{{ route('vsk-calls.update', $call) }}" class="d-flex flex-wrap gap-2 pt-2" data-call-end>
                @csrf @method('PATCH')
                {{-- 14-12-2026 (round 22): End stays here, Completed / Cancel go to Video Calls (VskCallController::afterFinish) --}}
                <input type="hidden" name="return" value="room">
                <label class="visually-hidden" for="room-outcome">Outcome</label>
                <input id="room-outcome" name="outcome" maxlength="2000" class="form-control flex-grow-1" style="min-width: 14rem" placeholder="Outcome: what was discussed and agreed">
                {{-- 10-12-2026: End call stops the time on the call; the call stays open for the outcome --}}
                <button name="action" value="end" class="btn btn-outline-light" formnovalidate data-call-end-btn @if ($call->ended_at) hidden @endif><i class="bi bi-stopwatch"></i>End call</button>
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
                // 11-12-2026 (round 15): the side, the call frame (Jitsi IFrame API), Hide / Pop out / Rejoin and the hang-up
                // both ways are in resources/js/call-frame.js
                // the call checklist: saved a moment after each change (the whole list each time)
                const cl = document.querySelector('[data-call-checklist]');
                if (cl) {
                    const status = cl.querySelector('[data-cl-status]');
                    const count = cl.querySelector('[data-cl-count]');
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
                    // 14-12-2026 (round 33, user request "Ask the CRCC form more attractive"): the card takes its answer's
                    // colour (is-a-yes / is-a-no / is-a-na) and the ring in the head fills
                    const total = () => Math.max(1, Number(cl.querySelector('[data-cl-total]')?.textContent) || 1);
                    const progress = () => {
                        const done = cl.querySelectorAll('input[type="radio"]:checked').length;
                        count.textContent = done;
                        // 15-12-2026 (round 34): the "n / m" of each question group
                        cl.querySelectorAll('[data-cl-group]').forEach((g) => {
                            const items = cl.querySelectorAll(`[data-cl-in="${g.dataset.clGroup}"]`);
                            const n = [...items].filter((it) => it.querySelector('input[type="radio"]:checked')).length;
                            const out = g.querySelector('[data-cl-group-n]');
                            if (out) { out.firstElementChild.textContent = n; out.classList.toggle('is-full', n === items.length); }
                        });
                        const ring = cl.querySelector('[data-cl-ring]');
                        const val = cl.querySelector('[data-cl-ring-val]');
                        if (ring && val) {
                            const c = Number(ring.dataset.circ) || 125.66;
                            val.setAttribute('stroke-dashoffset', String(c * (1 - done / total())));
                            ring.setAttribute('aria-label', done + ' of ' + total() + ' answered');
                            ring.classList.toggle('is-full', done >= total());
                        }
                    };
                    const paint = (item, value) => {
                        item.classList.add('is-answered');
                        item.classList.remove('is-a-yes', 'is-a-no', 'is-a-na');
                        item.classList.add('is-a-' + value);
                    };
                    cl.addEventListener('change', (e) => {
                        const item = e.target.closest('[data-cl-item]');
                        if (item && e.target.type === 'radio') {
                            paint(item, e.target.value);
                            progress();
                        }
                        later(e.target.type === 'radio' ? 300 : 800);
                    });
                    const unanswered = () => [...cl.querySelectorAll('[data-cl-item]')].filter((it) => !it.querySelector('input[type="radio"]:checked'));
                    cl.querySelector('[data-cl-all-yes]')?.addEventListener('click', () => {
                        const left = unanswered();
                        if (!left.length) { window.toast?.('Every question is answered.', 'info'); return; }
                        left.forEach((it) => {
                            const yes = it.querySelector('input[type="radio"][value="yes"]');
                            if (yes) { yes.checked = true; paint(it, 'yes'); }
                        });
                        progress();
                        later(300); // one save for all of them
                    });
                    cl.querySelector('[data-cl-next]')?.addEventListener('click', () => {
                        const next = unanswered()[0];
                        if (!next) { window.toast?.('Every question is answered.', 'info'); return; }
                        next.scrollIntoView({ behavior: 'smooth', block: 'center' });
                        next.classList.add('is-flash');
                        setTimeout(() => next.classList.remove('is-flash'), 1200);
                        next.querySelector('input[type="radio"]')?.focus({ preventScroll: true });
                    });
                    cl.addEventListener('input', (e) => { if (e.target.matches('.call-cl-remark')) later(1500); });
                    // 14-12-2026 (round 22): the remark is off until its Remark button is pressed; pressed again, the remark is removed
                    cl.addEventListener('click', (e) => {
                        const t = e.target.closest('[data-cl-remark-toggle]');
                        if (!t) return;
                        const box = document.getElementById(t.getAttribute('aria-controls'));
                        const input = box?.querySelector('input');
                        if (!box || !input) return;
                        const on = t.getAttribute('aria-expanded') !== 'true';
                        t.setAttribute('aria-expanded', on ? 'true' : 'false');
                        t.classList.toggle('is-on', on);
                        t.title = on ? 'Remove the remark' : 'Add a remark';
                        box.hidden = !on;
                        input.disabled = !on;
                        if (on) { input.focus(); return; }
                        if (input.value.trim() !== '') { input.value = ''; later(300); }
                    });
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
