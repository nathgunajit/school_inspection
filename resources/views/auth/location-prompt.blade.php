{{-- 10-12-2026 (user request "the CRCC's location in real time in office time, if allowed; at login time allow the location
     automatically, then open the application"): LocationPromptController::show. One card: Allow location (the browser
     asks; an earlier "Allow" continues by itself), then the app opens. Blocked: how to allow it, Try again, and a small
     "Continue without location". resources/js/location-gate.js. --}}
<x-layouts.app title="Allow your location">
    <div class="loc-gate" data-loc-gate data-position-url="{{ route('me.position') }}" data-next="{{ $next }}">
        <span class="loc-gate-ic"><i class="bi bi-geo-alt-fill"></i></span>
        <h2>Allow your location</h2>
        <p class="loc-gate-text" data-loc-gate-text>During office hours ({{ \App\Models\SessionSetting::officeLabel() }}) your VSK sees which school you are at, so video calls can start on time. Only the distance to the school is shown, never your exact place.</p>
        <div class="loc-gate-wait text-sm text-secondary" data-loc-gate-wait hidden><span class="spinner-border spinner-border-sm me-2"></span>Getting your location…</div>
        <ol class="loc-gate-steps text-sm text-start" data-loc-gate-steps hidden>
            <li>Tap the <i class="bi bi-lock"></i> lock icon next to the address.</li>
            <li>Open <b>Site settings</b> (or Permissions) and set <b>Location</b> to <b>Allow</b>.</li>
            <li>Turn on the phone's Location (GPS), then tap <b>Try again</b>.</li>
        </ol>
        <div class="d-grid gap-2 mt-3">
            <button type="button" class="btn btn-primary btn-lg" data-loc-gate-allow><i class="bi bi-crosshair"></i><span data-loc-gate-label>Allow location</span></button>
        </div>
        <form method="POST" action="{{ route('location.skip') }}" class="mt-3">
            @csrf
            <button class="btn btn-link btn-sm text-secondary">Continue without location</button>
        </form>
    </div>
</x-layouts.app>
