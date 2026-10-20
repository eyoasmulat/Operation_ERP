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

   

    return (
        <>
            <Head title={title} />

            <div className="space-y-6">
               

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