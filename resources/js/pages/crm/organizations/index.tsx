import { FormEvent } from 'react';
import { Head, Link, router } from '@inertiajs/react';
import type { ReactNode } from 'react';
import DataTable from '../../../components/common/data-table';
import FlashMessage from '../../../components/common/flash-message';
import PageHeader from '../../../components/common/page-header';
import Button from '../../../components/ui/button';
import Input from '../../../components/ui/input';
import AppLayout from '../../../layouts/app-layout';
import type { Filters, OrganizationRow, Paginator } from '../../../types/crm';

type Props = { organizations: Paginator<OrganizationRow>; filters: Filters };

export default function OrganizationsIndex({ organizations, filters }: Props) {
    function submit(event: FormEvent<HTMLFormElement>) {
        event.preventDefault();
        const form = new FormData(event.currentTarget);
        router.get('/crm/organizations', { search: String(form.get('search') ?? '') }, { preserveState: true });
    }

    return (
        <>
            <Head title="Organizations" />
            <PageHeader
                title="Organizations"
                description="Companies and accounts that contacts belong to."
                actions={
                    <Link href="/crm/organizations/create">
                        <Button type="button">New organization</Button>
                    </Link>
                }
            />
            <FlashMessage />
            <form onSubmit={submit} className="mb-4 flex gap-3">
                <Input name="search" defaultValue={filters.search ?? ''} placeholder="Search organizations…" className="max-w-xs" />
                <Button type="submit" variant="secondary">
                    Filter
                </Button>
            </form>
            <DataTable
                data={organizations.data}
                getRowId={(row) => String(row.id)}
                emptyMessage="No organizations found."
                serverPagination={{
                    links: organizations.links,
                    from: organizations.from,
                    to: organizations.to,
                    total: organizations.total,
                }}
                columns={[
                    {
                        accessorKey: 'number',
                        header: 'Number',
                        cell: ({ row }) => (
                            <Link
                                href={`/crm/organizations/${row.original.id}`}
                                className="font-medium text-indigo-700 hover:underline"
                            >
                                {row.original.number ?? '—'}
                            </Link>
                        ),
                    },
                    {
                        accessorKey: 'name',
                        header: 'Name',
                        cell: ({ row }) => row.original.name ?? '—',
                    },
                    {
                        accessorKey: 'city',
                        header: 'City',
                        cell: ({ row }) => row.original.city ?? '—',
                    },
                    {
                        accessorKey: 'email',
                        header: 'Email',
                        cell: ({ row }) => row.original.email ?? '—',
                    },
                    {
                        id: 'customer',
                        header: 'Customer',
                        cell: ({ row }) => row.original.customers?.[0]?.number ?? '—',
                    },
                ]}
            />
        </>
    );
}

OrganizationsIndex.layout = (page: ReactNode) => <AppLayout>{page}</AppLayout>;
