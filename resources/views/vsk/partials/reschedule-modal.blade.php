{{--
    09-12-2026 (user request "schedule should reschedule also, by the CRCC and the VSK"): one popup per page to move a booked
    call to another date and time (VskCallController::update, action = reschedule; either person on the call). Openers:
    [data-vsk-resched] with data-action (the call's update URL), data-when (Y-m-d\TH:i), data-with (the other person) and
    data-stage; vsk-calls.js fills it. Refused by the server: the page comes back with the popup open (old('_modal')).
--}}
@php
    $reopen = old('_modal') === 'vsk-resched-modal' && str_starts_with((string) old('_action'), url('/'));
@endphp
<div class="modal fade" id="vsk-resched-modal" tabindex="-1" aria-labelledby="vsk-resched-title" aria-hidden="true" @if ($reopen) data-vsk-reopen @endif>
    <div class="modal-dialog modal-dialog-centered modal-fullscreen-sm-down">
        <form method="POST" action="{{ $reopen ? old('_action') : '#' }}" class="modal-content" data-vsk-resched-form @if (\App\Models\SessionSetting::officeHoursOn()) data-office-start="{{ \App\Models\SessionSetting::current()->office_start }}" data-office-end="{{ \App\Models\SessionSetting::current()->office_end }}" data-office-label="{{ \App\Models\SessionSetting::officeLabel() }}" @endif>
            @csrf @method('PATCH')
            <input type="hidden" name="action" value="reschedule">
            <input type="hidden" name="_modal" value="vsk-resched-modal">
            <input type="hidden" name="_action" value="{{ $reopen ? old('_action') : '' }}" data-vsk-resched-url>
            <div class="modal-header"><h5 class="modal-title" id="vsk-resched-title"><i class="bi bi-calendar-event me-2 text-primary"></i>Reschedule the call</h5>
                <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button></div>
            <div class="modal-body">
                <p class="text-sm mb-2">Call with <b data-vsk-resched-with>{{ $reopen ? old('_with') : '' }}</b><span class="text-secondary" data-vsk-resched-from></span></p>
                <input type="hidden" name="_with" value="{{ $reopen ? old('_with') : '' }}" data-vsk-resched-with-in>
                <label class="form-label text-sm mb-1" for="vsk-resched-at">New date and time</label>
                <input type="datetime-local" id="vsk-resched-at" name="scheduled_at" required class="form-control {{ $reopen && $errors->has('scheduled_at') ? 'is-invalid' : '' }}"
                       min="{{ now()->format('Y-m-d\TH:i') }}" value="{{ $reopen ? old('scheduled_at') : '' }}">
                {{-- 11-12-2026 (round 18): this popup's own message (not the schedule popup's), or the check before sending --}}
                <div class="vsk-field-msg" data-vsk-at-msg @if (! ($reopen && $errors->has('scheduled_at'))) hidden @endif>{{ $reopen ? $errors->first('scheduled_at') : '' }}</div>
                @if (\App\Models\SessionSetting::officeHoursOn())<div class="text-xs text-secondary mt-1"><i class="bi bi-clock me-1"></i>Office hours {{ \App\Models\SessionSetting::officeLabel() }}</div>@endif
                <div class="form-text" data-vsk-resched-note hidden><i class="bi bi-binoculars me-1"></i>A call during the inspection stays on the inspection day.</div>
                <label class="form-label text-sm mb-1 mt-3" for="vsk-resched-reason">Reason <span class="opt">optional, sent with the alert</span></label>
                <input id="vsk-resched-reason" name="reason" maxlength="300" class="form-control" value="{{ $reopen ? old('reason') : '' }}" placeholder="e.g. School assembly at that time">
            </div>
            <div class="modal-footer">
                <button type="button" class="btn btn-light" data-bs-dismiss="modal">Close</button>
                <button class="btn btn-primary"><i class="bi bi-calendar-check"></i>Reschedule</button>
            </div>
        </form>
    </div>
</div>
