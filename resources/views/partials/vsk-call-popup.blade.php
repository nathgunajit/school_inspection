{{-- 09-12-2026 (user request "if call CRCC, pop up on the screen"; "VSK user and name also"): shown by resources/js/vsk-calls.js when the other person's call is open: who is calling (type badge + name); rings and shows a system notification too --}}
<div class="modal fade" id="vskCallPopup" tabindex="-1" aria-labelledby="vskCallPopupTitle" aria-hidden="true" data-bs-backdrop="static">
    <div class="modal-dialog modal-dialog-centered modal-sm">
        <div class="modal-content call-popup">
            <div class="modal-body text-center p-4">
                <div class="call-popup-ring mx-auto mb-3"><i class="bi bi-camera-video-fill" aria-hidden="true"></i></div>
                <h2 class="h6 mb-2" id="vskCallPopupTitle">Incoming video call</h2>
                <div class="mb-1"><span class="lvl-badge" data-call-role><i class="bi" aria-hidden="true"></i><span></span></span></div>
                <div class="fw-semibold"><span data-call-with></span> <span class="fw-normal text-secondary">is calling</span></div>
                {{-- 16-12-2026 (round 56): the school the call is about --}}
                <div class="fw-semibold text-sm mb-1" data-call-school hidden></div>
                <div class="text-sm text-secondary mb-2"><span data-call-platform></span> · <span data-call-time></span></div>
                <div class="text-sm mb-2" data-call-agenda></div>
                {{-- 09-12-2026: weak network tip (Google Meet cannot be set by a link) --}}
                <div class="text-xs text-secondary mb-3" data-call-tip hidden><i class="bi bi-reception-2 me-1"></i>Weak network? Turn the camera off, or in Meet ⋮ → Settings → Video → Standard (360p).</div>
                <div class="d-grid gap-2">
                    <x-call-btn size="lg" label="Join now" href="#" target="_blank" rel="noopener" data-call-join data-no-loader />
                    <button type="button" class="btn btn-light" data-bs-dismiss="modal" data-call-later>Later</button>
                </div>
            </div>
        </div>
    </div>
</div>
