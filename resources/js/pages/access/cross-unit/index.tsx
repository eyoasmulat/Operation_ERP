import { FormEvent } from 'react';
import { router, useForm, usePage } from '@inertiajs/react';
import AccessShell from '../../../components/access/access-shell';
import { Badge, Card, Field, Table, dangerButton, formatDateTime, inputClass, primaryButton, statusTone, toIsoUtc } from '../../../components/access/ui';

type CrossGrant = {
    id: number;
    grantee: string | null;
    target: string | null;
    permission: string;
    include_descendants: boolean;
    reason: string | null;
    expires_at: string | null;
    status: string;
};

type CrossUnitProps = {
    grants: CrossGrant[];
    units: { id: number; name: string }[];
    permissions: { name: string; description: string }[];
};

export default function CrossUnitIndex() {
    const { grants, units, permissions } = usePage<CrossUnitProps>().props;

    const form = useForm({
        grantee_unit_id: '',
        target_unit_id: '',
        permission: '',
        reason: '',
        include_descendants: true,
        expires_at: '',
    });

    function submit(event: FormEvent<HTMLFormElement>) {
        event.preventDefault();

        form.transform((data) => ({ ...data, expires_at: toIsoUtc(data.expires_at) }));
        form.post('/access/cross-unit', {
            preserveScroll: true,
            onSuccess: () => form.reset(),
        });
    }

    return (
        <AccessShell title="Cross-department access" subnav>
            <p className="max-w-3xl text-sm text-slate-600">
                By default people only see their own unit&apos;s records. Here you explicitly let members of one unit reach another unit&apos;s records
                for <strong>one permission they already hold</strong>. It never gives a permission to someone who does not have it, and permissions that
                manage access or are sensitive can never cross departments.
            </p>

            <Table>
                <thead className="bg-slate-50 text-left text-slate-600">
                    <tr>
                        <th className="px-4 py-3 font-medium">Members of</th>
                        <th className="px-4 py-3 font-medium">Can reach records of</th>
                        <th className="px-4 py-3 font-medium">For permission</th>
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
                                No cross-department rules. Every unit is separate.
                            </td>
                        </tr>
                    )}
                    {grants.map((grant) => (
                        <tr key={grant.id} className="align-top">
                            <td className="px-4 py-3 text-slate-900">{grant.grantee}</td>
                            <td className="px-4 py-3 text-slate-900">
                                {grant.target}
                                {grant.include_descendants ? ' and units below' : ' only'}
                            </td>
                            <td className="px-4 py-3 font-mono text-xs text-slate-800">{grant.permission}</td>
                            <td className="px-4 py-3 text-slate-600">{formatDateTime(grant.expires_at)}</td>
                            <td className="px-4 py-3">
                                <Badge tone={statusTone(grant.status)}>{grant.status}</Badge>
                            </td>
                            <td className="px-4 py-3 text-slate-600">{grant.reason}</td>
                            <td className="px-4 py-3 text-right">
                                {(grant.status === 'active' || grant.status === 'scheduled') && (
                                    <button type="button" className={dangerButton} onClick={() => router.post(`/access/cross-unit/${grant.id}/revoke`, {}, { preserveScroll: true })}>
                                        Revoke
                                    </button>
                                )}
                            </td>
                        </tr>
                    ))}
                </tbody>
            </Table>

            <Card title="Add a rule" description="Times use your browser's time zone.">
                {units.length < 2 ? (
                    <p className="text-sm text-slate-600">
                        You need at least two organizational units before you can create a rule. Managing the organizational structure comes in a later step.
                    </p>
                ) : (
                    <form onSubmit={submit} className="grid gap-4 sm:grid-cols-2" noValidate>
                        <Field label="Members of this unit..." htmlFor="grantee_unit_id" error={form.errors.grantee_unit_id} required>
                            <select id="grantee_unit_id" className={inputClass} value={form.data.grantee_unit_id} onChange={(event) => form.setData('grantee_unit_id', event.target.value)}>
                                <option value="">Choose a unit</option>
                                {units.map((unit) => (
                                    <option key={unit.id} value={unit.id}>
                                        {unit.name}
                                    </option>
                                ))}
                            </select>
                        </Field>

                        <Field label="...can reach records of this unit" htmlFor="target_unit_id" error={form.errors.target_unit_id} required>
                            <select id="target_unit_id" className={inputClass} value={form.data.target_unit_id} onChange={(event) => form.setData('target_unit_id', event.target.value)}>
                                <option value="">Choose a unit</option>
                                {units.map((unit) => (
                                    <option key={unit.id} value={unit.id}>
                                        {unit.name}
                                    </option>
                                ))}
                            </select>
                        </Field>

                        <Field label="For this permission" htmlFor="permission" error={form.errors.permission} required>
                            <select id="permission" className={inputClass} value={form.data.permission} onChange={(event) => form.setData('permission', event.target.value)}>
                                <option value="">Choose a permission</option>
                                {permissions.map((permission) => (
                                    <option key={permission.name} value={permission.name}>
                                        {permission.name}
                                    </option>
                                ))}
                            </select>
                        </Field>

                        <Field label="Reason" htmlFor="reason" error={form.errors.reason} required>
                            <input id="reason" className={inputClass} value={form.data.reason} onChange={(event) => form.setData('reason', event.target.value)} />
                        </Field>

                        <Field label="Expires (optional)" htmlFor="expires_at" error={form.errors.expires_at} hint="Leave empty for no expiry.">
                            <input id="expires_at" type="datetime-local" className={inputClass} value={form.data.expires_at} onChange={(event) => form.setData('expires_at', event.target.value)} />
                        </Field>

                        <label className="flex items-center gap-2 self-end pb-2 text-sm text-slate-700">
                            <input
                                type="checkbox"
                                className="rounded border-slate-300 text-[#0057C6] focus:ring-[#0057C6]"
                                checked={form.data.include_descendants}
                                onChange={(event) => form.setData('include_descendants', event.target.checked)}
                            />
                            Include the units below the target unit
                        </label>

                        <div className="sm:col-span-2">
                            <button type="submit" className={primaryButton} disabled={form.processing}>
                                {form.processing ? 'Saving...' : 'Add rule'}
                            </button>
                        </div>
                    </form>
                )}
            </Card>
        </AccessShell>
    );
}
