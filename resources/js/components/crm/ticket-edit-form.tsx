import { useForm } from '@inertiajs/react';
import type { FormEvent } from 'react';
import type { Option } from '../../types/crm';
import Button from '../ui/button';
import FormField from '../ui/form-field';
import Select from '../ui/select';

type Props = {
    ticket: { id: number; priority: string; assigned_to_id: number | null };
    users: Option[];
};

export default function TicketEditForm({ ticket, users }: Props) {
    const form = useForm({
        priority: ticket.priority,
        assigned_to_id: ticket.assigned_to_id ? String(ticket.assigned_to_id) : '',
    });
    const { data, setData, errors, processing } = form;

    function submit(event: FormEvent) {
        event.preventDefault();
        form.patch(`/crm/tickets/${ticket.id}`, { preserveScroll: true });
    }

    return (
        <form onSubmit={submit} className="mt-3 flex flex-wrap items-end gap-3">
            <FormField label="Priority" htmlFor="edit_priority" error={errors.priority}>
                <Select
                    id="edit_priority"
                    value={data.priority}
                    onChange={(e) => setData('priority', e.target.value)}
                    hasError={!!errors.priority}
                    className="min-w-40"
                >
                    <option value="low">Low</option>
                    <option value="medium">Medium</option>
                    <option value="high">High</option>
                </Select>
            </FormField>
            <FormField label="Assigned to" htmlFor="edit_assigned_to_id" error={errors.assigned_to_id}>
                <Select
                    id="edit_assigned_to_id"
                    value={data.assigned_to_id}
                    onChange={(e) => setData('assigned_to_id', e.target.value)}
                    hasError={!!errors.assigned_to_id}
                    className="min-w-48"
                >
                    <option value="">Unassigned</option>
                    {users.map((user) => (
                        <option key={user.id} value={user.id}>
                            {user.name}
                        </option>
                    ))}
                </Select>
            </FormField>
            <Button type="submit" loading={processing}>
                Save
            </Button>
        </form>
    );
}
