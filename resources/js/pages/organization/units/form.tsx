import { FormEvent } from 'react';
import { Link, router, useForm, usePage } from '@inertiajs/react';
import AccessShell from '../../../components/access/access-shell';
import { Badge, Card, Field, Table, dangerButton, inputClass, primaryButton } from '../../../components/access/ui';

type UnitData = {
    id: number;
    name: string;
    code: string | null;
    type: string;
    parent_id: number | null;
    is_active: boolean;
};

type UnitFormProps = {
    unit: UnitData | null;
    parents: { id: number; label: string }[];
    types: string[];
    members: { id: number; employee_number: string; full_name: string; is_primary: boolean }[];
    hidden_members_count: number;
    candidates: { id: number; label: string }[];
    can: { update: boolean; deactivate: boolean };
};

export default function UnitForm() {
    const { unit, parents, types, members, hidden_members_count, candidates, can } = usePage<UnitFormProps>().props;

    const details = useForm({
        name: unit?.name ?? '',
        code: unit?.code ?? '',
        type: unit?.type ?? 'department',
        parent_id: unit?.parent_id === null || unit?.parent_id === undefined ? '' : String(unit.parent_id),
    });

    const member = useForm({ employee_profile_id: '', primary: false });

    function saveDetails(event: FormEvent<HTMLFormElement>) {
        event.preventDefault();

        if (unit === null) {
            details.post('/organization/units');
        } else {
            details.put(`/organization/units/${unit.id}`, { preserveScroll: true });
        }
    }

    function addMember(event: FormEvent<HTMLFormElement>) {
        event.preventDefault();

        if (unit !== null) {
            member.post(`/organization/units/${unit.id}/members`, {
                preserveScroll: true,
                onSuccess: () => member.reset(),
            });
        }
    }

    return (
        <AccessShell title={unit === null ? 'New unit' : `Unit: ${unit.name}`}>
            <div className="flex items-center gap-3">
                <Link href="/organization/units" className="text-sm font-medium text-indigo-600 hover:text-indigo-800">
                    Back to organization
                </Link>
                {unit !== null && <Badge tone={unit.is_active ? 'green' : 'slate'}>{unit.is_active ? 'active' : 'inactive'}</Badge>}
            </div>

            <Card title="Details">
                <form onSubmit={saveDetails} className="grid gap-4 sm:grid-cols-2" noValidate>
                    <Field label="Name" htmlFor="name" error={details.errors.name}>
                        <input id="name" className={inputClass} value={details.data.name} onChange={(event) => details.setData('name', event.target.value)} disabled={!can.update} />
                    </Field>

                    <Field label="Code (optional)" htmlFor="code" error={details.errors.code}>
                        <input id="code" className={inputClass} value={details.data.code} onChange={(event) => details.setData('code', event.target.value)} disabled={!can.update} />
                    </Field>

                    <Field label="Type" htmlFor="type" error={details.errors.type} hint="Pick a suggestion or type your own.">
                        <input id="type" list="unit-types" className={inputClass} value={details.data.type} onChange={(event) => details.setData('type', event.target.value)} disabled={!can.update} />
                        <datalist id="unit-types">
                            {types.map((type) => (
                                <option key={type} value={type} />
                            ))}
                        </datalist>
                    </Field>

                    <Field label="Part of" htmlFor="parent_id" error={details.errors.parent_id} hint="A unit cannot be placed under itself or its own sub-units.">
                        <select id="parent_id" className={inputClass} value={details.data.parent_id} onChange={(event) => details.setData('parent_id', event.target.value)} disabled={!can.update}>
                            <option value="">Top level</option>
                            {parents.map((parent) => (
                                <option key={parent.id} value={parent.id}>
                                    {parent.label}
                                </option>
                            ))}
                        </select>
                    </Field>

                    {can.update && (
                        <div className="sm:col-span-2">
                            <button type="submit" className={primaryButton} disabled={details.processing}>
                                {details.processing ? 'Saving...' : unit === null ? 'Create unit' : 'Save details'}
                            </button>
                        </div>
                    )}
                </form>
            </Card>

            {unit !== null && (
                <Card
                    title="People"
                    description="Ending a membership keeps the history. A person's primary unit is the one record-level access is based on."
                >
                    <Table>
                        <thead className="bg-slate-50 text-left text-slate-600">
                            <tr>
                                <th className="px-4 py-3 font-medium">Number</th>
                                <th className="px-4 py-3 font-medium">Name</th>
                                <th className="px-4 py-3 font-medium">Primary</th>
                                <th className="px-4 py-3" />
                            </tr>
                        </thead>
                        <tbody className="divide-y divide-slate-100">
                            {members.length === 0 && (
                                <tr>
                                    <td colSpan={4} className="px-4 py-6 text-center text-slate-500">
                                        No one you can see is in this unit.
                                    </td>
                                </tr>
                            )}
                            {members.map((person) => (
                                <tr key={person.id}>
                                    <td className="px-4 py-3 font-mono text-xs text-slate-600">{person.employee_number}</td>
                                    <td className="px-4 py-3 text-slate-900">{person.full_name}</td>
                                    <td className="px-4 py-3">{person.is_primary && <Badge tone="indigo">primary</Badge>}</td>
                                    <td className="px-4 py-3 text-right">
                                        {can.update && (
                                            <button
                                                type="button"
                                                className={dangerButton}
                                                onClick={() => router.post(`/organization/units/${unit.id}/members/${person.id}/end`, {}, { preserveScroll: true })}
                                            >
                                                End membership
                                            </button>
                                        )}
                                    </td>
                                </tr>
                            ))}
                        </tbody>
                    </Table>
                    {hidden_members_count > 0 && (
                        <p className="mt-2 text-xs text-slate-500">
                            {hidden_members_count} more {hidden_members_count === 1 ? 'person is' : 'people are'} in this unit but outside what you may see.
                        </p>
                    )}

                    {can.update && unit.is_active && (
                        <form onSubmit={addMember} className="mt-5 grid gap-4 sm:grid-cols-2" noValidate>
                            <Field label="Add a person" htmlFor="employee_profile_id" error={member.errors.employee_profile_id}>
                                <select
                                    id="employee_profile_id"
                                    className={inputClass}
                                    value={member.data.employee_profile_id}
                                    onChange={(event) => member.setData('employee_profile_id', event.target.value)}
                                >
                                    <option value="">Choose a person</option>
                                    {candidates.map((candidate) => (
                                        <option key={candidate.id} value={candidate.id}>
                                            {candidate.label}
                                        </option>
                                    ))}
                                </select>
                            </Field>
                            <label className="flex items-center gap-2 self-end pb-2 text-sm text-slate-700">
                                <input
                                    type="checkbox"
                                    className="rounded border-slate-300 text-indigo-600 focus:ring-indigo-500"
                                    checked={member.data.primary}
                                    onChange={(event) => member.setData('primary', event.target.checked)}
                                />
                                Make this their primary unit
                            </label>
                            <div className="sm:col-span-2">
                                <button type="submit" className={primaryButton} disabled={member.processing}>
                                    {member.processing ? 'Adding...' : 'Add to unit'}
                                </button>
                            </div>
                        </form>
                    )}
                </Card>
            )}
        </AccessShell>
    );
}
