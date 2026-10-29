import { Link } from '@inertiajs/react';
import type { ReactNode } from 'react';

export type Crumb = { label: string; href?: string };

type Props = {
    title: string;
    description?: string;
    actions?: ReactNode;
    /** Optional trail shown above the title, e.g. [{ label: 'CRM' }, { label: 'Leads' }]. */
    breadcrumbs?: Crumb[];
};

export default function PageHeader({ title, description, actions, breadcrumbs }: Props) {
    return (
        <div className="mb-6">
            {breadcrumbs && breadcrumbs.length > 0 && (
                <nav aria-label="Breadcrumb" className="mb-2 flex flex-wrap items-center gap-1.5 text-[13px] text-muted-foreground">
                    {breadcrumbs.map((crumb, index) => {
                        const last = index === breadcrumbs.length - 1;

                        return (
                            <span key={`${crumb.label}-${index}`} className="inline-flex items-center gap-1.5">
                                {crumb.href && !last ? (
                                    <Link href={crumb.href} className="hover:text-primary">
                                        {crumb.label}
                                    </Link>
                                ) : (
                                    <span className={last ? 'font-semibold text-foreground' : undefined}>{crumb.label}</span>
                                )}
                                {!last && <span aria-hidden="true">/</span>}
                            </span>
                        );
                    })}
                </nav>
            )}
            <div className="flex flex-wrap items-start justify-between gap-4">
                <div>
                    <h1 className="text-3xl leading-tight font-bold tracking-tight text-foreground">{title}</h1>
                    {description && <p className="mt-1 text-sm text-muted-foreground">{description}</p>}
                </div>
                {actions && <div className="flex flex-wrap items-center gap-2">{actions}</div>}
            </div>
        </div>
    );
}
