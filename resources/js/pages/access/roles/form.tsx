import { FormEvent } from 'react';
import { Link, useForm, usePage } from '@inertiajs/react';
import AccessShell from '../../../components/access/access-shell';
import { Badge, Card, Field, inputClass, primaryButton } from '../../../components/access/ui';

type RoleData = {
    id: number;
    name: string;
    description: string | null;
    data_scope: string;
    is_active: boolean;
};

type PermissionRow = {
    name: string;
    label: string;
    description: string;
    critical: boolean;
    sensitive: boolean;
};

type ModuleRow = {
    module: string;
    label: string;
    permissions: PermissionRow[];
};

type RoleFormProps = {
    role: RoleData | null;
    scopes: { value: string; label: string }[];
    modules: ModuleRow[];
    granted: string[];
    permission_scopes: Record<string, string>;
    can: { update: boolean; managePermissions: boolean };
    errors: Record<string, string>;
};

export default function RoleForm() {
    const { role, scopes, modules, granted, permission_scopes, can, errors } = usePage<RoleFormProps>().props;

    const details = useForm({
        name: role?.name ?? '',
        description: role?.description ?? '',
        data_scope: role?.data_scope ?? 'own',
    });

    const matrix = useForm<{ permissions: string[]; permission_scopes: Record<string, string> }>({ permissions: granted, permission_scopes });

    // Changing the data scope of an existing role widens or narrows access for everyone
    // who holds it, so the server requires the "manage permissions" permission for it.
    const scopeLocked = role !== null && !can.managePermissions;

    function saveDetails(event: FormEvent<HTMLFormElement>) {
        event.preventDefault();

        if (role === null) {
            details.post('/access/roles');
        } else {
            details.put(`/access/roles/${role.id}`, { preserveScroll: true });
        }
    }

    function savePermissions(event: FormEvent<HTMLFormElement>) {
        event.preventDefault();

        if (role !== null) {
            matrix.put(`/access/roles/${role.id}/permissions`, { preserveScroll: true });
        }
    }

    function toggle(name: string) {
        const next = matrix.data.permissions.includes(name)
            ? matrix.data.permissions.filter((item) => item !== name)
            : [...matrix.data.permissions, name];

        matrix.setData('permissions', next);
    }

    function toggleModule(module: ModuleRow) {
        const names = module.permissions.map((permission) => permission.name);
        const allSelected = names.every((name) => matrix.data.permissions.includes(name));
        const rest = matrix.data.permissions.filter((name) => !names.includes(name));

        matrix.setData('permissions', allSelected ? rest : [...rest, ...names]);
    }

    return (
        <AccessShell title={role === null ? 'New role' : `Role: ${role.name}`}>
            <Link href="/access/roles" className="text-sm font-medium text-indigo-600 hover:text-indigo-800">
                Back to roles
            </Link>

            <Card title="Details">
                <form onSubmit={saveDetails} className="grid gap-4 sm:grid-cols-2" noValidate>
                    <Field label="Name" htmlFor="name" error={details.errors.name}>
                        <input
                            id="name"
                            className={inputClass}
                            value={details.data.name}
                            onChange={(event) => details.setData('name', event.target.value)}
                            disabled={!can.update}
                        />
                    </Field>

                    <Field
                        label="Data scope"
                        htmlFor="data_scope"
                        error={details.errors.data_scope ?? errors.data_scope}
                        hint={scopeLocked ? 'Changing the scope of an existing role needs the "manage permissions" permission.' : 'How far this role reaches across records.'}
                    >
                        <select
                            id="data_scope"
                            className={inputClass}
                            value={details.data.data_scope}
                            onChange={(event) => details.setData('data_scope', event.target.value)}
                            disabled={!can.update || scopeLocked}
                        >
                            {scopes.map((scope) => (
                                <option key={scope.value} value={scope.value}>
                                    {scope.label}
                                </option>
                            ))}
                        </select>
                    </Field>

                    <div className="sm:col-span-2">
                        <Field label="Description" htmlFor="description" error={details.errors.description}>
                            <textarea
                                id="description"
                                rows={2}
                                className={inputClass}
                                value={details.data.description}
                                onChange={(event) => details.setData('description', event.target.value)}
                                disabled={!can.update}
                            />
                        </Field>
                    </div>

                    {can.update && (
                        <div className="sm:col-span-2">
                            <button type="submit" className={primaryButton} disabled={details.processing}>
                                {details.processing ? 'Saving...' : role === null ? 'Create role' : 'Save details'}
                            </button>
                        </div>
                    )}
                </form>
            </Card>

            {role === null && <p className="text-sm text-slate-600">After you create the role you can choose its permissions.</p>}

            {role !== null && (
                <form onSubmit={savePermissions} className="space-y-4">
                    <div className="flex flex-wrap items-center justify-between gap-3">
                        <div>
                            <h2 className="text-base font-semibold text-slate-900">Permissions</h2>
                            <p className="text-sm text-slate-600">
                                {can.managePermissions
                                    ? 'Tick what people with this role may do. New modules appear here automatically.'
                                    : 'You can see these permissions but not change them.'}
                            </p>
                        </div>
                        {can.managePermissions && (
                            <button type="submit" className={primaryButton} disabled={matrix.processing}>
                                {matrix.processing ? 'Saving...' : 'Save permissions'}
                            </button>
                        )}
                    </div>

                    {(matrix.errors.permissions ?? errors.permissions) && (
                        <p role="alert" className="text-sm text-red-600">
                            {matrix.errors.permissions ?? errors.permissions}
                        </p>
                    )}

                    <div className="grid gap-4 md:grid-cols-2">
                        {modules.map((module) => {
                            const allSelected = module.permissions.every((permission) => matrix.data.permissions.includes(permission.name));

                            return (
                                <section key={module.module} className="rounded-xl bg-white p-5 shadow-sm ring-1 ring-slate-200">
                                    <div className="flex items-center justify-between">
                                        <h3 className="font-semibold text-slate-900">{module.label}</h3>
                                        {can.managePermissions && (
                                            <button type="button" onClick={() => toggleModule(module)} className="text-xs font-medium text-indigo-600 hover:text-indigo-800">
                                                {allSelected ? 'Clear all' : 'Select all'}
                                            </button>
                                        )}
                                    </div>
                                    <ul className="mt-3 space-y-3">
                                        {module.permissions.map((permission) => (
                                            <li key={permission.name}>
                                                <label className="flex items-start gap-3 text-sm">
                                                    <input
                                                        type="checkbox"
                                                        className="mt-1 rounded border-slate-300 text-indigo-600 focus:ring-indigo-500"
                                                        checked={matrix.data.permissions.includes(permission.name)}
                                                        onChange={() => toggle(permission.name)}
                                                        disabled={!can.managePermissions}
                                                    />
                                                    <span>
                                                        <span className="font-medium text-slate-800">{permission.label}</span>{' '}
                                                        {permission.critical && <Badge tone="red">manages access</Badge>}{' '}
                                                        {permission.sensitive && <Badge tone="amber">sensitive</Badge>}
                                                        <span className="block text-xs text-slate-500">{permission.description}</span>
                                                        {matrix.data.permissions.includes(permission.name) && (
                                                            <select
                                                                className={`${inputClass} mt-2 max-w-xs`}
                                                                value={matrix.data.permission_scopes[permission.name] ?? details.data.data_scope}
                                                                onChange={(event) => matrix.setData('permission_scopes', { ...matrix.data.permission_scopes, [permission.name]: event.target.value })}
                                                                disabled={!can.managePermissions}
                                                            >
                                                                {scopes.map((scope) => <option key={scope.value} value={scope.value}>{scope.label}</option>)}
                                                            </select>
                                                        )}
                                                    </span>
                                                </label>
                                            </li>
                                        ))}
                                    </ul>
                                </section>
                            );
                        })}
                    </div>
                </form>
            )}
        </AccessShell>
    );
}
