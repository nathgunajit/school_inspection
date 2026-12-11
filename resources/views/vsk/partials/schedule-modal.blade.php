{{--
    09-12-2026 (user request "schedule from a popup"): one video call popup per page (VSK Desk, Clusters & CRCCs). Openers:
    [data-vsk-schedule] and the "Video call now" fallback [data-call-now="#vsk-schedule-modal"], with data-crcc (and
    data-inspection / data-school); vsk-calls.js fills the form, then shows it. Refused by the server: the page comes
    back with the popup open (old('_modal')). $choices = [label, CRCC] (online first), $pick = the CRCC + school picker,
    $todaySchools = CrccTodaySchools::for() (10-12-2026: "Book a video call" → "Video call", no explanation text).
--}}
<div class="modal fade" id="vsk-schedule-modal" tabindex="-1" aria-labelledby="vsk-schedule-title" aria-hidden="true" @if (old('_modal') === 'vsk-schedule-modal') data-vsk-reopen @endif>
    <div class="modal-dialog modal-lg modal-dialog-scrollable modal-fullscreen-sm-down">
        <div class="modal-content vsk-sched-modal">
            {{-- 10-12-2026 (user request "Schedule Call more attractive popup"): a header band with the CRCC chosen (vsk-calls.js) --}}
            {{-- 10-12-2026 (round 7, user request "more attractive header, more compact, less space"): one slim row: icon,
                 "Video call" and the CRCC chosen on the same line --}}
            <div class="modal-header vsk-sched-head">
                <span class="vsk-sched-ic" aria-hidden="true"><i class="bi bi-camera-video-fill"></i></span>
                <h5 class="modal-title" id="vsk-schedule-title">Video call</h5>
                <span class="vsk-sched-who text-truncate" data-vsk-who>Choose the CRCC</span>
                <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button></div>
            <div class="modal-body">
                @include('vsk.partials.schedule-form', ['with' => null, 'choices' => $choices, 'fid' => 'vsk-sm', 'pick' => $pick ?? true,
                    'todaySchools' => $todaySchools ?? collect(), 'modal' => 'vsk-schedule-modal'])
            </div>
        </div>
    </div>
</div>
