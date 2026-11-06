import { Link } from '@inertiajs/react';
import type { FormEvent, ReactNode } from 'react';
import { Breadcrumbs, type Crumb } from '@/components/common/detail-header';
import { Button } from '@/components/shadcn/button';
import ValidationSummary from '@/components/ui/validation-summary';

type Props = {
    breadcrumbs: Crumb[];
    title: string;
    description?: string;
    onSubmit: (event: FormEvent<HTMLFormElement>) => void;
    errors: Record<string, string>;
    cancelHref: string;
    submitLabel: string;
    processing?: boolean;
    /** Extra buttons shown beside Cancel / Save (e.g. "Save as draft"). */
    extraActions?: ReactNode;
    children: ReactNode;
};

/**
 * Shared layout for create / edit pages: breadcrumbs, title, white section cards (FormSection),
 * and a sticky action bar so Save and Cancel are always reachable on long forms.
 */
export default function FormPage({ breadcrumbs, title, description, onSubmit, errors, cancelHref, submitLabel, processing = false, extraActions, children }: Props) {
    return (
        <div className="space-y-5">
            {/* Full-bleed header band — same chapter-opening as PageHeader / AccessShell. */}
            <header className="page-band relative -mx-4 -mt-6 overflow-hidden border-b border-[#DCE7F5] px-4 pt-6 pb-5 sm:-mx-8 sm:px-8">
                <span className="absolute inset-x-0 top-0 h-[3px] bg-[#0057C6]" aria-hidden="true" />
                <div className="relative z-10">
                    <Breadcrumbs items={breadcrumbs} />
                    <h1 className="mt-2 text-2xl font-black tracking-tight text-foreground lg:text-[32px] lg:leading-[1.15]">{title}</h1>
                    {description && <p className="mt-1.5 max-w-3xl text-sm text-muted-foreground">{description}</p>}
                </div>
            </header>

            <form onSubmit={onSubmit} noValidate className="space-y-5">
                <ValidationSummary errors={errors} />

                {children}

                <div className="sticky bottom-0 z-10 -mx-1 flex flex-wrap items-center justify-end gap-3 rounded-2xl border border-border bg-card/95 p-4 shadow-3 backdrop-blur-md">
                    {extraActions}
                    <Button variant="outline" asChild>
                        <Link href={cancelHref}>Cancel</Link>
                    </Button>
                    <Button type="submit" disabled={processing}>
                        {submitLabel}
                    </Button>
                </div>
            </form>
        </div>
    );
}

export function FormSection({ title, description, icon, children }: { title: string; description?: string; icon?: ReactNode; children: ReactNode }) {
    return (
        <section className="overflow-hidden rounded-2xl border border-border bg-card shadow-card">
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
