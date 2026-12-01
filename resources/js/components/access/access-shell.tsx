import { type ReactNode } from 'react';
import { Head, usePage } from '@inertiajs/react';
import { Breadcrumbs, type Crumb } from '@/components/common/detail-header';
import FlashMessage from '@/components/common/flash-message';
import ModuleSubnav, { type SubnavItem } from '@/components/common/module-subnav';
import { cn } from '@/lib/utils';

function isAccessRoute(url: string): boolean {
    const pathname = url.split('?')[0];

    return (
        pathname === '/access' ||
        pathname.startsWith('/access/') ||
        pathname === '/accounts' ||
        pathname.startsWith('/accounts/') ||
        pathname === '/workflow/task' ||
        pathname.startsWith('/workflow/task/')
    );
}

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
    /** Opt in to the Access subnav or provide custom items for another module. */
    /** Whether to render the mobile subnav strip. Defaults to true on Access routes when header is shown, or accepts custom items. */
    subnav?: boolean | SubnavItem[];
    children: ReactNode;
};

export default function AccessShell({
    title,
    description,
    actions,
    breadcrumbs,
    hideHeader = false,
    variant = 'plain',
    subnav,
    children,
}: AccessShellProps) {
    const { url } = usePage();
    const isHero = variant === 'hero';
    const showSubnav = !hideHeader && (subnav === true || Array.isArray(subnav));
        !hideHeader &&
            Array.isArray(subnav) ||
            (subnav === undefined && isAccessRoute(url));

    return (

        <>
            <Head title={title} />

            <div className="space-y-6 print:space-y-0">
                {!hideHeader ? (
                    <header className="page-band relative -mx-4 -mt-6 overflow-hidden border-b border-border bg-card px-4 pt-6 pb-5 sm:-mx-8 sm:px-8">
                        <span
                            className="absolute inset-x-0 top-0 h-1 bg-linear-to-r from-[#0057C6] to-[#4DA3FF]"
                            aria-hidden="true"
                        />

                        <div className="relative z-10 space-y-3">
                            {breadcrumbs && (
                                <Breadcrumbs
                                    items={breadcrumbs}
                                    className="text-xs text-muted-foreground [&_a]:text-muted-foreground [&_a:hover]:text-primary [&_span.font-semibold]:text-foreground"
                                />
                            )}
                            <div className="flex flex-col gap-4 sm:flex-row sm:items-end sm:justify-between">
                                <div>
                                    <h1 className="text-2xl font-black tracking-tight text-foreground lg:text-[32px] lg:leading-[1.15]">{title}</h1>
                                    {description && <p className="mt-1.5 max-w-3xl text-sm text-muted-foreground">{description}</p>}
                                </div>
                                {actions && <div className="flex flex-wrap items-center gap-2">{actions}</div>}
                            </div>
                        </div>
                    </header>
                ) : (
                    breadcrumbs && <Breadcrumbs items={breadcrumbs} />
                )}

                {showSubnav && (
                    Array.isArray(subnav) ? (
                        <ModuleSubnav items={subnav} className="lg:hidden" />
                    ) : (
                        <ModuleSubnav module="access" className="lg:hidden" />
                    )
                )}

                <div className="print:hidden">
                    <FlashMessage />
                </div>

                {children}
            </div>
        </>
    );
}
