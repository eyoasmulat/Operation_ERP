import { Link, router, usePage } from '@inertiajs/react';
import { Bell } from 'lucide-react';
import { useEffect } from 'react';
import { Button } from '@/components/shadcn/button';
import { getEcho } from '@/lib/echo';
import type { SharedProps } from '../../types';

export default function NotificationBell() {
    const { notifications, auth } = usePage<SharedProps>().props;
    const unread = notifications?.unread_count ?? 0;
    const userId = auth.user?.id;

    // Real time: the server pings this person's private channel when a notification is stored.
    // Without Reverb configured nothing happens and the count updates on the next page visit, as before.
    useEffect(() => {
        const echo = getEcho();

        if (!echo || !userId) {
            return;
        }

        let timer: number | undefined;

        const refresh = () => {
            window.clearTimeout(timer);
            timer = window.setTimeout(() => {
                if (window.location.pathname === '/notifications') {
                    router.reload(); // the inbox list too (reloads always preserve scroll/state)
                } else {
                    router.reload({ only: ['notifications'] }); // just the bell count
                }
            }, 300);
        };

        const name = `App.Models.User.${userId}`;

        echo.private(name).listen('.notifications.changed', refresh);

        const visible = () => {
            if (document.visibilityState === 'visible') {
                refresh();
            }
        };

        document.addEventListener('visibilitychange', visible);

        return () => {
            window.clearTimeout(timer);
            document.removeEventListener('visibilitychange', visible);
            echo.leave(name);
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
