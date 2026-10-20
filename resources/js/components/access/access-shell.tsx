import { ReactNode } from 'react';
import { Head, Link, usePage } from '@inertiajs/react';
import type { SharedProps } from '../../types';

type AccessShellProps = {
    title: string;
    description?: string;
    actions?: ReactNode;
    children: ReactNode;
};

export default function AccessShell({
    title,
    description,
    actions,
    children,
}: AccessShellProps) {
    const { auth, flash, errors } = usePage<SharedProps>().props;

    const can = (permission: string) =>
        auth.permissions.includes(permission);

    const links = [
        { href: '/dashboard', label: 'Dashboard', show: true },
        { href: '/employees', label: 'Employees', show: can('employees.view') },
        { href: '/attendance', label: 'Attendance', show: can('attendance.view') },
        { href: '/leave', label: 'Leave', show: can('leave.view') },
        {
            href: '/organization/units',
            label: 'Organization',
            show: can('organizational_units.view'),
        },
        { href: '/accounts', label: 'Accounts', show: can('accounts.view') },
        { href: '/access/roles', label: 'Roles', show: can('roles.view') },
        {
            href: '/access/users',
            label: 'User access',
            show:
                can('roles.assign') ||
                can('access_grants.view') ||
                can('access_grants.manage'),
        },
        {
            href: '/access/cross-unit',
            label: 'Cross-department',
            show: can('access_sharing.manage'),
        },
    ].filter((link) => link.show);

    return (
        <>
            <Head title={title} />

            <div className="space-y-6">
                <header className="flex flex-col gap-4 border-b border-slate-200 pb-4 sm:flex-row sm:items-center sm:justify-between">
                    <nav
                        className="flex flex-wrap items-center gap-4"
                        aria-label="Main"
                    >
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

                    <div className="flex flex-wrap items-center gap-4">
                        <span className="text-sm text-slate-600">
                            {auth.user?.name ?? 'User'}
                        </span>

                        <Link
                            as="button"
                            method="post"
                            href="/logout"
                            className="text-sm font-medium text-brand-teal hover:opacity-80"
                        >
                            Log out
                        </Link>
                    </div>
                </header>

                <div className="flex flex-col gap-4 sm:flex-row sm:items-start sm:justify-between">
                    <div>
                        <h1 className="text-2xl font-semibold tracking-tight text-slate-900">
                            {title}
                        </h1>

                        {description && (
                            <p className="mt-1 max-w-3xl text-sm text-slate-500">
                                {description}
                            </p>
                        )}
                    </div>

                    {actions && (
                        <div className="flex flex-wrap items-center gap-2">
                            {actions}
                        </div>
                    )}
                </div>

                {flash?.status && (
                    <p
                        role="status"
                        className="rounded-xl bg-brand-teal-soft px-3 py-2 text-sm text-brand-teal ring-1 ring-brand-teal/20"
                    >
                        {flash.status}
                    </p>
                )}

                {errors?.access && (
                    <p
                        role="alert"
                        className="rounded-xl bg-red-50 px-3 py-2 text-sm text-red-700 ring-1 ring-red-200"
                    >
                        {errors.access}
                    </p>
                )}

                {children}
            </div>
        </>
    );
}