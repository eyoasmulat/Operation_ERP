import { cn } from '@/lib/utils';

/*
 * Unified status badge design system:
 * - Default / progress / steps sit on the clean brand blue system (eliminating noisy color wars).
 * - Emerald is reserved for positive outcomes (won, active, converted, resolved).
 * - Rose is reserved for critical / terminal negative states (lost, overdue, cancelled, urgent).
 * - Amber is reserved for intermediate warnings (pending, proposal, high).
 * - Slate is used for neutral, draft, or inactive items.
 */
const blue = 'border border-primary/20 bg-primary/5 text-primary';
const emerald = 'border border-emerald-600/20 bg-emerald-600/10 text-emerald-700';
const amber = 'border border-amber-600/20 bg-amber-600/10 text-amber-700';
const rose = 'border border-rose-600/20 bg-rose-600/10 text-rose-700';
const slate = 'border border-border bg-muted/40 text-muted-foreground';

const styles: Record<string, string> = {
    // Brand blue system (main progression states)
    new: blue,
    open: blue,
    planned: blue,
    contacted: blue,
    qualification: blue,
    negotiation: blue,
    in_progress: blue,
    medium: blue,
    blue: blue,
    indigo: blue,
    purple: blue,
    violet: blue,
    cyan: blue,

    // Amber system (needs attention / proposal / pending review)
    proposal: amber,
    pending: amber,
    high: amber,
    orange: amber,
    amber: amber,

    // Emerald system (success / confirmed / active / won)
    qualified: emerald,
    converted: emerald,
    active: emerald,
    completed: emerald,
    done: emerald,
    resolved: emerald,
    won: emerald,
    green: emerald,
    emerald: emerald,
    teal: emerald,

    // Rose system (loss / cancelled / overdue / urgent)
    lost: rose,
    cancelled: rose,
    overdue: rose,
    urgent: rose,
    red: rose,
    rose: rose,

    // Slate system (neutral / inactive / low / unqualified)
    unqualified: slate,
    inactive: slate,
    low: slate,
    slate: slate,
};

export default function StatusBadge({
    status,
    label,
    className,
}: {
    status: string;
    label?: string;
    className?: string;
}) {
    const key = String(status ?? '').toLowerCase().replace(/[\s-]/g, '_');

    return (
        <span
            className={cn(
                'inline-flex h-6 items-center gap-1.5 rounded-full px-2.5 text-xs font-semibold whitespace-nowrap transition-colors',
                styles[key] ?? slate,
                className,
            )}
        >
            <span aria-hidden="true" className="size-1.5 rounded-full bg-current opacity-80" />
            {label ?? status}
        </span>
    );
}
