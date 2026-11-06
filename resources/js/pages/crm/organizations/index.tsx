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

type PageProps = {
    stats: Stat[];
    industries: string[];
    cities: string[];
};

const columns: YajraColumn[] = [
    { data: 'name', title: 'Organization' },
    { data: 'industry', title: 'Industry', searchable: false },
    { data: 'city', title: 'City', searchable: false },
    { data: 'contacts', title: 'Contacts', searchable: false },
    { data: 'customers', title: 'Customers', searchable: false },
];

export default function OrganizationsIndex() {
    const { stats, industries = [], cities = [] } = usePage<PageProps>().props;
    const [search, setSearch] = useState('');
    const [values, setValues] = useState<Record<string, string>>({ industry: '', city: '' });
    const debounced = useDebouncedValue(search);

    return (
        <>
            <Head title="Organizations" />
            <PageHeader
                variant="hero"
                breadcrumbs={[{ label: 'CRM' }, { label: 'Organizations' }]}
                title="Organizations"
                description="Companies and accounts that contacts belong to."
                actions={
                    <ButtonLink href="/crm/organizations/create">
                        <IconPlus className="size-4" />
                        New organization
                    </ButtonLink>
                }
            />
            <ModuleSubnav
                items={[
                    { label: 'All Organizations', href: '/crm/organizations', exact: true },
                    { label: 'Organization Types', href: '/crm/organizations/types' },
                    { label: 'Industries', href: '/crm/organizations/industries' },
                ]}
            />
            <FlashMessage />
            <StatCards stats={stats} />
            <ListToolbar
                search={search}
                onSearch={setSearch}
                placeholder="Search organizations"
                values={values}
                onFilter={(name, value) => setValues((current) => ({ ...current, [name]: value }))}
                filters={[
                    { name: 'industry', label: 'Industry', options: industries.map((i) => ({ value: i, label: i })) },
                    { name: 'city', label: 'City', options: cities.map((c) => ({ value: c, label: c })) },
                ]}
            />
            <YajraTable
                variant="cards"
                ajaxUrl="/crm/organizations/data"
                columns={columns}
                order={[0, 'asc']}
                params={values}
                search={debounced}
                emptyMessage="No organizations found."
            />
        </>
    );
}

OrganizationsIndex.layout = (page: ReactNode) => <AppLayout>{page}</AppLayout>;
