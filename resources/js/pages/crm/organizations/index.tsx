import { Head } from '@inertiajs/react';
import type { ReactNode } from 'react';
import FlashMessage from '../../../components/common/flash-message';
import PageHeader from '../../../components/common/page-header';
import YajraTable, { type YajraColumn } from '../../../components/common/yajra-table';
import ButtonLink from '../../../components/ui/button-link';
import { IconPlus } from '../../../components/ui/icons';
import AppLayout from '../../../layouts/app-layout';

const columns: YajraColumn[] = [
    { data: 'number', title: 'Number' },
    { data: 'name', title: 'Name' },
    { data: 'city', title: 'City' },
    { data: 'email', title: 'Email' },
    { data: 'customer', title: 'Customer', searchable: false, orderable: false },
];

export default function OrganizationsIndex() {
    return (
        <>
            <Head title="Organizations" />
            <PageHeader
                title="Organizations"
                description="Companies and accounts that contacts belong to."
                actions={
                    <ButtonLink href="/crm/organizations/create">
                        <span className="inline-flex items-center gap-2">
                            <IconPlus className="size-4" />
                            New organization
                        </span>
                    </ButtonLink>
                }
            />
            <FlashMessage />
            <YajraTable
                ajaxUrl="/crm/organizations/data"
                columns={columns}
                order={[1, 'asc']}
                emptyMessage="No organizations found."
                searchPlaceholder="Search organizations…"
            />
        </>
    );
}

OrganizationsIndex.layout = (page: ReactNode) => <AppLayout>{page}</AppLayout>;
