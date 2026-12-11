{{-- 09-12-2026: opens #vsk-resched-modal for an open call ($call, $other = the other person; $icon = icon only).
     10-12-2026 (user request "reschedule icon for user understanding"): a clear calendar-clock icon and "Reschedule" text
     (icon only: the time in the tooltip); shown instead of "Video call" when a call is already scheduled. --}}
@if ($call->isOpen())
    <button type="button" class="btn btn-sm btn-resched" data-vsk-resched data-action="{{ route('vsk-calls.update', $call) }}"
            data-when="{{ $call->scheduled_at->format('Y-m-d\TH:i') }}" data-from="{{ \App\Support\CallTime::label($call->scheduled_at) }}"
            data-with="{{ $other?->name }}" data-stage="{{ $call->stage }}" title="Reschedule · {{ \App\Support\CallTime::label($call->scheduled_at) }}"
            aria-label="Reschedule the call of {{ \App\Support\CallTime::label($call->scheduled_at) }}"><i class="bi bi-calendar2-week"></i><span class="{{ ! empty($icon) ? 'visually-hidden' : '' }}">Reschedule</span></button>
@endif
