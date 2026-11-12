import { Head, router } from '@inertiajs/react';
import {
    Activity as ActivityIcon,
    AlertCircle,
    Award,
    BarChart3,
    Calendar,
    CheckCircle2,
    Clock,
    Layers,
    LifeBuoy,
    LineChart,
    Megaphone,
    Percent,
    Phone,
    PieChart,
    Sparkles,
    Target,
    TrendingDown,
    TrendingUp,
    Users,
    X,
} from 'lucide-react';
import { type FormEvent, type ReactNode, useEffect, useMemo, useState } from 'react';
import PageHeader from '../../../components/common/page-header';
import { SearchableSelect, type SearchableOption } from '../../../components/common/searchable-select';
import { Badge } from '../../../components/shadcn/badge';
import Button from '../../../components/ui/button';
import Input from '../../../components/ui/input';
import AppLayout from '../../../layouts/app-layout';

type Money = { currency: string; total: number; amount: number };

type EmployeePerformance = {
    user_id: number;
    name: string;
    is_deactivated?: boolean;
    assigned_cohort: number;
    active_workload: number;
    activities_performed: number;
    overdue_follow_ups: number;
    avg_first_response_minutes: number | null;
    leads_qualified: number;
    opportunities_won: number;
    won_revenue: number;
};

type CampaignReport = {
    id: number;
    name: string;
    number: string;
    type: string;
    channel: string | null;
    status: string;
    currency: string;
    spend: number;
    total_leads: number;
    qualified_leads: number;
    cpl: number;
    cpql: number;
    won_opportunities: number;
    attributed_revenue: number;
    roi: number | null;
};

type CampaignSummary = {
    total_spend: number;
    total_leads: number;
    total_qualified: number;
    total_revenue: number;
    overall_cpl: number;
    overall_cpql: number;
    overall_roi: number | null;
};

type ResponseTimeCohortWindow = {
    key: string;
    label: string;
    count: number;
    percent_of_responded: number;
    percent_of_total: number;
    badge_tone: string;
};

type ResponseTimeCohorts = {
    total_leads: number;
    responded_leads: number;
    unresponded_leads: number;
    response_rate: number;
    avg_response_minutes: number | null;
    median_response_minutes: number | null;
    sla_under_1h_rate: number;
    sla_under_24h_rate: number;
    windows: ResponseTimeCohortWindow[];
};

type SalesCycleCohortWindow = {
    key: string;
    label: string;
    total_deals: number;
    won_deals: number;
    lost_deals: number;
    won_amount: number;
    win_rate: number;
    percent_of_closed: number;
    avg_days_in_cohort: number | null;
};

type SalesCycleCohorts = {
    total_closed: number;
    won_count: number;
    lost_count: number;
    overall_win_rate: number;
    avg_cycle_days_won: number | null;
    avg_cycle_days_lost: number | null;
    avg_cycle_days_overall: number | null;
    median_cycle_days_overall: number | null;
    windows: SalesCycleCohortWindow[];
};

type Props = {
    filters: { from: string; to: string; user_id?: string | null };
    leads: {
        total: number;
        converted: number;
        conversion_rate: number;
        by_status: { status: string; total: number }[];
        by_source: { source: string; total: number }[];
    };
    pipeline: {
        open: { stage: string; currency: string; total: number; amount: number }[];
        won: Money[];
        lost: Money[];
        win_rate: number;
    };
    activities: {
        by_user: { user: string; overdue: number; upcoming: number }[];
        calls_meetings: { type: string; total: number; completed: number }[];
    };
    tickets: {
        by_status: { status: string; total: number }[];
        by_priority: { priority: string; total: number }[];
        open_by_assignee: { user: string; total: number }[];
    };
    customers: { by_month: { month: string; total: number }[] };
    employee_performance: EmployeePerformance[];
    campaign_analytics: {
        summary: CampaignSummary | null;
        campaigns: CampaignReport[];
    };
    response_time_cohorts?: ResponseTimeCohorts;
    sales_cycle_cohorts?: SalesCycleCohorts;
};

/* ------------------------------------------------------------------ */
/* Design tokens: blue gradients everywhere, green/red ONLY for money. */
/* ------------------------------------------------------------------ */
const BLUE_DEEP = '#003B8E';
const BLUE = '#0057C6';
const BLUE_LIGHT = '#4DA3FF';
const DONUT_SHADES = ['#003B8E', '#0057C6', '#2F80ED', '#4DA3FF', '#8CC4FF', '#BBDDFF'];

const gradBar = 'bg-linear-to-r from-[#0057C6] to-[#4DA3FF]';
const gradChip = 'bg-linear-to-br from-[#0057C6] to-[#4DA3FF] text-white';
const gradSoft = 'bg-linear-to-br from-[#0057C6]/10 to-[#4DA3FF]/5';
const moneyUp = 'text-blue-600 dark:text-blue-400';
const moneyDown = 'text-rose-600 dark:text-rose-400';

const label = (value: string) => value.replace(/_/g, ' ').replace(/^\w/, (c) => c.toUpperCase());
const money = (amount: number, currency: string = 'ETB') =>
    `${currency} ${amount.toLocaleString(undefined, { maximumFractionDigits: 0 })}`;
const sum = (rows: { total: number }[]) => rows.reduce((acc, row) => acc + row.total, 0);
const roiText = (roi: number) => `${roi > 0 ? '+' : ''}${roi}%`;

function Section({
    title,
    subtitle,
    badge,
    icon: Icon,
    children,
    className = '',
}: {
    title: string;
    subtitle?: string;
    badge?: string;
    icon?: typeof ActivityIcon;
    children: ReactNode;
    className?: string;
}) {
    return (
        <section className={`relative overflow-hidden rounded-2xl border border-border bg-card p-5 shadow-xs lg:p-6 ${className}`}>
            <span className={`absolute inset-x-0 top-0 h-1 ${gradBar}`} aria-hidden="true" />
            <div className="flex flex-wrap items-center justify-between gap-3">
                <div className="flex items-center gap-3">
                    {Icon && (
                        <div className={`flex size-10 items-center justify-center rounded-xl shadow-sm ${gradChip}`}>
                            <Icon className="size-5" />
                        </div>
                    )}
                    <div>
                        <h2 className="text-base font-bold leading-tight text-foreground">{title}</h2>
                        {subtitle && <p className="mt-0.5 text-xs text-muted-foreground">{subtitle}</p>}
                    </div>
                </div>
                {badge && (
                    <Badge variant="outline" className="border-primary/25 bg-primary/5 px-2.5 py-0.5 text-xs font-semibold text-primary">
                        {badge}
                    </Badge>
                )}
            </div>
            <div className="mt-5">{children}</div>
        </section>
    );
}

function MiniStat({ title, value, tone }: { title: string; value: ReactNode; tone?: 'up' | 'down' }) {
    return (
        <div className={`rounded-xl border border-border/70 p-3 ${gradSoft}`}>
            <div className="text-xs font-medium text-muted-foreground">{title}</div>
            <div className={`mt-1 text-base font-extrabold ${tone === 'up' ? moneyUp : tone === 'down' ? moneyDown : 'text-foreground'}`}>
                {value}
            </div>
        </div>
    );
}

function MetricCard({
    title,
    value,
    hint,
    icon: Icon,
    tone,
    progress,
    trend,
}: {
    title: string;
    value: ReactNode;
    hint?: ReactNode;
    icon: typeof ActivityIcon;
    tone?: 'up' | 'down';
    progress?: { value: number; max: number; label: string };
    trend?: { value: string; positive: boolean };
}) {
    const pct = progress ? Math.min(100, Math.max(0, (progress.value / (progress.max || 1)) * 100)) : 0;

    return (
        <div className="rounded-2xl border border-border bg-card p-5 shadow-xs">
            <div className="flex items-center justify-between gap-2">
                <p className="text-sm font-semibold text-muted-foreground">{title}</p>
                <div className={`flex size-8 items-center justify-center rounded-lg ${gradSoft} text-primary`}>
                    <Icon className="size-4" />
                </div>
            </div>
            <div className="mt-2 flex items-baseline gap-2">
                <span
                    className={`text-2xl font-black tracking-tight lg:text-3xl ${
                        tone === 'up' ? moneyUp : tone === 'down' ? moneyDown : 'text-foreground'
                    }`}
                >
                    {value}
                </span>
                {trend && (
                    <span className={`inline-flex items-center text-xs font-bold ${trend.positive ? moneyUp : moneyDown}`}>
                        {trend.positive ? <TrendingUp className="mr-0.5 size-3.5" /> : <TrendingDown className="mr-0.5 size-3.5" />}
                        {trend.value}
                    </span>
                )}
            </div>
            {progress ? (
                <div className="mt-3 space-y-1.5">
                    <div className="h-1.5 w-full overflow-hidden rounded-full bg-muted">
                        <div className={`h-full rounded-full transition-all duration-500 ${gradBar}`} style={{ width: `${pct}%` }} />
                    </div>
                    <div className="text-xs text-muted-foreground">{progress.label}</div>
                </div>
            ) : (
                hint && <p className="mt-2 text-xs text-muted-foreground">{hint}</p>
            )}
        </div>
    );
}

/** The one bold moment on the page: a deep-blue banner with the headline numbers. */
function HeroBand({
    wonAmount,
    wonCount,
    openAmount,
    openDeals,
    winRate,
    roi,
}: {
    wonAmount: number;
    wonCount: number;
    openAmount: number;
    openDeals: number;
    winRate: number;
    roi: number | null | undefined;
}) {
    return (
        <div
            className="relative overflow-hidden rounded-3xl p-6 text-white shadow-md lg:p-8"
            style={{ background: `linear-gradient(120deg, ${BLUE_DEEP} 0%, ${BLUE} 55%, ${BLUE_LIGHT} 100%)` }}
        >
            <div className="pointer-events-none absolute -right-16 -top-20 size-72 rounded-full bg-white/10 blur-2xl" aria-hidden="true" />
            <div className="pointer-events-none absolute -bottom-24 left-1/3 size-64 rounded-full bg-white/10 blur-3xl" aria-hidden="true" />
            <div className="relative grid gap-6 lg:grid-cols-[1.4fr_1fr_1fr]">
                <div>
                    <p className="text-sm font-medium text-white/75">Revenue won in this period</p>
                    <p className="mt-1 text-4xl font-black tracking-tight text-white lg:text-5xl">{money(wonAmount)}</p>
                    <p className="mt-2 text-sm text-white/80">
                        {wonCount} won {wonCount === 1 ? 'deal' : 'deals'}, {winRate}% win rate
                    </p>
                </div>
                <div className="border-white/20 lg:border-l lg:pl-6">
                    <p className="text-sm font-medium text-white/75">Open pipeline</p>
                    <p className="mt-1 text-2xl font-extrabold">{money(openAmount)}</p>
                    <p className="mt-1 text-sm text-white/80">{openDeals} open deals</p>
                </div>
                <div className="border-white/20 lg:border-l lg:pl-6">
                    <p className="text-sm font-medium text-white/75">Marketing ROI</p>
                    <p
                        className={`mt-1 text-2xl font-extrabold ${
                            roi === null || roi === undefined ? 'text-white' : roi >= 0 ? 'text-emerald-300' : 'text-rose-300'
                        }`}
                    >
                        {roi === null || roi === undefined ? '—' : roiText(roi)}
                    </p>
                    <p className="mt-1 text-sm text-white/80">Return on campaign spend</p>
                </div>
            </div>
        </div>
    );
}

function AreaLineGraph({
    data,
    height = 200,
    unit = 'accounts',
    currency,
}: {
    data: { label: string; value: number }[];
    height?: number;
    unit?: string;
    currency?: string;
}) {
    const [hovered, setHovered] = useState<number | null>(null);

    if (data.length === 0) {
        return <div className="flex h-44 items-center justify-center text-sm text-muted-foreground">No trend points for this selection.</div>;
    }

    const padL = 40;
    const padR = 24;
    const padT = 20;
    const padB = 26;
    const w = 600;
    const maxVal = Math.max(1, ...data.map((d) => d.value));
    const bottom = height - padB;
    const getX = (i: number) => (data.length === 1 ? w / 2 : padL + (i / (data.length - 1)) * (w - padL - padR));
    const getY = (v: number) => bottom - (v / maxVal) * (height - padT - padB);
    const pts = data.map((d, i) => ({ x: getX(i), y: getY(d.value), ...d }));

    let line = `M ${pts[0].x} ${pts[0].y}`;
    for (let i = 1; i < pts.length; i++) {
        const mx = pts[i - 1].x + (pts[i].x - pts[i - 1].x) / 2;
        line += ` C ${mx} ${pts[i - 1].y}, ${mx} ${pts[i].y}, ${pts[i].x} ${pts[i].y}`;
    }
    const area = `${line} L ${pts[pts.length - 1].x} ${bottom} L ${pts[0].x} ${bottom} Z`;
    const active = hovered !== null ? pts[hovered] : null;

    return (
        <div className="space-y-2">
            <div className="relative w-full">
                <svg viewBox={`0 0 ${w} ${height}`} className="w-full overflow-visible" preserveAspectRatio="none">
                    <defs>
                        <linearGradient id="reportAreaFill" x1="0" y1="0" x2="0" y2="1">
                            <stop offset="0%" stopColor={BLUE_LIGHT} stopOpacity="0.45" />
                            <stop offset="100%" stopColor={BLUE} stopOpacity="0" />
                        </linearGradient>
                        <linearGradient id="reportLineStroke" x1="0" y1="0" x2="1" y2="0">
                            <stop offset="0%" stopColor={BLUE} />
                            <stop offset="100%" stopColor={BLUE_LIGHT} />
                        </linearGradient>
                    </defs>
                    {[0, 0.5, 1].map((p) => {
                        const y = bottom - p * (height - padT - padB);

                        return (
                            <g key={p}>
                                <line x1={padL} x2={w - padR} y1={y} y2={y} stroke="currentColor" className="text-border/70" strokeDasharray="3 3" />
                                <text x={padL - 6} y={y + 3.5} textAnchor="end" className="fill-muted-foreground text-[10px] font-medium">
                                    {Math.round(p * maxVal)}
                                </text>
                            </g>
                        );
                    })}
                    <path d={area} fill="url(#reportAreaFill)" />
                    <path d={line} fill="none" stroke="url(#reportLineStroke)" strokeWidth="3" strokeLinecap="round" strokeLinejoin="round" />
                    {pts.map((pt, i) => (
                        <g key={pt.label}>
                            <circle
                                cx={pt.x}
                                cy={pt.y}
                                r={hovered === i ? 6 : 4}
                                className={hovered === i ? 'fill-primary stroke-card stroke-2' : 'fill-card stroke-primary stroke-2'}
                            />
                            <circle
                                cx={pt.x}
                                cy={pt.y}
                                r={16}
                                fill="transparent"
                                className="cursor-pointer"
                                onMouseEnter={() => setHovered(i)}
                                onMouseLeave={() => setHovered(null)}
                            />
                        </g>
                    ))}
                </svg>
                {active && (
                    <div
                        className="pointer-events-none absolute -top-8 z-20 -translate-x-1/2 whitespace-nowrap rounded-lg bg-foreground px-2.5 py-1 text-xs font-semibold text-background shadow-md"
                        style={{ left: `${(active.x / w) * 100}%` }}
                    >
                        {active.label}: {currency ? money(active.value, currency) : `${active.value} ${unit}`}
                    </div>
                )}
            </div>
            <div className="flex justify-between px-2 text-xs font-medium text-muted-foreground">
                {pts.map((pt) => (
                    <span key={pt.label} className="truncate px-1 text-center" title={pt.label}>
                        {pt.label}
                    </span>
                ))}
            </div>
        </div>
    );
}

function PipelineFunnelSection({ stages }: { stages: { stage: string; currency: string; total: number; amount: number }[] }) {
    const [view, setView] = useState<'funnel' | 'graph'>('funnel');

    if (stages.length === 0) {
        return (
            <div className="flex flex-col items-center justify-center py-10 text-center">
                <Target className="mb-2 size-10 text-primary/30" />
                <p className="text-sm font-semibold text-foreground">No open deals</p>
                <p className="text-xs text-muted-foreground">There are no open opportunities in this date range.</p>
            </div>
        );
    }

    const totalDeals = sum(stages);
    const totalAmount = stages.reduce((a, s) => a + s.amount, 0);
    const maxAmount = Math.max(1, ...stages.map((s) => s.amount));
    const currency = stages[0]?.currency || 'ETB';

    return (
        <div className="space-y-4">
            <div className={`flex flex-wrap items-center justify-between gap-3 rounded-xl border border-border/70 p-3 text-sm ${gradSoft}`}>
                <div className="flex items-center gap-5">
                    <span className="text-muted-foreground">
                        Open deals <b className="ml-1 text-foreground">{totalDeals}</b>
                    </span>
                    <span className="text-muted-foreground">
                        Pipeline value <b className="ml-1 text-primary">{money(totalAmount, currency)}</b>
                    </span>
                </div>
                <div className="flex gap-1 rounded-lg border border-border bg-card p-0.5">
                    {(['funnel', 'graph'] as const).map((m) => (
                        <button
                            key={m}
                            type="button"
                            onClick={() => setView(m)}
                            className={`rounded-md px-3 py-1 text-xs font-semibold transition ${
                                view === m ? `${gradChip} shadow-xs` : 'text-muted-foreground hover:text-foreground'
                            }`}
                        >
                            {m === 'funnel' ? 'Funnel' : 'Graph'}
                        </button>
                    ))}
                </div>
            </div>

            {view === 'funnel' ? (
                <div className="space-y-2.5">
                    {stages.map((st, idx) => {
                        const width = Math.max(12, Math.round((st.amount / maxAmount) * 100));
                        const share = totalAmount > 0 ? Math.round((st.amount / totalAmount) * 100) : 0;

                        return (
                            <div key={st.stage} className="rounded-xl border border-border/70 p-3.5">
                                <div className="mb-2 flex flex-wrap items-center justify-between gap-2">
                                    <div className="flex items-center gap-2">
                                        <span className={`flex size-6 items-center justify-center rounded-md text-xs font-bold ${gradChip}`}>
                                            {idx + 1}
                                        </span>
                                        <span className="text-sm font-bold text-foreground">{st.stage}</span>
                                        <span className="text-xs text-muted-foreground">
                                            {st.total} {st.total === 1 ? 'deal' : 'deals'}
                                        </span>
                                    </div>
                                    <div className="text-sm">
                                        <b className="text-foreground">{money(st.amount, st.currency)}</b>
                                        <span className="ml-2 text-xs text-muted-foreground">{share}% of value</span>
                                    </div>
                                </div>
                                <div className="h-3 w-full overflow-hidden rounded-full bg-muted/70">
                                    <div className={`h-full rounded-full transition-all duration-500 ${gradBar}`} style={{ width: `${width}%` }} />
                                </div>
                            </div>
                        );
                    })}
                </div>
            ) : (
                <AreaLineGraph data={stages.map((s) => ({ label: s.stage, value: s.amount }))} currency={currency} />
            )}
        </div>
    );
}

function RankedBars({
    items,
    emptyMessage = 'No data for this breakdown.',
}: {
    items: { key: string; label: string; value: number }[];
    emptyMessage?: string;
}) {
    if (items.length === 0 || items.every((i) => i.value === 0)) {
        return <div className="py-8 text-center text-sm text-muted-foreground">{emptyMessage}</div>;
    }

    const total = sum(items.map((i) => ({ total: i.value })));
    const max = Math.max(1, ...items.map((i) => i.value));

    return (
        <div className="space-y-3.5">
            {items.map((item, i) => (
                <div key={item.key} className="space-y-1.5">
                    <div className="flex items-center justify-between gap-2 text-sm">
                        <span className="truncate font-medium text-foreground" title={item.label}>
                            {item.label}
                        </span>
                        <span className="shrink-0 text-xs text-muted-foreground">
                            <b className="mr-2 text-sm text-foreground">{item.value}</b>
                            {total > 0 ? Math.round((item.value / total) * 100) : 0}%
                        </span>
                    </div>
                    <div className="h-2.5 w-full overflow-hidden rounded-full bg-muted/70">
                        <div
                            className={`h-full rounded-full transition-all duration-500 ${gradBar}`}
                            style={{ width: `${Math.max(4, Math.round((item.value / max) * 100))}%`, opacity: Math.max(0.5, 1 - i * 0.1) }}
                        />
                    </div>
                </div>
            ))}
        </div>
    );
}

function StatusDonut({ items }: { items: { key: string; label: string; value: number }[] }) {
    const total = items.reduce((a, i) => a + i.value, 0);

    if (total === 0) {
        return <div className="py-8 text-center text-sm text-muted-foreground">No leads in this date range.</div>;
    }

    let offset = 0;

    return (
        <div className="flex flex-col items-center gap-5">
            <div className="relative size-36">
                <svg viewBox="0 0 36 36" className="size-full -rotate-90">
                    <circle cx="18" cy="18" r="15.9155" fill="none" stroke="currentColor" strokeWidth="4" className="text-muted" />
                    {items.map((item, i) => {
                        const pct = (item.value / total) * 100;
                        const seg = (
                            <circle
                                key={item.key}
                                cx="18"
                                cy="18"
                                r="15.9155"
                                fill="none"
                                stroke={DONUT_SHADES[i % DONUT_SHADES.length]}
                                strokeWidth="4"
                                strokeDasharray={`${pct} ${100 - pct}`}
                                strokeDashoffset={-offset}
                            />
                        );
                        offset += pct;

                        return seg;
                    })}
                </svg>
                <div className="absolute inset-0 flex flex-col items-center justify-center">
                    <span className="text-2xl font-black text-foreground">{total}</span>
                    <span className="text-xs text-muted-foreground">leads</span>
                </div>
            </div>
            <ul className="w-full space-y-2 text-sm">
                {items.map((item, i) => (
                    <li key={item.key} className="flex items-center justify-between gap-2">
                        <span className="flex items-center gap-2 text-foreground">
                            <span className="size-2.5 rounded-full" style={{ background: DONUT_SHADES[i % DONUT_SHADES.length] }} />
                            {item.label}
                        </span>
                        <span className="text-xs text-muted-foreground">
                            <b className="mr-2 text-sm text-foreground">{item.value}</b>
                            {Math.round((item.value / total) * 100)}%
                        </span>
                    </li>
                ))}
            </ul>
        </div>
    );
}

function monthLabel(key: string) {
    const [y, m] = key.split('-').map(Number);

    if (!y || !m) {
        return { month: key, year: '' };
    }

    const d = new Date(y, m - 1, 1);

    return { month: d.toLocaleDateString(undefined, { month: 'short' }), year: String(y) };
}

function CustomerGrowthChart({ data }: { data: { month: string; total: number }[] }) {
    if (data.length === 0) {
        return <div className="py-10 text-center text-sm text-muted-foreground">No new customers in this date range.</div>;
    }

    const total = data.reduce((a, d) => a + d.total, 0);
    const best = data.reduce((a, d) => (d.total > a.total ? d : a), data[0]);
    const max = Math.max(1, ...data.map((d) => d.total));
    const top = max <= 4 ? 4 : Math.ceil(max / 4) * 4;
    const ticks = [0, 1, 2, 3, 4].map((i) => (top / 4) * i);
    const col = 'max-w-20 flex-1';

    return (
        <div className="space-y-5">
            <div className="grid gap-3 sm:grid-cols-3">
                <MiniStat title="New customers" value={total} />
                <MiniStat title="Monthly average" value={(total / data.length).toFixed(1)} />
                <MiniStat title="Best month" value={`${monthLabel(best.month).month} ${monthLabel(best.month).year} (${best.total})`} />
            </div>

            <div className="flex gap-3">
                <div className="flex h-52 flex-col-reverse justify-between text-xs font-medium text-muted-foreground">
                    {ticks.map((t) => (
                        <span key={t} className="leading-none">
                            {t}
                        </span>
                    ))}
                </div>

                <div className="min-w-0 flex-1">
                    <div className="relative h-52">
                        <div className="absolute inset-0 flex flex-col-reverse justify-between" aria-hidden="true">
                            {ticks.map((t) => (
                                <div key={t} className="border-t border-dashed border-border/70" />
                            ))}
                        </div>
                        <div className="absolute inset-0 flex items-end justify-around gap-3 px-2">
                            {data.map((d) => (
                                <div key={d.month} className={`flex h-full flex-col items-center justify-end ${col}`} title={`${d.month}: ${d.total} accounts`}>
                                    <span className="mb-1 text-sm font-bold text-primary">{d.total}</span>
                                    <div
                                        className="w-full max-w-12 rounded-t-lg bg-linear-to-t from-[#0057C6] to-[#4DA3FF] shadow-sm transition-all duration-500"
                                        style={{ height: `${Math.max(2, (d.total / top) * 100)}%`, opacity: d.month === best.month ? 1 : 0.8 }}
                                    />
                                </div>
                            ))}
                        </div>
                    </div>
                    <div className="mt-2 flex justify-around gap-3 px-2">
                        {data.map((d) => {
                            const l = monthLabel(d.month);

                            return (
                                <div key={d.month} className={`${col} text-center leading-tight`}>
                                    <div className="text-xs font-semibold text-foreground">{l.month}</div>
                                    <div className="text-[11px] text-muted-foreground">{l.year}</div>
                                </div>
                            );
                        })}
                    </div>
                </div>
            </div>

            {data.length === 1 && <p className="text-center text-xs text-muted-foreground">Only one month in this range. Choose a longer range to compare months.</p>}
        </div>
    );
}

function WinLossMeter({ won, lost, winRate }: { won: Money[]; lost: Money[]; winRate: number }) {
    const wonCount = sum(won);
    const lostCount = sum(lost);
    const closed = wonCount + lostCount;
    const wonAmount = won.reduce((a, r) => a + r.amount, 0);
    const lostAmount = lost.reduce((a, r) => a + r.amount, 0);
    const currency = won[0]?.currency || lost[0]?.currency || 'ETB';
    const arc = 'M18 2.0845 a 15.9155 15.9155 0 0 1 0 31.831 a 15.9155 15.9155 0 0 1 0 -31.831';

    return (
        <div className="space-y-5">
            <div className={`flex flex-wrap items-center justify-around gap-4 rounded-xl border border-border/70 p-4 ${gradSoft}`}>
                <div className="relative flex size-28 shrink-0 items-center justify-center">
                    <svg className="size-full -rotate-90" viewBox="0 0 36 36">
                        <defs>
                            <linearGradient id="gaugeStroke" x1="0" y1="0" x2="1" y2="1">
                                <stop offset="0%" stopColor={BLUE} />
                                <stop offset="100%" stopColor={BLUE_LIGHT} />
                            </linearGradient>
                        </defs>
                        <path className="text-muted" strokeWidth="3.5" stroke="currentColor" fill="none" d={arc} />
                        <path
                            strokeDasharray={`${winRate}, 100`}
                            strokeWidth="3.5"
                            strokeLinecap="round"
                            stroke="url(#gaugeStroke)"
                            fill="none"
                            d={arc}
                            className="transition-all duration-700"
                        />
                    </svg>
                    <div className="absolute inset-0 flex flex-col items-center justify-center">
                        <span className="text-xl font-black text-foreground">{winRate}%</span>
                        <span className="text-xs text-muted-foreground">Win rate</span>
                    </div>
                </div>
                <div className="space-y-2 text-sm">
                    <div className="flex items-center gap-2">
                        <span className="text-muted-foreground">Won</span>
                        <b className="text-foreground">{wonCount}</b>
                        <span className={`font-semibold ${moneyUp}`}>{money(wonAmount, currency)}</span>
                    </div>
                    <div className="flex items-center gap-2">
                        <span className="text-muted-foreground">Lost</span>
                        <b className="text-foreground">{lostCount}</b>
                        <span className={`font-semibold ${moneyDown}`}>{money(lostAmount, currency)}</span>
                    </div>
                    <div className="border-t border-border pt-1.5 text-xs text-muted-foreground">
                        Decided deals: <b className="text-foreground">{closed}</b>
                    </div>
                </div>
            </div>

            {closed > 0 ? (
                <div className="space-y-1.5">
                    <div className="flex justify-between text-xs font-semibold">
                        <span className={moneyUp}>Won {Math.round((wonCount / closed) * 100)}%</span>
                        <span className={moneyDown}>Lost {Math.round((lostCount / closed) * 100)}%</span>
                    </div>
                    <div className="flex h-3 w-full overflow-hidden rounded-full bg-muted">
                        <div className="h-full bg-blue-600" style={{ width: `${(wonCount / closed) * 100}%` }} />
                        <div className="h-full bg-rose-600" style={{ width: `${(lostCount / closed) * 100}%` }} />
                    </div>
                </div>
            ) : (
                <p className="text-center text-xs text-muted-foreground">No deals were won or lost in this period.</p>
            )}
        </div>
    );
}

const th = 'px-3 py-3 font-semibold';
const td = 'px-3 py-3';

function TableShell({ children }: { children: ReactNode }) {
    return (
        <div className="overflow-hidden rounded-xl border border-border/80">
            <div className="overflow-x-auto">
                <table className="w-full text-left text-sm">{children}</table>
            </div>
        </div>
    );
}

function Spotlight({ icon: Icon, title, name, children }: { icon: typeof ActivityIcon; title: string; name: string; children: ReactNode }) {
    return (
        <div className="flex items-start gap-3 rounded-2xl border border-border bg-card p-4 shadow-xs">
            <div className={`flex size-10 shrink-0 items-center justify-center rounded-xl shadow-sm ${gradChip}`}>
                <Icon className="size-5" />
            </div>
            <div className="min-w-0">
                <div className="text-xs font-semibold text-primary">{title}</div>
                <div className="truncate text-lg font-extrabold text-foreground">{name}</div>
                <div className="mt-0.5 text-xs text-muted-foreground">{children}</div>
            </div>
        </div>
    );
}

function LeadResponseCohortsSection({ cohorts }: { cohorts?: ResponseTimeCohorts }) {
    if (!cohorts || cohorts.total_leads === 0) {
        return (
            <div className="flex flex-col items-center justify-center py-8 text-center text-sm text-muted-foreground">
                <Clock className="mb-2 size-8 text-primary/30" />
                <p className="font-semibold text-foreground">No response data</p>
                <p className="text-xs">No leads with response timing in this date range.</p>
            </div>
        );
    }

    const formatMins = (mins: number | null) => {
        if (mins === null) return '—';
        if (mins < 60) return `${Math.round(mins)}m`;
        const hours = (mins / 60).toFixed(1);
        return `${hours}h`;
    };

    return (
        <div className="space-y-5">
            <div className="grid gap-3 sm:grid-cols-2 lg:grid-cols-4">
                <MiniStat title="First response rate" value={`${cohorts.response_rate}%`} />
                <MiniStat title="Avg response time" value={formatMins(cohorts.avg_response_minutes)} />
                <MiniStat title="< 1h SLA compliance" value={`${cohorts.sla_under_1h_rate}%`} />
                <MiniStat title="< 24h SLA compliance" value={`${cohorts.sla_under_24h_rate}%`} />
            </div>

            {/* Response distribution bar */}
            <div>
                <div className="mb-2 flex items-center justify-between text-xs font-semibold text-muted-foreground">
                    <span>Response window distribution</span>
                    <span>{cohorts.responded_leads} responded / {cohorts.total_leads} total</span>
                </div>
                <div className="flex h-3 w-full overflow-hidden rounded-full bg-muted">
                    {cohorts.windows.map((w) => {
                        const bg =
                            w.key === 'under_1h'
                                ? 'bg-emerald-500'
                                : w.key === '1h_to_4h'
                                ? 'bg-blue-500'
                                : w.key === '4h_to_24h'
                                ? 'bg-amber-500'
                                : 'bg-rose-500';
                        if (w.percent_of_responded <= 0) return null;
                        return (
                            <div
                                key={w.key}
                                className={`h-full ${bg} transition-all duration-300`}
                                style={{ width: `${w.percent_of_responded}%` }}
                                title={`${w.label}: ${w.count} leads (${w.percent_of_responded}%)`}
                            />
                        );
                    })}
                </div>
            </div>

            {/* Window Breakdown Cards */}
            <div className="grid gap-3 sm:grid-cols-2 lg:grid-cols-4">
                {cohorts.windows.map((w) => {
                    const toneBorder =
                        w.key === 'under_1h'
                            ? 'border-emerald-200 dark:border-emerald-950/40'
                            : w.key === '1h_to_4h'
                            ? 'border-blue-200 dark:border-blue-950/40'
                            : w.key === '4h_to_24h'
                            ? 'border-amber-200 dark:border-amber-950/40'
                            : 'border-rose-200 dark:border-rose-950/40';

                    const toneDot =
                        w.key === 'under_1h'
                            ? 'bg-emerald-500'
                            : w.key === '1h_to_4h'
                            ? 'bg-blue-500'
                            : w.key === '4h_to_24h'
                            ? 'bg-amber-500'
                            : 'bg-rose-500';

                    return (
                        <div key={w.key} className={`rounded-xl border ${toneBorder} bg-card p-3.5 shadow-2xs`}>
                            <div className="flex items-center justify-between gap-1.5">
                                <span className="flex items-center gap-2 text-xs font-bold text-foreground">
                                    <span className={`size-2.5 rounded-full ${toneDot}`} />
                                    {w.label}
                                </span>
                                <Badge variant="outline" className="px-1.5 py-0 text-[10px] font-semibold">
                                    {w.percent_of_responded}%
                                </Badge>
                            </div>
                            <div className="mt-3 flex items-baseline justify-between">
                                <span className="text-2xl font-extrabold text-foreground">{w.count}</span>
                                <span className="text-xs text-muted-foreground">{w.percent_of_total}% of all leads</span>
                            </div>
                        </div>
                    );
                })}
            </div>
        </div>
    );
}

function SalesCycleCohortsSection({ cohorts }: { cohorts?: SalesCycleCohorts }) {
    if (!cohorts || cohorts.total_closed === 0) {
        return (
            <div className="flex flex-col items-center justify-center py-8 text-center text-sm text-muted-foreground">
                <Target className="mb-2 size-8 text-primary/30" />
                <p className="font-semibold text-foreground">No closed deals</p>
                <p className="text-xs">No opportunities closed in this date range to calculate cycle duration cohorts.</p>
            </div>
        );
    }

    return (
        <div className="space-y-5">
            <div className="grid gap-3 sm:grid-cols-2 lg:grid-cols-4">
                <MiniStat title="Overall win rate" value={`${cohorts.overall_win_rate}%`} />
                <MiniStat title="Avg cycle (Won deals)" value={cohorts.avg_cycle_days_won !== null ? `${cohorts.avg_cycle_days_won} days` : '—'} />
                <MiniStat title="Avg cycle (Lost deals)" value={cohorts.avg_cycle_days_lost !== null ? `${cohorts.avg_cycle_days_lost} days` : '—'} />
                <MiniStat title="Median cycle (Overall)" value={cohorts.median_cycle_days_overall !== null ? `${cohorts.median_cycle_days_overall} days` : '—'} />
            </div>

            {/* Table of cohorts */}
            <div className="overflow-x-auto rounded-xl border border-border/70">
                <table className="w-full text-left text-sm">
                    <thead className="bg-muted/50 text-xs font-semibold text-muted-foreground">
                        <tr>
                            <th className="px-4 py-3">Duration Cohort</th>
                            <th className="px-4 py-3 text-right">Closed Deals</th>
                            <th className="px-4 py-3 text-right">Share</th>
                            <th className="px-4 py-3 text-right">Won</th>
                            <th className="px-4 py-3 text-right">Lost</th>
                            <th className="px-4 py-3 text-right">Win Rate</th>
                            <th className="px-4 py-3 text-right">Won Revenue</th>
                            <th className="px-4 py-3 text-right">Avg Cohort Days</th>
                        </tr>
                    </thead>
                    <tbody className="divide-y divide-border/60">
                        {cohorts.windows.map((w) => (
                            <tr key={w.key} className="transition-colors hover:bg-muted/30">
                                <td className="px-4 py-3 font-semibold text-foreground">{w.label}</td>
                                <td className="px-4 py-3 text-right font-medium">{w.total_deals}</td>
                                <td className="px-4 py-3 text-right text-xs text-muted-foreground">{w.percent_of_closed}%</td>
                                <td className="px-4 py-3 text-right font-semibold text-emerald-600 dark:text-emerald-400">{w.won_deals}</td>
                                <td className="px-4 py-3 text-right font-semibold text-rose-600 dark:text-rose-400">{w.lost_deals}</td>
                                <td className="px-4 py-3 text-right">
                                    <div className="inline-flex items-center gap-1.5 font-bold">
                                        <span className={w.win_rate >= 50 ? 'text-emerald-600' : 'text-foreground'}>{w.win_rate}%</span>
                                    </div>
                                </td>
                                <td className="px-4 py-3 text-right font-mono text-xs">{money(w.won_amount)}</td>
                                <td className="px-4 py-3 text-right text-xs text-muted-foreground">
                                    {w.avg_days_in_cohort !== null ? `${w.avg_days_in_cohort}d` : '—'}
                                </td>
                            </tr>
                        ))}
                    </tbody>
                </table>
            </div>
        </div>
    );
}

export default function ReportsIndex({
    filters,
    leads,
    pipeline,
    activities,
    tickets,
    customers,
    employee_performance = [],
    campaign_analytics = { summary: null, campaigns: [] },
    response_time_cohorts,
    sales_cycle_cohorts,
}: Props) {
    const [from, setFrom] = useState(filters.from);
    const [to, setTo] = useState(filters.to);
    const [userId, setUserId] = useState(filters.user_id ? String(filters.user_id) : '');
    const [activeTab, setActiveTab] = useState<'all' | 'pipeline' | 'leads' | 'team' | 'campaigns' | 'support'>('all');

    const [availableMembers, setAvailableMembers] = useState<EmployeePerformance[]>(() => employee_performance);

    useEffect(() => {
        if (employee_performance.length > 0) {
            setAvailableMembers((prev) => {
                const map = new Map<number, EmployeePerformance>();
                prev.forEach((m) => map.set(m.user_id, m));
                employee_performance.forEach((m) => map.set(m.user_id, m));
                return Array.from(map.values()).sort((a, b) => a.name.localeCompare(b.name));
            });
        }
    }, [employee_performance]);

    useEffect(() => {
        setUserId(filters.user_id ? String(filters.user_id) : '');
    }, [filters.user_id]);

    const memberOptions = useMemo<SearchableOption[]>(() => {
        const list: SearchableOption[] = [{ value: '', label: 'All team members' }];

        availableMembers.forEach((member) => {
            list.push({
                value: String(member.user_id),
                label: member.is_deactivated ? `${member.name} (Former member)` : member.name,
                sublabel: member.is_deactivated ? 'Former member' : undefined,
            });
        });

        return list;
    }, [availableMembers]);

    function navigate(params: { from: string; to: string; user_id?: string }) {
        const query: Record<string, string> = {
            from: params.from,
            to: params.to,
        };
        if (params.user_id) {
            query.user_id = params.user_id;
        }
        router.get('/crm/reports', query, { preserveState: true, preserveScroll: true });
    }

    function apply(event?: FormEvent) {
        event?.preventDefault();
        navigate({ from, to, user_id: userId });
    }

    function applyPreset(daysAgo: number | 'this_month' | 'this_year') {
        const today = new Date();
        const toStr = today.toISOString().split('T')[0];
        let start: Date;

        if (daysAgo === 'this_month') {
            start = new Date(today.getFullYear(), today.getMonth(), 1);
        } else if (daysAgo === 'this_year') {
            start = new Date(today.getFullYear(), 0, 1);
        } else {
            start = new Date();
            start.setDate(today.getDate() - daysAgo);
        }

        const fromStr = start.toISOString().split('T')[0];
        setFrom(fromStr);
        setTo(toStr);
        navigate({ from: fromStr, to: toStr, user_id: userId });
    }

    function clearFilters() {
        setActiveTab('all');
        setUserId('');
        router.get(
            '/crm/reports',
            {},
            {
                preserveState: true,
                preserveScroll: true,
                onSuccess: (page) => {
                    const next = (page.props as unknown as Props).filters;
                    setFrom(next.from);
                    setTo(next.to);
                    setUserId('');
                },
            },
        );
    }

    function onMemberChange(newUserId: string) {
        setUserId(newUserId);
        navigate({ from, to, user_id: newUserId });
    }

    const overdue = activities.by_user.reduce((a, r) => a + r.overdue, 0);
    const upcoming = activities.by_user.reduce((a, r) => a + r.upcoming, 0);
    const totalOpenTickets = sum(tickets.open_by_assignee);
    const wonCount = sum(pipeline.won);
    const wonAmount = pipeline.won.reduce((a, r) => a + r.amount, 0);
    const openAmount = pipeline.open.reduce((a, r) => a + r.amount, 0);
    const openDeals = sum(pipeline.open);
    const camp = campaign_analytics.summary;
    const showing = (...tabs: string[]) => activeTab === 'all' || tabs.includes(activeTab);

    const selectedMember = useMemo(
        () => availableMembers.find((m) => String(m.user_id) === userId) ?? employee_performance.find((m) => String(m.user_id) === userId),
        [availableMembers, employee_performance, userId],
    );

    const leadTotal = leads.total;
    const leadsQualified = selectedMember?.leads_qualified ?? 0;
    const oppsWon = selectedMember?.opportunities_won ?? wonCount;
    const lostCount = sum(pipeline.lost);
    const closedDeals = wonCount + lostCount;

    const leadToQualifiedRate = leadTotal > 0 ? `${((leadsQualified / leadTotal) * 100).toFixed(1)}%` : '—';
    const qualifiedToWonRate = leadsQualified > 0 ? `${((oppsWon / leadsQualified) * 100).toFixed(1)}%` : '—';
    const overallWinRate = closedDeals > 0 ? `${((wonCount / closedDeals) * 100).toFixed(1)}%` : '—';

    const hasNoDataForMember = Boolean(
        userId &&
            leadTotal === 0 &&
            openDeals === 0 &&
            wonCount === 0 &&
            lostCount === 0 &&
            overdue === 0 &&
            upcoming === 0 &&
            totalOpenTickets === 0 &&
            (selectedMember?.activities_performed ?? 0) === 0 &&
            (selectedMember?.assigned_cohort ?? 0) === 0,
    );

    const topCloser = useMemo(() => [...employee_performance].sort((a, b) => b.won_revenue - a.won_revenue)[0], [employee_performance]);
    const topQualifier = useMemo(() => [...employee_performance].sort((a, b) => b.leads_qualified - a.leads_qualified)[0], [employee_performance]);
    const speedChampion = useMemo(
        () =>
            employee_performance
                .filter((e) => (e.avg_first_response_minutes ?? 0) > 0)
                .sort((a, b) => (a.avg_first_response_minutes ?? 9999) - (b.avg_first_response_minutes ?? 9999))[0],
        [employee_performance],
    );

    const presets: { text: string; value: number | 'this_month' | 'this_year' }[] = [
        { text: 'Last 7 days', value: 6 },
        { text: 'Last 30 days', value: 29 },
        { text: 'This month', value: 'this_month' },
        { text: 'Last 90 days', value: 89 },
        { text: 'This year', value: 'this_year' },
    ];

    const tabs = [
        { id: 'all', label: 'Overview', icon: BarChart3 },
        { id: 'pipeline', label: 'Pipeline', icon: Target },
        { id: 'leads', label: 'Leads', icon: LineChart },
        { id: 'team', label: 'Team', icon: Users },
        { id: 'campaigns', label: 'Campaigns', icon: Megaphone },
        { id: 'support', label: 'Support', icon: LifeBuoy },
    ] as const;

    return (
        <>
            <Head title="CRM reports" />
            <PageHeader
                variant="hero"
                title="CRM reports"
                description="Pipeline, lead growth, campaign return and team performance for the selected dates."
            />

            {/* Filters */}
            <div className="mb-6 space-y-3 rounded-2xl border border-border bg-card p-4 shadow-xs lg:p-5">
                <div className="flex flex-wrap items-center justify-between gap-3">
                    <div className="flex flex-wrap items-center gap-1.5">
                        <Calendar className="mr-1 size-4 text-primary" />
                        {presets.map((p) => (
                            <Button
                                key={p.text}
                                variant="outline"
                                size="sm"
                                className="h-8 text-xs font-medium"
                                onClick={() => applyPreset(p.value)}
                            >
                                {p.text}
                            </Button>
                        ))}
                    </div>
                    <form
                        onSubmit={apply}
                        className="flex flex-wrap items-center gap-2"
                    >
                        <div className="w-56 min-w-[190px]">
                            <SearchableSelect
                                options={memberOptions}
                                value={userId}
                                onChange={onMemberChange}
                                placeholder="All team members"
                                searchPlaceholder="Search team member…"
                                className="text-xs"
                            />
                        </div>
                        <Input
                            id="from"
                            type="date"
                            aria-label="Start date"
                            value={from}
                            onChange={(e) => setFrom(e.target.value)}
                            className="h-8.5 w-36 text-xs font-medium"
                        />
                        <span className="text-xs text-muted-foreground">
                            to
                        </span>
                        <Input
                            id="to"
                            type="date"
                            aria-label="End date"
                            value={to}
                            onChange={(e) => setTo(e.target.value)}
                            className="h-8.5 w-36 text-xs font-medium"
                        />
                        <Button
                            type="button"
                            variant="ghost"
                            size="sm"
                            className="h-8.5 gap-1 px-3 text-xs font-medium text-muted-foreground"
                            onClick={clearFilters}
                        >
                            <X className="size-3.5" />
                            Clear
                        </Button>
                        <Button
                            type="submit"
                            size="sm"
                            className="h-8.5 px-4 text-xs font-semibold"
                        >
                            Apply
                        </Button>
                    </form>
                </div>

                <div className="flex flex-wrap items-center gap-1.5 border-t border-border/70 pt-3">
                    {tabs.map((tab) => {
                        const Icon = tab.icon;
                        const active = activeTab === tab.id;

                        return (
                            <button
                                key={tab.id}
                                type="button"
                                onClick={() => setActiveTab(tab.id)}
                                className={`inline-flex items-center gap-1.5 rounded-lg px-3.5 py-1.5 text-sm font-semibold transition-colors ${
                                    active
                                        ? `${gradChip} shadow-sm`
                                        : "bg-muted/50 text-muted-foreground hover:bg-primary/10 hover:text-primary"
                                }`}
                            >
                                <Icon className="size-4" />
                                {tab.label}
                            </button>
                        );
                    })}
                </div>
            </div>

            <div className="space-y-6">
                {userId && (
                    <div className="relative overflow-hidden rounded-2xl border border-primary/25 bg-card p-4 shadow-xs lg:p-5">
                        <span className={`absolute inset-x-0 top-0 h-1 ${gradBar}`} aria-hidden="true" />
                        <div className="flex flex-wrap items-center justify-between gap-3 border-b border-border/70 pb-3">
                            <div className="flex items-center gap-3">
                                <div className={`flex size-9 items-center justify-center rounded-xl shadow-xs ${gradChip}`}>
                                    <Award className="size-4.5" />
                                </div>
                                <div>
                                    <div className="flex items-center gap-2">
                                        <h2 className="text-sm font-bold text-foreground">
                                            {selectedMember?.name ?? `Team member #${userId}`}
                                        </h2>
                                        {selectedMember?.is_deactivated && (
                                            <Badge variant="outline" className="border-amber-500/30 bg-amber-500/10 text-amber-700 text-[10px] font-semibold dark:text-amber-400">
                                                Former member
                                            </Badge>
                                        )}
                                    </div>
                                    <p className="text-xs text-muted-foreground">
                                        Member conversion rates & deal outcomes for the selected date window.
                                    </p>
                                </div>
                            </div>
                            <Button
                                type="button"
                                variant="ghost"
                                size="sm"
                                className="h-8 gap-1 px-2.5 text-xs font-medium text-muted-foreground hover:text-foreground"
                                onClick={() => onMemberChange('')}
                            >
                                <X className="size-3.5" />
                                Show all members
                            </Button>
                        </div>

                        <div className="mt-3.5 grid grid-cols-1 gap-3 sm:grid-cols-3">
                            <MiniStat
                                title="Lead → Qualified"
                                value={leadToQualifiedRate}
                                tone={leadTotal > 0 && (leadsQualified / leadTotal) >= 0.2 ? 'up' : undefined}
                            />
                            <MiniStat
                                title="Qualified → Won"
                                value={qualifiedToWonRate}
                                tone={leadsQualified > 0 && (oppsWon / leadsQualified) >= 0.25 ? 'up' : undefined}
                            />
                            <MiniStat
                                title="Overall Win Rate"
                                value={overallWinRate}
                                tone={closedDeals > 0 && (wonCount / closedDeals) >= 0.3 ? 'up' : undefined}
                            />
                        </div>
                    </div>
                )}

                {hasNoDataForMember && (
                    <div className="flex flex-col items-center justify-center rounded-2xl border border-dashed border-border bg-card p-8 text-center shadow-xs">
                        <div className="mb-2.5 flex size-11 items-center justify-center rounded-full bg-muted/70 text-muted-foreground">
                            <Users className="size-5 text-primary/50" />
                        </div>
                        <p className="text-sm font-semibold text-foreground">No data for this member</p>
                        <p className="mt-1 max-w-sm text-xs text-muted-foreground">
                            {selectedMember?.name ?? 'This team member'} has no recorded leads, opportunities, activities, or tickets in the selected date range.
                        </p>
                    </div>
                )}
                <HeroBand
                    wonAmount={wonAmount}
                    wonCount={wonCount}
                    openAmount={openAmount}
                    openDeals={openDeals}
                    winRate={pipeline.win_rate}
                    roi={camp?.overall_roi}
                />

                <div className="grid gap-4 sm:grid-cols-2 lg:grid-cols-4">
                    <MetricCard
                        title="Leads generated"
                        value={leads.total}
                        icon={Users}
                        progress={{
                            value: leads.converted,
                            max: leads.total || 1,
                            label: `${leads.converted} converted (${leads.conversion_rate}%)`,
                        }}
                    />
                    <MetricCard
                        title="Won revenue"
                        value={money(wonAmount)}
                        icon={Award}
                        tone="up"
                        hint={`${wonCount} won opportunities`}
                    />
                    <MetricCard
                        title="Campaign spend"
                        value={camp ? money(camp.total_spend) : "—"}
                        icon={Megaphone}
                        tone={camp && camp.total_spend > 0 ? "down" : undefined}
                        hint={
                            camp
                                ? `${money(camp.total_revenue)} revenue attributed`
                                : "No campaign spend"
                        }
                    />
                    <MetricCard
                        title="Overdue follow-ups"
                        value={overdue}
                        icon={Clock}
                        hint={
                            overdue > 0
                                ? `${upcoming} more upcoming`
                                : "Every follow-up is on time"
                        }
                    />
                </div>

                {showing("pipeline") && (
                    <div className="grid gap-6 lg:grid-cols-3">
                        <div className="lg:col-span-2">
                            <Section
                                title="Open pipeline by stage"
                                subtitle="Where open deals sit right now"
                                icon={Target}
                                badge={`${pipeline.open.length} stages`}
                            >
                                <PipelineFunnelSection stages={pipeline.open} />
                            </Section>
                        </div>
                        <Section
                            title="Won and lost"
                            subtitle="Deals decided in this range"
                            icon={Percent}
                            badge={`${pipeline.win_rate}% win rate`}
                        >
                            <WinLossMeter
                                won={pipeline.won}
                                lost={pipeline.lost}
                                winRate={pipeline.win_rate}
                            />
                        </Section>

                        <div className="lg:col-span-3">
                            <Section
                                title="Sales-cycle duration cohorts"
                                subtitle="Time from initial lead creation through closed Won/Lost outcome"
                                icon={Calendar}
                                badge={sales_cycle_cohorts ? `${sales_cycle_cohorts.total_closed} closed deals` : undefined}
                            >
                                <SalesCycleCohortsSection cohorts={sales_cycle_cohorts} />
                            </Section>
                        </div>
                    </div>
                )}

                {showing("leads") && (
                    <div className="grid gap-6 lg:grid-cols-3">
                        <div className="lg:col-span-2">
                            <Section
                                title="New customers per month"
                                subtitle="Accounts created over time"
                                icon={LineChart}
                                badge={`${customers.by_month.reduce((a, c) => a + c.total, 0)} accounts`}
                            >
                                <CustomerGrowthChart
                                    data={customers.by_month}
                                />
                            </Section>
                        </div>

                        <Section
                            title="Leads by status"
                            subtitle="Where leads are in their lifecycle"
                            icon={PieChart}
                            badge={`${leads.total} leads`}
                        >
                            <StatusDonut
                                items={leads.by_status.map((r) => ({
                                    key: r.status,
                                    label: label(r.status),
                                    value: r.total,
                                }))}
                            />
                        </Section>

                        <div className="lg:col-span-3">
                            <Section
                                title="Lead sources"
                                subtitle="Which channels bring in the most leads"
                                icon={Layers}
                                badge={
                                    leads.by_source.length > 8
                                        ? `Top 8 of ${leads.by_source.length}`
                                        : undefined
                                }
                            >
                                <RankedBars
                                    items={leads.by_source
                                        .slice(0, 8)
                                        .map((r) => ({
                                            key: r.source,
                                            label: r.source,
                                            value: r.total,
                                        }))}
                                />
                            </Section>
                        </div>

                        <div className="lg:col-span-3">
                            <Section
                                title="Lead response time cohorts (RPT-01)"
                                subtitle="Distribution across first-response SLA windows (<1h, 1–4h, 4–24h, >24h)"
                                icon={Clock}
                                badge={response_time_cohorts ? `${response_time_cohorts.response_rate}% responded` : undefined}
                            >
                                <LeadResponseCohortsSection cohorts={response_time_cohorts} />
                            </Section>
                        </div>
                    </div>
                )}

                {showing("campaigns") && (
                    <Section
                        title="Campaign return"
                        subtitle="Spend, cost per lead and revenue won from each campaign"
                        icon={Megaphone}
                        badge={
                            camp && camp.total_spend > 0
                                ? `Spend ${money(camp.total_spend)}`
                                : undefined
                        }
                    >
                        {camp && (
                            <div className="mb-5 grid grid-cols-2 gap-3 sm:grid-cols-3 lg:grid-cols-6">
                                <MiniStat
                                    title="Spend"
                                    value={money(camp.total_spend)}
                                    tone={
                                        camp.total_spend > 0
                                            ? "down"
                                            : undefined
                                    }
                                />
                                <MiniStat
                                    title="Leads"
                                    value={camp.total_leads}
                                />
                                <MiniStat
                                    title="Cost per lead"
                                    value={money(camp.overall_cpl)}
                                />
                                <MiniStat
                                    title="Cost per qualified lead"
                                    value={money(camp.overall_cpql)}
                                />
                                <MiniStat
                                    title="Revenue won"
                                    value={money(camp.total_revenue)}
                                    tone="up"
                                />
                                <MiniStat
                                    title="Net ROI"
                                    value={
                                        camp.overall_roi !== null
                                            ? roiText(camp.overall_roi)
                                            : "—"
                                    }
                                    tone={
                                        camp.overall_roi === null
                                            ? undefined
                                            : camp.overall_roi >= 0
                                              ? "up"
                                              : "down"
                                    }
                                />
                            </div>
                        )}
                        <TableShell>
                            <thead className="bg-linear-to-r from-[#0057C6]/10 to-transparent text-xs text-primary">
                                <tr>
                                    <th className={`${th} pl-4`}>Campaign</th>
                                    <th className={th}>Channel</th>
                                    {[
                                        "Spend",
                                        "Leads",
                                        "CPL",
                                        "CPQL",
                                        "Won deals",
                                        "Revenue",
                                    ].map((h) => (
                                        <th
                                            key={h}
                                            className={`${th} text-right`}
                                        >
                                            {h}
                                        </th>
                                    ))}
                                    <th className={`${th} pr-4 text-right`}>
                                        ROI
                                    </th>
                                </tr>
                            </thead>
                            <tbody className="divide-y divide-border/50 text-xs">
                                {campaign_analytics.campaigns.map((c) => (
                                    <tr
                                        key={c.id}
                                        className="transition-colors hover:bg-primary/5"
                                    >
                                        <td className={`${td} pl-4`}>
                                            <div className="font-bold text-foreground">
                                                {c.name}
                                            </div>
                                            <div className="text-[11px] text-muted-foreground">
                                                {c.number}
                                            </div>
                                        </td>
                                        <td className={td}>
                                            <Badge
                                                variant="outline"
                                                className="border-primary/25 text-[11px] font-medium capitalize text-primary"
                                            >
                                                {c.channel || c.type}
                                            </Badge>
                                        </td>
                                        <td
                                            className={`${td} text-right font-medium ${c.spend > 0 ? moneyDown : ""}`}
                                        >
                                            {money(c.spend, c.currency)}
                                        </td>
                                        <td
                                            className={`${td} text-right font-semibold`}
                                        >
                                            {c.total_leads}
                                        </td>
                                        <td className={`${td} text-right`}>
                                            {money(c.cpl, c.currency)}
                                        </td>
                                        <td className={`${td} text-right`}>
                                            {money(c.cpql, c.currency)}
                                        </td>
                                        <td
                                            className={`${td} text-right font-bold`}
                                        >
                                            {c.won_opportunities}
                                        </td>
                                        <td
                                            className={`${td} text-right font-bold ${moneyUp}`}
                                        >
                                            {money(
                                                c.attributed_revenue,
                                                c.currency,
                                            )}
                                        </td>
                                        <td
                                            className={`${td} pr-4 text-right font-extrabold`}
                                        >
                                            {c.roi !== null ? (
                                                <span
                                                    className={`inline-block rounded-md px-2 py-0.5 ${
                                                        c.roi >= 0
                                                            ? "bg-emerald-500/10 text-emerald-700 dark:text-emerald-400"
                                                            : "bg-rose-500/10 text-rose-700 dark:text-rose-400"
                                                    }`}
                                                >
                                                    {roiText(c.roi)}
                                                </span>
                                            ) : (
                                                "—"
                                            )}
                                        </td>
                                    </tr>
                                ))}
                                {campaign_analytics.campaigns.length === 0 && (
                                    <tr>
                                        <td
                                            colSpan={9}
                                            className="py-8 text-center text-sm text-muted-foreground"
                                        >
                                            No campaigns ran in this date range.
                                        </td>
                                    </tr>
                                )}
                            </tbody>
                        </TableShell>
                    </Section>
                )}

                {showing("team") && (
                    <div className="space-y-6">
                        {employee_performance.length > 0 && (
                            <div className="grid gap-4 sm:grid-cols-3">
                                {topCloser && topCloser.won_revenue > 0 && (
                                    <Spotlight
                                        icon={Award}
                                        title="Top closer"
                                        name={topCloser.name}
                                    >
                                        {topCloser.opportunities_won} deals
                                        worth{" "}
                                        <b className={moneyUp}>
                                            {money(topCloser.won_revenue)}
                                        </b>
                                    </Spotlight>
                                )}
                                {topQualifier &&
                                    topQualifier.leads_qualified > 0 && (
                                        <Spotlight
                                            icon={Sparkles}
                                            title="Most leads qualified"
                                            name={topQualifier.name}
                                        >
                                            {topQualifier.leads_qualified}{" "}
                                            qualified prospects
                                        </Spotlight>
                                    )}
                                {speedChampion && (
                                    <Spotlight
                                        icon={Clock}
                                        title="Fastest first response"
                                        name={speedChampion.name}
                                    >
                                        Average of{" "}
                                        {
                                            speedChampion.avg_first_response_minutes
                                        }{" "}
                                        minutes
                                    </Spotlight>
                                )}
                            </div>
                        )}

                        <Section
                            title="Team performance"
                            subtitle="Assigned leads, activity and speed, and sales results per agent"
                            icon={Users}
                            badge={`${employee_performance.length} agents`}
                        >
                            <TableShell>
                                <thead className="text-xs">
                                    <tr className="border-b border-border/70">
                                        <th className={`${th} pl-4`} />
                                        <th
                                            colSpan={2}
                                            className={`${th} bg-primary/5 text-center text-primary`}
                                        >
                                            Assigned
                                        </th>
                                        <th
                                            colSpan={3}
                                            className={`${th} bg-primary/10 text-center text-primary`}
                                        >
                                            Activity and speed
                                        </th>
                                        <th
                                            colSpan={3}
                                            className={`${th} bg-primary/15 pr-4 text-center text-primary`}
                                        >
                                            Results
                                        </th>
                                    </tr>
                                    <tr className="border-b border-border/60 text-muted-foreground">
                                        <th className={`${th} pl-4`}>Agent</th>
                                        {[
                                            "Leads",
                                            "Workload",
                                            "Tasks done",
                                            "Overdue",
                                            "Avg response",
                                            "Qualified",
                                            "Deals won",
                                            "Revenue",
                                        ].map((h, i) => (
                                            <th
                                                key={h}
                                                className={`${th} text-right ${i === 7 ? "pr-4" : ""}`}
                                            >
                                                {h}
                                            </th>
                                        ))}
                                    </tr>
                                </thead>
                                <tbody className="divide-y divide-border/50 text-xs">
                                    {employee_performance.map((e) => (
                                        <tr
                                            key={e.user_id}
                                            className="transition-colors hover:bg-primary/5"
                                        >
                                            <td
                                                className={`${td} pl-4 font-bold text-foreground`}
                                            >
                                                {e.name}
                                            </td>
                                            <td
                                                className={`${td} text-right font-semibold`}
                                            >
                                                {e.assigned_cohort}
                                            </td>
                                            <td
                                                className={`${td} text-right text-muted-foreground`}
                                            >
                                                {e.active_workload}
                                            </td>
                                            <td className={`${td} text-right`}>
                                                {e.activities_performed}
                                            </td>
                                            <td className={`${td} text-right`}>
                                                {e.overdue_follow_ups > 0 ? (
                                                    <span className="rounded-md bg-primary/15 px-2 py-0.5 font-bold text-primary">
                                                        {e.overdue_follow_ups}
                                                    </span>
                                                ) : (
                                                    <span className="text-muted-foreground">
                                                        0
                                                    </span>
                                                )}
                                            </td>
                                            <td className={`${td} text-right`}>
                                                {e.avg_first_response_minutes !==
                                                null ? (
                                                    <span
                                                        className={`inline-block rounded px-1.5 py-0.5 font-semibold ${
                                                            e.avg_first_response_minutes <=
                                                            30
                                                                ? `${gradChip}`
                                                                : e.avg_first_response_minutes <=
                                                                    120
                                                                  ? "bg-primary/10 text-primary"
                                                                  : "bg-muted text-muted-foreground"
                                                        }`}
                                                    >
                                                        {
                                                            e.avg_first_response_minutes
                                                        }
                                                        m
                                                    </span>
                                                ) : (
                                                    <span className="text-muted-foreground">
                                                        —
                                                    </span>
                                                )}
                                            </td>
                                            <td
                                                className={`${td} text-right font-bold`}
                                            >
                                                {e.leads_qualified}
                                            </td>
                                            <td
                                                className={`${td} text-right font-bold`}
                                            >
                                                {e.opportunities_won}
                                            </td>
                                            <td
                                                className={`${td} pr-4 text-right font-extrabold ${e.won_revenue > 0 ? moneyUp : "text-muted-foreground"}`}
                                            >
                                                {e.won_revenue > 0
                                                    ? money(e.won_revenue)
                                                    : "—"}
                                            </td>
                                        </tr>
                                    ))}
                                    {employee_performance.length === 0 && (
                                        <tr>
                                            <td
                                                colSpan={9}
                                                className="py-8 text-center text-sm text-muted-foreground"
                                            >
                                                No sales activity or assignments
                                                in this period.
                                            </td>
                                        </tr>
                                    )}
                                </tbody>
                            </TableShell>
                        </Section>

                        <div className="grid gap-6 lg:grid-cols-2">
                            <Section
                                title="Calls and meetings"
                                subtitle="How many were completed"
                                icon={Phone}
                            >
                                <div className="space-y-3">
                                    {activities.calls_meetings.map((item) => {
                                        const rate =
                                            item.total > 0
                                                ? Math.round(
                                                      (item.completed /
                                                          item.total) *
                                                          100,
                                                  )
                                                : 0;

                                        return (
                                            <div
                                                key={item.type}
                                                className="space-y-2 rounded-xl border border-border/70 p-4"
                                            >
                                                <div className="flex items-center justify-between text-sm">
                                                    <span className="font-bold text-foreground">
                                                        {label(item.type)}s
                                                        <span className="ml-2 text-xs font-normal text-muted-foreground">
                                                            {item.completed} of{" "}
                                                            {item.total} done
                                                        </span>
                                                    </span>
                                                    <b className="text-primary">
                                                        {rate}%
                                                    </b>
                                                </div>
                                                <div className="h-2.5 w-full overflow-hidden rounded-full bg-muted/70">
                                                    <div
                                                        className={`h-full rounded-full transition-all duration-500 ${gradBar}`}
                                                        style={{
                                                            width: `${rate}%`,
                                                        }}
                                                    />
                                                </div>
                                            </div>
                                        );
                                    })}
                                    {activities.calls_meetings.length === 0 && (
                                        <p className="py-4 text-center text-xs text-muted-foreground">
                                            No calls or meetings recorded.
                                        </p>
                                    )}
                                </div>
                            </Section>

                            <Section
                                title="Follow-up reliability"
                                subtitle="Overdue and upcoming tasks per agent"
                                icon={AlertCircle}
                            >
                                <div className="space-y-3">
                                    {activities.by_user.map((row) => {
                                        const total =
                                            row.overdue + row.upcoming;
                                        const overduePct =
                                            total > 0
                                                ? Math.round(
                                                      (row.overdue / total) *
                                                          100,
                                                  )
                                                : 0;

                                        return (
                                            <div
                                                key={row.user}
                                                className="space-y-1.5 rounded-xl border border-border/70 p-3 text-xs"
                                            >
                                                <div className="flex items-center justify-between">
                                                    <span className="font-bold text-foreground">
                                                        {row.user}
                                                    </span>
                                                    <span className="text-muted-foreground">
                                                        {row.overdue > 0 && (
                                                            <b className="mr-2 text-primary">
                                                                {row.overdue}{" "}
                                                                overdue
                                                            </b>
                                                        )}
                                                        {row.upcoming} upcoming
                                                    </span>
                                                </div>
                                                <div className="flex h-2 w-full overflow-hidden rounded-full bg-muted/70">
                                                    {row.overdue > 0 && (
                                                        <div
                                                            className="h-full"
                                                            style={{
                                                                width: `${overduePct}%`,
                                                                background:
                                                                    BLUE_DEEP,
                                                            }}
                                                        />
                                                    )}
                                                    {row.upcoming > 0 && (
                                                        <div
                                                            className="h-full"
                                                            style={{
                                                                width: `${100 - overduePct}%`,
                                                                background:
                                                                    BLUE_LIGHT,
                                                            }}
                                                        />
                                                    )}
                                                </div>
                                            </div>
                                        );
                                    })}
                                    {activities.by_user.length === 0 && (
                                        <p className="py-4 text-center text-xs text-muted-foreground">
                                            No follow-ups recorded for any user.
                                        </p>
                                    )}
                                </div>
                            </Section>
                        </div>
                    </div>
                )}

                {showing("support") && (
                    <div className="grid gap-6 lg:grid-cols-3">
                        <Section
                            title="Tickets by priority"
                            subtitle="How urgent requests are"
                            icon={LifeBuoy}
                        >
                            <RankedBars
                                items={tickets.by_priority.map((p) => ({
                                    key: p.priority,
                                    label: label(p.priority),
                                    value: p.total,
                                }))}
                            />
                        </Section>
                        <Section
                            title="Tickets by status"
                            subtitle="Where tickets are in the process"
                            icon={CheckCircle2}
                        >
                            <RankedBars
                                items={tickets.by_status.map((s) => ({
                                    key: s.status,
                                    label: label(s.status),
                                    value: s.total,
                                }))}
                            />
                        </Section>
                        <Section
                            title="Open tickets by assignee"
                            subtitle="Support workload per person"
                            icon={Users}
                            badge={`${totalOpenTickets} open`}
                        >
                            <RankedBars
                                items={tickets.open_by_assignee.map((a) => ({
                                    key: a.user,
                                    label: a.user,
                                    value: a.total,
                                }))}
                            />
                        </Section>
                    </div>
                )}
            </div>
        </>
    );
}

ReportsIndex.layout = (page: ReactNode) => <AppLayout>{page}</AppLayout>;
