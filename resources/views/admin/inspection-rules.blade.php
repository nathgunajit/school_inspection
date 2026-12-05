{{-- 26-11-2026: Admin Settings → Inspection Rules (State Admin): when a school is blocked for a new inspection.
     03-12-2026: the near-the-school rule (was School Display Settings) is on this page too, and every rule is listed
     point by point with its current value and default (InspectionRuleController::rules()). --}}
@php use App\Models\InspectionStartSetting as R; use App\Models\SchoolDisplaySetting as SD; @endphp
<x-layouts.app title="Inspection Rules">
    <div class="row g-4">
        <div class="col-xl-7">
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
                        <p class="cov-field-help mt-2">When an officer submits an inspection of a school, other officers <b>of the same level</b> cannot start a new one there until this period ends. <b>None</b> = no block after a submission. An open draft by another officer of the same level <b>always</b> blocks the school until it is submitted or cancelled.</p>

                        <div class="form-check form-switch mb-1">
                            <input class="form-check-input" type="checkbox" role="switch" id="cross-level" name="cross_level" value="1" @checked(old('cross_level', $setting->cross_level))>
                            <label class="form-check-label fw-semibold" for="cross-level">Officers of different levels (Cluster, Block, District) may inspect the same school, even on the same day</label>
                        </div>
                        <p class="cov-field-help mt-1 mb-0">Switched off: an officer of another level who inspects the school today blocks it for the rest of the day. On other days different levels are not blocked.</p>
                    </div>
                </section>

                {{-- 03-12-2026: merged from School Display Settings --}}
                <section class="card cov-card cov-set mb-4">
                    <div class="cov-card-head"><h3 class="cov-title"><i class="bi bi-crosshair"></i>Open schools and start inspections near the school
                        <span class="badge rounded-pill ms-1 {{ $display->radius_check ? 'text-bg-success' : 'text-bg-secondary' }}">{{ $display->radius_check ? 'On · '.\App\Support\StartRadius::fmt($display->radius_m) : 'Off' }}</span></h3><span class="cov-order">Applies to the whole state</span></div>
                    <div class="cov-set-body">
                        <div class="form-check form-switch mb-1">
                            <input class="form-check-input" type="checkbox" role="switch" id="radius-check" name="radius_check" value="1" @checked(old('radius_check', $display->radius_check))>
                            <label class="form-check-label fw-semibold" for="radius-check">Only near the school: a school opens on "+ New inspection" and an inspection starts only within the radius below</label>
                        </div>
                        <p class="cov-field-help mt-1">Switched off: no distance check anywhere. Officers may open any school of their area and start an inspection from anywhere; the "Schools near you" map and the nearest-first list stay and show only the distance. The radius below is kept for when the rule is switched on again.</p>

                        {{-- 05-12-2026 (user request "distance On / Off"): the radius is greyed out (not required, not sent) while the switch is Off; the saved value is kept --}}
                        @php $nearOn = (bool) old('radius_check', $display->radius_check); @endphp
                        <label class="form-label" for="radius-m">Radius <span class="opt">metres from the school</span></label>
                        <div class="input-group mb-1" style="max-width: 16rem">
                            <input type="number" id="radius-m" name="radius_m" min="{{ SD::MIN_RADIUS }}" max="{{ SD::MAX_RADIUS }}" step="10" value="{{ old('radius_m', $display->radius_m) }}"
                                   class="form-control @error('radius_m') is-invalid @enderror" @if ($nearOn) required @else disabled @endif>
                            <span class="input-group-text">m</span>
                        </div>
                        @error('radius_m')<div class="text-danger text-sm mb-2">{{ $message }}</div>@enderror
                        <p class="cov-field-help mb-0">{{ SD::MIN_RADIUS }}–{{ number_format(SD::MAX_RADIUS) }} m. 500 m suits most schools; raise it where GPS is weak.</p>
                    </div>
                </section>

                <div class="cov-preview mb-3" data-rules-preview aria-live="polite"></div>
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
        <div class="col-xl-5">
            <div class="alert alert-light border text-sm">
                <div class="fw-semibold mb-1"><i class="bi bi-info-circle me-1"></i>Examples (today {{ today()->format('d M Y') }})</div>
                <ul class="mb-2 ps-3">
                    @foreach (R::WINDOWS as $k => $l)
                        @continue($k === 'none')
                        <li><b>{{ $l }}</b>: a school submitted today by a Cluster officer is blocked for other Cluster officers ({{ $examples[$k] }}).</li>
                    @endforeach
                    <li><b>None</b>: another Cluster officer may start at once (not while a draft is open).</li>
                </ul>
                <p class="mb-1">An officer can always reopen <b>their own</b> draft, and inspects a school at most once a day.</p>
                <p class="mb-0">These rules also decide which schools can go on an inspection plan and on Today's Schools.</p>
            </div>
        </div>
    </div>

    @push('scripts')
        <script>
            // live "With these settings" summary
            (() => {
                const form = document.querySelector('[data-rules-form]');
                const box = form.querySelector('[data-rules-preview]');
                const repeat = {
                    month: 'other officers of the same level may inspect it again from the 1st of next month',
                    week: 'other officers of the same level may inspect it again from the next Monday',
                    day: 'other officers of the same level may inspect it again from the next day',
                    none: 'another officer of the same level may inspect it again at once',
                };
                const fmt = (m) => (m >= 1000 ? `${+(m / 1000).toFixed(1)} km` : `${m} m`);
                const radius = form.querySelector('#radius-m');
                const sync = () => {
                    // 05-12-2026: the radius only counts while the near-school rule is On
                    const on = form.querySelector('#radius-check').checked;
                    radius.disabled = !on;
                    radius.required = on;
                    const w =form.querySelector('input[name="repeat_window"]:checked')?.value ?? 'month';
                    const cross = form.querySelector('#cross-level').checked;
                    const near = form.querySelector('#radius-check').checked;
                    const m = parseInt(form.querySelector('#radius-m').value, 10) || 0;
                    box.innerHTML = '<b>With these settings</b>After an inspection of a school is submitted, ' + repeat[w] + '. '
                        + (cross ? 'Officers of different levels may inspect the same school, <b>even on the same day</b>. '
                                 : 'Officers of different levels may <b>not</b> inspect the same school on the same day. ')
                        + (near ? `A school opens and an inspection starts only within <b>${fmt(m)}</b> of the school.`
                                : 'Schools open and inspections start <b>from anywhere</b>.');
                };
                form.addEventListener('input', sync);
                form.addEventListener('change', sync);
                sync();
            })();
        </script>
    @endpush
</x-layouts.app>
