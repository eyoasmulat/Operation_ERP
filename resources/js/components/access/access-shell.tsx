import { ReactNode } from 'react';
import { Head, usePage } from '@inertiajs/react';
import type { SharedProps } from '../../types';

type AccessShellProps = {
    title: string;
    description?: string;
    actions?: ReactNode;
    /** Skip the big page heading when the page draws its own header (e.g. the employee profile). */
    hideHeader?: boolean;
    children: ReactNode;
};

export default function AccessShell({ title, description, actions, hideHeader = false, children }: AccessShellProps) {
    const { flash, errors } = usePage<SharedProps>().props;

    return (
        <>
            <Head title={title} />

            <div className="space-y-6">
                {!hideHeader && (
                    <div className="flex flex-col gap-4 sm:flex-row sm:items-end sm:justify-between">
                        <div>
                            <h1 className="text-[28px] leading-tight font-bold tracking-tight text-foreground">{title}</h1>

                            {description && <p className="mt-1.5 max-w-3xl text-sm text-muted-foreground">{description}</p>}
                        </div>

                        {actions && <div className="flex flex-wrap items-center gap-2">{actions}</div>}
                    </div>
                )}

                {flash?.status && (
                    <p role="status" className="rounded-xl bg-secondary px-4 py-3 text-sm font-medium text-secondary-foreground">
                        {flash.status}
                    </p>
                )}

                {errors?.access && (
                    <p role="alert" className="rounded-xl bg-brand-amber-soft px-4 py-3 text-sm font-medium text-brand-amber-ink">
                        {errors.access}
                    </p>
                )}

                {children}
            </div>
        </>
    );
}
