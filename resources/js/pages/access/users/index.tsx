import { type ColumnDef } from '@tanstack/react-table';
import { router, usePage } from '@inertiajs/react';
import { useMemo, useState } from 'react';
import AccessShell from '../../../components/access/access-shell';
import { Badge, statusTone } from '../../../components/access/ui';
import DataTable from '../../../components/common/data-table';
import IconButton from '../../../components/ui/icon-button';
import { IconPencil } from '../../../components/ui/icons';

type UserRow = {
    id: number;
    name: string;
    email: string;
    status: string;
    roles: { id: number; name: string; is_active: boolean }[];
};

type UsersPageProps = {
    search: string;
    users: {
        data: UserRow[];
        links: { url: string | null; label: string; active: boolean }[];
        from?: number | null;
        to?: number | null;
        total?: number;
    };
};

export default function UsersIndex() {
    const { users, search: initialSearch } = usePage<UsersPageProps>().props;
    const [search, setSearch] = useState(initialSearch);

    function applySearch() {
        router.get('/access/users', { search }, { preserveState: true, replace: true });
    }

    const columns = useMemo<ColumnDef<UserRow>[]>(
        () => [
            {
                id: 'name',
                accessorKey: 'name',
                header: 'Name',
                cell: ({ row }) => <span className="font-medium text-slate-900">{row.original.name}</span>,
            },
            {
                id: 'email',
                accessorKey: 'email',
                header: 'Email',
            },
            {
                id: 'status',
                accessorKey: 'status',
                header: 'Status',
                cell: ({ row }) => <Badge tone={statusTone(row.original.status)}>{row.original.status}</Badge>,
            },
            {
                id: 'roles',
                accessorFn: (row) => row.roles.map((role) => role.name).join(', '),
                header: 'Roles',
                cell: ({ row }) => (
                    <div className="flex flex-wrap gap-1">
                        {row.original.roles.length === 0 && <span className="text-slate-400">none</span>}
                        {row.original.roles.map((role) => (
                            <Badge key={role.id} tone={role.is_active ? 'indigo' : 'slate'}>
                                {role.name}
                                {role.is_active ? '' : ' (inactive)'}
                            </Badge>
                        ))}
                    </div>
                ),
            },
            {
                id: 'actions',
                header: 'Actions',
                enableSorting: false,
                cell: ({ row }) => (
                    <div className="inline-flex items-center justify-end gap-1">
                        <IconButton href={`/access/users/${row.original.id}`} label="Manage access" icon={<IconPencil />} />
                    </div>
                ),
            },
        ],
        [],
    );

    return (
        <AccessShell
            title="User access"
            description="Choose a person to assign their roles and to add direct, temporary or denied permissions. Creating login accounts is done separately under User Accounts."
        >
            <DataTable
                data={users.data}
                columns={columns}
                getRowId={(row) => String(row.id)}
                emptyMessage="No one matches."
                searchPlaceholder="Search by name or email"
                searchValue={search}
                onSearchChange={setSearch}
                onSearchSubmit={applySearch}
                serverPagination={{
                    links: users.links,
                    from: users.from,
                    to: users.to,
                    total: users.total,
                }}
                csvFilename="user-access.csv"
                csvColumns={[
                    { header: 'Name', value: (row) => row.name },
                    { header: 'Email', value: (row) => row.email },
                    { header: 'Status', value: (row) => row.status },
                    { header: 'Roles', value: (row) => row.roles.map((role) => role.name).join('; ') },
                ]}
            />
        </AccessShell>
    );
}
