import { Link } from '@inertiajs/react';
import { useState } from 'react';
import type { ChartPoint } from '@/types/dashboard';
import { Empty } from './dashboard-cards';

/**
 * Distinct, high-contrast, professional palette with clear visual separation.
 * Blocked, Rejected, and Cancelled are strictly different colors:
 * - Blocked: Deep Midnight Sapphire (#0a1f44)
 * - Rejected: Vivid Crimson / Rose (#e11d48)
 * - Cancelled: Cool Slate Gray (#64748b)
 * - In Progress: Primary Brand Royal Blue (#0057c6)
 * - In Review: Electric Indigo (#6366f1)
 * - Reviewed: Teal (#0d9488)
 * - To Do / Open: Sky Azure Blue (#0284c7)
 * - Completed / Done: Emerald Green (#10b981)
 */
const paletteFallback = [
    '#0057c6', // Blue-600
    '#0284c7', // Sky-600
    '#6366f1', // Indigo-500
    '#0d9488', // Teal-600
    '#10b981', // Emerald-500
    '#f59e0b', // Amber-500
    '#e11d48', // Rose-600
    '#64748b', // Slate-500
    '#0a1f44', // Sapphire-900
];

/** Status and severity keys mapped to distinct, contrasting colors. */
export function pointColor(key: string, index: number): string {
    const k = key.toLowerCase();

    // 1. Rejected -> Vivid Crimson / Rose (clearly distinct from blocked!)
    if (/reject/.test(k)) {
        return '#e11d48';
    }

    // 2. Blocked -> Deep Midnight Sapphire (#0a1f44)
    if (/block/.test(k)) {
        return '#0a1f44';
    }

    // 3. Cancelled -> Slate Gray
    if (/cancel/.test(k)) {
        return '#64748b';
    }

    // 4. Overdue / Critical / Urgent (Ticket severities)
    if (/critical/.test(k)) {
        return '#dc2626';
    }
    if (/urgent/.test(k)) {
        return '#ea580c';
    }
    if (/overdue/.test(k)) {
        return '#b91c1c';
    }

    // 5. In Progress / Active / High
    if (/progress|active|high/.test(k)) {
        return '#0057c6';
    }

    // 6. In Review / Submitted / Waiting / Hold
    if (/in_review|review|waiting|hold/.test(k)) {
        return '#6366f1';
    }

    // 7. Reviewed
    if (/reviewed/.test(k)) {
        return '#0d9488';
    }

    // 8. Todo / Open / New / Draft / Backlog
    if (/todo|to_do|open|new|draft|backlog|planned/.test(k)) {
        return '#0284c7';
    }

    // 9. Done / Completed / Approved / Resolved / Closed
    if (/done|complete|approved|resolved|closed/.test(k)) {
        return '#10b981';
    }

    // 10. Medium / Low
    if (/medium/.test(k)) {
        return '#38bdf8';
    }
    if (/low/.test(k)) {
        return '#94a3b8';
    }

    return paletteFallback[index % paletteFallback.length];
}

const isEmpty = (points: ChartPoint[]) => points.every((p) => p.value === 0);

export function PieChart({ points }: { points: ChartPoint[] }) {
    const [hovered, setHovered] = useState<ChartPoint | null>(null);

    if (isEmpty(points)) {
        return <Empty>Nothing to chart yet.</Empty>;
    }

    const total = points.reduce((sum, p) => sum + p.value, 0);
    const center = 120;
    const radius = 112;
    let offset = 0;

    const hoveredIndex = hovered ? points.findIndex((p) => p.key === hovered.key) : -1;
    const hoveredPercentage = hovered && total > 0 ? Math.round((hovered.value / total) * 100) : 0;

    return (
        <div className="flex flex-col gap-4">
            {/* <div className="flex min-h-6 items-center justify-between gap-2 text-xs">
                {hovered ? (
                    <div className="inline-flex items-center gap-2 rounded-full border border-[#c8dcf8] bg-[#f0f6ff] px-2.5 py-0.5 text-[#0a1f44] transition-all">
                        <span className="size-2 rounded-full" style={{ backgroundColor: pointColor(hovered.key, hoveredIndex) }} />
                        <span className="font-bold">{hovered.label}:</span>
                        <span className="font-extrabold tabular-nums">{hovered.value}</span>
                        <span className="text-[#5b6b86]">({hoveredPercentage}% of total)</span>
                    </div>
                ) : (
                    <span className="text-xs text-[#8fa6c9]">Hover over any slice or status to view count & percentage</span>
                )}
                <span className="text-xs font-semibold text-[#5b6b86]">{total} total tasks</span>
            </div> */}

            <div className="flex flex-wrap items-center justify-center gap-6">
                <div className="w-full max-w-60 shrink-0">
                    <svg
                        viewBox="0 0 240 240"
                        role="img"
                        aria-label={`${total} total tasks by status`}
                        className="block h-auto w-full"
                    >
                        {points.map((p, i) => {
                            const slice = (p.value / total) * Math.PI * 2;
                            const startAngle = offset - Math.PI / 2;
                            const endAngle = startAngle + slice;
                            const startX = center + radius * Math.cos(startAngle);
                            const startY = center + radius * Math.sin(startAngle);
                            const endX = center + radius * Math.cos(endAngle);
                            const endY = center + radius * Math.sin(endAngle);
                            const isCurrent = hovered?.key === p.key;
                            const isDimmed = hovered !== null && !isCurrent;
                            const color = pointColor(p.key, i);
                            const segment =
                                p.value > 0 &&
                                (slice >= Math.PI * 2 ? (
                                    <circle
                                        key={p.key}
                                        cx={center}
                                        cy={center}
                                        r={radius}
                                        fill={color}
                                        opacity={isDimmed ? 0.35 : 1}
                                        onMouseEnter={() => setHovered(p)}
                                        onMouseLeave={() => setHovered(null)}
                                        className="cursor-pointer transition-opacity duration-200"
                                    />
                                ) : (
                                    <path
                                        key={p.key}
                                        d={`M ${center} ${center} L ${startX} ${startY} A ${radius} ${radius} 0 ${slice > Math.PI ? 1 : 0} 1 ${endX} ${endY} Z`}
                                        fill={color}
                                        stroke="white"
                                        strokeWidth="1.5"
                                        strokeLinejoin="round"
                                        opacity={isDimmed ? 0.35 : 1}
                                        onMouseEnter={() => setHovered(p)}
                                        onMouseLeave={() => setHovered(null)}
                                        className="cursor-pointer transition-opacity duration-200"
                                    />
                                ));
                            offset += slice;

                            return segment;
                        })}
                    </svg>
                </div>

                <ul className="grid min-w-44 flex-1 gap-1.5 text-sm">
                    {points.map((p, i) => {
                        const isCurrent = hovered?.key === p.key;
                        const pct = total > 0 ? Math.round((p.value / total) * 100) : 0;
                        const color = pointColor(p.key, i);

                        return (
                            <li key={p.key}>
                                <Link
                                    href={p.href}
                                    onMouseEnter={() => setHovered(p)}
                                    onMouseLeave={() => setHovered(null)}
                                    className={`flex items-center gap-2 rounded-lg px-2 py-1.5 transition-all ${isCurrent
                                        ? 'bg-[#f0f6ff] text-[#0057c6] shadow-xs ring-1 ring-[#0057c6]/20'
                                        : 'text-[#4a607f] hover:bg-[#f8fafc] hover:text-[#0a1f44]'
                                        }`}
                                >
                                    <span
                                        className="size-2.5 shrink-0 rounded-full transition-transform"
                                        style={{
                                            backgroundColor: color,
                                            transform: isCurrent ? 'scale(1.4)' : 'scale(1)',
                                        }}
                                        aria-hidden
                                    />
                                    <span className={`truncate text-[13px] ${isCurrent ? 'font-bold text-[#0a1f44]' : 'font-medium'}`}>
                                        {p.label}
                                    </span>
                                    <div className="ml-auto flex items-center gap-2">
                                        <span className={`text-[11px] ${isCurrent ? 'font-semibold text-[#0057c6]' : 'text-[#8fa6c9]'}`}>
                                            {pct}%
                                        </span>
                                        <span className="min-w-6 text-right font-extrabold tabular-nums text-[#0a1f44]">
                                            {p.value}
                                        </span>
                                    </div>
                                </Link>
                            </li>
                        );
                    })}
                </ul>
            </div>
        </div>
    );
}

export function ColumnChart({ points }: { points: ChartPoint[] }) {
    const [hovered, setHovered] = useState<ChartPoint | null>(null);

    if (isEmpty(points)) {
        return <Empty>Nothing to chart yet.</Empty>;
    }

    const max = Math.max(1, ...points.map((p) => p.value));

    return (
        <div className="space-y-2">
            <div className="flex h-5 items-center justify-between text-xs">
                {hovered ? (
                    <div className="inline-flex items-center gap-1.5 font-medium text-[#0a1f44]">
                        <span className="font-bold">{hovered.label}:</span>
                        <span className="font-extrabold text-[#0057c6]">{hovered.value}</span>
                    </div>
                ) : (
                    <span className="text-xs text-[#8fa6c9]">Hover column to inspect</span>
                )}
            </div>

            <div className="flex h-44 items-end gap-3 border-b border-[#e2eefd] pt-4">
                {points.map((p, i) => {
                    const isCurrent = hovered?.key === p.key;
                    const color = pointColor(p.key, i);

                    return (
                        <Link
                            key={p.key}
                            href={p.href}
                            onMouseEnter={() => setHovered(p)}
                            onMouseLeave={() => setHovered(null)}
                            className="group flex h-full min-w-0 flex-1 flex-col items-center justify-end gap-1.5"
                            aria-label={`${p.label}: ${p.value}`}
                        >
                            <span
                                className={`text-xs tabular-nums transition-all ${isCurrent ? 'font-extrabold scale-110 text-[#0057c6]' : 'font-bold text-[#0a1f44]'
                                    }`}
                            >
                                {p.value}
                            </span>
                            <span
                                className="w-full max-w-16 rounded-t-lg transition-all duration-200"
                                style={{
                                    height: `${Math.max((p.value / max) * 100, p.value > 0 ? 5 : 2)}%`,
                                    backgroundColor: color,
                                    transform: isCurrent ? 'scaleY(1.04)' : 'scaleY(1)',
                                    filter: isCurrent ? 'drop-shadow(0 2px 6px rgba(0,0,0,0.25))' : undefined,
                                }}
                            />
                        </Link>
                    );
                })}
            </div>
        </div>
    );
}

export function ColumnLabels({ points }: { points: ChartPoint[] }) {
    return (
        <div className="mt-2 flex gap-3">
            {points.map((p) => (
                <span key={p.key} className="min-w-0 flex-1 truncate text-center text-xs font-semibold text-[#5b6b86]">
                    {p.label}
                </span>
            ))}
        </div>
    );
}

export function HorizontalBars({ points }: { points: ChartPoint[] }) {
    const [hovered, setHovered] = useState<ChartPoint | null>(null);

    if (isEmpty(points)) {
        return <Empty>Nothing to chart yet.</Empty>;
    }

    const max = Math.max(1, ...points.map((p) => p.value));
    const step = Math.max(1, Math.ceil(max / 4));
    const axisMax = step * 4;
    const ticks = Array.from({ length: 5 }, (_, i) => i * step);

    return (
        <div className="space-y-3" role="group" aria-label="Open tickets by severity">
            <ul className="space-y-3">
                {points.map((p) => {
                    const isCurrent = hovered?.key === p.key;
                    const width = (p.value / axisMax) * 100;

                    return (
                        <li key={p.key}>
                            <Link
                                href={p.href}
                                onMouseEnter={() => setHovered(p)}
                                onMouseLeave={() => setHovered(null)}
                                className={`grid grid-cols-[5.5rem_minmax(0,1fr)] items-center gap-3 rounded-md py-1 transition-colors ${
                                    isCurrent ? 'bg-[#f0f6ff]' : 'hover:bg-[#f8fafc]'
                                }`}
                                aria-label={`${p.label}: ${p.value} open tickets`}
                            >
                                <span className={`truncate text-right text-sm ${isCurrent ? 'font-bold text-[#0057c6]' : 'text-[#5b6b86]'}`}>
                                    {p.label}
                                </span>
                                <span
                                    className="relative block h-8 overflow-hidden rounded-md bg-[#f1f5f9]"
                                    style={{
                                        backgroundImage: 'repeating-linear-gradient(to right, transparent 0, transparent calc(25% - 1px), #dce7f5 calc(25% - 1px), #dce7f5 25%)',
                                    }}
                                >
                                    <span
                                        className="absolute inset-y-0 left-0 flex min-w-0 items-center justify-end rounded-md px-2 text-xs font-semibold leading-none text-white transition-[width,filter] duration-300"
                                        style={{
                                            width: `${width}%`,
                                            backgroundColor: '#5bc7cf',
                                            filter: isCurrent ? 'brightness(0.94)' : undefined,
                                        }}
                                    >
                                        {width >= 12 && p.value}
                                    </span>
                                    {width < 12 && (
                                        <span className="absolute inset-y-0 flex items-center pl-2 text-xs font-semibold leading-none text-[#0a1f44]" style={{ left: `${width}%` }}>
                                            {p.value}
                                        </span>
                                    )}
                                </span>
                            </Link>
                        </li>
                    );
                })}
            </ul>
            <div className="ml-[calc(5.5rem+0.75rem)] flex justify-between border-t border-dashed border-[#dce7f5] pt-1.5 text-xs tabular-nums text-[#718096]" aria-hidden="true">
                {ticks.map((tick) => <span key={tick}>{tick}</span>)}
            </div>
        </div>
    );
}
