import { FormEvent, ReactNode, useState } from 'react';
import { Link, router, useForm, usePage } from '@inertiajs/react';
import AccessShell from '../../components/access/access-shell';
import { Badge, Card, Field, Table, dangerButton, inputClass, linkButton, primaryButton } from '../../components/access/ui';
import { humanize } from '../../lib/projects';

type Condition = { field: string; op: string; value?: string };

type Transition = {
    id: number;
    from: string;
    from_label: string;
    to: string;
    to_label: string;
    required_fields: string[];
    required_permission: string | null;
    conditions: Condition[];
    notify_targets: string[];
    escalate_after_hours: number | null;
    escalate_targets: string[];
    actions: string[];
};

type WorkflowProps = {
    type: string;
    types: { key: string; label: string }[];
    definition: {
        name: string;
        description: string | null;
        version: number;
        trigger: string;
        is_active: boolean;
        effective_from: string | null;
        effective_to: string | null;
    };
    statuses: { key: string; label: string; records: number }[];
    transitions: Transition[];
    field_options: string[];
    condition_field_options: string[];
    condition_operators: string[];
    notify_options: string[];
    action_options: string[];
    permission_options: { name: string; label: string }[];
    can: { manage: boolean };
    errors: Record<string, string>;
};

const Th = ({ children }: { children?: ReactNode }) => <th className="px-4 py-2 text-left text-xs font-medium uppercase tracking-wide text-slate-500">{children}</th>;

const fieldLabel = (field: string) => humanize(field.replace(/_user_id$/, '').replace(/_id$/, ''));

const emptyCondition = (): Condition => ({ field: '', op: 'eq', value: '' });

export default function WorkflowIndex() {
    const {
        type,
        types,
        definition,
        statuses,
        transitions,
        field_options,
        condition_field_options,
        condition_operators,
        notify_options,
        action_options,
        permission_options,
        can,
        errors,
    } = usePage<WorkflowProps>().props;
    const base = `/workflow/${type}`;
    const definitionForm = useForm({
        name: definition.name,
        description: definition.description ?? '',
        trigger: definition.trigger,
        is_active: definition.is_active,
        effective_from: definition.effective_from ?? '',
        effective_to: definition.effective_to ?? '',
    });
    const form = useForm({
        from_key: '',
        to_key: '',
        required_fields: [] as string[],
        required_permission: '',
        conditions: [] as Condition[],
        notify_targets: [] as string[],
        escalate_after_hours: '' as string | number,
        escalate_targets: [] as string[],
        actions: [] as string[],
    });
    const [renaming, setRenaming] = useState<string | null>(null);
    const [label, setLabel] = useState('');

    function toggleList(key: 'required_fields' | 'notify_targets' | 'escalate_targets' | 'actions', value: string) {
        const current = form.data[key];
        form.setData(key, current.includes(value) ? current.filter((item) => item !== value) : [...current, value]);
    }

    function edit(transition: Transition) {
        form.setData({
            from_key: transition.from,
            to_key: transition.to,
            required_fields: transition.required_fields,
            required_permission: transition.required_permission ?? '',
            conditions: transition.conditions.length > 0 ? transition.conditions.map((c) => ({ field: c.field, op: c.op, value: c.value != null ? String(c.value) : '' })) : [],
            notify_targets: transition.notify_targets,
            escalate_after_hours: transition.escalate_after_hours ?? '',
            escalate_targets: transition.escalate_targets,
            actions: transition.actions,
        });
        form.clearErrors();
        window.scrollTo({ top: document.body.scrollHeight, behavior: 'smooth' });
    }

    function submitDefinition(event: FormEvent<HTMLFormElement>) {
        event.preventDefault();
        definitionForm.put(`${base}/definition`, { preserveScroll: true });
    }

    function submit(event: FormEvent<HTMLFormElement>) {
        event.preventDefault();
        form.transform((data) => ({
            ...data,
            escalate_after_hours: data.escalate_after_hours === '' || data.escalate_after_hours === null ? null : Number(data.escalate_after_hours),
            conditions: data.conditions.filter((c) => c.field !== ''),
        }));
        form.post(`${base}/transitions`, { preserveScroll: true, onSuccess: () => form.reset() });
    }

    function remove(transition: Transition, confirm = false) {
        router.delete(`${base}/transitions/${transition.id}`, {
            data: confirm ? { confirm: true } : {},
            preserveScroll: true,
            onError: (problems) => {
                if (problems.confirm && window.confirm(problems.confirm)) {
                    remove(transition, true);
                }
            },
        });
    }

    function updateCondition(index: number, patch: Partial<Condition>) {
        form.setData(
            'conditions',
            form.data.conditions.map((row, i) => (i === index ? { ...row, ...patch } : row)),
        );
    }

    return (
        <AccessShell title="Workflow engine">
            <div className="flex flex-wrap items-center gap-3 text-sm">
                {types.map((item) => (
                    <Link key={item.key} href={`/workflow/${item.key}`} className={item.key === type ? 'font-semibold text-slate-900 underline' : linkButton}>
                        {item.label}
                    </Link>
                ))}
            </div>

            {(errors.transition || errors.type) && (
                <p role="alert" className="rounded-lg bg-red-50 px-3 py-2 text-sm text-red-700 ring-1 ring-red-200">
                    {errors.transition ?? errors.type}
                </p>
            )}

            <Card
                title="Definition"
                description={`Version ${definition.version}. Named, versioned configuration for this entity. Inactive or out-of-date definitions skip notifications and escalations; status moves still follow the rules below.`}
            >
                {can.manage ? (
                    <form onSubmit={submitDefinition} className="grid gap-4 sm:grid-cols-2" noValidate>
                        <Field label="Name" htmlFor="wf_name" error={definitionForm.errors.name}>
                            <input id="wf_name" className={inputClass} value={definitionForm.data.name} onChange={(e) => definitionForm.setData('name', e.target.value)} />
                        </Field>
                        <Field label="Trigger" htmlFor="wf_trigger" error={definitionForm.errors.trigger}>
                            <select id="wf_trigger" className={inputClass} value={definitionForm.data.trigger} onChange={(e) => definitionForm.setData('trigger', e.target.value)}>
                                <option value="status_change">Status change</option>
                            </select>
                        </Field>
                        <div className="sm:col-span-2">
                            <Field label="Description" htmlFor="wf_description" error={definitionForm.errors.description}>
                                <textarea id="wf_description" className={inputClass} rows={2} value={definitionForm.data.description} onChange={(e) => definitionForm.setData('description', e.target.value)} />
                            </Field>
                        </div>
                        <Field label="Effective from" htmlFor="wf_from" error={definitionForm.errors.effective_from}>
                            <input id="wf_from" type="date" className={inputClass} value={definitionForm.data.effective_from} onChange={(e) => definitionForm.setData('effective_from', e.target.value)} />
                        </Field>
                        <Field label="Effective to" htmlFor="wf_to" error={definitionForm.errors.effective_to}>
                            <input id="wf_to" type="date" className={inputClass} value={definitionForm.data.effective_to} onChange={(e) => definitionForm.setData('effective_to', e.target.value)} />
                        </Field>
                        <label className="flex items-center gap-2 text-sm text-slate-700 sm:col-span-2">
                            <input type="checkbox" className="rounded border-slate-300 text-brand-teal focus:ring-brand-teal" checked={definitionForm.data.is_active} onChange={(e) => definitionForm.setData('is_active', e.target.checked)} />
                            Active
                        </label>
                        <div className="sm:col-span-2">
                            <button type="submit" className={primaryButton} disabled={definitionForm.processing}>
                                Save definition
                            </button>
                        </div>
                    </form>
                ) : (
                    <dl className="grid gap-2 text-sm sm:grid-cols-2">
                        <div>
                            <dt className="text-slate-500">Name</dt>
                            <dd className="font-medium text-slate-900">{definition.name}</dd>
                        </div>
                        <div>
                            <dt className="text-slate-500">State</dt>
                            <dd>{definition.is_active ? 'Active' : 'Inactive'}</dd>
                        </div>
                        <div className="sm:col-span-2">
                            <dt className="text-slate-500">Description</dt>
                            <dd>{definition.description || '—'}</dd>
                        </div>
                    </dl>
                )}
            </Card>

            <Card title="Statuses" description="Names can be changed here. The keys behind them are used by the system and stay the same.">
                <Table>
                    <thead className="bg-slate-50">
                        <tr>
                            <Th>Status</Th>
                            <Th>Records in it</Th>
                            <Th />
                        </tr>
                    </thead>
                    <tbody className="divide-y divide-slate-100">
                        {statuses.map((status) => (
                            <tr key={status.key}>
                                <td className="px-4 py-2">
                                    {renaming === status.key ? (
                                        <input aria-label={`Name of ${status.key}`} className={`${inputClass} max-w-xs`} value={label} onChange={(event) => setLabel(event.target.value)} />
                                    ) : (
                                        <>
                                            <span className="font-medium text-slate-900">{status.label}</span> <span className="font-mono text-xs text-slate-400">{status.key}</span>
                                        </>
                                    )}
                                    {renaming === status.key && errors.label && <span className="block text-xs text-red-600">{errors.label}</span>}
                                </td>
                                <td className="px-4 py-2">{status.records}</td>
                                <td className="px-4 py-2 text-right">
                                    {can.manage &&
                                        (renaming === status.key ? (
                                            <span className="inline-flex gap-3">
                                                <button type="button" className={primaryButton} onClick={() => router.put(`${base}/statuses/${status.key}`, { label }, { preserveScroll: true, onSuccess: () => setRenaming(null) })}>
                                                    Save
                                                </button>
                                                <button type="button" className={linkButton} onClick={() => setRenaming(null)}>
                                                    Cancel
                                                </button>
                                            </span>
                                        ) : (
                                            <button type="button" className={linkButton} onClick={() => { setRenaming(status.key); setLabel(status.label); }}>
                                                Rename
                                            </button>
                                        ))}
                                </td>
                            </tr>
                        ))}
                    </tbody>
                </Table>
            </Card>

            <Card title="Allowed moves" description="A status change is only possible along these moves. Each move can require fields, an approval permission, safe conditions, notifications, escalations and whitelist actions. Arbitrary code is not allowed.">
                <Table>
                    <thead className="bg-slate-50">
                        <tr>
                            <Th>From</Th>
                            <Th>To</Th>
                            <Th>Requires</Th>
                            <Th>Notify / escalate</Th>
                            <Th />
                        </tr>
                    </thead>
                    <tbody className="divide-y divide-slate-100">
                        {transitions.length === 0 && (
                            <tr>
                                <td colSpan={5} className="px-4 py-3 text-slate-500">
                                    No moves are configured, so nothing can change status.
                                </td>
                            </tr>
                        )}
                        {transitions.map((transition) => (
                            <tr key={transition.id}>
                                <td className="px-4 py-2">{transition.from_label}</td>
                                <td className="px-4 py-2">{transition.to_label}</td>
                                <td className="px-4 py-2">
                                    <div className="flex flex-wrap gap-1">
                                        {transition.required_fields.length === 0 && !transition.required_permission && transition.conditions.length === 0 ? (
                                            <span className="text-slate-400">Nothing</span>
                                        ) : null}
                                        {transition.required_fields.map((field) => (
                                            <Badge key={field}>{fieldLabel(field)}</Badge>
                                        ))}
                                        {transition.required_permission && <Badge>{transition.required_permission}</Badge>}
                                        {transition.conditions.map((c, i) => (
                                            <Badge key={`${c.field}-${i}`}>
                                                {fieldLabel(c.field)} {c.op}
                                                {c.value != null && c.value !== '' ? ` ${c.value}` : ''}
                                            </Badge>
                                        ))}
                                    </div>
                                </td>
                                <td className="px-4 py-2 text-sm text-slate-600">
                                    {transition.notify_targets.length > 0 && <div>Notify: {transition.notify_targets.join(', ')}</div>}
                                    {transition.escalate_after_hours != null && (
                                        <div>
                                            Escalate after {transition.escalate_after_hours}h → {(transition.escalate_targets || []).join(', ') || '—'}
                                        </div>
                                    )}
                                    {transition.actions.length > 0 && <div>Actions: {transition.actions.join(', ')}</div>}
                                    {transition.notify_targets.length === 0 && transition.escalate_after_hours == null && transition.actions.length === 0 && <span className="text-slate-400">—</span>}
                                </td>
                                <td className="px-4 py-2 text-right">
                                    {can.manage && (
                                        <span className="inline-flex gap-3">
                                            <button type="button" className={linkButton} onClick={() => edit(transition)}>
                                                Edit
                                            </button>
                                            <button type="button" className={dangerButton} onClick={() => window.confirm('Remove this move?') && remove(transition)}>
                                                Remove
                                            </button>
                                        </span>
                                    )}
                                </td>
                            </tr>
                        ))}
                    </tbody>
                </Table>

                {can.manage && (
                    <form onSubmit={submit} className="mt-4 grid gap-4 sm:grid-cols-2" noValidate>
                        <Field label="From" htmlFor="from_key" error={form.errors.from_key}>
                            <select id="from_key" className={inputClass} value={form.data.from_key} onChange={(event) => form.setData('from_key', event.target.value)}>
                                <option value="">Choose a status</option>
                                {statuses.map((status) => (
                                    <option key={status.key} value={status.key}>
                                        {status.label}
                                    </option>
                                ))}
                            </select>
                        </Field>
                        <Field label="To" htmlFor="to_key" error={form.errors.to_key}>
                            <select id="to_key" className={inputClass} value={form.data.to_key} onChange={(event) => form.setData('to_key', event.target.value)}>
                                <option value="">Choose a status</option>
                                {statuses.map((status) => (
                                    <option key={status.key} value={status.key}>
                                        {status.label}
                                    </option>
                                ))}
                            </select>
                        </Field>
                        <Field label="Required fields" htmlFor="required_fields" error={form.errors.required_fields}>
                            <div id="required_fields" className="flex flex-wrap gap-3">
                                {field_options.map((field) => (
                                    <label key={field} className="flex items-center gap-2 text-sm text-slate-700">
                                        <input type="checkbox" className="rounded border-slate-300 text-brand-teal focus:ring-brand-teal" checked={form.data.required_fields.includes(field)} onChange={() => toggleList('required_fields', field)} />
                                        {fieldLabel(field)}
                                    </label>
                                ))}
                            </div>
                        </Field>
                        <Field label="Approval permission" htmlFor="required_permission" error={form.errors.required_permission} hint="Checked for the record being changed, within the person's scope. Leave empty for no approval.">
                            <select id="required_permission" className={inputClass} value={form.data.required_permission} onChange={(event) => form.setData('required_permission', event.target.value)}>
                                <option value="">No approval needed</option>
                                {permission_options.map((permission) => (
                                    <option key={permission.name} value={permission.name}>
                                        {permission.label} ({permission.name})
                                    </option>
                                ))}
                            </select>
                        </Field>

                        <div className="sm:col-span-2 space-y-3">
                            <div className="flex items-center justify-between">
                                <h3 className="text-sm font-medium text-slate-900">Conditions (safe comparisons only)</h3>
                                <button type="button" className={linkButton} onClick={() => form.setData('conditions', [...form.data.conditions, emptyCondition()])}>
                                    Add condition
                                </button>
                            </div>
                            {form.errors.conditions && <p className="text-xs text-red-600">{form.errors.conditions}</p>}
                            {form.data.conditions.length === 0 && <p className="text-sm text-slate-500">No conditions — the move is always allowed when other rules pass.</p>}
                            {form.data.conditions.map((condition, index) => (
                                <div key={index} className="grid gap-2 sm:grid-cols-4">
                                    <select className={inputClass} value={condition.field} onChange={(e) => updateCondition(index, { field: e.target.value })} aria-label="Condition field">
                                        <option value="">Field</option>
                                        {condition_field_options.map((field) => (
                                            <option key={field} value={field}>
                                                {fieldLabel(field)}
                                            </option>
                                        ))}
                                    </select>
                                    <select className={inputClass} value={condition.op} onChange={(e) => updateCondition(index, { op: e.target.value })} aria-label="Condition operator">
                                        {condition_operators.map((op) => (
                                            <option key={op} value={op}>
                                                {op}
                                            </option>
                                        ))}
                                    </select>
                                    <input className={inputClass} placeholder="Value" value={condition.value ?? ''} onChange={(e) => updateCondition(index, { value: e.target.value })} disabled={condition.op === 'filled' || condition.op === 'blank'} />
                                    <button type="button" className={dangerButton} onClick={() => form.setData('conditions', form.data.conditions.filter((_, i) => i !== index))}>
                                        Remove
                                    </button>
                                </div>
                            ))}
                        </div>

                        <Field label="Notify" htmlFor="notify_targets" error={form.errors.notify_targets}>
                            <div id="notify_targets" className="flex flex-wrap gap-3">
                                {notify_options.map((target) => (
                                    <label key={target} className="flex items-center gap-2 text-sm text-slate-700">
                                        <input type="checkbox" className="rounded border-slate-300 text-brand-teal focus:ring-brand-teal" checked={form.data.notify_targets.includes(target)} onChange={() => toggleList('notify_targets', target)} />
                                        {fieldLabel(target)}
                                    </label>
                                ))}
                            </div>
                        </Field>
                        <Field label="Escalate after (hours)" htmlFor="escalate_after_hours" error={form.errors.escalate_after_hours} hint="Optional reminder if the record stays in the target status too long.">
                            <input id="escalate_after_hours" type="number" min={1} className={inputClass} value={form.data.escalate_after_hours} onChange={(e) => form.setData('escalate_after_hours', e.target.value)} />
                        </Field>
                        <Field label="Escalate to" htmlFor="escalate_targets" error={form.errors.escalate_targets}>
                            <div id="escalate_targets" className="flex flex-wrap gap-3">
                                {notify_options.map((target) => (
                                    <label key={target} className="flex items-center gap-2 text-sm text-slate-700">
                                        <input type="checkbox" className="rounded border-slate-300 text-brand-teal focus:ring-brand-teal" checked={form.data.escalate_targets.includes(target)} onChange={() => toggleList('escalate_targets', target)} />
                                        {fieldLabel(target)}
                                    </label>
                                ))}
                            </div>
                        </Field>
                        {action_options.length > 0 && (
                            <Field label="Actions" htmlFor="actions" error={form.errors.actions} hint="Whitelist only — no custom code.">
                                <div id="actions" className="flex flex-wrap gap-3">
                                    {action_options.map((action) => (
                                        <label key={action} className="flex items-center gap-2 text-sm text-slate-700">
                                            <input type="checkbox" className="rounded border-slate-300 text-brand-teal focus:ring-brand-teal" checked={form.data.actions.includes(action)} onChange={() => toggleList('actions', action)} />
                                            {fieldLabel(action)}
                                        </label>
                                    ))}
                                </div>
                            </Field>
                        )}
                        <div className="sm:col-span-2">
                            <button type="submit" className={primaryButton} disabled={form.processing || form.data.from_key === '' || form.data.to_key === ''}>
                                Save move
                            </button>
                            <span className="ml-3 text-xs text-slate-500">Saving an existing move updates its rules and bumps the workflow version.</span>
                        </div>
                    </form>
                )}
            </Card>
        </AccessShell>
    );
}
