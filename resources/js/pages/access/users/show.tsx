import { FormEvent } from 'react';
import { Link, router, useForm, usePage } from '@inertiajs/react';
import AccessShell from '../../../components/access/access-shell';
import {
    Badge,
    Card,
    Field,
    Table,
    dangerButton,
    formatDateTime,
    inputClass,
    primaryButton,
    statusTone,
    toIsoUtc,
} from '../../../components/access/ui';
import AuditHistory from '@/components/audit/audit-history';

type RoleOption = {
    id: number;
    name: string;
    description: string | null;
    data_scope_label: string;
    is_active: boolean;
};

type GrantRow = {
    id: number;
    permission: string;
    effect: 'allow' | 'deny';
    scope: string | null;
    reason: string | null;
    starts_at: string | null;
    expires_at: string | null;
    status: string;
};

type PermissionOption = {
    name: string;
    module: string;
    critical: boolean;
    sensitive: boolean;
};

type UserAccessProps = {
    subject: { id: number; name: string; email: string; status: string };
    roles: RoleOption[];
    assigned_role_ids: number[];
    grants: GrantRow[];
    units: { id: number; name: string }[];
    permission_options: PermissionOption[];
    can: { assignRoles: boolean; viewGrants: boolean; manageGrants: boolean };
};

export default function UserAccess() {
    const { subject, roles, assigned_role_ids, grants, units, permission_options, can } = usePage<UserAccessProps>().props;

    const roleForm = useForm<{ role_ids: number[] }>({ role_ids: assigned_role_ids });
    const grantForm = useForm({
        permission: '',
        effect: 'allow',
        scope_id: '',
        reason: '',
        starts_at: '',
        expires_at: '',
    });

    const modules = Array.from(new Set(permission_options.map((option) => option.module)));

    function toggleRole(id: number) {
        const next = roleForm.data.role_ids.includes(id) ? roleForm.data.role_ids.filter((item) => item !== id) : [...roleForm.data.role_ids, id];

        roleForm.setData('role_ids', next);
    }

    function saveRoles(event: FormEvent<HTMLFormElement>) {
        event.preventDefault();
        roleForm.put(`/access/users/${subject.id}/roles`, { preserveScroll: true });
    }

    function addGrant(event: FormEvent<HTMLFormElement>) {
        event.preventDefault();

        grantForm.transform((data) => ({
            ...data,
            scope_type: data.scope_id === '' ? '' : 'organizational_unit',
            starts_at: toIsoUtc(data.starts_at),
            expires_at: toIsoUtc(data.expires_at),
        }));
        grantForm.post(`/access/users/${subject.id}/grants`, {
            preserveScroll: true,
            onSuccess: () => grantForm.reset(),
        });
    }

    return (
        <AccessShell title={`Access: ${subject.name}`} subnav>
            <div className="flex flex-wrap items-center gap-3 text-sm text-slate-600">
                <Link href="/access/users" className="font-medium text-[#0057C6] hover:text-[#004AAD]">
                    Back to people
                </Link>
                <span>{subject.email}</span>
                <Badge tone={statusTone(subject.status)}>{subject.status}</Badge>
            </div>
            {subject.status === 'deactivated' && (
                <p className="rounded-lg bg-amber-50 px-3 py-2 text-sm text-amber-800 ring-1 ring-amber-200">
                    This account is deactivated, so nothing below applies until it is reactivated.
                </p>
            )}

            <Card title="Roles" description="A person can hold several roles. Their permissions combine, and the widest data scope wins.">
                <form onSubmit={saveRoles} className="space-y-3">
                    {roles.length === 0 && <p className="text-sm text-slate-500">There are no roles yet.</p>}
                    <ul className="space-y-2">
                        {roles.map((role) => (
                            <li key={role.id}>
                                <label className="flex items-start gap-3 text-sm">
                                    <input
                                        type="checkbox"
                                        className="mt-1 rounded border-slate-300 text-[#0057C6] focus:ring-[#0057C6]"
                                        checked={roleForm.data.role_ids.includes(role.id)}
                                        onChange={() => toggleRole(role.id)}
                                        disabled={!can.assignRoles}
                                    />
                                    <span>
                                        <span className="font-medium text-slate-800">{role.name}</span>{' '}
                                        <Badge tone="slate">{role.data_scope_label}</Badge>{' '}
                                        {!role.is_active && <Badge tone="amber">inactive</Badge>}
                                        {role.description && <span className="block text-xs text-slate-500">{role.description}</span>}
                                    </span>
                                </label>
                            </li>
                        ))}
                    </ul>
                    {roleForm.errors.role_ids && <p className="text-sm text-red-600">{roleForm.errors.role_ids}</p>}
                    {can.assignRoles && (
                        <button type="submit" className={primaryButton} disabled={roleForm.processing}>
                            {roleForm.processing ? 'Saving...' : 'Save roles'}
                        </button>
                    )}
                </form>
            </Card>

            {can.viewGrants && (
                <Card
                    title="Direct, temporary and denied permissions"
                    description="Exceptions on top of roles. A denial always wins over any grant. Entries are never deleted, only revoked, so the history stays."
                >
                    <Table>
                        <thead className="bg-slate-50 text-left text-slate-600">
                            <tr>
                                <th className="px-4 py-3 font-medium">Permission</th>
                                <th className="px-4 py-3 font-medium">Effect</th>
                                <th className="px-4 py-3 font-medium">Where</th>
                                <th className="px-4 py-3 font-medium">Expires</th>
                                <th className="px-4 py-3 font-medium">Status</th>
                                <th className="px-4 py-3 font-medium">Reason</th>
                                <th className="px-4 py-3" />
                            </tr>
                        </thead>
                        <tbody className="divide-y divide-slate-100">
                            {grants.length === 0 && (
                                <tr>
                                    <td colSpan={7} className="px-4 py-6 text-center text-slate-500">
                                        No exceptions for this person.
                                    </td>
                                </tr>
                            )}
                            {grants.map((grant) => (
                                <tr key={grant.id} className="align-top">
                                    <td className="px-4 py-3 font-mono text-xs text-slate-800">{grant.permission}</td>
                                    <td className="px-4 py-3">
                                        <Badge tone={grant.effect === 'deny' ? 'red' : 'green'}>{grant.effect === 'deny' ? 'denied' : 'granted'}</Badge>
                                    </td>
                                    <td className="px-4 py-3 text-slate-600">{grant.scope ?? 'Everywhere'}</td>
                                    <td className="px-4 py-3 text-slate-600">
                                        {grant.starts_at && grant.status === 'scheduled' ? `Starts ${formatDateTime(grant.starts_at)}; ` : ''}
                                        {formatDateTime(grant.expires_at)}
                                    </td>
                                    <td className="px-4 py-3">
                                        <Badge tone={statusTone(grant.status)}>{grant.status}</Badge>
                                    </td>
                                    <td className="px-4 py-3 text-slate-600">{grant.reason}</td>
                                    <td className="px-4 py-3 text-right">
                                        {can.manageGrants && (grant.status === 'active' || grant.status === 'scheduled') && (
                                            <button
                                                type="button"
                                                className={dangerButton}
                                                onClick={() => router.post(`/access/grants/${grant.id}/revoke`, {}, { preserveScroll: true })}
                                            >
                                                Revoke
                                            </button>
                                        )}
                                    </td>
                                </tr>
                            ))}
                        </tbody>
                    </Table>
                </Card>
            )}

            {can.manageGrants && (
                <Card title="Add an exception" description="Times use your browser's time zone.">
                    <form onSubmit={addGrant} className="grid gap-4 sm:grid-cols-2" noValidate>
                        <Field label="Permission" htmlFor="permission" error={grantForm.errors.permission} required>
                            <select id="permission" className={inputClass} value={grantForm.data.permission} onChange={(event) => grantForm.setData('permission', event.target.value)}>
                                <option value="">Choose a permission</option>
                                {modules.map((module) => (
                                    <optgroup key={module} label={module}>
                                        {permission_options
                                            .filter((option) => option.module === module)
                                            .map((option) => (
                                                <option key={option.name} value={option.name}>
                                                    {option.name}
                                                    {option.critical ? ' (manages access)' : ''}
                                                    {option.sensitive ? ' (sensitive)' : ''}
                                                </option>
                                            ))}
                                    </optgroup>
                                ))}
                            </select>
                        </Field>

                        <Field label="Effect" htmlFor="effect" error={grantForm.errors.effect}>
                            <select id="effect" className={inputClass} value={grantForm.data.effect} onChange={(event) => grantForm.setData('effect', event.target.value)}>
                                <option value="allow">Grant (allow)</option>
                                <option value="deny">Deny (overrides everything else)</option>
                            </select>
                        </Field>

                        <Field
                            label="Where it applies"
                            htmlFor="scope_id"
                            error={grantForm.errors.scope_id}
                            hint={units.length === 0 ? 'No organizational units exist yet, so it applies everywhere.' : 'A unit also covers the units below it.'}
                        >
                            <select id="scope_id" className={inputClass} value={grantForm.data.scope_id} onChange={(event) => grantForm.setData('scope_id', event.target.value)}>
                                <option value="">Everywhere</option>
                                {units.map((unit) => (
                                    <option key={unit.id} value={unit.id}>
                                        Only in: {unit.name}
                                    </option>
                                ))}
                            </select>
                        </Field>

                        <Field label="Reason" htmlFor="reason" error={grantForm.errors.reason} required>
                            <input id="reason" className={inputClass} value={grantForm.data.reason} onChange={(event) => grantForm.setData('reason', event.target.value)} />
                        </Field>

                        <Field label="Starts (optional)" htmlFor="starts_at" error={grantForm.errors.starts_at}>
                            <input id="starts_at" type="datetime-local" className={inputClass} value={grantForm.data.starts_at} onChange={(event) => grantForm.setData('starts_at', event.target.value)} />
                        </Field>

                        <Field label="Expires (optional)" htmlFor="expires_at" error={grantForm.errors.expires_at} hint="Leave empty for no expiry.">
                            <input id="expires_at" type="datetime-local" className={inputClass} value={grantForm.data.expires_at} onChange={(event) => grantForm.setData('expires_at', event.target.value)} />
                        </Field>

                        <div className="sm:col-span-2">
                            <button type="submit" className={primaryButton} disabled={grantForm.processing}>
                                {grantForm.processing ? 'Saving...' : 'Add exception'}
                            </button>
                        </div>
                    </form>
                </Card>
            )}
        <AuditHistory type="user" id={subject.id} />
        </AccessShell>
    );
}
