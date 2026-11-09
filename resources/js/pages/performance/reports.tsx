import { router, usePage } from '@inertiajs/react';
import { Download } from 'lucide-react';
import { FilterSelect } from '@/components/common/filter-select';
import YajraTable, { type YajraColumn } from '@/components/common/yajra-table';
import PerformancePage from '@/components/performance/performance-page';
import { ColumnBars, GroupedBars, HorizontalBars, type ChartPoint } from '@/components/performance/report-charts';
import { reviewStatusLabel } from '@/components/performance/review-status';
import { StatCard, StatGrid } from '@/components/performance/stat-card';
import { Button } from '@/components/shadcn/button';
import type { Option } from '@/types/performance';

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

const words = (value: string) => value.replace(/_/g, ' ').replace(/^./, (c) => c.toUpperCase());

/** Workflow order. Cancelled is last because it has left the review, not because it is a later stage. */
const STATUS_ORDER = ['draft', 'self_assessment', 'manager_assessment', 'returned', 'pending_approval', 'approved', 'released', 'cancelled'];

const STATUS_COLOR: Record<string, string> = {
    draft: '#8aa4cf',
    self_assessment: '#f59e0b',
    manager_assessment: '#0057C6',
    returned: '#d97706',
    pending_approval: '#7c5cff',
    approved: '#4f46e5',
    released: '#0f9d6b',
    cancelled: '#94a3b8',
};

const RATING_COLOR: Record<string, string> = {
    '1': '#d92d20',
    '2': '#f59e0b',
    '3': '#0057C6',
    '4': '#0f9d6b',
    '5': '#047857',
};

const GOAL_POINTS: { key: keyof Summary['goals']; label: string; color: string }[] = [
    { key: 'achieved', label: 'Achieved', color: '#0f9d6b' },
    { key: 'partially_achieved', label: 'Partially achieved', color: '#f59e0b' },
    { key: 'missed', label: 'Missed', color: '#d92d20' },
    { key: 'overdue', label: 'Overdue', color: '#b42318' },
];

const UNIT_SERIES = [
    { key: 'released', label: 'Released', color: '#0f9d6b' },
    { key: 'overdue', label: 'Overdue', color: '#d92d20' },
];

const statusPoints = (byStatus: Record<string, number>): ChartPoint[] =>
    Object.entries(byStatus)
        .sort(([a], [b]) => {
            const ai = STATUS_ORDER.indexOf(a);
            const bi = STATUS_ORDER.indexOf(b);

            return (ai === -1 ? STATUS_ORDER.length : ai) - (bi === -1 ? STATUS_ORDER.length : bi);
        })
        .map(([status, count]) => ({ key: status, label: reviewStatusLabel(status), value: count, color: STATUS_COLOR[status] ?? '#0057C6' }));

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
    const statuses = statusPoints(summary.by_status);
    const ratings: ChartPoint[] = summary.rating_distribution
        ? ['1', '2', '3', '4', '5'].map((rating) => ({
              key: rating,
              label: rating_labels[rating] ?? 'Rating',
              value: summary.rating_distribution?.[rating] ?? 0,
              color: RATING_COLOR[rating],
          }))
        : [];
    const overduePoints: ChartPoint[] = [
        { key: 'self_assessment', label: 'Self-assessment', value: summary.overdue.self_assessment, color: '#d92d20' },
        { key: 'manager_assessment', label: 'Manager assessment', value: summary.overdue.manager_assessment, color: '#d92d20' },
        { key: 'approval', label: 'Approval', value: summary.overdue.approval, color: '#d92d20' },
    ];
    const goalPoints: ChartPoint[] = GOAL_POINTS.map((goal) => ({ key: goal.key, label: goal.label, value: summary.goals[goal.key], color: goal.color }));
    const planPoints: ChartPoint[] = Object.entries(summary.development.plans).map(([status, count], index) => ({
        key: status,
        label: words(status),
        value: count,
        color: ['#0057C6', '#0f9d6b', '#f59e0b', '#7c5cff', '#8aa4cf'][index % 5],
    }));
    const recommendationPoints: ChartPoint[] = Object.entries(summary.development.recommendations).map(([status, count], index) => ({
        key: status,
        label: words(status),
        value: count,
        color: ['#4f46e5', '#0f9d6b', '#f59e0b', '#7c5cff', '#8aa4cf'][index % 5],
    }));
    const unitRows = summary.units.map((unit) => ({
        key: unit.unit,
        label: unit.unit,
        values: { released: unit.released, overdue: unit.overdue },
    }));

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
            <div className="flex flex-wrap items-center gap-2" role="group" aria-label="Report filters">
                <FilterSelect label="Cycle" value={current.cycle_id} onChange={(v) => apply({ cycle_id: v })} options={options.cycles} className="w-full min-w-56 sm:w-auto sm:flex-1" />
                <FilterSelect label="Unit" value={current.unit_id} onChange={(v) => apply({ unit_id: v })} options={options.units} />
                <FilterSelect label="Status" value={current.status} onChange={(v) => apply({ status: v })} options={options.statuses.map((s) => ({ value: s, label: reviewStatusLabel(s) }))} />
            </div>

            <StatGrid>
                <StatCard label="Reviews" value={summary.total} />
                <StatCard label="Completion" value={summary.completion_rate === null ? '—' : `${summary.completion_rate}%`} />
                <StatCard label="Overdue stages" value={overdueStages} />
                <StatCard label="Feedback given" value={summary.feedback_given} />
            </StatGrid>

            <div className="grid items-start gap-5 lg:grid-cols-2">
                <Panel title="Reviews by status">
                    {statuses.length === 0 ? <p className="text-sm text-muted-foreground">No reviews match.</p> : <HorizontalBars points={statuses} />}
                </Panel>

                <Panel title="Overdue stages">
                    <HorizontalBars points={overduePoints} />
                </Panel>

                <Panel title="Rating distribution (released)">
                    {ratings.length > 0 ? (
                        <ColumnBars points={ratings} />
                    ) : (
                        <p className="text-sm text-muted-foreground">{summary.rating_distribution_hidden ? 'Hidden: too few released reviews to show a distribution without pointing at individuals.' : 'No released reviews yet.'}</p>
                    )}
                    {ratings.length > 0 && <p className="mt-4 text-xs text-muted-foreground">Hidden for groups under 3 people. Every score from 1 to 5 is shown, including zeros.</p>}
                </Panel>

                <Panel title="Goals">
                    <p className="mb-4 text-sm text-muted-foreground">
                        Agreed <strong className="font-bold text-foreground">{summary.goals.agreed}</strong>
                    </p>
                    <HorizontalBars points={goalPoints} />
                </Panel>
            </div>

            <Panel title="Reviews by department">
                {unitRows.length === 0 ? <p className="text-sm text-muted-foreground">No units to show.</p> : <GroupedBars rows={unitRows} series={UNIT_SERIES} />}
                <p className="mt-4 text-xs text-muted-foreground">Departments stay in name order. Released and overdue are counts, not a ranking.</p>
            </Panel>

            <YajraTable ajaxUrl="/performance/reports/units" columns={unitColumns} order={null} params={params} variant="cards" controls="paging" itemsLabel="units" emptyMessage="No units to show." />

            <div className="grid items-start gap-5 lg:grid-cols-2">
                <Panel title="Development plans">
                    {planPoints.length === 0 ? <p className="text-sm text-muted-foreground">Nothing to show yet.</p> : <HorizontalBars points={planPoints} />}
                </Panel>
                <Panel title="Training recommendations">
                    {recommendationPoints.length === 0 ? <p className="text-sm text-muted-foreground">Nothing to show yet.</p> : <HorizontalBars points={recommendationPoints} />}
                </Panel>
            </div>

            <p className="text-xs text-muted-foreground">Exports are limited to {export_limit.toLocaleString()} reviews and contain no comments or narrative text.</p>
        </PerformancePage>
    );
}
