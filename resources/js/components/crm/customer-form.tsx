import { useForm } from '@inertiajs/react';
import type { FormEvent } from 'react';
import type { CustomerFormData, Option } from '../../types/crm';
import Button from '../ui/button';
import ButtonLink from '../ui/button-link';
import FormField from '../ui/form-field';
import Select from '../ui/select';
import Textarea from '../ui/textarea';
import ValidationSummary from '../ui/validation-summary';

type Props = {
    initial: CustomerFormData;
    organizations?: Option[];
    contacts?: Option[];
    method: 'post' | 'put';
    url: string;
    submitLabel: string;
    cancelHref: string;
    identityLocked?: boolean;
};

export default function CustomerForm({
    initial,
    organizations = [],
    contacts = [],
    method,
    url,
    submitLabel,
    cancelHref,
    identityLocked = false,
}: Props) {
    const form = useForm<CustomerFormData>(initial);
    const { data, setData, errors, processing } = form;
    const isOrganization = data.party_type === 'organization';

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
                <FormField label="Party type" htmlFor="party_type" error={errors.party_type} required>
                    <Select
                        id="party_type"
                        value={data.party_type}
                        onChange={(e) => setData('party_type', e.target.value)}
                        hasError={!!errors.party_type}
                        disabled={identityLocked}
                    >
                        <option value="organization">Organization</option>
                        <option value="individual">Individual</option>
                    </Select>
                </FormField>
                <FormField label="Status" htmlFor="status" error={errors.status}>
                    <Select id="status" value={data.status} onChange={(e) => setData('status', e.target.value)} hasError={!!errors.status}>
                        <option value="active">Active</option>
                        <option value="inactive">Inactive</option>
                    </Select>
                </FormField>
                {isOrganization ? (
                    <FormField label="Organization" htmlFor="organization_id" error={errors.organization_id} required>
                        <Select
                            id="organization_id"
                            value={data.organization_id}
                            onChange={(e) => setData('organization_id', e.target.value)}
                            hasError={!!errors.organization_id}
                            disabled={identityLocked}
                        >
                            <option value="">Select organization</option>
                            {organizations.map((organization) => (
                                <option key={organization.id} value={organization.id}>
                                    {organization.name}
                                </option>
                            ))}
                        </Select>
                    </FormField>
                ) : (
                    <FormField label="Contact" htmlFor="contact_id" error={errors.contact_id} required>
                        <Select
                            id="contact_id"
                            value={data.contact_id}
                            onChange={(e) => setData('contact_id', e.target.value)}
                            hasError={!!errors.contact_id}
                            disabled={identityLocked}
                        >
                            <option value="">Select contact</option>
                            {contacts.map((contact) => (
                                <option key={contact.id} value={contact.id}>
                                    {contact.name}
                                </option>
                            ))}
                        </Select>
                    </FormField>
                )}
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
