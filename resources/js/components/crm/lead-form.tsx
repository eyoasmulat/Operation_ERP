import { useForm } from '@inertiajs/react';
import type { FormEvent } from 'react';
import type { FieldDefinition, LeadFormData, OpportunityLine, Option, StatusOption } from '../../types/crm';
import CustomFieldsForm from './custom-fields-form';
import FormSection from './form-section';
import OpportunityLines, { type Product } from './opportunity-lines';
import Button from '../ui/button';
import ButtonLink from '../ui/button-link';
import FormField from '../ui/form-field';
import Input from '../ui/input';
import Select from '../ui/select';
import Textarea from '../ui/textarea';
import ValidationSummary from '../ui/validation-summary';
import { SearchableSelect } from '../common/searchable-select';

type Props = {
    initial: LeadFormData;
    sources: Option[];
    owners: Option[];
    organizationalUnits?: Option[];
    canAssign?: boolean;
    statuses?: StatusOption[];
    definitions?: FieldDefinition[];
    products?: Product[];
    method: 'post' | 'put';
    url: string;
    submitLabel: string;
    cancelHref: string;
};

export default function LeadForm({
    initial,
    sources,
    owners,
    organizationalUnits = [],
    canAssign = false,
    statuses = [],
    definitions = [],
    products = [],
    method,
    url,
    submitLabel,
    cancelHref,
}: Props) {
    const form = useForm<LeadFormData>(initial);
    const { data, setData, errors, processing } = form;

    function submit(event: FormEvent) {
        event.preventDefault();

        if (method === 'post') {
            form.post(url);
        } else {
            form.put(url);
        }
    }

    return (
        <form onSubmit={submit} className="w-full space-y-6">
            <ValidationSummary errors={errors} />

            <FormSection title="Lead details">
                <div className="grid gap-4 md:grid-cols-2">
                    <FormField label="First name" htmlFor="first_name" error={errors.first_name} required>
                        <Input
                            id="first_name"
                            value={data.first_name}
                            onChange={(e) => setData('first_name', e.target.value)}
                            hasError={!!errors.first_name}
                        />
                    </FormField>
                    <FormField label="Last name" htmlFor="last_name" error={errors.last_name} required>
                        <Input
                            id="last_name"
                            value={data.last_name}
                            onChange={(e) => setData('last_name', e.target.value)}
                            hasError={!!errors.last_name}
                        />
                    </FormField>
                    <FormField label="Company" htmlFor="company_name" error={errors.company_name}>
                        <Input
                            id="company_name"
                            value={data.company_name}
                            onChange={(e) => setData('company_name', e.target.value)}
                            hasError={!!errors.company_name}
                        />
                    </FormField>
                    <FormField label="Email" htmlFor="email" error={errors.email}>
                        <Input
                            id="email"
                            type="email"
                            value={data.email}
                            onChange={(e) => setData('email', e.target.value)}
                            hasError={!!errors.email}
                        />
                    </FormField>
                    <FormField label="Phone" htmlFor="phone" error={errors.phone}>
                        <Input id="phone" value={data.phone} onChange={(e) => setData('phone', e.target.value)} hasError={!!errors.phone} />
                    </FormField>
                </div>
            </FormSection>

            <FormSection title="Ownership">
                <div className="grid gap-4 md:grid-cols-2">
                    <FormField label="Lead source" htmlFor="source_id" error={errors.source_id}>
                        <SearchableSelect
                            id="source_id"
                            options={sources.map((source) => ({ value: String(source.id), label: source.name }))}
                            value={data.source_id ? String(data.source_id) : ''}
                            onChange={(val) => setData('source_id', val)}
                            placeholder="Not set"
                            searchPlaceholder="Search sources…"
                            clearable
                            hasError={!!errors.source_id}
                        />
                    </FormField>
                    {canAssign && (
                        <FormField label="Owner" htmlFor="owner_id" error={errors.owner_id}>
                            <SearchableSelect
                                id="owner_id"
                                options={owners.map((owner) => ({ value: String(owner.id), label: owner.name }))}
                                value={data.owner_id}
                                onChange={(val) => setData('owner_id', val)}
                                placeholder="Me"
                                searchPlaceholder="Search owners…"
                                clearable
                                hasError={!!errors.owner_id}
                            />
                        </FormField>
                    )}
                    {canAssign && organizationalUnits.length > 0 && (
                        <FormField label="Responsible team (Optional)" htmlFor="organizational_unit_id" error={errors.organizational_unit_id}>
                            <SearchableSelect
                                id="organizational_unit_id"
                                options={organizationalUnits.map((unit) => ({ value: String(unit.id), label: unit.name }))}
                                value={data.organizational_unit_id ?? ''}
                                onChange={(val) => setData('organizational_unit_id', val)}
                                placeholder="Auto (from assignee / owner)"
                                searchPlaceholder="Search teams…"
                                clearable
                                hasError={!!errors.organizational_unit_id}
                            />
                        </FormField>
                    )}
                    {method === 'put' && (
                        <FormField label="Status" htmlFor="status" error={errors.status} required>
                            <Select
                                id="status"
                                value={data.status ?? ''}
                                onChange={(e) => setData('status', e.target.value)}
                                hasError={!!errors.status}
                            >
                                {statuses.map((status) => {
                                    const value = status.value ?? status.key ?? '';

                                    return (
                                        <option key={value} value={value}>
                                            {status.label}
                                        </option>
                                    );
                                })}
                            </Select>
                        </FormField>
                    )}
                </div>
            </FormSection>

            <FormSection title="Notes">
                <FormField label="Notes" htmlFor="notes" error={errors.notes}>
                    <Textarea id="notes" value={data.notes} onChange={(e) => setData('notes', e.target.value)} hasError={!!errors.notes} />
                </FormField>
            </FormSection>

            {products.length > 0 && (
                <FormSection title="Products of interest">
                    <OpportunityLines items={data.line_items ?? []} products={products} onChange={(line_items) => setData('line_items', line_items)} />
                    {errors.line_items && <p className="text-sm text-destructive">{errors.line_items}</p>}
                </FormSection>
            )}

            <FormSection title="Custom Fields">
                <CustomFieldsForm
                    entityType="lead"
                    definitions={definitions}
                    values={data.custom_fields ?? {}}
                    errors={errors}
                    onChange={(key, value) => setData('custom_fields', { ...(data.custom_fields ?? {}), [key]: value })}
                />
            </FormSection>

            <div className="flex items-center justify-end gap-2">
                <ButtonLink href={cancelHref} variant="secondary">
                    Cancel
                </ButtonLink>
                <Button type="submit" loading={processing}>
                    {submitLabel}
                </Button>
            </div>
        </form>
    );
}
