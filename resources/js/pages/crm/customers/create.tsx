import { Head } from '@inertiajs/react';
import type { ReactNode } from 'react';
import PageHeader from '../../../components/common/page-header';
import CustomerForm from '../../../components/crm/customer-form';
import AppLayout from '../../../layouts/app-layout';
import { fullName } from '../../../lib/format';
import type { ContactRow, CustomerFormData, FieldDefinition, Option, OrganizationRow } from '../../../types/crm';

const initial: CustomerFormData = {
    party_type: 'organization',
    organization_id: '',
    contact_id: '',
    status: 'active',
    notes: '',
    custom_fields: {},
};

type Props = {
    organizations?: OrganizationRow[];
    contacts?: ContactRow[];
    fieldDefinitions?: FieldDefinition[];
};

export default function CustomersCreate({ organizations = [], contacts = [], fieldDefinitions = [] }: Props) {
    const organizationOptions: Option[] = organizations.map((organization) => ({
        id: organization.id,
        name: organization.name,
        sublabel: organization.number ? `#${organization.number}` : undefined,
    }));
    const contactOptions: Option[] = contacts.map((contact) => ({
        id: contact.id,
        name: fullName(contact.first_name, contact.last_name),
        sublabel: [contact.email, contact.phone].filter(Boolean).join(' • ') || undefined,
    }));

    return (
        <>
            <Head title="New customer" />
            <PageHeader breadcrumbs={[{ label: 'CRM' }, { label: 'Customers', href: '/crm/customers' }, { label: "New customer" }]} title="New customer" description="Fields marked * are required." />
            <CustomerForm
                initial={initial}
                organizations={organizationOptions}
                contacts={contactOptions}
                definitions={fieldDefinitions}
                method="post"
                url="/crm/customers"
                submitLabel="Create customer"
                cancelHref="/crm/customers"
            />
        </>
    );
}

CustomersCreate.layout = (page: ReactNode) => <AppLayout>{page}</AppLayout>;
