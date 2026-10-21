import { FormEvent, useState } from 'react';
import { Link, router, useForm, usePage } from '@inertiajs/react';
import AccessShell from '../../../components/access/access-shell';
import { Badge, Card, Field, Table, inputClass, linkButton, primaryButton } from '../../../components/access/ui';

type LeaveType = {
    id: number;
    name: string;
    code: string;
    description: string | null;
    annual_days: number | null;
    requires_approval: boolean;
    allows_half_day: boolean;
    day_counting: string;
    requires_document: boolean;
    is_active: boolean;
    requests_count: number;
};

type TypesProps = { types: LeaveType[] };

type FormData = {
    name: string;
    code: string;
    description: string;
    annual_days: string;
    requires_approval: boolean;
    allows_half_day: boolean;
    day_counting: string;
    requires_document: boolean;
};

const blank: FormData = {
    name: '',
    code: '',
    description: '',
    annual_days: '',
    requires_approval: true,
    allows_half_day: true,
    day_counting: 'working_days',
    requires_document: false,
};

export default function LeaveTypesIndex() {
    const { types } = usePage<TypesProps>().props;
    const [editing, setEditing] = useState<LeaveType | null>(null);
    const form = useForm<FormData>(blank);

    function edit(type: LeaveType) {
        setEditing(type);
        form.clearErrors();
        form.setData({
            name: type.name,
            code: type.code,
            description: type.description ?? '',
            annual_days: type.annual_days === null ? '' : String(type.annual_days),
            requires_approval: type.requires_approval,
            allows_half_day: type.allows_half_day,
            day_counting: type.day_counting,
            requires_document: type.requires_document,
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
            form.post('/leave/types', { preserveScroll: true, onSuccess: reset });
        } else {
            form.put(`/leave/types/${editing.id}`, { preserveScroll: true, onSuccess: reset });
        }
    }

    function toggle(type: LeaveType) {
        router.post(`/leave/types/${type.id}/${type.is_active ? 'deactivate' : 'activate'}`, {}, { preserveScroll: true });
    }

    return (
        <AccessShell title="Leave types">
            <div className="flex flex-wrap items-center gap-4">
                <Link href="/leave" className="text-sm font-medium text-indigo-600 hover:text-indigo-800">
                    Back to leave
                </Link>
                <Link href="/leave/holidays" className="text-sm font-medium text-indigo-600 hover:text-indigo-800">
                    Company holidays
                </Link>
            </div>

            <Card title={editing === null ? 'New leave type' : `Edit: ${editing.name}`} description="Leave types are settings, not code. Leave the allowance empty for a type with no balance limit.">
                <form onSubmit={submit} className="grid gap-4 sm:grid-cols-2" noValidate>
                    <Field label="Name" htmlFor="name" error={form.errors.name}>
                        <input id="name" className={inputClass} value={form.data.name} onChange={(event) => form.setData('name', event.target.value)} />
                    </Field>
                    <Field label="Code" htmlFor="code" error={form.errors.code} hint="Letters, digits, dash and underscore.">
                        <input id="code" className={inputClass} value={form.data.code} onChange={(event) => form.setData('code', event.target.value)} />
                    </Field>
                    <Field label="Days per year" htmlFor="annual_days" error={form.errors.annual_days} hint="Whole or half days.">
                        <input id="annual_days" type="number" min={0} max={366} step={0.5} className={inputClass} value={form.data.annual_days} onChange={(event) => form.setData('annual_days', event.target.value)} />
                    </Field>
                    <Field label="Description" htmlFor="description" error={form.errors.description}>
                        <input id="description" className={inputClass} value={form.data.description} onChange={(event) => form.setData('description', event.target.value)} />
                    </Field>
                    <Field label="Day counting" htmlFor="day_counting" error={form.errors.day_counting} hint="Working days skip weekends and company holidays.">
                        <select id="day_counting" className={inputClass} value={form.data.day_counting} onChange={(event) => form.setData('day_counting', event.target.value)}>
                            <option value="working_days">Working days</option>
                            <option value="calendar_days">Calendar days</option>
                        </select>
                    </Field>
                    <label className="flex items-center gap-2 text-sm text-slate-700">
                        <input type="checkbox" className="rounded border-slate-300 text-indigo-600 focus:ring-indigo-500" checked={form.data.requires_approval} onChange={(event) => form.setData('requires_approval', event.target.checked)} />
                        Needs approval
                    </label>
                    <label className="flex items-center gap-2 text-sm text-slate-700">
                        <input type="checkbox" className="rounded border-slate-300 text-indigo-600 focus:ring-indigo-500" checked={form.data.allows_half_day} onChange={(event) => form.setData('allows_half_day', event.target.checked)} />
                        Can be taken as a half day
                    </label>
                    <label className="flex items-center gap-2 text-sm text-slate-700">
                        <input type="checkbox" className="rounded border-slate-300 text-indigo-600 focus:ring-indigo-500" checked={form.data.requires_document} onChange={(event) => form.setData('requires_document', event.target.checked)} />
                        Requires supporting document
                    </label>
                    <div className="flex items-center gap-4 sm:col-span-2">
                        <button type="submit" className={primaryButton} disabled={form.processing}>
                            {form.processing ? 'Saving...' : editing === null ? 'Create type' : 'Save changes'}
                        </button>
                        {editing !== null && (
                            <button type="button" className={linkButton} onClick={reset}>
                                Stop editing
                            </button>
                        )}
                    </div>
                </form>
            </Card>

            <Table>
                <thead className="bg-slate-50 text-left text-slate-600">
                    <tr>
                        <th className="px-4 py-3 font-medium">Name</th>
                        <th className="px-4 py-3 font-medium">Code</th>
                        <th className="px-4 py-3 font-medium">Days per year</th>
                        <th className="px-4 py-3 font-medium">Rules</th>
                        <th className="px-4 py-3 font-medium">Requests</th>
                        <th className="px-4 py-3 font-medium">Status</th>
                        <th className="px-4 py-3" />
                    </tr>
                </thead>
                <tbody className="divide-y divide-slate-100">
                    {types.length === 0 && (
                        <tr>
                            <td colSpan={7} className="px-4 py-6 text-center text-slate-500">
                                No leave types yet. Create the first one above.
                            </td>
                        </tr>
                    )}
                    {types.map((type) => (
                        <tr key={type.id}>
                            <td className="px-4 py-3 text-slate-900">{type.name}</td>
                            <td className="px-4 py-3 font-mono text-xs text-slate-600">{type.code}</td>
                            <td className="px-4 py-3 text-slate-600">{type.annual_days === null ? 'No limit' : type.annual_days}</td>
                            <td className="px-4 py-3 text-slate-600">
                                {type.day_counting === 'calendar_days' ? 'Calendar' : 'Working'} · {type.requires_approval ? 'Approval' : 'Automatic'} ·{' '}
                                {type.allows_half_day ? 'half days ok' : 'full days only'}
                                {type.requires_document ? ' · document required' : ''}
                            </td>
                            <td className="px-4 py-3 text-slate-600">{type.requests_count}</td>
                            <td className="px-4 py-3">
                                <Badge tone={type.is_active ? 'green' : 'slate'}>{type.is_active ? 'active' : 'inactive'}</Badge>
                            </td>
                            <td className="space-x-3 px-4 py-3 text-right">
                                <button type="button" className={linkButton} onClick={() => edit(type)}>
                                    Edit
                                </button>
                                <button type="button" className={linkButton} onClick={() => toggle(type)}>
                                    {type.is_active ? 'Deactivate' : 'Activate'}
                                </button>
                            </td>
                        </tr>
                    ))}
                </tbody>
            </Table>
        </AccessShell>
    );
}
