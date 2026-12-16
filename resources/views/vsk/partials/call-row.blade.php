{{--
    11-12-2026 (round 15, user request "Video Call Verification Report: My calls list clear and elegant; all lists in VSK
    user"): one call row, shared by the Video Call Report's "My calls" and the Video Calls page's "Past calls". Columns
    (lg and up, heads in vsk.partials.call-row-head): date · school and person · the call (about, status, time on call,
    checklist) · verification · open. Phones: a stacked card.
    $c = the VskCall (crcc / vsk / school / inspection loaded); $me = the viewer; the report adds v_id, v_result,
    v_correct, v_incorrect, v_unchecked, v_satisfaction.
--}}
@php
    $CT = \App\Support\CallTime::class;
    $VD = \App\Verification\VerificationDefinition::class;
    $school = $c->school ?? $c->inspection?->school;
    $other = $c->otherParty($me) ?? $c->crcc;
    $stTone = ['completed' => 'is-ok', 'cancelled' => 'is-muted', 'scheduled' => 'is-open', 'missed' => 'is-missed']; // round 56: + missed
    $resTone = ['verified' => 'is-ok', 'verified_with_corrections' => 'is-warn', 'not_verified' => 'is-bad'];
    $resIcon = ['verified' => 'bi-patch-check-fill', 'verified_with_corrections' => 'bi-patch-exclamation-fill', 'not_verified' => 'bi-x-octagon-fill'];
    $satTone = ['satisfactory' => 'badge-soft-success', 'needs_improvement' => 'badge-soft-warning', 'not_satisfactory' => 'badge-soft-danger'];
    $hasV = isset($c->v_id) && $c->v_id;
    $chk = (int) ($c->v_correct ?? 0) + (int) ($c->v_incorrect ?? 0) + (int) ($c->v_unchecked ?? 0);
    $clSum = \App\Verification\CallChecklist::summary($c->checklist);
    $isVsk = $me->level->isVsk();
@endphp
<article class="vcl-row st-{{ $c->status }}">
    <div class="vcl-date">
        <b>{{ $c->scheduled_at->format('d') }}</b><span>{{ $c->scheduled_at->format('M') }}</span><em>{{ $CT::clock($c->scheduled_at) }}</em>
    </div>
    <div class="vcl-who min-w-0">
        <div class="vcl-school text-truncate"><i class="bi {{ $school ? 'bi-building' : 'bi-chat-dots' }}"></i>{{ $school?->name ?? 'General call' }}@if ($school?->udise_code)<small>{{ $school->udise_code }}</small>@endif</div>
        <div class="vcl-person text-truncate">
            @if ($other)<x-user-avatar :user="$other" size="sm" />@endif
            <span>{{ $other?->name }}</span>
            @if ($isVsk && ($cl = $c->crcc?->currentJurisdiction?->cluster?->label))<small class="text-secondary">· {{ $cl }}</small>@endif
        </div>
    </div>
    <div class="vcl-call">
        <span class="vcr-chip {{ $stTone[$c->status] ?? '' }}">{{ \App\Models\VskCall::STATUSES[$c->status] ?? $c->status }}</span>
        <span class="vcr-chip">{{ $c->stage ? $c->subjectLabel() : ($school ? 'School visit' : 'General call') }}</span>
        @if ($c->duration_seconds !== null)<span class="vcr-chip is-time"><i class="bi bi-stopwatch"></i>{{ $CT::duration($c->duration_seconds) }}</span>@endif
        @if ($clSum)<span class="vcr-chip" title="Call checklist"><i class="bi bi-ui-checks"></i>Checklist · {{ $clSum }}</span>@endif
        @if ($c->outcome)<div class="vcl-outcome text-truncate" title="{{ $c->outcome }}"><i class="bi bi-chat-left-text"></i>{{ \Illuminate\Support\Str::limit($c->outcome, 120) }}</div>@endif
    </div>
    <div class="vcl-verify">
        @if ($hasV)
            <div class="vcr-result {{ $resTone[$c->v_result] ?? '' }}"><i class="bi {{ $resIcon[$c->v_result] ?? 'bi-patch-check' }}"></i>{{ $VD::RESULTS[$c->v_result] ?? $c->v_result }}</div>
            @if ($chk)
                <div class="vcr-checks" title="{{ (int) $c->v_correct }} correct · {{ (int) $c->v_incorrect }} not correct · {{ (int) $c->v_unchecked }} not checked">
                    <span class="is-ok" style="width: {{ round((int) $c->v_correct * 100 / $chk, 1) }}%"></span><span class="is-bad" style="width: {{ round((int) $c->v_incorrect * 100 / $chk, 1) }}%"></span>
                </div>
            @endif
            @if ($sat = $VD::SATISFACTION[$c->v_satisfaction ?? ''] ?? null)<span class="badge-soft {{ $satTone[$c->v_satisfaction] }}">{{ $sat }}</span>@endif
        @elseif ($c->inspection_id && $isVsk && $c->status === \App\Models\VskCall::COMPLETED && $c->inspection)
            <a href="{{ route('verifications.edit', ['inspection' => $c->inspection, 'call' => $c->getRouteKey()]) }}" class="vcr-result is-none text-decoration-none"><i class="bi bi-patch-check"></i>Verify</a>
        @else
            <span class="vcr-result is-none">{{ $c->inspection_id ? 'Not verified yet' : 'No inspection' }}</span>
        @endif
    </div>
    <div class="vcl-open">
        @if ($hasV)<a href="{{ route('verifications.show', \App\Models\InspectionVerification::routeKeyFor($c->v_id)) }}" class="btn btn-sm btn-ghost" title="Open the verification" aria-label="Open the verification"><i class="bi bi-patch-check"></i></a>
        @elseif ($c->inspection)<a href="{{ route('inspections.show', $c->inspection) }}" class="btn btn-sm btn-ghost" title="Open the inspection report" aria-label="Open the inspection report"><i class="bi bi-file-earmark-text"></i></a>@endif
    </div>
</article>
