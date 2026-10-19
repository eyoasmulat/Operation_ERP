import { Link, usePage } from '@inertiajs/react';
import type { ReactNode } from 'react';
import type { SharedProps } from '../types';

const nav = [
    { href: '/dashboard', label: 'Dashboard' },
    { href: '/leads', label: 'Leads' },
    { href: '/contacts', label: 'Contacts' },
    { href: '/customers', label: 'Customers' },
];

export default function AppLayout({ children }: { children: ReactNode }) {
    const page = usePage<SharedProps>();
    const { auth } = page.props;
    const path = page.url.split('?')[0];

    return (
        <div className="min-h-screen bg-slate-50">
            <header className="border-b border-slate-200 bg-white">
                <div className="mx-auto flex max-w-6xl items-center justify-between px-6 py-4">
                    <div className="flex items-center gap-8">
                        <Link href="/dashboard" className="text-lg font-semibold text-slate-900">
                            ERP
                        </Link>
                        <nav className="flex items-center gap-4">
                            {nav.map((item) => {
                                const active = path === item.href || path.startsWith(`${item.href}/`);

                                return (
                                    <Link
                                        key={item.href}
                                        href={item.href}
                                        className={`text-sm font-medium ${
                                            active ? 'text-indigo-700' : 'text-slate-600 hover:text-slate-900'
                                        }`}
                                    >
                                        {item.label}
                                    </Link>
                                );
                            })}
                        </nav>
                    </div>
                    <div className="flex items-center gap-4">
                        {auth.user && <span className="text-sm text-slate-600">{auth.user.name}</span>}
                        <Link
                            as="button"
                            method="post"
                            href="/logout"
                            className="text-sm font-medium text-indigo-600 hover:text-indigo-800"
                        >
                            Log out
                        </Link>
                    </div>
                </div>
            </header>
            <main className="mx-auto max-w-6xl px-6 py-8">{children}</main>
        </div>
    );
}
