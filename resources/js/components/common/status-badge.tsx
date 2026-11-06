const cobalt = 'border border-[#C9DAF4] bg-[#E8F1FF] text-[#003F94]';
const emerald = 'border border-[#ABEFC6] bg-[#ECFDF3] text-[#067647]';
const amber = 'border border-[#FDE68A] bg-[#FFF1CF] text-[#6B4200]';
const rose = 'border border-[#FECDCA] bg-[#FEF3F2] text-[#B42318]';
const slate = 'border border-[#D5DEEC] bg-[#EEF3FA] text-[#5B6B86]';

const styles: Record<string, string> = {
    new: cobalt,
    open: cobalt,
    planned: cobalt,
    proposal: amber,
    contacted: amber,
    pending: amber,
    qualified: emerald,
    qualification: cobalt,
    negotiation: cobalt,
    unqualified: slate,
    converted: emerald,
    active: emerald,
    inactive: slate,
    completed: emerald,
    done: emerald,
    resolved: emerald,
    won: emerald,
    lost: rose,
    cancelled: rose,
    overdue: rose,
    urgent: rose,
    high: amber,
    medium: cobalt,
    low: slate,
    blue: cobalt,
    green: emerald,
    red: rose,
    slate: slate,
    emerald: emerald,
    amber: amber,
    rose: rose,
    indigo: cobalt,
    purple: cobalt,
    violet: cobalt,
    cyan: cobalt,
    orange: amber,
    teal: emerald,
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
