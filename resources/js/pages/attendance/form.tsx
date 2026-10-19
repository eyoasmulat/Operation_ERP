import { FormEvent } from 'react';
import { Link, useForm, usePage } from '@inertiajs/react';
import AccessShell from '../../components/access/access-shell';
import { Badge, Card, Field, inputClass, primaryButton, toIsoUtc } from '../../components/access/ui';

type Snapshot = { status: string; check_in_at: string | null; check_out_at: string | null; note: string | null };

type FormProps = {
    record: { id: number; work_date: string; status: string; check_in_at: string | null; check_out_at: string | null; note: string | null } | null;
    employee: { id: number; name: string; number: string } | null;
    employees: { id: number; label: string }[];
    preselected: number | null;
    today: string;
    statuses: string[];
    adjustments: { id: number; action: string; by: string | null; reason: string; before: Snapshot | null; after: Snapshot; at: string | null }[];
};

type FormData = {
    employee_profile_id: string;
    work_date: string;
    status: string;
    check_in_at: string;
    check_out_at: string;
    note: string;
    reason: string;
};

/** ISO-8601 from the server -> value for <input type="datetime-local"> in the browser's time. */
function toLocalInput(value: string | null): string {
    if (value === null) {
        return '';
    }

    const date = new Date(value);
    const pad = (n: number) => String(n).padStart(2, '0');

    return `${date.getFullYear()}-${pad(date.getMonth() + 1)}-${pad(date.getDate())}T${pad(date.getHours())}:${pad(date.getMinutes())}`;
}

const describe = (snapshot: Snapshot | null) =>
    snapshot === null ? 'nothing' : `${snapshot.status.replace('_', ' ')}, in ${snapshot.check_in_at === null ? '-' : new Date(snapshot.check_in_at).toLocaleString()}, out ${snapshot.check_out_at === null ? '-' : new Date(snapshot.check_out_at).toLocaleString()}`;

export default function AttendanceForm() {
    const { record, employee, employees, preselected, today, statuses, adjustments } = usePage<FormProps>().props;

    const form = useForm<FormData>({
        employee_profile_id: preselected === null ? '' : String(preselected),
        work_date: record?.work_date ?? today,
        status: record?.status ?? 'present',
        check_in_at: toLocalInput(record?.check_in_at ?? null),
        check_out_at: toLocalInput(record?.check_out_at ?? null),
        note: record?.note ?? '',
        reason: '',
    });

    function submit(event: FormEvent<HTMLFormElement>) {
        event.preventDefault();

        // Times go to the server as UTC; the server converts them to its own timezone.
        const payload = (data: FormData) => ({ ...data, check_in_at: toIsoUtc(data.check_in_at), check_out_at: toIsoUtc(data.check_out_at) });

        form.transform(payload);

        if (record === null) {
            form.post('/attendance/records');
        } else {
            form.put(`/attendance/records/${record.id}`);
        }
    }

    return (
        <AccessShell title={record === null || employee === null ? 'Add attendance record' : `Correct attendance: ${employee.name}`}>
            <Link href="/attendance" className="text-sm font-medium text-indigo-600 hover:text-indigo-800">
                Back to attendance
            </Link>

            <form onSubmit={submit} className="space-y-6" noValidate>
                <Card title={record === null ? 'Record' : `${record.work_date}`} description="Every entry and correction is kept in the history below with who made it and why. You cannot change your own record.">
                    <div className="grid gap-4 sm:grid-cols-2">
                        {record === null && (
                            <>
                                <Field label="Employee" htmlFor="employee_profile_id" error={form.errors.employee_profile_id}>
                                    <select id="employee_profile_id" className={inputClass} value={form.data.employee_profile_id} onChange={(event) => form.setData('employee_profile_id', event.target.value)}>
                                        <option value="">Choose an employee</option>
                                        {employees.map((item) => (
                                            <option key={item.id} value={item.id}>
                                                {item.label}
                                            </option>
                                        ))}
                                    </select>
                                </Field>
                                <Field label="Date" htmlFor="work_date" error={form.errors.work_date}>
                                    <input id="work_date" type="date" max={today} className={inputClass} value={form.data.work_date} onChange={(event) => form.setData('work_date', event.target.value)} />
                                </Field>
                            </>
                        )}

                        <Field label="Status" htmlFor="status" error={form.errors.status}>
                            <select id="status" className={inputClass} value={form.data.status} onChange={(event) => form.setData('status', event.target.value)}>
                                {statuses.map((item) => (
                                    <option key={item} value={item}>
                                        {item.replace('_', ' ')}
                                    </option>
                                ))}
                            </select>
                        </Field>
                        <div />

                        <Field label="Check in" htmlFor="check_in_at" error={form.errors.check_in_at}>
                            <input id="check_in_at" type="datetime-local" className={inputClass} value={form.data.check_in_at} onChange={(event) => form.setData('check_in_at', event.target.value)} />
                        </Field>
                        <Field label="Check out" htmlFor="check_out_at" error={form.errors.check_out_at}>
                            <input id="check_out_at" type="datetime-local" className={inputClass} value={form.data.check_out_at} onChange={(event) => form.setData('check_out_at', event.target.value)} />
                        </Field>

                        <div className="sm:col-span-2">
                            <Field label="Note (optional)" htmlFor="note" error={form.errors.note}>
                                <input id="note" className={inputClass} value={form.data.note} onChange={(event) => form.setData('note', event.target.value)} />
                            </Field>
                        </div>
                        <div className="sm:col-span-2">
                            <Field label="Reason for this entry" htmlFor="reason" error={form.errors.reason} hint="Required. It is kept in the history.">
                                <input id="reason" className={inputClass} value={form.data.reason} onChange={(event) => form.setData('reason', event.target.value)} />
                            </Field>
                        </div>
                    </div>
                </Card>

                <button type="submit" className={primaryButton} disabled={form.processing}>
                    {form.processing ? 'Saving...' : record === null ? 'Add record' : 'Save correction'}
                </button>
            </form>

            {adjustments.length > 0 && (
                <Card title="History of this record">
                    <ol className="space-y-3 text-sm">
                        {adjustments.map((item) => (
                            <li key={item.id} className="border-l-2 border-slate-200 pl-3">
                                <p className="text-slate-900">
                                    <Badge tone="indigo">{item.action}</Badge> by {item.by ?? 'someone who has since been removed'}
                                    {item.at !== null && <span className="text-slate-500"> · {new Date(item.at).toLocaleString()}</span>}
                                </p>
                                <p className="text-slate-600">Reason: {item.reason}</p>
                                <p className="text-slate-500">
                                    {item.before !== null && <>Was: {describe(item.before)}. </>}Now: {describe(item.after)}
                                </p>
                            </li>
                        ))}
                    </ol>
                </Card>
            )}
        </AccessShell>
    );
}
