import { Head, Link, router } from '@inertiajs/react';
import {
    Activity as ActivityIcon,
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
    Info,
    Layers,
    Minus,
    Percent,
    PieChart,
    Printer,
    RefreshCw,
    Sparkles,
    Target,
    TrendingDown,
    TrendingUp,
    Users,
} from 'lucide-react';
import { useEffect, useState, type ReactNode } from 'react';
import PageHeader from '../../components/common/page-header';
import YajraTable, { type YajraColumn } from '../../components/common/yajra-table';
import { Badge } from '../../components/shadcn/badge';
import { MultiModeReportChart, type GraphMode, type ReportPoint } from '../../components/reports/report-charts';
import AppLayout from '../../layouts/app-layout';

type Column = { key: string; label: string; align: 'left' | 'right' };
type Section = {
    title: string;
    description: string | null;
    columns: Column[];
    truncated: boolean;
    empty: string;
    rowCount: number;
};
type ChartGroup = { key: string; label: string; planned?: number; delivered?: number; values?: Record<string, number> };
type ChartSeries = { key: string; label: string; color?: string | null };
type Chart = {
    title: string;
    kind: 'column' | 'donut' | 'bar' | 'grouped' | 'series';
    valueLabel: string | null;
    points: ReportPoint[];
    groups?: ChartGroup[];
    series?: [string, string] | ChartSeries[];
};

const groupedLabels = (series: Chart['series']): [string, string] | undefined =>
    series && series.length === 2 && typeof series[0] === 'string' && typeof series[1] === 'string' ? [series[0], series[1]] : undefined;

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

type Option = { value: number; label: string };

type Filters = {
    preset: string;
    from: string | null;
    to: string | null;
    date: string | null;
    unit_id: number | null;
    project_id: number | null;
    user_id: number | null;
    task_status?: string | null;
    ticket_priority?: string | null;
    ticket_status?: string | null;
    ticket_category_id?: number | null;
    workflow_area?: string | null;
    meeting_status?: string | null;
    meeting_type?: string | null;
    action_item_status?: string | null;
    commitment_status?: string | null;
    carry_over_status?: string | null;
    delivery_health?: string | null;
    milestone_status?: string | null;
    milestone_outcome?: string | null;
    pipeline_stage_id?: number | null;
    deal_status?: string | null;
    lead_source_id?: number | null;
    organization_id?: number | null;
    school_stage?: string | null;
    school_status?: string | null;
    kyc_status?: string | null;
    school_type_id?: number | null;
    checklist_status?: string | null;
    district?: string | null;
    campaign_id?: number | null;
    contract_status?: string | null;
    timesheet_status?: string | null;
    document_status?: string | null;
    confidentiality?: string | null;
    campaign_status?: string | null;
};

type Props = {
    report: { key: string; title: string; description: string; group: string; filters: string[] };
    filters: Filters;
    presets: { value: string; label: string }[];
    options: {
        units: Option[];
        projects: Option[];
        users: Option[];
        task_statuses?: { value: string; label: string }[];
        ticket_priorities?: { value: string; label: string }[];
        ticket_statuses?: { value: string; label: string }[];
        ticket_categories?: Option[];
        workflow_areas?: { value: string; label: string }[];
        meeting_statuses?: { value: string; label: string }[];
        meeting_types?: { value: string; label: string }[];
        action_item_statuses?: { value: string; label: string }[];
        commitment_statuses?: { value: string; label: string }[];
        carry_over_statuses?: { value: string; label: string }[];
        delivery_healths?: { value: string; label: string }[];
        milestone_statuses?: { value: string; label: string }[];
        milestone_outcomes?: { value: string; label: string }[];
        pipeline_stages?: Option[];
        deal_statuses?: { value: string; label: string }[];
        lead_sources?: Option[];
        organizations?: Option[];
        school_stages?: { value: string; label: string }[];
        school_statuses?: { value: string; label: string }[];
        kyc_statuses?: { value: string; label: string }[];
        school_types?: Option[];
        checklist_statuses?: { value: string; label: string }[];
        campaigns?: Option[];
        contract_statuses?: { value: string; label: string }[];
        timesheet_statuses?: { value: string; label: string }[];
        document_statuses?: { value: string; label: string }[];
        confidentialities?: { value: string; label: string }[];
        campaign_statuses?: { value: string; label: string }[];
    };
    periodLabel: string | null;
    generatedAt: string;
    result: { cards: Card[]; charts: Chart[]; sections: Section[]; notes: string[] };
    can: { export: boolean };
};

/* CRM style blue gradient tokens */
const gradBar = 'bg-linear-to-r from-[#0057C6] to-[#4DA3FF]';
const gradChip = 'bg-linear-to-br from-[#0057C6] to-[#4DA3FF] text-white';
const gradSoft = 'bg-linear-to-br from-[#0057C6]/15 to-[#4DA3FF]/10 text-primary';

const toneAccents: Record<Card['tone'], string> = {
    neutral: 'bg-linear-to-r from-[#0057C6] to-[#4DA3FF]',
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

const comparisonIcons = {
    up: ArrowUpRight,
    down: ArrowDownRight,
    flat: Minus,
};

const field =
    'h-9 rounded-xl border border-border bg-background px-3 text-xs font-medium text-foreground shadow-2xs outline-none transition focus:border-primary focus:ring-1 focus:ring-primary';

function getCardIcon(label: string) {
    const l = label.toLowerCase();
    if (
        l.includes('overdue') ||
        l.includes('late') ||
        l.includes('delay') ||
        l.includes('missed') ||
        l.includes('risk') ||
        l.includes('breach') ||
        l.includes('disqualif') ||
        l.includes('churn') ||
        l.includes('stagnant') ||
        l.includes('lost') ||
        l.includes('block')
    ) {
        return AlertCircle;
    }
    if (
        l.includes('won') ||
        l.includes('revenue') ||
        l.includes('amount') ||
        l.includes('budget') ||
        l.includes('spend') ||
        l.includes('cost') ||
        l.includes('etb') ||
        l.includes('usd') ||
        l.includes('roi') ||
        l.includes('value')
    ) {
        return Award;
    }
    if (l.includes('rate') || l.includes('percent') || l.includes('%') || l.includes('ratio') || l.includes('utiliz') || l.includes('yield')) {
        return Percent;
    }
    if (
        l.includes('time') ||
        l.includes('hour') ||
        l.includes('day') ||
        l.includes('speed') ||
        l.includes('response') ||
        l.includes('duration') ||
        l.includes('cycle') ||
        l.includes('turnaround')
    ) {
        return Clock;
    }
    if (
        l.includes('complet') ||
        l.includes('deliver') ||
        l.includes('done') ||
        l.includes('resolv') ||
        l.includes('approv') ||
        l.includes('verif') ||
        l.includes('live') ||
        l.includes('success')
    ) {
        return CheckCircle2;
    }
    if (
        l.includes('user') ||
        l.includes('lead') ||
        l.includes('school') ||
        l.includes('student') ||
        l.includes('customer') ||
        l.includes('agent') ||
        l.includes('person') ||
        l.includes('employee') ||
        l.includes('rep') ||
        l.includes('account')
    ) {
        return Users;
    }
    if (l.includes('trend') || l.includes('grow') || l.includes('forecast') || l.includes('pipelin') || l.includes('opportunit')) {
        return TrendingUp;
    }
    if (l.includes('target') || l.includes('goal') || l.includes('mileston')) {
        return Target;
    }
    if (l.includes('task') || l.includes('plan') || l.includes('ticket') || l.includes('work') || l.includes('commit') || l.includes('item')) {
        return Layers;
    }
    return ActivityIcon;
}

function parsePercent(val: string | number): number | null {
    if (typeof val === 'number') {
        return null;
    }
    const match = String(val).match(/^([0-9]+(?:\.[0-9]+)?)%/);
    if (match) {
        return parseFloat(match[1]);
    }
    return null;
}

function MiniStat({ title, value, hint, tone }: { title: string; value: ReactNode; hint?: string | null; tone?: Card['tone'] }) {
    const toneClass =
        tone === 'good'
            ? 'text-emerald-600 dark:text-emerald-400'
            : tone === 'bad'
              ? 'text-rose-600 dark:text-rose-400'
              : tone === 'warn'
                ? 'text-amber-600 dark:text-amber-400'
                : 'text-foreground';

    return (
        <div className="rounded-xl border border-border/70 bg-card p-3 shadow-2xs">
            <div className="truncate text-[11px] font-bold uppercase tracking-wider text-muted-foreground" title={title}>
                {title}
            </div>
            <div className={`mt-1 text-lg font-black tracking-tight ${toneClass}`}>{value}</div>
            {hint && <div className="mt-0.5 line-clamp-1 text-[10px] text-muted-foreground">{hint}</div>}
        </div>
    );
}

export default function ReportShow({ report, filters, presets, options, periodLabel, generatedAt, result, can }: Props) {
    const [form, setForm] = useState<Filters>(filters);
    const [showSecondary, setShowSecondary] = useState(false);
    const [exportMenuOpen, setExportMenuOpen] = useState(false);
    const [globalMode, setGlobalMode] = useState<GraphMode | null>(null);

    useEffect(() => setForm(filters), [filters]);

    const uses = (name: string) => report.filters.includes(name);

    const params = (source: Filters): Record<string, string> => {
        const out: Record<string, string> = {};

        if (uses('period')) {
            out.preset = source.preset;

            if (source.preset === 'custom' || (!source.preset && (source.from || source.to))) {
                out.preset = 'custom';
                if (source.from) out.from = source.from;
                if (source.to) out.to = source.to;
            }
        }

        if (uses('date') && source.date) out.date = source.date;
        if (uses('unit') && source.unit_id) out.unit_id = String(source.unit_id);
        if (uses('project') && source.project_id) out.project_id = String(source.project_id);
        if (uses('user') && source.user_id) out.user_id = String(source.user_id);
        if (uses('task_status') && source.task_status) out.task_status = source.task_status;
        if (uses('ticket_priority') && source.ticket_priority) out.ticket_priority = source.ticket_priority;
        if (uses('ticket_status') && source.ticket_status) out.ticket_status = source.ticket_status;
        if (uses('ticket_category') && source.ticket_category_id) out.ticket_category_id = String(source.ticket_category_id);
        if (uses('workflow_area') && source.workflow_area) out.workflow_area = source.workflow_area;
        if (uses('meeting_status') && source.meeting_status) out.meeting_status = source.meeting_status;
        if (uses('meeting_type') && source.meeting_type) out.meeting_type = source.meeting_type;
        if (uses('action_item_status') && source.action_item_status) out.action_item_status = source.action_item_status;
        if (uses('commitment_status') && source.commitment_status) out.commitment_status = source.commitment_status;
        if (uses('carry_over_status') && source.carry_over_status) out.carry_over_status = source.carry_over_status;
        if (uses('delivery_health') && source.delivery_health) out.delivery_health = source.delivery_health;
        if (uses('milestone_status') && source.milestone_status) out.milestone_status = source.milestone_status;
        if (uses('milestone_outcome') && source.milestone_outcome) out.milestone_outcome = source.milestone_outcome;
        if (uses('pipeline_stage') && source.pipeline_stage_id) out.pipeline_stage_id = String(source.pipeline_stage_id);
        if (uses('deal_status') && source.deal_status) out.deal_status = source.deal_status;
        if (uses('lead_source') && source.lead_source_id) out.lead_source_id = String(source.lead_source_id);
        if (uses('organization') && source.organization_id) out.organization_id = String(source.organization_id);
        if (uses('school_stage') && source.school_stage) out.school_stage = source.school_stage;
        if (uses('school_status') && source.school_status) out.school_status = source.school_status;
        if (uses('kyc_status') && source.kyc_status) out.kyc_status = source.kyc_status;
        if (uses('school_type') && source.school_type_id) out.school_type_id = String(source.school_type_id);
        if (uses('checklist_status') && source.checklist_status) out.checklist_status = source.checklist_status;
        if (uses('district') && source.district) out.district = source.district;
        if (uses('campaign') && source.campaign_id) out.campaign_id = String(source.campaign_id);
        if (uses('contract_status') && source.contract_status) out.contract_status = source.contract_status;
        if (uses('timesheet_status') && source.timesheet_status) out.timesheet_status = source.timesheet_status;
        if (uses('document_status') && source.document_status) out.document_status = source.document_status;
        if (uses('confidentiality') && source.confidentiality) out.confidentiality = source.confidentiality;
        if (uses('campaign_status') && source.campaign_status) out.campaign_status = source.campaign_status;

        return out;
    };

    const appliesImmediately = report.key === 'overdue-work';
    const apply = (next: Filters) => router.get(`/reports/${report.key}`, params(next), { preserveScroll: true });

    const selectPreset = (presetKey: string) => {
        if (presetKey === 'custom') {
            setForm((prev) => ({ ...prev, preset: 'custom' }));
            return;
        }

        const next = { ...form, preset: presetKey };
        setForm(next);
        apply(next);
    };

    const selectTargetDatePreset = (daysOffset: number) => {
        const d = new Date();
        d.setDate(d.getDate() + daysOffset);
        const dateStr = d.toISOString().split('T')[0];
        const next = { ...form, date: dateStr };
        setForm(next);
        apply(next);
    };

    const update = (patch: Partial<Filters>) => {
        const next = { ...form, ...patch };
        setForm(next);

        if (appliesImmediately) {
            apply(next);
        }
    };
    const exportUrl = `/reports/${report.key}/export?${new URLSearchParams(params(filters)).toString()}`;

    const select = (
        name:
            | 'unit_id'
            | 'project_id'
            | 'user_id'
            | 'ticket_category_id'
            | 'pipeline_stage_id'
            | 'lead_source_id'
            | 'organization_id'
            | 'school_type_id'
            | 'campaign_id',
        label: string,
        list: Option[],
    ) => (
        <label className="flex flex-col gap-1 text-xs font-semibold text-muted-foreground">
            {label}
            <select
                className={field}
                value={form[name] ?? ''}
                onChange={(e) => update({ [name]: e.target.value === '' ? null : Number(e.target.value) })}
            >
                <option value="">All</option>
                {list.map((o) => (
                    <option key={o.value} value={o.value}>
                        {o.label}
                    </option>
                ))}
            </select>
        </label>
    );

    const selectString = (
        name:
            | 'task_status'
            | 'ticket_priority'
            | 'ticket_status'
            | 'workflow_area'
            | 'meeting_status'
            | 'meeting_type'
            | 'action_item_status'
            | 'commitment_status'
            | 'carry_over_status'
            | 'delivery_health'
            | 'milestone_status'
            | 'milestone_outcome'
            | 'deal_status'
            | 'school_stage'
            | 'school_status'
            | 'kyc_status'
            | 'checklist_status'
            | 'contract_status'
            | 'timesheet_status'
            | 'document_status'
            | 'confidentiality'
            | 'campaign_status',
        label: string,
        list: { value: string; label: string }[],
    ) => (
        <label className="flex flex-col gap-1 text-xs font-semibold text-muted-foreground">
            {label}
            <select
                className={field}
                value={form[name] ?? ''}
                onChange={(e) => update({ [name]: e.target.value === '' ? null : e.target.value })}
            >
                <option value="">All</option>
                {list.map((o) => (
                    <option key={o.value} value={o.value}>
                        {o.label}
                    </option>
                ))}
            </select>
        </label>
    );

    const hasFilterChoices =
        uses('period') ||
        uses('date') ||
        (uses('unit') && options.units.length > 0) ||
        (uses('project') && options.projects.length > 0) ||
        (uses('user') && options.users.length > 0) ||
        (uses('task_status') && (options.task_statuses?.length ?? 0) > 0) ||
        (uses('ticket_priority') && (options.ticket_priorities?.length ?? 0) > 0) ||
        (uses('ticket_status') && (options.ticket_statuses?.length ?? 0) > 0) ||
        (uses('ticket_category') && (options.ticket_categories?.length ?? 0) > 0) ||
        (uses('workflow_area') && (options.workflow_areas?.length ?? 0) > 0) ||
        (uses('meeting_status') && (options.meeting_statuses?.length ?? 0) > 0) ||
        (uses('meeting_type') && (options.meeting_types?.length ?? 0) > 0) ||
        (uses('action_item_status') && (options.action_item_statuses?.length ?? 0) > 0) ||
        (uses('commitment_status') && (options.commitment_statuses?.length ?? 0) > 0) ||
        (uses('carry_over_status') && (options.carry_over_statuses?.length ?? 0) > 0) ||
        (uses('delivery_health') && (options.delivery_healths?.length ?? 0) > 0) ||
        (uses('milestone_status') && (options.milestone_statuses?.length ?? 0) > 0) ||
        (uses('milestone_outcome') && (options.milestone_outcomes?.length ?? 0) > 0) ||
        (uses('pipeline_stage') && (options.pipeline_stages?.length ?? 0) > 0) ||
        (uses('deal_status') && (options.deal_statuses?.length ?? 0) > 0) ||
        (uses('lead_source') && (options.lead_sources?.length ?? 0) > 0) ||
        (uses('organization') && (options.organizations?.length ?? 0) > 0) ||
        (uses('school_stage') && (options.school_stages?.length ?? 0) > 0) ||
        (uses('school_status') && (options.school_statuses?.length ?? 0) > 0) ||
        (uses('kyc_status') && (options.kyc_statuses?.length ?? 0) > 0) ||
        (uses('school_type') && (options.school_types?.length ?? 0) > 0) ||
        (uses('checklist_status') && (options.checklist_statuses?.length ?? 0) > 0) ||
        uses('district') ||
        (uses('campaign') && (options.campaigns?.length ?? 0) > 0) ||
        (uses('contract_status') && (options.contract_statuses?.length ?? 0) > 0) ||
        (uses('timesheet_status') && (options.timesheet_statuses?.length ?? 0) > 0) ||
        (uses('document_status') && (options.document_statuses?.length ?? 0) > 0) ||
        (uses('confidentiality') && (options.confidentialities?.length ?? 0) > 0) ||
        (uses('campaign_status') && (options.campaign_statuses?.length ?? 0) > 0);

    const charts = result.charts ?? [];

    /* STRICT KPI LIMIT: Exactly at most 5 primary KPI cards on the hero dashboard */
    const primaryCards = result.cards.slice(0, 5);
    const secondaryCards = result.cards.slice(5);

    /* Grid columns dynamically tailored to primary count (max 5) */
    const primaryGridCols =
        primaryCards.length === 1
            ? 'grid-cols-1'
            : primaryCards.length === 2
              ? 'grid-cols-1 sm:grid-cols-2'
              : primaryCards.length === 3
                ? 'grid-cols-1 sm:grid-cols-3'
                : primaryCards.length === 4
                  ? 'grid-cols-1 sm:grid-cols-2 lg:grid-cols-4'
                  : 'grid-cols-1 sm:grid-cols-2 lg:grid-cols-3 xl:grid-cols-5';

    return (
        <>
            <Head title={report.title} />
            <style>{`
                .report-print-only { display: none !important; }
                @media print {
                    @page {
                        size: A4 landscape;
                        margin: 12mm 10mm 12mm 10mm;
                    }
                    * {
                        -webkit-print-color-adjust: exact !important;
                        print-color-adjust: exact !important;
                        box-sizing: border-box !important;
                    }
                    body {
                        background: #ffffff !important;
                        color: #0f172a !important;
                        font-size: 11px !important;
                        line-height: 1.4 !important;
                    }
                    nav, aside, header, footer, .report-no-print, .dt-paging, .dt-search, .dt-length, .dt-info, .dt-layout-row:not(.dt-layout-table) {
                        display: none !important;
                    }
                    .report-print-only {
                        display: block !important;
                    }
                    section {
                        break-inside: avoid !important;
                        page-break-inside: avoid !important;
                        border: 1px solid #cbd5e1 !important;
                        background: #ffffff !important;
                        margin-bottom: 20px !important;
                        padding: 14px 18px !important;
                        border-radius: 8px !important;
                        box-shadow: none !important;
                    }
                    .overflow-x-auto, .dt-container, .dt-scroll, .dt-scroll-body {
                        overflow: visible !important;
                        width: 100% !important;
                        max-height: none !important;
                    }
                    table.dataTable, table {
                        width: 100% !important;
                        min-width: 100% !important;
                        border-collapse: collapse !important;
                        font-size: 10px !important;
                    }
                    thead {
                        display: table-header-group !important;
                    }
                    tr {
                        break-inside: avoid !important;
                        page-break-inside: avoid !important;
                    }
                    th {
                        background-color: #f1f5f9 !important;
                        color: #0f172a !important;
                        font-weight: 700 !important;
                        border: 1px solid #94a3b8 !important;
                        padding: 6px 8px !important;
                        text-transform: uppercase !important;
                        font-size: 9px !important;
                    }
                    td {
                        border: 1px solid #cbd5e1 !important;
                        padding: 5px 8px !important;
                        color: #1e293b !important;
                    }
                    tbody tr:nth-child(even) {
                        background-color: #f8fafc !important;
                    }
                }
            `}</style>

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
                            className="inline-flex h-9 items-center gap-1.5 rounded-xl border border-border bg-card px-3 text-xs font-semibold text-foreground shadow-2xs transition hover:bg-muted"
                        >
                            <ArrowLeft className="size-3.5" />
                            All Reports
                        </Link>
                        <button
                            type="button"
                            onClick={() => window.print()}
                            className="inline-flex h-9 items-center gap-1.5 rounded-xl border border-border bg-card px-3 text-xs font-semibold text-foreground shadow-2xs transition hover:bg-muted"
                        >
                            <Printer className="size-3.5" />
                            Print / PDF
                        </button>
                        {can.export && (
                            <div className="relative">
                                {result.sections.length > 1 ? (
                                    <div className="flex items-center rounded-xl bg-linear-to-r from-[#0057C6] to-[#4DA3FF] shadow-xs">
                                        <a
                                            href={exportUrl}
                                            className="inline-flex h-9 items-center gap-1.5 px-3.5 text-xs font-bold text-white transition hover:opacity-90"
                                            title="Export complete report (all tables organized in one file)"
                                        >
                                            <Download className="size-3.5" />
                                            Export All CSV
                                        </a>
                                        <button
                                            type="button"
                                            onClick={() => setExportMenuOpen(!exportMenuOpen)}
                                            className="flex h-9 items-center border-l border-white/25 px-2 text-white transition hover:bg-white/10"
                                            title="Export specific table"
                                        >
                                            <ChevronDown className="size-3.5" />
                                        </button>
                                    </div>
                                ) : (
                                    <a
                                        href={exportUrl}
                                        className={`inline-flex h-9 items-center gap-1.5 rounded-xl px-3.5 text-xs font-bold shadow-xs transition hover:opacity-95 ${gradChip}`}
                                    >
                                        <Download className="size-3.5" />
                                        Export CSV
                                    </a>
                                )}

                                {exportMenuOpen && (
                                    <div className="absolute right-0 top-11 z-50 min-w-64 rounded-xl border border-border bg-card p-2 shadow-lg">
                                        <div className="px-2 py-1 text-[10px] font-bold uppercase tracking-wider text-muted-foreground">
                                            Export Format Options
                                        </div>
                                        <a
                                            href={exportUrl}
                                            onClick={() => setExportMenuOpen(false)}
                                            className="flex items-center gap-2 rounded-lg px-2.5 py-2 text-xs font-semibold text-foreground hover:bg-muted"
                                        >
                                            <Download className="size-3.5 text-primary" />
                                            <span>Complete Report (All Tables)</span>
                                        </a>
                                        <div className="my-1 border-t border-border/60" />
                                        <div className="px-2 py-1 text-[10px] font-bold uppercase tracking-wider text-muted-foreground">
                                            Export Individual Table
                                        </div>
                                        {result.sections.map((sec, sIdx) => (
                                            <a
                                                key={sIdx}
                                                href={`/reports/${report.key}/export?${new URLSearchParams({ ...params(filters), section: String(sIdx) }).toString()}`}
                                                onClick={() => setExportMenuOpen(false)}
                                                className="flex items-center justify-between rounded-lg px-2.5 py-1.5 text-xs font-medium text-foreground hover:bg-muted"
                                            >
                                                <span className="truncate">{sec.title}</span>
                                                <span className="ml-2 text-[10px] font-semibold text-muted-foreground">({sec.rowCount})</span>
                                            </a>
                                        ))}
                                    </div>
                                )}
                            </div>
                        )}
                    </div>
                }
            />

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
                            Department:{' '}
                            {filters.unit_id
                                ? options.units.find((unit) => unit.value === filters.unit_id)?.label ?? 'Selected Unit'
                                : 'All Accessible Units'}
                        </Badge>
                    )}
                </div>
                <div className="text-[11px] font-medium text-muted-foreground">Generated: {generatedAt}</div>
            </div>

            {/* Top 5 Primary KPI Cards - Defined, rich, and descriptive */}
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
                                    {/* Top accent gradient bar */}
                                    <span className={`absolute inset-x-0 top-0 h-1 ${accent}`} aria-hidden="true" />

                                    <div>
                                        {/* Header: Label + Icon */}
                                        <div className="flex items-start justify-between gap-2">
                                            <div className="min-w-0">
                                                <h3 className="truncate text-[11px] font-bold uppercase tracking-wider text-muted-foreground" title={card.label}>
                                                    {card.label}
                                                </h3>
                                                {card.group && (
                                                    <span className="block text-[10px] font-semibold text-primary">{card.group}</span>
                                                )}
                                            </div>
                                            <div className={`flex size-9 shrink-0 items-center justify-center rounded-xl shadow-2xs ${chip}`}>
                                                <Icon className="size-4" />
                                            </div>
                                        </div>

                                        {/* Value + Trend delta */}
                                        <div className="mt-3 flex items-baseline justify-between gap-2">
                                            <span className="text-2xl font-black tracking-tight text-foreground lg:text-3xl">
                                                {card.value}
                                            </span>
                                            {comparison && TrendIcon && (
                                                <span
                                                    className={`inline-flex items-center gap-0.5 rounded-full border px-2 py-0.5 text-xs font-bold ${
                                                        comparisonTones[comparison.tone]
                                                    }`}
                                                >
                                                    <TrendIcon className="size-3" />
                                                    {comparison.difference}
                                                    {comparison.percentChange && (
                                                        <span className="ml-0.5 text-[10px] opacity-80">({comparison.percentChange})</span>
                                                    )}
                                                </span>
                                            )}
                                        </div>

                                        {/* Rich Definition / Description */}
                                        {card.hint && (
                                            <p className="mt-2 text-xs leading-relaxed text-muted-foreground line-clamp-2" title={card.hint}>
                                                {card.hint}
                                            </p>
                                        )}

                                        {/* Mini progress bar if percentage */}
                                        {pctValue !== null && (
                                            <div className="mt-3 space-y-1">
                                                <div className="h-1.5 w-full overflow-hidden rounded-full bg-muted">
                                                    <div
                                                        className={`h-full rounded-full transition-all duration-500 ${accent}`}
                                                        style={{ width: `${Math.min(100, Math.max(0, pctValue))}%` }}
                                                    />
                                                </div>
                                                <div className="flex justify-between text-[10px] font-semibold text-muted-foreground">
                                                    <span>0%</span>
                                                    <span className="font-bold text-foreground">{pctValue}% target completion</span>
                                                    <span>100%</span>
                                                </div>
                                            </div>
                                        )}
                                    </div>

                                    {/* Prior period benchmark comparison footer */}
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

            {/* Additional Secondary Metrics Section (Cleanly organized, never cluttering top 5) */}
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
                                <p className="text-[11px] text-muted-foreground">
                                    Detailed breakdowns and secondary operational metrics
                                </p>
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

            {/* Filter Section - CRM styled with top accent line and interactive preset pills */}
            {hasFilterChoices && (
                <section className="report-no-print relative mb-6 overflow-hidden rounded-2xl border border-border bg-card p-4 shadow-xs lg:p-5">
                    <span className={`absolute inset-x-0 top-0 h-1 ${gradBar}`} aria-hidden="true" />
                    <div className="mb-3 flex flex-wrap items-center justify-between gap-3">
                        <div className="flex items-center gap-2">
                            <div className={`flex size-8 items-center justify-center rounded-lg ${gradSoft}`}>
                                <Filter className="size-4" />
                            </div>
                            <h2 className="text-xs font-bold uppercase tracking-wider text-foreground">
                                Report Filters & Controls
                            </h2>
                        </div>
                        <div className="flex items-center gap-2">
                            <button
                                type="button"
                                onClick={() => router.get(`/reports/${report.key}`, {}, { preserveScroll: true })}
                                className="inline-flex items-center gap-1 rounded-lg px-2.5 py-1 text-xs font-semibold text-muted-foreground transition hover:bg-muted hover:text-foreground"
                            >
                                <RefreshCw className="size-3" />
                                Reset Filters
                            </button>
                        </div>
                    </div>

                    <form
                        onSubmit={(event) => {
                            event.preventDefault();
                            apply(form);
                        }}
                        className="space-y-4"
                    >
                        {/* Quick Period Presets Strip */}
                        {uses('period') && presets.length > 0 && (
                            <div className="space-y-3 border-b border-border/60 pb-3.5">
                                <div className="flex flex-wrap items-center justify-between gap-2">
                                    <span className="text-[11px] font-bold uppercase tracking-wider text-muted-foreground">
                                        Period Preset
                                    </span>
                                    <div className="flex flex-wrap items-center gap-2 text-xs">
                                        <span className="font-medium text-muted-foreground">Custom Range:</span>
                                        <input
                                            type="date"
                                            aria-label="Start date"
                                            className={`${field} h-8 w-34`}
                                            value={form.from ?? ''}
                                            onChange={(e) => {
                                                const val = e.target.value || null;
                                                setForm((prev) => ({ ...prev, preset: 'custom', from: val }));
                                            }}
                                        />
                                        <span className="text-muted-foreground">to</span>
                                        <input
                                            type="date"
                                            aria-label="End date"
                                            className={`${field} h-8 w-34`}
                                            value={form.to ?? ''}
                                            onChange={(e) => {
                                                const val = e.target.value || null;
                                                setForm((prev) => ({ ...prev, preset: 'custom', to: val }));
                                            }}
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
                                    {presets.map((p) => {
                                        const active = form.preset === p.value;
                                        return (
                                            <button
                                                key={p.value}
                                                type="button"
                                                onClick={() => selectPreset(p.value)}
                                                className={`rounded-xl px-3 py-1.5 text-xs font-semibold transition ${
                                                    active
                                                        ? `${gradChip} shadow-xs font-bold`
                                                        : 'border border-border bg-card text-muted-foreground hover:bg-muted/70 hover:text-foreground'
                                                }`}
                                            >
                                                {p.label}
                                            </button>
                                        );
                                    })}
                                </div>
                            </div>
                        )}

                        {/* Dropdown Filters Grid */}
                        <div className="grid grid-cols-1 gap-3 sm:grid-cols-2 md:grid-cols-3 lg:grid-cols-4 xl:grid-cols-5">
                            {uses('date') && (
                                <div className="col-span-full space-y-2 border-b border-border/60 pb-3">
                                    <span className="text-[11px] font-bold uppercase tracking-wider text-muted-foreground">
                                        Target Date
                                    </span>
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
                                                    if (val) {
                                                        apply(next);
                                                    }
                                                }}
                                            />
                                        </label>
                                    </div>
                                </div>
                            )}
                            {uses('unit') && options.units.length > 0 && select('unit_id', 'Department', options.units)}
                            {uses('project') && options.projects.length > 0 && select('project_id', 'Project', options.projects)}
                            {uses('user') && options.users.length > 0 && select('user_id', 'Person / Assignee', options.users)}
                            {uses('task_status') && (options.task_statuses?.length ?? 0) > 0 && selectString('task_status', 'Task Status', options.task_statuses!)}
                            {uses('ticket_priority') && (options.ticket_priorities?.length ?? 0) > 0 && selectString('ticket_priority', 'Ticket Priority', options.ticket_priorities!)}
                            {uses('ticket_status') && (options.ticket_statuses?.length ?? 0) > 0 && selectString('ticket_status', 'Ticket Status', options.ticket_statuses!)}
                            {uses('ticket_category') && (options.ticket_categories?.length ?? 0) > 0 && select('ticket_category_id', 'Ticket Category', options.ticket_categories!)}
                            {uses('workflow_area') && (options.workflow_areas?.length ?? 0) > 0 && selectString('workflow_area', 'Workflow Area', options.workflow_areas!)}
                            {uses('meeting_status') && (options.meeting_statuses?.length ?? 0) > 0 && selectString('meeting_status', 'Meeting Status', options.meeting_statuses!)}
                            {uses('meeting_type') && (options.meeting_types?.length ?? 0) > 0 && selectString('meeting_type', 'Meeting Type', options.meeting_types!)}
                            {uses('action_item_status') && (options.action_item_statuses?.length ?? 0) > 0 && selectString('action_item_status', 'Action Item Status', options.action_item_statuses!)}
                            {uses('commitment_status') && (options.commitment_statuses?.length ?? 0) > 0 && selectString('commitment_status', 'Commitment Status', options.commitment_statuses!)}
                            {uses('carry_over_status') && (options.carry_over_statuses?.length ?? 0) > 0 && selectString('carry_over_status', 'Carry-Over Status', options.carry_over_statuses!)}
                            {uses('delivery_health') && (options.delivery_healths?.length ?? 0) > 0 && selectString('delivery_health', 'Delivery Health', options.delivery_healths!)}
                            {uses('milestone_status') && (options.milestone_statuses?.length ?? 0) > 0 && selectString('milestone_status', 'Milestone Status', options.milestone_statuses!)}
                            {uses('milestone_outcome') && (options.milestone_outcomes?.length ?? 0) > 0 && selectString('milestone_outcome', 'Milestone Outcome', options.milestone_outcomes!)}
                            {uses('pipeline_stage') && (options.pipeline_stages?.length ?? 0) > 0 && select('pipeline_stage_id', 'Pipeline Stage', options.pipeline_stages!)}
                            {uses('deal_status') && (options.deal_statuses?.length ?? 0) > 0 && selectString('deal_status', 'Deal Status', options.deal_statuses!)}
                            {uses('lead_source') && (options.lead_sources?.length ?? 0) > 0 && select('lead_source_id', 'Lead Source', options.lead_sources!)}
                            {uses('organization') && (options.organizations?.length ?? 0) > 0 && select('organization_id', 'Organization', options.organizations!)}
                            {uses('school_stage') && (options.school_stages?.length ?? 0) > 0 && selectString('school_stage', 'Onboarding Stage', options.school_stages!)}
                            {uses('school_status') && (options.school_statuses?.length ?? 0) > 0 && selectString('school_status', 'School Status', options.school_statuses!)}
                            {uses('kyc_status') && (options.kyc_statuses?.length ?? 0) > 0 && selectString('kyc_status', 'KYC Status', options.kyc_statuses!)}
                            {uses('school_type') && (options.school_types?.length ?? 0) > 0 && select('school_type_id', 'School Type', options.school_types!)}
                            {uses('checklist_status') && (options.checklist_statuses?.length ?? 0) > 0 && selectString('checklist_status', 'Checklist Status', options.checklist_statuses!)}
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
                            {uses('campaign') && (options.campaigns?.length ?? 0) > 0 && select('campaign_id', 'Campaign', options.campaigns!)}
                            {uses('contract_status') && (options.contract_statuses?.length ?? 0) > 0 && selectString('contract_status', 'Contract Status', options.contract_statuses!)}
                            {uses('timesheet_status') && (options.timesheet_statuses?.length ?? 0) > 0 && selectString('timesheet_status', 'Timesheet Status', options.timesheet_statuses!)}
                            {uses('document_status') && (options.document_statuses?.length ?? 0) > 0 && selectString('document_status', 'Document Status', options.document_statuses!)}
                            {uses('confidentiality') && (options.confidentialities?.length ?? 0) > 0 && selectString('confidentiality', 'Confidentiality', options.confidentialities!)}
                            {uses('campaign_status') && (options.campaign_statuses?.length ?? 0) > 0 && selectString('campaign_status', 'Campaign Status', options.campaign_statuses!)}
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
                                <h2 className="text-base font-bold text-foreground">
                                    Analytics & Visual Distribution
                                </h2>
                                <p className="text-xs text-muted-foreground">
                                    Switch interactive graph modes (Bars, Column Histogram, Donut Share, or Trend Curve)
                                </p>
                            </div>
                        </div>

                        {/* Global View Mode Switcher and Chart Count */}
                        <div className="flex flex-wrap items-center gap-2">
                            <div className="flex items-center gap-1 rounded-xl border border-border bg-card p-1 shadow-2xs">
                                <span className="px-2 text-[10px] font-bold uppercase tracking-wider text-muted-foreground">
                                    View Mode:
                                </span>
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
                                                active
                                                    ? 'bg-linear-to-r from-[#0057C6] to-[#4DA3FF] text-white shadow-xs font-bold'
                                                    : 'text-muted-foreground hover:bg-muted/70 hover:text-foreground'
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
                <nav
                    aria-label="Report sections"
                    className="report-no-print mb-6 flex flex-wrap items-center gap-1.5 rounded-2xl border border-border bg-card p-3 text-xs shadow-xs"
                >
                    <span className="px-2 text-[11px] font-bold uppercase tracking-wider text-muted-foreground">
                        Jump to section:
                    </span>
                    {result.sections.map((section, idx) => (
                        <a
                            key={idx}
                            href={`#section-${idx}`}
                            className="rounded-lg px-2.5 py-1 font-semibold text-foreground transition hover:bg-muted"
                        >
                            {section.title}
                            <span className="ml-1 text-[10px] text-muted-foreground">({section.rowCount})</span>
                        </a>
                    ))}
                </nav>
            )}

            {/* Detailed Data Sections (Yajra Tables in CRM Card Containers) */}
            <div className="space-y-6">
                {result.sections.map((section, index) => {
                    const shownAsChart = report.key === 'performance-reviews' && charts.some((chart) => chart.title === section.title);

                    if (shownAsChart || (report.key === 'performance-reviews' && section.rowCount === 0)) {
                        return null;
                    }

                    const columns: YajraColumn[] = section.columns.map((column) => ({
                        data: column.key,
                        title: column.label,
                        className: column.align === 'right' ? 'text-right' : undefined,
                        reportCell: true,
                    }));
                    const query = new URLSearchParams({ ...params(filters), section: String(index) });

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
                                        {section.description && (
                                            <p className="mt-0.5 text-xs text-muted-foreground">{section.description}</p>
                                        )}
                                    </div>
                                </div>
                                <div className="flex items-center gap-2">
                                    <Badge variant="outline" className="border-border bg-muted/40 font-semibold text-muted-foreground">
                                        {section.rowCount} {section.rowCount === 1 ? 'record' : 'records'}
                                    </Badge>
                                    {can.export && section.rowCount > 0 && (
                                        <a
                                            href={`/reports/${report.key}/export?${new URLSearchParams({ ...params(filters), section: String(index) }).toString()}`}
                                            className="report-no-print inline-flex items-center gap-1.5 rounded-lg border border-border bg-card px-2.5 py-1 text-xs font-semibold text-muted-foreground shadow-2xs transition hover:bg-muted hover:text-foreground"
                                            title={`Export only ${section.title} to CSV`}
                                        >
                                            <Download className="size-3" />
                                            Export Table (CSV)
                                        </a>
                                    )}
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
                                            controls="paging"
                                            emptyMessage={section.empty}
                                            itemsLabel="records"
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
                        <div
                            key={index}
                            className="flex items-start gap-2.5 rounded-xl border border-border/60 bg-muted/30 p-3 text-xs text-muted-foreground"
                        >
                            <Info className="mt-0.5 size-4 shrink-0 text-primary" />
                            <span>{note}</span>
                        </div>
                    ))}
                </div>
            )}
        </>
    );
}

ReportShow.layout = (page: ReactNode) => <AppLayout>{page}</AppLayout>;
