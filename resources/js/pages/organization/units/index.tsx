import { Link, router, usePage } from '@inertiajs/react';
import AccessShell from '../../../components/access/access-shell';
import { Badge, Table, dangerButton, linkButton, primaryButton } from '../../../components/access/ui';

type UnitRow = {
    id: number;
    name: string;
    code: string | null;
    type: string;
    parent: string | null;
    is_active: boolean;
    depth: number;
    members_count: number;
};

type UnitsPageProps = {
    units: UnitRow[];
    can: { create: boolean; update: boolean; deactivate: boolean };
};

export default function UnitsIndex() {
    const { units, can } = usePage<UnitsPageProps>().props;

    return (
        <AccessShell title="Organization">
            <p className="max-w-3xl text-sm text-slate-600">
                Departments, teams, branches and any other unit your company uses. Units form a hierarchy, and membership decides which records
                people can reach through their role&apos;s data scope. A deactivated unit stops giving its members access.
            </p>

            {can.create && (
                <div>
                    <Link href="/organization/units/create" className={primaryButton}>
                        New unit
                    </Link>
                </div>
            )}

            <Table>
                <thead className="bg-slate-50 text-left text-slate-600">
                    <tr>
                        <th className="px-4 py-3 font-medium">Unit</th>
                        <th className="px-4 py-3 font-medium">Type</th>
                        <th className="px-4 py-3 font-medium">Code</th>
                        <th className="px-4 py-3 font-medium">People</th>
                        <th className="px-4 py-3 font-medium">Status</th>
                        <th className="px-4 py-3" />
                    </tr>
                </thead>
                <tbody className="divide-y divide-slate-100">
                    {units.length === 0 && (
                        <tr>
                            <td colSpan={6} className="px-4 py-6 text-center text-slate-500">
                                No units yet.
                            </td>
                        </tr>
                    )}
                    {units.map((unit) => (
                        <tr key={unit.id}>
                            <td className="px-4 py-3 text-slate-900" style={{ paddingLeft: `${1 + unit.depth * 1.5}rem` }}>
                                {unit.depth > 0 && <span className="mr-1 text-slate-400">&#8627;</span>}
                                {unit.name}
                            </td>
                            <td className="px-4 py-3 text-slate-600">{unit.type}</td>
                            <td className="px-4 py-3 font-mono text-xs text-slate-600">{unit.code ?? ''}</td>
                            <td className="px-4 py-3 text-slate-600">{unit.members_count}</td>
                            <td className="px-4 py-3">
                                <Badge tone={unit.is_active ? 'green' : 'slate'}>{unit.is_active ? 'active' : 'inactive'}</Badge>
                            </td>
                            <td className="space-x-3 px-4 py-3 text-right">
                                <Link href={`/organization/units/${unit.id}/edit`} className={linkButton}>
                                    Open
                                </Link>
                                {can.deactivate && unit.is_active && (
                                    <button type="button" className={dangerButton} onClick={() => router.post(`/organization/units/${unit.id}/deactivate`, {}, { preserveScroll: true })}>
                                        Deactivate
                                    </button>
                                )}
                                {can.deactivate && !unit.is_active && (
                                    <button type="button" className={linkButton} onClick={() => router.post(`/organization/units/${unit.id}/activate`, {}, { preserveScroll: true })}>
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
