export type Stat = { label: string; value: number | string };

export default function StatCards({ stats }: { stats?: Stat[] }) {
    if (!stats || stats.length === 0) {
        return null;
    }

    return (
        <div className="mb-6 grid grid-cols-2 gap-4 lg:grid-cols-4">
            {stats.map((stat) => (
                <div
                    key={stat.label}
                    className="relative overflow-hidden rounded-2xl border border-border bg-card p-5 shadow-card transition-all hover:shadow-2"
                >
                    <span className="absolute inset-x-0 top-0 h-[3px] bg-gradient-to-r from-[#0057C6] to-[#38BDF8]" aria-hidden="true" />
                    <p className="text-[11px] font-bold uppercase tracking-[0.06em] text-muted-foreground">{stat.label}</p>
                    <p className="mt-2 text-[30px] font-black tracking-tight text-foreground leading-none">{stat.value}</p>
                </div>
            ))}
        </div>
    );
}
