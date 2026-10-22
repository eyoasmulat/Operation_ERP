import { Head, usePage } from '@inertiajs/react';
import type { ReactNode } from 'react';
import FlashMessage from '../../../components/common/flash-message';
import PageHeader from '../../../components/common/page-header';
import YajraTable, { type YajraColumn } from '../../../components/common/yajra-table';
import ButtonLink from '../../../components/ui/button-link';
import { IconPlus } from '../../../components/ui/icons';
import AppLayout from '../../../layouts/app-layout';

type PageProps = {
    filters: { status: string; party_type: string };
};

const columns: YajraColumn[] = [
    { data: 'number', title: 'Number' },
    { data: 'party', title: 'Party' },
    { data: 'party_type', title: 'Type', searchable: false },
    { data: 'status', title: 'Status', searchable: false },
    { data: 'created_at', title: 'Created', searchable: false },
    { data: 'actions', title: 'Actions', orderable: false, searchable: false, className: 'text-right' },
];

export default function CustomersIndex() {
    const { filters } = usePage<PageProps>().props;

    return (
        <>
            <Head title="Customers" />
            <PageHeader
                title="Customers"
                description="Organizations and individuals you serve."
                actions={
                    <ButtonLink href="/crm/customers/create">
                        <span className="inline-flex items-center gap-2">
                            <IconPlus className="size-4" />
                            New customer
                        </span>
                    </ButtonLink>
                }
            />
            <FlashMessage />
            <YajraTable
                ajaxUrl="/crm/customers/data"
                columns={columns}
                order={null}
                params={{ status: filters.status, party_type: filters.party_type }}
                emptyMessage="No customers yet. Convert a qualified lead or add one with New customer."
                searchPlaceholder="Search customers…"
            />
        </>
    );
}

CustomersIndex.layout = (page: ReactNode) => <AppLayout>{page}</AppLayout>;
