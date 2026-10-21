import { useForm } from '@inertiajs/react';
import type { FormEvent } from 'react';
import type { ContactFormData, Option } from '../../types/crm';
import Button from '../ui/button';
import ButtonLink from '../ui/button-link';
import FormField from '../ui/form-field';
import Input from '../ui/input';
import Select from '../ui/select';
import Textarea from '../ui/textarea';
import ValidationSummary from '../ui/validation-summary';

type Props = {
    initial: ContactFormData;
    organizations?: Option[];
    method: 'post' | 'put';
    url: string;
    submitLabel: string;
};

export default function ContactForm({ initial, organizations = [], method, url, submitLabel }: Props) {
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
        <form onSubmit={submit} className="max-w-3xl space-y-4 rounded-xl bg-white p-6 shadow-sm ring-1 ring-slate-200">
            <ValidationSummary errors={errors} />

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
                    <Select
                        id="organization_id"
                        value={data.organization_id}
                        onChange={(e) => setData('organization_id', e.target.value)}
                        hasError={!!errors.organization_id}
                    >
                        <option value="">None</option>
                        {organizations.map((organization) => (
                            <option key={organization.id} value={organization.id}>
                                {organization.name}
                            </option>
                        ))}
                    </Select>
                </FormField>
                <FormField label="Title" htmlFor="title" error={errors.title}>
                    <Input id="title" value={data.title} onChange={(e) => setData('title', e.target.value)} hasError={!!errors.title} />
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

            <FormField label="Notes" htmlFor="notes" error={errors.notes}>
                <Textarea id="notes" value={data.notes} onChange={(e) => setData('notes', e.target.value)} hasError={!!errors.notes} />
            </FormField>

            <div className="flex items-center gap-2">
                <Button type="submit" loading={processing}>
                    {submitLabel}
                </Button>
                <ButtonLink href="/crm/contacts" variant="secondary">
                    Cancel
                </ButtonLink>
            </div>
        </form>
    );
}
