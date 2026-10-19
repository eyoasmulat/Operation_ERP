import { useState } from 'react';
import { Link, router, usePage } from '@inertiajs/react';
import AccessShell from '../../../components/access/access-shell';
import { Badge, Table, dangerButton, inputClass, linkButton, primaryButton } from '../../../components/access/ui';

type RoleRow = {
    id: number;
    name: string;
    description: string | null;
    data_scope_label: string;
    is_active: boolean;
    permissions_count: number;
    users_count: number;
};

type RolesPageProps = {
    roles: RoleRow[];
    can: { create: boolean; update: boolean };
    errors: Record<string, string>;
};

export default function RolesIndex() {
    const { roles, can, errors } = usePage<RolesPageProps>().props;
    const [duplicating, setDuplicating] = useState<number | null>(null);
    const [copyName, setCopyName] = useState('');

    function duplicate(role: RoleRow) {
        router.post(
            `/access/roles/${role.id}/duplicate`,
            { name: copyName },
            {
                preserveScroll: true,
                onSuccess: () => {
                    setDuplicating(null);
                    setCopyName('');
                },
            },
        );
    }

    return (
        <AccessShell title="Roles">
            <p className="max-w-3xl text-sm text-slate-600">
                Roles are configuration, not code. Create the roles your company needs, choose what each one can do, and assign them to people. The
                data scope decides how far a role&apos;s permissions reach.
            </p>

            {can.create && (
                <div>
                    <Link href="/access/roles/create" className={primaryButton}>
                        New role
                    </Link>
                </div>
            )}

            <Table>
                <thead className="bg-slate-50 text-left text-slate-600">
                    <tr>
                        <th className="px-4 py-3 font-medium">Role</th>
                        <th className="px-4 py-3 font-medium">Reach</th>
                        <th className="px-4 py-3 font-medium">Permissions</th>
                        <th className="px-4 py-3 font-medium">People</th>
                        <th className="px-4 py-3 font-medium">Status</th>
                        <th className="px-4 py-3" />
                    </tr>
                </thead>
                <tbody className="divide-y divide-slate-100">
                    {roles.length === 0 && (
                        <tr>
                            <td colSpan={6} className="px-4 py-6 text-center text-slate-500">
                                No roles yet.
                            </td>
                        </tr>
                    )}
                    {roles.map((role) => (
                        <tr key={role.id} className="align-top">
                            <td className="px-4 py-3">
                                <div className="font-medium text-slate-900">{role.name}</div>
                                {role.description && <div className="text-xs text-slate-500">{role.description}</div>}
                                {duplicating === role.id && (
                                    <div className="mt-2 flex items-center gap-2">
                                        <input
                                            aria-label={`Name for the copy of ${role.name}`}
                                            className={inputClass}
                                            value={copyName}
                                            onChange={(event) => setCopyName(event.target.value)}
                                            placeholder="Name for the copy"
                                        />
                                        <button type="button" className={linkButton} onClick={() => duplicate(role)}>
                                            Save
                                        </button>
                                        <button type="button" className={dangerButton} onClick={() => setDuplicating(null)}>
                                            Cancel
                                        </button>
                                    </div>
                                )}
                                {duplicating === role.id && errors.name && <p className="mt-1 text-sm text-red-600">{errors.name}</p>}
                            </td>
                            <td className="px-4 py-3 text-slate-600">{role.data_scope_label}</td>
                            <td className="px-4 py-3 text-slate-600">{role.permissions_count}</td>
                            <td className="px-4 py-3 text-slate-600">{role.users_count}</td>
                            <td className="px-4 py-3">
                                <Badge tone={role.is_active ? 'green' : 'slate'}>{role.is_active ? 'active' : 'inactive'}</Badge>
                            </td>
                            <td className="space-x-3 px-4 py-3 text-right">
                                <Link href={`/access/roles/${role.id}/edit`} className={linkButton}>
                                    Open
                                </Link>
                                {can.create && (
                                    <button type="button" className={linkButton} onClick={() => setDuplicating(role.id)}>
                                        Duplicate
                                    </button>
                                )}
                                {can.update && role.is_active && (
                                    <button
                                        type="button"
                                        className={dangerButton}
                                        onClick={() => router.post(`/access/roles/${role.id}/deactivate`, {}, { preserveScroll: true })}
                                    >
                                        Deactivate
                                    </button>
                                )}
                                {can.update && !role.is_active && (
                                    <button
                                        type="button"
                                        className={linkButton}
                                        onClick={() => router.post(`/access/roles/${role.id}/activate`, {}, { preserveScroll: true })}
                                    >
                                        Activate
                                    </button>
                                )}
                            </td>
                        </tr>
                    ))}
                </tbody>
            </Table>
        </AccessShell>
    );
}
