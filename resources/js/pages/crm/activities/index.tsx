import { Head, Link } from '@inertiajs/react';
import { type ColumnDef } from '@tanstack/react-table';
import { useMemo, type ReactNode } from 'react';
import DataTable from '../../../components/common/data-table';
import FlashMessage from '../../../components/common/flash-message';
import PageHeader from '../../../components/common/page-header';
import StatusBadge from '../../../components/common/status-badge';
import ButtonLink from '../../../components/ui/button-link';
import { IconPlus } from '../../../components/ui/icons';
import AppLayout from '../../../layouts/app-layout';
import type { ActivityRow, Paginated } from '../../../types/crm';

type Props = { activities: Paginated<ActivityRow> };

export default function ActivitiesIndex({ activities }: Props) {
    const columns = useMemo<ColumnDef<ActivityRow>[]>(
        () => [
            {
                id: 'number',
                header: 'Number',
                cell: ({ row }) => (
                    <Link href={`/crm/activities/${row.original.id}`} className="font-medium text-brand-teal hover:text-brand-teal-hover">
                        {row.original.number}
                    </Link>
                ),
            },
            {
                id: 'type',
                header: 'Type',
                cell: ({ row }) => String(row.original.type).replaceAll('_', ' '),
            },
            { accessorKey: 'subject', header: 'Subject' },
            {
                id: 'status',
                header: 'Status',
                cell: ({ row }) => {
                    const status = String(row.original.status ?? 'open');

                    return <StatusBadge status={status} label={status.replaceAll('_', ' ')} />;
                },
            },
            {
                id: 'due_at',
                header: 'Due',
                cell: ({ row }) => row.original.due_at ?? '—',
            },
        ],
        [],
    );

    return (
        <>
            <Head title="Activities" />
            <PageHeader title="Activities" description="Calls, meetings, tasks and follow-ups." />
            <FlashMessage />
            <DataTable
                data={activities.data}
                columns={columns}
                getRowId={(row) => String(row.id)}
                emptyMessage="No activities yet."
                serverPagination={{
                    links: activities.links,
                    from: activities.from,
                    to: activities.to,
                    total: activities.total,
                }}
                primaryAction={
                    <ButtonLink href="/crm/activities/create">
                        <span className="inline-flex items-center gap-2">
                            <IconPlus className="size-4" />
                            New activity
                        </span>
                    </ButtonLink>
                }
            />
        </>
    );
}

ActivitiesIndex.layout = (page: ReactNode) => <AppLayout>{page}</AppLayout>;
