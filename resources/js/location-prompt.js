/*
 * 04-12-2026: the "Allow your location" card shown once after sign-in (partials/location-prompt.blade.php).
 * Allow asks the browser for the location (its permission prompt). Already allowed: the card stays hidden.
 * Blocked: the card explains how to allow it in the browser and offers Try again. The position is not sent anywhere.
 * Never import from './app'.
 */
const box = document.querySelector('[data-location-prompt]');
if (box) {
    const text = box.querySelector('[data-loc-text]');
    const allow = box.querySelector('[data-loc-allow]');
    const close = () => box.remove();
    const blocked = () => {
        text.innerHTML = 'Location is blocked for this site. Allow it in the browser: tap the <b>lock icon</b> next to the address → <b>Site settings</b> → <b>Location</b> → <b>Allow</b>, and turn on GPS / location services. Then press Try again.';
        allow.innerHTML = '<i class="bi bi-crosshair"></i>Try again';
        box.classList.add('is-warn');
    };
    const ask = () => {
        if (!window.isSecureContext || !navigator.geolocation) {
            text.textContent = 'Location works only on a secure (https) address on a phone or browser that supports it.';
            box.classList.add('is-warn');
            allow.hidden = true;
            return;
        }
        allow.disabled = true;
        navigator.geolocation.getCurrentPosition(() => {
            window.toast?.('Location is on. Find School will show the schools near you.', 'success');
            close();
        }, (err) => {
            allow.disabled = false;
            if (err?.code === 1) blocked();
            else {
                text.textContent = 'Your location could not be found. Turn on GPS / location services, then press Try again.';
                allow.innerHTML = '<i class="bi bi-crosshair"></i>Try again';
                box.classList.add('is-warn');
            }
        }, { enableHighAccuracy: true, timeout: 15000, maximumAge: 60000 });
    };
    allow.addEventListener('click', ask);
    box.querySelectorAll('[data-loc-close]').forEach((b) => b.addEventListener('click', close));
    const show = (state) => {
        if (state === 'granted') { close(); return; }
        if (state === 'denied') blocked();
        box.hidden = false;
    };
    if (navigator.permissions?.query) navigator.permissions.query({ name: 'geolocation' }).then((p) => show(p.state)).catch(() => show('prompt'));
    else show('prompt');
}
