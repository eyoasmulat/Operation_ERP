import { FormEvent } from 'react';
import { Head, Link, useForm } from '@inertiajs/react';
import type { ReactNode } from 'react';
import CustomFieldsForm from '../../../components/crm/custom-fields-form';
import FormCard from '../../../components/crm/form-card';
import LookupSelect from '../../../components/crm/lookup-select';
import OpportunityLines from '../../../components/crm/opportunity-lines';
import PageHeader from '../../../components/common/page-header';
import Button from '../../../components/ui/button';
import FormField from '../../../components/ui/form-field';
import Input from '../../../components/ui/input';
import Textarea from '../../../components/ui/textarea';
import AppLayout from '../../../layouts/app-layout';
import { useCrmOptions } from '../../../hooks/use-crm-options';
import { fullName } from '../../../lib/format';
import type { CrmLookups, OpportunityLine } from '../../../types/crm';

export default function OpportunityCreate({
    users,
    customers = [],
    organizations = [],
    contacts = [],
    stages = [],
    products = [],
    fieldDefinitions = [],
}: CrmLookups) {
    const options = useCrmOptions();
    const defaultCurrency = options.defaultCurrency || options.currencies[0]?.value || 'USD';
    const { data, setData, post, processing, errors } = useForm({
        name: '',
        customer_id: '',
        organization_id: '',
        primary_contact_id: '',
        pipeline_stage_id: stages[0] ? String(stages[0].id) : '',
        estimated_amount: '0',
        currency: defaultCurrency,
        probability: '',
        expected_close_date: '',
        assigned_to_id: '',
        notes: '',
        line_items: [] as OpportunityLine[],
        custom_fields: {} as Record<string, string | boolean>,
    });

    function submit(event: FormEvent) {
        event.preventDefault();
        post('/crm/opportunities');
    }

    return (
        <>
            <Head title="New opportunity" />
            <PageHeader breadcrumbs={[{ label: 'CRM' }, { label: 'Opportunities', href: '/crm/opportunities' }, { label: "New opportunity" }]} title="New opportunity" description="Fields marked * are required." actions={<Link href="/crm/opportunities">Back</Link>} />
            <FormCard onSubmit={submit} errors={errors}>
                <div className="grid gap-4 md:grid-cols-2">
                    <FormField label="Name" htmlFor="name" required error={errors.name}>
                        <Input id="name" value={data.name} hasError={Boolean(errors.name)} onChange={(e) => setData('name', e.target.value)} />
                    </FormField>
                    <FormField label="Stage" htmlFor="pipeline_stage_id" required error={errors.pipeline_stage_id}>
                        <LookupSelect id="pipeline_stage_id" value={data.pipeline_stage_id} items={stages} onChange={(value) => setData('pipeline_stage_id', value)} />
                    </FormField>
                    <FormField label="Estimated amount" htmlFor="estimated_amount" required error={errors.estimated_amount}>
                        <Input id="estimated_amount" type="number" min="0" step="0.01" value={data.estimated_amount} onChange={(e) => setData('estimated_amount', e.target.value)} />
                    </FormField>
                    <FormField label="Currency" htmlFor="currency">
                        <LookupSelect id="currency" value={data.currency} items={options.currencies} onChange={(value) => setData('currency', value)} />
                    </FormField>
                    <FormField label="Customer" htmlFor="customer_id">
                        <LookupSelect
                            id="customer_id"
                            value={data.customer_id}
                            items={customers.map((customer) => ({ id: customer.id, name: customer.number }))}
                            emptyLabel="None"
                            onChange={(value) => setData('customer_id', value)}
                        />
                    </FormField>
                    <FormField label="Organization" htmlFor="organization_id">
                        <LookupSelect id="organization_id" value={data.organization_id} items={organizations} emptyLabel="None" onChange={(value) => setData('organization_id', value)} />
                    </FormField>
                    <FormField label="Primary contact" htmlFor="primary_contact_id">
                        <LookupSelect
                            id="primary_contact_id"
                            value={data.primary_contact_id}
                            items={contacts.map((contact) => ({ id: contact.id, name: fullName(contact.first_name, contact.last_name) }))}
                            emptyLabel="None"
                            onChange={(value) => setData('primary_contact_id', value)}
                        />
                    </FormField>
                    <FormField label="Expected close" htmlFor="expected_close_date">
                        <Input id="expected_close_date" type="date" value={data.expected_close_date} onChange={(e) => setData('expected_close_date', e.target.value)} />
                    </FormField>
                    <FormField label="Assigned to" htmlFor="assigned_to_id">
                        <LookupSelect id="assigned_to_id" value={data.assigned_to_id} items={users} emptyLabel="Unassigned" onChange={(value) => setData('assigned_to_id', value)} />
                    </FormField>
                    <FormField label="Win probability (%)" htmlFor="probability" error={errors.probability}>
                        <Input
                            id="probability"
                            type="number"
                            min="0"
                            max="100"
                            step="1"
                            placeholder="Defaults to stage probability"
                            value={data.probability}
                            onChange={(e) => setData('probability', e.target.value)}
                        />
                    </FormField>
                </div>
                <FormField label="Notes" htmlFor="notes">
                    <Textarea id="notes" value={data.notes} onChange={(e) => setData('notes', e.target.value)} />
                </FormField>
                <OpportunityLines items={data.line_items} products={products} onChange={(items) => setData('line_items', items)} />
                <CustomFieldsForm
                    entityType="opportunity"
                    definitions={fieldDefinitions}
                    values={data.custom_fields}
                    errors={errors}
                    onChange={(key, value) => setData('custom_fields', { ...data.custom_fields, [key]: value })}
                />
                <Button type="submit" loading={processing}>
                    Create opportunity
                </Button>
            </FormCard>
        </>
    );
}

OpportunityCreate.layout = (page: ReactNode) => <AppLayout>{page}</AppLayout>;
