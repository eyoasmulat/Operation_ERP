import { FormEvent } from 'react';
import { Link, useForm, usePage } from '@inertiajs/react';
import AccessShell from '../../components/access/access-shell';
import { Card, Field, inputClass, primaryButton } from '../../components/access/ui';

type LeaveType = {
    id: number;
    name: string;
    annual_days: number | null;
    requires_approval: boolean;
    allows_half_day: boolean;
    day_counting: string;
    requires_document: boolean;
};
type Balance = { leave_type_id: number; remaining: number | null };

type CreateProps = {
    employee: { id: number; name: string } | null;
    types: LeaveType[];
    balances: Balance[];
    year: number;
    today: string;
    earliest_start: string;
    attachment_max_kb: number;
};

type FormData = {
    leave_type_id: string;
    start_date: string;
    end_date: string;
    is_half_day: boolean;
    reason: string;
    attachment: File | null;
};

export default function LeaveCreate() {
    const { employee, types, balances, year, earliest_start, attachment_max_kb } = usePage<CreateProps>().props;
    const form = useForm<FormData>({ leave_type_id: '', start_date: '', end_date: '', is_half_day: false, reason: '', attachment: null });

    const selected = types.find((type) => String(type.id) === form.data.leave_type_id);
    const balance = balances.find((item) => String(item.leave_type_id) === form.data.leave_type_id);
    const countingLabel = selected?.day_counting === 'calendar_days' ? 'calendar days' : 'working days';

    function submit(event: FormEvent<HTMLFormElement>) {
        event.preventDefault();
        form.post('/leave', { forceFormData: true });
    }

    function changeStart(value: string) {
        form.setData((data) => ({ ...data, start_date: value, end_date: data.end_date === '' || data.end_date < value || data.is_half_day ? value : data.end_date }));
    }

    function toggleHalfDay(checked: boolean) {
        form.setData((data) => ({ ...data, is_half_day: checked, end_date: checked ? data.start_date : data.end_date }));
    }

    return (
        <AccessShell title="Request leave">
            <Link href="/leave" className="text-sm font-medium text-indigo-600 hover:text-indigo-800">
                Back to leave
            </Link>

            {employee === null ? (
                <p role="alert" className="rounded-lg bg-amber-50 px-3 py-2 text-sm text-amber-800 ring-1 ring-amber-200">
                    Your login is not linked to an active employee record, so leave cannot be requested. Ask HR to link it.
                </p>
            ) : (
                <form onSubmit={submit} className="space-y-6" noValidate>
                    <Card
                        title={`Leave for ${employee.name}`}
                        description={
                            selected?.day_counting === 'calendar_days'
                                ? 'Days are counted as calendar days (every day in the range).'
                                : 'Days are counted as working days. Weekends and company holidays are not counted.'
                        }
                    >
                        <div className="grid gap-4 sm:grid-cols-2">
                            <Field label="Leave type" htmlFor="leave_type_id" error={form.errors.leave_type_id}>
                                <select id="leave_type_id" className={inputClass} value={form.data.leave_type_id} onChange={(event) => form.setData('leave_type_id', event.target.value)}>
                                    <option value="">Choose a type</option>
                                    {types.map((type) => (
                                        <option key={type.id} value={type.id}>
                                            {type.name}
                                        </option>
                                    ))}
                                </select>
                            </Field>

                            <div className="text-sm text-slate-600 sm:pt-7">
                                {selected !== undefined && (
                                    <>
                                        {balance !== undefined && balance.remaining !== null ? `${balance.remaining} day(s) left in ${year}. ` : 'No balance limit. '}
                                        Counted in {countingLabel}. {selected.requires_approval ? 'Needs approval.' : 'Approved automatically.'}
                                        {selected.requires_document ? ' Supporting document required.' : ''}
                                    </>
                                )}
                            </div>

                            <Field label="First day" htmlFor="start_date" error={form.errors.start_date} hint={`Earliest allowed: ${earliest_start}`}>
                                <input id="start_date" type="date" min={earliest_start} className={inputClass} value={form.data.start_date} onChange={(event) => changeStart(event.target.value)} />
                            </Field>

                            <Field label="Last day" htmlFor="end_date" error={form.errors.end_date}>
                                <input
                                    id="end_date"
                                    type="date"
                                    min={form.data.start_date || earliest_start}
                                    disabled={form.data.is_half_day}
                                    className={inputClass}
                                    value={form.data.end_date}
                                    onChange={(event) => form.setData('end_date', event.target.value)}
                                />
                            </Field>

                            {selected !== undefined && selected.allows_half_day && (
                                <label className="flex items-center gap-2 text-sm text-slate-700 sm:col-span-2">
                                    <input type="checkbox" className="rounded border-slate-300 text-indigo-600 focus:ring-indigo-500" checked={form.data.is_half_day} onChange={(event) => toggleHalfDay(event.target.checked)} />
                                    Half day (a single date)
                                </label>
                            )}

                            <div className="sm:col-span-2">
                                <Field label="Reason (optional)" htmlFor="reason" error={form.errors.reason}>
                                    <textarea id="reason" rows={3} className={inputClass} value={form.data.reason} onChange={(event) => form.setData('reason', event.target.value)} />
                                </Field>
                            </div>

                            {(selected?.requires_document || form.data.attachment !== null) && (
                                <div className="sm:col-span-2">
                                    <Field
                                        label={selected?.requires_document ? 'Supporting document' : 'Supporting document (optional)'}
                                        htmlFor="attachment"
                                        error={form.errors.attachment}
                                        hint={`PDF or image, max ${attachment_max_kb} KB.`}
                                    >
                                        <input
                                            id="attachment"
                                            type="file"
                                            accept=".pdf,.jpg,.jpeg,.png,.webp,application/pdf,image/*"
                                            className={inputClass}
                                            onChange={(event) => form.setData('attachment', event.target.files?.[0] ?? null)}
                                        />
                                    </Field>
                                </div>
                            )}
                        </div>
                    </Card>

                    <button type="submit" className={primaryButton} disabled={form.processing}>
                        {form.processing ? 'Submitting...' : 'Submit request'}
                    </button>
                </form>
            )}
        </AccessShell>
    );
}
