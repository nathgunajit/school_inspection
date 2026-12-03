{{-- Coverage Settings (State Admin). 03-12-2026: only the distance a visit must be made within to count for coverage;
     the coverage period (monthly) and the inspection cycle (quarterly) are fixed, district settings removed. --}}
<x-layouts.app title="Coverage Settings" :back="route('reports.coverage')">
    @php $anyDist = (bool) old('verify_any', (int) $state->verify_radius_m === 0); @endphp
    <div class="row g-4">
        <div class="col-xl-7">
            <section class="card cov-card cov-set mb-4">
                <div class="cov-card-head"><h3 class="cov-title"><i class="bi bi-sliders"></i>Visit distance for coverage</h3><span class="cov-order">Applies to the whole state</span></div>
                <form method="POST" action="{{ route('reports.coverage.settings.update') }}" class="cov-set-body" data-cov-form>
                    @csrf @method('PUT')

                    <div class="form-check form-switch mb-2">
                        <input type="hidden" name="verify_any" value="0">
                        <input class="form-check-input" type="checkbox" role="switch" name="verify_any" value="1" id="verify-any" data-cov-any @checked($anyDist)>
                        <label class="form-check-label" for="verify-any"><b>Any distance</b>: count every visit, wherever the officer was</label>
                    </div>
                    <label class="form-label" for="verify-radius">Visit verification radius <span class="opt">metres from the school</span></label>
                    <input type="number" id="verify-radius" name="verify_radius_m" min="50" max="5000" step="10" value="{{ old('verify_radius_m', $state->verify_radius_m ?: config('inspection.coverage.verify_radius_m', 500)) }}"
                           class="form-control mb-1 @error('verify_radius_m') is-invalid @enderror" @disabled($anyDist) @required(! $anyDist)>
                    @error('verify_radius_m')<div class="invalid-feedback">{{ $message }}</div>@enderror
                    <div class="form-text mb-3">How close the officer must be to the school for a visit to count in the coverage report: the start or submit location, or a photo location, must be within this distance. 500 m suits most schools; raise it where GPS is weak. With <b>Any distance</b> every started inspection counts, even without a location.
                        <br><i class="bi bi-info-circle"></i> Used only for the coverage report. Opening schools and starting inspections near the school is set in <a href="{{ route('admin.school-display') }}">School Display Settings</a>.</div>

                    <div class="cov-preview mb-3" data-cov-preview aria-live="polite"></div>

                    <button class="btn btn-primary"><i class="bi bi-check2"></i>Save</button>
                    @if ($state->updater)<div class="text-xs text-secondary mt-2">Last changed by {{ $state->updater->name }} on {{ $state->updated_at->format('d M Y, h:i A') }}</div>@endif
                </form>
            </section>
        </div>
        <div class="col-xl-5">
            <div class="alert alert-light border text-sm">
                <div class="fw-semibold mb-1"><i class="bi bi-info-circle me-1"></i>How the report counts</div>
                <p class="mb-1"><b>Visit coverage</b>: was every school <b>visited</b> at least once in the period shown? A started inspection counts when the officer was within this distance of the school (or at any distance).</p>
                <p class="mb-0"><b>Inspection coverage</b>: does every school have a <b>submitted</b> inspection in the {{ strtolower(\App\Models\CoverageSetting::cycleName()) }} cycle? The report opens on this month; anyone can pick another period on the report.</p>
            </div>
        </div>
    </div>

    @push('scripts')
        <script>
            // Any distance disables the number; "With these settings" sentence
            (() => {
                const form = document.querySelector('[data-cov-form]');
                const box = form.querySelector('[data-cov-preview]');
                const any = form.querySelector('[data-cov-any]');
                const radius = form.querySelector('#verify-radius');
                const sync = () => {
                    radius.disabled = any.checked;
                    radius.required = !any.checked;
                    const m = String(parseInt(radius.value, 10) || 0);
                    box.innerHTML = '<b>With these settings</b>' + (any.checked
                        ? 'A visit counts at <b>any distance</b> from the school.'
                        : 'A visit counts when the officer is within <b>' + m + ' m</b> of the school.');
                };
                form.addEventListener('input', sync);
                form.addEventListener('change', sync);
                sync();
            })();
        </script>
    @endpush
</x-layouts.app>
