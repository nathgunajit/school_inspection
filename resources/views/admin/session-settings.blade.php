{{-- 10-12-2026 (user request "no activity: auto logout, all users"; "video calls in the time slot (10-1)"; "the CRCC's
     location in office time; at sign-in allow the location"): Admin Settings → Session & Office Hours
     (Admin\SessionSettingController, App\Models\SessionSetting). Switches with state pills, one short line each. --}}
@php use App\Models\SessionSetting as S; @endphp
<x-layouts.app title="Session & Office Hours">
    <div class="row g-4">
        <div class="col-xl-7">
            <form method="POST" action="{{ route('admin.session-settings.update') }}">
                @csrf @method('PUT')
                @php $idleOn = (bool) old('idle_logout', $setting->idle_logout); @endphp
                <section class="card cov-card cov-set mb-4" id="ss-idle">
                    <div class="cov-card-head"><h3 class="cov-title"><i class="bi bi-hourglass-split"></i>Sign-out when idle
                        <x-state-pill :on="$setting->idle_logout" :extra="$setting->idle_minutes.' min'" /></h3><span class="cov-order">every user</span></div>
                    <div class="cov-set-body">
                        <x-setting-switch class="mb-2" name="idle_logout" id="ss-idle-on" :checked="$idleOn"
                                          label="Sign out after no activity" hint="A warning shows first; the sign-out is recorded in Login Monitoring." />
                        <label class="form-label" for="ss-idle-min">Minutes without activity</label>
                        <div class="input-group" style="max-width: 14rem">
                            <input type="number" id="ss-idle-min" name="idle_minutes" min="{{ S::IDLE_MIN }}" max="{{ S::IDLE_MAX }}" step="1" required
                                   value="{{ old('idle_minutes', $setting->idle_minutes) }}" class="form-control @error('idle_minutes') is-invalid @enderror">
                            <span class="input-group-text">min</span>
                        </div>
                        @error('idle_minutes')<div class="text-danger text-sm mt-1">{{ $message }}</div>@enderror
                        <p class="cov-field-help mb-0 mt-1">{{ S::IDLE_MIN }}–{{ S::IDLE_MAX }} minutes. Default {{ S::DEFAULTS['idle_minutes'] }}.</p>
                    </div>
                </section>

                @php $ohOn = (bool) old('office_hours', $setting->office_hours); @endphp
                <section class="card cov-card cov-set mb-4" id="ss-office">
                    <div class="cov-card-head"><h3 class="cov-title"><i class="bi bi-clock"></i>Office hours
                        <x-state-pill :on="$setting->office_hours" :extra="S::officeLabel()" /></h3><span class="cov-order">video calls · CRCC location</span></div>
                    <div class="cov-set-body">
                        <x-setting-switch class="mb-2" name="office_hours" id="ss-oh-on" :checked="$ohOn"
                                          label="Video calls and location only in office hours" hint="Calls are scheduled and made, and the CRCC's location is shared, only in these hours." />
                        <div class="row g-2" style="max-width: 22rem">
                            <div class="col-6"><label class="form-label" for="ss-oh-start">From</label>
                                <input type="time" id="ss-oh-start" name="office_start" required value="{{ old('office_start', $setting->office_start) }}" class="form-control @error('office_start') is-invalid @enderror"></div>
                            <div class="col-6"><label class="form-label" for="ss-oh-end">To</label>
                                <input type="time" id="ss-oh-end" name="office_end" required value="{{ old('office_end', $setting->office_end) }}" class="form-control @error('office_end') is-invalid @enderror"></div>
                        </div>
                        @error('office_start')<div class="text-danger text-sm mt-1">{{ $message }}</div>@enderror
                        @error('office_end')<div class="text-danger text-sm mt-1">{{ $message }}</div>@enderror
                        <p class="cov-field-help mb-2 mt-1">For example 10:00 to 13:00. Default {{ S::DEFAULTS['office_start'] }}–{{ S::DEFAULTS['office_end'] }}.</p>
                        <x-setting-switch name="location_prompt" id="ss-loc" :checked="old('location_prompt', $setting->location_prompt)"
                                          label="Ask the CRCC for the location at sign-in" hint="During office hours, before the app opens." />
                    </div>
                </section>

                <div class="d-flex align-items-center gap-2">
                    <button class="btn btn-primary"><i class="bi bi-floppy"></i>Save</button>
                    @if ($setting->updater)<span class="text-xs text-secondary">Last saved by {{ $setting->updater->name }} · {{ $setting->updated_at?->format('d M Y, h:i A') }}</span>@endif
                </div>
            </form>
        </div>
    </div>
</x-layouts.app>
