import { FormEvent } from 'react';
import { Head, Link, useForm } from '@inertiajs/react';
import type { ReactNode } from 'react';
import CustomFieldsForm from '../../../components/crm/custom-fields-form';
import PageHeader from '../../../components/common/page-header';
import Button from '../../../components/ui/button';
import FormField from '../../../components/ui/form-field';
import Input from '../../../components/ui/input';
import Select from '../../../components/ui/select';
import Textarea from '../../../components/ui/textarea';
import ValidationSummary from '../../../components/ui/validation-summary';
import AppLayout from '../../../layouts/app-layout';
import type { CrmLookups } from '../../../types/crm';

export default function OrganizationCreate({ fieldDefinitions = [], lookupOptions }: CrmLookups) {
    const industries = lookupOptions?.industries ?? [];
    const { data, setData, post, processing, errors } = useForm({
        name: '',
        email: '',
        phone: '',
        website: '',
        industry: '',
        industry_id: '' as string | number,
        city: '',
        country: '',
        address: '',
        notes: '',
        custom_fields: {} as Record<string, string | boolean>,
    });

    function submit(event: FormEvent) {
        event.preventDefault();
        post('/crm/organizations');
    }

    return (
        <>
            <Head title="New organization" />
            <PageHeader breadcrumbs={[{ label: 'CRM' }, { label: 'Organizations', href: '/crm/organizations' }, { label: "New organization" }]} title="New organization" description="Fields marked * are required." actions={<Link href="/crm/organizations">Back</Link>} />
            <form onSubmit={submit} className="space-y-6 rounded-2xl border border-border bg-card p-6" noValidate>
                <ValidationSummary errors={errors} />
                <div className="grid gap-4 md:grid-cols-2">
                    <FormField label="Name" htmlFor="name" required error={errors.name}>
                        <Input id="name" value={data.name} hasError={Boolean(errors.name)} onChange={(e) => setData('name', e.target.value)} />
                    </FormField>
                    <FormField label="Email" htmlFor="email" error={errors.email}>
                        <Input id="email" type="email" value={data.email} onChange={(e) => setData('email', e.target.value)} />
                    </FormField>
                    <FormField label="Phone" htmlFor="phone">
                        <Input id="phone" value={data.phone} onChange={(e) => setData('phone', e.target.value)} />
                    </FormField>
                    <FormField label="Website" htmlFor="website">
                        <Input id="website" value={data.website} onChange={(e) => setData('website', e.target.value)} />
                    </FormField>
                    <FormField label="Industry" htmlFor="industry" error={errors.industry || errors.industry_id}>
                        {industries.length > 0 ? (
                            <Select
                                id="industry"
                                value={data.industry_id ? String(data.industry_id) : (industries.find((i) => i.label === data.industry || i.code === data.industry)?.id ? String(industries.find((i) => i.label === data.industry || i.code === data.industry)!.id) : '')}
                                hasError={Boolean(errors.industry || errors.industry_id)}
                                onChange={(e) => {
                                    const val = e.target.value;
                                    const selected = industries.find((i) => String(i.id) === val);
                                    if (selected) {
                                        setData((prev) => ({
                                            ...prev,
                                            industry_id: selected.id,
                                            industry: selected.label,
                                        }));
                                    } else {
                                        setData((prev) => ({
                                            ...prev,
                                            industry_id: '',
                                            industry: '',
                                        }));
                                    }
                                }}
                            >
                                <option value="">Select industry…</option>
                                {industries.map((item) => (
                                    <option key={item.id} value={String(item.id)}>
                                        {item.label}
                                    </option>
                                ))}
                            </Select>
                        ) : (
                            <Input id="industry" value={data.industry} onChange={(e) => setData('industry', e.target.value)} />
                        )}
                    </FormField>
                    <FormField label="City" htmlFor="city">
                        <Input id="city" value={data.city} onChange={(e) => setData('city', e.target.value)} />
                    </FormField>
                    <FormField label="Country" htmlFor="country">
                        <Input id="country" value={data.country} onChange={(e) => setData('country', e.target.value)} />
                    </FormField>
                </div>
                <FormField label="Address" htmlFor="address">
                    <Textarea id="address" value={data.address} onChange={(e) => setData('address', e.target.value)} />
                </FormField>
                <FormField label="Notes" htmlFor="notes">
                    <Textarea id="notes" value={data.notes} onChange={(e) => setData('notes', e.target.value)} />
                </FormField>
                <CustomFieldsForm
                    entityType="organization"
                    definitions={fieldDefinitions}
                    values={data.custom_fields}
                    errors={errors}
                    onChange={(key, value) => setData('custom_fields', { ...data.custom_fields, [key]: value })}
                />
                <Button type="submit" loading={processing}>
                    Create organization
                </Button>
            </form>
        </>
    );
}

OrganizationCreate.layout = (page: ReactNode) => <AppLayout>{page}</AppLayout>;
