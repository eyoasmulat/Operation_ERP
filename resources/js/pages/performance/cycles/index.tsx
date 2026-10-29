import { Link, usePage } from '@inertiajs/react';
import { Plus } from 'lucide-react';
import YajraTable, { type YajraColumn } from '@/components/common/yajra-table';
import PerformancePage from '@/components/performance/performance-page';
import { StatCard, StatGrid } from '@/components/performance/stat-card';
import { Button } from '@/components/shadcn/button';

type Props = {
    can: { manage: boolean };
    stats: { cycles: number; open: number; draft: number; employees_in_open: number };
};

const columns: YajraColumn[] = [
    { data: 'name', title: 'Cycle', searchable: false, orderable: false },
    { data: 'period', title: 'Period', searchable: false, orderable: false },
    { data: 'status', title: 'Status', searchable: false, orderable: false },
    { data: 'progress', title: 'Progress', searchable: false, orderable: false },
    { data: 'due', title: 'Deadlines', searchable: false, orderable: false },
];

export default function Cycles() {
    const { can, stats } = usePage<Props>().props;

    return (
        <PerformancePage
            section="cycles"
            crumb="Cycles"
            title="Review cycles"
            description="A cycle is a review period with its own deadlines, participants and criteria."
            actions={
                <>
                    {can.manage && (
                        <Button asChild variant="outline">
                            <Link href="/performance/criteria">Criteria</Link>
                        </Button>
                    )}
                    {can.manage && (
                        <Button asChild>
                            <Link href="/performance/cycles/create">
                                <Plus aria-hidden /> New cycle
                            </Link>
                        </Button>
                    )}
                </>
            }
        >
            <StatGrid>
                <StatCard label="Cycles" value={stats.cycles} />
                <StatCard label="Open" value={stats.open} />
                <StatCard label="Draft" value={stats.draft} />
                <StatCard label="Employees in open cycle" value={stats.employees_in_open} />
            </StatGrid>

            <YajraTable ajaxUrl="/performance/cycles/data" columns={columns} order={null} variant="cards" controls="paging" itemsLabel="cycles" emptyMessage="No cycles yet. Create one to start reviewing." />
        </PerformancePage>
    );
}
