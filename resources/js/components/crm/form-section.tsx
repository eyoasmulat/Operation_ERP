import type { ReactNode } from 'react';
import { cn } from '../../lib/utils';

/** A titled card inside a form, e.g. "Lead details" and "Ownership". */
export default function FormSection({
    title,
    description,
    icon,
    children,
    className,
}: {
    title: string;
    description?: string;
    icon?: ReactNode;
    children: ReactNode;
    className?: string;
}) {
    return (
        <section className={cn('overflow-hidden rounded-2xl border border-border bg-card shadow-card', className)}>
            <div className="card-well flex items-center gap-3 px-6 py-4">
                <div className="grid size-8 shrink-0 place-items-center rounded-lg bg-[#E2EEFD] text-[#0057C6]" aria-hidden="true">
                    {icon ?? <span className="h-3.5 w-1 rounded-full bg-[#0057C6]" />}
                </div>
                <div>
                    <h2 className="text-base font-bold tracking-tight text-foreground">{title}</h2>
                    {description && <p className="mt-0.5 text-xs text-muted-foreground">{description}</p>}
                </div>
            </div>
            <div className="space-y-6 bg-card p-6 md:p-8">{children}</div>
        </section>
    );
}
