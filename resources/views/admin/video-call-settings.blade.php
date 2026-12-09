{{-- 09-12-2026: Admin Settings → Video Call Settings (State Admin): Jitsi server without host sign-in (no waiting),
     the platform chosen first, low-bandwidth settings put into every Jitsi link (App\Support\JitsiConfig). --}}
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
                        <p class="cov-field-help mt-2">The first person opens the room and the other joins straight in. Default: <b>{{ V::DEFAULT_JITSI }}</b>, a free public Jitsi server without sign-in. When SSA has its own Jitsi server, enter its address here; nothing else changes. Rooms have random names; no school data is sent.</p>

                        <label class="form-label mt-2">Platform chosen first <span class="opt">booking forms and "Video call now"</span></label>
                        <div class="cov-choice mb-2">
                            @foreach (\App\Models\VskCall::PLATFORMS as $k => $l)
                                <input type="radio" class="btn-check" name="default_platform" id="dp-{{ $k }}" value="{{ $k }}" @checked(old('default_platform', $setting->default_platform) === $k)>
                                <label for="dp-{{ $k }}"><i class="bi {{ $k === 'meet' ? 'bi-google' : 'bi-camera-video' }}"></i>{{ $l }}</label>
                            @endforeach
                        </div>
                        <p class="cov-field-help mb-0"><b>Jitsi</b>: "Video call now" is one tap; the room is made by the app and the other person is alerted at once. <b>Google Meet</b>: the caller first creates a Meet link and pastes it. Both stay available in the booking form.</p>
                    </div>
                </section>

                <section class="card cov-card cov-set mb-4">
                    <div class="cov-card-head"><h3 class="cov-title"><i class="bi bi-reception-2"></i>Low bandwidth
                        <span class="badge rounded-pill ms-1 {{ $setting->low_bandwidth ? 'text-bg-success' : 'text-bg-secondary' }}">{{ $setting->low_bandwidth ? 'On · '.$setting->max_height.'p' : 'Off' }}</span></h3><span class="cov-order">Jitsi calls</span></div>
                    <div class="cov-set-body">
                        <div class="form-check form-switch mb-1">
                            <input class="form-check-input" type="checkbox" role="switch" id="low-bw" name="low_bandwidth" value="1" @checked(old('low_bandwidth', $setting->low_bandwidth))>
                            <label class="form-check-label fw-semibold" for="low-bw">Low-bandwidth mode (recommended for schools with a weak network)</label>
                        </div>
                        <p class="cov-field-help mt-1">Video is kept small and at most 15 frames a second, only the other person's video is received, two people connect directly (peer to peer) and no extra pictures or analytics are loaded. Voice stays clear when the network is weak.</p>

                        <label class="form-label" for="max-height">Video quality</label>
                        <select id="max-height" name="max_height" class="form-select mb-2" style="max-width: 20rem" required>
                            @foreach (V::HEIGHTS as $h => $l)
                                <option value="{{ $h }}" @selected((int) old('max_height', $setting->max_height) === $h)>{{ $l }}</option>
                            @endforeach
                        </select>

                        <div class="form-check form-switch mb-1">
                            <input class="form-check-input" type="checkbox" role="switch" id="audio-only" name="start_audio_only" value="1" @checked(old('start_audio_only', $setting->start_audio_only))>
                            <label class="form-check-label fw-semibold" for="audio-only">Start with the camera off (voice first)</label>
                        </div>
                        <p class="cov-field-help mt-1 mb-0">Each person can turn the camera on during the call. Useful where even small video stops.</p>
                    </div>
                </section>

                <button class="btn btn-primary"><i class="bi bi-check2"></i>Save</button>
                @if ($setting->updater)<div class="text-xs text-secondary mt-2">Last changed by {{ $setting->updater->name }} on {{ $setting->updated_at->format('d M Y, h:i A') }}</div>@endif
            </form>
        </div>
        <div class="col-xl-5">
            <div class="alert alert-light border text-sm">
                <div class="fw-semibold mb-1"><i class="bi bi-info-circle me-1"></i>Google Meet on a weak network</div>
                <p class="mb-1">Meet adjusts the video to the network by itself; a link cannot set it. If the call stops or freezes:</p>
                <ul class="mb-0 ps-3">
                    <li>Turn the camera off (voice uses very little data).</li>
                    <li>⋮ → Settings → Video → <b>Send resolution</b> and <b>Receive resolution</b>: Standard definition (360p) or Audio only.</li>
                </ul>
            </div>
        </div>
    </div>
</x-layouts.app>
