import { Head } from '@inertiajs/react';
import type { ReactNode } from 'react';
import PageHeader from '../../../components/common/page-header';
import ContactForm from '../../../components/crm/contact-form';
import AppLayout from '../../../layouts/app-layout';
import { fullName } from '../../../lib/format';
import type { ContactFormData, ContactRow, FieldDefinition, Option } from '../../../types/crm';

type Props = {
    contact: ContactRow;
    organizations?: Option[];
    fieldDefinitions?: FieldDefinition[];
    customFields?: Record<string, any>;
};

export default function ContactsEdit({ contact, organizations = [], fieldDefinitions = [], customFields = {} }: Props) {
    const initial: ContactFormData = {
        first_name: contact.first_name ?? '',
        last_name: contact.last_name ?? '',
        organization_id: contact.organization_id ? String(contact.organization_id) : '',
        email: contact.email ?? '',
        phone: contact.phone ?? '',
        title: contact.title ?? '',
        notes: contact.notes ?? '',
        custom_fields: Object.fromEntries(Object.entries(customFields).map(([key, value]) => [key, value ?? ''])),
    };
    const name = fullName(contact.first_name, contact.last_name);

    return (
        <>
            <Head title={`Edit ${name}`} />
            <PageHeader breadcrumbs={[{ label: 'CRM' }, { label: 'Contacts', href: '/crm/contacts' }, { label: "Edit" }]} title={`Edit ${name}`} description="Changes are saved to the audit log." />
            <ContactForm
                initial={initial}
                organizations={organizations}
                definitions={fieldDefinitions}
                method="put"
                url={`/crm/contacts/${contact.id}`}
                submitLabel="Save changes"
            />
        </>
    );
}

ContactsEdit.layout = (page: ReactNode) => <AppLayout>{page}</AppLayout>;
