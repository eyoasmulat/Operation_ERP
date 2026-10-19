import { Head, Link, router } from '@inertiajs/react';
import { useState, type FormEvent, type ReactNode } from 'react';
import DataTable, { type Column } from '../../../components/common/data-table';
import FlashMessage from '../../../components/common/flash-message';
import PageHeader from '../../../components/common/page-header';
import Pagination from '../../../components/common/pagination';
import StatusBadge from '../../../components/common/status-badge';
import Button from '../../../components/ui/button';
import ButtonLink from '../../../components/ui/button-link';
import Input from '../../../components/ui/input';
import Select from '../../../components/ui/select';
import AppLayout from '../../../layouts/app-layout';
import type { LeadSummary, Paginated } from '../../../types/crm';

type Props = {
    leads: Paginated<LeadSummary>;
    filters: { q: string; status: string };
    statuses: Record<string, string>;
};

const columns: Column<LeadSummary>[] = [
    {
        header: 'Number',
        cell: (lead) => (
            <Link href={`/leads/${lead.id}`} className="font-medium text-indigo-600 hover:text-indigo-800">
                {lead.lead_number}
            </Link>
        ),
    },
    { header: 'Name', cell: (lead) => lead.name },
    { header: 'Company', cell: (lead) => lead.company_name ?? '—' },
    { header: 'Source', cell: (lead) => lead.source ?? '—' },
    { header: 'Status', cell: (lead) => <StatusBadge status={lead.status} label={lead.status_label} /> },
    { header: 'Created', cell: (lead) => lead.created_at },
];

export default function LeadsIndex({ leads, filters, statuses }: Props) {
    const [q, setQ] = useState(filters.q);
    const [status, setStatus] = useState(filters.status);

    function search(event: FormEvent) {
        event.preventDefault();

        const params: Record<string, string> = {};
        if (q) params.q = q;
        if (status) params.status = status;

        router.get('/leads', params, { preserveState: true, replace: true });
    }

    return (
        <>
            <Head title="Leads" />
            <PageHeader
                title="Leads"
                description="Potential customers you own."
                actions={<ButtonLink href="/leads/create">New lead</ButtonLink>}
            />
            <FlashMessage />

            <form onSubmit={search} className="mb-4 flex flex-wrap items-center gap-2">
                <Input
                    aria-label="Search leads"
                    placeholder="Search by name, company or number"
                    value={q}
                    onChange={(e) => setQ(e.target.value)}
                    className="max-w-xs"
                />
                <Select aria-label="Filter by status" value={status} onChange={(e) => setStatus(e.target.value)} className="max-w-xs">
                    <option value="">All statuses</option>
                    {Object.entries(statuses).map(([key, label]) => (
                        <option key={key} value={key}>
                            {label}
                        </option>
                    ))}
                </Select>
                <Button type="submit" variant="secondary">
                    Search
                </Button>
            </form>

            <DataTable
                columns={columns}
                rows={leads.data}
                rowKey={(lead) => lead.id}
                emptyMessage="No leads yet. Create the first one with New lead."
            />
            <Pagination links={leads.links} />
        </>
    );
}

LeadsIndex.layout = (page: ReactNode) => <AppLayout>{page}</AppLayout>;
