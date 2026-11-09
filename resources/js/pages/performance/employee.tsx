import { Link, usePage } from '@inertiajs/react';
import { Plus } from 'lucide-react';
import YajraTable, { type YajraColumn } from '../../components/common/yajra-table';
import PerformancePage from '../../components/performance/performance-page';
import { Button } from '../../components/shadcn/button';

type HistoryProps = {
    employee: { id: number; name: string; number: string };
    can: { create: boolean };
};

const columns: YajraColumn[] = [
    { data: 'review', title: 'Review', searchable: false, orderable: false },
    { data: 'period', title: 'Period', searchable: false, orderable: false },
    { data: 'status', title: 'Status', searchable: false, orderable: false },
    { data: 'rating', title: 'Overall rating', searchable: false, orderable: false },
    { data: 'goals', title: 'Goals achieved', searchable: false, orderable: false },
    { data: 'reviewer', title: 'Reviewer', searchable: false, orderable: false },
    { data: 'actions', title: 'Actions', searchable: false, orderable: false, className: 'text-right w-24' },
];

export default function PerformanceEmployee() {
    const { employee, can } = usePage<HistoryProps>().props;

    return (
        <PerformancePage
            crumb={employee.name}
            title={`Review history: ${employee.name}`}
            description={`Employee ${employee.number}. Previous reviews, ratings and goals.`}
            actions={
                can.create && (
                    <Button asChild>
                        <Link href={`/performance/create?employee=${employee.id}`}>
                            <Plus aria-hidden /> New review
                        </Link>
                    </Button>
                )
            }
        >
            <YajraTable
                ajaxUrl={`/performance/employees/${employee.id}/data`}
                columns={columns}
                order={null}
                variant="table"
                itemsLabel="reviews"
                searchPlaceholder="Search reviews by title or cycle"
                emptyMessage="No reviews yet."
            />
        </PerformancePage>
    );
}
