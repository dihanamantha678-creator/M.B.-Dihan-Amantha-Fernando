/*
 * DMEAS service worker (FR-30). The browser runs this file in the background, even when no
 * DMEAS tab is open, as long as the browser itself is running. It does two things only:
 * shows a push notification when one arrives, and opens the right page when it is clicked.
 * It caches nothing: DMEAS always needs live data.
 */

self.addEventListener('push', (event) => {
    let message = {};
    try {
        message = event.data ? event.data.json() : {};
    } catch {
        message = { title: 'DMEAS', body: event.data ? event.data.text() : '' };
    }

    event.waitUntil(self.registration.showNotification(message.title || 'DMEAS', {
        body: message.body || '',
        icon: message.icon || '/icons/dmeas-192.png',
        badge: '/icons/dmeas-badge-96.png',
        tag: message.tag,
        renotify: Boolean(message.tag), // a newer update about the same incident still makes a sound
        data: message.data || {},
    }));
});

self.addEventListener('notificationclick', (event) => {
    event.notification.close();

    // Only ever open a DMEAS page, whatever the message says.
    let url = new URL('/alerts', self.location.origin);
    try {
        const wanted = new URL(event.notification.data?.url || '/alerts', self.location.origin);
        if (wanted.origin === self.location.origin) {
            url = wanted;
        }
    } catch {
        // keep /alerts
    }

    event.waitUntil((async () => {
        const windows = await self.clients.matchAll({ type: 'window', includeUncontrolled: true });
        const open = windows.find((client) => client.url === url.href);

        return open ? open.focus() : self.clients.openWindow(url.href);
    })());
});
