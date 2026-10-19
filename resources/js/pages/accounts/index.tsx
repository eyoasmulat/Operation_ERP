import { type ColumnDef } from '@tanstack/react-table';
import { FormEvent, useMemo, useState } from 'react';
import { router, useForm, usePage } from '@inertiajs/react';
import AccessShell from '../../components/access/access-shell';
import { inputClass, primaryButton } from '../../components/access/ui';
import DataTable from '../../components/common/data-table';
import IconButton from '../../components/ui/icon-button';
import { IconBan, IconCheckCircle, IconCopy } from '../../components/ui/icons';

type Account = {
    id: number;
    name: string;
    email: string;
    status: 'active' | 'pending' | 'deactivated';
};

type AccountsPageProps = {
    accounts: {
        data: Account[];
        links: { url: string | null; label: string; active: boolean }[];
        from?: number | null;
        to?: number | null;
        total?: number;
    };
    can: {
        create: boolean;
        deactivate: boolean;
    };
    flash?: {
        status?: string | null;
    };
};

const statusStyles: Record<Account['status'], string> = {
    active: 'bg-emerald-50 text-emerald-700 ring-emerald-200',
    pending: 'bg-amber-50 text-amber-700 ring-amber-200',
    deactivated: 'bg-slate-100 text-slate-600 ring-slate-200',
};

export default function AccountsIndex() {
    const { accounts, can, errors } = usePage<AccountsPageProps & { errors: Record<string, string> }>().props;
    const form = useForm({ name: '', email: '' });
    const [search, setSearch] = useState('');

    function submit(event: FormEvent<HTMLFormElement>) {
        event.preventDefault();

        form.post('/accounts', {
            preserveScroll: true,
            onSuccess: () => form.reset(),
        });
    }

    function act(account: Account, action: 'deactivate' | 'reactivate' | 'resend-invitation') {
        router.post(`/accounts/${account.id}/${action}`, {}, { preserveScroll: true });
    }

    const visibleAccounts = useMemo(() => {
        const q = search.trim().toLowerCase();
        if (q === '') {
            return accounts.data;
        }

        return accounts.data.filter((account) => account.name.toLowerCase().includes(q) || account.email.toLowerCase().includes(q));
    }, [accounts.data, search]);

    const columns = useMemo<ColumnDef<Account>[]>(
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
                cell: ({ row }) => (
                    <span className={`rounded-full px-2 py-0.5 text-xs font-medium ring-1 ${statusStyles[row.original.status]}`}>
                        {row.original.status}
                    </span>
                ),
            },
            {
                id: 'actions',
                header: 'Actions',
                enableSorting: false,
                cell: ({ row }) => (
                    <div className="inline-flex items-center justify-end gap-1">
                        {can.create && row.original.status === 'pending' && (
                            <IconButton label="Resend invitation" icon={<IconCopy />} onClick={() => act(row.original, 'resend-invitation')} />
                        )}
                        {can.deactivate && row.original.status !== 'deactivated' && (
                            <IconButton label="Deactivate account" tone="danger" icon={<IconBan />} onClick={() => act(row.original, 'deactivate')} />
                        )}
                        {can.deactivate && row.original.status === 'deactivated' && (
                            <IconButton
                                label="Reactivate account"
                                tone="success"
                                icon={<IconCheckCircle />}
                                onClick={() => act(row.original, 'reactivate')}
                            />
                        )}
                    </div>
                ),
            },
        ],
        [can.create, can.deactivate],
    );

    return (
        <AccessShell title="User Accounts" description="Invite people and manage login account status. Access roles are configured separately.">
            {errors.account && (
                <p role="alert" className="rounded-xl bg-red-50 px-3 py-2 text-sm text-red-700 ring-1 ring-red-200">
                    {errors.account}
                </p>
            )}

            {can.create && (
                <form onSubmit={submit} className="rounded-2xl border border-slate-200/80 bg-white p-6 shadow-sm" noValidate>
                    <h2 className="text-base font-semibold text-slate-900">Invite a person</h2>
                    <p className="mt-1 text-sm text-slate-600">They receive a link to choose their own password. Access is configured separately.</p>
                    <div className="mt-4 grid gap-4 sm:grid-cols-2">
                        <div>
                            <label htmlFor="name" className="mb-1 block text-sm font-medium text-slate-700">
                                Full name
                            </label>
                            <input
                                id="name"
                                value={form.data.name}
                                onChange={(event) => form.setData('name', event.target.value)}
                                className={inputClass}
                            />
                            {form.errors.name && <p className="mt-1 text-sm text-red-600">{form.errors.name}</p>}
                        </div>
                        <div>
                            <label htmlFor="email" className="mb-1 block text-sm font-medium text-slate-700">
                                Email
                            </label>
                            <input
                                id="email"
                                type="email"
                                value={form.data.email}
                                onChange={(event) => form.setData('email', event.target.value)}
                                className={inputClass}
                            />
                            {form.errors.email && <p className="mt-1 text-sm text-red-600">{form.errors.email}</p>}
                        </div>
                    </div>
                    <button type="submit" disabled={form.processing} className={`mt-4 ${primaryButton}`}>
                        {form.processing ? 'Sending...' : 'Send invitation'}
                    </button>
                </form>
            )}

            <DataTable
                data={visibleAccounts}
                columns={columns}
                getRowId={(row) => String(row.id)}
                emptyMessage="No accounts yet."
                searchPlaceholder="Search this page…"
                searchValue={search}
                onSearchChange={setSearch}
                serverPagination={{
                    links: accounts.links,
                    from: accounts.from,
                    to: accounts.to,
                    total: accounts.total,
                }}
                csvFilename="user-accounts.csv"
                csvColumns={[
                    { header: 'Name', value: (row) => row.name },
                    { header: 'Email', value: (row) => row.email },
                    { header: 'Status', value: (row) => row.status },
                ]}
            />
        </AccessShell>
    );
}
