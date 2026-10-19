import { useForm } from '@inertiajs/react';
import type { FormEvent } from 'react';
import type { LeadFormData, Option } from '../../types/crm';
import Button from '../ui/button';
import ButtonLink from '../ui/button-link';
import FormField from '../ui/form-field';
import Input from '../ui/input';
import Select from '../ui/select';
import Textarea from '../ui/textarea';
import ValidationSummary from '../ui/validation-summary';

type Props = {
    initial: LeadFormData;
    sources: Option[];
    owners: Option[];
    method: 'post' | 'put';
    url: string;
    submitLabel: string;
    cancelHref: string;
};

export default function LeadForm({ initial, sources, owners, method, url, submitLabel, cancelHref }: Props) {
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
        <form onSubmit={submit} className="max-w-3xl space-y-4 rounded-xl bg-white p-6 shadow-sm ring-1 ring-slate-200">
            <ValidationSummary errors={errors} />

            <div className="grid gap-4 md:grid-cols-2">
                <FormField label="Contact name" htmlFor="name" error={errors.name} required>
                    <Input id="name" value={data.name} onChange={(e) => setData('name', e.target.value)} hasError={!!errors.name} />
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
                <FormField label="Lead source" htmlFor="lead_source_id" error={errors.lead_source_id}>
                    <Select
                        id="lead_source_id"
                        value={data.lead_source_id}
                        onChange={(e) => setData('lead_source_id', e.target.value)}
                        hasError={!!errors.lead_source_id}
                    >
                        <option value="">Not set</option>
                        {sources.map((source) => (
                            <option key={source.id} value={source.id}>
                                {source.name}
                            </option>
                        ))}
                    </Select>
                </FormField>
                <FormField label="Owner" htmlFor="owner_id" error={errors.owner_id}>
                    <Select
                        id="owner_id"
                        value={data.owner_id}
                        onChange={(e) => setData('owner_id', e.target.value)}
                        hasError={!!errors.owner_id}
                    >
                        <option value="">Me</option>
                        {owners.map((owner) => (
                            <option key={owner.id} value={owner.id}>
                                {owner.name}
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
