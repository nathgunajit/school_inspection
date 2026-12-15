{{-- 09-12-2026: errors of a video-call form (several forms per page, so one box for all) --}}
@php $callErrors = collect(['with', 'when', 'platform', 'meet_url', 'scheduled_at', 'agenda', 'outcome', 'action', 'inspection', 'school'])->flatMap(fn ($k) => $errors->get($k)); @endphp
{{-- 11-12-2026 (round 18): a popup that was refused shows its own messages inside (vsk.partials.schedule-form / reschedule-modal) --}}
@if ($callErrors->isNotEmpty() && ! in_array(old('_modal'), ['vsk-schedule-modal', 'vsk-resched-modal'], true))
    <div class="alert alert-danger border-0 d-flex gap-2 align-items-start" role="alert">
        <i class="bi bi-exclamation-octagon-fill mt-1"></i>
        {{-- 14-12-2026 (round 22): finishing a call (outcome / action) has its own heading --}}
        <div><b>{{ $errors->hasAny(['outcome', 'action']) && ! $errors->hasAny(['with', 'when', 'scheduled_at', 'inspection', 'school']) ? 'The call was not finished.' : 'The video call was not scheduled.' }}</b>@foreach ($callErrors as $m)<div>{{ $m }}</div>@endforeach</div>
    </div>
@endif
