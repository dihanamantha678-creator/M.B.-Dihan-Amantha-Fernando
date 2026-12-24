// Browser push (FR-30): the "Alerts on this device" panel on the Alerts page.
// Turning it on lets this browser show DMEAS alerts even when no DMEAS tab is open.
// public/sw.js shows them; DeliveredEverywhere (app/Notifications) sends them.

const panel = document.querySelector('[data-push]');

const supported = 'serviceWorker' in navigator && 'PushManager' in window && 'Notification' in window;

// The public key from config/webpush.php arrives as URL-safe base64; the browser wants raw bytes.
const keyBytes = (base64) => {
    const padded = (base64 + '='.repeat((4 - (base64.length % 4)) % 4)).replace(/-/g, '+').replace(/_/g, '/');
    return Uint8Array.from(atob(padded), (c) => c.charCodeAt(0));
};

const send = async (method, url, subscription) => {
    const response = await fetch(url, {
        method,
        headers: {
            'Content-Type': 'application/json',
            Accept: 'application/json',
            'X-CSRF-TOKEN': document.querySelector('meta[name="csrf-token"]').content,
        },
        body: JSON.stringify({
            ...subscription.toJSON(),
            content_encoding: (PushManager.supportedContentEncodings || ['aes128gcm'])[0],
        }),
    });
    if (!response.ok) {
        throw new Error(`The server answered ${response.status}`);
    }

    return response.json();
};

const texts = {
    unsupported: "This browser can't show DMEAS alerts while the site is closed. You still get them by email and text message.",
    blocked: 'Notifications are blocked for DMEAS in this browser. Allow them in the site settings (the icon left of the address), then reload this page.',
    off: 'Get a notification on this device as soon as an alert arrives, even when DMEAS is closed.',
    on: 'On. This device shows DMEAS alerts even when the site is closed, while the browser is running. Logging out turns it off.',
    failed: "That didn't work. Check your internet connection and try again.",
};

if (panel) {
    const status = panel.querySelector('[data-push-status]');
    const button = panel.querySelector('[data-push-button]');

    const show = (state) => {
        status.textContent = texts[state];
        button.hidden = !['on', 'off', 'failed'].includes(state);
        button.textContent = state === 'on' ? 'Turn off' : 'Turn on';
        button.className = state === 'on' ? 'btn btn-outline-dark' : 'btn btn-dark';
        panel.dataset.pushState = state;
        panel.hidden = false;
    };

    const subscription = async () => (await navigator.serviceWorker.getRegistration('/'))?.pushManager.getSubscription();

    const turnOn = async () => {
        const permission = await Notification.requestPermission(); // the browser asks the person
        if (permission !== 'granted') {
            show(permission === 'denied' ? 'blocked' : 'off');
            return;
        }

        const registration = await navigator.serviceWorker.register('/sw.js');
        await navigator.serviceWorker.ready;

        const options = { userVisibleOnly: true, applicationServerKey: keyBytes(panel.dataset.pushKey) };
        let current = await registration.pushManager.getSubscription();

        // Made with an older key (the server's keys were changed): it can't be used, start again.
        const oldKey = current?.options.applicationServerKey;
        if (oldKey && new Uint8Array(oldKey).join() !== options.applicationServerKey.join()) {
            await current.unsubscribe();
            current = null;
        }
        current ??= await registration.pushManager.subscribe(options);

        await send('POST', '/push-subscriptions', current);
        show('on');
    };

    const turnOff = async () => {
        const current = await subscription();
        if (current) {
            await send('DELETE', '/push-subscriptions', current);
            await current.unsubscribe();
        }
        show('off');
    };

    button?.addEventListener('click', async () => {
        button.disabled = true;
        try {
            await (panel.dataset.pushState === 'on' ? turnOff() : turnOn());
        } catch (error) {
            console.error('Push:', error);
            show('failed');
        } finally {
            button.disabled = false;
        }
    });

    // On page load: is this device already on, for the person who is logged in now?
    // This only checks and refreshes; it never turns push on for anyone by itself.
    (async () => {
        if (!supported) {
            show('unsupported');
            return;
        }
        if (Notification.permission === 'denied') {
            show('blocked');
            return;
        }

        const current = await subscription();
        if (!current || Notification.permission !== 'granted') {
            show('off');
            return;
        }

        try {
            const answer = await send('POST', '/push-subscriptions/check', current);
            show(answer.on ? 'on' : 'off');
        } catch {
            show('off');
        }
    })();
}
