import { Head, Link, router, usePage } from '@inertiajs/react';
import { Button } from '@/components/shadcn/button';
import type { SharedProps } from '../../types';

type NotificationRow = {
    id: string;
    event_key: string | null;
    title: string;
    body: string;
    url: string | null;
    read_at: string | null;
    created_at: string | null;
};

type PageLink = { url: string | null; label: string; active: boolean };

type NotificationsPageProps = {
    notifications: {
        data: NotificationRow[];
        links: PageLink[];
    };
    unread_count: number;
};

function relativeTime(iso: string | null): string {
    if (!iso) {
        return '';
    }

    const then = new Date(iso).getTime();
    const seconds = Math.round((Date.now() - then) / 1000);

    if (seconds < 60) {
        return 'just now';
    }

    if (seconds < 3600) {
        return `${Math.floor(seconds / 60)}m ago`;
    }

    if (seconds < 86400) {
        return `${Math.floor(seconds / 3600)}h ago`;
    }

    return `${Math.floor(seconds / 86400)}d ago`;
}

export default function NotificationsIndex() {
    const page = usePage<NotificationsPageProps & SharedProps>();
    const { notifications, unread_count } = page.props;
    const canManage = (page.props.auth.permissions ?? []).includes('notifications.manage');

    function markAllRead() {
        router.post('/notifications/read-all', {}, { preserveScroll: true });
    }

    function openNotification(row: NotificationRow) {
        const visit = () => {
            if (row.url) {
                router.visit(row.url);
            }
        };

        if (row.read_at) {
            visit();

            return;
        }

        router.post(`/notifications/${row.id}/read`, {}, {
            preserveScroll: true,
            onFinish: visit,
        });
    }

    return (
        <>
            <Head title="Notifications" />

            <div className="mb-6 flex flex-wrap items-center justify-between gap-3">
                <div>
                    <h1 className="text-2xl font-semibold tracking-tight text-slate-900">Notifications</h1>
                    <p className="mt-1 text-sm text-slate-500">
                        {unread_count > 0 ? `${unread_count} unread` : 'You are up to date'}
                    </p>
                </div>
                <div className="flex flex-wrap gap-2">
                    {canManage ? (
                        <Button variant="outline" asChild>
                            <Link href="/notifications/settings">Company settings</Link>
                        </Button>
                    ) : null}
                    <Button variant="outline" asChild>
                        <Link href="/notifications/preferences">Preferences</Link>
                    </Button>
                    {unread_count > 0 ? (
                        <Button type="button" variant="secondary" onClick={markAllRead}>
                            Mark all read
                        </Button>
                    ) : null}
                </div>
            </div>

            <div className="overflow-hidden rounded-xl border border-slate-200 bg-white">
                {notifications.data.length === 0 ? (
                    <p className="px-6 py-12 text-center text-sm text-slate-500">No notifications yet.</p>
                ) : (
                    <ul className="divide-y divide-slate-100">
                        {notifications.data.map((row) => (
                            <li key={row.id}>
                                <button
                                    type="button"
                                    onClick={() => openNotification(row)}
                                    className={`flex w-full flex-col gap-1 px-5 py-4 text-left transition hover:bg-slate-50 ${
                                        row.read_at ? 'bg-white' : 'bg-sky-50/60'
                                    }`}
                                >
                                    <div className="flex items-start justify-between gap-3">
                                        <p className={`text-sm ${row.read_at ? 'font-medium text-slate-800' : 'font-semibold text-slate-900'}`}>
                                            {row.title}
                                        </p>
                                        <span className="shrink-0 text-xs text-slate-400">{relativeTime(row.created_at)}</span>
                                    </div>
                                    {row.body ? <p className="text-sm text-slate-600">{row.body}</p> : null}
                                </button>
                            </li>
                        ))}
                    </ul>
                )}
            </div>

            {notifications.links.length > 3 ? (
                <div className="mt-4 flex flex-wrap gap-2">
                    {notifications.links.map((link) => (
                        <Button
                            key={`${link.label}-${link.url}`}
                            variant={link.active ? 'default' : 'outline'}
                            size="sm"
                            disabled={!link.url}
                            onClick={() => link.url && router.get(link.url)}
                            dangerouslySetInnerHTML={{ __html: link.label }}
                        />
                    ))}
                </div>
            ) : null}
        </>
    );
}
