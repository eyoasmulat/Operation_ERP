const styles: Record<string, string> = {
    new: 'bg-sky-100 text-sky-800',
    contacted: 'bg-amber-100 text-amber-800',
    qualified: 'bg-emerald-100 text-emerald-800',
    unqualified: 'bg-slate-200 text-slate-700',
    converted: 'bg-indigo-100 text-indigo-800',
    active: 'bg-emerald-100 text-emerald-800',
    inactive: 'bg-slate-200 text-slate-700',
};

export default function StatusBadge({ status, label }: { status: string; label?: string }) {
    return (
        <span
            className={`inline-flex rounded-full px-2.5 py-0.5 text-xs font-medium ${
                styles[status] ?? 'bg-slate-100 text-slate-700'
            }`}
        >
            {label ?? status}
        </span>
    );
}
