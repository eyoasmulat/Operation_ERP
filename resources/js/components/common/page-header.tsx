import { Link } from '@inertiajs/react';
import { ArrowLeft } from 'lucide-react';
import type { ReactNode } from 'react';
import { cn } from '../../lib/utils';

export type Crumb = { label: string; href?: string };

type Props = {
    title: string;
    description?: string;
    actions?: ReactNode;
    /** Optional trail shown above the title, e.g. [{ label: 'CRM' }, { label: 'Leads' }]. */
    breadcrumbs?: Crumb[];
    /**
     * Top rule style on the header band: 'hero' draws the gradient brand line
     * (lists/dashboards), 'plain' (default) draws a solid cobalt line (forms/detail).
     */
    variant?: 'hero' | 'plain';
    /** Optional back URL to navigate back to previous screen (shows '<--' icon button). */
    backUrl?: string;
    /** Optional back click handler if navigating via history or custom action. */
    onBack?: () => void;
    /** Optional badge pill placed directly beside the title. */
    badge?: ReactNode;
    /** Optional metadata chips/pills placed next to or beneath the title. */
    meta?: ReactNode;
};

export default function PageHeader({
    title,
    description,
    actions,
    breadcrumbs,
    variant = 'plain',
    backUrl,
    onBack,
    badge,
    meta,
}: Props) {
    const isHero = variant === 'hero';

    return (
        /*
         * Full-bleed header band. The negative margins cancel <main>'s gutters so the
         * band runs edge to edge — a "chapter opening" that gives every page structure
         * instead of another floating card.
         */
        <header className="page-band relative -mx-4 -mt-6 mb-6 overflow-hidden border-b border-[#DCE7F5] px-4 pt-6 pb-5 sm:-mx-8 sm:px-8">
            {/* Cobalt top rule — the brand line that opens every page. */}
            <span
                className={cn(
                    'absolute inset-x-0 top-0 h-[3px]',
                    isHero ? 'bg-gradient-to-r from-[#0057C6] via-[#1E88E5] to-[#38BDF8]' : 'bg-[#0057C6]',
                )}
                aria-hidden="true"
            />

            {breadcrumbs && breadcrumbs.length > 0 && (
                <nav
                    aria-label="Breadcrumb"
                    className="relative z-10 mb-2 flex flex-wrap items-center gap-1.5 text-xs font-medium text-[#5B6B86]"
                >
                    {breadcrumbs.map((crumb, index) => {
                        const last = index === breadcrumbs.length - 1;

                        return (
                            <span key={`${crumb.label}-${index}`} className="inline-flex items-center gap-1.5">
                                {crumb.href && !last ? (
                                    <Link href={crumb.href} className="transition-colors hover:text-[#0057C6]">
                                        {crumb.label}
                                    </Link>
                                ) : (
                                    <span className={cn(last && 'font-bold text-[#0A1F44]')}>{crumb.label}</span>
                                )}
                                {!last && (
                                    <span aria-hidden="true" className="text-[#C8DCF8]">
                                        /
                                    </span>
                                )}
                            </span>
                        );
                    })}
                </nav>
            )}

            <div className="relative z-10 flex flex-wrap items-end justify-between gap-4">
                <div className="flex items-start gap-3.5">
                    {(backUrl || onBack) && (
                        backUrl ? (
                            <Link
                                href={backUrl}
                                aria-label="Go back"
                                title="Back to previous page"
                                className="group mt-0.5 inline-flex size-9 shrink-0 items-center justify-center rounded-xl border border-input bg-card/90 text-muted-foreground shadow-xs transition-all hover:border-[#0057C6] hover:bg-secondary hover:text-[#0057C6] active:scale-95"
                            >
                                <ArrowLeft className="size-4.5 transition-transform group-hover:-translate-x-0.5" />
                            </Link>
                        ) : (
                            <button
                                type="button"
                                onClick={onBack}
                                aria-label="Go back"
                                title="Back to previous page"
                                className="group mt-0.5 inline-flex size-9 shrink-0 items-center justify-center rounded-xl border border-input bg-card/90 text-muted-foreground shadow-xs transition-all hover:border-[#0057C6] hover:bg-secondary hover:text-[#0057C6] active:scale-95"
                            >
                                <ArrowLeft className="size-4.5 transition-transform group-hover:-translate-x-0.5" />
                            </button>
                        )
                    )}

                    <div className="min-w-0">
                        <div className="flex flex-wrap items-center gap-2.5">
                            <h1 className="text-2xl font-black tracking-tight text-[#0A1F44] lg:text-[30px] lg:leading-[1.15]">
                                {title}
                            </h1>
                            {badge}
                        </div>
                        {(description || meta) && (
                            <div className="mt-1.5 flex flex-wrap items-center gap-2.5 text-sm text-[#5B6B86]">
                                {description && <span className="font-medium">{description}</span>}
                                {description && meta && (
                                    <span className="text-[#C8DCF8]" aria-hidden="true">
                                        •
                                    </span>
                                )}
                                {meta}
                            </div>
                        )}
                    </div>
                </div>

                {actions && <div className="flex flex-wrap items-center gap-2">{actions}</div>}
            </div>
        </header>
    );
}
