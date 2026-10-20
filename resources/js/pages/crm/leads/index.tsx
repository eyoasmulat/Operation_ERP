import { Head, Link, router } from '@inertiajs/react';
import { type ColumnDef } from '@tanstack/react-table';
import { useMemo, useState, type FormEvent, type ReactNode } from 'react';
import DataTable from '../../../components/common/data-table';
import FlashMessage from '../../../components/common/flash-message';
import PageHeader from '../../../components/common/page-header';
import StatusBadge from '../../../components/common/status-badge';
import ButtonLink from '../../../components/ui/button-link';
import IconButton from '../../../components/ui/icon-button';
import { IconEye, IconPlus } from '../../../components/ui/icons';
import Select from '../../../components/ui/select';
import AppLayout from '../../../layouts/app-layout';
import type { LeadSummary, Paginated } from '../../../types/crm';

type Props = {
    leads: Paginated<LeadSummary>;
    filters: { q: string; status: string };
    statuses: Record<string, string>;
};

export default function LeadsIndex({ leads, filters, statuses }: Props) {
    const [q, setQ] = useState(filters.q);
    const [status, setStatus] = useState(filters.status);

    function apply() {
        const params: Record<string, string> = {};
        if (q) params.q = q;
        if (status) params.status = status;
        router.get('/leads', params, { preserveState: true, replace: true });
    }

    function search(event: FormEvent) {
        event.preventDefault();
        apply();
    }

    const columns = useMemo<ColumnDef<LeadSummary>[]>(
        () => [
            {
                id: 'lead_number',
                accessorKey: 'lead_number',
                header: 'Number',
                cell: ({ row }) => (
                    <Link href={`/leads/${row.original.id}`} className="font-medium text-brand-teal hover:text-brand-teal-hover">
                        {row.original.lead_number}
                    </Link>
                ),
            },
            { id: 'name', accessorKey: 'name', header: 'Name' },
            {
                id: 'company_name',
                accessorKey: 'company_name',
                header: 'Company',
                cell: ({ row }) => row.original.company_name ?? '—',
            },
            {
                id: 'source',
                accessorKey: 'source',
                header: 'Source',
                cell: ({ row }) => row.original.source ?? '—',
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
                        <IconButton href={`/leads/${row.original.id}`} label="View lead" icon={<IconEye />} />
                    </div>
                ),
            },
        ],
        [],
    );

    return (
        <>
            <Head title="Leads" />
            <PageHeader title="Leads" description="Potential customers you own." />
            <FlashMessage />

            <form onSubmit={search} className="sr-only">
                <button type="submit">Search</button>
            </form>

            <DataTable
                data={leads.data}
                columns={columns}
                getRowId={(row) => String(row.id)}
                emptyMessage="No leads yet. Create the first one with New lead."
                searchPlaceholder="Search by name, company or number"
                searchValue={q}
                onSearchChange={setQ}
                onSearchSubmit={apply}
                serverPagination={{
                    links: leads.links,
                    from: leads.from,
                    to: leads.to,
                    total: leads.total,
                }}
                csvFilename="leads.csv"
                csvColumns={[
                    { header: 'Number', value: (row) => row.lead_number },
                    { header: 'Name', value: (row) => row.name },
                    { header: 'Company', value: (row) => row.company_name },
                    { header: 'Source', value: (row) => row.source },
                    { header: 'Status', value: (row) => row.status_label },
                    { header: 'Created', value: (row) => row.created_at },
                ]}
                filters={
                    <Select
                        aria-label="Filter by status"
                        value={status}
                        onChange={(e) => {
                            setStatus(e.target.value);
                            const params: Record<string, string> = {};
                            if (q) params.q = q;
                            if (e.target.value) params.status = e.target.value;
                            router.get('/leads', params, { preserveState: true, replace: true });
                        }}
                        className="max-w-xs rounded-xl"
                    >
                        <option value="">Status: All</option>
                        {Object.entries(statuses).map(([key, label]) => (
                            <option key={key} value={key}>
                                {label}
                            </option>
                        ))}
                    </Select>
                }
                primaryAction={
                    <ButtonLink href="/leads/create">
                        <span className="inline-flex items-center gap-2">
                            <IconPlus className="size-4" />
                            New lead
                        </span>
                    </ButtonLink>
                }
            />
        </>
    );
}

LeadsIndex.layout = (page: ReactNode) => <AppLayout>{page}</AppLayout>;
