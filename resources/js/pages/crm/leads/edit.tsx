import { Head } from '@inertiajs/react';
import type { ReactNode } from 'react';
import LeadForm from '../../../components/crm/lead-form';
import PageHeader from '../../../components/common/page-header';
import AppLayout from '../../../layouts/app-layout';
import type { LeadFormData, Option } from '../../../types/crm';

type Props = {
    lead: LeadFormData & { id: number; lead_number: string };
    sources: Option[];
    owners: Option[];
};

export default function LeadsEdit({ lead, sources, owners }: Props) {
    const { id, lead_number, ...initial } = lead;

    return (
        <>
            <Head title={`Edit ${lead_number}`} />
            <PageHeader title={`Edit ${lead_number}`} />
            <LeadForm
                initial={initial}
                sources={sources}
                owners={owners}
                method="put"
                url={`/leads/${id}`}
                submitLabel="Save changes"
                cancelHref={`/leads/${id}`}
            />
        </>
    );
}

LeadsEdit.layout = (page: ReactNode) => <AppLayout>{page}</AppLayout>;
