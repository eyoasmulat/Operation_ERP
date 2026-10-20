import { FormEvent } from 'react';
import { Link, useForm, usePage } from '@inertiajs/react';
import AccessShell from '../../components/access/access-shell';
import { Card, Field, inputClass, primaryButton, toIsoUtc } from '../../components/access/ui';

type Props = {
    record: {
        id: number;
        work_date: string;
        status: string;
        check_in_at: string | null;
        check_out_at: string | null;
        note: string | null;
        has_open_break: boolean;
        has_pending_request: boolean;
    };
    statuses: string[];
};

type FormData = { status: string; check_in_at: string; check_out_at: string; open_break_ended_at: string; note: string; reason: string };

function toLocalInput(value: string | null): string {
    if (value === null) {
        return '';
    }

    const date = new Date(value);
    const pad = (n: number) => String(n).padStart(2, '0');

    return `${date.getFullYear()}-${pad(date.getMonth() + 1)}-${pad(date.getDate())}T${pad(date.getHours())}:${pad(date.getMinutes())}`;
}

export default function RequestCorrection() {
    const { record, statuses } = usePage<Props>().props;

    const form = useForm<FormData>({
        status: record.status,
        check_in_at: toLocalInput(record.check_in_at),
        check_out_at: toLocalInput(record.check_out_at),
        open_break_ended_at: '',
        note: record.note ?? '',
        reason: '',
    });

    function submit(event: FormEvent<HTMLFormElement>) {
        event.preventDefault();
        form.transform((data) => ({
            ...data,
            check_in_at: toIsoUtc(data.check_in_at),
            check_out_at: toIsoUtc(data.check_out_at),
            open_break_ended_at: toIsoUtc(data.open_break_ended_at),
        }));
        form.post(`/attendance/records/${record.id}/corrections`);
    }

    return (
        <AccessShell title={`Request a correction: ${record.work_date}`}>
            <Link href="/attendance" className="text-sm font-medium text-indigo-600 hover:text-indigo-800">
                Back to attendance
            </Link>

            {record.has_pending_request && <p className="rounded-xl bg-amber-50 px-3 py-2 text-sm text-amber-800 ring-1 ring-amber-200">A request for this record is already waiting for review.</p>}

            <form onSubmit={submit} className="space-y-6" noValidate>
                <Card title="What it should say" description="Your record is not changed until someone else approves this request. The original stays in the record's history either way.">
                    <div className="grid gap-4 sm:grid-cols-2">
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
                        {record.has_open_break && (
                            <div className="sm:col-span-2">
                                <Field label="Your break ended at" htmlFor="open_break_ended_at" error={form.errors.open_break_ended_at} hint="You have a break with no end time. Say when it ended, or leave empty.">
                                    <input id="open_break_ended_at" type="datetime-local" className={inputClass} value={form.data.open_break_ended_at} onChange={(event) => form.setData('open_break_ended_at', event.target.value)} />
                                </Field>
                            </div>
                        )}
                        <div className="sm:col-span-2">
                            <Field label="Note (optional)" htmlFor="note" error={form.errors.note}>
                                <input id="note" className={inputClass} value={form.data.note} onChange={(event) => form.setData('note', event.target.value)} />
                            </Field>
                        </div>
                        <div className="sm:col-span-2">
                            <Field label="Why does it need correcting?" htmlFor="reason" error={form.errors.reason} hint="Required. The reviewer sees this.">
                                <input id="reason" className={inputClass} value={form.data.reason} onChange={(event) => form.setData('reason', event.target.value)} />
                            </Field>
                        </div>
                    </div>
                </Card>

                <button type="submit" className={primaryButton} disabled={form.processing || record.has_pending_request}>
                    {form.processing ? 'Sending...' : 'Send for review'}
                </button>
            </form>
        </AccessShell>
    );
}
