import { FormEvent, useState } from 'react';
import { Link, router, useForm, usePage } from '@inertiajs/react';
import AccessShell from '../../../components/access/access-shell';
import { Badge, Card, Field, Table, dangerButton, inputClass, linkButton, primaryButton } from '../../../components/access/ui';

type TypeRow = {
    id: number;
    key: string;
    label: string;
    is_active: boolean;
    units_count: number;
};

type TypesPageProps = {
    types: TypeRow[];
    can: { update: boolean };
};

export default function UnitTypesIndex() {
    const { types, can } = usePage<TypesPageProps>().props;
    const [editing, setEditing] = useState<number | null>(null);

    const create = useForm({ label: '' });
    const rename = useForm({ label: '' });

    function add(event: FormEvent<HTMLFormElement>) {
        event.preventDefault();
        create.post('/organization/types', { preserveScroll: true, onSuccess: () => create.reset() });
    }

    function saveName(event: FormEvent<HTMLFormElement>, id: number) {
        event.preventDefault();
        rename.put(`/organization/types/${id}`, { preserveScroll: true, onSuccess: () => setEditing(null) });
    }

    return (
        <AccessShell title="Unit types" description="The kinds of organizational unit your company uses, such as departments, branches, teams or projects.">
            <Link href="/organization/units" className="text-sm font-medium text-indigo-600 hover:text-indigo-800">
                Back to organization
            </Link>

            <Table>
                <thead className="bg-slate-50 text-left text-slate-600">
                    <tr>
                        <th className="px-4 py-3 font-medium">Name</th>
                        <th className="px-4 py-3 font-medium">Key</th>
                        <th className="px-4 py-3 font-medium">Units</th>
                        <th className="px-4 py-3 font-medium">Status</th>
                        <th className="px-4 py-3" />
                    </tr>
                </thead>
                <tbody className="divide-y divide-slate-100">
                    {types.map((type) => (
                        <tr key={type.id} className="align-top">
                            <td className="px-4 py-3 text-slate-900">
                                {editing === type.id ? (
                                    <form onSubmit={(event) => saveName(event, type.id)} className="flex items-center gap-2" noValidate>
                                        <input
                                            aria-label="Type name"
                                            className={inputClass}
                                            value={rename.data.label}
                                            onChange={(event) => rename.setData('label', event.target.value)}
                                        />
                                        <button type="submit" className={primaryButton} disabled={rename.processing}>
                                            Save
                                        </button>
                                        <button type="button" className={linkButton} onClick={() => setEditing(null)}>
                                            Cancel
                                        </button>
                                    </form>
                                ) : (
                                    type.label
                                )}
                                {editing === type.id && rename.errors.label && (
                                    <p role="alert" className="mt-1 text-sm text-red-600">
                                        {rename.errors.label}
                                    </p>
                                )}
                            </td>
                            <td className="px-4 py-3 font-mono text-xs text-slate-600">{type.key}</td>
                            <td className="px-4 py-3 text-slate-600">{type.units_count}</td>
                            <td className="px-4 py-3">
                                <Badge tone={type.is_active ? 'green' : 'slate'}>{type.is_active ? 'active' : 'inactive'}</Badge>
                            </td>
                            <td className="px-4 py-3 text-right">
                                {can.update && editing !== type.id && (
                                    <div className="inline-flex items-center gap-4">
                                        <button
                                            type="button"
                                            className={linkButton}
                                            onClick={() => {
                                                rename.setData('label', type.label);
                                                rename.clearErrors();
                                                setEditing(type.id);
                                            }}
                                        >
                                            Rename
                                        </button>
                                        {type.is_active ? (
                                            <button type="button" className={dangerButton} onClick={() => router.post(`/organization/types/${type.id}/deactivate`, {}, { preserveScroll: true })}>
                                                Switch off
                                            </button>
                                        ) : (
                                            <button type="button" className={linkButton} onClick={() => router.post(`/organization/types/${type.id}/activate`, {}, { preserveScroll: true })}>
                                                Switch on
                                            </button>
                                        )}
                                    </div>
                                )}
                            </td>
                        </tr>
                    ))}
                </tbody>
            </Table>

            {can.update && (
                <Card title="Add a type" description="The key is made from the name and never changes, so renaming later is safe. A type that is switched off stays on the units that already use it.">
                    <form onSubmit={add} className="grid gap-4 sm:grid-cols-2" noValidate>
                        <Field label="Name" htmlFor="type_label" error={create.errors.label ?? (create.errors as Record<string, string>).key}>
                            <input id="type_label" className={inputClass} value={create.data.label} onChange={(event) => create.setData('label', event.target.value)} />
                        </Field>
                        <div className="self-end">
                            <button type="submit" className={primaryButton} disabled={create.processing}>
                                {create.processing ? 'Saving...' : 'Add type'}
                            </button>
                        </div>
                    </form>
                </Card>
            )}
        </AccessShell>
    );
}
