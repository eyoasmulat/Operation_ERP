import { Link, usePage } from '@inertiajs/react';
import type { AuthenticatedProps } from '../../types';
import NotificationBell from './notification-bell';

export default function TopNav({ onMenuClick }: { onMenuClick: () => void }) {
    const { auth } = usePage<AuthenticatedProps>().props;

    return (
        <header className="flex h-16 items-center justify-between border-b border-slate-200 bg-white px-4 md:px-6">
            <button
                type="button"
                onClick={onMenuClick}
                aria-label="Open menu"
                className="rounded-md p-2 text-slate-600 hover:bg-slate-100 md:hidden"
            >
                ☰
            </button>
            <div className="ml-auto flex items-center gap-3">
                <NotificationBell />
                <span className="text-sm text-slate-600">{auth.user.name}</span>
                <Link
                    as="button"
                    method="post"
                    href="/logout"
                    className="text-sm font-medium text-indigo-600 hover:text-indigo-800"
                >
                    Log out
                </Link>
            </div>
        </header>
    );
}