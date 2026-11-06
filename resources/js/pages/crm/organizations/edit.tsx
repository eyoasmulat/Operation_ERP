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
import type { CrmLookups, OrganizationRow } from '../../../types/crm';

type Props = CrmLookups & { organization: OrganizationRow; customFields?: Record<string, string | number | boolean | null> };

export default function OrganizationEdit({ organization, users = [], fieldDefinitions = [], customFields = {}, lookupOptions }: Props) {
    const industries = lookupOptions?.industries ?? [];
    const orgTypes = lookupOptions?.organization_types ?? [];
    const { data, setData, put, processing, errors } = useForm({
        name: organization.name,
        legal_name: organization.legal_name ?? '',
        tax_identifier: organization.tax_identifier ?? '',
        organization_type_id: organization.organization_type_id ? String(organization.organization_type_id) : '',
        email: organization.email ?? '',
        phone: organization.phone ?? '',
        website: organization.website ?? '',
        industry: organization.industry ?? '',
        industry_id: organization.industry_id
            ? String(organization.industry_id)
            : (industries.find((i) => i.label === organization.industry || i.code === organization.industry)?.id
                ? String(industries.find((i) => i.label === organization.industry || i.code === organization.industry)!.id)
                : ''),
        address_line_1: organization.address_line_1 ?? '',
        address_line_2: organization.address_line_2 ?? '',
        city: organization.city ?? '',
        region: organization.region ?? '',
        postal_code: organization.postal_code ?? '',
        country: organization.country ?? '',
        country_code: organization.country_code ?? '',
        is_active: organization.is_active ?? true,
        address: organization.address ?? '',
        notes: organization.notes ?? '',
        owner_id: String(organization.owner_id ?? organization.owner?.id ?? ''),
        custom_fields: Object.fromEntries(Object.entries(customFields).map(([key, value]) => [key, value ?? ''])),
    });

    function submit(event: FormEvent) {
        event.preventDefault();
        put(`/crm/organizations/${organization.id}`);
    }

    return (
        <>
            <Head title={`Edit ${organization.number ?? organization.name}`} />
            <PageHeader
                breadcrumbs={[
                    { label: 'CRM' },
                    { label: 'Organizations', href: '/crm/organizations' },
                    { label: 'Edit' },
                ]}
                title={`Edit ${organization.name}`}
                description="Changes are saved to the audit log."
                actions={<Link href={`/crm/organizations/${organization.id}`}>Cancel</Link>}
            />
            <form onSubmit={submit} className="space-y-6 rounded-2xl border border-border bg-card p-6" noValidate>
                <ValidationSummary errors={errors} />

                <div>
                    <h3 className="mb-4 text-sm font-semibold uppercase tracking-wider text-muted-foreground">General Information</h3>
                    <div className="grid gap-4 md:grid-cols-2">
                        <FormField label="Trading Name" htmlFor="name" required error={errors.name}>
                            <Input
                                id="name"
                                placeholder="e.g. Acme Corporation"
                                value={data.name}
                                hasError={Boolean(errors.name)}
                                onChange={(e) => setData('name', e.target.value)}
                            />
                        </FormField>
                        <FormField label="Legal Name" htmlFor="legal_name" error={errors.legal_name}>
                            <Input
                                id="legal_name"
                                placeholder="Registered legal entity name"
                                value={data.legal_name}
                                onChange={(e) => setData('legal_name', e.target.value)}
                            />
                        </FormField>
                        <FormField label="Tax Identifier / VAT" htmlFor="tax_identifier" error={errors.tax_identifier}>
                            <Input
                                id="tax_identifier"
                                placeholder="e.g. TIN / VAT / EIN"
                                value={data.tax_identifier}
                                onChange={(e) => setData('tax_identifier', e.target.value)}
                            />
                        </FormField>
                        {orgTypes.length > 0 && (
                            <FormField label="Organization Type" htmlFor="organization_type_id" error={errors.organization_type_id}>
                                <Select
                                    id="organization_type_id"
                                    value={data.organization_type_id}
                                    onChange={(e) => setData('organization_type_id', e.target.value)}
                                >
                                    <option value="">Select organization type…</option>
                                    {orgTypes.map((type) => (
                                        <option key={type.id} value={String(type.id)}>
                                            {type.label || type.name}
                                        </option>
                                    ))}
                                </Select>
                            </FormField>
                        )}
                        <FormField label="Industry" htmlFor="industry" error={errors.industry || errors.industry_id}>
                            {industries.length > 0 ? (
                                <Select
                                    id="industry"
                                    value={
                                        data.industry_id
                                            ? String(data.industry_id)
                                            : (industries.find((i) => i.label === data.industry || i.code === data.industry)?.id
                                                ? String(industries.find((i) => i.label === data.industry || i.code === data.industry)!.id)
                                                : '')
                                    }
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
                        <FormField label="Owner" htmlFor="owner_id" required error={errors.owner_id}>
                            <Select id="owner_id" value={data.owner_id} onChange={(e) => setData('owner_id', e.target.value)}>
                                <option value="">Select owner…</option>
                                {users.map((user) => (
                                    <option key={user.id} value={user.id}>
                                        {user.name}
                                    </option>
                                ))}
                            </Select>
                        </FormField>
                    </div>
                </div>

                <div>
                    <h3 className="mb-4 text-sm font-semibold uppercase tracking-wider text-muted-foreground">Contact Details</h3>
                    <div className="grid gap-4 md:grid-cols-3">
                        <FormField label="Email" htmlFor="email" error={errors.email}>
                            <Input id="email" type="email" placeholder="info@company.com" value={data.email} onChange={(e) => setData('email', e.target.value)} />
                        </FormField>
                        <FormField label="Phone" htmlFor="phone" error={errors.phone}>
                            <Input id="phone" placeholder="+1..." value={data.phone} onChange={(e) => setData('phone', e.target.value)} />
                        </FormField>
                        <FormField label="Website" htmlFor="website" error={errors.website}>
                            <Input id="website" placeholder="https://..." value={data.website} onChange={(e) => setData('website', e.target.value)} />
                        </FormField>
                    </div>
                </div>

                <div>
                    <h3 className="mb-4 text-sm font-semibold uppercase tracking-wider text-muted-foreground">Address & Location</h3>
                    <div className="grid gap-4 md:grid-cols-2">
                        <FormField label="Address Line 1" htmlFor="address_line_1" error={errors.address_line_1}>
                            <Input
                                id="address_line_1"
                                placeholder="Street address or P.O. Box"
                                value={data.address_line_1}
                                onChange={(e) => setData('address_line_1', e.target.value)}
                            />
                        </FormField>
                        <FormField label="Address Line 2" htmlFor="address_line_2" error={errors.address_line_2}>
                            <Input
                                id="address_line_2"
                                placeholder="Suite, unit, building, floor"
                                value={data.address_line_2}
                                onChange={(e) => setData('address_line_2', e.target.value)}
                            />
                        </FormField>
                        <FormField label="City" htmlFor="city" error={errors.city}>
                            <Input id="city" value={data.city} onChange={(e) => setData('city', e.target.value)} />
                        </FormField>
                        <FormField label="State / Region" htmlFor="region" error={errors.region}>
                            <Input id="region" value={data.region} onChange={(e) => setData('region', e.target.value)} />
                        </FormField>
                        <FormField label="Postal Code" htmlFor="postal_code" error={errors.postal_code}>
                            <Input id="postal_code" value={data.postal_code} onChange={(e) => setData('postal_code', e.target.value)} />
                        </FormField>
                        <div className="grid grid-cols-2 gap-2">
                            <FormField label="Country" htmlFor="country" error={errors.country}>
                                <Input id="country" value={data.country} onChange={(e) => setData('country', e.target.value)} />
                            </FormField>
                            <FormField label="Country Code" htmlFor="country_code" error={errors.country_code}>
                                <Input
                                    id="country_code"
                                    placeholder="e.g. US"
                                    maxLength={2}
                                    value={data.country_code}
                                    onChange={(e) => setData('country_code', e.target.value.toUpperCase())}
                                />
                            </FormField>
                        </div>
                    </div>
                </div>

                <div className="flex items-center gap-2">
                    <input
                        type="checkbox"
                        id="is_active"
                        className="h-4 w-4 rounded border-border"
                        checked={data.is_active}
                        onChange={(e) => setData('is_active', e.target.checked)}
                    />
                    <label htmlFor="is_active" className="text-sm font-medium text-foreground cursor-pointer">
                        Active organization
                    </label>
                </div>

                <FormField label="Internal Notes" htmlFor="notes" error={errors.notes}>
                    <Textarea id="notes" placeholder="Additional notes about this organization..." value={data.notes} onChange={(e) => setData('notes', e.target.value)} />
                </FormField>

                <CustomFieldsForm
                    entityType="organization"
                    definitions={fieldDefinitions}
                    values={data.custom_fields}
                    errors={errors}
                    onChange={(key, value) => setData('custom_fields', { ...data.custom_fields, [key]: value })}
                />

                <Button type="submit" loading={processing}>
                    Save organization
                </Button>
            </form>
        </>
    );
}

OrganizationEdit.layout = (page: ReactNode) => <AppLayout>{page}</AppLayout>;
