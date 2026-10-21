import { Head, Link } from '@inertiajs/react';
import { type ColumnDef } from '@tanstack/react-table';
import { useMemo, type ReactNode } from 'react';
import DataTable from '../../../components/common/data-table';
import FlashMessage from '../../../components/common/flash-message';
import PageHeader from '../../../components/common/page-header';
import ButtonLink from '../../../components/ui/button-link';
import IconButton from '../../../components/ui/icon-button';
import { IconPencil, IconPlus } from '../../../components/ui/icons';
import AppLayout from '../../../layouts/app-layout';
import { fullName } from '../../../lib/format';
import type { ContactSummary, Paginated } from '../../../types/crm';

function organizationName(organization: ContactSummary['organization']): string {
    if (!organization) {
        return '—';
    }

    return typeof organization === 'string' ? organization : (organization.name ?? '—');
}

export default function ContactsIndex({ contacts }: { contacts: Paginated<ContactSummary> }) {
    const columns = useMemo<ColumnDef<ContactSummary>[]>(
        () => [
            {
                id: 'name',
                header: 'Name',
                cell: ({ row }) => (
                    <Link href={`/crm/contacts/${row.original.id}`} className="font-medium text-brand-teal hover:text-brand-teal-hover">
                        {fullName(row.original.first_name, row.original.last_name)}
                    </Link>
                ),
            },
            {
                id: 'organization',
                header: 'Organization',
                cell: ({ row }) => organizationName(row.original.organization),
            },
            {
                id: 'title',
                accessorKey: 'title',
                header: 'Title',
                cell: ({ row }) => row.original.title ?? '—',
            },
            {
                id: 'email',
                accessorKey: 'email',
                header: 'Email',
                cell: ({ row }) => row.original.email ?? '—',
            },
            {
                id: 'phone',
                accessorKey: 'phone',
                header: 'Phone',
                cell: ({ row }) => row.original.phone ?? '—',
            },
            {
                id: 'actions',
                header: 'Actions',
                enableSorting: false,
                cell: ({ row }) => (
                    <div className="inline-flex items-center justify-end gap-1">
                        <IconButton href={`/crm/contacts/${row.original.id}/edit`} label="Edit contact" icon={<IconPencil />} />
                    </div>
                ),
            },
        ],
        [],
    );

    return (
        <>
            <Head title="Contacts" />
            <PageHeader title="Contacts" description="People you work with." />
            <FlashMessage />
            <DataTable
                data={contacts.data}
                columns={columns}
                getRowId={(row) => String(row.id)}
                emptyMessage="No contacts yet. Add one with New contact."
                searchPlaceholder="Search contacts…"
                serverPagination={{
                    links: contacts.links,
                    from: contacts.from,
                    to: contacts.to,
                    total: contacts.total,
                }}
                csvFilename="contacts.csv"
                csvColumns={[
                    { header: 'Name', value: (row) => fullName(row.first_name, row.last_name) },
                    { header: 'Organization', value: (row) => organizationName(row.organization) },
                    { header: 'Title', value: (row) => row.title },
                    { header: 'Email', value: (row) => row.email },
                    { header: 'Phone', value: (row) => row.phone },
                ]}
                primaryAction={
                    <ButtonLink href="/crm/contacts/create">
                        <span className="inline-flex items-center gap-2">
                            <IconPlus className="size-4" />
                            New contact
                        </span>
                    </ButtonLink>
                }
            />
        </>
    );
}

ContactsIndex.layout = (page: ReactNode) => <AppLayout>{page}</AppLayout>;
