import { Head, Link } from '@inertiajs/react';
import type { ReactNode } from 'react';
import DataTable, { type Column } from '../../../components/common/data-table';
import FlashMessage from '../../../components/common/flash-message';
import PageHeader from '../../../components/common/page-header';
import Pagination from '../../../components/common/pagination';
import ButtonLink from '../../../components/ui/button-link';
import AppLayout from '../../../layouts/app-layout';
import type { ContactSummary, Paginated } from '../../../types/crm';

const columns: Column<ContactSummary>[] = [
    {
        header: 'Name',
        cell: (contact) => (
            <Link href={`/contacts/${contact.id}/edit`} className="font-medium text-indigo-600 hover:text-indigo-800">
                {contact.name}
            </Link>
        ),
    },
    { header: 'Organization', cell: (contact) => contact.organization ?? '—' },
    { header: 'Job title', cell: (contact) => contact.job_title ?? '—' },
    { header: 'Email', cell: (contact) => contact.email ?? '—' },
    { header: 'Phone', cell: (contact) => contact.phone ?? '—' },
];

export default function ContactsIndex({ contacts }: { contacts: Paginated<ContactSummary> }) {
    return (
        <>
            <Head title="Contacts" />
            <PageHeader
                title="Contacts"
                description="People you work with."
                actions={<ButtonLink href="/contacts/create">New contact</ButtonLink>}
            />
            <FlashMessage />
            <DataTable
                columns={columns}
                rows={contacts.data}
                rowKey={(contact) => contact.id}
                emptyMessage="No contacts yet. Add one with New contact."
            />
            <Pagination links={contacts.links} />
        </>
    );
}

ContactsIndex.layout = (page: ReactNode) => <AppLayout>{page}</AppLayout>;
