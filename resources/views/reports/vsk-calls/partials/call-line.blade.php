{{-- 14-12-2026 (round 33, user request "ALL USER CALL REPORT DRILL DOWN"): one call at the last level of the Video Call
     report for viewers who are not the VSK user (read only, no call actions): when, the VSK user, the school, the status,
     the time on the call and the verification. Expects $c (a VskCall from VskCallReportController::query(), with v_*). --}}
@php
    $CT = \App\Support\CallTime::class;
    $VD = \App\Verification\VerificationDefinition::class;
    $school = $c->school ?? $c->inspection?->school;
    $stTone = ['completed' => 'badge-soft-success', 'cancelled' => 'badge-soft-secondary', 'scheduled' => 'badge-soft-primary', 'missed' => 'badge-soft-warning'];
    $resTone = ['verified' => 'badge-soft-success', 'verified_with_corrections' => 'badge-soft-warning', 'not_verified' => 'badge-soft-danger'];
@endphp
<div class="vcr-line">
    <div class="vcr-line-when"><i class="bi bi-clock text-secondary"></i>{{ $CT::label($c->scheduled_at) }}</div>
    <div class="vcr-line-who min-w-0">
        <span class="text-truncate"><span class="text-secondary">VSK</span> {{ $c->vsk?->name ?? '—' }}</span>
        <span class="text-truncate text-secondary text-xs">{{ $school ? $school->name.' ('.$school->udise_code.')' : $c->subjectLabel() }}</span>
    </div>
    <div class="vcr-line-tags">
        <span class="badge {{ $stTone[$c->status] ?? 'badge-soft-secondary' }}">{{ \App\Models\VskCall::STATUSES[$c->status] ?? $c->status }}</span>
        @if ($c->duration_seconds !== null)<span class="badge badge-soft-secondary"><i class="bi bi-stopwatch"></i> {{ $CT::duration($c->duration_seconds) }}</span>@endif
        @if ($c->v_result)<span class="badge {{ $resTone[$c->v_result] ?? 'badge-soft-secondary' }}">{{ $VD::RESULTS[$c->v_result] ?? $c->v_result }}</span>
        @elseif ($c->inspection_id)<span class="badge badge-soft-secondary">Not verified yet</span>@endif
    </div>
</div>
