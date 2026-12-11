{{-- 26-11-2026: Admin Settings → Inspection Rules (State Admin): when a school is blocked for a new inspection.
     03-12-2026: the near-the-school rule (was School Display Settings) is on this page too, and every rule is listed
     point by point with its current value and default (InspectionRuleController::rules()).
     10-12-2026: switches with On / Off pills, one short line each; the examples box and the live summary were removed. --}}
@php use App\Models\InspectionStartSetting as R; use App\Models\SchoolDisplaySetting as SD; @endphp
<x-layouts.app title="Inspection Rules">
    <div class="row g-4">
        <div class="col-xl-8">
            <form method="POST" action="{{ route('admin.inspection-rules.update') }}" data-rules-form>
                @csrf @method('PUT')
                <section class="card cov-card cov-set mb-4">
                    <div class="cov-card-head"><h3 class="cov-title"><i class="bi bi-shield-lock"></i>When can a school be inspected again?</h3><span class="cov-order">Applies to the whole state</span></div>
                    <div class="cov-set-body">
                        <label class="form-label">Block after a submitted inspection <span class="opt">officers of the same level</span></label>
                        <div class="cov-choice mb-2">
                            @foreach (R::WINDOWS as $k => $l)
                                <input type="radio" class="btn-check" name="repeat_window" id="rw-{{ $k }}" value="{{ $k }}" @checked(old('repeat_window', $setting->repeat_window) === $k)>
                                <label for="rw-{{ $k }}"><i class="bi {{ ['month' => 'bi-calendar-month', 'week' => 'bi-calendar-week', 'day' => 'bi-calendar-day', 'none' => 'bi-slash-circle'][$k] }}"></i>{{ $l }}</label>
                            @endforeach
                        </div>
                        @error('repeat_window')<div class="text-danger text-sm mb-2">{{ $message }}</div>@enderror
                        <p class="cov-field-help mt-2">Same-level officers wait this long after a submitted inspection.</p>

                        <x-setting-switch name="cross_level" id="cross-level" :checked="old('cross_level', $setting->cross_level)"
                                          label="Different levels may inspect the same school, even on the same day" hint="Off: another level's visit today blocks the school today." />
                    </div>
                </section>

                {{-- 03-12-2026: merged from School Display Settings --}}
                <section class="card cov-card cov-set mb-4">
                    <div class="cov-card-head"><h3 class="cov-title"><i class="bi bi-crosshair"></i>Open schools and start inspections near the school
                        <x-state-pill :on="$display->radius_check" :extra="\App\Support\StartRadius::fmt($display->radius_m)" /></h3><span class="cov-order">Applies to the whole state</span></div>
                    <div class="cov-set-body">
                        <x-setting-switch class="mb-2" name="radius_check" id="radius-check" :checked="old('radius_check', $display->radius_check)"
                                          label="Only near the school" hint="Open and start inspections only within the radius." />
                        @if (\App\Support\StartRadius::bypassed())
                            <div class="text-sm text-warning-emphasis mb-2"><i class="bi bi-exclamation-triangle"></i> Local testing: location checks are off on this server (LOCATION_BYPASS).</div>
                        @endif

                        {{-- 05-12-2026 (user request "distance On / Off"): the radius is greyed out (not required, not sent) while the switch is Off; the saved value is kept --}}
                        @php $nearOn = (bool) old('radius_check', $display->radius_check); @endphp
                        <label class="form-label" for="radius-m">Radius <span class="opt">metres from the school</span></label>
                        <div class="input-group mb-1" style="max-width: 16rem">
                            <input type="number" id="radius-m" name="radius_m" min="{{ SD::MIN_RADIUS }}" max="{{ SD::MAX_RADIUS }}" step="10" value="{{ old('radius_m', $display->radius_m) }}"
                                   class="form-control @error('radius_m') is-invalid @enderror" @if ($nearOn) required @else disabled @endif>
                            <span class="input-group-text">m</span>
                        </div>
                        @error('radius_m')<div class="text-danger text-sm mb-2">{{ $message }}</div>@enderror
                        <p class="cov-field-help mb-0">{{ SD::MIN_RADIUS }}–{{ number_format(SD::MAX_RADIUS) }} m.</p>
                    </div>
                </section>

                <button class="btn btn-primary"><i class="bi bi-check2"></i>Save</button>
                @php $last = collect([$setting, $display])->filter(fn ($r) => $r->updater)->sortByDesc('updated_at')->first(); @endphp
                @if ($last)<div class="text-xs text-secondary mt-2">Last changed by {{ $last->updater->name }} on {{ $last->updated_at->format('d M Y, h:i A') }}</div>@endif
            </form>

            {{-- 03-12-2026: every rule, point by point, with the current value and the default (read only) --}}
            <section class="card mt-4" aria-labelledby="all-rules-title">
                <div class="card-header d-flex flex-wrap justify-content-between gap-2"><span id="all-rules-title"><i class="bi bi-list-check me-2 text-primary"></i>All inspection rules</span><span class="text-xs text-secondary">Now = in force · Default = when first installed</span></div>
                <ol class="list-group list-group-flush list-group-numbered rules-list">
                    @foreach ($rules as $r)
                        <li class="list-group-item d-flex gap-2">
                            <div class="flex-grow-1 min-w-0 ms-1">
                                <div class="fw-semibold">{{ $r['title'] }}</div>
                                <div class="text-sm text-secondary">{{ $r['text'] }}</div>
                                <div class="d-flex flex-wrap gap-1 mt-1 text-xs">
                                    @if ($r['fixed'])
                                        <span class="badge text-bg-light border">Always</span>
                                    @else
                                        <span class="badge text-bg-primary">Now: {{ $r['now'] }}</span>
                                        <span class="badge text-bg-light border">Default: {{ $r['default'] }}</span>
                                        @if ($r['now'] !== $r['default'])<span class="badge text-bg-warning">Changed</span>@endif
                                    @endif
                                </div>
                            </div>
                        </li>
                    @endforeach
                </ol>
            </section>
        </div>
    </div>

    @push('scripts')
        <script>
            // 05-12-2026: the radius only counts while the near-school rule is On
            (() => {
                const form = document.querySelector('[data-rules-form]');
                const radius = form.querySelector('#radius-m');
                const sync = () => {
                    const on = form.querySelector('#radius-check').checked;
                    radius.disabled = !on;
                    radius.required = on;
                };
                form.addEventListener('change', sync);
                sync();
            })();
        </script>
    @endpush
</x-layouts.app>
