import { Head, Link } from '@inertiajs/react';
import type { ReactNode } from 'react';
import DataTable, { type Column } from '../../../components/common/data-table';
import FlashMessage from '../../../components/common/flash-message';
import PageHeader from '../../../components/common/page-header';
import Pagination from '../../../components/common/pagination';
import StatusBadge from '../../../components/common/status-badge';
import ButtonLink from '../../../components/ui/button-link';
import AppLayout from '../../../layouts/app-layout';
import type { CustomerSummary, Paginated } from '../../../types/crm';

const columns: Column<CustomerSummary>[] = [
    {
        header: 'Number',
        cell: (customer) => (
            <Link href={`/customers/${customer.id}`} className="font-medium text-indigo-600 hover:text-indigo-800">
                {customer.customer_number}
            </Link>
        ),
    },
    { header: 'Organization', cell: (customer) => customer.organization },
    { header: 'Primary contact', cell: (customer) => customer.primary_contact ?? '—' },
    { header: 'Status', cell: (customer) => <StatusBadge status={customer.status} label={customer.status_label} /> },
    { header: 'Created', cell: (customer) => customer.created_at },
];

export default function CustomersIndex({ customers }: { customers: Paginated<CustomerSummary> }) {
    return (
        <>
            <Head title="Customers" />
            <PageHeader
                title="Customers"
                description="Organizations you serve."
                actions={<ButtonLink href="/customers/create">New customer</ButtonLink>}
            />
            <FlashMessage />
            <DataTable
                columns={columns}
                rows={customers.data}
                rowKey={(customer) => customer.id}
                emptyMessage="No customers yet. Convert a qualified lead or add one with New customer."
            />
            <Pagination links={customers.links} />
        </>
    );
}

CustomersIndex.layout = (page: ReactNode) => <AppLayout>{page}</AppLayout>;
