import { type ReactNode } from 'react';
import { Head, usePage } from '@inertiajs/react';
import { Breadcrumbs, type Crumb } from '@/components/common/detail-header';
import { cn } from '@/lib/utils';
import type { SharedProps } from '../../types';

type AccessShellProps = {
    title: string;
    description?: string;
    actions?: ReactNode;
    /** Optional trail drawn above the heading, e.g. HR / Leave / Leave types. */
    breadcrumbs?: Crumb[];
    /** Skip the big page heading when the page draws its own header (e.g. the employee profile). */
    hideHeader?: boolean;
    /** Top rule style on the header band: 'hero' draws the gradient brand line, 'plain' (default) a solid cobalt line. */
    variant?: 'hero' | 'plain';
    children: ReactNode;
};

export default function AccessShell({
    title,
    description,
    actions,
    breadcrumbs,
    hideHeader = false,
    variant = 'plain',
    children,
}: AccessShellProps) {
    const { flash, errors } = usePage<SharedProps>().props;
    const isHero = variant === 'hero';

    return (
        <>
            <Head title={title} />

            <div className="space-y-6">
                {!hideHeader ? (
                    /*
                     * Full-bleed header band: negative margins cancel <main>'s gutters so the
                     * band runs edge to edge — same chapter-opening as PageHeader.
                     */
                    <header className="page-band relative -mx-4 -mt-6 overflow-hidden border-b border-[#DCE7F5] px-4 pt-6 pb-5 sm:-mx-8 sm:px-8">
                        <span
                            className={cn(
                                'absolute inset-x-0 top-0 h-[3px]',
                                isHero ? 'bg-gradient-to-r from-[#0057C6] via-[#1E88E5] to-[#38BDF8]' : 'bg-[#0057C6]',
                            )}
                            aria-hidden="true"
                        />

                        <div className="relative z-10 space-y-3">
                            {breadcrumbs && (
                                <Breadcrumbs
                                    items={breadcrumbs}
                                    className="text-xs text-[#5B6B86] [&_a]:text-[#5B6B86] [&_a:hover]:text-[#0057C6] [&_span.font-semibold]:text-[#0A1F44]"
                                />
                            )}
                            <div className="flex flex-col gap-4 sm:flex-row sm:items-end sm:justify-between">
                                <div>
                                    <h1 className="text-2xl font-black tracking-tight text-[#0A1F44] lg:text-[32px] lg:leading-[1.15]">{title}</h1>
                                    {description && <p className="mt-1.5 max-w-3xl text-sm text-[#5B6B86]">{description}</p>}
                                </div>
                                {actions && <div className="flex flex-wrap items-center gap-2">{actions}</div>}
                            </div>
                        </div>
                    </header>
                ) : (
                    breadcrumbs && <Breadcrumbs items={breadcrumbs} />
                )}

                {flash?.status && (
                    <p
                        role="status"
                        className="relative overflow-hidden rounded-xl border border-[#BED6F7] bg-[#E8F1FF] p-3.5 pl-4 text-sm font-semibold text-[#003F94] before:absolute before:inset-y-0 before:left-0 before:w-[3px] before:bg-[#0057C6]"
                    >
                        {flash.status}
                    </p>
                )}

                {errors?.access && (
                    <p role="alert" className="rounded-xl border border-amber-200 bg-brand-amber-soft px-4 py-3 text-sm font-medium text-brand-amber-ink">
                        {errors.access}
                    </p>
                )}

                {children}
            </div>
        </>
    );
}
