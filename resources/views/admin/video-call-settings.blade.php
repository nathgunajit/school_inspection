{{-- 09-12-2026: Admin Settings → Video Call Settings (State Admin): Jitsi server without host sign-in (no waiting),
     the platform chosen first, low-bandwidth settings put into every Jitsi link (App\Support\JitsiConfig).
     10-12-2026: switches with On / Off pills, one short line each; the weak-network tips box was removed. --}}
@php use App\Models\VideoCallSetting as V; @endphp
<x-layouts.app title="Video Call Settings">
    <div class="row g-4">
        <div class="col-xl-7">
            <form method="POST" action="{{ route('admin.video-call-settings.update') }}">
                @csrf @method('PUT')
                <section class="card cov-card cov-set mb-4">
                    <div class="cov-card-head"><h3 class="cov-title"><i class="bi bi-camera-video"></i>Where calls run</h3><span class="cov-order">VSK ↔ CRCC calls, whole state</span></div>
                    <div class="cov-set-body">
                        <label class="form-label" for="jitsi-base">Jitsi server</label>
                        <input type="url" id="jitsi-base" name="jitsi_base" maxlength="200" required value="{{ old('jitsi_base', $setting->jitsiBase()) }}"
                               class="form-control @error('jitsi_base') is-invalid @enderror" placeholder="{{ V::DEFAULT_JITSI }}">
                        @error('jitsi_base')<div class="invalid-feedback">{{ $message }}</div>@enderror
                        @if ($setting->needsHostSignIn())
                            <div class="alert alert-warning text-sm mt-2 mb-0"><i class="bi bi-exclamation-triangle me-1"></i>This server makes the <b>first person sign in</b> (Google / GitHub) before the call starts; the other person sees "Asking to join" and waits. Use a server without sign-in, such as {{ V::DEFAULT_JITSI }}, or SSA's own Jitsi server.</div>
                        @endif
                        {{-- 09-12-2026 (user request "the video call inside the page"): checked on Save / Check again (App\Support\FrameCheck) --}}
                        <div class="d-flex flex-wrap align-items-center gap-2 mt-2 text-sm" id="vc-embed-status">
                            @if ($setting->jitsi_embeddable === true)
                                <span class="badge text-bg-success"><i class="bi bi-layout-split"></i> Inside the verify form</span><span>The call shows next to the verify form.</span>
                            @elseif ($setting->jitsi_embeddable === false)
                                <span class="badge text-bg-secondary"><i class="bi bi-window-stack"></i> Side window</span><span>This server does not allow embedding: the call opens in a side window next to the form.</span>
                            @else
                                <span class="badge text-bg-light border"><i class="bi bi-question-circle"></i> Not checked</span><span>Save or press Check again to see if the call can show inside the verify form.</span>
                            @endif
                            @if ($setting->jitsi_checked_at)<span class="text-xs text-secondary">checked {{ $setting->jitsi_checked_at->format('d M Y, h:i A') }}</span>@endif
                            <button name="action" value="recheck" class="btn btn-sm btn-light ms-auto"><i class="bi bi-arrow-repeat"></i>Check again</button>
                        </div>
                        <p class="cov-field-help mt-2">A server without sign-in. Default: <b>{{ V::DEFAULT_JITSI }}</b>.</p>

                        <label class="form-label mt-2">Platform chosen first <span class="opt">booking forms and "Video call now"</span></label>
                        <div class="cov-choice mb-2">
                            @foreach (\App\Models\VskCall::PLATFORMS as $k => $l)
                                <input type="radio" class="btn-check" name="default_platform" id="dp-{{ $k }}" value="{{ $k }}" @checked(old('default_platform', $setting->default_platform) === $k)>
                                <label for="dp-{{ $k }}"><i class="bi {{ $k === 'meet' ? 'bi-google' : 'bi-camera-video' }}"></i>{{ $l }}@if ($k === 'jitsi') <small class="text-secondary">(default)</small>@endif</label>
                            @endforeach
                        </div>
                        <p class="cov-field-help mb-0">Both stay available in the booking form.</p>
                    </div>
                </section>

                <section class="card cov-card cov-set mb-4">
                    <div class="cov-card-head"><h3 class="cov-title"><i class="bi bi-reception-2"></i>Low bandwidth
                        <x-state-pill :on="$setting->low_bandwidth" :extra="$setting->max_height.'p'" /></h3><span class="cov-order">Jitsi calls</span></div>
                    <div class="cov-set-body">
                        <x-setting-switch class="mb-2" name="low_bandwidth" id="low-bw" :checked="old('low_bandwidth', $setting->low_bandwidth)"
                                          label="Low-bandwidth mode" hint="Small video, voice first on weak networks." />

                        <label class="form-label" for="max-height">Video quality</label>
                        <select id="max-height" name="max_height" class="form-select mb-2" style="max-width: 20rem" required>
                            @foreach (V::HEIGHTS as $h => $l)
                                <option value="{{ $h }}" @selected((int) old('max_height', $setting->max_height) === $h)>{{ $l }}</option>
                            @endforeach
                        </select>

                        <x-setting-switch name="start_audio_only" id="audio-only" :checked="old('start_audio_only', $setting->start_audio_only)"
                                          label="Start with camera off" hint="Anyone can turn the camera on in the call." />
                    </div>
                </section>

                {{-- 10-12-2026 (user request "online and within 100 m → highlight the call; the metres set in the settings") --}}
                @php $nearOn = (bool) old('near_highlight', $setting->near_highlight ?? true); @endphp
                <section class="card cov-card cov-set mb-4" data-near-card>
                    <div class="cov-card-head"><h3 class="cov-title"><i class="bi bi-geo-alt"></i>Call highlight near the school
                        <x-state-pill :on="$setting->near_highlight ?? true" :extra="($setting->near_radius_m ?? V::NEAR_DEFAULT).' m'" /></h3><span class="cov-order">VSK screens</span></div>
                    <div class="cov-set-body">
                        <x-setting-switch class="mb-2" name="near_highlight" id="near-on" :checked="$nearOn"
                                          label="Highlight the call when the CRCC is at the school" hint="Online and within the radius of the school." />
                        <label class="form-label" for="near-m">Radius <span class="opt">metres</span></label>
                        <div class="input-group" style="max-width: 16rem">
                            <input type="number" id="near-m" name="near_radius_m" min="{{ V::NEAR_MIN }}" max="{{ V::NEAR_MAX }}" step="10"
                                   value="{{ old('near_radius_m', $setting->near_radius_m ?? V::NEAR_DEFAULT) }}"
                                   class="form-control @error('near_radius_m') is-invalid @enderror" @if ($nearOn) required @else disabled @endif>
                            <span class="input-group-text">m</span>
                        </div>
                        @error('near_radius_m')<div class="text-danger text-sm mt-1">{{ $message }}</div>@enderror
                        <p class="cov-field-help mb-0 mt-1">{{ V::NEAR_MIN }}–{{ V::NEAR_MAX }} m. Default {{ V::NEAR_DEFAULT }} m.</p>
                    </div>
                </section>
                @push('scripts')
                    <script>
                        (() => { // the radius only counts while the highlight is On
                            const card = document.querySelector('[data-near-card]');
                            const sw = card.querySelector('#near-on');
                            const m = card.querySelector('#near-m');
                            const sync = () => { m.disabled = !sw.checked; m.required = sw.checked; };
                            sw.addEventListener('change', sync);
                            sync();
                        })();
                    </script>
                @endpush

                <button class="btn btn-primary"><i class="bi bi-check2"></i>Save</button>
                @if ($setting->updater)<div class="text-xs text-secondary mt-2">Last changed by {{ $setting->updater->name }} on {{ $setting->updated_at->format('d M Y, h:i A') }}</div>@endif
            </form>
        </div>
        <div class="col-xl-5">
            {{-- 09-12-2026 (user request "Google Meet link created automatically and sent"): one Google account makes the Meet links --}}
            @php $google = app(\App\Services\GoogleMeetService::class); @endphp
            <section class="card cov-card cov-set mb-4" id="google-meet">
                <div class="cov-card-head"><h3 class="cov-title"><i class="bi bi-google"></i>Google Meet links
                    <span class="badge rounded-pill ms-1 {{ $google->connected() ? 'text-bg-success' : 'text-bg-secondary' }}">{{ $google->connected() ? 'Automatic' : 'Paste a link' }}</span></h3></div>
                <div class="cov-set-body">
                    @if ($google->connected())
                        <div class="d-flex flex-wrap align-items-center gap-2 mb-2">
                            <span class="online-chip"><span class="online-dot" aria-hidden="true"></span>Connected</span>
                            <span class="text-sm fw-semibold">{{ $setting->google_account ?: 'Google account' }}</span>
                            <span class="text-xs text-secondary">since {{ $setting->google_connected_at?->format('d-m-Y H:i') }}</span>
                        </div>
                        <p class="cov-field-help">Each Google Meet call gets its own link from this account.</p>
                        <form method="POST" action="{{ route('admin.video-call-settings.google.disconnect') }}" data-confirm="Disconnect the Google account? Google Meet calls will need a pasted link again.">
                            @csrf @method('DELETE')
                            <button class="btn btn-sm btn-light"><i class="bi bi-x-circle"></i>Disconnect</button>
                        </form>
                    @else
                        <p class="cov-field-help">Until a Google account is connected, the caller makes a Meet link and pastes it. To make links automatically:</p>
                        <ol class="text-sm ps-3 mb-2">
                            <li>In <b>Google Cloud Console</b> enable the <b>Google Meet REST API</b>.</li>
                            <li>Create an <b>OAuth client ID</b> (Web application) with this <b>Authorized redirect URI</b>:
                                <div class="input-group input-group-sm mt-1"><input class="form-control" readonly value="{{ $google->redirectUri() }}" aria-label="Redirect URI" onclick="this.select()"></div></li>
                            <li>Enter the client ID and secret below, save, then press <b>Connect Google account</b> and sign in with the SSA account that should own the meetings.</li>
                        </ol>
                    @endif
                    <form method="POST" action="{{ route('admin.video-call-settings.google.client') }}" class="mt-2">
                        @csrf @method('PUT')
                        <label class="form-label text-sm mb-1" for="g-client">OAuth client ID</label>
                        <input id="g-client" name="google_client_id" maxlength="200" class="form-control form-control-sm mb-2 @error('google_client_id') is-invalid @enderror"
                               value="{{ old('google_client_id', $setting->google_client_id) }}" placeholder="1234-abc.apps.googleusercontent.com" autocomplete="off">
                        @error('google_client_id')<div class="invalid-feedback mb-2">{{ $message }}</div>@enderror
                        <label class="form-label text-sm mb-1" for="g-secret">Client secret <span class="opt">{{ $setting->google_client_secret ? 'saved; leave empty to keep it' : '' }}</span></label>
                        <input id="g-secret" name="google_client_secret" type="password" maxlength="200" class="form-control form-control-sm mb-2 @error('google_client_secret') is-invalid @enderror" autocomplete="new-password">
                        @error('google_client_secret')<div class="invalid-feedback mb-2">{{ $message }}</div>@enderror
                        <button class="btn btn-sm btn-light"><i class="bi bi-floppy"></i>Save client</button>
                    </form>
                    @if ($google->configured() && ! $google->connected())
                        <form method="POST" action="{{ route('admin.video-call-settings.google') }}" class="mt-2">
                            @csrf
                            <button class="btn btn-primary"><i class="bi bi-google"></i>Connect Google account</button>
                        </form>
                    @endif
                </div>
            </section>

        </div>
    </div>
</x-layouts.app>
