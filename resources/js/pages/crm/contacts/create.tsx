import { Head } from '@inertiajs/react';
import type { ReactNode } from 'react';
import PageHeader from '../../../components/common/page-header';
import ContactForm from '../../../components/crm/contact-form';
import AppLayout from '../../../layouts/app-layout';
import type { ContactFormData, FieldDefinition, Option } from '../../../types/crm';

const initial: ContactFormData = {
    first_name: '',
    last_name: '',
    organization_id: '',
    email: '',
    phone: '',
    title: '',
    notes: '',
    custom_fields: {},
};

type Props = {
    organizations?: Option[];
    fieldDefinitions?: FieldDefinition[];
};

export default function ContactsCreate({ organizations = [], fieldDefinitions = [] }: Props) {
    return (
        <>
            <Head title="New contact" />
            <PageHeader breadcrumbs={[{ label: 'CRM' }, { label: 'Contacts', href: '/crm/contacts' }, { label: "New contact" }]} title="New contact" description="Fields marked * are required." />
            <ContactForm
                initial={initial}
                organizations={organizations}
                definitions={fieldDefinitions}
                method="post"
                url="/crm/contacts"
                submitLabel="Create contact"
            />
        </>
    );
}

ContactsCreate.layout = (page: ReactNode) => <AppLayout>{page}</AppLayout>;
