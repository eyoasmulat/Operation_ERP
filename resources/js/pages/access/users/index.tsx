import { FormEvent, useState } from 'react';
import { Link, router, usePage } from '@inertiajs/react';
import AccessShell from '../../../components/access/access-shell';
import { Badge, Table, inputClass, linkButton, primaryButton, statusTone } from '../../../components/access/ui';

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
    };
};

export default function UsersIndex() {
    const { users, search } = usePage<UsersPageProps>().props;
    const [term, setTerm] = useState(search);

    function submit(event: FormEvent<HTMLFormElement>) {
        event.preventDefault();
        router.get('/access/users', { search: term }, { preserveState: true });
    }

    return (
        <AccessShell title="User access">
            <p className="max-w-3xl text-sm text-slate-600">
                Choose a person to assign their roles and to add direct, temporary or denied permissions. Creating login accounts is done
                separately under Accounts.
            </p>

            <form onSubmit={submit} className="flex max-w-md gap-2" role="search">
                <input
                    aria-label="Search people"
                    className={inputClass}
                    value={term}
                    onChange={(event) => setTerm(event.target.value)}
                    placeholder="Search by name or email"
                />
                <button type="submit" className={primaryButton}>
                    Search
                </button>
            </form>

            <Table>
                <thead className="bg-slate-50 text-left text-slate-600">
                    <tr>
                        <th className="px-4 py-3 font-medium">Name</th>
                        <th className="px-4 py-3 font-medium">Email</th>
                        <th className="px-4 py-3 font-medium">Status</th>
                        <th className="px-4 py-3 font-medium">Roles</th>
                        <th className="px-4 py-3" />
                    </tr>
                </thead>
                <tbody className="divide-y divide-slate-100">
                    {users.data.length === 0 && (
                        <tr>
                            <td colSpan={5} className="px-4 py-6 text-center text-slate-500">
                                No one matches.
                            </td>
                        </tr>
                    )}
                    {users.data.map((user) => (
                        <tr key={user.id}>
                            <td className="px-4 py-3 text-slate-900">{user.name}</td>
                            <td className="px-4 py-3 text-slate-600">{user.email}</td>
                            <td className="px-4 py-3">
                                <Badge tone={statusTone(user.status)}>{user.status}</Badge>
                            </td>
                            <td className="space-x-1 px-4 py-3">
                                {user.roles.length === 0 && <span className="text-slate-400">none</span>}
                                {user.roles.map((role) => (
                                    <Badge key={role.id} tone={role.is_active ? 'indigo' : 'slate'}>
                                        {role.name}
                                        {role.is_active ? '' : ' (inactive)'}
                                    </Badge>
                                ))}
                            </td>
                            <td className="px-4 py-3 text-right">
                                <Link href={`/access/users/${user.id}`} className={linkButton}>
                                    Manage access
                                </Link>
                            </td>
                        </tr>
                    ))}
                </tbody>
            </Table>

            <nav className="flex flex-wrap gap-2" aria-label="Pagination">
                {users.links.map((link, index) =>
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
        </AccessShell>
    );
}
