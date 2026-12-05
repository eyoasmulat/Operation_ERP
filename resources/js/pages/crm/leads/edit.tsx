import { Head } from '@inertiajs/react';
import type { ReactNode } from 'react';
import PageHeader from '../../../components/common/page-header';
import LeadForm from '../../../components/crm/lead-form';
import type { Product } from '../../../components/crm/opportunity-lines';
import AppLayout from '../../../layouts/app-layout';
import type { FieldDefinition, LeadDetail, LeadFormData, Option, StatusOption } from '../../../types/crm';

type Props = {
    lead: LeadDetail & {
        source_id?: number | null;
        owner_id?: number;
        source?: { id: number; name: string } | null;
        owner?: { id: number; name: string } | null;
    };
    sources?: Option[];
    users?: Option[];
    organizationalUnits?: Option[];
    can_assign?: boolean;
    statusOptions?: StatusOption[];
    fieldDefinitions?: FieldDefinition[];
    products?: Product[];
    customFields?: Record<string, any>;
};

function statusValue(status: LeadDetail['status']): string {
    return typeof status === 'string' ? status : status.value;
}

export default function LeadsEdit({
    lead,
    sources = [],
    users = [],
    organizationalUnits = [],
    can_assign = false,
    statusOptions = [],
    fieldDefinitions = [],
    products = [],
    customFields = {},
}: Props) {
    const current = statusValue(lead.status);

    const initial: LeadFormData = {
        first_name: lead.first_name ?? '',
        last_name: lead.last_name ?? '',
        company_name: lead.company_name ?? '',
        email: lead.email ?? '',
        phone: lead.phone ?? '',
        source_id: lead.source_id ? String(lead.source_id) : lead.source?.id ? String(lead.source.id) : '',
        owner_id: lead.owner_id ? String(lead.owner_id) : lead.owner?.id ? String(lead.owner.id) : '',
        organizational_unit_id: lead.organizational_unit_id
            ? String(lead.organizational_unit_id)
            : lead.organizational_unit?.id
              ? String(lead.organizational_unit.id)
              : '',
        notes: lead.notes ?? '',
        status: current,
        line_items: (lead.products ?? []).map((product) => ({
            product_id: String(product.id),
            product_plan_id: product.pivot?.product_plan_id ? String(product.pivot.product_plan_id) : '',
            plan_name: product.pivot?.plan_name ?? null,
            description: product.pivot?.description ?? '',
            quantity: String(product.pivot?.quantity ?? 1),
            unit_price: String(product.pivot?.unit_price ?? product.unit_price ?? 0),
            discount_amount: String(product.pivot?.discount_amount ?? 0),
        })),
        custom_fields: Object.fromEntries(Object.entries(customFields).map(([key, value]) => [key, value ?? ''])),
    };

    return (
        <>
            <Head title={`Edit ${lead.number}`} />
            <PageHeader breadcrumbs={[{ label: 'CRM' }, { label: 'Leads', href: '/crm/leads' }, { label: "Edit" }]} title={`Edit ${lead.number}`} description="Changes are saved to the audit log." />
            <LeadForm
                initial={initial}
                sources={sources}
                owners={users}
                organizationalUnits={organizationalUnits}
                canAssign={can_assign}
                statuses={statusOptions}
                definitions={fieldDefinitions}
                products={products}
                method="put"
                url={`/crm/leads/${lead.id}`}
                submitLabel="Save changes"
                cancelHref={`/crm/leads/${lead.id}`}
            />
        </>
    );
}

LeadsEdit.layout = (page: ReactNode) => <AppLayout>{page}</AppLayout>;
