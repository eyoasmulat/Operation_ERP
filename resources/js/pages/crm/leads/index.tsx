import { Head, usePage } from '@inertiajs/react';
import { useState, type ReactNode } from 'react';
import FlashMessage from '../../../components/common/flash-message';
import PageHeader from '../../../components/common/page-header';
import YajraTable, { type YajraColumn } from '../../../components/common/yajra-table';
import ButtonLink from '../../../components/ui/button-link';
import { IconPlus } from '../../../components/ui/icons';
import Select from '../../../components/ui/select';
import AppLayout from '../../../layouts/app-layout';

type PageProps = {
    filters: { status: string };
    statuses: { value: string; label: string }[];
};

const columns: YajraColumn[] = [
    { data: 'number', title: 'Number' },
    { data: 'name', title: 'Name' },
    { data: 'source', title: 'Source', searchable: false },
    { data: 'status', title: 'Status', searchable: false },
    { data: 'created_at', title: 'Created', searchable: false },
    { data: 'actions', title: 'Actions', orderable: false, searchable: false, className: 'text-right' },
];

export default function LeadsIndex() {
    const { filters, statuses } = usePage<PageProps>().props;
    const [status, setStatus] = useState(filters.status);

    return (
        <>
            <Head title="Leads" />
            <PageHeader
                title="Leads"
                description="Potential customers you own."
                actions={
                    <ButtonLink href="/crm/leads/create">
                        <span className="inline-flex items-center gap-2">
                            <IconPlus className="size-4" />
                            New lead
                        </span>
                    </ButtonLink>
                }
            />
            <FlashMessage />

            <div className="mb-4">
                <Select
                    aria-label="Filter by status"
                    value={status}
                    onChange={(e) => setStatus(e.target.value)}
                    className="max-w-xs rounded-xl"
                >
                    <option value="">Status: All</option>
                    {statuses.map(({ value, label }) => (
                        <option key={value} value={value}>
                            {label.charAt(0).toUpperCase() + label.slice(1)}
                        </option>
                    ))}
                </Select>
            </div>

            <YajraTable
                ajaxUrl="/crm/leads/data"
                columns={columns}
                order={null}
                params={{ status }}
                emptyMessage="No leads yet. Create the first one with New lead."
                searchPlaceholder="Search by name, company or number"
            />
        </>
    );
}

LeadsIndex.layout = (page: ReactNode) => <AppLayout>{page}</AppLayout>;
