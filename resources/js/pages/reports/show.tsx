import { Head, Link, router } from '@inertiajs/react';
import { useEffect, useState, type ReactNode } from 'react';
import PageHeader from '../../components/common/page-header';
import YajraTable, { type YajraColumn } from '../../components/common/yajra-table';
import { ReportBars, ReportColumnChart, ReportDonut, ReportGroupedBars, ReportSeriesBars, type ReportPoint } from '../../components/reports/report-charts';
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
type Chart = { title: string; kind: 'column' | 'donut' | 'bar' | 'grouped' | 'series'; valueLabel: string | null; points: ReportPoint[]; groups?: ChartGroup[]; series?: [string, string] | ChartSeries[] };

const groupedLabels = (series: Chart['series']): [string, string] | undefined =>
    series && series.length === 2 && typeof series[0] === 'string' && typeof series[1] === 'string' ? [series[0], series[1]] : undefined;
type Card = { label: string; value: string | number; hint: string | null; tone: 'neutral' | 'good' | 'warn' | 'bad' };
type Option = { value: number; label: string };
type Filters = {
    preset: string;
    from: string | null;
    to: string | null;
    date: string | null;
    unit_id: number | null;
    project_id: number | null;
    user_id: number | null;
};

type Props = {
    report: { key: string; title: string; description: string; group: string; filters: string[] };
    filters: Filters;
    presets: { value: string; label: string }[];
    options: { units: Option[]; projects: Option[]; users: Option[] };
    periodLabel: string | null;
    generatedAt: string;
    result: { cards: Card[]; charts: Chart[]; sections: Section[]; notes: string[] };
    can: { export: boolean };
};

const tones: Record<Card['tone'], string> = {
    neutral: 'border-slate-200 bg-white',
    good: 'border-emerald-200 bg-emerald-50',
    warn: 'border-amber-200 bg-amber-50',
    bad: 'border-rose-200 bg-rose-50',
};

const field = 'rounded-xl border border-slate-300 bg-white px-3 py-2 text-sm text-slate-900 focus:border-slate-500 focus:outline-none';

export default function ReportShow({ report, filters, presets, options, periodLabel, generatedAt, result, can }: Props) {
    const [form, setForm] = useState<Filters>(filters);

    useEffect(() => setForm(filters), [filters]);

    const uses = (name: string) => report.filters.includes(name);

    const params = (source: Filters): Record<string, string> => {
        const out: Record<string, string> = {};

        if (uses('period')) {
            out.preset = source.preset;

            if (source.preset === 'custom') {
                if (source.from) out.from = source.from;
                if (source.to) out.to = source.to;
            }
        }

        if (uses('date') && source.date) out.date = source.date;
        if (uses('unit') && source.unit_id) out.unit_id = String(source.unit_id);
        if (uses('project') && source.project_id) out.project_id = String(source.project_id);
        if (uses('user') && source.user_id) out.user_id = String(source.user_id);

        return out;
    };

    const appliesImmediately = report.key === 'overdue-work';
    const apply = (next: Filters) => router.get(`/reports/${report.key}`, params(next), { preserveScroll: true });

    const update = (patch: Partial<Filters>) => {
        const next = { ...form, ...patch };
        setForm(next);

        if (appliesImmediately) {
            apply(next);
        }
    };
    const exportUrl = `/reports/${report.key}/export?${new URLSearchParams(params(filters)).toString()}`;

    const select = (name: 'unit_id' | 'project_id' | 'user_id', label: string, list: Option[]) => (
        <label className="flex flex-col gap-1 text-xs font-medium text-slate-600">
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

    const hasFilterChoices =
        uses('period') ||
        uses('date') ||
        (uses('unit') && options.units.length > 0) ||
        (uses('project') && options.projects.length > 0) ||
        (uses('user') && options.users.length > 0);

    const charts = result.charts ?? [];
    const chartsOnTop = report.key === 'monthly-management' || report.key === 'daily-operations' || report.key === 'weekly-department' || report.key === 'task-completion' || report.key === 'overdue-work' || report.key === 'tickets' || report.key === 'planned-vs-actual' || report.key === 'hr-summary' || report.key === 'performance-reviews';
    const chartGrid = charts.length > 0 && (
        <div className="mb-8">
            {chartsOnTop && <h2 className="mb-3 text-base font-semibold text-slate-900">Overview</h2>}
            <div className="grid gap-4 lg:grid-cols-2">
                {charts.map((chart, index) => (
                    <div
                        key={`${chart.title}-${chart.kind}-${index}`}
                        className={`rounded-2xl border border-slate-200 bg-white p-4 ${(report.key === 'performance-reviews' && (chart.kind === 'column' || chart.kind === 'grouped')) || (report.key === 'hr-summary' && chart.kind === 'series') ? 'lg:col-span-2' : ''}`}
                    >
                        <h2 className="text-sm font-semibold text-slate-900">{chart.title}</h2>
                        {chart.valueLabel && <p className="mt-1 text-xs text-slate-500">{chart.valueLabel}</p>}
                        <div className="mt-3">
                            {chart.kind === 'column' && <ReportColumnChart points={chart.points} />}
                            {chart.kind === 'donut' && <ReportDonut points={chart.points} />}
                            {chart.kind === 'bar' && <ReportBars points={chart.points} />}
                            {chart.kind === 'grouped' && (
                                <ReportGroupedBars
                                    groups={(chart.groups ?? []).map((group) => ({ key: group.key, label: group.label, planned: group.planned ?? 0, delivered: group.delivered ?? 0 }))}
                                    seriesLabels={groupedLabels(chart.series)}
                                />
                            )}
                            {chart.kind === 'series' && <ReportSeriesBars groups={(chart.groups ?? []).map((group) => ({ key: group.key, label: group.label, values: group.values ?? {} }))} series={Array.isArray(chart.series) && typeof chart.series[0] === 'object' ? chart.series : []} />}
                        </div>
                    </div>
                ))}
            </div>
        </div>
    );

    return (
        <>
            <Head title={report.title} />
            <style>{`@media print { nav[aria-label="Main"], aside, .report-no-print, .dt-layout-row:not(.dt-layout-table) { display: none !important; } }`}</style>

            <PageHeader
                title={report.title}
                description={report.description}
                actions={
                    <div className="report-no-print flex flex-wrap items-center gap-2">
                        <Link href="/reports" className="rounded-xl border border-slate-300 bg-white px-3 py-2 text-sm font-medium text-slate-700 hover:bg-slate-50">
                            All reports
                        </Link>
                        <button
                            type="button"
                            onClick={() => window.print()}
                            className="rounded-xl border border-slate-300 bg-white px-3 py-2 text-sm font-medium text-slate-700 hover:bg-slate-50"
                        >
                            Print / PDF
                        </button>
                        {can.export && (
                            <a href={exportUrl} className="rounded-xl bg-[#0057C6] px-3 py-2 text-sm font-medium text-white hover:bg-[#004AAD]">
                                Export CSV
                            </a>
                        )}
                    </div>
                }
            />

            {hasFilterChoices && (
                <form
                    className={`report-no-print mb-6 flex flex-wrap items-end gap-3 rounded-2xl border border-slate-200 bg-white p-4${appliesImmediately ? ' w-fit' : ''}`}
                    onSubmit={(event) => {
                        event.preventDefault();
                        apply(form);
                    }}
                >
                    {uses('period') && (
                        <>
                            <label className="flex flex-col gap-1 text-xs font-medium text-slate-600">
                                Period
                                <select className={field} value={form.preset} onChange={(e) => update({ preset: e.target.value })}>
                                    {presets.map((p) => (
                                        <option key={p.value} value={p.value}>
                                            {p.label}
                                        </option>
                                    ))}
                                </select>
                            </label>
                            {form.preset === 'custom' && (
                                <>
                                    <label className="flex flex-col gap-1 text-xs font-medium text-slate-600">
                                        From
                                        <input type="date" className={field} value={form.from ?? ''} onChange={(e) => update({ from: e.target.value || null })} />
                                    </label>
                                    <label className="flex flex-col gap-1 text-xs font-medium text-slate-600">
                                        To
                                        <input type="date" className={field} value={form.to ?? ''} onChange={(e) => update({ to: e.target.value || null })} />
                                    </label>
                                </>
                            )}
                        </>
                    )}
                    {uses('date') && (
                        <label className="flex flex-col gap-1 text-xs font-medium text-slate-600">
                            Date
                            <input type="date" className={field} value={form.date ?? ''} onChange={(e) => update({ date: e.target.value || null })} />
                        </label>
                    )}
                    {uses('unit') && options.units.length > 0 && select('unit_id', 'Department', options.units)}
                    {uses('project') && options.projects.length > 0 && select('project_id', 'Project', options.projects)}
                    {uses('user') && options.users.length > 0 && select('user_id', 'Person', options.users)}
                    {!appliesImmediately && (
                        <button type="submit" className="rounded-xl bg-[#0057C6] px-4 py-2 text-sm font-medium text-white hover:bg-[#004AAD]">
                            Apply
                        </button>
                    )}
                </form>
            )}

            <p className="mb-4 text-xs text-slate-500">
                {periodLabel ? `${periodLabel} · ` : ''}Generated {generatedAt}
            </p>

            {chartsOnTop && chartGrid}

            {result.cards.length > 0 && (
                <div className="mb-8 grid gap-3 sm:grid-cols-2 lg:grid-cols-3 xl:grid-cols-4">
                    {result.cards.map((card, index) => (
                        <div key={`${card.label}-${index}`} className={`rounded-2xl border p-4 ${tones[card.tone]}`}>
                            <div className="text-xs font-medium uppercase tracking-wide text-slate-500">{card.label}</div>
                            <div className="mt-1 text-2xl font-semibold text-slate-900">{card.value}</div>
                            {card.hint && <div className="mt-1 text-xs text-slate-500">{card.hint}</div>}
                        </div>
                    ))}
                </div>
            )}

            {!chartsOnTop && chartGrid}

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
                    <section key={`${section.title}-${index}`} className="mb-8">
                        <h2 className="text-base font-semibold text-slate-900">{section.title}</h2>
                        {section.description && <p className="mb-2 mt-1 text-sm text-slate-500">{section.description}</p>}
                        <div className="mt-2">
                            {section.rowCount === 0 ? (
                                <p className="rounded-2xl border border-slate-200 bg-white p-4 text-sm text-slate-500">{section.empty}</p>
                            ) : (
                                <YajraTable
                                    ajaxUrl={`/reports/${report.key}/data?${query.toString()}`}
                                    columns={columns}
                                    order={[0, 'asc']}
                                    pageLength={15}
                                    controls="paging"
                                    emptyMessage={section.empty}
                                    itemsLabel="rows"
                                />
                            )}
                        </div>
                        {section.truncated && (
                            <p className="mt-1 text-xs text-amber-700">Showing the first {section.rowCount} rows. Narrow the filters or export to see more.</p>
                        )}
                    </section>
                );
            })}

            {result.notes.map((note, index) => (
                <p key={index} className="mb-2 text-xs text-slate-500">
                    {note}
                </p>
            ))}
        </>
    );
}

ReportShow.layout = (page: ReactNode) => <AppLayout>{page}</AppLayout>;
