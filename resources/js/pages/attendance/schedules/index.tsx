import { FormEvent, useState } from 'react';
import { router, useForm, usePage } from '@inertiajs/react';
import AccessShell from '../../../components/access/access-shell';
import { Badge, Card, Field, Table, dangerButton, inputClass, linkButton, primaryButton } from '../../../components/access/ui';
import AttendanceNav from '../../../components/attendance/attendance-nav';
import { weekdays } from '../../../lib/attendance';

type Schedule = {
    id: number;
    name: string;
    is_default: boolean;
    status: 'requires_configuration' | 'inactive' | 'active';
    start_time: string | null;
    end_time: string | null;
    working_days: number[];
    grace_minutes: number | null;
    timezone: string | null;
    break_minutes: number;
    is_complete: boolean;
    crosses_midnight: boolean;
};

type Assignment = { id: number; schedule: string | null; target: { type: 'employee' | 'unit'; name: string | null }; effective_from: string; effective_to: string | null };

type Props = {
    schedules: Schedule[];
    assignments: Assignment[];
    options: { timezones: string[]; units: { id: number; name: string }[]; employees: { id: number; label: string }[] };
    today: string;
    has_default: boolean;
};

type FormData = { name: string; start_time: string; end_time: string; working_days: number[]; grace_minutes: string; timezone: string; break_minutes: string };

const blank = (timezone: string): FormData => ({ name: '', start_time: '', end_time: '', working_days: [1, 2, 3, 4, 5], grace_minutes: '', timezone, break_minutes: '0' });

const statusLabel = { requires_configuration: 'Requires configuration', inactive: 'Configured, not active', active: 'Active' } as const;
const statusTone = { requires_configuration: 'red', inactive: 'amber', active: 'green' } as const;

export default function WorkSchedules() {
    const { schedules, assignments, options, today, has_default } = usePage<Props>().props;
    const defaultTimezone = schedules.find((s) => s.timezone !== null)?.timezone ?? 'UTC';
    const [editing, setEditing] = useState<Schedule | null>(null);
    const form = useForm<FormData>(blank(defaultTimezone));
    const assign = useForm({ schedule_id: '', target: 'employee', employee_profile_id: '', organizational_unit_id: '', effective_from: today });

    function edit(schedule: Schedule) {
        setEditing(schedule);
        form.clearErrors();
        form.setData({
            name: schedule.name,
            start_time: schedule.start_time ?? '',
            end_time: schedule.end_time ?? '',
            working_days: schedule.working_days,
            grace_minutes: schedule.grace_minutes === null ? '' : String(schedule.grace_minutes),
            timezone: schedule.timezone ?? defaultTimezone,
            break_minutes: String(schedule.break_minutes),
        });
    }

    function reset() {
        setEditing(null);
        form.clearErrors();
        form.setData(blank(defaultTimezone));
    }

    function submit(event: FormEvent<HTMLFormElement>) {
        event.preventDefault();

        if (editing === null) {
            form.post('/attendance/schedules', { preserveScroll: true, onSuccess: reset });
        } else {
            form.put(`/attendance/schedules/${editing.id}`, { preserveScroll: true, onSuccess: reset });
        }
    }

    function toggleDay(day: number) {
        form.setData('working_days', form.data.working_days.includes(day) ? form.data.working_days.filter((d) => d !== day) : [...form.data.working_days, day].sort());
    }

    function submitAssignment(event: FormEvent<HTMLFormElement>) {
        event.preventDefault();
        assign.post(`/attendance/schedules/${assign.data.schedule_id}/assignments`, { preserveScroll: true });
    }

    const usable = schedules.filter((s) => s.status === 'active');

    return (
        <AccessShell title="Work schedules" description="Working hours live here, not in code. Changing a schedule never rewrites attendance that was already recorded: each record keeps the hours it was recorded under.">
            <AttendanceNav current="schedules" />

            {!has_default && (
                <Card title="First-time setup" description="No default schedule exists yet. Create it, then configure and activate it. Attendance stays paused until that is done.">
                    <button type="button" className={primaryButton} onClick={() => router.post('/attendance/schedules/initialize')}>
                        Create the default schedule
                    </button>
                </Card>
            )}

            <Table>
                <thead className="bg-slate-50 text-left text-xs font-semibold uppercase tracking-wide text-slate-500">
                    <tr>
                        <th className="px-4 py-3">Schedule</th>
                        <th className="px-4 py-3">Hours</th>
                        <th className="px-4 py-3">Days</th>
                        <th className="px-4 py-3">Grace</th>
                        <th className="px-4 py-3">Timezone</th>
                        <th className="px-4 py-3">Status</th>
                        <th className="px-4 py-3 text-right">Actions</th>
                    </tr>
                </thead>
                <tbody className="divide-y divide-slate-100">
                    {schedules.map((schedule) => (
                        <tr key={schedule.id}>
                            <td className="px-4 py-3 font-medium text-slate-900">
                                {schedule.name} {schedule.is_default && <Badge tone="indigo">Default</Badge>}
                            </td>
                            <td className="px-4 py-3 text-slate-600">
                                {schedule.start_time === null || schedule.end_time === null ? 'Not set' : `${schedule.start_time} - ${schedule.end_time}${schedule.crosses_midnight ? ' (+1 day)' : ''}`}
                            </td>
                            <td className="px-4 py-3 text-slate-600">{schedule.working_days.length === 0 ? 'Not set' : weekdays.filter((d) => schedule.working_days.includes(d.value)).map((d) => d.label).join(', ')}</td>
                            <td className="px-4 py-3 text-slate-600">{schedule.grace_minutes === null ? 'Not set' : `${schedule.grace_minutes} min`}</td>
                            <td className="px-4 py-3 text-slate-600">{schedule.timezone ?? 'Not set'}</td>
                            <td className="px-4 py-3">
                                <Badge tone={statusTone[schedule.status]}>{statusLabel[schedule.status]}</Badge>
                            </td>
                            <td className="space-x-3 px-4 py-3 text-right">
                                <button type="button" className={linkButton} onClick={() => edit(schedule)}>
                                    Edit
                                </button>
                                {schedule.status !== 'active' && schedule.is_complete && (
                                    <button type="button" className={linkButton} onClick={() => router.post(`/attendance/schedules/${schedule.id}/activate`, {}, { preserveScroll: true })}>
                                        Activate
                                    </button>
                                )}
                                {schedule.status === 'active' && !schedule.is_default && (
                                    <button type="button" className={dangerButton} onClick={() => router.post(`/attendance/schedules/${schedule.id}/deactivate`, {}, { preserveScroll: true })}>
                                        Switch off
                                    </button>
                                )}
                            </td>
                        </tr>
                    ))}
                </tbody>
            </Table>

            <Card title={editing === null ? 'New schedule' : `Edit: ${editing.name}`} description={editing?.is_default ? 'The default applies to everyone without their own schedule or a unit schedule. Fill in every field, save, then activate it.' : 'Use a later end time than start for a normal day, or an earlier end time for a shift that finishes the next day.'}>
                <form onSubmit={submit} className="grid gap-4 sm:grid-cols-2" noValidate>
                    <Field label="Name" htmlFor="name" error={form.errors.name}>
                        <input id="name" className={inputClass} value={form.data.name} onChange={(event) => form.setData('name', event.target.value)} />
                    </Field>
                    <Field label="Timezone" htmlFor="timezone" error={form.errors.timezone}>
                        <select id="timezone" className={inputClass} value={form.data.timezone} onChange={(event) => form.setData('timezone', event.target.value)}>
                            {options.timezones.map((zone) => (
                                <option key={zone} value={zone}>
                                    {zone}
                                </option>
                            ))}
                        </select>
                    </Field>
                    <Field label="Start time" htmlFor="start_time" error={form.errors.start_time}>
                        <input id="start_time" type="time" className={inputClass} value={form.data.start_time} onChange={(event) => form.setData('start_time', event.target.value)} />
                    </Field>
                    <Field label="End time" htmlFor="end_time" error={form.errors.end_time}>
                        <input id="end_time" type="time" className={inputClass} value={form.data.end_time} onChange={(event) => form.setData('end_time', event.target.value)} />
                    </Field>
                    <Field label="Grace period (minutes)" htmlFor="grace_minutes" error={form.errors.grace_minutes} hint="Arriving within this time after the start is not late.">
                        <input id="grace_minutes" type="number" min={0} max={240} className={inputClass} value={form.data.grace_minutes} onChange={(event) => form.setData('grace_minutes', event.target.value)} />
                    </Field>
                    <Field label="Scheduled break (minutes)" htmlFor="break_minutes" error={form.errors.break_minutes} hint="Informational. Only recorded breaks are taken off working time.">
                        <input id="break_minutes" type="number" min={0} max={480} className={inputClass} value={form.data.break_minutes} onChange={(event) => form.setData('break_minutes', event.target.value)} />
                    </Field>
                    <div className="sm:col-span-2">
                        <p className="mb-1 text-sm font-medium text-slate-700">Working days</p>
                        <div className="flex flex-wrap gap-3">
                            {weekdays.map((day) => (
                                <label key={day.value} className="inline-flex items-center gap-1 text-sm text-slate-700">
                                    <input type="checkbox" checked={form.data.working_days.includes(day.value)} onChange={() => toggleDay(day.value)} />
                                    {day.label}
                                </label>
                            ))}
                        </div>
                        {form.errors.working_days && (
                            <p role="alert" className="mt-1 text-sm text-red-600">
                                {form.errors.working_days}
                            </p>
                        )}
                    </div>
                    <div className="flex items-center gap-4 sm:col-span-2">
                        <button type="submit" className={primaryButton} disabled={form.processing}>
                            {editing === null ? 'Create schedule' : 'Save changes'}
                        </button>
                        {editing !== null && (
                            <button type="button" className={linkButton} onClick={reset}>
                                Cancel
                            </button>
                        )}
                    </div>
                </form>
            </Card>

            <Card title="Assign a schedule" description="An employee's own assignment wins over their unit's, and a unit's over the default. Assigning replaces the previous assignment of the same person or unit from that date; nobody else is affected.">
                <form onSubmit={submitAssignment} className="grid gap-4 sm:grid-cols-2" noValidate>
                    <Field label="Schedule" htmlFor="schedule_id">
                        <select id="schedule_id" className={inputClass} value={assign.data.schedule_id} onChange={(event) => assign.setData('schedule_id', event.target.value)}>
                            <option value="">Choose a schedule</option>
                            {usable.map((item) => (
                                <option key={item.id} value={item.id}>
                                    {item.name}
                                </option>
                            ))}
                        </select>
                    </Field>
                    <Field label="Assign to" htmlFor="target">
                        <select id="target" className={inputClass} value={assign.data.target} onChange={(event) => assign.setData('target', event.target.value)}>
                            <option value="employee">One employee</option>
                            <option value="unit">A whole unit</option>
                        </select>
                    </Field>
                    {assign.data.target === 'employee' ? (
                        <Field label="Employee" htmlFor="employee_profile_id" error={assign.errors.employee_profile_id}>
                            <select id="employee_profile_id" className={inputClass} value={assign.data.employee_profile_id} onChange={(event) => assign.setData('employee_profile_id', event.target.value)}>
                                <option value="">Choose an employee</option>
                                {options.employees.map((item) => (
                                    <option key={item.id} value={item.id}>
                                        {item.label}
                                    </option>
                                ))}
                            </select>
                        </Field>
                    ) : (
                        <Field label="Unit" htmlFor="organizational_unit_id" error={assign.errors.organizational_unit_id}>
                            <select id="organizational_unit_id" className={inputClass} value={assign.data.organizational_unit_id} onChange={(event) => assign.setData('organizational_unit_id', event.target.value)}>
                                <option value="">Choose a unit</option>
                                {options.units.map((item) => (
                                    <option key={item.id} value={item.id}>
                                        {item.name}
                                    </option>
                                ))}
                            </select>
                        </Field>
                    )}
                    <Field label="Effective from" htmlFor="effective_from" error={assign.errors.effective_from}>
                        <input id="effective_from" type="date" className={inputClass} value={assign.data.effective_from} onChange={(event) => assign.setData('effective_from', event.target.value)} />
                    </Field>
                    <div className="sm:col-span-2">
                        <button type="submit" className={primaryButton} disabled={assign.processing || assign.data.schedule_id === ''}>
                            Assign
                        </button>
                    </div>
                </form>
            </Card>

            {assignments.length > 0 && (
                <Table>
                    <thead className="bg-slate-50 text-left text-xs font-semibold uppercase tracking-wide text-slate-500">
                        <tr>
                            <th className="px-4 py-3">Assigned to</th>
                            <th className="px-4 py-3">Schedule</th>
                            <th className="px-4 py-3">From</th>
                            <th className="px-4 py-3">Until</th>
                            <th className="px-4 py-3 text-right">Actions</th>
                        </tr>
                    </thead>
                    <tbody className="divide-y divide-slate-100">
                        {assignments.map((item) => (
                            <tr key={item.id}>
                                <td className="px-4 py-3 text-slate-900">
                                    {item.target.name} <Badge>{item.target.type}</Badge>
                                </td>
                                <td className="px-4 py-3 text-slate-600">{item.schedule}</td>
                                <td className="px-4 py-3 text-slate-600">{item.effective_from}</td>
                                <td className="px-4 py-3 text-slate-600">{item.effective_to ?? 'Open-ended'}</td>
                                <td className="px-4 py-3 text-right">
                                    {item.effective_to === null && (
                                        <button type="button" className={dangerButton} onClick={() => router.post(`/attendance/schedules/assignments/${item.id}/end`, {}, { preserveScroll: true })}>
                                            End today
                                        </button>
                                    )}
                                </td>
                            </tr>
                        ))}
                    </tbody>
                </Table>
            )}
        </AccessShell>
    );
}
