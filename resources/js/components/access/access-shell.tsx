import { type ReactNode } from 'react';
import { Head } from '@inertiajs/react';
import { Breadcrumbs, type Crumb } from '@/components/common/detail-header';
import FlashMessage from '@/components/common/flash-message';
import ModuleSubnav, { type SubnavItem } from '@/components/common/module-subnav';
import { cn } from '@/lib/utils';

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
    /** Whether to render the mobile subnav strip. Defaults to true when header is shown. */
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
    const isHero = variant === 'hero';
    const showSubnav = subnav !== false && !hideHeader;

    return (
        <>
            <Head title={title} />

            <div className="space-y-6">
                {!hideHeader ? (
                    <header className="page-band relative -mx-4 -mt-6 overflow-hidden border-b border-border bg-card px-4 pt-6 pb-5 sm:-mx-8 sm:px-8">
                        <span
                            className={cn(
                                'absolute inset-x-0 top-0 h-[3px]',
                                isHero ? 'bg-gradient-to-r from-[#0057C6] via-[#1E88E5] to-[#38BDF8]' : 'bg-primary',
                            )}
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

                <FlashMessage />

                {children}
            </div>
        </>
    );
}
