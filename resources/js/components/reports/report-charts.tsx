import { useId, useMemo, useState } from 'react';
import { AlignLeft, BarChart3, Layers, LineChart, PieChart, TrendingUp } from 'lucide-react';

export type ReportPoint = { key: string; label: string; value: number };

export const DONUT_SHADES = ['#003B8E', '#0057C6', '#2F80ED', '#4DA3FF', '#8CC4FF', '#BBDDFF', '#38BDF8', '#60A5FA'];

export const gradBar = 'bg-linear-to-r from-[#0057C6] to-[#4DA3FF]';
export const gradChip = 'bg-linear-to-br from-[#0057C6] to-[#4DA3FF] text-white';
export const gradSoft = 'bg-linear-to-br from-[#0057C6]/15 to-[#4DA3FF]/10 text-primary';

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

const empty = (
    <div className="flex h-44 flex-col items-center justify-center rounded-2xl border border-dashed border-border/80 p-6 text-center text-xs text-muted-foreground">
        <BarChart3 className="mb-2 size-8 text-primary/30" />
        <span className="font-semibold text-foreground">No data to display</span>
        <span className="mt-0.5">Nothing to chart for this period and selection filters.</span>
    </div>
);

/**
 * Vertical Column Histogram Chart with background grid ticks & CRM blue gradient.
 */
export function ReportColumnChart({ points }: { points: ReportPoint[] }) {
    const [hovered, setHovered] = useState<number | null>(null);

    if (points.length === 0) {
        return empty;
    }

    const max = Math.max(1, ...points.map((point) => point.value));
    const top = max <= 4 ? 4 : Math.ceil(max / 4) * 4;
    const ticks = [0, 1, 2, 3, 4].map((i) => Math.round((top / 4) * i));
    const total = points.reduce((sum, p) => sum + p.value, 0);

    return (
        <div className="w-full space-y-3">
            <div className="flex gap-3">
                {/* Y-axis tick labels */}
                <div className="flex h-52 flex-col-reverse justify-between text-[11px] font-semibold tabular-nums text-muted-foreground/80">
                    {ticks.map((t) => (
                        <span key={t} className="leading-none">
                            {t}
                        </span>
                    ))}
                </div>

                <div className="relative h-52 flex-1">
                    {/* Horizontal dashed gridlines */}
                    <div className="pointer-events-none absolute inset-0 flex flex-col-reverse justify-between" aria-hidden="true">
                        {ticks.map((t) => (
                            <div key={t} className="border-t border-dashed border-border/70" />
                        ))}
                    </div>

                    {/* Columns */}
                    <div className="absolute inset-0 flex items-end justify-around gap-2 px-2">
                        {points.map((point, index) => {
                            const heightPct = Math.max((point.value / top) * 100, point.value > 0 ? 5 : 2);
                            const pct = total > 0 ? Math.round((point.value / total) * 100) : 0;
                            const isHovered = hovered === index;

                            return (
                                <div
                                    key={point.key}
                                    className="group relative flex h-full max-w-16 flex-1 flex-col items-center justify-end"
                                    onMouseEnter={() => setHovered(index)}
                                    onMouseLeave={() => setHovered(null)}
                                >
                                    <span
                                        className={`mb-1.5 text-[11px] font-bold tabular-nums transition-all ${
                                            isHovered ? 'scale-110 font-extrabold text-primary' : 'text-foreground/80'
                                        }`}
                                    >
                                        {point.value.toLocaleString()}
                                    </span>
                                    <div
                                        className="w-full rounded-t-xl bg-linear-to-t from-[#0057C6] to-[#4DA3FF] shadow-2xs transition-all duration-300 group-hover:brightness-110 group-hover:shadow-md"
                                        style={{ height: `${heightPct}%`, opacity: hovered === null || isHovered ? 1 : 0.65 }}
                                    />
                                    {isHovered && total > 0 && (
                                        <div className="pointer-events-none absolute -top-8 z-20 whitespace-nowrap rounded-lg bg-foreground px-2 py-0.5 text-[10px] font-bold text-background shadow-md">
                                            {point.label}: {pct}%
                                        </div>
                                    )}
                                </div>
                            );
                        })}
                    </div>
                </div>
            </div>

            {/* X-axis labels */}
            <div className="flex gap-2 pl-9 pr-2">
                {points.map((point) => (
                    <span
                        key={point.key}
                        className="min-w-0 flex-1 truncate text-center text-xs font-semibold leading-snug text-muted-foreground"
                        title={point.label}
                    >
                        {point.label}
                    </span>
                ))}
            </div>
        </div>
    );
}

/**
 * Interactive SVG Donut / Ring Gauge with center total and breakdown badges.
 */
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
            <div className="relative size-[172px] shrink-0">
                <svg width="172" height="172" viewBox="0 0 168 168" role="img" aria-label={`${total} in total`}>
                    {points.map((point, index) => {
                        if (point.value <= 0) {
                            return null;
                        }

                        const sweep = (point.value / total) * Math.PI * 2;
                        const start = cursor;
                        cursor += sweep;
                        const color = DONUT_SHADES[index % DONUT_SHADES.length];
                        const drawn = Math.max(sweep - gap, sweep * 0.6);
                        const full = points.filter((item) => item.value > 0).length === 1;
                        const isHovered = activeKey === point.key;

                        return full ? (
                            <circle
                                key={point.key}
                                cx="84"
                                cy="84"
                                r="60"
                                fill="none"
                                stroke={color}
                                strokeWidth="20"
                                className="cursor-pointer transition-all duration-200 hover:opacity-90"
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
                                strokeWidth={isHovered ? 24 : 18}
                                strokeLinecap="butt"
                                className="cursor-pointer transition-all duration-200 hover:opacity-95"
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
                <div className="pointer-events-none absolute inset-0 flex flex-col items-center justify-center px-4 text-center">
                    <span className="text-2xl font-black tabular-nums text-foreground">
                        {active ? active.value.toLocaleString() : total.toLocaleString()}
                    </span>
                    <span className="line-clamp-1 text-[11px] font-bold uppercase tracking-wider text-muted-foreground">
                        {active ? active.label : 'Total'}
                    </span>
                    {active && total > 0 && (
                        <span className="text-[10px] font-bold text-primary">
                            {Math.round((active.value / total) * 100)}% of total
                        </span>
                    )}
                </div>
            </div>
            <ul className="grid min-w-44 flex-1 gap-2 text-xs">
                {points.map((point, index) => {
                    const pct = total > 0 ? Math.round((point.value / total) * 100) : 0;
                    const color = DONUT_SHADES[index % DONUT_SHADES.length];
                    const isActive = activeKey === point.key;
                    return (
                        <li
                            key={point.key}
                            onMouseEnter={() => setActiveKey(point.key)}
                            onMouseLeave={() => setActiveKey(null)}
                            className={`flex cursor-pointer items-center gap-2.5 rounded-xl px-2.5 py-1.5 transition ${
                                isActive ? 'bg-muted/80 font-semibold shadow-2xs' : 'hover:bg-muted/40'
                            }`}
                        >
                            <span className="size-2.5 shrink-0 rounded-full shadow-2xs" style={{ background: color }} aria-hidden />
                            <span className="min-w-0 truncate text-foreground">{point.label}</span>
                            <div className="ml-auto flex items-center gap-1.5 font-bold tabular-nums">
                                <span className="text-foreground">{point.value.toLocaleString()}</span>
                                <span className="inline-flex items-center rounded-md border border-border/50 bg-muted px-1.5 py-0.5 text-[10px] font-semibold text-muted-foreground">
                                    {pct}%
                                </span>
                            </div>
                        </li>
                    );
                })}
            </ul>
        </div>
    );
}

/**
 * Modern Horizontal Distribution Bars matching the reference HTML `.hb` meters and CRM report visualizer.
 */
export function ReportBars({ points }: { points: ReportPoint[] }) {
    if (points.length === 0) {
        return empty;
    }

    const max = Math.max(1, ...points.map((point) => point.value));
    const total = points.reduce((sum, p) => sum + p.value, 0);

    return (
        <ul className="space-y-3.5">
            {points.map((point, index) => {
                const pct = total > 0 ? Math.round((point.value / total) * 100) : 0;
                const barWidth = Math.max((point.value / max) * 100, point.value > 0 ? 4 : 0);

                return (
                    <li key={point.key} className="space-y-1.5">
                        <div className="flex items-center justify-between gap-2 text-xs">
                            <span className="flex items-center gap-2 truncate font-semibold text-foreground" title={point.label}>
                                <span className="flex size-5 shrink-0 items-center justify-center rounded-md bg-muted/80 text-[10px] font-bold text-muted-foreground">
                                    {index + 1}
                                </span>
                                <span className="truncate">{point.label}</span>
                            </span>
                            <div className="flex shrink-0 items-center gap-2 text-right font-bold tabular-nums">
                                <span className="text-sm font-extrabold text-foreground">{point.value.toLocaleString()}</span>
                                <span className="inline-flex items-center rounded-md border border-border/60 bg-muted/60 px-1.5 py-0.5 text-[10px] font-semibold text-muted-foreground">
                                    {pct}%
                                </span>
                            </div>
                        </div>
                        <div className="relative h-2.5 w-full overflow-hidden rounded-full bg-muted/70" role="img" aria-label={`${point.label}: ${point.value}`}>
                            <div
                                className="h-full rounded-full bg-linear-to-r from-[#0057C6] to-[#4DA3FF] shadow-2xs transition-all duration-500"
                                style={{
                                    width: `${barWidth}%`,
                                    opacity: Math.max(0.55, 1 - index * 0.08),
                                }}
                            />
                        </div>
                    </li>
                );
            })}
        </ul>
    );
}

/**
 * Smooth SVG Area Trend Curve matching CRM AreaLineGraph with gradient fills and tooltips.
 */
export function ReportAreaTrend({
    points,
    height = 210,
    unit = '',
    currency,
}: {
    points: ReportPoint[];
    height?: number;
    unit?: string;
    currency?: string;
}) {
    const [hovered, setHovered] = useState<number | null>(null);
    const rawId = useId();
    const gradientId = useMemo(() => rawId.replace(/:/g, '-'), [rawId]);

    if (points.length === 0) {
        return empty;
    }

    const padL = 44;
    const padR = 24;
    const padT = 20;
    const padB = 28;
    const w = 620;
    const maxVal = Math.max(1, ...points.map((d) => d.value));
    const top = maxVal <= 4 ? 4 : Math.ceil(maxVal / 4) * 4;
    const ticks = [0, 1, 2, 3, 4].map((i) => Math.round((top / 4) * i));
    const bottom = height - padB;
    const getX = (i: number) => (points.length === 1 ? w / 2 : padL + (i / (points.length - 1)) * (w - padL - padR));
    const getY = (v: number) => bottom - (v / top) * (height - padT - padB);
    const pts = points.map((d, i) => ({ x: getX(i), y: getY(d.value), ...d }));
    const total = points.reduce((sum, d) => sum + d.value, 0);

    let line = `M ${pts[0].x} ${pts[0].y}`;
    for (let i = 1; i < pts.length; i++) {
        const mx = pts[i - 1].x + (pts[i].x - pts[i - 1].x) / 2;
        line += ` C ${mx} ${pts[i - 1].y}, ${mx} ${pts[i].y}, ${pts[i].x} ${pts[i].y}`;
    }
    const area = `${line} L ${pts[pts.length - 1].x} ${bottom} L ${pts[0].x} ${bottom} Z`;
    const active = hovered !== null ? pts[hovered] : null;

    return (
        <div className="space-y-3">
            <div className="relative w-full">
                <svg viewBox={`0 0 ${w} ${height}`} className="w-full overflow-visible" preserveAspectRatio="none">
                    <defs>
                        <linearGradient id={`reportAreaFill-${gradientId}`} x1="0" y1="0" x2="0" y2="1">
                            <stop offset="0%" stopColor="#4DA3FF" stopOpacity="0.45" />
                            <stop offset="100%" stopColor="#0057C6" stopOpacity="0.02" />
                        </linearGradient>
                        <linearGradient id={`reportLineStroke-${gradientId}`} x1="0" y1="0" x2="1" y2="0">
                            <stop offset="0%" stopColor="#0057C6" />
                            <stop offset="100%" stopColor="#4DA3FF" />
                        </linearGradient>
                    </defs>
                    {ticks.map((t) => {
                        const y = getY(t);
                        return (
                            <g key={t}>
                                <line x1={padL} x2={w - padR} y1={y} y2={y} stroke="currentColor" className="text-border/60" strokeDasharray="3 3" />
                                <text x={padL - 8} y={y + 3.5} textAnchor="end" className="fill-muted-foreground text-[10px] font-semibold tabular-nums">
                                    {t}
                                </text>
                            </g>
                        );
                    })}
                    <path d={area} fill={`url(#reportAreaFill-${gradientId})`} />
                    <path d={line} fill="none" stroke={`url(#reportLineStroke-${gradientId})`} strokeWidth="3" strokeLinecap="round" strokeLinejoin="round" />
                    {pts.map((pt, i) => {
                        const isHovered = hovered === i;
                        return (
                            <g key={pt.key}>
                                <circle
                                    cx={pt.x}
                                    cy={pt.y}
                                    r={isHovered ? 6 : 4}
                                    className={isHovered ? 'fill-[#0057C6] stroke-card stroke-2 shadow-md' : 'fill-card stroke-[#0057C6] stroke-2'}
                                />
                                <circle
                                    cx={pt.x}
                                    cy={pt.y}
                                    r={18}
                                    fill="transparent"
                                    className="cursor-pointer"
                                    onMouseEnter={() => setHovered(i)}
                                    onMouseLeave={() => setHovered(null)}
                                />
                            </g>
                        );
                    })}
                </svg>
                {active && (
                    <div
                        className="pointer-events-none absolute -top-9 z-20 -translate-x-1/2 whitespace-nowrap rounded-lg bg-foreground px-2.5 py-1 text-xs font-semibold text-background shadow-md"
                        style={{ left: `${(active.x / w) * 100}%` }}
                    >
                        <span className="font-bold">{active.label}</span>: {currency ? `${currency} ${active.value.toLocaleString()}` : `${active.value.toLocaleString()}${unit ? ' ' + unit : ''}`}
                        {total > 0 && <span className="ml-1 opacity-80">({Math.round((active.value / total) * 100)}%)</span>}
                    </div>
                )}
            </div>
            <div className="flex justify-between pl-10 pr-4 text-xs font-semibold text-muted-foreground">
                {pts.map((pt) => (
                    <span key={pt.key} className="truncate px-1 text-center" title={pt.label}>
                        {pt.label}
                    </span>
                ))}
            </div>
        </div>
    );
}

function seriesColor(label: string, fallback: string): string {
    if (/overdue|missed|late|lost|risk/i.test(label)) {
        return '#e11d48';
    }

    if (/released|achieved|delivered|won|completed|active/i.test(label)) {
        return '#059669';
    }

    return fallback;
}

export function ReportGroupedBars({
    groups,
    seriesLabels = ['Planned', 'Delivered'],
}: {
    groups: { key: string; label: string; planned: number; delivered: number }[];
    seriesLabels?: [string, string];
}) {
    if (groups.length === 0) {
        return empty;
    }

    const max = Math.max(1, ...groups.flatMap((group) => [group.planned, group.delivered]));
    const series = [
        { key: 'planned', label: seriesLabels[0], color: seriesColor(seriesLabels[0], '#0057C6') },
        { key: 'delivered', label: seriesLabels[1], color: seriesColor(seriesLabels[1], '#059669') },
    ] as const;

    return (
        <div>
            <div className="mb-3 flex gap-4 text-xs font-semibold text-muted-foreground">
                {series.map((item) => (
                    <span key={item.key} className="inline-flex items-center gap-1.5">
                        <span className="size-2.5 rounded-sm" style={{ background: item.color }} aria-hidden />
                        {item.label}
                    </span>
                ))}
            </div>
            <div className="flex h-48 items-end gap-6 border-b border-border/70 pb-1 pt-6">
                {groups.map((group) => (
                    <div key={group.key} className="flex h-full min-w-0 flex-1 items-end justify-center gap-1.5">
                        {series.map((item) => {
                            const value = group[item.key];

                            return (
                                <div key={item.key} className="group relative flex h-full w-10 flex-col items-center justify-end gap-1.5" title={`${group.label} ${item.label}: ${value}`}>
                                    <span className="text-[10px] font-bold tabular-nums text-foreground group-hover:opacity-100">{value}</span>
                                    <span
                                        className="w-full rounded-t-lg shadow-2xs transition-all duration-300 group-hover:brightness-110"
                                        style={{
                                            height: `${Math.max((value / max) * 100, value > 0 ? 5 : 2)}%`,
                                            background: item.color,
                                        }}
                                    />
                                </div>
                            );
                        })}
                    </div>
                ))}
            </div>
            <div className="mt-2.5 flex gap-6">
                {groups.map((group) => (
                    <span key={group.key} className="min-w-0 flex-1 truncate text-center text-xs font-semibold text-muted-foreground" title={group.label}>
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

    const palette = ['#0057C6', '#f59e0b', '#e11d48', '#059669', '#7c5cff', '#0284c7'];
    const colored = series.map((item, index) => ({ ...item, color: item.color || seriesColor(item.label, palette[index % palette.length]) }));
    const max = Math.max(1, ...groups.flatMap((group) => colored.map((item) => group.values[item.key] ?? 0)));

    return (
        <div>
            <div className="mb-4 flex flex-wrap gap-4 text-xs font-semibold text-muted-foreground">
                {colored.map((item) => (
                    <span key={item.key} className="inline-flex items-center gap-1.5">
                        <span className="size-2.5 rounded-sm" style={{ background: item.color }} aria-hidden />
                        {item.label}
                    </span>
                ))}
            </div>
            <ul className="space-y-4">
                {groups.map((group) => (
                    <li key={group.key} className="rounded-xl border border-border/60 bg-muted/20 p-3">
                        <p className="mb-2 text-xs font-bold text-foreground">{group.label}</p>
                        <div className="space-y-2">
                            {colored.map((item) => {
                                const value = group.values[item.key] ?? 0;

                                return (
                                    <div key={item.key} className="grid grid-cols-[minmax(0,1fr)_3rem] items-center gap-3">
                                        <div className="h-2.5 w-full overflow-hidden rounded-full bg-muted/60" role="img" aria-label={`${group.label} ${item.label}: ${value}`}>
                                            <div
                                                className="h-full rounded-full shadow-2xs transition-all duration-500"
                                                style={{ width: `${Math.max((value / max) * 100, value > 0 ? 3 : 0)}%`, background: item.color }}
                                            />
                                        </div>
                                        <span className="text-right text-xs font-bold tabular-nums text-foreground">{value}</span>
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

export type ReportChartData = {
    title: string;
    kind: 'column' | 'donut' | 'bar' | 'grouped' | 'series';
    valueLabel: string | null;
    points: ReportPoint[];
    groups?: { key: string; label: string; planned?: number; delivered?: number; values?: Record<string, number> }[];
    series?: [string, string] | { key: string; label: string; color?: string | null }[];
};

export type GraphMode = 'bar' | 'column' | 'donut' | 'area';

const groupedLabels = (series: ReportChartData['series']): [string, string] | undefined =>
    series && series.length === 2 && typeof series[0] === 'string' && typeof series[1] === 'string' ? [series[0], series[1]] : undefined;

/**
 * Interactive Multi-Mode Report Chart Component
 * Allows user to dynamically switch between Bar, Column/Histogram, Donut, and Area Trend graphs.
 */
export function MultiModeReportChart({
    chart,
    activeGlobalMode,
    fullWidth = false,
}: {
    chart: ReportChartData;
    activeGlobalMode?: GraphMode | null;
    fullWidth?: boolean;
}) {
    const isSpecial = chart.kind === 'grouped' || chart.kind === 'series';

    // Determine initial mode based on chart kind
    const initialMode: GraphMode = useMemo(() => {
        if (chart.kind === 'donut') return 'donut';
        if (chart.kind === 'bar') return 'bar';
        if (chart.kind === 'column') return 'column';
        return 'column';
    }, [chart.kind]);

    const [localMode, setLocalMode] = useState<GraphMode>(initialMode);

    // If a global mode was explicitly triggered, sync with it if applicable
    const activeMode = activeGlobalMode ?? localMode;

    const availableModes = useMemo(() => {
        if (isSpecial) {
            return [
                { id: 'column' as const, label: 'Columns', icon: BarChart3, title: 'Column / Grouped View' },
                { id: 'bar' as const, label: 'Bars', icon: AlignLeft, title: 'Horizontal Bar View' },
            ];
        }

        return [
            { id: 'bar' as const, label: 'Bars', icon: AlignLeft, title: 'Horizontal Bar View' },
            { id: 'column' as const, label: 'Histogram', icon: BarChart3, title: 'Column / Histogram View' },
            { id: 'donut' as const, label: 'Donut', icon: PieChart, title: 'Donut Share View' },
            { id: 'area' as const, label: 'Trend', icon: TrendingUp, title: 'Smooth Trend Curve View' },
        ];
    }, [isSpecial]);

    const ActiveIcon = useMemo(() => {
        if (activeMode === 'donut') return PieChart;
        if (activeMode === 'area') return TrendingUp;
        if (activeMode === 'bar') return AlignLeft;
        return BarChart3;
    }, [activeMode]);

    return (
        <div
            className={`relative overflow-hidden rounded-2xl border border-border bg-card p-5 shadow-xs transition-all lg:p-6 ${
                fullWidth ? 'lg:col-span-2' : ''
            }`}
        >
            {/* Top Accent Gradient Bar matching CRM tokens */}
            <span className={`absolute inset-x-0 top-0 h-1 ${gradBar}`} aria-hidden="true" />

            <div className="flex flex-wrap items-center justify-between gap-3 border-b border-border/60 pb-4">
                <div className="flex items-center gap-3">
                    <div className={`flex size-9 items-center justify-center rounded-xl shadow-2xs ${gradSoft}`}>
                        <ActiveIcon className="size-4" />
                    </div>
                    <div>
                        <h3 className="text-sm font-bold text-foreground">{chart.title}</h3>
                        {chart.valueLabel && <p className="text-xs text-muted-foreground">{chart.valueLabel}</p>}
                    </div>
                </div>

                {/* Graph Mode Switcher Toggle Pill Group */}
                <div className="flex items-center gap-1 rounded-xl border border-border/80 bg-muted/40 p-1">
                    {availableModes.map((m) => {
                        const isActive = activeMode === m.id;
                        const Icon = m.icon;
                        return (
                            <button
                                key={m.id}
                                type="button"
                                onClick={() => setLocalMode(m.id)}
                                title={m.title}
                                className={`inline-flex items-center gap-1.5 rounded-lg px-2.5 py-1 text-xs font-semibold transition ${
                                    isActive
                                        ? 'bg-linear-to-r from-[#0057C6] to-[#4DA3FF] text-white shadow-xs font-bold'
                                        : 'text-muted-foreground hover:bg-muted/70 hover:text-foreground'
                                }`}
                            >
                                <Icon className="size-3.5" />
                                <span className="hidden sm:inline">{m.label}</span>
                            </button>
                        );
                    })}
                </div>
            </div>

            <div className="mt-5">
                {isSpecial ? (
                    chart.kind === 'grouped' ? (
                        <ReportGroupedBars
                            groups={(chart.groups ?? []).map((group) => ({
                                key: group.key,
                                label: group.label,
                                planned: group.planned ?? 0,
                                delivered: group.delivered ?? 0,
                            }))}
                            seriesLabels={groupedLabels(chart.series)}
                        />
                    ) : (
                        <ReportSeriesBars
                            groups={(chart.groups ?? []).map((group) => ({
                                key: group.key,
                                label: group.label,
                                values: group.values ?? {},
                            }))}
                            series={Array.isArray(chart.series) && typeof chart.series[0] === 'object' ? chart.series : []}
                        />
                    )
                ) : (
                    <>
                        {activeMode === 'column' && <ReportColumnChart points={chart.points} />}
                        {activeMode === 'donut' && <ReportDonut points={chart.points} />}
                        {activeMode === 'bar' && <ReportBars points={chart.points} />}
                        {activeMode === 'area' && <ReportAreaTrend points={chart.points} />}
                    </>
                )}
            </div>
        </div>
    );
}
