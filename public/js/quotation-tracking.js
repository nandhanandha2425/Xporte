const tracking = document.getElementById('quotation-tracking');
if (tracking && window.location.hash !== '') {
    const token = new URLSearchParams(window.location.hash.slice(1)).get('t');
    window.history.replaceState(null, '', tracking.dataset.trackingUrl);
    if (token) {
        const message = document.getElementById('tracking-message');
        message.hidden = false;
        message.textContent = 'Opening your quotation…';

        fetch(tracking.dataset.exchangeUrl, {
            method: 'POST',
            credentials: 'same-origin',
            referrerPolicy: 'no-referrer',
            headers: {
                Accept: 'application/json',
                'Content-Type': 'application/json',
                'X-CSRF-TOKEN': tracking.dataset.csrf,
            },
            body: JSON.stringify({token}),
        }).then((response) => {
            if (response.ok) {
                window.location.replace(tracking.dataset.trackingUrl);
                return;
            }
            throw new Error('Tracking exchange failed');
        }).catch(() => {
            message.textContent = 'This tracking link could not be opened. Request a new link and try again.';
        });
    }
}
