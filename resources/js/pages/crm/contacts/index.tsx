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
import type { Option } from '../../../types/crm';

type PageProps = {
    filters: { organization_id: number | null };
    stats: Stat[];
    organizations: Option[];
    owners: Option[];
};

const columns: YajraColumn[] = [
    { data: 'name', title: 'Contact' },
    { data: 'organization', title: 'Organization', searchable: false },
    { data: 'email', title: 'Email', searchable: false },
    { data: 'phone', title: 'Phone', searchable: false },
    { data: 'owner', title: 'Owner', searchable: false, orderable: false },
];

export default function ContactsIndex() {
    const { filters, stats, organizations = [], owners = [] } = usePage<PageProps>().props;
    const [search, setSearch] = useState('');
    const [values, setValues] = useState<Record<string, string>>({
        organization_id: filters?.organization_id ? String(filters.organization_id) : '',
        owner_id: '',
    });
    const debounced = useDebouncedValue(search);

    return (
        <>
            <Head title="Contacts" />
            <PageHeader
                variant="hero"
                breadcrumbs={[{ label: 'CRM' }, { label: 'Contacts' }]}
                title="Contacts"
                description="People you work with."
                actions={
                    <ButtonLink href="/crm/contacts/create">
                        <IconPlus className="size-4" />
                        New contact
                    </ButtonLink>
                }
            />
            <FlashMessage />
            <StatCards stats={stats} />
            <ListToolbar
                search={search}
                onSearch={setSearch}
                placeholder="Search contacts"
                values={values}
                onFilter={(name, value) => setValues((current) => ({ ...current, [name]: value }))}
                filters={[
                    { name: 'organization_id', label: 'Organization', options: organizations.map((o) => ({ value: String(o.id), label: o.name })) },
                    { name: 'owner_id', label: 'Owner', options: owners.map((o) => ({ value: String(o.id), label: o.name })) },
                ]}
            />
            <YajraTable
                variant="cards"
                ajaxUrl="/crm/contacts/data"
                columns={columns}
                order={[0, 'asc']}
                params={values}
                search={debounced}
                emptyMessage="No contacts yet. Add one with New contact."
            />
        </>
    );
}

ContactsIndex.layout = (page: ReactNode) => <AppLayout>{page}</AppLayout>;
