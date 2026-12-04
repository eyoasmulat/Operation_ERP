import { Link } from '@inertiajs/react';
import { useState } from 'react';
import type { ChartPoint } from '@/types/dashboard';
import { Empty } from './dashboard-cards';

// ─── Design tokens (matches the image: blue-only palette) ───────────────────
const C = {
    primary: '#1a56db',      // main blue line / bar fill
    primaryMid: '#3b82f6',   // mid-blue
    primaryLight: '#93c5fd', // light blue dots / secondary bars
    fill: 'rgba(59,130,246,0.12)',   // area fill
    fillTop: 'rgba(59,130,246,0.25)',
    grid: '#e8f0fe',         // horizontal gridlines
    axis: '#93afd4',         // axis labels
    dot: '#fff',             // hollow dot fill
    dotStroke: '#1a56db',
    btnActive: '#1a56db',
    btnActiveBg: '#1a56db',
    btnInactive: '#64748b',
    btnInactiveBg: 'transparent',
    panelBg: '#fff',
    panelBorder: '#e8f0fe',
};

// ─── Chart type toggle (Bars | Histogram | Donut | Trend) ───────────────────
type ChartVariant = 'bars' | 'histogram' | 'donut' | 'trend';

function ChartToggle({
    value,
    onChange,
    options,
}: {
    value: ChartVariant;
    onChange: (v: ChartVariant) => void;
    options: ChartVariant[];
}) {
    const labels: Record<ChartVariant, string> = {
        bars: 'Bars',
        histogram: 'Histogram',
        donut: 'Donut',
        trend: 'Trend',
    };

    return (
        <div className="flex items-center gap-0.5 rounded-lg border border-[#e2eaf8] bg-[#f5f8ff] p-0.5">
            {options.map(opt => (
                <button
                    key={opt}
                    type="button"
                    onClick={() => onChange(opt)}
                    className={[
                        'rounded-md px-2.5 py-1 text-[11px] font-semibold transition-all',
                        value === opt
                            ? 'bg-[#1a56db] text-white shadow-sm'
                            : 'text-[#64748b] hover:text-[#1a56db]',
                    ].join(' ')}
                >
                    {labels[opt]}
                </button>
            ))}
        </div>
    );
}

// ─── Smooth cubic-bezier SVG path ────────────────────────────────────────────
function smoothPath(pts: [number, number][], closeBase?: number): string {
    if (pts.length < 2) return '';
    let d = `M${pts[0][0]},${pts[0][1]}`;
    for (let i = 0; i < pts.length - 1; i++) {
        const p0 = pts[i - 1] ?? pts[i];
        const p1 = pts[i];
        const p2 = pts[i + 1];
        const p3 = pts[i + 2] ?? p2;
        d += `C${p1[0] + (p2[0] - p0[0]) / 6},${p1[1] + (p2[1] - p0[1]) / 6} ${p2[0] - (p3[0] - p1[0]) / 6},${p2[1] - (p3[1] - p1[1]) / 6} ${p2[0]},${p2[1]}`;
    }
    if (closeBase !== undefined) {
        d += `L${pts[pts.length - 1][0]},${closeBase}L${pts[0][0]},${closeBase}Z`;
    }
    return d;
}

// ─── Shared chart geometry ───────────────────────────────────────────────────
const W = 900, H = 300, PL = 45, PR = 20, PT = 20, PB = 49;
const GW = W - PL - PR;
const GH = H - PT - PB;

function xPos(i: number, n: number) { return PL + (n > 1 ? (i / (n - 1)) * GW : GW / 2); }
function yPos(v: number, max: number) { return PT + GH - (max > 0 ? (v / max) * GH : 0); }

// ─── Generic chart: Bars, Histogram, Donut, Trend ───────────────────────────
const isEmpty = (points: ChartPoint[]) => points.every(p => p.value === 0);

function TrendChart({ points }: { points: ChartPoint[] }) {
    const [hovered, setHovered] = useState<number | null>(null);
    const max = Math.max(1, ...points.map(p => p.value));
    const n = points.length;
    const pts: [number, number][] = points.map((p, i) => [xPos(i, n), yPos(p.value, max)]);
    const ticks = [0, 0.5, 1].map(t => ({ v: Math.round(max * t), y: yPos(max * t, max) }));

    return (
        <svg viewBox={`0 0 ${W} ${H}`} className="w-full" style={{ minHeight: "200px" }}>
            <defs>
                <linearGradient id="trendFill" x1="0" y1="0" x2="0" y2="1">
                    <stop offset="0" stopColor={C.primary} stopOpacity="0.18" />
                    <stop offset="1" stopColor={C.primary} stopOpacity="0" />
                </linearGradient>
            </defs>
            {ticks.map(t => (
                <g key={t.v}>
                    <line x1={PL} x2={W - PR} y1={t.y} y2={t.y} stroke={C.grid} strokeWidth="1" />
                    <text x={PL - 4} y={t.y + 4} textAnchor="end" fontSize="9" fill={C.axis}>{t.v}</text>
                </g>
            ))}
            <path d={smoothPath(pts, PT + GH)} fill="url(#trendFill)" />
            <path d={smoothPath(pts)} fill="none" stroke={C.primary} strokeWidth="2.5" strokeLinejoin="round" />
            {pts.map((pt, i) => (
                <g key={i}
                    onMouseEnter={() => setHovered(i)}
                    onMouseLeave={() => setHovered(null)}
                    className="cursor-pointer"
                >
                    <circle cx={pt[0]} cy={pt[1]} r="10" fill="transparent" />
                    <circle cx={pt[0]} cy={pt[1]} r={hovered === i ? 5 : 4}
                        fill={hovered === i ? C.primary : C.dot}
                        stroke={C.dotStroke} strokeWidth="2.5"
                        className="transition-all duration-150"
                    />
                    {hovered === i && (
                        <text x={pt[0]} y={pt[1] - 10} textAnchor="middle" fontSize="10" fontWeight="700" fill={C.primary}>
                            {points[i].value}
                        </text>
                    )}
                </g>
            ))}
            {points.map((p, i) => (
                <text key={i} x={xPos(i, n)} y={H - 4} textAnchor="middle" fontSize="9" fill={C.axis}>
                    {p.label.length > 10 ? p.label.slice(0, 9) + '…' : p.label}
                </text>
            ))}
        </svg>
    );
}

function BarsChart({ points, histogram }: { points: ChartPoint[]; histogram?: boolean }) {
    const [hovered, setHovered] = useState<number | null>(null);
    const max = Math.max(1, ...points.map(p => p.value));
    const n = points.length;
    const barW = histogram ? GW / n : Math.min(40, GW / n - 6);
    const gap = histogram ? 1 : (GW / n - barW) / 2;

    return (
        <svg viewBox={`0 0 ${W} ${H}`} className="w-full" style={{ minHeight: "200px" }}>
            <defs>
                <linearGradient id="barFill" x1="0" y1="0" x2="0" y2="1">
                    <stop offset="0" stopColor={C.primary} stopOpacity="1" />
                    <stop offset="1" stopColor={C.primaryLight} stopOpacity="0.6" />
                </linearGradient>
            </defs>
            {[0, 0.5, 1].map(t => {
                const yv = yPos(max * t, max);
                return (
                    <g key={t}>
                        <line x1={PL} x2={W - PR} y1={yv} y2={yv} stroke={C.grid} strokeWidth="1" />
                        <text x={PL - 4} y={yv + 4} textAnchor="end" fontSize="9" fill={C.axis}>{Math.round(max * t)}</text>
                    </g>
                );
            })}
            {points.map((p, i) => {
                const barX = histogram
                    ? PL + i * (GW / n) + gap
                    : PL + i * (GW / n) + (GW / n - barW) / 2;
                const barH = max > 0 ? (p.value / max) * GH : 0;
                const barY = PT + GH - barH;
                const active = hovered === i;

                return (
                    <g key={p.key}
                        onMouseEnter={() => setHovered(i)}
                        onMouseLeave={() => setHovered(null)}
                        className="cursor-pointer"
                    >
                        <rect
                            x={barX} y={barY}
                            width={histogram ? GW / n - gap : barW}
                            height={Math.max(barH, 1)}
                            fill={active ? C.primary : 'url(#barFill)'}
                            rx={histogram ? 2 : 4}
                            opacity={active ? 1 : 0.85}
                            className="transition-opacity duration-150"
                        />
                        {active && p.value > 0 && (
                            <text x={barX + (histogram ? (GW / n - gap) : barW) / 2} y={barY - 5}
                                textAnchor="middle" fontSize="10" fontWeight="700" fill={C.primary}>
                                {p.value}
                            </text>
                        )}
                        <text x={barX + (histogram ? (GW / n - gap) : barW) / 2} y={H - 4}
                            textAnchor="middle" fontSize="9" fill={C.axis}>
                            {p.label.length > 8 ? p.label.slice(0, 7) + '…' : p.label}
                        </text>
                    </g>
                );
            })}
        </svg>
    );
}

function DonutChart({ points }: { points: ChartPoint[] }) {
    const [hovered, setHovered] = useState<string | null>(null);
    const total = points.reduce((s, p) => s + p.value, 0);
    if (total === 0) return <Empty>Nothing to chart yet.</Empty>;

    const r = 76, cx = 100, cy = 100;
    const circ = 2 * Math.PI * r;
    // Blue shades only: primary → lighter shades
    const blueShades = ['#1a56db', '#3b82f6', '#60a5fa', '#93c5fd', '#bfdbfe', '#dbeafe'];
    let off = 0;

    return (
        <div className="flex flex-wrap items-center gap-6">
            <svg viewBox="0 0 200 200" className="h-44 w-44 shrink-0">
                <g transform="rotate(-90 100 100)">
                    {points.map((p, i) => {
                        const len = (p.value / total) * circ;
                        const seg = (
                            <circle key={p.key} cx={cx} cy={cy} r={r}
                                fill="none"
                                stroke={blueShades[i % blueShades.length]}
                                strokeWidth="20"
                                strokeDasharray={`${Math.max(0, len - 2)} ${circ}`}
                                strokeDashoffset={-off}
                                opacity={hovered && hovered !== p.key ? 0.3 : 1}
                                className="cursor-pointer transition-opacity duration-200"
                                onMouseEnter={() => setHovered(p.key)}
                                onMouseLeave={() => setHovered(null)}
                            />
                        );
                        off += len;
                        return seg;
                    })}
                </g>
                <text x="100" y="96" textAnchor="middle" fontSize="26" fontWeight="800" fill="#0f172a">{total}</text>
                <text x="100" y="114" textAnchor="middle" fontSize="11" fontWeight="600" fill="#64748b">TOTAL</text>
            </svg>

            <ul className="flex-1 min-w-0 space-y-1.5">
                {points.map((p, i) => {
                    const pct = Math.round((p.value / total) * 100);
                    const active = hovered === p.key;
                    return (
                        <li key={p.key}
                            className={`flex items-center gap-2 rounded-lg px-2 py-1 transition-all cursor-default ${active ? 'bg-blue-50' : ''}`}
                            onMouseEnter={() => setHovered(p.key)}
                            onMouseLeave={() => setHovered(null)}
                        >
                            <span className="size-2.5 shrink-0 rounded-full"
                                style={{ backgroundColor: blueShades[i % blueShades.length] }} />
                            <span className={`flex-1 truncate text-[13px] ${active ? 'font-bold text-slate-900' : 'text-slate-600'}`}>
                                {p.label}
                            </span>
                            <span className="text-sm font-black tabular-nums text-slate-800">{p.value}</span>
                            <span className="w-10 text-right text-[11px] font-semibold text-blue-500">{pct}%</span>
                        </li>
                    );
                })}
            </ul>
        </div>
    );
}

/** Generic switchable chart panel for ChartPoint[] data. */
export function ChartPanel({
    points,
    title,
    href,
    icon,
    defaultVariant = 'trend',
    variants = ['bars', 'histogram', 'donut', 'trend'],
}: {
    points: ChartPoint[];
    title: string;
    href: string;
    icon?: string;
    defaultVariant?: ChartVariant;
    variants?: ChartVariant[];
}) {
    const [variant, setVariant] = useState<ChartVariant>(defaultVariant);

    return (
        <section className="overflow-hidden rounded-2xl border border-[#e8f0fe] bg-white shadow-sm">
            <div className="flex flex-wrap items-center justify-between gap-3 border-b border-[#e8f0fe] px-5 py-3.5">
                <h2 className="flex items-center gap-2 text-sm font-bold text-slate-800">
                    {icon && <span className="text-base">{icon}</span>}
                    <span className="h-4 w-1 rounded-full bg-[#1a56db]" aria-hidden />
                    {title}
                </h2>
                <div className="flex items-center gap-3">
                    <ChartToggle value={variant} onChange={setVariant} options={variants as ChartVariant[]} />
                    <Link href={href} className="text-xs font-semibold text-[#1a56db] hover:underline">
                        View all →
                    </Link>
                </div>
            </div>
            <div className="p-5">
                {isEmpty(points) ? (
                    <Empty>Nothing to chart yet.</Empty>
                ) : variant === 'donut' ? (
                    <DonutChart points={points} />
                ) : variant === 'trend' ? (
                    <TrendChart points={points} />
                ) : variant === 'histogram' ? (
                    <BarsChart points={points} histogram />
                ) : (
                    <BarsChart points={points} />
                )}
            </div>
        </section>
    );
}

// ─── Existing named exports (unchanged API, updated visual style) ────────────

export function pointColor(key: string, index: number): string {
    const blueShades = ['#1a56db', '#3b82f6', '#60a5fa', '#93c5fd', '#bfdbfe'];
    return blueShades[index % blueShades.length];
}

export function PieChart({ points }: { points: ChartPoint[] }) {
    return <DonutChart points={points} />;
}

export function ColumnChart({ points }: { points: ChartPoint[] }) {
    return <BarsChart points={points} />;
}

export function ColumnLabels({ points }: { points: ChartPoint[] }) {
    return (
        <div className="mt-2 flex gap-3">
            {points.map(p => (
                <span key={p.key} className="min-w-0 flex-1 truncate text-center text-xs font-semibold text-[#64748b]">
                    {p.label}
                </span>
            ))}
        </div>
    );
}

export function HorizontalBars({ points }: { points: ChartPoint[] }) {
    const [hovered, setHovered] = useState<string | null>(null);
    if (isEmpty(points)) return <Empty>Nothing to chart yet.</Empty>;

    const max = Math.max(1, ...points.map(p => p.value));

    return (
        <ul className="space-y-3">
            {points.map((p, i) => {
                const pct = (p.value / max) * 100;
                const active = hovered === p.key;
                return (
                    <li key={p.key}>
                        <Link href={p.href}
                            onMouseEnter={() => setHovered(p.key)}
                            onMouseLeave={() => setHovered(null)}
                            className="group flex items-center gap-3 rounded-lg px-2 py-1.5 transition-colors hover:bg-blue-50"
                        >
                            <span className={`w-28 shrink-0 truncate text-right text-sm ${active ? 'font-bold text-[#1a56db]' : 'text-slate-500'}`}>
                                {p.label}
                            </span>
                            <span className="relative h-7 flex-1 overflow-hidden rounded-md bg-[#f0f6ff]">
                                <span
                                    className="absolute inset-y-0 left-0 flex items-center justify-end rounded-md px-2 text-xs font-bold text-white transition-[width] duration-300"
                                    style={{ width: `${Math.max(pct, 3)}%`, background: 'linear-gradient(90deg,#1a56db,#60a5fa)' }}
                                >
                                    {pct >= 15 && p.value}
                                </span>
                                {pct < 15 && (
                                    <span className="absolute inset-y-0 flex items-center pl-2 text-xs font-bold text-[#1a56db]" style={{ left: `${pct}%` }}>
                                        {p.value}
                                    </span>
                                )}
                            </span>
                        </Link>
                    </li>
                );
            })}
        </ul>
    );
}

// ─── Smooth cubic-bezier path helper (also used by stock / procurement charts) ──
function _smoothPath(pts: [number, number][], closeBase?: number): string {
    return smoothPath(pts, closeBase);
}

// ─── Stock Movement Area Chart ───────────────────────────────────────────────
export function StockMovementChart({ days }: { days: { date: string; in: number; out: number }[] }) {
    const [hovered, setHovered] = useState<number | null>(null);
    const [variant, setVariant] = useState<ChartVariant>('trend');
    if (days.length === 0) return <Empty>No movement data yet.</Empty>;

    const maxVal = Math.max(1, ...days.map(d => Math.max(d.in, d.out)));
    const n = days.length;
    const x = (i: number) => PL + (i / (n - 1)) * GW;
    const y = (v: number) => PT + GH - (v / maxVal) * GH;
    const ptsIn: [number, number][] = days.map((d, i) => [x(i), y(d.in)]);
    const ptsOut: [number, number][] = days.map((d, i) => [x(i), y(d.out)]);
    const labelStep = Math.ceil(n / 7);
    const ticks = [0, 0.5, 1].map(t => ({ v: Math.round(maxVal * t), y: y(maxVal * t) }));

    const renderTrend = () => (
        <svg viewBox={`0 0 ${W} ${H}`} className="w-full" style={{ minHeight: "200px" }}>
            <defs>
                <linearGradient id="smInG" x1="0" y1="0" x2="0" y2="1">
                    <stop offset="0" stopColor={C.primary} stopOpacity="0.2" />
                    <stop offset="1" stopColor={C.primary} stopOpacity="0" />
                </linearGradient>
                <linearGradient id="smOutG" x1="0" y1="0" x2="0" y2="1">
                    <stop offset="0" stopColor={C.primaryLight} stopOpacity="0.25" />
                    <stop offset="1" stopColor={C.primaryLight} stopOpacity="0" />
                </linearGradient>
            </defs>
            {ticks.map(t => (
                <g key={t.v}>
                    <line x1={PL} x2={W - PR} y1={t.y} y2={t.y} stroke={C.grid} strokeWidth="1" />
                    <text x={PL - 4} y={t.y + 4} textAnchor="end" fontSize="9" fill={C.axis}>{t.v}</text>
                </g>
            ))}
            <path d={_smoothPath(ptsIn, PT + GH)} fill="url(#smInG)" />
            <path d={_smoothPath(ptsOut, PT + GH)} fill="url(#smOutG)" />
            <path d={_smoothPath(ptsIn)} fill="none" stroke={C.primary} strokeWidth="2.5" />
            <path d={_smoothPath(ptsOut)} fill="none" stroke={C.primaryLight} strokeWidth="2" strokeDasharray="4 2" />
            {hovered !== null && (
                <>
                    <line x1={x(hovered)} x2={x(hovered)} y1={PT} y2={PT + GH} stroke={C.primary} strokeWidth="1" strokeDasharray="4 3" opacity="0.5" />
                    <circle cx={x(hovered)} cy={y(days[hovered].in)} r="4" fill={C.primary} />
                    <circle cx={x(hovered)} cy={y(days[hovered].out)} r="4" fill={C.primaryLight} stroke={C.primary} strokeWidth="1.5" />
                </>
            )}
            <rect x={PL} y={PT} width={GW} height={GH} fill="transparent"
                onMouseMove={e => {
                    const rect = (e.currentTarget as SVGRectElement).getBoundingClientRect();
                    setHovered(Math.min(n - 1, Math.max(0, Math.round(((e.clientX - rect.left) / rect.width) * (n - 1)))));
                }}
                onMouseLeave={() => setHovered(null)}
            />
            {days.map((d, i) => i % labelStep === 0 || i === n - 1 ? (
                <text key={i} x={x(i)} y={H - 4} textAnchor="middle" fontSize="9" fill={C.axis}>{d.date}</text>
            ) : null)}
        </svg>
    );

    const renderBars = (histogram: boolean) => {
        const barW = histogram ? GW / n : Math.min(16, GW / n - 4);
        return (
            <svg viewBox={`0 0 ${W} ${H}`} className="w-full" style={{ minHeight: "200px" }}>
                {ticks.map(t => (
                    <g key={t.v}>
                        <line x1={PL} x2={W - PR} y1={t.y} y2={t.y} stroke={C.grid} strokeWidth="1" />
                        <text x={PL - 4} y={t.y + 4} textAnchor="end" fontSize="9" fill={C.axis}>{t.v}</text>
                    </g>
                ))}
                {days.map((d, i) => {
                    const bx = histogram ? PL + i * (GW / n) : PL + i * (GW / n) + (GW / n - barW * 2 - 2) / 2;
                    const inH = (d.in / maxVal) * GH;
                    const outH = (d.out / maxVal) * GH;
                    return (
                        <g key={i}>
                            <rect x={bx} y={PT + GH - inH} width={histogram ? GW / n - 1 : barW} height={Math.max(inH, 1)} fill={C.primary} rx={histogram ? 1 : 3} opacity="0.9" />
                            <rect x={histogram ? bx : bx + barW + 2} y={PT + GH - outH} width={histogram ? 0 : barW} height={Math.max(outH, 1)} fill={C.primaryLight} rx={3} opacity="0.8" />
                            {(i % labelStep === 0 || i === n - 1) && (
                                <text x={bx + (histogram ? (GW / n - 1) / 2 : barW)} y={H - 4} textAnchor="middle" fontSize="9" fill={C.axis}>{d.date}</text>
                            )}
                        </g>
                    );
                })}
            </svg>
        );
    };

    return (
        <div>
            <div className="mb-3 flex flex-wrap items-center justify-between gap-2">
                <div className="flex gap-4 text-xs text-slate-500">
                    <span className="flex items-center gap-1.5">
                        <span className="inline-block h-2.5 w-5 rounded-full bg-[#1a56db]" />Stock In
                    </span>
                    <span className="flex items-center gap-1.5">
                        <span className="inline-block h-2.5 w-5 rounded-full bg-[#93c5fd]" />Stock Out
                    </span>
                    {hovered !== null && variant === 'trend' && (
                        <span className="ml-2 font-semibold text-slate-700">
                            {days[hovered].date} · IN {days[hovered].in} · OUT {days[hovered].out}
                        </span>
                    )}
                </div>
                <ChartToggle value={variant} onChange={setVariant} options={['bars', 'histogram', 'trend']} />
            </div>
            {variant === 'trend' && renderTrend()}
            {variant === 'bars' && renderBars(false)}
            {variant === 'histogram' && renderBars(true)}
        </div>
    );
}

// ─── Stock Health Donut ───────────────────────────────────────────────────────

function StockHealthDonut({ total, points, blueShades }: {
    total: number;
    points: { key: string; label: string; value: number; color: string }[];
    blueShades: string[];
}) {
    const [hovered, setHovered] = useState<string | null>(null);
    const r = 76, cx = 100, cy = 100;
    const circ = 2 * Math.PI * r;
    let off = 0;

    return (
        <div className="flex flex-wrap items-center gap-6">
            <svg viewBox="0 0 200 200" className="h-44 w-44 shrink-0">
                <g transform="rotate(-90 100 100)">
                    {points.map((p, i) => {
                        const len = (p.value / total) * circ;
                        const seg = (
                            <circle key={p.key} cx={cx} cy={cy} r={r}
                                fill="none" stroke={blueShades[i % blueShades.length]}
                                strokeWidth="20"
                                strokeDasharray={`${Math.max(0, len - 2)} ${circ}`}
                                strokeDashoffset={-off}
                                opacity={hovered && hovered !== p.key ? 0.3 : 1}
                                className="cursor-pointer transition-opacity duration-200"
                                onMouseEnter={() => setHovered(p.key)}
                                onMouseLeave={() => setHovered(null)}
                            />
                        );
                        off += len;
                        return seg;
                    })}
                </g>
                <text x="100" y="96" textAnchor="middle" fontSize="26" fontWeight="800" fill="#0f172a">{total}</text>
                <text x="100" y="114" textAnchor="middle" fontSize="11" fontWeight="600" fill="#64748b">TOTAL</text>
            </svg>
            <ul className="flex-1 space-y-1.5">
                {points.map((p, i) => {
                    const pct = Math.round((p.value / total) * 100);
                    const active = hovered === p.key;
                    return (
                        <li key={p.key}
                            className={`flex cursor-default items-center gap-2 rounded-lg px-2 py-1 transition-all ${active ? 'bg-blue-50' : ''}`}
                            onMouseEnter={() => setHovered(p.key)}
                            onMouseLeave={() => setHovered(null)}
                        >
                            <span className="size-2.5 shrink-0 rounded-full" style={{ backgroundColor: blueShades[i % blueShades.length] }} />
                            <span className={`flex-1 text-[13px] ${active ? 'font-bold text-slate-900' : 'text-slate-600'}`}>{p.label}</span>
                            <span className="text-sm font-black tabular-nums text-slate-800">{p.value}</span>
                            <span className="w-10 text-right text-[11px] font-semibold text-blue-500">{pct}%</span>
                        </li>
                    );
                })}
            </ul>
        </div>
    );
}

export function StockHealthChart({ total, points }: { total: number; points: { key: string; label: string; value: number; color: string }[] }) {
    const [variant, setVariant] = useState<ChartVariant>('donut');
    const blueShades = ['#1a56db', '#60a5fa', '#bfdbfe'];
    const pts: ChartPoint[] = points.map(p => ({
        key: p.key,
        label: p.label,
        value: p.value,
        href: '/inventory/items',
    }));

    if (total === 0) return <Empty>No inventory items yet.</Empty>;

    return (
        <div>
            <div className="mb-3 flex justify-end">
                <ChartToggle value={variant} onChange={setVariant} options={['bars', 'histogram', 'donut', 'trend']} />
            </div>
            {variant === 'donut' && <StockHealthDonut total={total} points={points} blueShades={blueShades} />}
            {variant === 'trend' && <TrendChart points={pts} />}
            {variant === 'histogram' && <BarsChart points={pts} histogram />}
            {variant === 'bars' && <BarsChart points={pts} />}
        </div>
    );
}

// ─── Procurement Pipeline ─────────────────────────────────────────────────────
export function ProcurementPipelineChart({
    stages,
    requisitionCost,
}: {
    stages: { key: string; label: string; count: number; color: string }[];
    requisitionCost: string;
}) {
    const [variant, setVariant] = useState<ChartVariant>('bars');
    const [hovered, setHovered] = useState<string | null>(null);
    const total = stages.reduce((s, st) => s + st.count, 0);
    if (total === 0) return <Empty>No requisitions yet.</Empty>;

    const blueShades = ['#1a56db', '#3b82f6', '#60a5fa', '#93c5fd', '#bfdbfe', '#dbeafe'];
    const pts: ChartPoint[] = stages.map(st => ({ key: st.key, label: st.label, value: st.count, href: '/procurement/requisitions' }));

    return (
        <div className="space-y-4">
            <div className="flex justify-end">
                <ChartToggle value={variant} onChange={setVariant} options={['bars', 'histogram', 'donut', 'trend']} />
            </div>

            {variant === 'bars' || variant === 'histogram' || variant === 'trend' ? (
                <>
                    {/* Pipeline progress bar */}
                    <div className="flex h-8 overflow-hidden rounded-xl">
                        {stages.map((st, i) => (
                            <div key={st.key}
                                className="flex cursor-default items-center justify-center text-xs font-bold text-white transition-all"
                                style={{
                                    flex: st.count,
                                    backgroundColor: blueShades[i % blueShades.length],
                                    filter: hovered && hovered !== st.key ? 'brightness(0.7)' : undefined,
                                    minWidth: st.count > 0 ? '24px' : undefined,
                                }}
                                onMouseEnter={() => setHovered(st.key)}
                                onMouseLeave={() => setHovered(null)}
                                title={`${st.label}: ${st.count}`}
                            >
                                {st.count}
                            </div>
                        ))}
                    </div>
                    {variant === 'trend' ? <TrendChart points={pts} /> : <BarsChart points={pts} histogram={variant === 'histogram'} />}
                </>
            ) : (
                <DonutChart points={pts} />
            )}

            {/* Legend */}
            <div className="flex flex-wrap gap-x-4 gap-y-1.5">
                {stages.map((st, i) => (
                    <span key={st.key} className={`flex items-center gap-1.5 text-xs transition-opacity ${hovered && hovered !== st.key ? 'opacity-30' : ''}`}>
                        <span className="size-2.5 rounded-sm" style={{ backgroundColor: blueShades[i % blueShades.length] }} />
                        <span className="text-slate-600">{st.label}</span>
                        <span className="font-bold text-slate-900">{st.count}</span>
                    </span>
                ))}
            </div>

            {/* Cost summary */}
            <div className="rounded-xl border border-[#e8f0fe] bg-[#f5f8ff] px-4 py-3">
                <p className="text-xs text-slate-500">Estimated requisition cost (active)</p>
                <p className="mt-0.5 text-lg font-black tabular-nums text-[#1a56db]">ETB {requisitionCost}</p>
            </div>
        </div>
    );
}

// ─── This Month Procurement Chart ────────────────────────────────────────────
export function ProcurementThisMonthChart({
    days,
    monthTotal,
    monthOrders,
    periodLabel = 'This month',
}: {
    days: { date: string; orders: number; value: number }[];
    monthTotal: string;
    monthOrders: number;
    periodLabel?: string;
}) {
    const [variant, setVariant] = useState<ChartVariant>('trend');
    const [hovered, setHovered] = useState<number | null>(null);
    if (days.length === 0) return <Empty>No orders in {periodLabel.toLowerCase()} yet.</Empty>;

    const maxOrders = Math.max(1, ...days.map(d => d.orders));
    const n = days.length;
    const x = (i: number) => n === 1 ? PL + GW / 2 : PL + (i / (n - 1)) * GW;
    const y = (v: number) => PT + GH - (v / maxOrders) * GH;
    const pts: [number, number][] = days.map((d, i) => [x(i), y(d.orders)]);
    const ticks = [0, 0.5, 1].map(t => ({ v: Math.round(maxOrders * t), y: y(maxOrders * t) }));
    const labelStep = Math.ceil(n / 8);

    const renderTrend = () => (
        <svg viewBox={`0 0 ${W} ${H}`} className="w-full" style={{ minHeight: "200px" }}>
            <defs>
                <linearGradient id="pmFill" x1="0" y1="0" x2="0" y2="1">
                    <stop offset="0" stopColor={C.primary} stopOpacity="0.2" />
                    <stop offset="1" stopColor={C.primary} stopOpacity="0" />
                </linearGradient>
            </defs>
            {ticks.map(t => (
                <g key={t.v}>
                    <line x1={PL} x2={W - PR} y1={t.y} y2={t.y} stroke={C.grid} strokeWidth="1" />
                    <text x={PL - 4} y={t.y + 4} textAnchor="end" fontSize="9" fill={C.axis}>{t.v}</text>
                </g>
            ))}
            <path d={_smoothPath(pts, PT + GH)} fill="url(#pmFill)" />
            <path d={_smoothPath(pts)} fill="none" stroke={C.primary} strokeWidth="2.5" />
            {pts.map((pt, i) => (
                <g key={i}
                    onMouseEnter={() => setHovered(i)}
                    onMouseLeave={() => setHovered(null)}
                    className="cursor-pointer"
                >
                    <circle cx={pt[0]} cy={pt[1]} r="10" fill="transparent" />
                    <circle cx={pt[0]} cy={pt[1]} r={hovered === i ? 5 : (days[i].orders > 0 ? 4 : 2.5)}
                        fill={hovered === i ? C.primary : C.dot}
                        stroke={C.dotStroke} strokeWidth="2"
                        className="transition-all duration-150"
                    />
                    {hovered === i && (
                        <text x={pt[0]} y={pt[1] - 10} textAnchor="middle" fontSize="10" fontWeight="700" fill={C.primary}>
                            {days[i].orders}
                        </text>
                    )}
                </g>
            ))}
            <rect x={PL} y={PT} width={GW} height={GH} fill="transparent"
                onMouseMove={e => {
                    const r = (e.currentTarget as SVGRectElement).getBoundingClientRect();
                    setHovered(Math.min(n - 1, Math.max(0, Math.round(((e.clientX - r.left) / r.width) * (n - 1)))));
                }}
                onMouseLeave={() => setHovered(null)}
            />
            {days.map((d, i) => i % labelStep === 0 || i === n - 1 ? (
                <text key={i} x={x(i)} y={H - 4} textAnchor="middle" fontSize="9" fill={C.axis}>{d.date}</text>
            ) : null)}
        </svg>
    );

    const ptsMapped: ChartPoint[] = days.map(d => ({ key: d.date, label: d.date, value: d.orders, href: '/procurement/orders' }));

    return (
        <div className="space-y-4">
            <div className="flex flex-wrap items-center justify-between gap-2">
                <div className="flex gap-6 text-xs text-slate-500">
                    <span>{periodLabel} orders: <strong className="text-slate-800">{monthOrders}</strong></span>
                    <span>Total value: <strong className="text-[#1a56db]">ETB {monthTotal}</strong></span>
                    {hovered !== null && (
                        <span className="text-slate-700 font-semibold">
                            Day {days[hovered].date}: {days[hovered].orders} orders
                        </span>
                    )}
                </div>
                <ChartToggle value={variant} onChange={setVariant} options={['bars', 'histogram', 'donut', 'trend']} />
            </div>
            {variant === 'trend' && renderTrend()}
            {variant === 'bars' && <BarsChart points={ptsMapped} />}
            {variant === 'histogram' && <BarsChart points={ptsMapped} histogram />}
            {variant === 'donut' && <DonutChart points={ptsMapped} />}
        </div>
    );
}



