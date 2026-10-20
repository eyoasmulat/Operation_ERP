import { Head, Link } from '@inertiajs/react';
import { type ColumnDef } from '@tanstack/react-table';
import { useMemo, type ReactNode } from 'react';
import DataTable from '../../../components/common/data-table';
import FlashMessage from '../../../components/common/flash-message';
import PageHeader from '../../../components/common/page-header';
import StatusBadge from '../../../components/common/status-badge';
import ButtonLink from '../../../components/ui/button-link';
import IconButton from '../../../components/ui/icon-button';
import { IconEye, IconPlus } from '../../../components/ui/icons';
import AppLayout from '../../../layouts/app-layout';
import type { CustomerSummary, Paginated } from '../../../types/crm';

export default function CustomersIndex({ customers }: { customers: Paginated<CustomerSummary> }) {
    const columns = useMemo<ColumnDef<CustomerSummary>[]>(
        () => [
            {
                id: 'customer_number',
                accessorKey: 'customer_number',
                header: 'Number',
                cell: ({ row }) => (
                    <Link href={`/customers/${row.original.id}`} className="font-medium text-brand-teal hover:text-brand-teal-hover">
                        {row.original.customer_number}
                    </Link>
                ),
            },
            { id: 'organization', accessorKey: 'organization', header: 'Organization' },
            {
                id: 'primary_contact',
                accessorKey: 'primary_contact',
                header: 'Primary contact',
                cell: ({ row }) => row.original.primary_contact ?? '—',
            },
            {
                id: 'status',
                accessorKey: 'status_label',
                header: 'Status',
                cell: ({ row }) => <StatusBadge status={row.original.status} label={row.original.status_label} />,
            },
            { id: 'created_at', accessorKey: 'created_at', header: 'Created' },
            {
                id: 'actions',
                header: 'Actions',
                enableSorting: false,
                cell: ({ row }) => (
                    <div className="inline-flex items-center justify-end gap-1">
                        <IconButton href={`/customers/${row.original.id}`} label="View customer" icon={<IconEye />} />
                    </div>
                ),
            },
        ],
        [],
    );

    return (
        <>
            <Head title="Customers" />
            <PageHeader title="Customers" description="Organizations you serve." />
            <FlashMessage />
            <DataTable
                data={customers.data}
                columns={columns}
                getRowId={(row) => String(row.id)}
                emptyMessage="No customers yet. Convert a qualified lead or add one with New customer."
                searchPlaceholder="Search customers…"
                serverPagination={{
                    links: customers.links,
                    from: customers.from,
                    to: customers.to,
                    total: customers.total,
                }}
                csvFilename="customers.csv"
                csvColumns={[
                    { header: 'Number', value: (row) => row.customer_number },
                    { header: 'Organization', value: (row) => row.organization },
                    { header: 'Primary contact', value: (row) => row.primary_contact },
                    { header: 'Status', value: (row) => row.status_label },
                    { header: 'Created', value: (row) => row.created_at },
                ]}
                primaryAction={
                    <ButtonLink href="/customers/create">
                        <span className="inline-flex items-center gap-2">
                            <IconPlus className="size-4" />
                            New customer
                        </span>
                    </ButtonLink>
                }
            />
        </>
    );
}

CustomersIndex.layout = (page: ReactNode) => <AppLayout>{page}</AppLayout>;
