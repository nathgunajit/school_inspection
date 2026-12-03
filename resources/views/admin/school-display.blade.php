{{-- 03-12-2026: Admin Settings → School Display Settings (State Admin): open schools / start inspections only near the school --}}
@php use App\Models\SchoolDisplaySetting as SD; @endphp
<x-layouts.app title="School Display Settings">
    <div class="row g-4">
        <div class="col-xl-7">
            <section class="card cov-card cov-set mb-4">
                <div class="cov-card-head"><h3 class="cov-title"><i class="bi bi-crosshair"></i>Open schools and start inspections near the school</h3><span class="cov-order">Applies to the whole state</span></div>
                <form method="POST" action="{{ route('admin.school-display.update') }}" class="cov-set-body" data-display-form>
                    @csrf @method('PUT')

                    <div class="form-check form-switch mb-1">
                        <input class="form-check-input" type="checkbox" role="switch" id="radius-check" name="radius_check" value="1" @checked(old('radius_check', $setting->radius_check))>
                        <label class="form-check-label fw-semibold" for="radius-check">Only near the school: a school opens on "+ New inspection" and an inspection starts only within the radius below</label>
                    </div>
                    <p class="cov-field-help mt-1">Switched off: officers may open any school of their area and start an inspection from anywhere; the "Schools near you" map and the nearest-first list stay.</p>

                    <label class="form-label" for="radius-m">Radius <span class="opt">metres from the school</span></label>
                    <div class="input-group mb-1" style="max-width: 16rem">
                        <input type="number" id="radius-m" name="radius_m" min="{{ SD::MIN_RADIUS }}" max="{{ SD::MAX_RADIUS }}" step="10" value="{{ old('radius_m', $setting->radius_m) }}"
                               class="form-control @error('radius_m') is-invalid @enderror" required>
                        <span class="input-group-text">m</span>
                    </div>
                    @error('radius_m')<div class="text-danger text-sm mb-2">{{ $message }}</div>@enderror
                    <p class="cov-field-help">{{ SD::MIN_RADIUS }}–{{ number_format(SD::MAX_RADIUS) }} m. 500 m suits most schools; raise it where GPS is weak.</p>

                    <div class="cov-preview mb-3" data-display-preview aria-live="polite"></div>

                    <button class="btn btn-primary"><i class="bi bi-check2"></i>Save</button>
                    @if ($setting->updater)<div class="text-xs text-secondary mt-2">Last changed by {{ $setting->updater->name }} on {{ $setting->updated_at->format('d M Y, h:i A') }}</div>@endif
                </form>
            </section>
        </div>
        <div class="col-xl-5">
            <div class="alert alert-light border text-sm">
                <div class="fw-semibold mb-1"><i class="bi bi-info-circle me-1"></i>What it limits (when on)</div>
                <ul class="mb-2 ps-3">
                    <li><b>"+ New inspection"</b>: school cards and map pins outside the radius do not open.</li>
                    <li><b>School page</b>: Start inspection is greyed out until the officer is inside the radius.</li>
                    <li><b>Server</b>: a new inspection is refused outside the radius (audited).</li>
                    <li>Schools <b>without a map location</b> cannot be opened or started there (their distance cannot be checked).</li>
                </ul>
                <p class="mb-1">Not limited: schools on the officer's <b>Today's Schools</b> list (from the Today's Schools page) and reopening <b>their own draft</b>.</p>
                <p class="mb-0">The <a href="{{ route('reports.coverage.settings') }}">Coverage Settings</a> radius is separate: it only decides which visits count in the coverage report.</p>
            </div>
        </div>
    </div>

    @push('scripts')
        <script>
            // live "With these settings" summary
            (() => {
                const form = document.querySelector('[data-display-form]');
                const box = form.querySelector('[data-display-preview]');
                const fmt = (m) => (m >= 1000 ? `${+(m / 1000).toFixed(1)} km` : `${m} m`);
                const sync = () => {
                    const on = form.querySelector('#radius-check').checked;
                    const m = parseInt(form.querySelector('#radius-m').value, 10) || 0;
                    box.innerHTML = '<b>With these settings</b>' + (on
                        ? `A school opens on "+ New inspection" and an inspection starts only within <b>${fmt(m)}</b> of the school.`
                        : 'Officers may open any school of their area and start an inspection <b>from anywhere</b>.');
                };
                form.addEventListener('input', sync);
                form.addEventListener('change', sync);
                sync();
            })();
        </script>
    @endpush
</x-layouts.app>
