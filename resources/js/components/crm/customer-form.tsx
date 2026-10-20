import { useForm } from '@inertiajs/react';
import type { FormEvent } from 'react';
import type { CustomerFormData, Option } from '../../types/crm';
import Button from '../ui/button';
import ButtonLink from '../ui/button-link';
import FormField from '../ui/form-field';
import Input from '../ui/input';
import Select from '../ui/select';
import Textarea from '../ui/textarea';
import ValidationSummary from '../ui/validation-summary';

type Props = {
    initial: CustomerFormData;
    contacts: Option[];
    method: 'post' | 'put';
    url: string;
    submitLabel: string;
    cancelHref: string;
    organizationLocked?: boolean;
};

export default function CustomerForm({
    initial,
    contacts,
    method,
    url,
    submitLabel,
    cancelHref,
    organizationLocked = false,
}: Props) {
    const form = useForm<CustomerFormData>(initial);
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
        <form onSubmit={submit} className="max-w-3xl space-y-4 rounded-xl bg-white p-6 shadow-sm ring-1 ring-slate-200">
            <ValidationSummary errors={errors} />

            <div className="grid gap-4 md:grid-cols-2">
                <FormField label="Organization" htmlFor="organization_name" error={errors.organization_name} required>
                    <Input
                        id="organization_name"
                        value={data.organization_name}
                        onChange={(e) => setData('organization_name', e.target.value)}
                        hasError={!!errors.organization_name}
                        disabled={organizationLocked}
                    />
                </FormField>
                <FormField label="Primary contact" htmlFor="primary_contact_id" error={errors.primary_contact_id}>
                    <Select
                        id="primary_contact_id"
                        value={data.primary_contact_id}
                        onChange={(e) => setData('primary_contact_id', e.target.value)}
                        hasError={!!errors.primary_contact_id}
                    >
                        <option value="">None</option>
                        {contacts.map((contact) => (
                            <option key={contact.id} value={contact.id}>
                                {contact.name}
                            </option>
                        ))}
                    </Select>
                </FormField>
            </div>

            <FormField label="Notes" htmlFor="notes" error={errors.notes}>
                <Textarea id="notes" value={data.notes} onChange={(e) => setData('notes', e.target.value)} hasError={!!errors.notes} />
            </FormField>

            <div className="flex items-center gap-2">
                <Button type="submit" loading={processing}>
                    {submitLabel}
                </Button>
                <ButtonLink href={cancelHref} variant="secondary">
                    Cancel
                </ButtonLink>
            </div>
        </form>
    );
}
