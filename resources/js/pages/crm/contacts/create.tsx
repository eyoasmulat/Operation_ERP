import { Head } from '@inertiajs/react';
import type { ReactNode } from 'react';
import PageHeader from '../../../components/common/page-header';
import ContactForm from '../../../components/crm/contact-form';
import AppLayout from '../../../layouts/app-layout';
import type { ContactFormData, Option } from '../../../types/crm';

const initial: ContactFormData = {
    first_name: '',
    last_name: '',
    organization_id: '',
    email: '',
    phone: '',
    title: '',
    notes: '',
};

type Props = {
    organizations?: Option[];
};

export default function ContactsCreate({ organizations = [] }: Props) {
    return (
        <>
            <Head title="New contact" />
            <PageHeader breadcrumbs={[{ label: 'CRM' }, { label: 'Contacts', href: '/crm/contacts' }, { label: "New contact" }]} title="New contact" description="Fields marked * are required." />
            <ContactForm
                initial={initial}
                organizations={organizations}
                method="post"
                url="/crm/contacts"
                submitLabel="Create contact"
            />
        </>
    );
}

ContactsCreate.layout = (page: ReactNode) => <AppLayout>{page}</AppLayout>;
