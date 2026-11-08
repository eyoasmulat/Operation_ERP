import { router, usePage } from '@inertiajs/react';
import { Download, X } from 'lucide-react';
import { FilterSelect } from '../../components/common/filter-select';
import YajraTable, { type YajraColumn } from '../../components/common/yajra-table';
import PerformancePage from '../../components/performance/performance-page';
import { ProgressRow } from '../../components/performance/progress-row';
import { reviewStatusLabel } from '../../components/performance/review-status';
import { StatCard, StatGrid } from '../../components/performance/stat-card';
import { Button } from '../../components/shadcn/button';
import type { Option } from '../../types/performance';

type Summary = {
    total: number;
    by_status: Record<string, number>;
    completion_rate: number | null;
    overdue: { self_assessment: number; manager_assessment: number; approval: number };
    rating_distribution: Record<string, number> | null;
    rating_distribution_hidden: boolean;
    goals: { agreed: number; achieved: number; partially_achieved: number; missed: number; overdue: number };
    development: { plans: Record<string, number>; recommendations: Record<string, number> };
    feedback_given: number;
    units: { unit: string; total: number; released: number; overdue: number }[];
};
type Props = {
    filters: { cycle_id?: string; unit_id?: string; status?: string };
    summary: Summary;
    options: { cycles: Option[]; units: Option[]; statuses: string[] };
    export_limit: number;
    rating_labels: Record<string, string>;
};

const unitColumns: YajraColumn[] = [
    { data: 'unit', title: 'Unit', searchable: false, orderable: false },
    { data: 'total', title: 'Reviews', searchable: false, orderable: false },
    { data: 'released', title: 'Released', searchable: false, orderable: false },
    { data: 'overdue', title: 'Overdue', searchable: false, orderable: false },
];

const Panel = ({ title, children }: { title: string; children: React.ReactNode }) => (
    <section className="rounded-2xl border border-border bg-card p-6">
        <h2 className="mb-4 text-lg font-bold text-foreground">{title}</h2>
        {children}
    </section>
);

const Line = ({ label, value }: { label: string; value: string | number }) => (
    <li className="flex items-center justify-between rounded-lg bg-muted/60 px-4 py-2.5 text-sm">
        <span>{label}</span>
        <strong className="font-bold">{value}</strong>
    </li>
);

const words = (value: string) => value.replace(/_/g, ' ').replace(/^./, (c) => c.toUpperCase());

export default function Reports() {
    const { filters, summary, options, export_limit, rating_labels } = usePage<Props>().props;
    const current = { cycle_id: filters.cycle_id ?? '', unit_id: filters.unit_id ?? '', status: filters.status ?? '' };

    // The page filters are applied as soon as they change; the unit table reads the same filters.
    const apply = (changes: Partial<typeof current>) => {
        const next = Object.fromEntries(Object.entries({ ...current, ...changes }).filter(([, v]) => v !== ''));
        router.get('/performance/reports', next, { preserveScroll: true, preserveState: true });
    };

    const params = Object.fromEntries(Object.entries(current).filter(([, v]) => v !== '')) as Record<string, string>;
    const query = new URLSearchParams(params).toString();
    const overdueStages = summary.overdue.self_assessment + summary.overdue.manager_assessment + summary.overdue.approval;
    const statusEntries = Object.entries(summary.by_status);
    const ratings = summary.rating_distribution ? Object.entries(summary.rating_distribution) : [];
    const ratingMax = Math.max(1, ...ratings.map(([, n]) => n));

    const hasActiveFilters = Boolean(current.cycle_id || current.unit_id || current.status);
    const clearFilters = () => apply({ cycle_id: '', unit_id: '', status: '' });

    const reportToolbar = (
        <div className="flex items-center gap-2">
            <Button asChild variant="outline" size="sm" className="h-9 rounded-lg text-xs font-semibold">
                <a href={`/performance/reports/export${query ? `?${query}` : ''}`}>
                    <Download className="mr-1 size-3.5" /> Export Report CSV
                </a>
            </Button>
        </div>
    );

    return (
        <PerformancePage
            section="reports"
            title="Performance report"
            description="Progress and outcomes in aggregate. No ranking of people and no score built from counts."
            actions={
                <Button asChild variant="outline">
                    <a href={`/performance/reports/export${query ? `?${query}` : ''}`}>
                        <Download aria-hidden /> Export CSV
                    </a>
                </Button>
            }
        >
            <div className="filter-panel flex flex-wrap items-center gap-2" role="group" aria-label="Report filters">
                <FilterSelect label="Cycle" value={current.cycle_id} onChange={(v) => apply({ cycle_id: v })} options={options.cycles} className="w-full min-w-56 sm:w-auto sm:flex-1" />
                <FilterSelect label="Unit" value={current.unit_id} onChange={(v) => apply({ unit_id: v })} options={options.units} />
                <FilterSelect label="Status" value={current.status} onChange={(v) => apply({ status: v })} options={options.statuses.map((s) => ({ value: s, label: reviewStatusLabel(s) }))} />
                {hasActiveFilters && (
                    <Button variant="ghost" size="sm" onClick={clearFilters} className="h-9 rounded-lg text-xs text-muted-foreground hover:text-foreground">
                        <X className="mr-1 size-3.5" /> Clear
                    </Button>
                )}
            </div>

            <StatGrid>
                <StatCard label="Reviews" value={summary.total} />
                <StatCard label="Completion" value={summary.completion_rate === null ? '—' : `${summary.completion_rate}%`} />
                <StatCard label="Overdue stages" value={overdueStages} />
                <StatCard label="Feedback given" value={summary.feedback_given} />
            </StatGrid>

            <div className="grid items-start gap-5 lg:grid-cols-2">
                <Panel title="Reviews by status">
                    {statusEntries.length === 0 ? (
                        <p className="text-sm text-muted-foreground">No reviews match.</p>
                    ) : (
                        <div className="space-y-3">
                            {statusEntries.map(([status, count]) => (
                                <ProgressRow key={status} label={reviewStatusLabel(status)} value={count} total={summary.total} />
                            ))}
                        </div>
                    )}
                    <p className="mt-4 text-xs text-muted-foreground">
                        Overdue: self-assessment {summary.overdue.self_assessment} · manager {summary.overdue.manager_assessment} · approval {summary.overdue.approval}
                    </p>
                </Panel>

                <Panel title="Rating distribution (released)">
                    {summary.rating_distribution ? (
                        <div className="space-y-3">
                            {ratings.map(([rating, count]) => (
                                <ProgressRow key={rating} label={`${rating} · ${rating_labels[rating] ?? 'Rating'}`} value={count} total={ratingMax} display={String(count)} />
                            ))}
                        </div>
                    ) : (
                        <p className="text-sm text-muted-foreground">{summary.rating_distribution_hidden ? 'Hidden: too few released reviews to show a distribution without pointing at individuals.' : 'No released reviews yet.'}</p>
                    )}
                    {summary.rating_distribution && <p className="mt-4 text-xs text-muted-foreground">Hidden for groups under 3 people.</p>}
                </Panel>
            </div>

            <YajraTable
                ajaxUrl="/performance/reports/units"
                columns={unitColumns}
                order={null}
                params={params}
                toolbar={reportToolbar}
                variant="table"
                itemsLabel="units"
                searchPlaceholder="Search organizational units"
                emptyMessage="No units to show."
            />

            <div className="grid items-start gap-5 lg:grid-cols-2">
                <Panel title="Goals">
                    <ul className="space-y-2">
                        <Line label="Agreed" value={summary.goals.agreed} />
                        <Line label="Achieved" value={summary.goals.achieved} />
                        <Line label="Partially achieved" value={summary.goals.partially_achieved} />
                        <Line label="Missed" value={summary.goals.missed} />
                        <Line label="Overdue" value={summary.goals.overdue} />
                    </ul>
                </Panel>
                <Panel title="Development">
                    <ul className="space-y-2">
                        {Object.entries(summary.development.plans).map(([s, n]) => (
                            <Line key={`plan-${s}`} label={`Plans · ${words(s)}`} value={n} />
                        ))}
                        {Object.entries(summary.development.recommendations).map(([s, n]) => (
                            <Line key={`rec-${s}`} label={`Training recommendations · ${words(s)}`} value={n} />
                        ))}
                        {Object.keys(summary.development.plans).length + Object.keys(summary.development.recommendations).length === 0 && <li className="text-sm text-muted-foreground">Nothing to show yet.</li>}
                    </ul>
                </Panel>
            </div>

            <p className="text-xs text-muted-foreground">Exports are limited to {export_limit.toLocaleString()} reviews and contain no comments or narrative text.</p>
        </PerformancePage>
    );
}
