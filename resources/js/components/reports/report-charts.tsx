import { useState } from 'react';
import { pointColor } from '@/components/dashboard/dashboard-charts';

export type ReportPoint = { key: string; label: string; value: number };

function donutSlice(start: number, sweep: number): string {
    const radius = 60;
    const from = start - Math.PI / 2;
    const to = from + sweep;
    const x1 = 84 + radius * Math.cos(from);
    const y1 = 84 + radius * Math.sin(from);
    const x2 = 84 + radius * Math.cos(to);
    const y2 = 84 + radius * Math.sin(to);
    const large = sweep > Math.PI ? 1 : 0;

    return `M ${x1} ${y1} A ${radius} ${radius} 0 ${large} 1 ${x2} ${y2}`;
}

const empty = <p className="text-sm text-slate-500">Nothing to chart for this selection.</p>;

export function ReportColumnChart({ points }: { points: ReportPoint[] }) {
    if (points.length === 0) {
        return empty;
    }

    const max = Math.max(1, ...points.map((point) => point.value));

    return (
        <div>
            <div className="flex h-48 items-end gap-3 border-b border-slate-200 pt-4">
                {points.map((point, index) => (
                    <div key={point.key} className="flex h-full min-w-0 flex-1 flex-col items-center justify-end gap-1.5" title={`${point.label}: ${point.value}`}>
                        <span className="text-xs font-bold tabular-nums text-slate-800">{point.value}</span>
                        <span
                            className="w-full max-w-16 rounded-t-lg"
                            style={{
                                height: `${Math.max((point.value / max) * 100, point.value > 0 ? 4 : 1)}%`,
                                background: pointColor(point.key + point.label, index),
                            }}
                        />
                    </div>
                ))}
            </div>
            <div className="mt-2 flex gap-3">
                {points.map((point) => (
                    <span key={point.key} className="min-w-0 flex-1 text-center text-xs leading-snug text-slate-500" title={point.label}>
                        {point.label}
                    </span>
                ))}
            </div>
        </div>
    );
}

export function ReportDonut({ points }: { points: ReportPoint[] }) {
    const [activeKey, setActiveKey] = useState<string | null>(null);
    const total = points.reduce((sum, point) => sum + point.value, 0);

    if (total <= 0) {
        return empty;
    }

    const gap = points.filter((point) => point.value > 0).length > 1 ? 0.06 : 0;
    let cursor = 0;
    const active = points.find((point) => point.key === activeKey) ?? null;

    return (
        <div className="flex flex-wrap items-center gap-6">
            <div className="relative size-[168px] shrink-0">
                <svg width="168" height="168" viewBox="0 0 168 168" role="img" aria-label={`${total} in total`}>
                    {points.map((point, index) => {
                        if (point.value <= 0) {
                            return null;
                        }

                        const sweep = (point.value / total) * Math.PI * 2;
                        const start = cursor;
                        cursor += sweep;
                        const color = pointColor(point.key + point.label, index);
                        const drawn = Math.max(sweep - gap, sweep * 0.6);
                        const full = points.filter((item) => item.value > 0).length === 1;

                        return full ? (
                            <circle
                                key={point.key}
                                cx="84"
                                cy="84"
                                r="60"
                                fill="none"
                                stroke={color}
                                strokeWidth="18"
                                className="cursor-pointer"
                                onPointerEnter={() => setActiveKey(point.key)}
                                onPointerDown={() => setActiveKey(point.key)}
                                onPointerLeave={(event) => {
                                    if (event.pointerType === 'mouse') {
                                        setActiveKey(null);
                                    }
                                }}
                            >
                                <title>{`${point.label}: ${point.value}`}</title>
                            </circle>
                        ) : (
                            <path
                                key={point.key}
                                d={donutSlice(start + gap / 2, drawn)}
                                fill="none"
                                stroke={color}
                                strokeWidth={activeKey === point.key ? 22 : 18}
                                strokeLinecap="butt"
                                className="cursor-pointer"
                                onPointerEnter={() => setActiveKey(point.key)}
                                onPointerDown={() => setActiveKey(point.key)}
                                onPointerLeave={(event) => {
                                    if (event.pointerType === 'mouse') {
                                        setActiveKey(null);
                                    }
                                }}
                            >
                                <title>{`${point.label}: ${point.value}`}</title>
                            </path>
                        );
                    })}
                </svg>
                <div className="pointer-events-none absolute inset-0 flex flex-col items-center justify-center px-10 text-center">
                    <span className="text-2xl font-bold tabular-nums text-slate-900">{active ? active.value : total}</span>
                    <span className="line-clamp-2 text-xs text-slate-500">{active ? active.label : 'total'}</span>
                </div>
            </div>
            <ul className="grid min-w-36 flex-1 gap-2.5 text-sm">
                {points.map((point, index) => (
                    <li key={point.key} className={`flex items-center gap-2 rounded-lg px-1 ${activeKey === point.key ? 'bg-slate-100' : ''}`}>
                        <span className="size-2.5 rounded-full" style={{ background: pointColor(point.key + point.label, index) }} aria-hidden />
                        <span className="min-w-0 truncate text-slate-700">{point.label}</span>
                        <span className="ml-auto font-semibold tabular-nums text-slate-900">{point.value}</span>
                    </li>
                ))}
            </ul>
        </div>
    );
}

function seriesColor(label: string, fallback: string): string {
    if (/overdue|missed|late/i.test(label)) {
        return '#d92d20';
    }

    if (/released|achieved|delivered/i.test(label)) {
        return '#0f9d6b';
    }

    return fallback;
}

export function ReportGroupedBars({ groups, seriesLabels = ['Planned', 'Delivered'] }: { groups: { key: string; label: string; planned: number; delivered: number }[]; seriesLabels?: [string, string] }) {
    if (groups.length === 0) {
        return empty;
    }

    const max = Math.max(1, ...groups.flatMap((group) => [group.planned, group.delivered]));
    const series = [
        { key: 'planned', label: seriesLabels[0], color: seriesColor(seriesLabels[0], '#0057C6') },
        { key: 'delivered', label: seriesLabels[1], color: seriesColor(seriesLabels[1], '#0f9d6b') },
    ] as const;

    return (
        <div>
            <div className="mb-3 flex gap-4 text-xs text-slate-600">
                {series.map((item) => (
                    <span key={item.key} className="inline-flex items-center gap-1.5">
                        <span className="size-2.5 rounded-sm" style={{ background: item.color }} aria-hidden />
                        {item.label}
                    </span>
                ))}
            </div>
            <div className="flex h-48 items-end gap-8 border-b border-slate-200 pt-4">
                {groups.map((group) => (
                    <div key={group.key} className="flex h-full min-w-0 flex-1 items-end justify-center gap-2">
                        {series.map((item) => {
                            const value = group[item.key];

                            return (
                                <div key={item.key} className="flex h-full w-10 flex-col items-center justify-end gap-1.5" title={`${group.label} ${item.label}: ${value}`}>
                                    <span className="text-xs font-bold tabular-nums text-slate-800">{value}</span>
                                    <span
                                        className="w-full rounded-t-lg"
                                        style={{
                                            height: `${Math.max((value / max) * 100, value > 0 ? 4 : 1)}%`,
                                            background: item.color,
                                        }}
                                    />
                                </div>
                            );
                        })}
                    </div>
                ))}
            </div>
            <div className="mt-2 flex gap-8">
                {groups.map((group) => (
                    <span key={group.key} className="min-w-0 flex-1 truncate text-center text-xs text-slate-500" title={group.label}>
                        {group.label}
                    </span>
                ))}
            </div>
        </div>
    );
}

export function ReportSeriesBars({
    groups,
    series,
}: {
    groups: { key: string; label: string; values: Record<string, number> }[];
    series: { key: string; label: string; color?: string | null }[];
}) {
    if (groups.length === 0 || series.length === 0) {
        return empty;
    }

    const palette = ['#0057C6', '#f59e0b', '#d92d20', '#0f9d6b', '#7c5cff', '#8aa4cf'];
    const colored = series.map((item, index) => ({ ...item, color: item.color || seriesColor(item.label, palette[index % palette.length]) }));
    const max = Math.max(1, ...groups.flatMap((group) => colored.map((item) => group.values[item.key] ?? 0)));

    return (
        <div>
            <div className="mb-4 flex flex-wrap gap-4 text-xs text-slate-600">
                {colored.map((item) => (
                    <span key={item.key} className="inline-flex items-center gap-1.5">
                        <span className="size-2.5 rounded-sm" style={{ background: item.color }} aria-hidden />
                        {item.label}
                    </span>
                ))}
            </div>
            <ul className="space-y-4">
                {groups.map((group) => (
                    <li key={group.key}>
                        <p className="mb-1.5 text-sm text-slate-700">{group.label}</p>
                        <div className="space-y-1.5">
                            {colored.map((item) => {
                                const value = group.values[item.key] ?? 0;

                                return (
                                    <div key={item.key} className="grid grid-cols-[minmax(0,1fr)_2.5rem] items-center gap-3">
                                        <span className="block h-2.5 rounded-full bg-slate-100" role="img" aria-label={`${group.label} ${item.label}: ${value}`}>
                                            <span
                                                className="block h-2.5 rounded-full"
                                                style={{ width: `${Math.max((value / max) * 100, value > 0 ? 2 : 0)}%`, background: item.color }}
                                            />
                                        </span>
                                        <span className="text-right text-sm font-semibold tabular-nums text-slate-900">{value}</span>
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

export function ReportBars({ points }: { points: ReportPoint[] }) {
    if (points.length === 0) {
        return empty;
    }

    const max = Math.max(1, ...points.map((point) => point.value));

    return (
        <ul className="space-y-3">
            {points.map((point, index) => (
                <li key={point.key} className="grid grid-cols-[minmax(0,9rem)_1fr_auto] items-center gap-3">
                    <span className="truncate text-sm text-slate-700" title={point.label}>
                        {point.label}
                    </span>
                    <span className="block h-7 rounded-md bg-slate-100" role="img" aria-label={`${point.label}: ${point.value}`}>
                        <span
                            className="block h-7 rounded-md"
                            style={{
                                width: `${Math.max((point.value / max) * 100, point.value > 0 ? 2 : 0)}%`,
                                background: pointColor(point.key + point.label, index),
                            }}
                        />
                    </span>
                    <span className="w-12 text-right text-sm font-semibold tabular-nums text-slate-900">{point.value}</span>
                </li>
            ))}
        </ul>
    );
}
