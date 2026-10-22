import { FormEvent, useState } from 'react';
import { Link, router, useForm, usePage } from '@inertiajs/react';
import AccessShell from '../../components/access/access-shell';
import { Badge, Card, Field, Table, dangerButton, formatDateTime, inputClass, linkButton, primaryButton, statusTone, toIsoUtc } from '../../components/access/ui';
import EmployeeHrPanel, { type HrPanelData } from '../../components/hr/employee-hr-panel';

type EmployeeData = {
    id: number;
    employee_number: string;
    full_name: string;
    work_email: string | null;
    phone: string | null;
    job_title: string | null;
    employment_status: string;
    unit: string | null;
    manager: { id: number; full_name: string } | null;
    start_date: string | null;
    end_date: string | null;
    skills: string | null;
    archived: boolean;
};

type ShareRow = {
    id: number;
    grantee: string;
    permission: string;
    expires_at: string | null;
    status: string;
};

type EmployeeShowProps = {
    employee: EmployeeData;
    sensitive: { date_of_birth: string | null; home_address: string | null } | null;
    login: { exists: boolean; status: string | null };
    direct_reports: { id: number; full_name: string }[];
    memberships: { unit: string | null; is_primary: boolean }[];
    shares: ShareRow[];
    share_targets: { users: { id: number; label: string }[]; units: { id: number; label: string }[] };
    can: { update: boolean; delete: boolean; restore: boolean; manageSharing: boolean; inviteLogin: boolean };
    hr: HrPanelData;
};

function Detail({ label, children }: { label: string; children: React.ReactNode }) {
    return (
        <div>
            <dt className="text-xs font-medium uppercase tracking-wide text-slate-500">{label}</dt>
            <dd className="mt-1 text-sm text-slate-900">{children || <span className="text-slate-400">Not set</span>}</dd>
        </div>
    );
}

export default function EmployeeShow() {
    const { employee, sensitive, login, direct_reports, memberships, shares, share_targets, can, hr } = usePage<EmployeeShowProps>().props;
    const [granteeType, setGranteeType] = useState<'user' | 'organizational_unit'>('user');

    const invite = useForm({ name: employee.full_name, email: employee.work_email ?? '', employee_profile_id: employee.id });
    const share = useForm({ grantee_type: 'user', grantee_id: '', permission: 'employees.view', expires_at: '' });

    function sendInvite(event: FormEvent<HTMLFormElement>) {
        event.preventDefault();
        invite.post('/accounts', { preserveScroll: true });
    }

    function addShare(event: FormEvent<HTMLFormElement>) {
        event.preventDefault();

        share.transform((data) => ({ ...data, grantee_type: granteeType, expires_at: toIsoUtc(data.expires_at) }));
        share.post(`/employees/${employee.id}/shares`, {
            preserveScroll: true,
            onSuccess: () => share.reset(),
        });
    }

    const targets = granteeType === 'user' ? share_targets.users : share_targets.units;

    return (
        <AccessShell title={employee.full_name}>
            <div className="flex flex-wrap items-center gap-3 text-sm">
                <Link href="/employees" className="font-medium text-indigo-600 hover:text-indigo-800">
                    Back to employees
                </Link>
                <span className="font-mono text-xs text-slate-500">{employee.employee_number}</span>
                <Badge tone={employee.archived ? 'amber' : 'green'}>{employee.archived ? 'archived' : employee.employment_status}</Badge>
                {can.update && (
                    <Link href={`/employees/${employee.id}/edit`} className={linkButton}>
                        Edit
                    </Link>
                )}
                {can.delete && (
                    <button
                        type="button"
                        className={dangerButton}
                        onClick={() => {
                            if (window.confirm('Archive this employee record? Nothing is deleted and it can be restored.')) {
                                router.delete(`/employees/${employee.id}`);
                            }
                        }}
                    >
                        Archive
                    </button>
                )}
                {can.restore && (
                    <button type="button" className={linkButton} onClick={() => router.post(`/employees/${employee.id}/restore`)}>
                        Restore
                    </button>
                )}
            </div>

            {login.exists && login.status === 'active' && employee.archived && (
                <p className="rounded-lg bg-amber-50 px-3 py-2 text-sm text-amber-800 ring-1 ring-amber-200">
                    This record is archived but the person still has an active login. Deactivate the account separately under Accounts.
                </p>
            )}

            <Card title="Details">
                <dl className="grid gap-4 sm:grid-cols-3">
                    <Detail label="Job title">{employee.job_title}</Detail>
                    <Detail label="Primary unit">{employee.unit}</Detail>
                    <Detail label="Reports to">
                        {employee.manager && (
                            <Link href={`/employees/${employee.manager.id}`} className={linkButton}>
                                {employee.manager.full_name}
                            </Link>
                        )}
                    </Detail>
                    <Detail label="Work email">{employee.work_email}</Detail>
                    <Detail label="Phone">{employee.phone}</Detail>
                    <Detail label="Login">{login.exists ? (login.status ?? 'has a login') : 'No login'}</Detail>
                    <Detail label="Start date">{employee.start_date}</Detail>
                    <Detail label="End date">{employee.end_date}</Detail>
                    <Detail label="Units">{memberships.map((m) => `${m.unit ?? ''}${m.is_primary ? ' (primary)' : ''}`).join(', ')}</Detail>
                    <div className="sm:col-span-3">
                        <Detail label="Skills and qualifications">{employee.skills}</Detail>
                    </div>
                </dl>
            </Card>

            {sensitive !== null && (
                <Card title="Sensitive HR information" description="Visible only because you hold the sensitive-fields permission for this record.">
                    <dl className="grid gap-4 sm:grid-cols-2">
                        <Detail label="Date of birth">{sensitive.date_of_birth}</Detail>
                        <Detail label="Home address">{sensitive.home_address}</Detail>
                    </dl>
                </Card>
            )}

            <EmployeeHrPanel employeeId={employee.id} hr={hr} />

            {direct_reports.length > 0 && (
                <Card title="Direct reports" description="Only people you may see are listed.">
                    <ul className="space-y-1 text-sm">
                        {direct_reports.map((person) => (
                            <li key={person.id}>
                                <Link href={`/employees/${person.id}`} className={linkButton}>
                                    {person.full_name}
                                </Link>
                            </li>
                        ))}
                    </ul>
                </Card>
            )}

            {can.inviteLogin && (
                <Card title="Give this person a login" description="They receive a link to choose their own password. No access is assigned; configure that under User access.">
                    <form onSubmit={sendInvite} className="grid gap-4 sm:grid-cols-2" noValidate>
                        <Field label="Name" htmlFor="invite_name" error={invite.errors.name}>
                            <input id="invite_name" className={inputClass} value={invite.data.name} onChange={(event) => invite.setData('name', event.target.value)} />
                        </Field>
                        <Field label="Email" htmlFor="invite_email" error={invite.errors.email ?? invite.errors.employee_profile_id}>
                            <input id="invite_email" type="email" className={inputClass} value={invite.data.email} onChange={(event) => invite.setData('email', event.target.value)} />
                        </Field>
                        <div className="sm:col-span-2">
                            <button type="submit" className={primaryButton} disabled={invite.processing}>
                                {invite.processing ? 'Sending...' : 'Send invitation'}
                            </button>
                        </div>
                    </form>
                </Card>
            )}

            {can.manageSharing && (
                <Card title="Sharing" description="Give one person or one unit access to this record only. You can only share what you can do yourself.">
                    <Table>
                        <thead className="bg-slate-50 text-left text-slate-600">
                            <tr>
                                <th className="px-4 py-3 font-medium">Shared with</th>
                                <th className="px-4 py-3 font-medium">Permission</th>
                                <th className="px-4 py-3 font-medium">Expires</th>
                                <th className="px-4 py-3 font-medium">Status</th>
                                <th className="px-4 py-3" />
                            </tr>
                        </thead>
                        <tbody className="divide-y divide-slate-100">
                            {shares.length === 0 && (
                                <tr>
                                    <td colSpan={5} className="px-4 py-6 text-center text-slate-500">
                                        Not shared with anyone.
                                    </td>
                                </tr>
                            )}
                            {shares.map((row) => (
                                <tr key={row.id}>
                                    <td className="px-4 py-3 text-slate-900">{row.grantee}</td>
                                    <td className="px-4 py-3 font-mono text-xs text-slate-800">{row.permission}</td>
                                    <td className="px-4 py-3 text-slate-600">{formatDateTime(row.expires_at)}</td>
                                    <td className="px-4 py-3">
                                        <Badge tone={statusTone(row.status)}>{row.status}</Badge>
                                    </td>
                                    <td className="px-4 py-3 text-right">
                                        {(row.status === 'active' || row.status === 'scheduled') && (
                                            <button type="button" className={dangerButton} onClick={() => router.post(`/employees/${employee.id}/shares/${row.id}/revoke`, {}, { preserveScroll: true })}>
                                                Revoke
                                            </button>
                                        )}
                                    </td>
                                </tr>
                            ))}
                        </tbody>
                    </Table>

                    <form onSubmit={addShare} className="mt-5 grid gap-4 sm:grid-cols-2" noValidate>
                        <Field label="Share with" htmlFor="grantee_type">
                            <select
                                id="grantee_type"
                                className={inputClass}
                                value={granteeType}
                                onChange={(event) => {
                                    setGranteeType(event.target.value as 'user' | 'organizational_unit');
                                    share.setData('grantee_id', '');
                                }}
                            >
                                <option value="user">A person</option>
                                <option value="organizational_unit">A unit</option>
                            </select>
                        </Field>
                        <Field label={granteeType === 'user' ? 'Person' : 'Unit'} htmlFor="grantee_id" error={share.errors.grantee_id}>
                            <select id="grantee_id" className={inputClass} value={share.data.grantee_id} onChange={(event) => share.setData('grantee_id', event.target.value)}>
                                <option value="">Choose</option>
                                {targets.map((target) => (
                                    <option key={target.id} value={target.id}>
                                        {target.label}
                                    </option>
                                ))}
                            </select>
                        </Field>
                        <Field label="Allow" htmlFor="permission" error={share.errors.permission}>
                            <select id="permission" className={inputClass} value={share.data.permission} onChange={(event) => share.setData('permission', event.target.value)}>
                                <option value="employees.view">View this record</option>
                                <option value="employees.update">View and edit this record</option>
                            </select>
                        </Field>
                        <Field label="Expires (optional)" htmlFor="share_expires_at" error={share.errors.expires_at} hint="Uses your browser's time zone. Leave empty for no expiry.">
                            <input id="share_expires_at" type="datetime-local" className={inputClass} value={share.data.expires_at} onChange={(event) => share.setData('expires_at', event.target.value)} />
                        </Field>
                        <div className="sm:col-span-2">
                            <button type="submit" className={primaryButton} disabled={share.processing}>
                                {share.processing ? 'Sharing...' : 'Share record'}
                            </button>
                        </div>
                    </form>
                </Card>
            )}
        </AccessShell>
    );
}
