import { FormEvent, useState } from 'react';
import { Link, router, useForm, usePage } from '@inertiajs/react';
import { Power } from 'lucide-react';
import AccessShell from '../../../components/access/access-shell';
import ModuleSubnav from '../../../components/common/module-subnav';
import { IconPencil } from '../../../components/ui/icons';
import { Badge, Card, Field, Table, dangerButton, inputClass, linkButton, primaryButton } from '../../../components/access/ui';
import { humanize } from '../../../lib/projects';
import { cn } from '../../../lib/utils';

type TicketTypeRow = {
    id: number;
    name: string;
    code: string;
    kind: string;
    description: string | null;
    is_active: boolean;
    tickets_count: number;
};

type PageProps = {
    types: TicketTypeRow[];
    kinds: string[];
};

type FormData = {
    name: string;
    code: string;
    kind: string;
    description: string;
};

const blank: FormData = { name: '', code: '', kind: 'issue', description: '' };

export default function TicketTypesIndex() {
    const { types, kinds } = usePage<PageProps>().props;
    const [editing, setEditing] = useState<TicketTypeRow | null>(null);
    const form = useForm<FormData>(blank);

    function edit(type: TicketTypeRow) {
        setEditing(type);
        form.clearErrors();
        form.setData({
            name: type.name,
            code: type.code,
            kind: type.kind,
            description: type.description ?? '',
        });
    }

    function reset() {
        setEditing(null);
        form.clearErrors();
        form.setData(blank);
    }

    function submit(event: FormEvent<HTMLFormElement>) {
        event.preventDefault();
        if (editing === null) {
            form.post('/tickets/types', { preserveScroll: true, onSuccess: reset });
        } else {
            form.put(`/tickets/types/${editing.id}`, { preserveScroll: true, onSuccess: reset });
        }
    }

    return (
        <AccessShell
            title="Ticket types"
            description="Operational types classifying issues, risks, blockers and requests."
            breadcrumbs={[{ label: 'Operations', href: '/tickets' }, { label: 'Tickets', href: '/tickets' }, { label: 'Ticket Types' }]}
        >
            <ModuleSubnav module="tickets" />

            <Card title={editing === null ? 'New ticket type' : `Edit: ${editing.name}`} description="Types classify issues, risks, blockers and requests. Deactivate instead of deleting.">
                <form onSubmit={submit} className="grid gap-4 sm:grid-cols-2" noValidate>
                    <Field label="Name" htmlFor="name" error={form.errors.name}>
                        <input id="name" className={inputClass} value={form.data.name} onChange={(e) => form.setData('name', e.target.value)} />
                    </Field>
                    <Field label="Code" htmlFor="code" error={form.errors.code} hint="Letters, digits, dash and underscore.">
                        <input id="code" className={inputClass} value={form.data.code} onChange={(e) => form.setData('code', e.target.value)} />
                    </Field>
                    <Field label="Behavior" htmlFor="kind" error={form.errors.kind}>
                        <select id="kind" className={inputClass} value={form.data.kind} onChange={(e) => form.setData('kind', e.target.value)}>
                            {kinds.map((k) => (
                                <option key={k} value={k}>
                                    {humanize(k)}
                                </option>
                            ))}
                        </select>
                    </Field>
                    <Field label="Description" htmlFor="description" error={form.errors.description}>
                        <input id="description" className={inputClass} value={form.data.description} onChange={(e) => form.setData('description', e.target.value)} />
                    </Field>
                    <div className="flex flex-wrap gap-3 sm:col-span-2">
                        <button type="submit" className={primaryButton} disabled={form.processing}>
                            {form.processing ? 'Saving...' : editing === null ? 'Create type' : 'Save type'}
                        </button>
                        {editing !== null && (
                            <button type="button" className={linkButton} onClick={reset}>
                                Cancel edit
                            </button>
                        )}
                    </div>
                </form>
            </Card>

            <Card title="Types">
                <Table>
                    <thead className="bg-slate-50 text-left text-slate-600">
                        <tr>
                            <th className="px-4 py-3 font-medium">Name</th>
                            <th className="px-4 py-3 font-medium">Behavior</th>
                            <th className="px-4 py-3 font-medium">Status</th>
                            <th className="px-4 py-3 font-medium">Actions</th>
                        </tr>
                    </thead>
                    <tbody className="divide-y divide-slate-100">
                        {types.length === 0 && (
                            <tr>
                                <td colSpan={4} className="px-4 py-6 text-center text-slate-500">
                                    No types yet.
                                </td>
                            </tr>
                        )}
                        {types.map((type) => (
                            <tr key={type.id}>
                                <td className="px-4 py-3">
                                    <div className="font-medium text-slate-900">{type.name}</div>
                                    <div className="font-mono text-xs text-slate-500">{type.code}</div>
                                    {type.description && <p className="mt-1 text-sm text-slate-600">{type.description}</p>}
                                </td>
                                <td className="px-4 py-3 capitalize text-slate-700">{type.kind}</td>
                                <td className="px-4 py-3">
                                    <div className="flex flex-wrap gap-2">
                                        <Badge tone={type.is_active ? 'green' : 'slate'}>{type.is_active ? 'active' : 'inactive'}</Badge>
                                        <span className="text-xs text-slate-500">{type.tickets_count} tickets</span>
                                    </div>
                                </td>
                                <td className="px-4 py-3 text-right">
                                    <div className="flex items-center justify-end gap-2">
                                        <button
                                            type="button"
                                            className="grid size-8 place-items-center rounded-lg text-primary hover:bg-primary/10 transition-colors"
                                            onClick={() => edit(type)}
                                            title="Edit ticket type"
                                            aria-label="Edit ticket type"
                                        >
                                            <IconPencil className="size-4" />
                                        </button>
                                        <button
                                            type="button"
                                            onClick={() =>
                                                router.post(
                                                    `/tickets/types/${type.id}/${type.is_active ? 'deactivate' : 'activate'}`,
                                                    {},
                                                    { preserveScroll: true },
                                                )
                                            }
                                            title={type.is_active ? 'Deactivate ticket type' : 'Activate ticket type'}
                                            aria-label={type.is_active ? 'Deactivate ticket type' : 'Activate ticket type'}
                                            className={cn(
                                                'inline-flex size-8 items-center justify-center rounded-lg border transition-colors',
                                                type.is_active
                                                    ? 'border-emerald-500/30  text-emerald-600  dark:text-emerald-400'
                                                    : 'border-muted bg-muted/50 text-muted-foreground hover:bg-muted hover:text-foreground'
                                            )}
                                        >
                                            <Power className="size-4" />
                                        </button>
                                    </div>
                                </td>
                            </tr>
                        ))}
                    </tbody>
                </Table>
            </Card>
        </AccessShell>
    );
}
