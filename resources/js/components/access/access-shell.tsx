import { ReactNode } from 'react';
import { Head, Link, usePage } from '@inertiajs/react';

type ShellProps = {
    auth: {
        user: { name: string };
        // Names only, used to hide links. The server re-checks every request.
        permissions: string[];
    };
    flash?: { status?: string | null };
    errors: Record<string, string>;
};

type AccessShellProps = {
    title: string;
    children: ReactNode;
};

export default function AccessShell({ title, children }: AccessShellProps) {
    const { auth, flash, errors } = usePage<ShellProps>().props;
    const can = (permission: string) => auth.permissions.includes(permission);

    const links = [
        { href: '/dashboard', label: 'Dashboard', show: true },
        { href: '/employees', label: 'Employees', show: can('employees.view') },
        { href: '/organization/units', label: 'Organization', show: can('organizational_units.view') },
        { href: '/accounts', label: 'Accounts', show: can('accounts.view') },
        { href: '/access/roles', label: 'Roles', show: can('roles.view') },
        { href: '/access/users', label: 'User access', show: can('roles.assign') || can('access_grants.view') || can('access_grants.manage') },
        { href: '/access/cross-unit', label: 'Cross-department', show: can('access_sharing.manage') },
    ].filter((link) => link.show);

    return (
        <>
            <Head title={title} />
            <div className="min-h-screen bg-slate-50">
                <header className="border-b border-slate-200 bg-white">
                    <div className="mx-auto flex max-w-6xl flex-wrap items-center justify-between gap-3 px-6 py-4">
                        <nav className="flex flex-wrap items-center gap-5" aria-label="Main">
                            {links.map((link) => (
                                <Link
                                    key={link.href}
                                    href={link.href}
                                    className="text-sm font-medium text-slate-600 hover:text-slate-900"
                                >
                                    {link.label}
                                </Link>
                            ))}
                        </nav>
                        <div className="flex items-center gap-4">
                            <span className="text-sm text-slate-600">{auth.user.name}</span>
                            <Link as="button" method="post" href="/logout" className="text-sm font-medium text-indigo-600 hover:text-indigo-800">
                                Log out
                            </Link>
                        </div>
                    </div>
                </header>

                <main className="mx-auto max-w-6xl space-y-6 px-6 py-8">
                    <h1 className="text-2xl font-semibold text-slate-900">{title}</h1>

                    {flash?.status && (
                        <p role="status" className="rounded-lg bg-indigo-50 px-3 py-2 text-sm text-indigo-800 ring-1 ring-indigo-200">
                            {flash.status}
                        </p>
                    )}
                    {errors.access && (
                        <p role="alert" className="rounded-lg bg-red-50 px-3 py-2 text-sm text-red-700 ring-1 ring-red-200">
                            {errors.access}
                        </p>
                    )}

                    {children}
                </main>
            </div>
        </>
    );
}
