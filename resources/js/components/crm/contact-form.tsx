import { useForm } from '@inertiajs/react';
import type { FormEvent } from 'react';
import type { ContactFormData, FieldDefinition, Option } from '../../types/crm';
import CustomFieldsForm from './custom-fields-form';
import FormSection from './form-section';
import Button from '../ui/button';
import ButtonLink from '../ui/button-link';
import FormField from '../ui/form-field';
import Input from '../ui/input';
import Textarea from '../ui/textarea';
import ValidationSummary from '../ui/validation-summary';
import { SearchableSelect } from '../common/searchable-select';

type Props = {
    initial: ContactFormData;
    organizations?: Option[];
    definitions?: FieldDefinition[];
    method: 'post' | 'put';
    url: string;
    submitLabel: string;
};

export default function ContactForm({ initial, organizations = [], definitions = [], method, url, submitLabel }: Props) {
    const form = useForm<ContactFormData>(initial);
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

            <FormSection title="Contact details">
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
                    <FormField label="Organization" htmlFor="organization_id" error={errors.organization_id}>
                        <SearchableSelect
                            id="organization_id"
                            options={organizations.map((organization) => ({
                                value: String(organization.id),
                                label: organization.name,
                            }))}
                            value={data.organization_id ? String(data.organization_id) : ''}
                            onChange={(val) => setData('organization_id', val)}
                            placeholder="None"
                            searchPlaceholder="Search organizations…"
                            clearable
                            hasError={!!errors.organization_id}
                        />
                    </FormField>
                    <FormField label="Title" htmlFor="title" error={errors.title}>
                        <Input id="title" value={data.title} onChange={(e) => setData('title', e.target.value)} hasError={!!errors.title} />
                    </FormField>
                </div>
            </FormSection>

            <FormSection title="Contact information">
                <div className="grid gap-4 md:grid-cols-2">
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

            <FormSection title="Notes">
                <FormField label="Notes" htmlFor="notes" error={errors.notes}>
                    <Textarea id="notes" value={data.notes} onChange={(e) => setData('notes', e.target.value)} hasError={!!errors.notes} />
                </FormField>
            </FormSection>

            <FormSection title="Custome Fields">
                <CustomFieldsForm
                    entityType="contact"
                    definitions={definitions}
                    values={data.custom_fields ?? {}}
                    errors={errors}
                    onChange={(key, value) => setData('custom_fields', { ...(data.custom_fields ?? {}), [key]: value })}
                />
            </FormSection>

            <div className="flex items-center justify-end gap-2">
                <ButtonLink href="/crm/contacts" variant="secondary">
                    Cancel
                </ButtonLink>
                <Button type="submit" loading={processing}>
                    {submitLabel}
                </Button>
            </div>
        </form>
    );
}
