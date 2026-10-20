import { FormEvent } from 'react';
import { Link, router, useForm, usePage } from '@inertiajs/react';
import AccessShell from '../../../components/access/access-shell';
import { Card, Field, Table, inputClass, linkButton, primaryButton } from '../../../components/access/ui';

type Holiday = { id: number; date: string; name: string };

type HolidaysProps = { holidays: Holiday[] };

type FormData = { date: string; name: string };

export default function LeaveHolidaysIndex() {
    const { holidays } = usePage<HolidaysProps>().props;
    const form = useForm<FormData>({ date: '', name: '' });

    function submit(event: FormEvent<HTMLFormElement>) {
        event.preventDefault();
        form.post('/leave/holidays', {
            preserveScroll: true,
            onSuccess: () => form.setData({ date: '', name: '' }),
        });
    }

    function remove(holiday: Holiday) {
        if (!confirm(`Remove holiday "${holiday.name}" on ${holiday.date}?`)) {
            return;
        }

        router.delete(`/leave/holidays/${holiday.id}`, { preserveScroll: true });
    }

    return (
        <AccessShell title="Company holidays">
            <div className="flex flex-wrap items-center gap-4">
                <Link href="/leave" className="text-sm font-medium text-indigo-600 hover:text-indigo-800">
                    Back to leave
                </Link>
                <Link href="/leave/types" className="text-sm font-medium text-indigo-600 hover:text-indigo-800">
                    Leave types
                </Link>
            </div>

            <Card title="Add a holiday" description="Working-day leave skips these dates, in addition to weekends.">
                <form onSubmit={submit} className="grid gap-4 sm:grid-cols-2" noValidate>
                    <Field label="Date" htmlFor="date" error={form.errors.date}>
                        <input id="date" type="date" className={inputClass} value={form.data.date} onChange={(event) => form.setData('date', event.target.value)} />
                    </Field>
                    <Field label="Name" htmlFor="name" error={form.errors.name}>
                        <input id="name" className={inputClass} value={form.data.name} onChange={(event) => form.setData('name', event.target.value)} />
                    </Field>
                    <div className="sm:col-span-2">
                        <button type="submit" className={primaryButton} disabled={form.processing}>
                            {form.processing ? 'Saving...' : 'Add holiday'}
                        </button>
                    </div>
                </form>
            </Card>

            <Table>
                <thead className="bg-slate-50 text-left text-slate-600">
                    <tr>
                        <th className="px-4 py-3 font-medium">Date</th>
                        <th className="px-4 py-3 font-medium">Name</th>
                        <th className="px-4 py-3" />
                    </tr>
                </thead>
                <tbody className="divide-y divide-slate-100">
                    {holidays.length === 0 && (
                        <tr>
                            <td colSpan={3} className="px-4 py-6 text-center text-slate-500">
                                No holidays configured yet.
                            </td>
                        </tr>
                    )}
                    {holidays.map((holiday) => (
                        <tr key={holiday.id}>
                            <td className="px-4 py-3 text-slate-900">{holiday.date}</td>
                            <td className="px-4 py-3 text-slate-600">{holiday.name}</td>
                            <td className="px-4 py-3 text-right">
                                <button type="button" className={linkButton} onClick={() => remove(holiday)}>
                                    Remove
                                </button>
                            </td>
                        </tr>
                    ))}
                </tbody>
            </Table>
        </AccessShell>
    );
}
