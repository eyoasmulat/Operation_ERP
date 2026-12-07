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
    organizational_unit_id: number | null;
};

type PermissionRow = {
    name: string;
    label: string;
    description: string;
    critical: boolean;
    sensitive: boolean;
    strict: boolean;
    max_scope: string;
    max_scope_rank: number;
};

type ModuleRow = {
    module: string;
    label: string;
    scoped: boolean;
    view_permission: string | null;
    permissions: PermissionRow[];
};

type ScopeOption = { value: string; label: string; phrase: string; rank: number };

type RoleFormProps = {
    role: RoleData | null;
    scopes: ScopeOption[];
    modules: ModuleRow[];
    granted: string[];
    permission_scopes: Record<string, string>;
    owner_units: { id: number; name: string }[];
    role_scope_required: boolean;
    selected_unit_id: number | null;
    restricted_permissions: string[];
    can: { update: boolean; managePermissions: boolean };
    errors: Record<string, string>;
};

export default function RoleForm() {
    const {
        role,
        scopes,
        modules,
        granted,
        permission_scopes,
        owner_units,
        role_scope_required,
        selected_unit_id,
        restricted_permissions,
        can,
        errors,
    } = usePage<RoleFormProps>().props;

    const details = useForm({
        name: role?.name ?? '',
        description: role?.description ?? '',
        data_scope: role?.data_scope ?? 'own',
        organizational_unit_id: selected_unit_id ?? '',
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

    // The scope a permission really has: its own choice, or the role's saved default.
    const defaultScope = role?.data_scope ?? details.data.data_scope;

    function scopeOf(name: string): ScopeOption {
        const value = matrix.data.permission_scopes[name] ?? defaultScope;

        return scopes.find((scope) => scope.value === value) ?? scopes[0];
    }

    function setScope(name: string, value: string) {
        const next = { ...matrix.data.permission_scopes };

        // Following the role default needs no stored override.
        if (value === defaultScope) {
            delete next[name];
        } else {
            next[name] = value;
        }

        matrix.setData('permission_scopes', next);
    }

    function permissionScopes(permission: PermissionRow): ScopeOption[] {
        return scopes.filter((scope) => scope.rank <= permission.max_scope_rank);
    }

    function scopeExceedsPool(permission: PermissionRow): boolean {
        return matrix.data.permissions.includes(permission.name)
            && scopeOf(permission.name).rank > permission.max_scope_rank;
    }

    /** Hard ceiling: an action never reaches further than the module's "view" permission. */
    function ceilingNote(module: ModuleRow, permission: PermissionRow): { tone: 'warn' | 'error'; text: string } | null {
        if (!module.scoped || !module.view_permission || permission.name === module.view_permission) {
            return null;
        }

        const own = scopeOf(permission.name);

        if (!matrix.data.permissions.includes(module.view_permission)) {
            return permission.strict
                ? { tone: 'error', text: `Needs "${module.view_permission}" in this role. An action can never reach further than what people may see.` }
                : null;
        }

        const view = scopeOf(module.view_permission);

        if (own.rank > view.rank) {
            return {
                tone: permission.strict ? 'error' : 'warn',
                text: permission.strict
                    ? `Not allowed: wider than viewing (${view.phrase}). Widen the view scope or narrow this one.`
                    : `Wider than viewing. People will only be able to do this for records they can see: ${view.phrase}.`,
            };
        }

        return null;
    }

    const blocked = modules.some((module) => module.permissions.some((permission) => (
        matrix.data.permissions.includes(permission.name)
        && (ceilingNote(module, permission)?.tone === 'error' || scopeExceedsPool(permission))
    )));

    function toggle(name: string) {
        const removing = matrix.data.permissions.includes(name);
        const next = removing ? matrix.data.permissions.filter((item) => item !== name) : [...matrix.data.permissions, name];

        if (removing && matrix.data.permission_scopes[name] !== undefined) {
            const scopesLeft = { ...matrix.data.permission_scopes };
            delete scopesLeft[name];
            matrix.setData({ permissions: next, permission_scopes: scopesLeft });

            return;
        }

        matrix.setData('permissions', next);
    }

    function toggleModule(module: ModuleRow) {
        const names = module.permissions.map((permission) => permission.name);
        const allSelected = names.every((name) => matrix.data.permissions.includes(name));
        const rest = matrix.data.permissions.filter((name) => !names.includes(name));

        matrix.setData('permissions', allSelected ? rest : [...rest, ...names]);
    }

    return (
        <AccessShell title={role === null ? 'New role' : `Role: ${role.name}`} subnav>
            <Link href="/access/roles" className="text-sm font-medium text-[#0057C6] hover:text-[#004AAD]">
                Back to roles
            </Link>

            <Card title="Details">
                <form onSubmit={saveDetails} className="grid gap-4 sm:grid-cols-2" noValidate>
                    <Field label="Name" htmlFor="name" error={details.errors.name} required>
                        <input
                            id="name"
                            className={inputClass}
                            value={details.data.name}
                            onChange={(event) => details.setData('name', event.target.value)}
                            disabled={!can.update}
                            required
                        />
                    </Field>

                    {role === null && role_scope_required && (
                        <Field
                            label="Role hierarchy"
                            htmlFor="organizational_unit_id"
                            error={details.errors.organizational_unit_id ?? errors.organizational_unit_id}
                            hint="This role and its permissions can only be managed and assigned within this unit hierarchy."
                            required
                        >
                            <select
                                id="organizational_unit_id"
                                className={inputClass}
                                value={details.data.organizational_unit_id}
                                onChange={(event) => details.setData('organizational_unit_id', event.target.value)}
                                disabled={!can.update}
                                required
                            >
                                <option value="">Choose a unit</option>
                                {owner_units.map((unit) => (
                                    <option key={unit.id} value={unit.id}>
                                        {unit.name}
                                    </option>
                                ))}
                            </select>
                        </Field>
                    )}

                    {role !== null && role.organizational_unit_id !== null && (
                        <Field label="Role hierarchy" htmlFor="role-hierarchy">
                            <p id="role-hierarchy" className="text-sm text-slate-700 dark:text-slate-300">
                                {owner_units.find((unit) => unit.id === role.organizational_unit_id)?.name ?? 'Assigned unit hierarchy'}
                            </p>
                        </Field>
                    )}

                    <Field
                        label="Data scope"
                        htmlFor="data_scope"
                        error={details.errors.data_scope ?? errors.data_scope}
                        hint={scopeLocked ? 'Changing the scope of an existing role needs the "manage permissions" permission.' : 'How far this role reaches across records.'}
                        required
                    >
                        <select
                            id="data_scope"
                            className={inputClass}
                            value={details.data.data_scope}
                            onChange={(event) => details.setData('data_scope', event.target.value)}
                            disabled={!can.update || scopeLocked}
                            required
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
                                className={`${inputClass} py-2`}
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
                    {restricted_permissions.length > 0 && (
                        <p role="status" className="rounded-lg bg-amber-50 p-3 text-sm text-amber-800 ring-1 ring-amber-200 dark:bg-amber-950/30 dark:text-amber-200 dark:ring-amber-900/50">
                            Some permissions are no longer in your current permission pool. Saving this role will remove them.
                        </p>
                    )}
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
                            <button type="submit" className={primaryButton} disabled={matrix.processing || blocked}>
                                {matrix.processing ? 'Saving...' : 'Save permissions'}
                            </button>
                        )}
                    </div>

                    {(matrix.errors.permissions ?? errors.permissions ?? matrix.errors.permission_scopes) && (
                        <p role="alert" className="text-sm text-red-600">
                            {matrix.errors.permissions ?? errors.permissions ?? matrix.errors.permission_scopes}
                        </p>
                    )}

                    <p className="rounded-lg bg-slate-50 p-3 text-xs text-slate-600 ring-1 ring-slate-200">
                        For Projects and Tasks every permission has its own organization scope, shown after the dash. The scope of <strong>view</strong> is a
                        ceiling: an action only ever applies to records the person can also see, so a wider scope on an action is limited to the view scope.
                    </p>

                    <div className="grid gap-4 md:grid-cols-2">
                        {modules.map((module) => {
                            const allSelected = module.permissions.every((permission) => matrix.data.permissions.includes(permission.name));

                            return (
                                <section key={module.module} className="rounded-xl bg-white p-5 shadow-sm ring-1 ring-slate-200">
                                    <div className="flex items-center justify-between">
                                        <h3 className="font-semibold text-slate-900">{module.label}</h3>
                                        {can.managePermissions && (
                                            <button type="button" onClick={() => toggleModule(module)} className="text-xs font-medium text-[#0057C6] hover:text-[#004AAD]">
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
                                                        className="mt-1 rounded border-slate-300 text-[#0057C6] focus:ring-[#0057C6]"
                                                        checked={matrix.data.permissions.includes(permission.name)}
                                                        onChange={() => toggle(permission.name)}
                                                        disabled={!can.managePermissions}
                                                    />
                                                    <span>
                                                        <span className="font-medium text-slate-800">
                                                            {permission.label}
                                                            {module.scoped && matrix.data.permissions.includes(permission.name) ? ` — ${scopeOf(permission.name).phrase}` : ''}
                                                        </span>{' '}
                                                        {permission.critical && <Badge tone="red">manages access</Badge>}{' '}
                                                        {permission.sensitive && <Badge tone="amber">sensitive</Badge>}
                                                        <span className="block text-xs text-slate-500">{permission.description}</span>
                                                        {module.scoped && matrix.data.permissions.includes(permission.name) && (
                                                            <>
                                                                <select
                                                                    aria-label={`Scope of ${permission.label}`}
                                                                    className={`${inputClass} mt-2 max-w-xs`}
                                                                    value={scopeOf(permission.name).value}
                                                                    onChange={(event) => setScope(permission.name, event.target.value)}
                                                                    disabled={!can.managePermissions}
                                                                >
                                                                    {permissionScopes(permission).map((scope) => (
                                                                        <option key={scope.value} value={scope.value}>
                                                                            {scope.phrase.charAt(0).toUpperCase() + scope.phrase.slice(1)}
                                                                        </option>
                                                                    ))}
                                                                </select>
                                                                {(() => {
                                                                    const note = ceilingNote(module, permission);

                                                                    if (scopeExceedsPool(permission)) {
                                                                        return (
                                                                            <span className="mt-1 block text-xs text-red-600">
                                                                                This scope is wider than your current access to this permission.
                                                                            </span>
                                                                        );
                                                                    }

                                                                    return note ? (
                                                                        <span className={`mt-1 block text-xs ${note.tone === 'error' ? 'text-red-600' : 'text-amber-700'}`}>{note.text}</span>
                                                                    ) : null;
                                                                })()}
                                                            </>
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
