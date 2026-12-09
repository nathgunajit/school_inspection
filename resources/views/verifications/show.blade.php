{{-- 09-12-2026: a VSK Inspection Verification, read only (VerificationController::show): result, every item with its check, the extra answers. --}}
@php
    use App\Verification\VerificationDefinition as VD;
    $checks = $v->checks();
    $extra = $v->extraAnswers();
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
                <span class="badge-soft badge-soft-success">{{ $v->correct_count }} correct</span>
                <span class="badge-soft badge-soft-danger">{{ $v->incorrect_count }} not correct</span>
                <span class="badge-soft">{{ $v->unchecked_count }} not checked</span>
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

    <section class="card mb-3">
        <div class="card-header fw-semibold"><i class="bi bi-question-circle me-1 text-primary"></i>Verification questions</div>
        <ul class="list-group list-group-flush">
            @foreach (VD::extra() as $code => $q)
                @continue(! VD::shown($q, $extra))
                @php
                    $val = $extra[$code] ?? null;
                    $txt = match ($q['type']) {
                        'radio' => $q['options'][$val] ?? null,
                        'multi' => collect((array) $val)->map(fn ($id) => $tlm[$id] ?? null)->filter()->implode(', '),
                        'date' => $val ? \Illuminate\Support\Carbon::parse($val)->format('d-m-Y') : null,
                        default => $val,
                    };
                @endphp
                <li class="list-group-item">
                    <div class="text-sm text-secondary">{{ $q['label'] }}</div>
                    <div class="text-sm fw-semibold" style="white-space: pre-line">{{ filled($txt) ? $txt : '—' }}</div>
                </li>
            @endforeach
        </ul>
    </section>
</x-layouts.app>
