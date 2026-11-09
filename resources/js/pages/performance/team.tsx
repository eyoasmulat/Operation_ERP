import { Link, usePage } from '@inertiajs/react';
import YajraTable, { type YajraColumn } from '../../components/common/yajra-table';
import PerformancePage from '../../components/performance/performance-page';
import { StatCard, StatGrid } from '../../components/performance/stat-card';

type Props = {
    stats: { people: number; need_my_assessment: number; overdue: number; without_goals: number };
    awaiting_my_approval: number;
    awaiting_my_review: number;
};

const columns: YajraColumn[] = [
    { data: 'person', title: 'Person', searchable: false, orderable: false },
    { data: 'review', title: 'Current review', searchable: false, orderable: false },
    { data: 'period', title: 'Period', searchable: false, orderable: false },
    { data: 'status', title: 'Status', searchable: false, orderable: false },
    { data: 'goals', title: 'Goals', searchable: false, orderable: false },
    { data: 'actions', title: 'Actions', searchable: false, orderable: false, className: 'text-right w-24' },
];

export default function Team() {
    const { stats, awaiting_my_approval } = usePage<Props>().props;

    return (
        <PerformancePage section="team" title="My team" description="Where each person is in the review process. No ranking and no score: only progress.">
            <StatGrid>
                <StatCard label="People" value={stats.people} />
                <StatCard label="Need my assessment" value={stats.need_my_assessment} />
                <StatCard label="Overdue" value={stats.overdue} />
                <StatCard label="Without goals" value={stats.without_goals} />
            </StatGrid>

            {awaiting_my_approval > 0 && (
                <p className="rounded-xl border border-border bg-card px-4 py-3 text-sm">
                    <strong>{awaiting_my_approval}</strong> {awaiting_my_approval === 1 ? 'review waits' : 'reviews wait'} for your approval.{' '}
                    <Link href="/performance?role=approver" className="font-semibold text-primary hover:underline">
                        Open them
                    </Link>
                </p>
            )}

            <YajraTable
                ajaxUrl="/performance/team/data"
                columns={columns}
                order={null}
                variant="table"
                itemsLabel="people"
                searchPlaceholder="Search team members by name or job title"
                emptyMessage="Nobody reports to you yet."
            />
        </PerformancePage>
    );
}
