import { Link, usePage } from '@inertiajs/react';
import { Bell } from 'lucide-react';
import { Button } from '@/components/shadcn/button';
import type { SharedProps } from '../../types';

export default function NotificationBell() {
    const { notifications } = usePage<SharedProps>().props;
    const unread = notifications?.unread_count ?? 0;

    return (
        <Button
            variant="ghost"
            size="icon"
            className="relative ml-auto text-muted-foreground"
            aria-label={unread > 0 ? `Notifications, ${unread} unread` : 'Notifications'}
            asChild
        >
            <Link href="/notifications" prefetch>
                <Bell />
                {unread > 0 ? (
                    <span className="absolute top-1.5 right-1.5 flex h-4 min-w-4 items-center justify-center rounded-full bg-red-600 px-1 text-[10px] font-semibold text-white">
                        {unread > 99 ? '99+' : unread}
                    </span>
                ) : null}
            </Link>
        </Button>
    );
}
