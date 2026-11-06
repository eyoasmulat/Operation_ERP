import { Head, usePage } from '@inertiajs/react';
import { useState, type ReactNode } from 'react';
import FlashMessage from '../../../components/common/flash-message';
import ModuleSubnav from '../../../components/common/module-subnav';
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
    filters: { status: string; type: string };
    stats: Stat[];
    statuses: StatusOption[];
    types: StatusOption[];
    owners: Option[];
};

const columns: YajraColumn[] = [
    { data: 'subject', title: 'Activity' },
    { data: 'type', title: 'Type', searchable: false },
    { data: 'due_at', title: 'Due', searchable: false },
    { data: 'assigned', title: 'Assigned', searchable: false, orderable: false },
    { data: 'status', title: 'Status', searchable: false, orderable: false },
];

export default function ActivitiesIndex() {
    const { filters, stats, statuses = [], types = [], owners = [] } = usePage<PageProps>().props;
    const [search, setSearch] = useState('');
    const [values, setValues] = useState<Record<string, string>>({
        type: filters?.type ?? '',
        status: filters?.status === 'all' ? '' : (filters?.status ?? ''),
        assigned_to_id: '',
    });
    const debounced = useDebouncedValue(search);

    return (
        <>
            <Head title="Activities" />
            <PageHeader
                variant="hero"
                breadcrumbs={[{ label: 'CRM' }, { label: 'Activities' }]}
                title="Activities"
                description="Calls, meetings, tasks and follow-ups."
                actions={
                    <ButtonLink href="/crm/activities/create">
                        <IconPlus className="size-4" />
                        New activity
                    </ButtonLink>
                }
            />
            <ModuleSubnav
                items={[
                    { label: 'All Activities', href: '/crm/activities', exact: true },
                    { label: 'Activity Types', href: '/crm/activities/types' },
                    { label: 'Activity Statuses', href: '/crm/activities/statuses' },
                ]}
            />
            <FlashMessage />
            <StatCards stats={stats} />
            <ListToolbar
                search={search}
                onSearch={setSearch}
                placeholder="Search activities"
                values={values}
                onFilter={(name, value) => setValues((current) => ({ ...current, [name]: value }))}
                filters={[
                    { name: 'type', label: 'Type', options: types.map((t) => ({ value: t.value ?? t.key ?? '', label: t.label })) },
                    { name: 'status', label: 'Status', options: statuses.map((s) => ({ value: s.value ?? s.key ?? '', label: s.label })) },
                    { name: 'assigned_to_id', label: 'Assigned', options: owners.map((o) => ({ value: String(o.id), label: o.name })) },
                ]}
            />
            <YajraTable
                variant="cards"
                ajaxUrl="/crm/activities/data"
                columns={columns}
                order={[2, 'asc']}
                params={values}
                search={debounced}
                emptyMessage="No activities yet."
            />
        </>
    );
}

ActivitiesIndex.layout = (page: ReactNode) => <AppLayout>{page}</AppLayout>;
