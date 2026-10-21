import { Link } from '@inertiajs/react';
import { type ColumnDef } from '@tanstack/react-table';
import { useMemo } from 'react';
import DataTable from '../common/data-table';
import StatusBadge from '../common/status-badge';
import type { ActivityRow } from '../../types/crm';

export default function RelatedActivities({
    activities,
    relatedType,
    relatedId,
}: {
    activities: ActivityRow[];
    relatedType: string;
    relatedId: number;
}) {
    const columns = useMemo<ColumnDef<ActivityRow>[]>(
        () => [
            {
                id: 'number',
                header: 'Number',
                cell: ({ row }) =>
                    row.original.number ? (
                        <Link href={`/crm/activities/${row.original.id}`} className="font-medium text-indigo-700 hover:underline">
                            {row.original.number}
                        </Link>
                    ) : (
                        '—'
                    ),
            },
            {
                id: 'type',
                header: 'Type',
                cell: ({ row }) => String(row.original.type).replaceAll('_', ' '),
            },
            {
                id: 'subject',
                accessorKey: 'subject',
                header: 'Subject',
            },
            {
                id: 'status',
                header: 'Status',
                cell: ({ row }) => {
                    const status = String(row.original.status ?? 'open');

                    return <StatusBadge status={status} label={status.replaceAll('_', ' ')} />;
                },
            },
        ],
        [],
    );

    return (
        <section className="mt-8">
            <div className="mb-3 flex items-center justify-between">
                <h2 className="text-lg font-semibold text-slate-900">Activities</h2>
                <Link
                    href={`/crm/activities/create?related_type=${relatedType}&related_id=${relatedId}`}
                    className="text-sm font-medium text-indigo-700 hover:underline"
                >
                    Add activity
                </Link>
            </div>
            <DataTable
                data={activities}
                columns={columns}
                getRowId={(row) => String(row.id)}
                emptyMessage="No activities yet."
                pageSize={10}
            />
        </section>
    );
}
