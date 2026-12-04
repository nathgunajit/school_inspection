{{-- 04-12-2026: right after sign-in an inspecting officer is asked to allow the location (resources/js/location-prompt.js).
     Shown once; it waits while the password popup is open. Hidden by the script when the location is already allowed.
     No position is sent to the server. --}}
@if (session('ask_location') && auth()->check() && ! session('pw_prompt'))
    @php session()->forget('ask_location'); @endphp
    <div class="loc-prompt" id="loc-prompt" role="dialog" aria-labelledby="loc-prompt-title" data-location-prompt hidden>
        <span class="loc-prompt-icon"><i class="bi bi-geo-alt-fill"></i></span>
        <div class="loc-prompt-body">
            <h2 class="loc-prompt-title" id="loc-prompt-title">Allow your location</h2>
            <p class="loc-prompt-text" data-loc-text>Find School shows the schools near you, and a school opens for inspection only when you are near it.</p>
            <div class="loc-prompt-actions">
                <button type="button" class="btn btn-primary btn-sm" data-loc-allow><i class="bi bi-crosshair"></i>Allow location</button>
                <button type="button" class="btn btn-light btn-sm" data-loc-close>Not now</button>
            </div>
        </div>
        <button type="button" class="loc-prompt-x" data-loc-close aria-label="Close"><i class="bi bi-x-lg"></i></button>
    </div>
@endif
