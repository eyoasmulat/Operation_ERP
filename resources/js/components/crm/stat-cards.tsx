export type Stat = { label: string; value: number | string };

export default function StatCards({ stats }: { stats?: Stat[] }) {
    if (!stats || stats.length === 0) {
        return null;
    }

    return (
        <div className="mb-5 grid grid-cols-2 gap-3 lg:grid-cols-4">
            {stats.map((stat) => (
                <div key={stat.label} className="rounded-2xl border border-border bg-card px-5 py-4">
                    <p className="text-[28px] leading-none font-bold tracking-tight text-foreground">{stat.value}</p>
                    <p className="mt-2 text-sm text-muted-foreground">{stat.label}</p>
                </div>
            ))}
        </div>
    );
}
