import { Head, Link, router } from '@inertiajs/react';
import {
    Activity,
    AlertCircle,
    AlignLeft,
    ArrowDownRight,
    ArrowLeft,
    ArrowUpRight,
    Award,
    BarChart3,
    Calendar,
    CheckCircle2,
    ChevronDown,
    ChevronUp,
    Clock,
    Download,
    FileSpreadsheet,
    FileText,
    Filter,
    FolderKanban,
    Headphones,
    Info,
    Layers,
    Minus,
    Percent,
    PieChart,
    Printer,
    RefreshCw,
    Sparkles,
    Target,
    Ticket,
    TrendingUp,
    Users,
    type LucideIcon,
} from 'lucide-react';
import { useEffect, useRef, useState, type ReactNode } from 'react';
import { cn } from '@/lib/utils';
import PageHeader from '@/components/common/page-header';
import YajraTable, { type YajraColumn, type YajraTableHandle } from '@/components/common/yajra-table';
import { Badge } from '@/components/shadcn/badge';
import {
    DropdownMenu,
    DropdownMenuContent,
    DropdownMenuItem,
    DropdownMenuLabel,
    DropdownMenuSeparator,
    DropdownMenuTrigger,
} from '@/components/shadcn/dropdown-menu';
import { MultiModeReportChart, type GraphMode, type ReportPoint } from '@/components/report-chart';
import AppLayout from '@/layouts/app-layout';

type Option = { value: number | string; label: string };
type Filters = Record<string, any>;

type Comparison = {
    previous: string | number;
    difference: string;
    percentChange: string | null;
    direction: 'up' | 'down' | 'flat';
    tone: 'good' | 'bad' | 'neutral';
};

type Card = {
    label: string;
    value: string | number;
    hint: string | null;
    tone: 'neutral' | 'good' | 'warn' | 'bad';
    group?: string;
    comparison?: Comparison;
};

type Section = {
    title: string;
    description: string | null;
    columns: { key: string; label: string; align?: 'left' | 'right' }[];
    truncated: boolean;
    empty: string;
    rowCount: number;
};

type Chart = {
    title: string;
    kind: 'column' | 'donut' | 'bar' | 'grouped' | 'series';
    valueLabel: string | null;
    points: ReportPoint[];
    groups?: { key: string; label: string; planned?: number; delivered?: number; values?: Record<string, number> }[];
    series?: [string, string] | { key: string; label: string; color?: string | null }[];
};

type Props = {
    report: { key: string; title: string; description: string; group: string; filters: string[] };
    filters: Filters;
    presets: { value: string; label: string }[];
    options: Record<string, Option[] | undefined>;
    periodLabel: string | null;
    generatedAt: string;
    result: { cards: Card[]; charts: Chart[]; sections: Section[]; notes: string[] };
    can: { export: boolean };
};

const gradBar = 'bg-linear-to-r from-[#0057C6] to-[#4DA3FF]';
const gradChip = 'bg-linear-to-br from-[#0057C6] to-[#4DA3FF] text-white';
const gradSoft = 'bg-linear-to-br from-[#0057C6]/15 to-[#4DA3FF]/10 text-primary';
const field = 'h-9 rounded-xl border border-border bg-background px-3 text-xs font-medium text-foreground shadow-2xs outline-none transition focus:border-primary focus:ring-1 focus:ring-primary';

const toneAccents: Record<Card['tone'], string> = {
    neutral: gradBar,
    good: 'bg-linear-to-r from-emerald-500 to-teal-400',
    warn: 'bg-linear-to-r from-amber-500 to-orange-400',
    bad: 'bg-linear-to-r from-rose-500 to-red-400',
};

const toneChips: Record<Card['tone'], string> = {
    neutral: 'bg-blue-500/10 text-blue-600 dark:text-blue-400',
    good: 'bg-emerald-500/10 text-emerald-600 dark:text-emerald-400',
    warn: 'bg-amber-500/10 text-amber-600 dark:text-amber-400',
    bad: 'bg-rose-500/10 text-rose-600 dark:text-rose-400',
};

const comparisonTones: Record<Comparison['tone'], string> = {
    good: 'text-emerald-600 dark:text-emerald-400 bg-emerald-500/10 border-emerald-500/20',
    bad: 'text-rose-600 dark:text-rose-400 bg-rose-500/10 border-rose-500/20',
    neutral: 'text-muted-foreground bg-muted/60 border-border',
};

const comparisonIcons = { up: ArrowUpRight, down: ArrowDownRight, flat: Minus };

const ICON_RULES: [RegExp, LucideIcon][] = [
    [/overdue|late|delay|missed|risk|breach|disqualif|churn|stagnant|lost|block/i, AlertCircle],
    [/won|revenue|amount|budget|spend|cost|etb|usd|roi|value/i, Award],
    [/rate|percent|%|ratio|utiliz|yield/i, Percent],
    [/time|hour|day|speed|response|duration|cycle|turnaround/i, Clock],
    [/complet|deliver|done|resolv|approv|verif|live|success/i, CheckCircle2],
    [/user|lead|school|student|customer|agent|person|employee|rep|account/i, Users],
    [/trend|grow|forecast|pipelin|opportunit/i, TrendingUp],
    [/target|goal|mileston/i, Target],
    [/task|plan|ticket|work|commit|item/i, Layers],
];

function getCardIcon(label: string): LucideIcon {
    return ICON_RULES.find(([re]) => re.test(label))?.[1] ?? Activity;
}

function parsePercent(val: string | number): number | null {
    if (typeof val === 'number') return null;
    const match = String(val).match(/^([0-9]+(?:\.[0-9]+)?)%/);
    return match ? parseFloat(match[1]) : null;
}

function MiniStat({ title, value, hint, tone }: { title: string; value: ReactNode; hint?: string | null; tone?: Card['tone'] }) {
    const toneClass = tone === 'good' ? 'text-emerald-600 dark:text-emerald-400'
        : tone === 'bad' ? 'text-rose-600 dark:text-rose-400'
        : tone === 'warn' ? 'text-amber-600 dark:text-amber-400'
        : 'text-foreground';

    return (
        <div className="rounded-xl border border-border/70 bg-card p-3 shadow-2xs">
            <div className="truncate text-[11px] font-bold uppercase tracking-wider text-muted-foreground" title={title}>{title}</div>
            <div className={`mt-1 text-lg font-black tracking-tight ${toneClass}`}>{value}</div>
            {hint && <div className="mt-0.5 line-clamp-1 text-[10px] text-muted-foreground">{hint}</div>}
        </div>
    );
}

const FILTER_DEFS: { key: string; field: string; label: string; optKey: string }[] = [
    { key: 'unit', field: 'unit_id', label: 'Department', optKey: 'units' },
    { key: 'project', field: 'project_id', label: 'Project', optKey: 'projects' },
    { key: 'project_status', field: 'project_status', label: 'Project Status', optKey: 'project_statuses' },
    { key: 'user', field: 'user_id', label: 'Person / Assignee', optKey: 'users' },
    { key: 'task_status', field: 'task_status', label: 'Task Status', optKey: 'task_statuses' },
    { key: 'ticket_priority', field: 'ticket_priority', label: 'Ticket Priority', optKey: 'ticket_priorities' },
    { key: 'ticket_status', field: 'ticket_status', label: 'Ticket Status', optKey: 'ticket_statuses' },
    { key: 'ticket_category', field: 'ticket_category_id', label: 'Ticket Category', optKey: 'ticket_categories' },
    { key: 'workflow_area', field: 'workflow_area', label: 'Workflow Area', optKey: 'workflow_areas' },
    { key: 'meeting_status', field: 'meeting_status', label: 'Meeting Status', optKey: 'meeting_statuses' },
    { key: 'meeting_type', field: 'meeting_type', label: 'Meeting Type', optKey: 'meeting_types' },
    { key: 'action_item_status', field: 'action_item_status', label: 'Action Item Status', optKey: 'action_item_statuses' },
    { key: 'commitment_status', field: 'commitment_status', label: 'Commitment Status', optKey: 'commitment_statuses' },
    { key: 'carry_over_status', field: 'carry_over_status', label: 'Carry-Over Status', optKey: 'carry_over_statuses' },
    { key: 'delivery_health', field: 'delivery_health', label: 'Delivery Health', optKey: 'delivery_healths' },
    { key: 'milestone_status', field: 'milestone_status', label: 'Milestone Status', optKey: 'milestone_statuses' },
    { key: 'milestone_outcome', field: 'milestone_outcome', label: 'Milestone Outcome', optKey: 'milestone_outcomes' },
    { key: 'pipeline_stage', field: 'pipeline_stage_id', label: 'Pipeline Stage', optKey: 'pipeline_stages' },
    { key: 'deal_status', field: 'deal_status', label: 'Deal Status', optKey: 'deal_statuses' },
    { key: 'lead_source', field: 'lead_source_id', label: 'Lead Source', optKey: 'lead_sources' },
    { key: 'organization', field: 'organization_id', label: 'Organization', optKey: 'organizations' },
    { key: 'school_stage', field: 'school_stage', label: 'Onboarding Stage', optKey: 'school_stages' },
    { key: 'school_status', field: 'school_status', label: 'School Status', optKey: 'school_statuses' },
    { key: 'kyc_status', field: 'kyc_status', label: 'KYC Status', optKey: 'kyc_statuses' },
    { key: 'school_type', field: 'school_type_id', label: 'School Type', optKey: 'school_types' },
    { key: 'checklist_status', field: 'checklist_status', label: 'Checklist Status', optKey: 'checklist_statuses' },
    { key: 'campaign', field: 'campaign_id', label: 'Campaign', optKey: 'campaigns' },
    { key: 'contract_status', field: 'contract_status', label: 'Contract Status', optKey: 'contract_statuses' },
    { key: 'timesheet_status', field: 'timesheet_status', label: 'Timesheet Status', optKey: 'timesheet_statuses' },
    { key: 'document_status', field: 'document_status', label: 'Document Status', optKey: 'document_statuses' },
    { key: 'confidentiality', field: 'confidentiality', label: 'Confidentiality', optKey: 'confidentialities' },
    { key: 'campaign_status', field: 'campaign_status', label: 'Campaign Status', optKey: 'campaign_statuses' },
];

const PRINT_CSS = `
.report-print-only { display: none !important; }
@media print {
    @page { size: A4 landscape; margin: 12mm 10mm; }
    * { -webkit-print-color-adjust: exact !important; print-color-adjust: exact !important; }
    body { background: #fff !important; color: #0f172a !important; font-size: 11px !important; }
    nav, aside, header, footer, .report-no-print, .dt-paging, .dt-search, .dt-length, .dt-info, .dt-layout-row:not(.dt-layout-table) { display: none !important; }
    .report-print-only { display: block !important; }
    section { break-inside: avoid !important; border: 1px solid #cbd5e1 !important; margin-bottom: 20px !important; padding: 14px 18px !important; border-radius: 8px !important; }
    table.dataTable, table { width: 100% !important; border-collapse: collapse !important; font-size: 10px !important; }
    thead { display: table-header-group !important; }
    tr { break-inside: avoid !important; }
    th { background: #f1f5f9 !important; font-weight: 700 !important; border: 1px solid #94a3b8 !important; padding: 6px 8px !important; text-transform: uppercase !important; font-size: 9px !important; }
    td { border: 1px solid #cbd5e1 !important; padding: 5px 8px !important; }
    tbody tr:nth-child(even) { background: #f8fafc !important; }
}
`;

const relatedGroup = {
    groupLabel: "Executive Operations Cadence",
    items: [
        { key: "daily-operations", label: "Daily Operations", icon: Activity, hint: "Daily operational output and immediate activity" },
        { key: "weekly-department", label: "Weekly Department", icon: Layers, hint: "Weekly department deliverables and commitment health" },
        { key: "monthly-management", label: "Monthly Management", icon: BarChart3, hint: "Executive monthly rollup and cross-department KPIs" },
        { key: "planned-vs-actual", label: "Planned vs Actual", icon: Target, hint: "Commitment variance and planning accuracy" },
    ],
};;

export default function MonthlyManagementReport({ report, filters, presets, options, periodLabel, generatedAt, result, can }: Props) {
    const [form, setForm] = useState<Filters>(filters);
    const [showSecondary, setShowSecondary] = useState(false);
    const [globalMode, setGlobalMode] = useState<GraphMode | null>(null);
    const tableHandles = useRef<Record<number, YajraTableHandle>>({});

    useEffect(() => setForm(filters), [filters]);

    const uses = (name: string) => report.filters.includes(name);

    const params = (src: Filters): Record<string, string> => {
        const out: Record<string, string> = {};
        for (const [k, v] of Object.entries(src)) {
            if (v != null && v !== '') {
                if ((k === 'from' || k === 'to') && src.preset !== 'custom' && src.preset) continue;
                out[k] = String(v);
            }
        }
        if (uses('period') && (src.preset === 'custom' || (!src.preset && (src.from || src.to)))) {
            out.preset = 'custom';
        }
        return out;
    };

    const appliesImmediately = report.key === 'overdue-work';
    const apply = (next: Filters) => router.get(`/reports/${report.key}`, params(next), { preserveScroll: true });

    const selectPreset = (presetKey: string) => {
        const next = { ...form, preset: presetKey };
        setForm(next);
        if (presetKey !== 'custom') apply(next);
    };

    const selectTargetDatePreset = (daysOffset: number) => {
        const d = new Date();
        d.setDate(d.getDate() + daysOffset);
        const next = { ...form, date: d.toISOString().split('T')[0] };
        setForm(next);
        apply(next);
    };

    const update = (patch: Partial<Filters>) => {
        const next = { ...form, ...patch };
        setForm(next);
        if (appliesImmediately) apply(next);
    };

    const handleExport = (format: 'csv' | 'xlsx') => {
        const p = new URLSearchParams(params(filters));
        p.set('format', format);
        window.location.href = `/reports/${report.key}/export?${p.toString()}`;
    };

    const handleSectionExport = (sectionIdx: number, format: 'csv' | 'xlsx') => {
        const p = new URLSearchParams(params(filters));
        p.set('section', String(sectionIdx));
        p.set('format', format);
        const searchVal = tableHandles.current[sectionIdx]?.search?.() ||
            (document.querySelector(`#section-${sectionIdx} .dt-search input`) as HTMLInputElement | null)?.value || '';
        if (searchVal.trim()) p.set('search', searchVal.trim());
        window.location.href = `/reports/${report.key}/export?${p.toString()}`;
    };

    const charts = result.charts ?? [];
    const primaryCards = result.cards.slice(0, 5);
    const secondaryCards = result.cards.slice(5);

    const primaryGridCols = primaryCards.length === 1 ? 'grid-cols-1'
        : primaryCards.length === 2 ? 'grid-cols-1 sm:grid-cols-2'
        : primaryCards.length === 3 ? 'grid-cols-1 sm:grid-cols-3'
        : primaryCards.length === 4 ? 'grid-cols-1 sm:grid-cols-2 lg:grid-cols-4'
        : 'grid-cols-1 sm:grid-cols-2 lg:grid-cols-3 xl:grid-cols-5';

    return (
        <>
            <Head title={report.title} />
            <style>{PRINT_CSS}</style>

            {/* Official Executive Print Header */}
            <div className="report-print-only mb-6 border-b-2 border-slate-800 pb-4">
                <div className="flex items-center justify-between">
                    <div>
                        <p className="text-xs font-bold uppercase tracking-widest text-slate-600">AIT Technology · Operation ERP</p>
                        <h1 className="text-2xl font-black text-slate-900">{report.title}</h1>
                        <p className="mt-1 text-xs text-slate-600">{report.description}</p>
                    </div>
                    <div className="text-right text-xs text-slate-600">
                        <p className="font-bold text-slate-900">Official Executive Report</p>
                        <p>{periodLabel ? `${periodLabel} · ` : ''}Generated: {generatedAt}</p>
                    </div>
                </div>
                {primaryCards.length > 0 && (
                    <div className="mt-4 grid grid-cols-5 gap-3 border-t border-slate-300 pt-3">
                        {primaryCards.map((card, i) => (
                            <div key={i} className="rounded-lg border border-slate-300 bg-slate-50/80 p-2.5">
                                <div className="truncate text-[9px] font-bold uppercase tracking-wider text-slate-600">{card.label}</div>
                                <div className="mt-0.5 text-lg font-black text-slate-900">{card.value}</div>
                                {card.hint && <div className="mt-0.5 line-clamp-1 text-[8.5px] text-slate-600">{card.hint}</div>}
                            </div>
                        ))}
                    </div>
                )}
            </div>

            <PageHeader
                title={report.title}
                description={report.description}
                breadcrumbs={[
                    { label: 'Home', href: '/dashboard' },
                    { label: 'Reports', href: '/reports' },
                    { label: report.title },
                ]}
                actions={
                    <div className="report-no-print flex flex-wrap items-center gap-2">
                        <Link
                            href="/reports"
                            className="inline-flex h-10 items-center gap-1.5 rounded-[10px] border border-border bg-card px-3 text-xs font-semibold text-foreground shadow-2xs transition-colors hover:bg-muted"
                        >
                            <ArrowLeft className="size-3.5" />
                            <span>All Reports</span>
                        </Link>
                        <button
                            type="button"
                            onClick={() => window.print()}
                            className="inline-flex h-10 items-center gap-1.5 rounded-[10px] border border-border bg-card px-3 text-xs font-semibold text-foreground shadow-2xs transition-colors hover:bg-muted"
                        >
                            <Printer className="size-3.5" />
                            <span>Print / PDF</span>
                        </button>
                        {can.export && (
                            <DropdownMenu>
                                <DropdownMenuTrigger asChild>
                                    <button
                                        type="button"
                                        className="inline-flex h-10 items-center gap-1.5 rounded-[10px] border border-border bg-card px-3 text-xs font-semibold text-foreground shadow-2xs transition-colors hover:bg-muted"
                                    >
                                        <Download className="size-3.5" />
                                        <span>Export</span>
                                    </button>
                                </DropdownMenuTrigger>
                                <DropdownMenuContent align="end" className="w-56">
                                    <DropdownMenuLabel className="text-xs font-semibold text-muted-foreground">
                                        Export Report
                                    </DropdownMenuLabel>
                                    <DropdownMenuItem onSelect={() => handleExport('csv')}>
                                        <span>Export as CSV (.csv)</span>
                                    </DropdownMenuItem>
                                    <DropdownMenuItem onSelect={() => handleExport('xlsx')}>
                                        <span>Export as Excel (.xlsx)</span>
                                    </DropdownMenuItem>
                                    <DropdownMenuSeparator />
                                    <DropdownMenuItem onSelect={() => window.print()}>
                                        <span>Print / Save as PDF</span>
                                    </DropdownMenuItem>
                                </DropdownMenuContent>
                            </DropdownMenu>
                        )}
                    </div>
                }
            />

{typeof relatedGroup !== 'undefined' && relatedGroup && (
                <div className="report-no-print -mt-2 mb-5 flex flex-wrap items-center justify-between gap-3 rounded-2xl border border-blue-100 bg-linear-to-r from-blue-50/70 via-indigo-50/40 to-slate-50 p-2.5 shadow-2xs">
                    <div className="flex flex-wrap items-center gap-2">
                        <span className="px-2 text-xs font-semibold text-slate-500">{relatedGroup.groupLabel}:</span>
                        <div className="inline-flex flex-wrap rounded-xl bg-white p-1 shadow-2xs ring-1 ring-slate-200">
                            {relatedGroup.items.map((item) => {
                                const ItemIcon = item.icon;
                                const isActive = item.key === report.key;
                                return (
                                    <Link
                                        key={item.key}
                                        href={`/reports/${item.key}`}
                                        className={cn(
                                            'inline-flex items-center gap-1.5 rounded-lg px-3 py-1.5 text-xs font-semibold transition',
                                            isActive
                                                ? 'bg-[#0057C6] text-white shadow-xs'
                                                : 'text-slate-600 hover:text-slate-900 hover:bg-slate-50'
                                        )}
                                        title={item.hint}
                                    >
                                        <ItemIcon className="size-3.5" />
                                        {item.label}
                                    </Link>
                                );
                            })}
                        </div>
                    </div>
                    <span className="hidden px-2 text-xs text-slate-500 sm:inline">
                        {relatedGroup.items.find((i) => i.key === report.key)?.hint}
                    </span>
                </div>
            )}
            {/* Quick Scope & Period Banner */}
            <div className="mb-4 flex flex-wrap items-center justify-between gap-2 text-xs text-muted-foreground">
                <div className="flex flex-wrap items-center gap-2">
                    {periodLabel && (
                        <Badge variant="outline" className="border-primary/25 bg-primary/5 font-semibold text-primary">
                            <Calendar className="mr-1 size-3" />
                            {periodLabel}
                        </Badge>
                    )}
                    {uses('unit') && (
                        <Badge variant="outline" className="border-border bg-card text-foreground">
                            Department: {filters.unit_id ? options.units?.find((u) => u.value === filters.unit_id)?.label ?? 'Selected Unit' : 'All Accessible Units'}
                        </Badge>
                    )}
                </div>
                <div className="text-[11px] font-medium text-muted-foreground">Generated: {generatedAt}</div>
            </div>

            {/* Primary KPI Cards */}
            {primaryCards.length > 0 && (
                <section aria-label="Key Performance Indicators" className="mb-6">
                    <div className={`grid gap-4 ${primaryGridCols}`}>
                        {primaryCards.map((card, index) => {
                            const comparison = card.comparison;
                            const TrendIcon = comparison ? comparisonIcons[comparison.direction] : null;
                            const Icon = getCardIcon(card.label);
                            const accent = toneAccents[card.tone] ?? gradBar;
                            const chip = toneChips[card.tone] ?? gradSoft;
                            const pctValue = parsePercent(card.value);

                            return (
                                <article
                                    key={`${card.label}-${index}`}
                                    className="relative flex flex-col justify-between overflow-hidden rounded-2xl border border-border bg-card p-5 shadow-xs transition-all duration-200 hover:-translate-y-0.5 hover:shadow-md"
                                >
                                    <span className={`absolute inset-x-0 top-0 h-1 ${accent}`} aria-hidden="true" />
                                    <div>
                                        <div className="flex items-start justify-between gap-2">
                                            <div className="min-w-0">
                                                <h3 className="truncate text-[11px] font-bold uppercase tracking-wider text-muted-foreground" title={card.label}>
                                                    {card.label}
                                                </h3>
                                                {card.group && <span className="block text-[10px] font-semibold text-primary">{card.group}</span>}
                                            </div>
                                            <div className={`flex size-9 shrink-0 items-center justify-center rounded-xl shadow-2xs ${chip}`}>
                                                <Icon className="size-4" />
                                            </div>
                                        </div>

                                        <div className="mt-3 flex items-baseline justify-between gap-2">
                                            <span className="text-2xl font-black tracking-tight text-foreground lg:text-3xl">{card.value}</span>
                                            {comparison && TrendIcon && (
                                                <span className={`inline-flex items-center gap-0.5 rounded-full border px-2 py-0.5 text-xs font-bold ${comparisonTones[comparison.tone]}`}>
                                                    <TrendIcon className="size-3" />
                                                    {comparison.difference}
                                                    {comparison.percentChange && <span className="ml-0.5 text-[10px] opacity-80">({comparison.percentChange})</span>}
                                                </span>
                                            )}
                                        </div>

                                        {card.hint && (
                                            <p className="mt-2 text-xs leading-relaxed text-muted-foreground line-clamp-2" title={card.hint}>
                                                {card.hint}
                                            </p>
                                        )}

                                        {pctValue !== null && (
                                            <div className="mt-3 space-y-1">
                                                <div className="h-1.5 w-full overflow-hidden rounded-full bg-muted">
                                                    <div className={`h-full rounded-full transition-all duration-500 ${accent}`} style={{ width: `${Math.min(100, Math.max(0, pctValue))}%` }} />
                                                </div>
                                                <div className="flex justify-between text-[10px] font-semibold text-muted-foreground">
                                                    <span>0%</span>
                                                    <span className="font-bold text-foreground">{pctValue}% target completion</span>
                                                    <span>100%</span>
                                                </div>
                                            </div>
                                        )}
                                    </div>

                                    {comparison?.previous !== undefined && comparison.previous !== null && comparison.previous !== '' && (
                                        <div className="mt-4 flex items-center justify-between border-t border-border/60 pt-2 text-[11px] text-muted-foreground">
                                            <span>Prior Benchmark</span>
                                            <span className="font-bold text-foreground">{comparison.previous}</span>
                                        </div>
                                    )}
                                </article>
                            );
                        })}
                    </div>
                </section>
            )}

            {/* Secondary Metrics Section */}
            {secondaryCards.length > 0 && (
                <section aria-label="Secondary Metrics" className="mb-6 rounded-2xl border border-border bg-card p-4 shadow-xs">
                    <div className="flex items-center justify-between">
                        <div className="flex items-center gap-2.5">
                            <div className={`flex size-7 items-center justify-center rounded-lg ${gradSoft}`}>
                                <Sparkles className="size-3.5" />
                            </div>
                            <div>
                                <h3 className="text-xs font-bold uppercase tracking-wider text-foreground">
                                    Additional Performance Indicators ({secondaryCards.length})
                                </h3>
                                <p className="text-[11px] text-muted-foreground">Detailed breakdowns and secondary operational metrics</p>
                            </div>
                        </div>
                        <button
                            type="button"
                            onClick={() => setShowSecondary(!showSecondary)}
                            className="inline-flex items-center gap-1 rounded-xl border border-border bg-card px-3 py-1.5 text-xs font-semibold text-muted-foreground shadow-2xs transition hover:bg-muted hover:text-foreground"
                        >
                            {showSecondary ? 'Hide Details' : 'View All Metrics'}
                            {showSecondary ? <ChevronUp className="size-3.5" /> : <ChevronDown className="size-3.5" />}
                        </button>
                    </div>
                    {showSecondary && (
                        <div className="mt-4 grid grid-cols-2 gap-3 border-t border-border/70 pt-4 sm:grid-cols-3 lg:grid-cols-4 2xl:grid-cols-6">
                            {secondaryCards.map((card, idx) => (
                                <MiniStat key={idx} title={card.label} value={card.value} hint={card.hint} tone={card.tone} />
                            ))}
                        </div>
                    )}
                </section>
            )}

            {/* Filter Section */}
            {report.filters.length > 0 && (
                <section className="report-no-print relative mb-6 overflow-hidden rounded-2xl border border-border bg-card p-4 shadow-xs lg:p-5">
                    <span className={`absolute inset-x-0 top-0 h-1 ${gradBar}`} aria-hidden="true" />
                    <div className="mb-3 flex flex-wrap items-center justify-between gap-3">
                        <div className="flex items-center gap-2">
                            <div className={`flex size-8 items-center justify-center rounded-lg ${gradSoft}`}>
                                <Filter className="size-4" />
                            </div>
                            <h2 className="text-xs font-bold uppercase tracking-wider text-foreground">Report Filters & Controls</h2>
                        </div>
                        <button
                            type="button"
                            onClick={() => router.get(`/reports/${report.key}`, {}, { preserveScroll: true })}
                            className="inline-flex items-center gap-1 rounded-lg px-2.5 py-1 text-xs font-semibold text-muted-foreground transition hover:bg-muted hover:text-foreground"
                        >
                            <RefreshCw className="size-3" />
                            Reset Filters
                        </button>
                    </div>

                    <form onSubmit={(e) => { e.preventDefault(); apply(form); }} className="space-y-4">
                        {uses('period') && presets.length > 0 && (
                            <div className="space-y-3 border-b border-border/60 pb-3.5">
                                <div className="flex flex-wrap items-center justify-between gap-2">
                                    <span className="text-[11px] font-bold uppercase tracking-wider text-muted-foreground">Period Preset</span>
                                    <div className="flex flex-wrap items-center gap-2 text-xs">
                                        <span className="font-medium text-muted-foreground">Custom Range:</span>
                                        <input
                                            type="date"
                                            aria-label="Start date"
                                            className={`${field} h-8 w-34`}
                                            value={form.from ?? ''}
                                            onChange={(e) => setForm((prev) => ({ ...prev, preset: 'custom', from: e.target.value || null }))}
                                        />
                                        <span className="text-muted-foreground">to</span>
                                        <input
                                            type="date"
                                            aria-label="End date"
                                            className={`${field} h-8 w-34`}
                                            value={form.to ?? ''}
                                            onChange={(e) => setForm((prev) => ({ ...prev, preset: 'custom', to: e.target.value || null }))}
                                        />
                                        <button
                                            type="button"
                                            onClick={() => apply({ ...form, preset: 'custom' })}
                                            className={`h-8 rounded-xl px-3 text-xs font-semibold shadow-2xs transition hover:opacity-95 ${gradChip}`}
                                        >
                                            Apply Range
                                        </button>
                                    </div>
                                </div>
                                <div className="flex flex-wrap items-center gap-1.5">
                                    {presets.map((p) => (
                                        <button
                                            key={p.value}
                                            type="button"
                                            onClick={() => selectPreset(p.value)}
                                            className={`rounded-xl px-3 py-1.5 text-xs font-semibold transition ${
                                                form.preset === p.value
                                                    ? `${gradChip} shadow-xs font-bold`
                                                    : 'border border-border bg-card text-muted-foreground hover:bg-muted/70 hover:text-foreground'
                                            }`}
                                        >
                                            {p.label}
                                        </button>
                                    ))}
                                </div>
                            </div>
                        )}

                        <div className="grid grid-cols-1 gap-3 sm:grid-cols-2 md:grid-cols-3 lg:grid-cols-4 xl:grid-cols-5">
                            {uses('date') && (
                                <div className="col-span-full space-y-2 border-b border-border/60 pb-3">
                                    <span className="text-[11px] font-bold uppercase tracking-wider text-muted-foreground">Target Date</span>
                                    <div className="flex flex-wrap items-center gap-2">
                                        <button
                                            type="button"
                                            onClick={() => selectTargetDatePreset(0)}
                                            className={`rounded-xl px-3 py-1.5 text-xs font-semibold transition ${
                                                form.date === new Date().toISOString().split('T')[0]
                                                    ? `${gradChip} shadow-xs font-bold`
                                                    : 'border border-border bg-card text-muted-foreground hover:bg-muted/70 hover:text-foreground'
                                            }`}
                                        >
                                            Today
                                        </button>
                                        <button
                                            type="button"
                                            onClick={() => selectTargetDatePreset(-1)}
                                            className="rounded-xl border border-border bg-card px-3 py-1.5 text-xs font-semibold text-muted-foreground transition hover:bg-muted/70 hover:text-foreground"
                                        >
                                            Yesterday
                                        </button>
                                        <label className="flex items-center gap-1.5 text-xs font-semibold text-muted-foreground">
                                            <span>Date:</span>
                                            <input
                                                type="date"
                                                className={`${field} h-8 w-36`}
                                                value={form.date ?? ''}
                                                onChange={(e) => {
                                                    const val = e.target.value || null;
                                                    const next = { ...form, date: val };
                                                    setForm(next);
                                                    if (val) apply(next);
                                                }}
                                            />
                                        </label>
                                    </div>
                                </div>
                            )}

                            {FILTER_DEFS.map(({ key, field: fieldKey, label, optKey }) => {
                                if (!uses(key)) return null;
                                const list = options[optKey];
                                if (!list || list.length === 0) return null;
                                const currentVal = form[fieldKey] ?? '';
                                const hasCurrent = currentVal === '' || list.some((o) => String(o.value) === String(currentVal));

                                return (
                                    <label key={fieldKey} className="flex flex-col gap-1 text-xs font-semibold text-muted-foreground">
                                        {label}
                                        <select
                                            className={field}
                                            value={currentVal}
                                            onChange={(e) => update({ [fieldKey]: e.target.value === '' ? null : (fieldKey.endsWith('_id') ? Number(e.target.value) : e.target.value) })}
                                        >
                                            <option value="">All</option>
                                            {!hasCurrent && <option value={currentVal}>{currentVal} (Custom)</option>}
                                            {list.map((o) => (
                                                <option key={o.value} value={o.value}>{o.label}</option>
                                            ))}
                                        </select>
                                    </label>
                                );
                            })}

                            {uses('district') && (
                                <label className="flex flex-col gap-1 text-xs font-semibold text-muted-foreground">
                                    District
                                    <input
                                        type="text"
                                        className={field}
                                        placeholder="Filter district"
                                        value={form.district ?? ''}
                                        onChange={(e) => update({ district: e.target.value || null })}
                                    />
                                </label>
                            )}
                        </div>

                        {!appliesImmediately && (
                            <div className="flex items-center gap-2 pt-1">
                                <button
                                    type="submit"
                                    className={`inline-flex h-9 items-center gap-2 rounded-xl px-4 text-xs font-bold shadow-xs transition hover:opacity-95 ${gradChip}`}
                                >
                                    <Filter className="size-3.5" />
                                    Apply Filters
                                </button>
                                <button
                                    type="button"
                                    onClick={() => router.get(`/reports/${report.key}`, {}, { preserveScroll: true })}
                                    className="inline-flex h-9 items-center gap-1.5 rounded-xl border border-border bg-card px-3 text-xs font-semibold text-foreground shadow-2xs hover:bg-muted"
                                >
                                    Clear
                                </button>
                            </div>
                        )}
                    </form>
                </section>
            )}

            {/* Analytics & Graph Charts Section */}
            {charts.length > 0 && (
                <section aria-label="Visual Analytics" className="mb-8 space-y-4">
                    <div className="flex flex-wrap items-center justify-between gap-3">
                        <div className="flex items-center gap-2.5">
                            <div className={`flex size-8 items-center justify-center rounded-xl ${gradSoft}`}>
                                <BarChart3 className="size-4" />
                            </div>
                            <div>
                                <h2 className="text-base font-bold text-foreground">Analytics & Visual Distribution</h2>
                                <p className="text-xs text-muted-foreground">Switch interactive graph modes (Bars, Column Histogram, Donut Share, or Trend Curve)</p>
                            </div>
                        </div>

                        <div className="flex flex-wrap items-center gap-2">
                            <div className="flex items-center gap-1 rounded-xl border border-border bg-card p-1 shadow-2xs">
                                <span className="px-2 text-[10px] font-bold uppercase tracking-wider text-muted-foreground">View Mode:</span>
                                {([
                                    { id: 'bar', label: 'Bars', icon: AlignLeft, title: 'View all charts as horizontal bars' },
                                    { id: 'column', label: 'Histogram', icon: BarChart3, title: 'View all charts as column histograms' },
                                    { id: 'donut', label: 'Donuts', icon: PieChart, title: 'View all charts as donut shares' },
                                    { id: 'area', label: 'Trends', icon: TrendingUp, title: 'View all charts as trend curves' },
                                ] as const).map((m) => {
                                    const active = globalMode === m.id;
                                    const Icon = m.icon;
                                    return (
                                        <button
                                            key={m.id}
                                            type="button"
                                            onClick={() => setGlobalMode(active ? null : m.id)}
                                            className={`inline-flex items-center gap-1 rounded-lg px-2.5 py-1 text-xs font-semibold transition ${
                                                active ? 'bg-linear-to-r from-[#0057C6] to-[#4DA3FF] text-white shadow-xs font-bold' : 'text-muted-foreground hover:bg-muted/70 hover:text-foreground'
                                            }`}
                                            title={m.title}
                                        >
                                            <Icon className="size-3" />
                                            <span className="hidden sm:inline">{m.label}</span>
                                        </button>
                                    );
                                })}
                                {globalMode !== null && (
                                    <button
                                        type="button"
                                        onClick={() => setGlobalMode(null)}
                                        className="rounded-lg px-2 py-1 text-[11px] font-semibold text-muted-foreground hover:text-foreground"
                                        title="Reset to default chart modes"
                                    >
                                        Reset
                                    </button>
                                )}
                            </div>
                            <Badge variant="outline" className="border-primary/20 bg-primary/5 text-primary">
                                {charts.length} {charts.length === 1 ? 'Chart' : 'Charts'}
                            </Badge>
                        </div>
                    </div>

                    <div className="grid gap-5 lg:grid-cols-2">
                        {charts.map((chart, index) => {
                            const fullWidth =
                                charts.length === 1 ||
                                (report.key === 'performance-reviews' && (chart.kind === 'column' || chart.kind === 'grouped')) ||
                                (report.key === 'hr-summary' && chart.kind === 'series');

                            return (
                                <MultiModeReportChart
                                    key={`${chart.title}-${index}`}
                                    chart={chart}
                                    activeGlobalMode={globalMode}
                                    fullWidth={fullWidth}
                                />
                            );
                        })}
                    </div>
                </section>
            )}

            {/* Quick Jump-to-Section Navigation */}
            {result.sections.length > 2 && (
                <nav aria-label="Report sections" className="report-no-print mb-6 flex flex-wrap items-center gap-1.5 rounded-2xl border border-border bg-card p-3 text-xs shadow-xs">
                    <span className="px-2 text-[11px] font-bold uppercase tracking-wider text-muted-foreground">Jump to section:</span>
                    {result.sections.map((section, idx) => (
                        <a key={idx} href={`#section-${idx}`} className="rounded-lg px-2.5 py-1 font-semibold text-foreground transition hover:bg-muted">
                            {section.title}
                            <span className="ml-1 text-[10px] text-muted-foreground">({section.rowCount})</span>
                        </a>
                    ))}
                </nav>
            )}

            {/* Detailed Data Sections */}
            <div className="space-y-6">
                {result.sections.map((section, index) => {
                    const shownAsChart = report.key === 'performance-reviews' && charts.some((chart) => chart.title === section.title);
                    if (shownAsChart || (report.key === 'performance-reviews' && section.rowCount === 0)) return null;

                    const columns: YajraColumn[] = section.columns.map((column) => ({
                        data: column.key,
                        title: column.label,
                        className: column.align === 'right' ? 'text-right' : undefined,
                        reportCell: true,
                    }));
                    const query = new URLSearchParams({ ...params(filters), section: String(index) });

                    const sectionToolbar = can.export && section.rowCount > 0 ? (
                        <div className="flex items-center gap-2">
                            <DropdownMenu>
                                <DropdownMenuTrigger asChild>
                                    <button
                                        type="button"
                                        className="inline-flex h-10 items-center gap-1.5 rounded-[10px] border border-border bg-card px-3 text-xs font-semibold text-foreground shadow-2xs transition-colors hover:bg-muted"
                                    >
                                        <Download className="size-3.5" />
                                        <span>Export</span>
                                    </button>
                                </DropdownMenuTrigger>
                                <DropdownMenuContent align="end" className="w-56">
                                    <DropdownMenuLabel className="text-xs font-semibold text-muted-foreground">Export Table</DropdownMenuLabel>
                                    <DropdownMenuItem onSelect={() => handleSectionExport(index, 'csv')}>
                                        <span>Export as CSV (.csv)</span>
                                    </DropdownMenuItem>
                                    <DropdownMenuItem onSelect={() => handleSectionExport(index, 'xlsx')}>
                                        <span>Export as Excel (.xlsx)</span>
                                    </DropdownMenuItem>
                                    <DropdownMenuSeparator />
                                    <DropdownMenuItem onSelect={() => window.print()}>
                                        <span>Print / Save as PDF</span>
                                    </DropdownMenuItem>
                                </DropdownMenuContent>
                            </DropdownMenu>
                        </div>
                    ) : undefined;

                    return (
                        <section
                            key={`${section.title}-${index}`}
                            id={`section-${index}`}
                            className="relative scroll-mt-6 overflow-hidden rounded-2xl border border-border bg-card p-5 shadow-xs lg:p-6"
                        >
                            <span className={`absolute inset-x-0 top-0 h-1 ${gradBar}`} aria-hidden="true" />
                            <div className="flex flex-wrap items-center justify-between gap-3 border-b border-border/70 pb-4">
                                <div className="flex items-center gap-3">
                                    <div className={`flex size-9 items-center justify-center rounded-xl shadow-2xs ${gradSoft}`}>
                                        <FileSpreadsheet className="size-4" />
                                    </div>
                                    <div>
                                        <h2 className="text-base font-bold text-foreground">{section.title}</h2>
                                        {section.description && <p className="mt-0.5 text-xs text-muted-foreground">{section.description}</p>}
                                    </div>
                                </div>
                                <div className="flex items-center gap-2">
                                    <Badge variant="outline" className="border-border bg-muted/40 font-semibold text-muted-foreground">
                                        {section.rowCount} {section.rowCount === 1 ? 'record' : 'records'}
                                    </Badge>
                                </div>
                            </div>

                            <div className="mt-4">
                                {section.rowCount === 0 ? (
                                    <div className="rounded-xl border border-dashed border-border/80 p-6 text-center text-xs text-muted-foreground">
                                        {section.empty}
                                    </div>
                                ) : (
                                    <div className="overflow-x-auto">
                                        <YajraTable
                                            ajaxUrl={`/reports/${report.key}/data?${query.toString()}`}
                                            columns={columns}
                                            order={[0, 'asc']}
                                            pageLength={15}
                                            toolbar={sectionToolbar}
                                            searchPlaceholder={`Search ${section.title.toLowerCase()}...`}
                                            emptyMessage={section.empty}
                                            itemsLabel="records"
                                            onReady={(handle) => {
                                                tableHandles.current[index] = handle;
                                            }}
                                        />
                                    </div>
                                )}
                            </div>

                            {section.truncated && (
                                <p className="mt-3 text-xs font-semibold text-amber-600 dark:text-amber-400">
                                    Showing the first {section.rowCount} rows. Apply additional filters or export to view complete records.
                                </p>
                            )}
                        </section>
                    );
                })}
            </div>

            {/* Notes Section */}
            {result.notes.length > 0 && (
                <div className="mt-6 space-y-2">
                    {result.notes.map((note, index) => (
                        <div key={index} className="flex items-start gap-2.5 rounded-xl border border-border/60 bg-muted/30 p-3 text-xs text-muted-foreground">
                            <Info className="mt-0.5 size-4 shrink-0 text-primary" />
                            <span>{note}</span>
                        </div>
                    ))}
                </div>
            )}
        </>
    );
}

MonthlyManagementReport.layout = (page: ReactNode) => <AppLayout>{page}</AppLayout>;
