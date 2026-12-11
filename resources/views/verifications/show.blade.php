{{-- 09-12-2026: a VSK Inspection Verification, read only (VerificationController::show). 10-12-2026: the class monitoring rows
     (verifications/partials/monitor-list); the item checks, questions and class ratings of the older form only when it has them. --}}
@php
    use App\Verification\VerificationDefinition as VD;
    $checks = $v->checks();
    $extra = $v->extraAnswers();
    $classAns = $v->classAnswers();
    $clsOk = collect($classAns)->where('rating', 'satisfactory')->count();
    $clsBad = collect($classAns)->where('rating', 'not_satisfactory')->count();
    $icon = ['correct' => ['bi-check-circle-fill', 'text-success'], 'incorrect' => ['bi-x-circle-fill', 'text-danger'], 'not_checked' => ['bi-dash-circle', 'text-secondary']];
@endphp
<x-layouts.app title="Inspection Verification">
    <section class="card rp-card mb-3">
        <div class="rp-card-head"><span class="rp-card-icon tone-green"><i class="bi bi-patch-check"></i></span>
            <h3><small>VSK</small>Inspection Verification</h3>
            @if ($v->isSubmitted())<span class="vf-result vf-result-{{ $v->result }}"><i class="bi {{ $v->resultIcon() }}"></i>{{ $v->resultLabel() }}</span>
            @else<span class="rp-count">Draft</span>@endif
        </div>
        <div class="rp-card-body">
            <div class="fw-semibold">{{ $inspection->school?->name }} <span class="text-secondary fw-normal text-sm">({{ $inspection->school?->udise_code }})</span></div>
            <div class="text-sm text-secondary">{{ $inspection->cluster?->label }} · {{ $inspection->block?->label }} · Inspected {{ $inspection->inspection_date?->format('d-m-Y') }}</div>
            <div class="d-flex flex-wrap gap-3 mt-2 text-sm">
                <span>CRCC: <x-call-party :user="$inspection->officer" /></span>
                <span>Verified by: <x-call-party :user="$v->author" /></span>
                @if ($v->submitted_at)<span class="text-secondary">on {{ $v->submitted_at->format('d-m-Y h:i A') }}</span>@endif
                @if ($v->call)<span class="text-secondary"><i class="bi {{ $v->call->platformIcon() }} me-1"></i>Video call {{ $v->call->scheduled_at->format('d-m-Y H:i') }}</span>@endif
            </div>
            <div class="d-flex flex-wrap gap-2 mt-2 text-sm">
                {{-- 09-12-2026: VER_14, the VSK's overall view --}}
                @if ($sat = VD::SATISFACTION[$extra['VER_14'] ?? ''] ?? null)
                    <span class="badge-soft {{ ['satisfactory' => 'badge-soft-success', 'needs_improvement' => 'badge-soft-warning', 'not_satisfactory' => 'badge-soft-danger'][$extra['VER_14']] }}"><i class="bi bi-emoji-smile me-1"></i>{{ $sat }}</span>
                @endif
                @if ($rows)<span class="badge-soft badge-soft-primary"><i class="bi bi-easel2 me-1"></i>{{ count($rows) }} {{ count($rows) === 1 ? 'class' : 'classes' }} monitored</span>@endif
                @if ($sections)
                    <span class="badge-soft badge-soft-success">{{ $v->correct_count }} correct</span>
                    <span class="badge-soft badge-soft-danger">{{ $v->incorrect_count }} not correct</span>
                    <span class="badge-soft">{{ $v->unchecked_count }} not checked</span>
                @endif
                @if ($classes)<span class="badge-soft badge-soft-primary"><i class="bi bi-easel2 me-1"></i>Classes: {{ $clsOk }} satisfactory · {{ $clsBad }} not</span>@endif
            </div>
            @if ($v->overall_remark)<div class="mt-3"><div class="text-xs text-secondary">Overall remark</div><div class="text-sm" style="white-space: pre-line">{{ $v->overall_remark }}</div></div>@endif
            <div class="d-flex flex-wrap gap-2 mt-3">
                <a href="{{ route('inspections.show', $inspection) }}" class="btn btn-sm btn-light"><i class="bi bi-file-earmark-text"></i>Open the report</a>
                @if ($canEdit)
                    @if ($v->isSubmitted())
                        <form method="POST" action="{{ route('verifications.save', $inspection) }}" onsubmit="return confirm('Reopen this verification to change it? It must be submitted again.')">
                            @csrf @method('PUT')
                            <button class="btn btn-sm btn-soft-primary" name="action" value="reopen"><i class="bi bi-pencil"></i>Reopen to change</button>
                        </form>
                    @else
                        <a href="{{ route('verifications.edit', $inspection) }}" class="btn btn-sm btn-primary"><i class="bi bi-pencil"></i>Continue</a>
                    @endif
                @endif
            </div>
            <p class="text-xs text-secondary mt-3 mb-0"><i class="bi bi-lock me-1"></i>The CRCC's inspection is not changed by a verification.</p>
        </div>
    </section>

    @if ($rows)
        <section class="card mb-3" id="vf-show-monitor">
            <div class="card-header fw-semibold"><i class="bi bi-easel2 me-1 text-success"></i>Class monitoring</div>
            @include('verifications.partials.monitor-list', ['rows' => $rows, 'tlm' => $tlm])
        </section>
    @endif

    @foreach ($sections as $sk => $sec)
        <section class="card mb-3">
            <div class="card-header fw-semibold"><i class="bi {{ $sec['icon'] }} me-1 text-primary"></i>{{ $sec['title'] }}</div>
            <ul class="list-group list-group-flush">
                @foreach ($sec['items'] as $k => $it)
                    @php $c = $checks[$k] ?? null; [$ic, $tc] = $icon[$c?->status] ?? ['bi-circle', 'text-secondary']; @endphp
                    <li class="list-group-item d-flex gap-2 {{ $c?->status === 'incorrect' ? 'vf-row-bad' : '' }}">
                        <i class="bi {{ $ic }} {{ $tc }} mt-1" title="{{ VD::STATUSES[$c?->status] ?? 'Not checked' }}"></i>
                        <div class="min-w-0 flex-grow-1">
                            <div class="text-sm">{{ $it['label'] }}</div>
                            <div class="text-sm fw-semibold">{{ $it['filed'] }}</div>
                            @if ($c?->status === 'incorrect' && $c->value)<div class="text-sm text-danger">Correct value: <b>{{ $c->value }}</b></div>@endif
                            @if ($c?->remark)<div class="text-sm text-secondary">{{ $c->remark }}</div>@endif
                        </div>
                    </li>
                @endforeach
            </ul>
        </section>
    @endforeach

    {{-- 09-12-2026: classroom monitoring: the VSK's rating, the TLM seen (filed but not seen: struck through), the remark --}}
    @if ($classes)
        <section class="card mb-3" id="vf-show-classes">
            <div class="card-header fw-semibold"><i class="bi bi-easel2 me-1 text-success"></i>Classroom monitoring</div>
            <ul class="list-group list-group-flush">
                @foreach ($classes as $uid => $cl)
                    @php $ca = $classAns[$uid] ?? ['rating' => null, 'remark' => null, 'tlm' => null]; $seen = $ca['tlm'] ?? []; @endphp
                    <li class="list-group-item {{ $ca['rating'] === 'not_satisfactory' ? 'vf-row-bad' : '' }}">
                        <div class="d-flex flex-wrap align-items-center gap-2">
                            <span class="fw-semibold text-sm">{{ $cl['label'] }}@if ($cl['teacher'])<span class="text-secondary fw-normal"> · {{ $cl['teacher'] }}</span>@endif</span>
                            @if ($ca['rating'])
                                <span class="badge-soft {{ $ca['rating'] === 'satisfactory' ? 'badge-soft-success' : 'badge-soft-danger' }} ms-auto"><i class="bi {{ $ca['rating'] === 'satisfactory' ? 'bi-hand-thumbs-up' : 'bi-hand-thumbs-down' }} me-1"></i>{{ VD::CLASS_RATINGS[$ca['rating']] }}</span>
                            @else<span class="badge-soft ms-auto">Not rated</span>@endif
                        </div>
                        <div class="text-xs text-secondary mt-1">Filed: participation {{ $cl['participation'] }} · TLM {{ $cl['filed_text'] }}</div>
                        @foreach ($cl['lists'] as $lk => $list)
                            @php $shown = collect($list['items'])->filter(fn ($n, $id) => in_array((int) $id, $seen, true) || in_array((int) $id, $cl['filed'], true)); @endphp
                            @if ($shown->isNotEmpty())
                                <div class="d-flex flex-wrap align-items-center gap-1 mt-1 text-xs"><span class="text-secondary"><i class="bi {{ $list['icon'] }} me-1"></i>{{ $list['short'] }} seen:</span>
                                    @foreach ($shown as $id => $name)
                                        @php $isSeen = in_array((int) $id, $seen, true); @endphp
                                        <span class="vf-fchip {{ $isSeen ? 'is-ok' : 'vf-tlm-struck' }}" title="{{ $isSeen ? 'Seen by the VSK' : 'Filed by the CRCC, not seen' }}">{{ $name }}</span>
                                    @endforeach
                                </div>
                            @endif
                        @endforeach
                        @if ($ca['remark'])<div class="text-sm mt-1" style="white-space: pre-line"><i class="bi bi-chat-left-text text-secondary me-1"></i>{{ $ca['remark'] }}</div>@endif
                    </li>
                @endforeach
            </ul>
        </section>
    @endif

    @if ($extra)
    <section class="card mb-3">
        <div class="card-header fw-semibold"><i class="bi bi-question-circle me-1 text-primary"></i>Verification questions</div>
        {{-- 11-12-2026 (round 13, user request "Yes / No / NA colourful"): by group (VD::groupedExtra()), each answer coloured by
             meaning (VD::tone()); questions left empty are not listed --}}
        <div class="card-body vf-show-groups">
            @foreach (VD::groupedExtra() as $gk => $grp)
                @php
                    $rows = collect($grp['questions'])->filter(fn ($q) => VD::shown($q, $extra))->map(function ($q, $code) use ($extra, $tlm) {
                        $val = $extra[$code] ?? null;
                        $txt = match ($q['type']) {
                            'radio' => $q['options'][$val] ?? null,
                            'multi' => collect((array) $val)->map(fn ($id) => ($q['options'] ?? $tlm)[$id] ?? null)->filter()->implode(', '),
                            'date' => $val ? \Illuminate\Support\Carbon::parse($val)->format('d-m-Y') : null,
                            default => $val,
                        };

                        return ['q' => $q, 'txt' => $txt, 'tone' => $q['type'] === 'radio' && is_string($val) ? VD::tone($val) : ''];
                    })->filter(fn ($r) => filled($r['txt']) || ! empty($r['q']['required']));
                @endphp
                @continue($rows->isEmpty())
                <div class="vf-show-group">
                    <h6 class="vf-show-head"><i class="bi {{ $grp['icon'] }}"></i>{{ $grp['title'] }}</h6>
                    @foreach ($rows as $code => $r)
                        <div class="vf-show-row">
                            <span>@if (! empty($r['q']['icon']))<i class="bi {{ $r['q']['icon'] }} me-1 text-secondary"></i>@endif{{ $r['q']['label'] }}</span>
                            @if ($r['tone'])<b class="vf-ans {{ $r['tone'] }}">{{ $r['txt'] }}</b>
                            @else<b style="white-space: pre-line">{{ filled($r['txt']) ? $r['txt'] : '—' }}</b>@endif
                        </div>
                    @endforeach
                </div>
            @endforeach
        </div>
    </section>
    @endif
</x-layouts.app>
