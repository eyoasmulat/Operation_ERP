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
            <Breadcrumbs items={breadcrumbs} />

            <div>
                <h1 className="text-[28px] leading-tight font-bold tracking-tight text-foreground">{title}</h1>
                {description && <p className="mt-1.5 max-w-3xl text-sm text-muted-foreground">{description}</p>}
            </div>

            <form onSubmit={onSubmit} noValidate className="space-y-5">
                <ValidationSummary errors={errors} />

                {children}

                <div className="sticky bottom-0 z-10 -mx-1 flex flex-wrap items-center justify-end gap-3 rounded-2xl border border-border bg-card/95 px-5 py-3 shadow-sm backdrop-blur">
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

export function FormSection({ title, description, children }: { title: string; description?: string; children: ReactNode }) {
    return (
        <section className="rounded-2xl border border-border bg-card p-6 shadow-xs">
            <h2 className="text-base font-bold tracking-tight text-foreground">{title}</h2>
            {description && <p className="mt-1 text-sm text-muted-foreground">{description}</p>}
            <div className="mt-5">{children}</div>
        </section>
    );
}
