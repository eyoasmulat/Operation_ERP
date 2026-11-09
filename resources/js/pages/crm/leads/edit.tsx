import { Head } from '@inertiajs/react';
import type { ReactNode } from 'react';
import PageHeader from '../../../components/common/page-header';
import LeadForm from '../../../components/crm/lead-form';
import AppLayout from '../../../layouts/app-layout';
import type { LeadDetail, LeadFormData, Option, StatusOption } from '../../../types/crm';

type Props = {
    lead: LeadDetail & {
        source_id?: number | null;
        owner_id?: number;
        source?: { id: number; name: string } | null;
        owner?: { id: number; name: string } | null;
    };
    sources?: Option[];
    users?: Option[];
    statusOptions?: StatusOption[];
    assignmentMode?: 'manual' | 'automatic';
};

function statusValue(status: LeadDetail['status']): string {
    return typeof status === 'string' ? status : status.value;
}

export default function LeadsEdit({ lead, sources = [], users = [], statusOptions = [], assignmentMode = 'manual' }: Props) {
    const current = statusValue(lead.status);

    const initial: LeadFormData = {
        first_name: lead.first_name ?? '',
        last_name: lead.last_name ?? '',
        company_name: lead.company_name ?? '',
        email: lead.email ?? '',
        phone: lead.phone ?? '',
        source_id: lead.source_id ? String(lead.source_id) : lead.source?.id ? String(lead.source.id) : '',
        assignment_mode: assignmentMode,
        owner_id: lead.owner_id ? String(lead.owner_id) : lead.owner?.id ? String(lead.owner.id) : '',
        notes: lead.notes ?? '',
        status: current,
    };

    return (
        <>
            <Head title={`Edit ${lead.number}`} />
            <PageHeader breadcrumbs={[{ label: 'CRM' }, { label: 'Leads', href: '/crm/leads' }, { label: "Edit" }]} title={`Edit ${lead.number}`} description="Changes are saved to the audit log." />
            <LeadForm
                initial={initial}
                sources={sources}
                owners={users}
                statuses={statusOptions}
                method="put"
                url={`/crm/leads/${lead.id}`}
                submitLabel="Save changes"
                cancelHref={`/crm/leads/${lead.id}`}
            />
        </>
    );
}

LeadsEdit.layout = (page: ReactNode) => <AppLayout>{page}</AppLayout>;
