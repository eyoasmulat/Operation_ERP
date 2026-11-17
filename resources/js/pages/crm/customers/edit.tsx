import { Head } from '@inertiajs/react';
import type { ReactNode } from 'react';
import PageHeader from '../../../components/common/page-header';
import CustomerForm from '../../../components/crm/customer-form';
import AppLayout from '../../../layouts/app-layout';
import { fullName } from '../../../lib/format';
import type { ContactRow, CustomerFormData, CustomerRow, FieldDefinition, Option, OrganizationRow } from '../../../types/crm';

type Props = {
    customer: CustomerRow;
    displayName?: string;
    organizations?: OrganizationRow[];
    contacts?: ContactRow[];
    fieldDefinitions?: FieldDefinition[];
    customFields?: Record<string, any>;
};

export default function CustomersEdit({
    customer,
    displayName,
    organizations = [],
    contacts = [],
    fieldDefinitions = [],
    customFields = {},
}: Props) {
    const initial: CustomerFormData = {
        party_type: customer.party_type ?? 'organization',
        organization_id: customer.organization?.id ? String(customer.organization.id) : '',
        contact_id: customer.contact?.id ? String(customer.contact.id) : '',
        status: typeof customer.status === 'string' ? customer.status : 'active',
        notes: customer.notes ?? '',
        custom_fields: Object.fromEntries(Object.entries(customFields).map(([key, value]) => [key, value ?? ''])),
    };
    const title = displayName ?? customer.number;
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
            <Head title={`Edit ${title}`} />
            <PageHeader breadcrumbs={[{ label: 'CRM' }, { label: 'Customers', href: '/crm/customers' }, { label: "Edit" }]} title={`Edit ${title}`} description="Changes are saved to the audit log." />
            <CustomerForm
                initial={initial}
                organizations={organizationOptions}
                contacts={contactOptions}
                definitions={fieldDefinitions}
                method="put"
                url={`/crm/customers/${customer.id}`}
                submitLabel="Save changes"
                cancelHref={`/crm/customers/${customer.id}`}
                identityLocked
            />
        </>
    );
}

CustomersEdit.layout = (page: ReactNode) => <AppLayout>{page}</AppLayout>;
