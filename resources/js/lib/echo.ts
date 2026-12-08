import Echo from 'laravel-echo';
import Pusher from 'pusher-js';

type Env = Record<string, string | undefined>;

let instance: Echo<'reverb'> | null | undefined;

function xsrfToken(): string {
    const match = document.cookie.match(/(?:^|;\s*)XSRF-TOKEN=([^;]+)/);

    return match ? decodeURIComponent(match[1]) : '';
}

/** The shared Echo connection, or null when Reverb is not configured (the chat then just polls). */
export function getEcho(): Echo<'reverb'> | null {
    if (instance !== undefined) {
        return instance;
    }

    const env = (import.meta as unknown as { env: Env }).env;
    const key = env.VITE_REVERB_APP_KEY;

    if (!key) {
        instance = null;

        return instance;
    }

    try {
        (window as unknown as { Pusher: typeof Pusher }).Pusher = Pusher;

        const scheme = env.VITE_REVERB_SCHEME ?? 'http';
        const configuredHost = env.VITE_REVERB_HOST;
        const wsHost =
            !configuredHost || configuredHost === 'localhost' || configuredHost === '127.0.0.1'
                ? window.location.hostname
                : configuredHost;

        instance = new Echo({
            broadcaster: 'reverb',
            key,
            wsHost,
            wsPort: Number(env.VITE_REVERB_PORT ?? 8080),
            wssPort: Number(env.VITE_REVERB_PORT ?? 443),
            forceTLS: scheme === 'https',
            enabledTransports: ['ws', 'wss'],
            authEndpoint: '/broadcasting/auth',
            auth: { headers: { 'X-XSRF-TOKEN': xsrfToken() } },
        });
    } catch {
        instance = null;
    }

    return instance;
}
