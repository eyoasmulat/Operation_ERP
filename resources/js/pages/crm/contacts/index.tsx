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
import type { ContactSummary, Paginated } from '../../../types/crm';

export default function ContactsIndex({ contacts }: { contacts: Paginated<ContactSummary> }) {
    const columns = useMemo<ColumnDef<ContactSummary>[]>(
        () => [
            {
                id: 'name',
                accessorKey: 'name',
                header: 'Name',
                cell: ({ row }) => (
                    <Link href={`/contacts/${row.original.id}/edit`} className="font-medium text-brand-teal hover:text-brand-teal-hover">
                        {row.original.name}
                    </Link>
                ),
            },
            {
                id: 'organization',
                accessorKey: 'organization',
                header: 'Organization',
                cell: ({ row }) => row.original.organization ?? '—',
            },
            {
                id: 'job_title',
                accessorKey: 'job_title',
                header: 'Job title',
                cell: ({ row }) => row.original.job_title ?? '—',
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
                        <IconButton href={`/contacts/${row.original.id}/edit`} label="Edit contact" icon={<IconPencil />} />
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
                    { header: 'Name', value: (row) => row.name },
                    { header: 'Organization', value: (row) => row.organization },
                    { header: 'Job title', value: (row) => row.job_title },
                    { header: 'Email', value: (row) => row.email },
                    { header: 'Phone', value: (row) => row.phone },
                ]}
                primaryAction={
                    <ButtonLink href="/contacts/create">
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
