import { Head, Link, router } from '@inertiajs/react';
import { useEffect, useState, type ReactNode } from 'react';
import PageHeader from '../../components/common/page-header';
import AppLayout from '../../layouts/app-layout';

type Cell = string | number | null | { text: string; href: string };
type Column = { key: string; label: string; align: 'left' | 'right' };
type Section = {
    title: string;
    description: string | null;
    columns: Column[];
    rows: Record<string, Cell>[];
    truncated: boolean;
    empty: string;
};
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
    result: { cards: Card[]; sections: Section[]; notes: string[] };
    can: { export: boolean };
};

const tones: Record<Card['tone'], string> = {
    neutral: 'border-slate-200 bg-white',
    good: 'border-emerald-200 bg-emerald-50',
    warn: 'border-amber-200 bg-amber-50',
    bad: 'border-rose-200 bg-rose-50',
};

const field = 'rounded-xl border border-slate-300 bg-white px-3 py-2 text-sm text-slate-900 focus:border-slate-500 focus:outline-none';

function renderCell(cell: Cell) {
    if (cell !== null && typeof cell === 'object') {
        return (
            <Link href={cell.href} className="font-medium text-indigo-700 hover:underline">
                {cell.text}
            </Link>
        );
    }

    return cell === null || cell === '' ? '—' : String(cell);
}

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

    const apply = () => router.get(`/reports/${report.key}`, params(form), { preserveScroll: true });
    const exportUrl = `/reports/${report.key}/export?${new URLSearchParams(params(filters)).toString()}`;

    const select = (name: 'unit_id' | 'project_id' | 'user_id', label: string, list: Option[]) => (
        <label className="flex flex-col gap-1 text-xs font-medium text-slate-600">
            {label}
            <select
                className={field}
                value={form[name] ?? ''}
                onChange={(e) => setForm({ ...form, [name]: e.target.value === '' ? null : Number(e.target.value) })}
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

    return (
        <>
            <Head title={report.title} />
            <style>{`@media print { nav[aria-label="Main"], aside, .report-no-print { display: none !important; } }`}</style>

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
                            <a href={exportUrl} className="rounded-xl bg-slate-900 px-3 py-2 text-sm font-medium text-white hover:bg-slate-800">
                                Export CSV
                            </a>
                        )}
                    </div>
                }
            />

            {report.filters.length > 0 && (
                <form
                    className="report-no-print mb-6 flex flex-wrap items-end gap-3 rounded-2xl border border-slate-200 bg-white p-4"
                    onSubmit={(e) => {
                        e.preventDefault();
                        apply();
                    }}
                >
                    {uses('period') && (
                        <>
                            <label className="flex flex-col gap-1 text-xs font-medium text-slate-600">
                                Period
                                <select className={field} value={form.preset} onChange={(e) => setForm({ ...form, preset: e.target.value })}>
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
                                        <input type="date" className={field} value={form.from ?? ''} onChange={(e) => setForm({ ...form, from: e.target.value || null })} />
                                    </label>
                                    <label className="flex flex-col gap-1 text-xs font-medium text-slate-600">
                                        To
                                        <input type="date" className={field} value={form.to ?? ''} onChange={(e) => setForm({ ...form, to: e.target.value || null })} />
                                    </label>
                                </>
                            )}
                        </>
                    )}
                    {uses('date') && (
                        <label className="flex flex-col gap-1 text-xs font-medium text-slate-600">
                            Date
                            <input type="date" className={field} value={form.date ?? ''} onChange={(e) => setForm({ ...form, date: e.target.value || null })} />
                        </label>
                    )}
                    {uses('unit') && options.units.length > 0 && select('unit_id', 'Department', options.units)}
                    {uses('project') && options.projects.length > 0 && select('project_id', 'Project', options.projects)}
                    {uses('user') && options.users.length > 0 && select('user_id', 'Person', options.users)}
                    <button type="submit" className="rounded-xl bg-indigo-600 px-4 py-2 text-sm font-medium text-white hover:bg-indigo-500">
                        Apply
                    </button>
                </form>
            )}

            <p className="mb-4 text-xs text-slate-500">
                {periodLabel ? `${periodLabel} · ` : ''}Generated {generatedAt}
            </p>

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

            {result.sections.map((section, index) => (
                <section key={`${section.title}-${index}`} className="mb-8">
                    <h2 className="text-base font-semibold text-slate-900">{section.title}</h2>
                    {section.description && <p className="mb-2 mt-1 text-sm text-slate-500">{section.description}</p>}
                    <div className="mt-2 overflow-x-auto rounded-2xl border border-slate-200 bg-white">
                        {section.rows.length === 0 ? (
                            <p className="p-4 text-sm text-slate-500">{section.empty}</p>
                        ) : (
                            <table className="min-w-full divide-y divide-slate-200 text-sm">
                                <thead className="bg-slate-50">
                                    <tr>
                                        {section.columns.map((column) => (
                                            <th
                                                key={column.key}
                                                className={`whitespace-nowrap px-3 py-2 text-xs font-semibold uppercase tracking-wide text-slate-500 ${column.align === 'right' ? 'text-right' : 'text-left'}`}
                                            >
                                                {column.label}
                                            </th>
                                        ))}
                                    </tr>
                                </thead>
                                <tbody className="divide-y divide-slate-100">
                                    {section.rows.map((row, rowIndex) => (
                                        <tr key={rowIndex} className="hover:bg-slate-50">
                                            {section.columns.map((column) => (
                                                <td key={column.key} className={`px-3 py-2 text-slate-800 ${column.align === 'right' ? 'text-right tabular-nums' : 'text-left'}`}>
                                                    {renderCell(row[column.key] ?? null)}
                                                </td>
                                            ))}
                                        </tr>
                                    ))}
                                </tbody>
                            </table>
                        )}
                    </div>
                    {section.truncated && (
                        <p className="mt-1 text-xs text-amber-700">Showing the first {section.rows.length} rows. Narrow the filters or export to see more.</p>
                    )}
                </section>
            ))}

            {result.notes.map((note, index) => (
                <p key={index} className="mb-2 text-xs text-slate-500">
                    {note}
                </p>
            ))}
        </>
    );
}

ReportShow.layout = (page: ReactNode) => <AppLayout>{page}</AppLayout>;
