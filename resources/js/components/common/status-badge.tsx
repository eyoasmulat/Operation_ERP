const blue = 'bg-secondary text-secondary-foreground';
const green = 'bg-emerald-50 text-emerald-700';
const amber = 'bg-brand-amber-soft text-brand-amber-ink';
const red = 'bg-red-50 text-red-700';
const violet = 'bg-violet-50 text-violet-700';
const slate = 'bg-muted text-muted-foreground';

const styles: Record<string, string> = {
    new: blue,
    open: blue,
    planned: blue,
    proposal: amber,
    contacted: amber,
    pending: amber,
    qualified: green,
    qualification: blue,
    negotiation: violet,
    unqualified: slate,
    converted: violet,
    active: green,
    inactive: slate,
    completed: green,
    done: green,
    resolved: green,
    won: green,
    lost: red,
    cancelled: red,
    overdue: red,
    urgent: red,
    high: amber,
    medium: blue,
    low: slate,
};

export default function StatusBadge({ status, label }: { status: string; label?: string }) {
    const key = String(status ?? '').toLowerCase();

    return (
        <span
            className={`inline-flex h-6 items-center gap-1.5 rounded-full px-2.5 text-xs font-semibold whitespace-nowrap ${styles[key] ?? slate}`}
        >
            <span aria-hidden="true" className="size-1.5 rounded-full bg-current" />
            {label ?? status}
        </span>
    );
}
