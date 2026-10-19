import { Head } from '@inertiajs/react';
import type { ReactNode } from 'react';
import LeadForm from '../../../components/crm/lead-form';
import PageHeader from '../../../components/common/page-header';
import AppLayout from '../../../layouts/app-layout';
import type { LeadFormData, Option } from '../../../types/crm';

type Props = { sources: Option[]; owners: Option[] };

const initial: LeadFormData = {
    name: '',
    company_name: '',
    email: '',
    phone: '',
    lead_source_id: '',
    owner_id: '',
    notes: '',
};

export default function LeadsCreate({ sources, owners }: Props) {
    return (
        <>
            <Head title="New lead" />
            <PageHeader title="New lead" />
            <LeadForm
                initial={initial}
                sources={sources}
                owners={owners}
                method="post"
                url="/leads"
                submitLabel="Create lead"
                cancelHref="/leads"
            />
        </>
    );
}

LeadsCreate.layout = (page: ReactNode) => <AppLayout>{page}</AppLayout>;
