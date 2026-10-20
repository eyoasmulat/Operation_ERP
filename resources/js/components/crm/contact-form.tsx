import { useForm } from '@inertiajs/react';
import type { FormEvent } from 'react';
import type { ContactFormData } from '../../types/crm';
import Button from '../ui/button';
import ButtonLink from '../ui/button-link';
import FormField from '../ui/form-field';
import Input from '../ui/input';
import ValidationSummary from '../ui/validation-summary';

type Props = {
    initial: ContactFormData;
    method: 'post' | 'put';
    url: string;
    submitLabel: string;
};

export default function ContactForm({ initial, method, url, submitLabel }: Props) {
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
                <FormField label="Name" htmlFor="name" error={errors.name} required>
                    <Input id="name" value={data.name} onChange={(e) => setData('name', e.target.value)} hasError={!!errors.name} />
                </FormField>
                <FormField label="Organization" htmlFor="organization_name" error={errors.organization_name}>
                    <Input
                        id="organization_name"
                        value={data.organization_name}
                        onChange={(e) => setData('organization_name', e.target.value)}
                        hasError={!!errors.organization_name}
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
                <FormField label="Job title" htmlFor="job_title" error={errors.job_title}>
                    <Input
                        id="job_title"
                        value={data.job_title}
                        onChange={(e) => setData('job_title', e.target.value)}
                        hasError={!!errors.job_title}
                    />
                </FormField>
            </div>

            <div className="flex items-center gap-2">
                <Button type="submit" loading={processing}>
                    {submitLabel}
                </Button>
                <ButtonLink href="/contacts" variant="secondary">
                    Cancel
                </ButtonLink>
            </div>
        </form>
    );
}
