import { FormEvent } from 'react';
import { useForm, usePage } from '@inertiajs/react';
import AccessShell from '../../components/access/access-shell';
import FormPage, { FormSection } from '../../components/common/form-page';
import { SearchableSelect } from '../../components/common/searchable-select';
import { Field, inputClass } from '../../components/access/ui';
import { humanize } from '../../lib/projects';

type TicketData = {
    id: number;
    ticket_type_id: number;
    title: string;
    description: string | null;
    severity: string;
    priority: string;
    organizational_unit_id: number | null;
    project_id: number | null;
    task_id: number | null;
    customer_id: number | null;
    owner_user_id: number | null;
    reviewer_user_id: number | null;
    reported_on: string | null;
    target_resolution_on: string | null;
    likelihood: string | null;
    impact: string | null;
    investigation_notes: string | null;
    root_cause: string | null;
    resolution: string | null;
    closure_notes: string | null;
};

type TypeOption = { id: number; name: string; code: string; kind: string };

type FormProps = {
    ticket: TicketData | null;
    defaults: { project_id: number | null; task_id: number | null; customer_id?: number | null };
    types: TypeOption[];
    units: { id: number; name: string }[];
    projects: { id: number; label: string }[];
    tasks: { id: number; label: string; project_id: number | null }[];
    users: { id: number; label: string }[];
    customers?: { id: number; label: string }[];
    priorities: string[];
    severities: string[];
    likelihoods: string[];
    impacts: string[];
};

type FormData = {
    ticket_type_id: string;
    title: string;
    description: string;
    severity: string;
    priority: string;
    organizational_unit_id: string;
    project_id: string;
    task_id: string;
    customer_id: string;
    owner_user_id: string;
    reviewer_user_id: string;
    reported_on: string;
    target_resolution_on: string;
    likelihood: string;
    impact: string;
    investigation_notes: string;
    root_cause: string;
    resolution: string;
    closure_notes: string;
};

export default function TicketForm() {
    const { ticket, defaults, types, units, projects, tasks, users, customers = [], priorities, severities, likelihoods, impacts } = usePage<FormProps>().props;
    const creating = ticket === null;

    const form = useForm<FormData>({
        ticket_type_id: ticket ? String(ticket.ticket_type_id) : types[0] ? String(types[0].id) : '',
        title: ticket?.title ?? '',
        description: ticket?.description ?? '',
        severity: ticket?.severity ?? 'medium',
        priority: ticket?.priority ?? 'medium',
        organizational_unit_id: ticket?.organizational_unit_id ? String(ticket.organizational_unit_id) : '',
        project_id: ticket?.project_id ? String(ticket.project_id) : defaults.project_id ? String(defaults.project_id) : '',
        task_id: ticket?.task_id ? String(ticket.task_id) : defaults.task_id ? String(defaults.task_id) : '',
        customer_id: ticket?.customer_id ? String(ticket.customer_id) : defaults.customer_id ? String(defaults.customer_id) : '',
        owner_user_id: ticket?.owner_user_id ? String(ticket.owner_user_id) : '',
        reviewer_user_id: ticket?.reviewer_user_id ? String(ticket.reviewer_user_id) : '',
        reported_on: ticket?.reported_on ?? '',
        target_resolution_on: ticket?.target_resolution_on ?? '',
        likelihood: ticket?.likelihood ?? '',
        impact: ticket?.impact ?? '',
        investigation_notes: ticket?.investigation_notes ?? '',
        root_cause: ticket?.root_cause ?? '',
        resolution: ticket?.resolution ?? '',
        closure_notes: ticket?.closure_notes ?? '',
    });

    const selectedType = types.find((t) => String(t.id) === form.data.ticket_type_id);
    const isRisk = selectedType?.kind === 'risk';
    const taskOptions = form.data.project_id
        ? tasks.filter((t) => t.project_id === null || String(t.project_id) === form.data.project_id)
        : tasks;

    function submit(event: FormEvent<HTMLFormElement>) {
        event.preventDefault();

        // reported_on is create-only; keep it out of update payloads (backend marks it prohibited).
        form.transform((data) => {
            if (creating) {
                return data;
            }

            const { reported_on: _reportedOn, ...rest } = data;

            return rest;
        });

        if (creating) {
            form.post('/tickets');
        } else {
            form.put(`/tickets/${ticket.id}`);
        }
    }

    return (
        <AccessShell title={creating ? 'New ticket' : `Edit: ${ticket.title}`} hideHeader>
            <FormPage
                breadcrumbs={[{ label: 'Operations' }, { label: 'Tickets, Issues & Risks', href: '/tickets' }, { label: creating ? 'New ticket' : `Edit: ${ticket.title}` }]}
                title={creating ? 'New ticket' : `Edit: ${ticket.title}`}
                onSubmit={submit}
                errors={form.errors}
                cancelHref={creating ? '/tickets' : `/tickets/${ticket.id}`}
                submitLabel={form.processing ? 'Saving...' : creating ? 'Create ticket' : 'Save changes'}
                processing={form.processing}
            >
                <FormSection title="Ticket">
                    <div className="grid gap-4 sm:grid-cols-2">
                        <Field label="Type" htmlFor="ticket_type_id" error={form.errors.ticket_type_id}>
                            <select id="ticket_type_id" className={inputClass} value={form.data.ticket_type_id} onChange={(e) => form.setData('ticket_type_id', e.target.value)}>
                                <option value="">Choose</option>
                                {types.map((t) => (
                                    <option key={t.id} value={t.id}>
                                        {t.name} ({humanize(t.kind)})
                                    </option>
                                ))}
                            </select>
                        </Field>
                        {customers.length > 0 && (
                            <Field label="Customer" htmlFor="customer_id" error={form.errors.customer_id}>
                                <select id="customer_id" className={inputClass} value={form.data.customer_id} onChange={(e) => form.setData('customer_id', e.target.value)}>
                                    <option value="">No customer</option>
                                    {customers.map((customer) => (
                                        <option key={customer.id} value={customer.id}>
                                            {customer.label}
                                        </option>
                                    ))}
                                </select>
                            </Field>
                        )}
                        <Field label="Title" htmlFor="title" error={form.errors.title}>
                            <input id="title" className={inputClass} value={form.data.title} onChange={(e) => form.setData('title', e.target.value)} />
                        </Field>
                        <div className="sm:col-span-2">
                            <Field label="Description" htmlFor="description" error={form.errors.description}>
                                <textarea id="description" rows={4} className={inputClass} value={form.data.description} onChange={(e) => form.setData('description', e.target.value)} />
                            </Field>
                        </div>
                        <Field label="Severity" htmlFor="severity" error={form.errors.severity}>
                            <select id="severity" className={inputClass} value={form.data.severity} onChange={(e) => form.setData('severity', e.target.value)}>
                                {severities.map((s) => (
                                    <option key={s} value={s}>
                                        {humanize(s)}
                                    </option>
                                ))}
                            </select>
                        </Field>
                        <Field label="Priority" htmlFor="priority" error={form.errors.priority}>
                            <select id="priority" className={inputClass} value={form.data.priority} onChange={(e) => form.setData('priority', e.target.value)}>
                                {priorities.map((p) => (
                                    <option key={p} value={p}>
                                        {humanize(p)}
                                    </option>
                                ))}
                            </select>
                        </Field>
                        {isRisk && (
                            <>
                                <Field label="Likelihood" htmlFor="likelihood" error={form.errors.likelihood}>
                                    <select id="likelihood" className={inputClass} value={form.data.likelihood} onChange={(e) => form.setData('likelihood', e.target.value)}>
                                        <option value="">Choose</option>
                                        {likelihoods.map((l) => (
                                            <option key={l} value={l}>
                                                {humanize(l)}
                                            </option>
                                        ))}
                                    </select>
                                </Field>
                                <Field label="Impact" htmlFor="impact" error={form.errors.impact}>
                                    <select id="impact" className={inputClass} value={form.data.impact} onChange={(e) => form.setData('impact', e.target.value)}>
                                        <option value="">Choose</option>
                                        {impacts.map((i) => (
                                            <option key={i} value={i}>
                                                {humanize(i)}
                                            </option>
                                        ))}
                                    </select>
                                </Field>
                            </>
                        )}
                        <Field label="Unit" htmlFor="organizational_unit_id" error={form.errors.organizational_unit_id}>
                            <select id="organizational_unit_id" className={inputClass} value={form.data.organizational_unit_id} onChange={(e) => form.setData('organizational_unit_id', e.target.value)}>
                                <option value="">No unit</option>
                                {units.map((u) => (
                                    <option key={u.id} value={u.id}>
                                        {u.name}
                                    </option>
                                ))}
                            </select>
                        </Field>
                        <Field label="Project" htmlFor="project_id" error={form.errors.project_id}>
                            <select
                                id="project_id"
                                className={inputClass}
                                value={form.data.project_id}
                                onChange={(e) => {
                                    form.setData('project_id', e.target.value);
                                    form.setData('task_id', '');
                                }}
                            >
                                <option value="">No project</option>
                                {projects.map((p) => (
                                    <option key={p.id} value={p.id}>
                                        {p.label}
                                    </option>
                                ))}
                            </select>
                        </Field>
                        <Field label="Related task" htmlFor="task_id" error={form.errors.task_id}>
                            <select id="task_id" className={inputClass} value={form.data.task_id} onChange={(e) => form.setData('task_id', e.target.value)}>
                                <option value="">No task</option>
                                {taskOptions.map((t) => (
                                    <option key={t.id} value={t.id}>
                                        {t.label}
                                    </option>
                                ))}
                            </select>
                        </Field>
                        <Field label="Owner" htmlFor="owner_user_id" error={form.errors.owner_user_id}>
                            <SearchableSelect
                                id="owner_user_id"
                                options={users.map((u) => ({ value: String(u.id), label: u.label }))}
                                value={form.data.owner_user_id}
                                onChange={(val) => form.setData('owner_user_id', val)}
                                placeholder="Unassigned"
                                searchPlaceholder="Search people…"
                                clearable
                                hasError={Boolean(form.errors.owner_user_id)}
                            />
                        </Field>
                        <Field label="Reviewer" htmlFor="reviewer_user_id" error={form.errors.reviewer_user_id}>
                            <SearchableSelect
                                id="reviewer_user_id"
                                options={users.map((u) => ({ value: String(u.id), label: u.label }))}
                                value={form.data.reviewer_user_id}
                                onChange={(val) => form.setData('reviewer_user_id', val)}
                                placeholder="None"
                                searchPlaceholder="Search people…"
                                clearable
                                hasError={Boolean(form.errors.reviewer_user_id)}
                            />
                        </Field>
                        {creating && (
                            <Field label="Reported on" htmlFor="reported_on" error={form.errors.reported_on}>
                                <input id="reported_on" type="date" className={inputClass} value={form.data.reported_on} onChange={(e) => form.setData('reported_on', e.target.value)} />
                            </Field>
                        )}
                        <Field label="Target resolution" htmlFor="target_resolution_on" error={form.errors.target_resolution_on}>
                            <input id="target_resolution_on" type="date" className={inputClass} value={form.data.target_resolution_on} onChange={(e) => form.setData('target_resolution_on', e.target.value)} />
                        </Field>
                    </div>
                </FormSection>

                {!creating && (
                    <FormSection title="Investigation">
                        <div className="grid gap-4 sm:grid-cols-2">
                            <div className="sm:col-span-2">
                                <Field label="Investigation notes" htmlFor="investigation_notes" error={form.errors.investigation_notes}>
                                    <textarea id="investigation_notes" rows={3} className={inputClass} value={form.data.investigation_notes} onChange={(e) => form.setData('investigation_notes', e.target.value)} />
                                </Field>
                            </div>
                            <Field label="Root cause" htmlFor="root_cause" error={form.errors.root_cause}>
                                <textarea id="root_cause" rows={2} className={inputClass} value={form.data.root_cause} onChange={(e) => form.setData('root_cause', e.target.value)} />
                            </Field>
                            <Field label="Resolution" htmlFor="resolution" error={form.errors.resolution}>
                                <textarea id="resolution" rows={2} className={inputClass} value={form.data.resolution} onChange={(e) => form.setData('resolution', e.target.value)} />
                            </Field>
                            <div className="sm:col-span-2">
                                <Field label="Closure notes" htmlFor="closure_notes" error={form.errors.closure_notes}>
                                    <textarea id="closure_notes" rows={2} className={inputClass} value={form.data.closure_notes} onChange={(e) => form.setData('closure_notes', e.target.value)} />
                                </Field>
                            </div>
                        </div>
                    </FormSection>
                )}
            </FormPage>
        </AccessShell>
    );
}
