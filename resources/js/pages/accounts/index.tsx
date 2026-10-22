import { FormEvent } from 'react';
import { useForm, usePage } from '@inertiajs/react';
import AccessShell from '../../components/access/access-shell';
import { inputClass, primaryButton } from '../../components/access/ui';
import YajraTable, { type YajraColumn } from '../../components/common/yajra-table';

type AccountsPageProps = {
    can: {
        create: boolean;
        deactivate: boolean;
    };
    flash?: {
        status?: string | null;
    };
};

const accountColumns: YajraColumn[] = [
    { data: 'name', title: 'Name' },
    { data: 'email', title: 'Email' },
    { data: 'status', title: 'Status', orderable: false, searchable: false },
    { data: 'actions', title: 'Actions', orderable: false, searchable: false, className: 'text-right' },
];

export default function AccountsIndex() {
    const { can, errors } = usePage<AccountsPageProps & { errors: Record<string, string> }>().props;
    const form = useForm({ name: '', email: '' });

    function submit(event: FormEvent<HTMLFormElement>) {
        event.preventDefault();

        form.post('/accounts', {
            preserveScroll: true,
            onSuccess: () => form.reset(),
        });
    }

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

            <YajraTable
                ajaxUrl="/accounts/data"
                columns={accountColumns}
                emptyMessage="No accounts yet."
                searchPlaceholder="Search accounts..."
            />
        </AccessShell>
    );
}
