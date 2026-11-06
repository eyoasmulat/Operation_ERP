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
    filters: { status: string; party_type: string };
    stats: Stat[];
    statuses: StatusOption[];
    partyTypes: StatusOption[];
    owners: Option[];
};

const columns: YajraColumn[] = [
    { data: 'party', title: 'Customer' },
    { data: 'party_type', title: 'Type', searchable: false },
    { data: 'owner', title: 'Owner', searchable: false, orderable: false },
    { data: 'status', title: 'Status', searchable: false },
    { data: 'created_at', title: 'Created', searchable: false },
];

export default function CustomersIndex() {
    const { filters, stats, statuses = [], partyTypes = [], owners = [] } = usePage<PageProps>().props;
    const [search, setSearch] = useState('');
    const [values, setValues] = useState<Record<string, string>>({
        status: filters?.status === 'all' ? '' : (filters?.status ?? ''),
        party_type: filters?.party_type ?? '',
        owner_id: '',
    });
    const debounced = useDebouncedValue(search);

    return (
        <>
            <Head title="Customers" />
            <PageHeader
                variant="hero"
                breadcrumbs={[{ label: 'CRM' }, { label: 'Customers' }]}
                title="Customers"
                description="Organizations and individuals you serve."
                actions={
                    <ButtonLink href="/crm/customers/create">
                        <IconPlus className="size-4" />
                        New customer
                    </ButtonLink>
                }
            />
            <ModuleSubnav
                items={[
                    { label: 'All Customers', href: '/crm/customers', exact: true },
                    { label: 'Account Statuses', href: '/crm/customers/statuses' },
                    { label: 'Document Categories', href: '/crm/customers/document-categories' },
                ]}
            />
            <FlashMessage />
            <StatCards stats={stats} />
            <ListToolbar
                search={search}
                onSearch={setSearch}
                placeholder="Search customers"
                values={values}
                onFilter={(name, value) => setValues((current) => ({ ...current, [name]: value }))}
                filters={[
                    { name: 'party_type', label: 'Type', options: partyTypes.map((t) => ({ value: t.value ?? t.key ?? '', label: t.label })) },
                    { name: 'status', label: 'Status', options: statuses.map((s) => ({ value: s.value ?? s.key ?? '', label: s.label })) },
                    { name: 'owner_id', label: 'Owner', options: owners.map((o) => ({ value: String(o.id), label: o.name })) },
                ]}
            />
            <YajraTable
                variant="cards"
                ajaxUrl="/crm/customers/data"
                columns={columns}
                order={null}
                params={values}
                search={debounced}
                emptyMessage="No customers yet. Convert a qualified lead or add one with New customer."
            />
        </>
    );
}

CustomersIndex.layout = (page: ReactNode) => <AppLayout>{page}</AppLayout>;
