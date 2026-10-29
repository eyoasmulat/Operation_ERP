import { Head, Link, useForm } from '@inertiajs/react';
import type { FormEvent, ReactNode } from 'react';
import FormCard from '../../../components/crm/form-card';
import LookupSelect from '../../../components/crm/lookup-select';
import PageHeader from '../../../components/common/page-header';
import Button from '../../../components/ui/button';
import FormField from '../../../components/ui/form-field';
import Input from '../../../components/ui/input';
import Select from '../../../components/ui/select';
import Textarea from '../../../components/ui/textarea';
import AppLayout from '../../../layouts/app-layout';
import type { Option } from '../../../types/crm';

type RelatedOption = { id: number; label: string };
type Choice = { value: string; label: string };

type Activity = {
    id: number;
    number: string;
    type: string;
    subject: string;
    body?: string | null;
    status: string;
    related_type: string;
    related_id: number;
    owner_id?: number | null;
    assigned_to_id?: number | null;
    participants?: { id: number }[];
};

type Props = {
    activity: Activity;
    users: Option[];
    relatedOptions: Record<string, RelatedOption[]>;
    types: Choice[];
    statuses: Choice[];
    relatedTypes: Choice[];
    dueAtInput: string | null;
};

export default function ActivitiesEdit({
    activity,
    users,
    relatedOptions,
    types,
    statuses,
    relatedTypes,
    dueAtInput,
}: Props) {
    const { data, setData, put, processing, errors } = useForm({
        type: activity.type,
        subject: activity.subject ?? '',
        body: activity.body ?? '',
        status: activity.status,
        due_at: dueAtInput ?? '',
        related_type: activity.related_type,
        related_id: String(activity.related_id),
        owner_id: activity.owner_id ? String(activity.owner_id) : '',
        assigned_to_id: activity.assigned_to_id ? String(activity.assigned_to_id) : '',
        participant_ids: (activity.participants ?? []).map((person) => String(person.id)),
    });

    const relatedItems = relatedOptions[data.related_type] ?? [];

    function submit(event: FormEvent) {
        event.preventDefault();
        put(`/crm/activities/${activity.id}`);
    }

    return (
        <>
            <Head title={`Edit ${activity.number}`} />
            <PageHeader breadcrumbs={[{ label: 'CRM' }, { label: 'Activities', href: '/crm/activities' }, { label: "Edit" }]} title={`Edit ${activity.number}`} description="Changes are saved to the audit log." actions={<Link href={`/crm/activities/${activity.id}`}>Back</Link>} />
            <FormCard onSubmit={submit} errors={errors}>
                <div className="grid gap-4 md:grid-cols-2">
                    <FormField label="Type" htmlFor="type" required error={errors.type}>
                        <Select id="type" value={data.type} hasError={Boolean(errors.type)} onChange={(e) => setData('type', e.target.value)}>
                            {types.map((choice) => (
                                <option key={choice.value} value={choice.value}>
                                    {choice.label}
                                </option>
                            ))}
                        </Select>
                    </FormField>
                    <FormField label="Status" htmlFor="status" error={errors.status}>
                        <Select id="status" value={data.status} hasError={Boolean(errors.status)} onChange={(e) => setData('status', e.target.value)}>
                            {statuses.map((choice) => (
                                <option key={choice.value} value={choice.value}>
                                    {choice.label}
                                </option>
                            ))}
                        </Select>
                    </FormField>
                    <FormField label="Subject" htmlFor="subject" required error={errors.subject}>
                        <Input id="subject" value={data.subject} hasError={Boolean(errors.subject)} onChange={(e) => setData('subject', e.target.value)} />
                    </FormField>
                    <FormField label="Due at" htmlFor="due_at" error={errors.due_at}>
                        <Input id="due_at" type="datetime-local" value={data.due_at} hasError={Boolean(errors.due_at)} onChange={(e) => setData('due_at', e.target.value)} />
                    </FormField>
                    <FormField label="Related to" htmlFor="related_type" required error={errors.related_type}>
                        <Select
                            id="related_type"
                            value={data.related_type}
                            hasError={Boolean(errors.related_type)}
                            onChange={(e) => {
                                setData('related_type', e.target.value);
                                setData('related_id', '');
                            }}
                        >
                            {relatedTypes.map((choice) => (
                                <option key={choice.value} value={choice.value}>
                                    {choice.label}
                                </option>
                            ))}
                        </Select>
                    </FormField>
                    <FormField label="Record" htmlFor="related_id" required error={errors.related_id}>
                        <LookupSelect
                            id="related_id"
                            value={data.related_id}
                            items={relatedItems}
                            hasError={Boolean(errors.related_id)}
                            onChange={(value) => setData('related_id', value)}
                        />
                    </FormField>
                    <FormField label="Owner" htmlFor="owner_id" error={errors.owner_id}>
                        <LookupSelect id="owner_id" value={data.owner_id} items={users} onChange={(value) => setData('owner_id', value)} />
                    </FormField>
                    <FormField label="Assignee" htmlFor="assigned_to_id" error={errors.assigned_to_id}>
                        <LookupSelect id="assigned_to_id" value={data.assigned_to_id} items={users} onChange={(value) => setData('assigned_to_id', value)} emptyLabel="Unassigned" />
                    </FormField>
                </div>
                <FormField label="Notes" htmlFor="body" error={errors.body}>
                    <Textarea id="body" value={data.body} rows={4} onChange={(e) => setData('body', e.target.value)} />
                </FormField>
                <div className="flex justify-end gap-2">
                    <Link href={`/crm/activities/${activity.id}`}>
                        <Button type="button" variant="secondary">
                            Cancel
                        </Button>
                    </Link>
                    <Button type="submit" loading={processing}>
                        Save changes
                    </Button>
                </div>
            </FormCard>
        </>
    );
}

ActivitiesEdit.layout = (page: ReactNode) => <AppLayout>{page}</AppLayout>;
