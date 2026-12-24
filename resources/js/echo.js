import Echo from 'laravel-echo';
import Pusher from 'pusher-js';

// Live updates (Part 5). Echo talks to the Reverb server over a WebSocket.
// Only pages for logged-in users ask for it (<meta name="dmeas-live"> in layouts/app.blade.php),
// so guest pages such as the login page never open a connection.
if (document.querySelector('meta[name="dmeas-live"]')) {
    window.Pusher = Pusher; // Reverb speaks the same protocol as Pusher, so Echo uses Pusher's client

    window.Echo = new Echo({
        broadcaster: 'reverb',
        key: import.meta.env.VITE_REVERB_APP_KEY,
        wsHost: import.meta.env.VITE_REVERB_HOST,
        wsPort: import.meta.env.VITE_REVERB_PORT ?? 80,
        wssPort: import.meta.env.VITE_REVERB_PORT ?? 443,
        forceTLS: (import.meta.env.VITE_REVERB_SCHEME ?? 'https') === 'https',
        enabledTransports: ['ws', 'wss'],
    });
}
