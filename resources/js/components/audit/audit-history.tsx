import { usePage } from '@inertiajs/react';
import { ChevronDown, History } from 'lucide-react';
import { lazy, Suspense, useState } from 'react';
import { cn } from '@/lib/utils';

const AuditTimeline = lazy(() => import('@/components/audit/audit-timeline'));

type Shared = { auth: { permissions?: string[] } };

/**
 * "History" panel for a module page. Renders nothing unless the viewer holds audit_logs.view.
 * `type` must be a key of config('audit.subjects'); the timeline is only fetched once the panel is opened.
 */
export default function AuditHistory({ type, id }: { type: string; id: number }) {
    const { auth } = usePage<Shared>().props;
    const [open, setOpen] = useState(false);

    if (!(auth.permissions ?? []).includes('audit_logs.view')) {
        return null;
    }

    return (
        <section className="mt-6 overflow-hidden rounded-2xl border border-border bg-card p-4 shadow-2xs">
            <button
                type="button"
                aria-expanded={open}
                onClick={() => setOpen((value) => !value)}
                className="flex w-full items-center justify-between gap-2 text-xs font-bold tracking-wider text-muted-foreground uppercase transition-colors hover:text-primary focus-visible:ring-3 focus-visible:ring-ring/30 focus-visible:outline-none"
            >
                <span className="flex items-center gap-2 text-sm font-semibold text-foreground">
                    <History className="size-4 text-primary" /> Audit History & Changes
                </span>
                <ChevronDown className={cn('size-4 text-muted-foreground transition-transform duration-200', open && 'rotate-180')} />
            </button>
            {open && (
                <div className="mt-4 border-t border-border pt-4">
                    <Suspense fallback={<p className="text-sm text-muted-foreground">Loading history timeline…</p>}>
                        <AuditTimeline type={type} id={id} />
                    </Suspense>
                </div>
            )}
        </section>
    );
}
