import { FormEvent, ReactNode, useState } from 'react';
import { Link, router, useForm, usePage } from '@inertiajs/react';
import AccessShell from '../../components/access/access-shell';
import { Badge, Card, Field, Table, dangerButton, inputClass, linkButton, primaryButton } from '../../components/access/ui';
import { humanize } from '../../lib/projects';

type Transition = {
    id: number;
    from: string;
    from_label: string;
    to: string;
    to_label: string;
    required_fields: string[];
    required_permission: string | null;
};

type WorkflowProps = {
    type: string;
    types: { key: string; label: string }[];
    statuses: { key: string; label: string; records: number }[];
    transitions: Transition[];
    field_options: string[];
    permission_options: { name: string; label: string }[];
    can: { manage: boolean };
    errors: Record<string, string>;
};

const Th = ({ children }: { children?: ReactNode }) => <th className="px-4 py-2 text-left text-xs font-medium uppercase tracking-wide text-slate-500">{children}</th>;

const fieldLabel = (field: string) => humanize(field.replace(/_user_id$/, '').replace(/_id$/, ''));

export default function WorkflowIndex() {
    const { type, types, statuses, transitions, field_options, permission_options, can, errors } = usePage<WorkflowProps>().props;
    const base = `/workflow/${type}`;
    const form = useForm({ from_key: '', to_key: '', required_fields: [] as string[], required_permission: '' });
    const [renaming, setRenaming] = useState<string | null>(null);
    const [label, setLabel] = useState('');

    function toggleField(field: string) {
        form.setData('required_fields', form.data.required_fields.includes(field) ? form.data.required_fields.filter((f) => f !== field) : [...form.data.required_fields, field]);
    }

    function edit(transition: Transition) {
        form.setData({ from_key: transition.from, to_key: transition.to, required_fields: transition.required_fields, required_permission: transition.required_permission ?? '' });
        form.clearErrors();
        window.scrollTo({ top: document.body.scrollHeight, behavior: 'smooth' });
    }

    function submit(event: FormEvent<HTMLFormElement>) {
        event.preventDefault();
        form.post(`${base}/transitions`, { preserveScroll: true, onSuccess: () => form.reset() });
    }

    function remove(transition: Transition, confirm = false) {
        router.delete(`${base}/transitions/${transition.id}`, {
            data: confirm ? { confirm: true } : {},
            preserveScroll: true,
            onError: (problems) => {
                // Deleting the last way out of a status that still holds records asks for confirmation first.
                if (problems.confirm && window.confirm(problems.confirm)) {
                    remove(transition, true);
                }
            },
        });
    }

    return (
        <AccessShell title="Workflow rules">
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

            <Card title="Allowed moves" description="A status change is only possible along these moves. Each move can require fields to be filled and a permission to approve it.">
                <Table>
                    <thead className="bg-slate-50">
                        <tr>
                            <Th>From</Th>
                            <Th>To</Th>
                            <Th>Requires</Th>
                            <Th>Approved by permission</Th>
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
                                    {transition.required_fields.length === 0 ? <span className="text-slate-400">Nothing</span> : transition.required_fields.map((field) => <Badge key={field}>{fieldLabel(field)}</Badge>)}
                                </td>
                                <td className="px-4 py-2">{transition.required_permission ?? <span className="text-slate-400">No approval</span>}</td>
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
                                        <input type="checkbox" className="rounded border-slate-300 text-brand-teal focus:ring-brand-teal" checked={form.data.required_fields.includes(field)} onChange={() => toggleField(field)} />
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
                        <div className="sm:col-span-2">
                            <button type="submit" className={primaryButton} disabled={form.processing || form.data.from_key === '' || form.data.to_key === ''}>
                                Save move
                            </button>
                            <span className="ml-3 text-xs text-slate-500">Saving an existing move changes what it requires.</span>
                        </div>
                    </form>
                )}
            </Card>
        </AccessShell>
    );
}
