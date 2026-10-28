import { usePage } from '@inertiajs/react';
import { useEffect, useRef, useState } from 'react';
import { getEcho } from '@/lib/echo';
import type { SharedProps } from '../types';

/**
 * Calls onEvent whenever the server says something new happened in chat (a message in the open
 * conversation, or in any direct chat or group of the signed-in person), when the socket
 * reconnects, and when the tab becomes visible again. Returns true while the socket is up.
 * Without Reverb configured it does nothing and returns false, so the caller keeps polling.
 */
export function useChatRealtime(activeId: number | null, onEvent: () => void): boolean {
    const { auth } = usePage<SharedProps>().props;
    const userId = auth.user?.id;
    const [connected, setConnected] = useState(false);
    const handler = useRef(onEvent);

    handler.current = onEvent;

    // Personal channel + connection state.
    useEffect(() => {
        const echo = getEcho();

        if (!echo || !userId) {
            return;
        }

        const connection = (echo as unknown as { connector?: { pusher?: { connection?: { state: string; bind: (e: string, cb: () => void) => void; unbind: (e: string, cb: () => void) => void } } } }).connector?.pusher?.connection;

        const up = () => {
            setConnected(true);
            handler.current(); // catch up on anything missed while offline
        };
        const down = () => setConnected(false);

        if (connection) {
            setConnected(connection.state === 'connected');
            connection.bind('connected', up);
            connection.bind('disconnected', down);
            connection.bind('unavailable', down);
            connection.bind('failed', down);
        }

        const name = `chat.user.${userId}`;

        echo.private(name).listen('.chat.message', () => handler.current());

        const visible = () => {
            if (document.visibilityState === 'visible') {
                handler.current();
            }
        };

        document.addEventListener('visibilitychange', visible);

        return () => {
            document.removeEventListener('visibilitychange', visible);
            echo.leave(name);
            connection?.unbind('connected', up);
            connection?.unbind('disconnected', down);
            connection?.unbind('unavailable', down);
            connection?.unbind('failed', down);
            setConnected(false);
        };
    }, [userId]);

    // The open conversation (needed for channels, which have no member list to ping).
    useEffect(() => {
        const echo = getEcho();

        if (!echo || activeId === null) {
            return;
        }

        const name = `chat.conversation.${activeId}`;

        echo.private(name).listen('.chat.message', () => handler.current());

        return () => {
            echo.leave(name);
        };
    }, [activeId]);

    return connected;
}
