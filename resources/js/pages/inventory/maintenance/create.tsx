import type { FormEvent } from 'react';
import { useForm, usePage } from '@inertiajs/react';
import { CalendarClock, Wrench } from 'lucide-react';
import AccessShell from '@/components/access/access-shell';
import { Field, inputClass, selectClass, textareaClass } from '@/components/access/ui';
import FormPage, { FormSection } from '@/components/common/form-page';
import { Notice } from '@/components/inventory/ui';

type ItemOption = {
    id: number;
    code: string;
    name: string;
};

type PageProps = {
    items: ItemOption[];
};

type FormData = {
    item_id: string;
    issue: string;
    type: string;
    reported_at: string;
    technician: string;
    technician_email: string;
    estimated_cost: string;
    notes: string;
};

const maintenanceTypes = [
    { value: 'general', label: 'General' },
    { value: 'preventive', label: 'Preventive' },
    { value: 'corrective', label: 'Corrective' },
];

export default function MaintenanceCreate() {
    const { items } = usePage<PageProps>().props;

    const form = useForm<FormData>({
        item_id: '',
        issue: '',
        type: 'general',
        reported_at: '',
        technician: '',
        technician_email: '',
        estimated_cost: '',
        notes: '',
    });

    function submit(event: FormEvent<HTMLFormElement>): void {
        event.preventDefault();
        form.post('/inventory/maintenance');
    }

    return (
        <AccessShell title="New maintenance record" hideHeader>
            <FormPage
                breadcrumbs={[{ label: 'Inventory' }, { label: 'Maintenance', href: '/inventory/maintenance' }, { label: 'New record' }]}
                title="Report Maintenance Issue"
                description="Log a fault or planned service for an individually tracked inventory item."
                onSubmit={submit}
                errors={form.errors}
                cancelHref="/inventory/maintenance"
                submitLabel={form.processing ? 'Creating…' : 'Create record'}
                processing={form.processing}
            >
                <Notice>
                    Maintenance records are created as reported. Start and complete them from the maintenance list once work begins.
                </Notice>

                <FormSection title="Item and issue" description="Identify the affected item and describe what happened." icon={<Wrench className="size-4" />}>
                    <div className="grid gap-4 sm:grid-cols-2">
                        <Field label="Item" htmlFor="item_id" required error={form.errors.item_id}>
                            <select
                                id="item_id"
                                className={selectClass}
                                value={form.data.item_id}
                                onChange={(event) => form.setData('item_id', event.target.value)}
                            >
                                <option value="">Select an item</option>
                                {items.map((item) => (
                                    <option key={item.id} value={item.id}>
                                        {item.code} — {item.name}
                                    </option>
                                ))}
                            </select>
                        </Field>

                        <Field label="Maintenance type" htmlFor="type" error={form.errors.type}>
                            <select
                                id="type"
                                className={selectClass}
                                value={form.data.type}
                                onChange={(event) => form.setData('type', event.target.value)}
                            >
                                <option value="">Not specified</option>
                                {maintenanceTypes.map((type) => (
                                    <option key={type.value} value={type.value}>
                                        {type.label}
                                    </option>
                                ))}
                            </select>
                        </Field>
                    </div>

                    <Field label="Issue" htmlFor="issue" required error={form.errors.issue}>
                        <textarea
                            id="issue"
                            rows={3}
                            className={textareaClass}
                            value={form.data.issue}
                            onChange={(event) => form.setData('issue', event.target.value)}
                            placeholder="Describe the reported fault or required service…"
                        />
                    </Field>
                </FormSection>

                <FormSection title="Reporting and cost" description="When it was reported, who is handling it, and the estimated cost." icon={<CalendarClock className="size-4" />}>
                    <div className="grid gap-4 sm:grid-cols-2">
                        <Field label="Reported at" htmlFor="reported_at" error={form.errors.reported_at} hint="Leave empty to use the current date.">
                            <input
                                id="reported_at"
                                type="date"
                                className={inputClass}
                                value={form.data.reported_at}
                                onChange={(event) => form.setData('reported_at', event.target.value)}
                            />
                        </Field>

                        <Field label="Technician" htmlFor="technician" error={form.errors.technician}>
                            <input
                                id="technician"
                                className={inputClass}
                                value={form.data.technician}
                                onChange={(event) => form.setData('technician', event.target.value)}
                                placeholder="Optional technician name"
                            />
                        </Field>
                    </div>

                    <div className="grid gap-4 sm:grid-cols-2">
                        <Field label="Technician email" htmlFor="technician_email" error={form.errors.technician_email} hint="Used to email the assigned technician when the record is created.">
                            <input
                                id="technician_email"
                                type="email"
                                className={inputClass}
                                value={form.data.technician_email}
                                onChange={(event) => form.setData('technician_email', event.target.value)}
                                placeholder="technician@example.com"
                            />
                        </Field>

                        <Field label="Estimated cost" htmlFor="estimated_cost" error={form.errors.estimated_cost}>
                            <input
                                id="estimated_cost"
                                type="number"
                                min="0"
                                step="any"
                                className={inputClass}
                                value={form.data.estimated_cost}
                                onChange={(event) => form.setData('estimated_cost', event.target.value)}
                                placeholder="0.00"
                            />
                        </Field>
                    </div>

                    <Field label="Notes" htmlFor="notes" error={form.errors.notes}>
                        <textarea
                            id="notes"
                            rows={3}
                            className={textareaClass}
                            value={form.data.notes}
                            onChange={(event) => form.setData('notes', event.target.value)}
                            placeholder="Optional internal notes…"
                        />
                    </Field>
                </FormSection>
            </FormPage>
        </AccessShell>
    );
}
