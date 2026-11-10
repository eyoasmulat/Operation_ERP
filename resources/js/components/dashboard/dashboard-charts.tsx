import { Link } from '@inertiajs/react';
import type { ChartPoint } from '@/types/dashboard';
import { Empty } from './dashboard-cards';

/**
 * Brand-consistent color palette strictly adhering to the sidebar anchor (#0a1f44)
 * and primary brand blue (#0057c6) using harmonious blue shades:
 * - Blue-900 (#0a1f44): Blocked, Critical, Urgent, Overdue (dark sapphire anchor)
 * - Blue-600 (#0057c6): Progress, Active, Planned, High (primary brand blue)
 * - Blue-400 (#38bdf8): Review, Pending, Medium, Upcoming (sky accent)
 * - Blue-300 (#7dd3fc): Todo, Open, New, Draft, Backlog (light sky)
 * - Blue-200 (#bae6fd): Done, Completed, Approved, Resolved (ice blue)
 */
const brandBluePalette = [
    '#022f6aff', // Blue-600
    '#38bdf8', // Blue-400
    '#143f8bff', // Blue-900 (Sidebar sapphire)
    '#7dd3fc', // Blue-300
    '#1e88e5', // Blue-500
    '#bae6fd', // Blue-200
];

/** Status and severity keys mapped consistently to the brand blue scale without mismatched colors. */
export function pointColor(key: string, index: number): string {
    const k = key.toLowerCase();

    // Blocked / Urgent / Critical / Overdue -> Blue-900 (Sidebar Sapphire #0a1f44)
    if (/block|reject|critical|cancel|urgent|overdue/.test(k)) {
        return '#0a1f44';
    }


    // In Progress / Active / Planned / High -> Blue-600 (#0057c6)
    if (/progress|active|planned|high/.test(k)) {
        return '#024caeff';
    }

    // Review / Pending / Submitted / Medium / Waiting -> Blue-400 (#38bdf8)
    if (/review|pending|submitted|medium|waiting|hold/.test(k)) {
        return '#028fcbff';
    }

    // Todo / Open / New / Draft / Backlog -> Blue-300 (#7dd3fc)
    if (/todo|to_do|open|new|draft|backlog/.test(k)) {
        return '#64c9f8ff';
    }

    // Done / Completed / Approved / Resolved / Closed / Low -> Blue-200 (#bae6fd)
    if (/done|complete|approved|resolved|closed|low/.test(k)) {
        return '#c8e0edff';
    }

    return brandBluePalette[index % brandBluePalette.length];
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
                <text x="84" y="84" textAnchor="middle" className="fill-[#0a1f44] text-[28px] font-bold">
                    {total}
                </text>
                <text x="84" y="104" textAnchor="middle" className="fill-[#8fa6c9] text-xs font-medium">
                    total
                </text>
            </svg>
            <ul className="grid min-w-36 flex-1 gap-2.5 text-sm">
                {points.map((p, i) => (
                    <li key={p.key}>
                        <Link href={p.href} className="flex items-center gap-2 transition-colors hover:text-[#0057c6]">
                            <span className="size-2.5 rounded-full" style={{ background: pointColor(p.key, i) }} aria-hidden />
                            <span className="font-medium text-[#4a607f]">{p.label}</span>
                            <span className="ml-auto font-bold tabular-nums text-[#0a1f44]">{p.value}</span>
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
        <div className="flex h-48 items-end gap-3 border-b border-[#e2eefd] pt-4">
            {points.map((p, i) => (
                <Link key={p.key} href={p.href} className="group flex h-full min-w-0 flex-1 flex-col items-center justify-end gap-1.5" aria-label={`${p.label}: ${p.value}`}>
                    <span className="text-xs font-bold tabular-nums text-[#0a1f44]">{p.value}</span>
                    <span
                        className="w-full max-w-16 rounded-t-lg transition-all group-hover:opacity-85"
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
                <span key={p.key} className="min-w-0 flex-1 truncate text-center text-xs font-medium text-[#8fa6c9]">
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
                            <span className="font-medium text-[#4a607f] transition-colors group-hover:text-[#0057c6]">{p.label}</span>
                            <span className="font-bold tabular-nums text-[#0a1f44]">{p.value}</span>
                        </span>
                        <span className="mt-1.5 block h-2 rounded-full bg-[#e2eefd]" role="img" aria-label={`${p.label}: ${p.value}`}>
                            <span className="block h-2 rounded-full transition-all" style={{ width: `${(p.value / max) * 100}%`, background: pointColor(p.key, i) }} />
                        </span>
                    </Link>
                </li>
            ))}
        </ul>
    );
}
