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
import type { Option } from '../../../types/crm';

type PageProps = {
    filters: { stage: number | null; status: string };
    stats: Stat[];
    stages: Option[];
    owners: Option[];
};

const columns: YajraColumn[] = [
    { data: 'name', title: 'Opportunity' },
    { data: 'customer', title: 'Customer', searchable: false },
    { data: 'stage', title: 'Stage', searchable: false },
    { data: 'amount', title: 'Value', searchable: false },
    { data: 'close_date', title: 'Close date', searchable: false },
    { data: 'owner', title: 'Owner', searchable: false, orderable: false },
];

export default function OpportunitiesIndex() {
    const { filters, stats, stages = [], owners = [] } = usePage<PageProps>().props;
    const [search, setSearch] = useState('');
    // The server reads the stage id from `status` (and from `stage` for older links), so the stage filter uses `status`.
    const [values, setValues] = useState<Record<string, string>>({
        status: filters?.status && filters.status !== 'all' ? filters.status : filters?.stage ? String(filters.stage) : '',
        owner_id: '',
    });
    const debounced = useDebouncedValue(search);

    return (
        <>
            <Head title="Opportunities" />
            <PageHeader
                variant="hero"
                breadcrumbs={[{ label: 'CRM' }, { label: 'Opportunities' }]}
                title="Opportunities"
                description="Deals moving through the sales pipeline."
                actions={
                    <ButtonLink href="/crm/opportunities/create">
                        <IconPlus className="size-4" />
                        New opportunity
                    </ButtonLink>
                }
            />
            <ModuleSubnav
                items={[
                    { label: 'All Opportunities', href: '/crm/opportunities', exact: true },
                    { label: 'Kanban Board', href: '/crm/opportunities/board' },
                    { label: 'Pipeline Stages', href: '/crm/opportunities/stages' },
                    { label: 'Closed Lost Reasons', href: '/crm/opportunities/lost-reasons' },
                    { label: 'Products Catalog', href: '/crm/products' },
                ]}
            />
            <FlashMessage />
            <StatCards stats={stats} />
            <ListToolbar
                search={search}
                onSearch={setSearch}
                placeholder="Search opportunities"
                values={values}
                onFilter={(name, value) => setValues((current) => ({ ...current, [name]: value }))}
                filters={[
                    { name: 'status', label: 'Stage', options: stages.map((s) => ({ value: String(s.id), label: s.name })) },
                    { name: 'owner_id', label: 'Owner', options: owners.map((o) => ({ value: String(o.id), label: o.name })) },
                ]}
            />
            <YajraTable
                variant="cards"
                ajaxUrl="/crm/opportunities/data"
                columns={columns}
                order={null}
                params={{ ...values, stage: '' }}
                search={debounced}
                emptyMessage="No opportunities yet."
            />
        </>
    );
}

OpportunitiesIndex.layout = (page: ReactNode) => <AppLayout>{page}</AppLayout>;
