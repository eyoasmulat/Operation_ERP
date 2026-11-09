import { useForm } from '@inertiajs/react';
import type { FormEvent } from 'react';
import type { LeadFormData, Option, StatusOption } from '../../types/crm';
import FormSection from './form-section';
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
    statuses?: StatusOption[];
    method: 'post' | 'put';
    url: string;
    submitLabel: string;
    cancelHref: string;
};

export default function LeadForm({
    initial,
    sources,
    owners,
    statuses = [],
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
        <form onSubmit={submit} className="max-w-4xl space-y-6">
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
                    <Select
                        id="source_id"
                        value={data.source_id}
                        onChange={(e) => setData('source_id', e.target.value)}
                        hasError={!!errors.source_id}
                    >
                        <option value="">Not set</option>
                        {sources.map((source) => (
                            <option key={source.id} value={source.id}>
                                {source.name}
                            </option>
                        ))}
                    </Select>
                </FormField>
                <FormField label="Assignment" htmlFor="assignment_mode" error={errors.assignment_mode} required>
                    <Select
                        id="assignment_mode"
                        value={data.assignment_mode}
                        onChange={(e) => setData('assignment_mode', e.target.value as LeadFormData['assignment_mode'])}
                        hasError={!!errors.assignment_mode}
                    >
                        <option value="manual">Manual</option>
                        <option value="automatic">Automatic</option>
                    </Select>
                </FormField>
                {data.assignment_mode === 'manual' ? (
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
                ) : (
                    <p className="text-sm text-slate-500 md:col-span-2">
                        The system assigns the owner using round robin or workload, whichever is set under Access, System settings, CRM.
                    </p>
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
