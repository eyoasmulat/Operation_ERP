import { Head } from '@inertiajs/react';
import type { ReactNode } from 'react';
import PageHeader from '../../../components/common/page-header';
import ContactForm from '../../../components/crm/contact-form';
import AppLayout from '../../../layouts/app-layout';
import type { ContactFormData } from '../../../types/crm';

const initial: ContactFormData = { name: '', organization_name: '', email: '', phone: '', job_title: '' };

export default function ContactsCreate() {
    return (
        <>
            <Head title="New contact" />
            <PageHeader title="New contact" />
            <ContactForm initial={initial} method="post" url="/contacts" submitLabel="Create contact" />
        </>
    );
}

ContactsCreate.layout = (page: ReactNode) => <AppLayout>{page}</AppLayout>;
