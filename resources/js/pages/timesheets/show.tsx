import { FormEvent, useState } from 'react';
import { Link, router, useForm, usePage } from '@inertiajs/react';
import AccessShell from '../../components/access/access-shell';
import { Badge, Card, Field, inputClass, primaryButton, dangerButton } from '../../components/access/ui';
import { Clock, ChevronLeft, ChevronRight, CheckCircle2, XCircle, Trash2, Send, AlertTriangle } from 'lucide-react';

type TimeEntryData = {
    id: number;
    entry_date: string;
    hours: number;
    description: string | null;
    is_billable: boolean;
    project: { id: number; label: string } | null;
    task: { id: number; label: string } | null;
};

type DayItem = {
    date: string;
    day_name: string;
    label: string;
    is_today: boolean;
};

type TimesheetShowProps = {
    timesheet: {
        id: number;
        user: { id: number; name: string } | null;
        unit: string | null;
        week_start_date: string;
        week_end_date: string;
        total_hours: number;
        status: 'draft' | 'submitted' | 'approved' | 'rejected';
        submitted_at: string | null;
        decided_at: string | null;
        decider: string | null;
        rejection_reason: string | null;
        notes: string | null;
        is_editable: boolean;
    };
    entries: TimeEntryData[];
    days: DayItem[];
    prev_week: string;
    next_week: string;
    projects: { id: number; label: string }[];
    tasks: { id: number; label: string; project_id: number | null }[];
    can: {
        update: boolean;
        submit: boolean;
        approve: boolean;
    };
};

function statusBadge(status: string) {
    switch (status) {
        case 'approved':
            return <Badge tone="teal">Approved</Badge>;
        case 'submitted':
            return <Badge tone="amber">Pending Approval</Badge>;
        case 'rejected':
            return <Badge tone="red">Rejected</Badge>;
        default:
            return <Badge tone="slate">Draft</Badge>;
    }
}

export default function TimesheetShow() {
    const { timesheet, entries, days, prev_week, next_week, projects, tasks, can } = usePage<TimesheetShowProps>().props;

    const [rejecting, setRejecting] = useState(false);
    const [rejectReason, setRejectReason] = useState('');
    const [projectFilter, setProjectFilter] = useState('');

    const entryForm = useForm({
        entry_date: days.find((d) => d.is_today)?.date ?? days[0]?.date ?? '',
        project_id: '',
        task_id: '',
        hours: '',
        description: '',
        is_billable: true,
    });

    // Compute daily hours totals
    const dailyTotals: Record<string, number> = {};
    for (const d of days) {
        dailyTotals[d.date] = entries
            .filter((e) => e.entry_date === d.date)
            .reduce((sum, e) => sum + Number(e.hours), 0);
    }

    const availableTasks = entryForm.data.project_id
        ? tasks.filter((t) => t.project_id === null || String(t.project_id) === entryForm.data.project_id)
        : tasks;

    const entryProjects = Array.from(
        new Map(
            entries.filter((e) => e.project).map((e) => [e.project!.id, e.project!])
        ).values()
    );

    const filteredEntries = projectFilter
        ? entries.filter((e) => String(e.project?.id) === projectFilter)
        : entries;

    const filteredHours = filteredEntries.reduce((sum, e) => sum + Number(e.hours), 0);

    function handleLogTime(e: FormEvent) {
        e.preventDefault();
        entryForm.post(`/timesheets/${timesheet.id}/entries`, {
            preserveScroll: true,
            onSuccess: () => {
                entryForm.reset('hours', 'description');
            },
        });
    }

    function handleDeleteEntry(entryId: number) {
        if (confirm('Are you sure you want to delete this time entry?')) {
            router.delete(`/timesheets/entries/${entryId}`, { preserveScroll: true });
        }
    }

    function handleSubmitTimesheet() {
        if (confirm('Submit this timesheet for manager approval?')) {
            router.post(`/timesheets/${timesheet.id}/submit`, {}, { preserveScroll: true });
        }
    }

    function handleApproveTimesheet() {
        if (confirm('Approve this timesheet?')) {
            router.post(`/timesheets/${timesheet.id}/approve`, {}, { preserveScroll: true });
        }
    }

    function handleRejectTimesheet(e: FormEvent) {
        e.preventDefault();
        if (!rejectReason.trim()) return;
        router.post(`/timesheets/${timesheet.id}/reject`, { reason: rejectReason }, {
            preserveScroll: true,
            onSuccess: () => {
                setRejecting(false);
                setRejectReason('');
            },
        });
    }

    return (
        <AccessShell title={`Timesheet - ${timesheet.week_start_date}`}>
            <div className="space-y-6">
                {/* Header & Week Navigation */}
                <div className="flex flex-col gap-4 sm:flex-row sm:items-center sm:justify-between rounded-xl bg-white p-5 border border-slate-200 shadow-xs">
                    <div>
                        <div className="flex items-center gap-3">
                            <h1 className="text-xl font-bold text-slate-900">
                                {timesheet.user?.name ?? 'My'} Timesheet
                            </h1>
                            {statusBadge(timesheet.status)}
                        </div>
                        <p className="mt-1 font-mono text-sm text-slate-600">
                            Week of {timesheet.week_start_date} – {timesheet.week_end_date}
                            {timesheet.unit && <span className="font-sans text-xs text-slate-500"> · {timesheet.unit}</span>}
                        </p>
                    </div>

                    <div className="flex items-center gap-3">
                        <div className="flex items-center rounded-lg border border-slate-200 bg-slate-50 p-1">
                            <Link
                                href={`/timesheets/current?date=${prev_week}`}
                                className="p-1.5 text-slate-600 hover:text-slate-900 hover:bg-white rounded transition"
                                title="Previous Week"
                            >
                                <ChevronLeft className="size-4" />
                            </Link>
                            <Link
                                href="/timesheets/current"
                                className="px-2.5 py-1 text-xs font-semibold text-slate-700 hover:text-slate-900"
                            >
                                Current Week
                            </Link>
                            <Link
                                href={`/timesheets/current?date=${next_week}`}
                                className="p-1.5 text-slate-600 hover:text-slate-900 hover:bg-white rounded transition"
                                title="Next Week"
                            >
                                <ChevronRight className="size-4" />
                            </Link>
                        </div>

                        <div className="rounded-lg bg-teal-50 px-4 py-2 border border-teal-100 text-center">
                            <span className="block text-[11px] font-semibold uppercase tracking-wider text-teal-800">
                                Total Hours
                            </span>
                            <span className="text-xl font-bold text-teal-900">
                                {Number(timesheet.total_hours).toFixed(2)} h
                            </span>
                        </div>
                    </div>
                </div>

                {/* Rejection Alert */}
                {timesheet.status === 'rejected' && timesheet.rejection_reason && (
                    <div className="rounded-xl border border-rose-200 bg-rose-50 p-4 text-rose-800">
                        <div className="flex items-start gap-3">
                            <AlertTriangle className="size-5 shrink-0 text-rose-600 mt-0.5" />
                            <div>
                                <h3 className="text-sm font-semibold text-rose-900">Timesheet Returned / Rejected</h3>
                                <p className="mt-1 text-sm">{timesheet.rejection_reason}</p>
                                <p className="mt-2 text-xs text-rose-600">Please adjust your logged entries and re-submit.</p>
                            </div>
                        </div>
                    </div>
                )}

                {/* Daily Breakdown Strip */}
                <div className="grid grid-cols-2 gap-3 sm:grid-cols-7">
                    {days.map((d) => {
                        const total = dailyTotals[d.date] ?? 0;
                        return (
                            <div
                                key={d.date}
                                className={`rounded-xl border p-3 text-center transition ${d.is_today
                                        ? 'border-brand-teal bg-teal-50/40 ring-1 ring-brand-teal'
                                        : 'border-slate-200 bg-white'
                                    }`}
                            >
                                <span className="block text-xs font-semibold uppercase text-slate-500">
                                    {d.day_name}
                                </span>
                                <span className="block text-xs text-slate-400 font-mono">
                                    {d.date.slice(5)}
                                </span>
                                <span className={`mt-2 block text-lg font-bold ${total > 0 ? 'text-slate-900' : 'text-slate-300'}`}>
                                    {total > 0 ? `${total.toFixed(1)} h` : '—'}
                                </span>
                            </div>
                        );
                    })}
                </div>

                {/* Log Time Form (Only when editable) */}
                {timesheet.is_editable && can.update && (
                    <Card title="Log Time" description="Add hours for tasks and projects worked on this week.">
                        <form onSubmit={handleLogTime} className="grid gap-4 sm:grid-cols-4">
                            <Field label="Date" htmlFor="entry_date" error={entryForm.errors.entry_date}>
                                <select
                                    id="entry_date"
                                    className={inputClass}
                                    value={entryForm.data.entry_date}
                                    onChange={(e) => entryForm.setData('entry_date', e.target.value)}
                                >
                                    {days.map((d) => (
                                        <option key={d.date} value={d.date}>
                                            {d.label} {d.is_today ? '(Today)' : ''}
                                        </option>
                                    ))}
                                </select>
                            </Field>

                            <Field label="Project (Optional)" htmlFor="project_id" error={entryForm.errors.project_id}>
                                <select
                                    id="project_id"
                                    className={inputClass}
                                    value={entryForm.data.project_id}
                                    onChange={(e) => entryForm.setData('project_id', e.target.value)}
                                >
                                    <option value="">No Project</option>
                                    {projects.map((p) => (
                                        <option key={p.id} value={p.id}>
                                            {p.label}
                                        </option>
                                    ))}
                                </select>
                            </Field>

                            <Field label="Task (Optional)" htmlFor="task_id" error={entryForm.errors.task_id}>
                                <select
                                    id="task_id"
                                    className={inputClass}
                                    value={entryForm.data.task_id}
                                    onChange={(e) => entryForm.setData('task_id', e.target.value)}
                                >
                                    <option value="">No Task</option>
                                    {availableTasks.map((t) => (
                                        <option key={t.id} value={t.id}>
                                            {t.label}
                                        </option>
                                    ))}
                                </select>
                            </Field>

                            <Field label="Hours" htmlFor="hours" error={entryForm.errors.hours}>
                                <input
                                    id="hours"
                                    type="number"
                                    step="0.25"
                                    min="0.25"
                                    max="24"
                                    placeholder="e.g. 7.5"
                                    className={inputClass}
                                    value={entryForm.data.hours}
                                    onChange={(e) => entryForm.setData('hours', e.target.value)}
                                />
                            </Field>

                            <div className="sm:col-span-3">
                                <Field label="Work description / notes" htmlFor="description" error={entryForm.errors.description}>
                                    <input
                                        id="description"
                                        type="text"
                                        placeholder="Summary of work completed..."
                                        className={inputClass}
                                        value={entryForm.data.description}
                                        onChange={(e) => entryForm.setData('description', e.target.value)}
                                    />
                                </Field>
                            </div>

                            <div className="flex items-center justify-between sm:justify-end gap-3 pt-6">
                                <label className="flex items-center gap-2 cursor-pointer text-sm text-slate-700">
                                    <input
                                        type="checkbox"
                                        className="size-4 rounded border-slate-300 text-brand-teal focus:ring-brand-teal"
                                        checked={entryForm.data.is_billable}
                                        onChange={(e) => entryForm.setData('is_billable', e.target.checked)}
                                    />
                                    Billable
                                </label>
                                <button type="submit" className={primaryButton} disabled={entryForm.processing}>
                                    <Clock className="size-4 mr-1.5" />
                                    Add Time Entry
                                </button>
                            </div>
                        </form>
                    </Card>
                )}

                {/* Logged Time Entries Table */}
                <Card
                    title="Logged Entries"
                    description={`All recorded time slices for the week (${entries.length} entries).`}
                    actions={
                        entryProjects.length > 0 ? (
                            <div className="flex items-center gap-2">
                                <label htmlFor="filter_project" className="text-xs font-medium text-slate-500">
                                    Filter:
                                </label>
                                <select
                                    id="filter_project"
                                    value={projectFilter}
                                    onChange={(e) => setProjectFilter(e.target.value)}
                                    className="h-8 rounded-lg border border-slate-200 bg-white px-2.5 text-xs text-slate-700 outline-none focus:border-brand-teal"
                                >
                                    <option value="">All Projects ({entries.length})</option>
                                    {entryProjects.map((p) => (
                                        <option key={p.id} value={p.id}>
                                            {p.label}
                                        </option>
                                    ))}
                                </select>
                                {projectFilter && (
                                    <button
                                        type="button"
                                        onClick={() => setProjectFilter('')}
                                        className="text-xs font-semibold text-brand-teal hover:underline"
                                    >
                                        Reset
                                    </button>
                                )}
                            </div>
                        ) : undefined
                    }
                >
                    {entries.length === 0 ? (
                        <p className="py-6 text-center text-sm text-slate-500">
                            No time entries logged for this week yet.
                        </p>
                    ) : filteredEntries.length === 0 ? (
                        <p className="py-6 text-center text-sm text-slate-500">
                            No time entries found for the selected project.{' '}
                            <button
                                type="button"
                                onClick={() => setProjectFilter('')}
                                className="text-brand-teal font-semibold hover:underline"
                            >
                                Show all entries
                            </button>
                        </p>
                    ) : (
                        <div className="overflow-x-auto">
                            {projectFilter && (
                                <div className="mb-3 flex items-center justify-between text-xs text-slate-500 bg-teal-50/50 p-2 rounded-lg border border-teal-100">
                                    <span>
                                        Showing entries for <strong>{entryProjects.find((p) => String(p.id) === projectFilter)?.label}</strong>
                                    </span>
                                    <span className="font-semibold text-teal-900">
                                        Project total: {filteredHours.toFixed(2)} h
                                    </span>
                                </div>
                            )}
                            <table className="w-full text-left text-sm text-slate-700">
                                <thead className="border-b border-slate-200 bg-slate-50 text-xs font-semibold uppercase text-slate-500">
                                    <tr>
                                        <th className="px-4 py-3">Date</th>
                                        <th className="px-4 py-3">Project</th>
                                        <th className="px-4 py-3">Task</th>
                                        <th className="px-4 py-3">Description</th>
                                        <th className="px-4 py-3 text-right">Hours</th>
                                        <th className="px-4 py-3">Type</th>
                                        {timesheet.is_editable && can.update && (
                                            <th className="px-4 py-3 text-right">Action</th>
                                        )}
                                    </tr>
                                </thead>
                                <tbody className="divide-y divide-slate-100">
                                    {filteredEntries.map((entry) => (
                                        <tr key={entry.id} className="hover:bg-slate-50">
                                            <td className="px-4 py-3 font-mono text-xs text-slate-900 whitespace-nowrap">
                                                {entry.entry_date}
                                            </td>
                                            <td className="px-4 py-3">
                                                {entry.project ? (
                                                    <Link href={`/projects/${entry.project.id}`} className="font-medium text-brand-teal hover:underline">
                                                        {entry.project.label}
                                                    </Link>
                                                ) : (
                                                    <span className="text-slate-400">—</span>
                                                )}
                                            </td>
                                            <td className="px-4 py-3">
                                                {entry.task ? (
                                                    <Link href={`/tasks/${entry.task.id}`} className="font-medium text-brand-teal hover:underline">
                                                        {entry.task.label}
                                                    </Link>
                                                ) : (
                                                    <span className="text-slate-400">—</span>
                                                )}
                                            </td>
                                            <td className="px-4 py-3 text-slate-600 max-w-xs truncate">
                                                {entry.description || <span className="text-slate-400">—</span>}
                                            </td>
                                            <td className="px-4 py-3 text-right font-semibold text-slate-900 whitespace-nowrap">
                                                {Number(entry.hours).toFixed(2)} h
                                            </td>
                                            <td className="px-4 py-3 whitespace-nowrap">
                                                {entry.is_billable ? (
                                                    <Badge tone="teal">Billable</Badge>
                                                ) : (
                                                    <Badge tone="slate">Non-billable</Badge>
                                                )}
                                            </td>
                                            {timesheet.is_editable && can.update && (
                                                <td className="px-4 py-3 text-right whitespace-nowrap">
                                                    <button
                                                        type="button"
                                                        onClick={() => handleDeleteEntry(entry.id)}
                                                        className="text-slate-400 hover:text-rose-600 transition"
                                                        title="Delete entry"
                                                    >
                                                        <Trash2 className="size-4" />
                                                    </button>
                                                </td>
                                            )}
                                        </tr>
                                    ))}
                                </tbody>
                            </table>
                        </div>
                    )}
                </Card>

                {/* Workflow & Approval Bar */}
                <div className="flex flex-col sm:flex-row items-center justify-between gap-4 rounded-xl bg-slate-50 p-4 border border-slate-200">
                    <div className="text-sm text-slate-600">
                        {timesheet.status === 'draft' && 'Timesheet is currently in draft. Once all hours are logged, submit it for approval.'}
                        {timesheet.status === 'submitted' && (
                            <span>
                                Submitted on {timesheet.submitted_at ? new Date(timesheet.submitted_at).toLocaleDateString() : ''} · Awaiting manager approval.
                            </span>
                        )}
                        {timesheet.status === 'approved' && (
                            <span className="text-teal-800 font-medium">
                                ✓ Approved by {timesheet.decider ?? 'Manager'} on {timesheet.decided_at ? new Date(timesheet.decided_at).toLocaleDateString() : ''}.
                            </span>
                        )}
                    </div>

                    <div className="flex items-center gap-3">
                        {can.submit && timesheet.is_editable && entries.length > 0 && (
                            <button
                                type="button"
                                onClick={handleSubmitTimesheet}
                                className={primaryButton}
                            >
                                <Send className="size-4 mr-1.5" />
                                Submit for Approval
                            </button>
                        )}

                        {can.approve && timesheet.status === 'submitted' && (
                            <>
                                {!rejecting ? (
                                    <>
                                        <button
                                            type="button"
                                            onClick={() => setRejecting(true)}
                                            className="px-4 py-2 text-sm font-semibold text-rose-700 bg-rose-50 border border-rose-200 hover:bg-rose-100 rounded-lg transition"
                                        >
                                            <XCircle className="size-4 inline mr-1.5" />
                                            Reject
                                        </button>
                                        <button
                                            type="button"
                                            onClick={handleApproveTimesheet}
                                            className={primaryButton}
                                        >
                                            <CheckCircle2 className="size-4 mr-1.5" />
                                            Approve Timesheet
                                        </button>
                                    </>
                                ) : (
                                    <form onSubmit={handleRejectTimesheet} className="flex items-center gap-2">
                                        <input
                                            type="text"
                                            placeholder="Reason for rejection..."
                                            className={inputClass}
                                            value={rejectReason}
                                            onChange={(e) => setRejectReason(e.target.value)}
                                            required
                                        />
                                        <button type="submit" className={dangerButton}>
                                            Confirm Rejection
                                        </button>
                                        <button
                                            type="button"
                                            onClick={() => setRejecting(false)}
                                            className="px-3 py-2 text-xs font-semibold text-slate-600 hover:text-slate-900"
                                        >
                                            Cancel
                                        </button>
                                    </form>
                                )}
                            </>
                        )}
                    </div>
                </div>
            </div>
        </AccessShell>
    );
}
