import { Link } from '@inertiajs/react';
import type { ChartPoint } from '@/types/dashboard';
import { Empty } from './dashboard-cards';

const palette = ['#0057c6', '#0f9d6b', '#f59e0b', '#8aa4cf', '#7c5cff', '#d92d20'];

/** Status and severity keys come from config, so colour by meaning first and fall back to the palette. */
export function pointColor(key: string, index: number): string {
    const k = key.toLowerCase();

    if (/block|reject|critical|cancel|urgent|overdue/.test(k)) {
        return '#d92d20';
    }

    if (/done|complete|approved|resolved|closed|low/.test(k)) {
        return '#0f9d6b';
    }

    if (/review|pending|submitted|medium|waiting|hold/.test(k)) {
        return '#f59e0b';
    }

    if (/progress|active|planned|high/.test(k)) {
        return '#0057c6';
    }

    if (/todo|to_do|open|new|draft|backlog/.test(k)) {
        return '#8aa4cf';
    }

    return palette[index % palette.length];
}

const isEmpty = (points: ChartPoint[]) => points.every((p) => p.value === 0);

export function DonutChart({ points }: { points: ChartPoint[] }) {
    if (isEmpty(points)) {
        return <Empty>Nothing to chart yet.</Empty>;
    }

    const total = points.reduce((sum, p) => sum + p.value, 0);
    const radius = 60;
    const circumference = 2 * Math.PI * radius;
    let offset = 0;

    return (
        <div className="flex flex-wrap items-center gap-6">
            <svg width="168" height="168" viewBox="0 0 168 168" role="img" aria-label={`${total} in total`} className="shrink-0">
                {points.map((p, i) => {
                    const length = (p.value / total) * circumference;
                    const circle = p.value > 0 && (
                        <circle
                            key={p.key}
                            cx="84"
                            cy="84"
                            r={radius}
                            fill="none"
                            stroke={pointColor(p.key, i)}
                            strokeWidth="18"
                            strokeDasharray={`${Math.max(length - 3, 0)} ${circumference - Math.max(length - 3, 0)}`}
                            strokeDashoffset={-offset}
                            transform="rotate(-90 84 84)"
                        />
                    );
                    offset += length;

                    return circle;
                })}
                <text x="84" y="84" textAnchor="middle" className="fill-foreground text-[28px] font-bold">
                    {total}
                </text>
                <text x="84" y="104" textAnchor="middle" className="fill-muted-foreground text-xs">
                    total
                </text>
            </svg>
            <ul className="grid min-w-36 flex-1 gap-2.5 text-sm">
                {points.map((p, i) => (
                    <li key={p.key}>
                        <Link href={p.href} className="flex items-center gap-2 hover:text-primary">
                            <span className="size-2.5 rounded-full" style={{ background: pointColor(p.key, i) }} aria-hidden />
                            <span>{p.label}</span>
                            <span className="ml-auto font-semibold tabular-nums">{p.value}</span>
                        </Link>
                    </li>
                ))}
            </ul>
        </div>
    );
}

export function ColumnChart({ points }: { points: ChartPoint[] }) {
    if (isEmpty(points)) {
        return <Empty>Nothing to chart yet.</Empty>;
    }

    const max = Math.max(1, ...points.map((p) => p.value));

    return (
        <div className="flex h-48 items-end gap-3 border-b border-border pt-4">
            {points.map((p, i) => (
                <Link key={p.key} href={p.href} className="group flex h-full min-w-0 flex-1 flex-col items-center justify-end gap-1.5" aria-label={`${p.label}: ${p.value}`}>
                    <span className="text-xs font-bold tabular-nums">{p.value}</span>
                    <span
                        className="w-full max-w-16 rounded-t-lg transition group-hover:opacity-80"
                        style={{ height: `${Math.max((p.value / max) * 100, p.value > 0 ? 4 : 1)}%`, background: pointColor(p.key, i) }}
                    />
                </Link>
            ))}
        </div>
    );
}

export function ColumnLabels({ points }: { points: ChartPoint[] }) {
    return (
        <div className="mt-2 flex gap-3">
            {points.map((p) => (
                <span key={p.key} className="min-w-0 flex-1 truncate text-center text-xs text-muted-foreground">
                    {p.label}
                </span>
            ))}
        </div>
    );
}

export function HorizontalBars({ points }: { points: ChartPoint[] }) {
    if (isEmpty(points)) {
        return <Empty>Nothing to chart yet.</Empty>;
    }

    const max = Math.max(1, ...points.map((p) => p.value));

    return (
        <ul className="space-y-3">
            {points.map((p, i) => (
                <li key={p.key}>
                    <Link href={p.href} className="group block">
                        <span className="flex justify-between text-sm">
                            <span className="group-hover:text-primary">{p.label}</span>
                            <span className="font-semibold tabular-nums">{p.value}</span>
                        </span>
                        <span className="mt-1.5 block h-2 rounded-full bg-muted" role="img" aria-label={`${p.label}: ${p.value}`}>
                            <span className="block h-2 rounded-full" style={{ width: `${(p.value / max) * 100}%`, background: pointColor(p.key, i) }} />
                        </span>
                    </Link>
                </li>
            ))}
        </ul>
    );
}
