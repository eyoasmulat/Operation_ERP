import { FormEvent } from 'react';
import { Head, Link, router, useForm, usePage } from '@inertiajs/react';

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
    const { accounts, can, flash, errors } = usePage<AccountsPageProps & { errors: Record<string, string> }>().props;
    const form = useForm({ name: '', email: '' });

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

    return (
        <>
            <Head title="Accounts" />
            <main className="min-h-screen bg-slate-50">
                <header className="border-b border-slate-200 bg-white">
                    <div className="mx-auto flex max-w-6xl items-center justify-between px-6 py-4">
                        <h1 className="text-lg font-semibold text-slate-900">Login accounts</h1>
                        <Link href="/dashboard" className="text-sm font-medium text-indigo-600 hover:text-indigo-800">
                            Back to dashboard
                        </Link>
                    </div>
                </header>

                <section className="mx-auto max-w-6xl space-y-6 px-6 py-8">
                    {flash?.status && (
                        <p role="status" className="rounded-lg bg-indigo-50 px-3 py-2 text-sm text-indigo-800 ring-1 ring-indigo-200">
                            {flash.status}
                        </p>
                    )}
                    {errors.account && (
                        <p role="alert" className="rounded-lg bg-red-50 px-3 py-2 text-sm text-red-700 ring-1 ring-red-200">
                            {errors.account}
                        </p>
                    )}

                    {can.create && (
                        <form onSubmit={submit} className="rounded-xl bg-white p-6 shadow-sm ring-1 ring-slate-200" noValidate>
                            <h2 className="text-base font-semibold text-slate-900">Invite a person</h2>
                            <p className="mt-1 text-sm text-slate-600">
                                They receive a link to choose their own password. Access is configured separately.
                            </p>
                            <div className="mt-4 grid gap-4 sm:grid-cols-2">
                                <div>
                                    <label htmlFor="name" className="mb-1 block text-sm font-medium text-slate-700">
                                        Full name
                                    </label>
                                    <input
                                        id="name"
                                        value={form.data.name}
                                        onChange={(event) => form.setData('name', event.target.value)}
                                        className="w-full rounded-lg border border-slate-300 px-3 py-2 text-slate-900"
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
                                        className="w-full rounded-lg border border-slate-300 px-3 py-2 text-slate-900"
                                    />
                                    {form.errors.email && <p className="mt-1 text-sm text-red-600">{form.errors.email}</p>}
                                </div>
                            </div>
                            <button
                                type="submit"
                                disabled={form.processing}
                                className="mt-4 rounded-lg bg-indigo-600 px-4 py-2 text-sm font-medium text-white hover:bg-indigo-700 disabled:opacity-60"
                            >
                                {form.processing ? 'Sending...' : 'Send invitation'}
                            </button>
                        </form>
                    )}

                    <div className="overflow-x-auto rounded-xl bg-white shadow-sm ring-1 ring-slate-200">
                        <table className="min-w-full divide-y divide-slate-200 text-sm">
                            <thead className="bg-slate-50 text-left text-slate-600">
                                <tr>
                                    <th className="px-4 py-3 font-medium">Name</th>
                                    <th className="px-4 py-3 font-medium">Email</th>
                                    <th className="px-4 py-3 font-medium">Status</th>
                                    <th className="px-4 py-3 font-medium" />
                                </tr>
                            </thead>
                            <tbody className="divide-y divide-slate-100">
                                {accounts.data.map((account) => (
                                    <tr key={account.id}>
                                        <td className="px-4 py-3 text-slate-900">{account.name}</td>
                                        <td className="px-4 py-3 text-slate-600">{account.email}</td>
                                        <td className="px-4 py-3">
                                            <span className={`rounded-full px-2 py-0.5 text-xs font-medium ring-1 ${statusStyles[account.status]}`}>
                                                {account.status}
                                            </span>
                                        </td>
                                        <td className="space-x-3 px-4 py-3 text-right">
                                            {can.create && account.status === 'pending' && (
                                                <button type="button" onClick={() => act(account, 'resend-invitation')} className="text-indigo-600 hover:text-indigo-800">
                                                    Resend invitation
                                                </button>
                                            )}
                                            {can.deactivate && account.status !== 'deactivated' && (
                                                <button type="button" onClick={() => act(account, 'deactivate')} className="text-red-600 hover:text-red-800">
                                                    Deactivate
                                                </button>
                                            )}
                                            {can.deactivate && account.status === 'deactivated' && (
                                                <button type="button" onClick={() => act(account, 'reactivate')} className="text-indigo-600 hover:text-indigo-800">
                                                    Reactivate
                                                </button>
                                            )}
                                        </td>
                                    </tr>
                                ))}
                            </tbody>
                        </table>
                    </div>

                    <nav className="flex flex-wrap gap-2" aria-label="Pagination">
                        {accounts.links.map((link, index) =>
                            link.url ? (
                                <Link
                                    key={index}
                                    href={link.url}
                                    className={`rounded px-3 py-1 text-sm ${link.active ? 'bg-indigo-600 text-white' : 'bg-white text-slate-700 ring-1 ring-slate-200'}`}
                                    dangerouslySetInnerHTML={{ __html: link.label }}
                                />
                            ) : null,
                        )}
                    </nav>
                </section>
            </main>
        </>
    );
}
