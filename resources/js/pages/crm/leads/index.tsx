
import { Head, usePage } from '@inertiajs/react';
import { useState, type ReactNode } from 'react';

import FlashMessage from '../../../components/common/flash-message';
import PageHeader from '../../../components/common/page-header';
import YajraTable, { type YajraColumn } from '../../../components/common/yajra-table';
import ListToolbar from '../../../components/crm/list-toolbar';
import StatCards, { type Stat } from '../../../components/crm/stat-cards';
import ButtonLink from '../../../components/ui/button-link';
import { IconPlus } from '../../../components/ui/icons';
import useDebouncedValue from '../../../hooks/use-debounced-value';
import AppLayout from '../../../layouts/app-layout';
import type { Option, StatusOption } from '../../../types/crm';

type PageProps = {
    filters: { status: string };
    stats: Stat[];
    statuses: StatusOption[];
    sources: Option[];
    owners: Option[];
};

const columns: YajraColumn[] = [
    { data: 'name', title: 'Lead' },
    { data: 'company', title: 'Company', searchable: false },
    { data: 'source', title: 'Source', searchable: false },
    { data: 'owner', title: 'Owner', searchable: false, orderable: false },
    { data: 'status', title: 'Status', searchable: false, orderable: false },
    { data: 'created_at', title: 'Created', searchable: false },
];

export default function LeadsIndex() {
    const {
        filters,
        stats,
        statuses = [],
        sources = [],
        owners = [],
    } = usePage<PageProps>().props;

    const [search, setSearch] = useState('');

    const [values, setValues] = useState<Record<string, string>>({
        status: filters?.status === 'all' ? '' : (filters?.status ?? ''),
        source_id: '',
        owner_id: '',
    });

    const debounced = useDebouncedValue(search);

    return (
        <>
            <Head title="Leads" />

            <PageHeader
                breadcrumbs={[
                    { label: 'CRM' },
                    { label: 'Leads' },
                ]}
                title="Leads"
                description="Manage leads and follow them through the pipeline."
                actions={
                    <>
                        <ButtonLink
                            href="/crm/leads/resources"
                            variant="secondary"
                        >
                            Manage Sources
                        </ButtonLink>

                        <ButtonLink href="/crm/leads/create">
                            <IconPlus className="size-4" />
                            New lead
                        </ButtonLink>
                    </>
                }
            />

            <FlashMessage />

            <StatCards stats={stats} />

            <ListToolbar
                search={search}
                onSearch={setSearch}
                placeholder="Search leads"
                values={values}
                onFilter={(name, value) =>
                    setValues((current) => ({
                        ...current,
                        [name]: value,
                    }))
                }
                filters={[
                    {
                        name: 'status',
                        label: 'Status',
                        options: statuses.map((s) => ({
                            value: s.value ?? s.key ?? '',
                            label: s.label,
                        })),
                    },
                    {
                        name: 'source_id',
                        label: 'Source',
                        options: sources.map((s) => ({
                            value: String(s.id),
                            label: s.name,
                        })),
                    },
                    {
                        name: 'owner_id',
                        label: 'Owner',
                        options: owners.map((o) => ({
                            value: String(o.id),
                            label: o.name,
                        })),
                    },
                ]}
            />

            <YajraTable
                variant="cards"
                ajaxUrl="/crm/leads/data"
                columns={columns}
                order={null}
                params={values}
                search={debounced}
                emptyMessage="No leads match. Add one with New lead."
            />
        </>
    );
}

LeadsIndex.layout = (page: ReactNode) => (
    <AppLayout>{page}</AppLayout>
);
