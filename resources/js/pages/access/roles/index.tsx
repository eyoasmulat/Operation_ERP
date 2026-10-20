import { type ColumnDef } from '@tanstack/react-table';
import { Link, router, usePage } from '@inertiajs/react';
import { useMemo, useState } from 'react';
import AccessShell from '../../../components/access/access-shell';
import { Badge, dangerButton, inputClass, linkButton } from '../../../components/access/ui';
import DataTable from '../../../components/common/data-table';
import IconButton from '../../../components/ui/icon-button';
import { IconBan, IconCheckCircle, IconCopy, IconPencil, IconPlus } from '../../../components/ui/icons';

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

    const columns = useMemo<ColumnDef<RoleRow>[]>(
        () => [
            {
                id: 'name',
                accessorKey: 'name',
                header: 'Role',
                cell: ({ row }) => (
                    <div>
                        <div className="font-medium text-slate-900">{row.original.name}</div>
                        {row.original.description && <div className="text-xs text-slate-500">{row.original.description}</div>}
                        {duplicating === row.original.id && (
                            <div className="mt-2 flex flex-wrap items-center gap-2">
                                <input
                                    aria-label={`Name for the copy of ${row.original.name}`}
                                    className={`${inputClass} max-w-xs`}
                                    value={copyName}
                                    onChange={(event) => setCopyName(event.target.value)}
                                    placeholder="Name for the copy"
                                />
                                <button type="button" className={linkButton} onClick={() => duplicate(row.original)}>
                                    Save
                                </button>
                                <button type="button" className={dangerButton} onClick={() => setDuplicating(null)}>
                                    Cancel
                                </button>
                            </div>
                        )}
                        {duplicating === row.original.id && errors.name && <p className="mt-1 text-sm text-red-600">{errors.name}</p>}
                    </div>
                ),
            },
            {
                id: 'data_scope_label',
                accessorKey: 'data_scope_label',
                header: 'Reach',
            },
            {
                id: 'permissions_count',
                accessorKey: 'permissions_count',
                header: 'Permissions',
            },
            {
                id: 'users_count',
                accessorKey: 'users_count',
                header: 'People',
            },
            {
                id: 'status',
                accessorFn: (row) => (row.is_active ? 'active' : 'inactive'),
                header: 'Status',
                cell: ({ row }) => <Badge tone={row.original.is_active ? 'green' : 'slate'}>{row.original.is_active ? 'active' : 'inactive'}</Badge>,
            },
            {
                id: 'actions',
                header: 'Actions',
                enableSorting: false,
                cell: ({ row }) => (
                    <div className="inline-flex items-center justify-end gap-1">
                        <IconButton href={`/access/roles/${row.original.id}/edit`} label="Edit role" icon={<IconPencil />} />
                        {can.create && (
                            <IconButton
                                label="Duplicate role"
                                icon={<IconCopy />}
                                onClick={() => {
                                    setDuplicating(row.original.id);
                                    setCopyName(`${row.original.name} copy`);
                                }}
                            />
                        )}
                        {can.update && row.original.is_active && (
                            <IconButton
                                label="Deactivate role"
                                tone="danger"
                                icon={<IconBan />}
                                onClick={() => router.post(`/access/roles/${row.original.id}/deactivate`, {}, { preserveScroll: true })}
                            />
                        )}
                        {can.update && !row.original.is_active && (
                            <IconButton
                                label="Activate role"
                                tone="success"
                                icon={<IconCheckCircle />}
                                onClick={() => router.post(`/access/roles/${row.original.id}/activate`, {}, { preserveScroll: true })}
                            />
                        )}
                    </div>
                ),
            },
        ],
        [can.create, can.update, copyName, duplicating, errors.name],
    );

    return (
        <AccessShell
            title="Roles & Permissions"
            description="Roles are configuration, not code. Create the roles your company needs, choose what each one can do, and assign them to people."
        >
            <DataTable
                data={roles}
                columns={columns}
                getRowId={(row) => String(row.id)}
                pageSize={10}
                emptyMessage="No roles yet."
                searchPlaceholder="Search roles…"
                csvFilename="roles.csv"
                csvColumns={[
                    { header: 'Role', value: (row) => row.name },
                    { header: 'Description', value: (row) => row.description },
                    { header: 'Reach', value: (row) => row.data_scope_label },
                    { header: 'Permissions', value: (row) => row.permissions_count },
                    { header: 'People', value: (row) => row.users_count },
                    { header: 'Status', value: (row) => (row.is_active ? 'active' : 'inactive') },
                ]}
                primaryAction={
                    can.create ? (
                        <Link
                            href="/access/roles/create"
                            className="inline-flex items-center gap-2 rounded-xl bg-brand-teal px-4 py-2.5 text-sm font-semibold text-white hover:bg-brand-teal-hover"
                        >
                            <IconPlus className="size-4" />
                            New role
                        </Link>
                    ) : undefined
                }
            />
        </AccessShell>
    );
}
