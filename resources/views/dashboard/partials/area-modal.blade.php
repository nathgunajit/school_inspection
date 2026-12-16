{{-- 15-12-2026 (round 49): the popup of a district / block / cluster (or a top total); area-modal.js fills the body --}}
<div class="modal fade dash-area-modal" id="dashAreaModal" data-no-partial tabindex="-1" aria-labelledby="dashAreaModalTitle" aria-hidden="true">
    <div class="modal-dialog modal-xl modal-dialog-scrollable modal-fullscreen-md-down">
        <div class="modal-content">
            <div class="modal-header">
                <button type="button" class="btn btn-light btn-sm dam-back" data-area-back hidden><i class="bi bi-arrow-left"></i><span>Back</span></button>
                <h2 class="modal-title" id="dashAreaModalTitle" data-area-modal-title>Area</h2>
                <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
            </div>
            <div class="modal-body" data-area-modal-body>
                <div class="dam-loading"><span class="spinner-border spinner-border-sm"></span>Loading…</div>
            </div>
        </div>
    </div>
</div>
