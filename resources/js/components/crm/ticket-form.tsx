import { useForm } from '@inertiajs/react';
import type { FormEvent } from 'react';
import type { Option, TicketFormData } from '../../types/crm';
import Button from '../ui/button';
import ButtonLink from '../ui/button-link';
import FormField from '../ui/form-field';
import Input from '../ui/input';
import Select from '../ui/select';
import Textarea from '../ui/textarea';
import ValidationSummary from '../ui/validation-summary';

type Props = {
    initial: TicketFormData;
    customers: { id: number; label: string }[];
    users: Option[];
    url: string;
    submitLabel: string;
    cancelHref: string;
};

export default function TicketForm({ initial, customers, users, url, submitLabel, cancelHref }: Props) {
    const form = useForm<TicketFormData>(initial);
    const { data, setData, errors, processing } = form;

    function submit(event: FormEvent) {
        event.preventDefault();
        form.post(url);
    }

    return (
        <form onSubmit={submit} className="space-y-4 rounded-xl bg-white p-6 shadow-sm ring-1 ring-slate-200">
            <ValidationSummary errors={errors} />

            <div className="grid gap-4 md:grid-cols-2">
                <FormField label="Customer" htmlFor="customer_id" error={errors.customer_id} required>
                    <Select
                        id="customer_id"
                        value={data.customer_id}
                        onChange={(e) => setData('customer_id', e.target.value)}
                        hasError={!!errors.customer_id}
                    >
                        <option value="">Select a customer</option>
                        {customers.map((customer) => (
                            <option key={customer.id} value={customer.id}>
                                {customer.label}
                            </option>
                        ))}
                    </Select>
                </FormField>
                <FormField label="Priority" htmlFor="priority" error={errors.priority} required>
                    <Select
                        id="priority"
                        value={data.priority}
                        onChange={(e) => setData('priority', e.target.value)}
                        hasError={!!errors.priority}
                    >
                        <option value="low">Low</option>
                        <option value="medium">Medium</option>
                        <option value="high">High</option>
                    </Select>
                </FormField>
                <FormField label="Subject" htmlFor="subject" error={errors.subject} required>
                    <Input
                        id="subject"
                        value={data.subject}
                        onChange={(e) => setData('subject', e.target.value)}
                        hasError={!!errors.subject}
                    />
                </FormField>
                <FormField label="Assigned to" htmlFor="assigned_to_id" error={errors.assigned_to_id}>
                    <Select
                        id="assigned_to_id"
                        value={data.assigned_to_id}
                        onChange={(e) => setData('assigned_to_id', e.target.value)}
                        hasError={!!errors.assigned_to_id}
                    >
                        <option value="">Unassigned</option>
                        {users.map((user) => (
                            <option key={user.id} value={user.id}>
                                {user.name}
                            </option>
                        ))}
                    </Select>
                </FormField>
            </div>

            <FormField label="Description" htmlFor="body" error={errors.body}>
                <Textarea id="body" value={data.body} onChange={(e) => setData('body', e.target.value)} hasError={!!errors.body} />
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
