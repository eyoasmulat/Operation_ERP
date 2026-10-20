import { FormEvent } from 'react';
import { Link, router, useForm, usePage } from '@inertiajs/react';
import AccessShell from '../../../components/access/access-shell';
import { Badge, Card, Field, Table, dangerButton, formatDateTime, inputClass, primaryButton, statusTone, toIsoUtc } from '../../../components/access/ui';

type UnitData = {
    id: number;
    name: string;
    code: string | null;
    type: string;
    parent_id: number | null;
    is_active: boolean;
    status: 'active' | 'inactive' | 'scheduled' | 'ended';
    starts_on: string | null;
    ends_on: string | null;
    lead_employee_profile_id: number | null;
};

type UnitRoleRow = {
    id: number;
    role: string | null;
    include_descendants: boolean;
    reason: string | null;
    starts_at: string | null;
    expires_at: string | null;
    status: string;
};

type UnitFormProps = {
    unit: UnitData | null;
    parents: { id: number; label: string }[];
    types: { key: string; label: string }[];
    lead_options: { id: number; label: string }[];
    unit_roles: UnitRoleRow[];
    role_options: { id: number; name: string; description: string | null }[];
    members: { id: number; employee_number: string; full_name: string; is_primary: boolean }[];
    hidden_members_count: number;
    candidates: { id: number; label: string }[];
    can: { update: boolean; deactivate: boolean; viewRoles: boolean; assignRoles: boolean };
};

export default function UnitForm() {
    const { unit, parents, types, lead_options, unit_roles, role_options, members, hidden_members_count, candidates, can } = usePage<UnitFormProps>().props;

    const details = useForm({
        name: unit?.name ?? '',
        code: unit?.code ?? '',
        type: unit?.type ?? 'department',
        parent_id: unit?.parent_id === null || unit?.parent_id === undefined ? '' : String(unit.parent_id),
        starts_on: unit?.starts_on ?? '',
        ends_on: unit?.ends_on ?? '',
        lead_employee_profile_id:
            unit?.lead_employee_profile_id === null || unit?.lead_employee_profile_id === undefined ? '' : String(unit.lead_employee_profile_id),
    });

    const member = useForm({ employee_profile_id: '', primary: false });

    const unitRole = useForm({ role_id: '', reason: '', include_descendants: false, starts_at: '', expires_at: '' });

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

    function giveRole(event: FormEvent<HTMLFormElement>) {
        event.preventDefault();

        if (unit !== null) {
            unitRole.transform((data) => ({ ...data, starts_at: toIsoUtc(data.starts_at), expires_at: toIsoUtc(data.expires_at) }));
            unitRole.post(`/organization/units/${unit.id}/roles`, {
                preserveScroll: true,
                onSuccess: () => unitRole.reset(),
            });
        }
    }

    return (
        <AccessShell title={unit === null ? 'New unit' : `Unit: ${unit.name}`}>
            <div className="flex items-center gap-3">
                <Link href="/organization/units" className="text-sm font-medium text-indigo-600 hover:text-indigo-800">
                    Back to organization
                </Link>
                {unit !== null && <Badge tone={statusTone(unit.status)}>{unit.status}</Badge>}
            </div>

            <Card title="Details">
                <form onSubmit={saveDetails} className="grid gap-4 sm:grid-cols-2" noValidate>
                    <Field label="Name" htmlFor="name" error={details.errors.name}>
                        <input id="name" className={inputClass} value={details.data.name} onChange={(event) => details.setData('name', event.target.value)} disabled={!can.update} />
                    </Field>

                    <Field label="Code (optional)" htmlFor="code" error={details.errors.code}>
                        <input id="code" className={inputClass} value={details.data.code} onChange={(event) => details.setData('code', event.target.value)} disabled={!can.update} />
                    </Field>

                    <Field
                        label="Type"
                        htmlFor="type"
                        error={details.errors.type}
                        hint="Types are managed on the Unit types page. Use Working group or Project for temporary units."
                    >
                        <select id="type" className={inputClass} value={details.data.type} onChange={(event) => details.setData('type', event.target.value)} disabled={!can.update}>
                            {types.map((type) => (
                                <option key={type.key} value={type.key}>
                                    {type.label}
                                </option>
                            ))}
                        </select>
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

                    <Field label="Lead (optional)" htmlFor="lead_employee_profile_id" error={details.errors.lead_employee_profile_id} hint="Head of the unit, team lead or project lead. This is a label; it does not grant access by itself.">
                        <select
                            id="lead_employee_profile_id"
                            className={inputClass}
                            value={details.data.lead_employee_profile_id}
                            onChange={(event) => details.setData('lead_employee_profile_id', event.target.value)}
                            disabled={!can.update}
                        >
                            <option value="">No lead</option>
                            {lead_options.map((option) => (
                                <option key={option.id} value={option.id}>
                                    {option.label}
                                </option>
                            ))}
                        </select>
                    </Field>

                    <div className="hidden sm:block" />

                    <Field label="Starts on (optional)" htmlFor="starts_on" error={details.errors.starts_on} hint="Leave both dates empty for a permanent unit.">
                        <input id="starts_on" type="date" className={inputClass} value={details.data.starts_on} onChange={(event) => details.setData('starts_on', event.target.value)} disabled={!can.update} />
                    </Field>

                    <Field label="Ends on (optional)" htmlFor="ends_on" error={details.errors.ends_on} hint="After this day the unit stops giving its members any access.">
                        <input id="ends_on" type="date" className={inputClass} value={details.data.ends_on} onChange={(event) => details.setData('ends_on', event.target.value)} disabled={!can.update} />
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

            {unit !== null && can.viewRoles && (
                <Card
                    title="Roles given to this unit"
                    description="Everyone who belongs to this unit gets these roles for as long as they belong to it and the grant is in force. It works like assigning the role to each person, with the role's own data scope."
                >
                    <Table>
                        <thead className="bg-slate-50 text-left text-slate-600">
                            <tr>
                                <th className="px-4 py-3 font-medium">Role</th>
                                <th className="px-4 py-3 font-medium">Reaches</th>
                                <th className="px-4 py-3 font-medium">Expires</th>
                                <th className="px-4 py-3 font-medium">Status</th>
                                <th className="px-4 py-3 font-medium">Reason</th>
                                <th className="px-4 py-3" />
                            </tr>
                        </thead>
                        <tbody className="divide-y divide-slate-100">
                            {unit_roles.length === 0 && (
                                <tr>
                                    <td colSpan={6} className="px-4 py-6 text-center text-slate-500">
                                        No roles are given through this unit.
                                    </td>
                                </tr>
                            )}
                            {unit_roles.map((grant) => (
                                <tr key={grant.id} className="align-top">
                                    <td className="px-4 py-3 text-slate-900">{grant.role}</td>
                                    <td className="px-4 py-3 text-slate-600">{grant.include_descendants ? 'This unit and the units below' : 'This unit only'}</td>
                                    <td className="px-4 py-3 text-slate-600">{formatDateTime(grant.expires_at)}</td>
                                    <td className="px-4 py-3">
                                        <Badge tone={statusTone(grant.status)}>{grant.status}</Badge>
                                    </td>
                                    <td className="px-4 py-3 text-slate-600">{grant.reason}</td>
                                    <td className="px-4 py-3 text-right">
                                        {can.assignRoles && (grant.status === 'active' || grant.status === 'scheduled') && (
                                            <button
                                                type="button"
                                                className={dangerButton}
                                                onClick={() => router.post(`/organization/units/${unit.id}/roles/${grant.id}/revoke`, {}, { preserveScroll: true })}
                                            >
                                                Revoke
                                            </button>
                                        )}
                                    </td>
                                </tr>
                            ))}
                        </tbody>
                    </Table>

                    {can.assignRoles && role_options.length > 0 && (
                        <form onSubmit={giveRole} className="mt-5 grid gap-4 sm:grid-cols-2" noValidate>
                            <Field label="Give this unit a role" htmlFor="unit_role_id" error={unitRole.errors.role_id}>
                                <select id="unit_role_id" className={inputClass} value={unitRole.data.role_id} onChange={(event) => unitRole.setData('role_id', event.target.value)}>
                                    <option value="">Choose a role</option>
                                    {role_options.map((role) => (
                                        <option key={role.id} value={role.id}>
                                            {role.name}
                                        </option>
                                    ))}
                                </select>
                            </Field>

                            <Field label="Reason" htmlFor="unit_role_reason" error={unitRole.errors.reason}>
                                <input id="unit_role_reason" className={inputClass} value={unitRole.data.reason} onChange={(event) => unitRole.setData('reason', event.target.value)} />
                            </Field>

                            <Field label="Starts (optional)" htmlFor="unit_role_starts_at" error={unitRole.errors.starts_at} hint="Times use your browser's time zone.">
                                <input id="unit_role_starts_at" type="datetime-local" className={inputClass} value={unitRole.data.starts_at} onChange={(event) => unitRole.setData('starts_at', event.target.value)} />
                            </Field>

                            <Field label="Expires (optional)" htmlFor="unit_role_expires_at" error={unitRole.errors.expires_at} hint="Leave empty for no expiry.">
                                <input id="unit_role_expires_at" type="datetime-local" className={inputClass} value={unitRole.data.expires_at} onChange={(event) => unitRole.setData('expires_at', event.target.value)} />
                            </Field>

                            <label className="flex items-center gap-2 text-sm text-slate-700 sm:col-span-2">
                                <input
                                    type="checkbox"
                                    className="rounded border-slate-300 text-indigo-600 focus:ring-indigo-500"
                                    checked={unitRole.data.include_descendants}
                                    onChange={(event) => unitRole.setData('include_descendants', event.target.checked)}
                                />
                                Also give it to people in the units below this one
                            </label>

                            <div className="sm:col-span-2">
                                <button type="submit" className={primaryButton} disabled={unitRole.processing}>
                                    {unitRole.processing ? 'Saving...' : 'Give role to unit'}
                                </button>
                            </div>
                        </form>
                    )}
                </Card>
            )}
        </AccessShell>
    );
}
