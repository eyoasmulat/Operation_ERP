import { Link, router, usePage } from '@inertiajs/react';
import { Bell } from 'lucide-react';
import { useEffect, useRef, useState } from 'react';
import { Button } from '@/components/shadcn/button';
import { getEcho } from '@/lib/echo';
import type { SharedProps } from '../../types';

const PULSE_INTERVAL_MS = 5_000;

export default function NotificationBell() {
    const { notifications, auth } = usePage<SharedProps>().props;
    const serverUnread = notifications?.unread_count ?? 0;
    const [optimisticUnread, setOptimisticUnread] = useState<number | null>(null);
    const unread = optimisticUnread ?? serverUnread;
    const userId = auth.user?.id;
    const lastUnreadRef = useRef<number>(serverUnread);
    const lastLatestIdRef = useRef<string | null | undefined>(undefined);
    const checkingRef = useRef(false);

    useEffect(() => {
        lastUnreadRef.current = serverUnread;
        setOptimisticUnread(null);
    }, [serverUnread]);

    useEffect(() => {
        if (!userId) {
            return;
        }

        const syncInertiaProps = () => {
            if (window.location.pathname === '/notifications') {
                router.reload();
            } else if (window.location.pathname === '/dashboard') {
                router.reload({ only: ['notifications', 'dashboard'] });
            } else {
                router.reload({ only: ['notifications'] });
            }
        };

        const checkPulse = async () => {
            if (checkingRef.current || document.visibilityState !== 'visible') {
                return;
            }

            checkingRef.current = true;
            try {
                const res = await fetch('/notifications/pulse', {
                    method: 'GET',
                    credentials: 'same-origin',
                    headers: {
                        Accept: 'application/json',
                        'X-Requested-With': 'XMLHttpRequest',
                    },
                });

                if (!res.ok) {
                    return;
                }

                const data = (await res.json()) as { unread_count?: number; latest_id?: string | null };
                const nextCount = typeof data.unread_count === 'number' ? data.unread_count : lastUnreadRef.current;
                const nextLatest = data.latest_id ?? null;
                const isFirstSeed = lastLatestIdRef.current === undefined;

                const countChanged = nextCount !== lastUnreadRef.current;
                const latestChanged = !isFirstSeed && nextLatest !== lastLatestIdRef.current;

                lastUnreadRef.current = nextCount;
                lastLatestIdRef.current = nextLatest;

                if (countChanged || latestChanged) {
                    setOptimisticUnread(nextCount);
                    syncInertiaProps();
                }
            } catch {
                // Ignore transient network hiccups; next 5s tick will retry.
            } finally {
                checkingRef.current = false;
            }
        };

        const echo = getEcho();
        let echoTimer: number | undefined;
        let pulseTimer: number | undefined;

        const onVisible = () => {
            if (document.visibilityState === 'visible') {
                void checkPulse();
            }
        };

        document.addEventListener('visibilitychange', onVisible);
        window.addEventListener('focus', onVisible);

        if (echo) {
            const name = `App.Models.User.${userId}`;
            const onSocketPing = () => {
                window.clearTimeout(echoTimer);
                echoTimer = window.setTimeout(() => {
                    void checkPulse();
                }, 100);
            };
            echo.private(name).listen('.notifications.changed', onSocketPing);

            return () => {
                window.clearTimeout(echoTimer);
                document.removeEventListener('visibilitychange', onVisible);
                window.removeEventListener('focus', onVisible);
                echo.leave(name);
            };
        }

        // cPanel / zero-daemon mode: lightweight 5s JSON pulse (~45 bytes) that only reloads Inertia when data changes.
        void checkPulse();
        pulseTimer = window.setInterval(() => {
            void checkPulse();
        }, PULSE_INTERVAL_MS);

        return () => {
            window.clearInterval(pulseTimer);
            document.removeEventListener('visibilitychange', onVisible);
            window.removeEventListener('focus', onVisible);
        };
    }, [userId]);

    return (
        <Button
            variant="ghost"
            size="icon"
            className="relative size-10 rounded-xl border border-[#C8DCF8] bg-[#F5F8FD] text-[#0A1F44] shadow-2xs transition-all hover:border-[#BED6F7] hover:bg-[#E8F1FF] hover:text-[#0057C6]"
            aria-label={unread > 0 ? `Notifications, ${unread} unread` : 'Notifications'}
            asChild
        >
            <Link href="/notifications" prefetch>
                <Bell className="size-[18px]" />
                {unread > 0 ? (
                    <span className="absolute -top-1 -right-1 flex h-4 min-w-4 items-center justify-center rounded-full bg-[linear-gradient(135deg,#E53E3E_0%,#DD6B20_100%)] px-1 text-[10px] font-bold text-white shadow-[0_0_8px_rgba(229,62,62,0.6)] ring-2 ring-white">
                        {unread > 99 ? '99+' : unread}
                    </span>
                ) : null}
            </Link>
        </Button>
    );
}
