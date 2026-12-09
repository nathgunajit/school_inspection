{{--
    09-12-2026: VSK Inspection Verification on the report page. A VSK user of the district (policy verify) starts /
    continues / views their verification; everyone who can see the report reads the submitted ones: result, counts and
    the items found Not correct (filed vs the correct value + remark). Needs $verifications, $inspection.
--}}
@php
    $canVerify = auth()->user()->can('verify', $inspection);
    $mine = $verifications->firstWhere('user_id', auth()->id());
    $submitted = $verifications->where('status', \App\Models\InspectionVerification::SUBMITTED);
@endphp
@if ($canVerify || $submitted->isNotEmpty())
<section class="card rp-card mb-4" id="rp-verify">
    <div class="rp-card-head"><span class="rp-card-icon tone-green"><i class="bi bi-patch-check"></i></span><h3><small>VSK</small>Verification</h3>
        <span class="rp-count">{{ $submitted->count() }} submitted</span></div>
    <div class="rp-card-body">
        @if ($canVerify)
            <div class="d-flex flex-wrap align-items-center gap-2 mb-3">
                @if (! $mine)
                    <a href="{{ route('verifications.edit', $inspection) }}" class="btn btn-sm btn-primary"><i class="bi bi-patch-check"></i>Verify this inspection</a>
                    <span class="text-xs text-secondary">Check every item with the CRCC, item by item, and ask the verification questions (TLM, MDM, registers).</span>
                @elseif (! $mine->isSubmitted())
                    <a href="{{ route('verifications.edit', $inspection) }}" class="btn btn-sm btn-primary"><i class="bi bi-pencil"></i>Continue verification</a>
                    <span class="text-xs text-secondary">Draft · {{ $mine->correct_count + $mine->incorrect_count }} item(s) checked</span>
                @endif
            </div>
        @endif

        @forelse ($submitted as $v)
            @php $bad = $v->items->where('status', 'incorrect'); @endphp
            <div class="border rounded-3 p-2 mb-2">
                <div class="d-flex flex-wrap align-items-center gap-2">
                    <span class="vf-result vf-result-{{ $v->result }}"><i class="bi {{ $v->resultIcon() }}"></i>{{ $v->resultLabel() }}</span>
                    <span class="text-sm">by <b>{{ $v->author?->name }}</b> (VSK) · {{ $v->submitted_at?->format('d-m-Y') }}</span>
                    <span class="text-xs text-secondary ms-auto">{{ $v->correct_count }} correct · {{ $v->incorrect_count }} not correct · {{ $v->unchecked_count }} not checked</span>
                </div>
                @if ($v->overall_remark)<div class="text-sm mt-1" style="white-space: pre-line">{{ $v->overall_remark }}</div>@endif
                @if ($bad->isNotEmpty())
                    @php $labels = collect(\App\Verification\VerificationDefinition::sections($inspection))->flatMap(fn ($s) => collect($s['items'])); @endphp
                    <ul class="list-unstyled text-sm mt-2 mb-1">
                        @foreach ($bad as $it)
                            @php $src = $labels->get($it->item_key); @endphp
                            <li class="mb-1"><i class="bi bi-x-circle-fill text-danger me-1"></i>{{ $src['label'] ?? $it->item_key }}:
                                <span class="text-secondary">filed</span> {{ $src['filed'] ?? '—' }}@if ($it->value) → <b class="text-danger">{{ $it->value }}</b>@endif
                                @if ($it->remark)<span class="text-secondary"> · {{ $it->remark }}</span>@endif</li>
                        @endforeach
                    </ul>
                @endif
                <a href="{{ route('verifications.show', $v) }}" class="btn btn-sm btn-link px-0">View full verification</a>
            </div>
        @empty
            <div class="text-sm text-secondary">No verification submitted yet.</div>
        @endforelse
        <p class="text-xs text-secondary mb-0 mt-2"><i class="bi bi-lock me-1"></i>A verification never changes the inspection.</p>
    </div>
</section>
@endif
