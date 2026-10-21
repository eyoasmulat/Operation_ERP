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
import { fullName } from '../../../lib/format';
import type { CustomerSummary, Paginated } from '../../../types/crm';

function partyLabel(customer: CustomerSummary): string {
    if (typeof customer.organization === 'string') {
        return customer.organization;
    }

    if (customer.organization?.name) {
        return customer.organization.name;
    }

    if (customer.contact) {
        return fullName(customer.contact.first_name, customer.contact.last_name);
    }

    return '—';
}

export default function CustomersIndex({ customers }: { customers: Paginated<CustomerSummary> }) {
    const columns = useMemo<ColumnDef<CustomerSummary>[]>(
        () => [
            {
                id: 'number',
                accessorKey: 'number',
                header: 'Number',
                cell: ({ row }) => (
                    <Link href={`/crm/customers/${row.original.id}`} className="font-medium text-brand-teal hover:text-brand-teal-hover">
                        {row.original.number}
                    </Link>
                ),
            },
            {
                id: 'party',
                header: 'Party',
                cell: ({ row }) => partyLabel(row.original),
            },
            {
                id: 'party_type',
                accessorKey: 'party_type',
                header: 'Type',
                cell: ({ row }) => row.original.party_type ?? '—',
            },
            {
                id: 'status',
                header: 'Status',
                cell: ({ row }) => (
                    <StatusBadge
                        status={row.original.status}
                        label={row.original.status_label ?? row.original.status}
                    />
                ),
            },
            {
                id: 'created_at',
                accessorKey: 'created_at',
                header: 'Created',
                cell: ({ row }) => row.original.created_at ?? '—',
            },
            {
                id: 'actions',
                header: 'Actions',
                enableSorting: false,
                cell: ({ row }) => (
                    <div className="inline-flex items-center justify-end gap-1">
                        <IconButton href={`/crm/customers/${row.original.id}`} label="View customer" icon={<IconEye />} />
                    </div>
                ),
            },
        ],
        [],
    );

    return (
        <>
            <Head title="Customers" />
            <PageHeader title="Customers" description="Organizations and individuals you serve." />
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
                    { header: 'Number', value: (row) => row.number },
                    { header: 'Party', value: (row) => partyLabel(row) },
                    { header: 'Type', value: (row) => row.party_type },
                    { header: 'Status', value: (row) => row.status_label ?? row.status },
                    { header: 'Created', value: (row) => row.created_at },
                ]}
                primaryAction={
                    <ButtonLink href="/crm/customers/create">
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
