import { FormEvent } from 'react';
import { Head, Link, useForm } from '@inertiajs/react';
import type { ReactNode } from 'react';
import CustomFieldsForm from '../../../components/crm/custom-fields-form';
import PageHeader from '../../../components/common/page-header';
import FormCard from '../../../components/crm/form-card';
import FormSection from '../../../components/crm/form-section';
import LookupSelect from '../../../components/crm/lookup-select';
import OpportunityLines from '../../../components/crm/opportunity-lines';
import Button from '../../../components/ui/button';
import FormField from '../../../components/ui/form-field';
import Input from '../../../components/ui/input';
import Textarea from '../../../components/ui/textarea';
import AppLayout from '../../../layouts/app-layout';
import { useCrmOptions } from '../../../hooks/use-crm-options';
import { fullName } from '../../../lib/format';
import type { CrmLookups, OpportunityLine, OpportunityRow } from '../../../types/crm';

type Props = CrmLookups & {
    opportunity: OpportunityRow;
    can_assign?: boolean;
    customFields?: Record<string, any>;
};

export default function OpportunityEdit({
    opportunity,
    users = [],
    organizationalUnits = [],
    can_assign = false,
    customers = [],
    organizations = [],
    contacts = [],
    stages = [],
    products = [],
    fieldDefinitions = [],
    customFields = {},
}: Props) {
    const options = useCrmOptions();
    const { data, setData, put, processing, errors } = useForm({
        name: opportunity.name ?? '',
        customer_id: opportunity.customer?.id ? String(opportunity.customer.id) : '',
        organization_id: opportunity.organization?.id ? String(opportunity.organization.id) : '',
        primary_contact_id: opportunity.primary_contact?.id ? String(opportunity.primary_contact.id) : '',
        pipeline_stage_id: opportunity.stage?.id ? String(opportunity.stage.id) : '',
        estimated_amount: String(opportunity.estimated_amount ?? 0),
        probability: opportunity.probability !== null && opportunity.probability !== undefined ? String(opportunity.probability) : '',
        currency: opportunity.currency ?? 'ETB',
        expected_close_date: opportunity.expected_close_date ? opportunity.expected_close_date.slice(0, 10) : '',
        owner_id: opportunity.owner?.id ? String(opportunity.owner.id) : '',
        assigned_to_id: opportunity.assigned_to?.id ? String(opportunity.assigned_to.id) : '',
        organizational_unit_id: opportunity.organizational_unit_id
            ? String(opportunity.organizational_unit_id)
            : opportunity.organizational_unit?.id
              ? String(opportunity.organizational_unit.id)
              : '',
        notes: opportunity.notes ?? '',
        custom_fields: Object.fromEntries(Object.entries(customFields).map(([key, value]) => [key, value ?? ''])),
        line_items: (opportunity.line_items ?? []).map(
            (item): OpportunityLine => ({
                product_id: item.product_id ? String(item.product_id) : '',
                product_plan_id: item.product_plan_id ? String(item.product_plan_id) : '',
                plan_name: item.plan_name ?? null,
                description: item.description ?? '',
                quantity: String(item.quantity),
                unit_price: String(item.unit_price),
                discount_amount: String(item.discount_amount ?? 0),
            }),
        ),
    });

    function submit(event: FormEvent) {
        event.preventDefault();
        put(`/crm/opportunities/${opportunity.id}`);
    }

    return (
        <>
            <Head title={`Edit ${opportunity.number}`} />
            <PageHeader breadcrumbs={[{ label: 'CRM' }, { label: 'Opportunities', href: '/crm/opportunities' }, { label: "Edit" }]} title={`Edit ${opportunity.number}`} description="Changes are saved to the audit log." actions={<Link href={`/crm/opportunities/${opportunity.id}`}>Back</Link>} />
            <FormCard onSubmit={submit} errors={errors}>
                <FormSection title="General">
                    <FormField label="Name" htmlFor="name" required error={errors.name}>
                        <Input id="name" value={data.name} hasError={Boolean(errors.name)} onChange={(e) => setData('name', e.target.value)} />
                    </FormField>
                    <FormField label="Stage" htmlFor="pipeline_stage_id" required error={errors.pipeline_stage_id}>
                        <LookupSelect id="pipeline_stage_id" value={data.pipeline_stage_id} items={stages} onChange={(value) => setData('pipeline_stage_id', value)} />
                    </FormField>
                </FormSection>
                <FormSection title="Value">
                    <FormField label="Estimated amount" htmlFor="estimated_amount" required error={errors.estimated_amount}>
                        <Input id="estimated_amount" type="number" min="0" step="0.01" value={data.estimated_amount} onChange={(e) => setData('estimated_amount', e.target.value)} />
                    </FormField>
                    <FormField label="Currency" htmlFor="currency">
                        <LookupSelect id="currency" value={data.currency} items={options.currencies} onChange={(value) => setData('currency', value)} />
                    </FormField>
                </FormSection>
                <FormSection title="Details">
                    <FormField label="Client (Customer Account)" htmlFor="customer_id">
                        <LookupSelect
                            id="customer_id"
                            value={data.customer_id}
                            items={customers.map((customer) => ({ id: customer.id, label: customer.name || customer.number }))}
                            emptyLabel="None"
                            onChange={(value) => {
                                const selectedCust = customers.find((c) => String(c.id) === value);
                                const orgId = selectedCust?.organization_id ? String(selectedCust.organization_id) : data.organization_id;
                                const contactId = selectedCust?.contact_id ? String(selectedCust.contact_id) : data.primary_contact_id;
                                setData({
                                    ...data,
                                    customer_id: value,
                                    organization_id: orgId,
                                    primary_contact_id: contactId,
                                });
                            }}
                        />
                    </FormField>
                    <FormField label="Organization" htmlFor="organization_id">
                        <LookupSelect
                            id="organization_id"
                            value={data.organization_id}
                            items={organizations.map((org) => ({ id: org.id, label: org.name }))}
                            emptyLabel="None"
                            onChange={(value) => {
                                const defaultContact = contacts.find((c) => String(c.organization_id) === value);
                                setData({
                                    ...data,
                                    organization_id: value,
                                    primary_contact_id: defaultContact ? String(defaultContact.id) : data.primary_contact_id,
                                });
                            }}
                        />
                    </FormField>
                    <FormField label="Primary contact" htmlFor="primary_contact_id">
                        <LookupSelect
                            id="primary_contact_id"
                            value={data.primary_contact_id}
                            items={(data.organization_id ? contacts.filter((c) => String(c.organization_id) === String(data.organization_id)) : contacts).map((contact) => ({
                                id: contact.id,
                                label: `${fullName(contact.first_name, contact.last_name)}${contact.title ? ` — ${contact.title}` : ''}${contact.email ? ` (${contact.email})` : ''}`,
                            }))}
                            emptyLabel="None"
                            onChange={(value) => setData('primary_contact_id', value)}
                        />
                    </FormField>
                    {can_assign && (
                        <>
                            <FormField label="Owner" htmlFor="owner_id" error={errors.owner_id}>
                                <LookupSelect id="owner_id" value={data.owner_id} items={users} onChange={(value) => setData('owner_id', value)} />
                            </FormField>
                            <FormField label="Assigned to" htmlFor="assigned_to_id">
                                <LookupSelect id="assigned_to_id" value={data.assigned_to_id} items={users} emptyLabel="Unassigned" onChange={(value) => setData('assigned_to_id', value)} />
                            </FormField>
                            {organizationalUnits.length > 0 && (
                                <FormField label="Responsible team (Optional)" htmlFor="organizational_unit_id" error={errors.organizational_unit_id}>
                                    <LookupSelect
                                        id="organizational_unit_id"
                                        value={data.organizational_unit_id}
                                        items={organizationalUnits}
                                        emptyLabel="Auto (from assignee / owner)"
                                        onChange={(value) => setData('organizational_unit_id', value)}
                                    />
                                </FormField>
                            )}
                        </>
                    )}
                </FormSection>
                <FormSection title="Timeline">
                    <FormField label="Expected close" htmlFor="expected_close_date">
                        <Input id="expected_close_date" type="date" value={data.expected_close_date} onChange={(e) => setData('expected_close_date', e.target.value)} />
                    </FormField>
                </FormSection>
                <FormSection title="Probability">
                    <FormField label="Win probability (%)" htmlFor="probability" error={errors.probability}>
                        <Input
                            id="probability"
                            type="number"
                            min="0"
                            max="100"
                            step="1"
                            placeholder="0-100"
                            value={data.probability}
                            onChange={(e) => setData('probability', e.target.value)}
                        />
                    </FormField>
                </FormSection>

                <FormSection title="Notes & Product">
                    <FormField label="Notes" htmlFor="notes">
                        <Textarea id="notes" value={data.notes} onChange={(e) => setData('notes', e.target.value)} />
                    </FormField>
                </FormSection>
                <FormSection title="Custom Fields">
                    <CustomFieldsForm
                        entityType="opportunity"
                        definitions={fieldDefinitions}
                        values={data.custom_fields}
                        errors={errors}
                        onChange={(key, value) => setData('custom_fields', { ...data.custom_fields, [key]: value })}
                    />
                </FormSection>

                <OpportunityLines items={data.line_items} products={products} onChange={(items) => setData('line_items', items)} />

                <Button type="submit" loading={processing}>
                    Save changes
                </Button>
            </FormCard>
        </>
    );
}

OpportunityEdit.layout = (page: ReactNode) => <AppLayout>{page}</AppLayout>;
