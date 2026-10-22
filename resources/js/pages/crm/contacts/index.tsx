import { Head, usePage } from '@inertiajs/react';
import type { ReactNode } from 'react';
import FlashMessage from '../../../components/common/flash-message';
import PageHeader from '../../../components/common/page-header';
import YajraTable, { type YajraColumn } from '../../../components/common/yajra-table';
import ButtonLink from '../../../components/ui/button-link';
import { IconPlus } from '../../../components/ui/icons';
import AppLayout from '../../../layouts/app-layout';

type PageProps = {
    filters: { organization_id: number | null };
};

const columns: YajraColumn[] = [
    { data: 'name', title: 'Name' },
    { data: 'organization', title: 'Organization', searchable: false },
    { data: 'title', title: 'Title' },
    { data: 'email', title: 'Email' },
    { data: 'phone', title: 'Phone' },
    { data: 'actions', title: 'Actions', orderable: false, searchable: false, className: 'text-right' },
];

export default function ContactsIndex() {
    const { filters } = usePage<PageProps>().props;

    return (
        <>
            <Head title="Contacts" />
            <PageHeader
                title="Contacts"
                description="People you work with."
                actions={
                    <ButtonLink href="/crm/contacts/create">
                        <span className="inline-flex items-center gap-2">
                            <IconPlus className="size-4" />
                            New contact
                        </span>
                    </ButtonLink>
                }
            />
            <FlashMessage />
            <YajraTable
                ajaxUrl="/crm/contacts/data"
                columns={columns}
                order={[0, 'asc']}
                params={{ organization_id: filters.organization_id === null ? '' : String(filters.organization_id) }}
                emptyMessage="No contacts yet. Add one with New contact."
                searchPlaceholder="Search contacts…"
            />
        </>
    );
}

ContactsIndex.layout = (page: ReactNode) => <AppLayout>{page}</AppLayout>;
