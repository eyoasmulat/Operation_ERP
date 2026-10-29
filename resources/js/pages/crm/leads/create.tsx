import { Head } from '@inertiajs/react';
import type { ReactNode } from 'react';
import LeadForm from '../../../components/crm/lead-form';
import PageHeader from '../../../components/common/page-header';
import AppLayout from '../../../layouts/app-layout';
import type { LeadFormData, Option } from '../../../types/crm';

type Props = { sources: Option[]; users: Option[] };

const initial: LeadFormData = {
    first_name: '',
    last_name: '',
    company_name: '',
    email: '',
    phone: '',
    source_id: '',
    owner_id: '',
    notes: '',
};

export default function LeadsCreate({ sources, users }: Props) {
    return (
        <>
            <Head title="New lead" />
            <PageHeader breadcrumbs={[{ label: 'CRM' }, { label: 'Leads', href: '/crm/leads' }, { label: "New lead" }]} title="New lead" description="Fields marked * are required." />
            <LeadForm
                initial={initial}
                sources={sources}
                owners={users}
                method="post"
                url="/crm/leads"
                submitLabel="Create lead"
                cancelHref="/crm/leads"
            />
        </>
    );
}

LeadsCreate.layout = (page: ReactNode) => <AppLayout>{page}</AppLayout>;
