import { Head, Link } from '@inertiajs/react';
import { type ColumnDef } from '@tanstack/react-table';
import { useMemo, type ReactNode } from 'react';
import DataTable from '../../../components/common/data-table';
import FlashMessage from '../../../components/common/flash-message';
import PageHeader from '../../../components/common/page-header';
import ButtonLink from '../../../components/ui/button-link';
import { IconPlus } from '../../../components/ui/icons';
import AppLayout from '../../../layouts/app-layout';
import type { Filters, OpportunityRow, Paginated } from '../../../types/crm';

type Props = {
    opportunities: Paginated<OpportunityRow>;
    filters?: Filters;
};

export default function OpportunitiesIndex({ opportunities }: Props) {
    const columns = useMemo<ColumnDef<OpportunityRow>[]>(
        () => [
            {
                id: 'number',
                header: 'Number',
                cell: ({ row }) => (
                    <Link href={`/crm/opportunities/${row.original.id}`} className="font-medium text-brand-teal hover:text-brand-teal-hover">
                        {row.original.number}
                    </Link>
                ),
            },
            { accessorKey: 'name', header: 'Name' },
            {
                id: 'stage',
                header: 'Stage',
                cell: ({ row }) => row.original.stage?.name ?? '—',
            },
            {
                id: 'amount',
                header: 'Amount',
                cell: ({ row }) =>
                    `${row.original.currency ?? 'USD'} ${Number(row.original.estimated_amount ?? 0).toLocaleString()}`,
            },
            {
                id: 'customer',
                header: 'Customer',
                cell: ({ row }) => row.original.customer?.number ?? '—',
            },
        ],
        [],
    );

    return (
        <>
            <Head title="Opportunities" />
            <PageHeader title="Opportunities" description="Deals moving through the sales pipeline." />
            <FlashMessage />
            <DataTable
                data={opportunities.data}
                columns={columns}
                getRowId={(row) => String(row.id)}
                emptyMessage="No opportunities yet."
                serverPagination={{
                    links: opportunities.links,
                    from: opportunities.from,
                    to: opportunities.to,
                    total: opportunities.total,
                }}
                primaryAction={
                    <ButtonLink href="/crm/opportunities/create">
                        <span className="inline-flex items-center gap-2">
                            <IconPlus className="size-4" />
                            New opportunity
                        </span>
                    </ButtonLink>
                }
            />
        </>
    );
}

OpportunitiesIndex.layout = (page: ReactNode) => <AppLayout>{page}</AppLayout>;
