export type ChartPoint = { key: string; label: string; value: number; color: string };

const barWidth = (value: number, max: number) => `${Math.max((value / max) * 100, value > 0 ? 2 : 0)}%`;

/** Horizontal bars for a category count. The number stays visible beside the bar. */
export function HorizontalBars({ points }: { points: ChartPoint[] }) {
    const max = Math.max(1, ...points.map((point) => point.value));

    return (
        <ul className="space-y-3">
            {points.map((point) => (
                <li key={point.key} className="grid grid-cols-[minmax(0,9.5rem)_minmax(0,1fr)_2.5rem] items-center gap-3 text-sm">
                    <span className="leading-tight font-medium text-foreground" title={point.label}>
                        {point.label}
                    </span>
                    <span className="block h-2.5 rounded-full bg-muted" role="img" aria-label={`${point.label}: ${point.value}`}>
                        <span className="block h-2.5 rounded-full" style={{ width: barWidth(point.value, max), background: point.color }} />
                    </span>
                    <span className="text-right font-bold tabular-nums text-foreground">{point.value}</span>
                </li>
            ))}
        </ul>
    );
}

/** Vertical bars for an ordered scale, including zeros so a missing score still has a place. */
export function ColumnBars({ points }: { points: ChartPoint[] }) {
    const max = Math.max(1, ...points.map((point) => point.value));

    return (
        <div>
            <div className="flex h-48 items-end gap-3 border-b border-border pt-4">
                {points.map((point) => (
                    <div key={point.key} className="flex h-full min-w-0 flex-1 flex-col items-center justify-end gap-1.5" title={`${point.label}: ${point.value}`}>
                        <span className="text-xs font-bold tabular-nums text-foreground">{point.value}</span>
                        <span
                            className="w-full max-w-16 rounded-t-lg"
                            style={{
                                height: point.value === 0 ? '2px' : `${Math.max((point.value / max) * 100, 4)}%`,
                                background: point.color,
                            }}
                            role="img"
                            aria-label={`${point.label}: ${point.value}`}
                        />
                    </div>
                ))}
            </div>
            <div className="mt-2 flex gap-3">
                {points.map((point) => (
                    <span key={point.key} className="min-w-0 flex-1 text-center text-xs leading-snug text-muted-foreground">
                        <span className="block font-semibold text-foreground">{point.key}</span>
                        {point.label}
                    </span>
                ))}
            </div>
        </div>
    );
}

type Series = { key: string; label: string; color: string };

/** Two counts per row, drawn as bars against the same scale. Rows stay in the order they are given. */
export function GroupedBars({ rows, series }: { rows: { key: string; label: string; values: Record<string, number> }[]; series: Series[] }) {
    const max = Math.max(1, ...rows.flatMap((row) => series.map((item) => row.values[item.key] ?? 0)));

    return (
        <div>
            <div className="mb-4 flex flex-wrap gap-4 text-xs text-muted-foreground">
                {series.map((item) => (
                    <span key={item.key} className="inline-flex items-center gap-1.5">
                        <span className="size-2.5 rounded-sm" style={{ background: item.color }} aria-hidden />
                        {item.label}
                    </span>
                ))}
            </div>
            <ul className="space-y-4">
                {rows.map((row) => (
                    <li key={row.key}>
                        <p className="mb-1.5 text-sm font-medium text-foreground">{row.label}</p>
                        <div className="space-y-1.5">
                            {series.map((item) => {
                                const value = row.values[item.key] ?? 0;

                                return (
                                    <div key={item.key} className="grid grid-cols-[minmax(0,1fr)_2.5rem] items-center gap-3">
                                        <span className="block h-2.5 rounded-full bg-muted" role="img" aria-label={`${row.label} ${item.label}: ${value}`}>
                                            <span className="block h-2.5 rounded-full" style={{ width: barWidth(value, max), background: item.color }} />
                                        </span>
                                        <span className="text-right text-sm font-bold tabular-nums text-foreground">{value}</span>
                                    </div>
                                );
                            })}
                        </div>
                    </li>
                ))}
            </ul>
        </div>
    );
}
