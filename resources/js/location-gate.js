// 10-12-2026: the "Allow your location" page after a CRCC signs in during office hours (auth/location-prompt.blade.php).
// Allowed before: continues by itself. Allow → the browser asks → the first position is sent → the app opens.
// Blocked: the steps to allow it and "Try again".
const box = document.querySelector('[data-loc-gate]');

if (box) {
    const token = document.querySelector('meta[name="csrf-token"]')?.content || '';
    const btn = box.querySelector('[data-loc-gate-allow]');
    const label = box.querySelector('[data-loc-gate-label]');
    const wait = box.querySelector('[data-loc-gate-wait]');
    const steps = box.querySelector('[data-loc-gate-steps]');
    const text = box.querySelector('[data-loc-gate-text]');
    const go = () => { window.location.href = box.dataset.next; };

    const blocked = (msg) => {
        wait.hidden = true;
        btn.disabled = false;
        steps.hidden = false;
        label.textContent = 'Try again';
        text.textContent = msg;
    };

    const ask = () => {
        if (!navigator.geolocation) { blocked('This browser cannot share the location.'); return; }
        btn.disabled = true;
        wait.hidden = false;
        navigator.geolocation.getCurrentPosition((pos) => {
            const body = new URLSearchParams({ lat: pos.coords.latitude, lng: pos.coords.longitude, accuracy: Math.round(pos.coords.accuracy || 0) });
            fetch(box.dataset.positionUrl, {
                method: 'POST', body, credentials: 'same-origin',
                headers: { 'X-CSRF-TOKEN': token, Accept: 'application/json', 'X-Requested-With': 'XMLHttpRequest' },
            }).catch(() => {}).finally(go);
        }, (err) => {
            blocked(err && err.code === 1 ? 'The location is blocked for this site.' : 'The location could not be found. Turn on the phone\'s Location (GPS).');
        }, { enableHighAccuracy: true, maximumAge: 0, timeout: 20000 });
    };

    btn.addEventListener('click', ask);
    // allowed before: no need to tap
    navigator.permissions?.query({ name: 'geolocation' }).then((p) => {
        if (p.state === 'granted') ask();
        else if (p.state === 'denied') blocked('The location is blocked for this site.');
    }).catch(() => {});
}
