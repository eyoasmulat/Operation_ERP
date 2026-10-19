import { Head } from '@inertiajs/react';
import type { ReactNode } from 'react';
import PageHeader from '../../../components/common/page-header';
import ContactForm from '../../../components/crm/contact-form';
import AppLayout from '../../../layouts/app-layout';
import type { ContactFormData } from '../../../types/crm';

type Props = { contact: ContactFormData & { id: number } };

export default function ContactsEdit({ contact }: Props) {
    const { id, ...initial } = contact;

    return (
        <>
            <Head title={`Edit ${initial.name}`} />
            <PageHeader title={`Edit ${initial.name}`} />
            <ContactForm initial={initial} method="put" url={`/contacts/${id}`} submitLabel="Save changes" />
        </>
    );
}

ContactsEdit.layout = (page: ReactNode) => <AppLayout>{page}</AppLayout>;
