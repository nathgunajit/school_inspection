{{-- 09-12-2026: errors of a video-call form (several forms per page, so one box for all) --}}
@php $callErrors = collect(['with', 'when', 'platform', 'meet_url', 'scheduled_at', 'agenda', 'outcome', 'action', 'inspection', 'school'])->flatMap(fn ($k) => $errors->get($k)); @endphp
@if ($callErrors->isNotEmpty())
    <div class="alert alert-danger border-0 d-flex gap-2 align-items-start" role="alert">
        <i class="bi bi-exclamation-octagon-fill mt-1"></i>
        <div><b>The video call was not scheduled.</b>@foreach ($callErrors as $m)<div>{{ $m }}</div>@endforeach</div>
    </div>
@endif
