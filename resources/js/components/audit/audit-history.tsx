import { usePage } from '@inertiajs/react';
import { History } from 'lucide-react';
import { lazy, Suspense, useState } from 'react';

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
        <section className="mt-6 rounded-2xl border border-border bg-card p-4">
            <button type="button" aria-expanded={open} onClick={() => setOpen((value) => !value)} className="flex items-center gap-2 text-sm font-semibold focus-visible:ring-[3px] focus-visible:ring-ring/30 focus-visible:outline-none">
                <History className="size-4" /> History
            </button>
            {open && (
                <div className="mt-4">
                    <Suspense fallback={<p className="text-sm text-muted-foreground">Loading…</p>}>
                        <AuditTimeline type={type} id={id} />
                    </Suspense>
                </div>
            )}
        </section>
    );
}
