import { Link, router, usePage } from '@inertiajs/react';
import { useState } from 'react';
import AccessShell from '../../components/access/access-shell';
import { Badge } from '../../components/access/ui';
import AttendanceNav from '../../components/attendance/attendance-nav';
import YajraTable, { type YajraColumn } from '../../components/common/yajra-table';
import { duration, statusTone as tone, time } from '../../lib/attendance';

type AttendancePageProps = {
    filters: { month: string; employee: number | null; unit: number | null; schedule: number | null; status: string };
    summary: { by_status: Record<string, number>; worked_minutes: number; break_minutes: number; late_minutes: number };
    today: {
        date: string;
        record: { status: string; check_in_at: string | null; check_out_at: string | null; break_minutes: number } | null;
        can_clock_in: boolean;
        can_clock_out: boolean;
        can_start_break: boolean;
        can_end_break: boolean;
        on_break: boolean;
        schedule: { name: string; start_time: string; end_time: string; timezone: string; grace_minutes: number } | null;
        schedule_error: string | null;
    };
    options: {
        statuses: string[];
        units: { id: number; name: string }[];
        schedules: { id: number; name: string }[];
        employees: { id: number; label: string }[];
    };
    can: { record: boolean; manage: boolean; manage_schedules: boolean };
};

const filterClass =
    'rounded-xl border border-slate-200 bg-white px-3 py-2.5 text-sm text-slate-900 outline-none focus:border-brand-teal focus:ring-2 focus:ring-brand-teal/20';

// Stable module-level constant: the table reads these once when it is created.
const columns: YajraColumn[] = [
    { data: 'work_date', title: 'Date' },
    { data: 'employee', title: 'Employee' },
    { data: 'status', title: 'Status', searchable: false },
    { data: 'check_in_at', title: 'In', searchable: false },
    { data: 'check_out_at', title: 'Out', searchable: false },
    { data: 'break_minutes', title: 'Breaks', orderable: false, searchable: false },
    { data: 'worked_minutes', title: 'Worked', orderable: false, searchable: false },
    { data: 'late_minutes', title: 'Late', searchable: false },
    { data: 'schedule', title: 'Schedule', orderable: false, searchable: false },
    { data: 'source', title: 'Source', searchable: false },
    { data: 'actions', title: 'Actions', orderable: false, searchable: false, className: 'text-right' },
];

export default function AttendanceIndex() {
    const { filters, summary, today, options, can } = usePage<AttendancePageProps>().props;
    const [month, setMonth] = useState(filters.month);
    const [employee, setEmployee] = useState(filters.employee === null ? '' : String(filters.employee));
    const [unit, setUnit] = useState(filters.unit === null ? '' : String(filters.unit));
    const [schedule, setSchedule] = useState(filters.schedule === null ? '' : String(filters.schedule));
    const [status, setStatus] = useState(filters.status);
    const [busy, setBusy] = useState(false);
    const [reloadKey, setReloadKey] = useState(0);

    // The table reloads by itself when a filter changes. The summary card is page data, so refresh just that
    // (and the echoed filters) from the server as well.
    function refreshSummary(next: { month?: string; employee?: string; unit?: string; schedule?: string; status?: string }) {
        router.get(
            '/attendance',
            {
                month: next.month ?? month,
                employee: next.employee ?? employee,
                unit: next.unit ?? unit,
                schedule: next.schedule ?? schedule,
                status: next.status ?? status,
            },
            { preserveState: true, preserveScroll: true, replace: true, only: ['summary', 'filters'] },
        );
    }

    function clock(action: 'clock-in' | 'clock-out' | 'break/start' | 'break/end') {
        router.post(
            `/attendance/${action}`,
            {},
            {
                preserveScroll: true,
                onStart: () => setBusy(true),
                onFinish: () => setBusy(false),
                onSuccess: () => setReloadKey((key) => key + 1), // today's record may have changed: refresh the table too
            },
        );
    }

    return (
        <AccessShell title="Attendance">
            <AttendanceNav current="records" />

            <p className="max-w-3xl text-sm text-slate-600">You only see the attendance of the people your role&apos;s data scope, shares and cross-department rules allow.</p>

            {can.manage_schedules && today.schedule_error !== null && (
                <p role="alert" className="rounded-xl bg-amber-50 px-3 py-2 text-sm text-amber-800 ring-1 ring-amber-200">
                    Attendance is paused until the default work schedule is configured and activated.{' '}
                    <Link href="/attendance/schedules" className="font-semibold underline">
                        Set up work schedules
                    </Link>
                </p>
            )}

            {can.record && (
                <div className="rounded-2xl border border-slate-200 bg-white p-4 shadow-sm">
                    <h3 className="mb-1 text-sm font-semibold text-slate-900">Today, {today.date}</h3>
                    <p className="mb-3 text-xs text-slate-500">
                        The server records the time. Your browser clock is not used.
                        {today.schedule !== null && (
                            <>
                                {' '}
                                Schedule: {today.schedule.name}, {today.schedule.start_time}-{today.schedule.end_time} ({today.schedule.timezone}), {today.schedule.grace_minutes} min grace.
                            </>
                        )}
                    </p>
                    {today.schedule_error !== null ? (
                        <p role="alert" className="text-sm text-amber-800">
                            {today.schedule_error}
                        </p>
                    ) : (
                        <div className="flex flex-wrap items-center gap-4">
                            {today.record !== null ? (
                                <p className="text-sm text-slate-700">
                                    <Badge tone={tone(today.record.status)}>{today.record.status}</Badge> In {time(today.record.check_in_at)} · Out {time(today.record.check_out_at)}
                                    {today.record.break_minutes > 0 && <> · Breaks {duration(today.record.break_minutes)}</>}
                                    {today.on_break && (
                                        <>
                                            {' '}
                                            · <Badge tone="amber">On a break</Badge>
                                        </>
                                    )}
                                </p>
                            ) : (
                                <p className="text-sm text-slate-600">No attendance recorded yet today.</p>
                            )}
                            {today.can_clock_in && (
                                <button type="button" className="inline-flex items-center gap-2 rounded-xl bg-brand-teal px-4 py-2.5 text-sm font-semibold text-white hover:bg-brand-teal-hover" disabled={busy} onClick={() => clock('clock-in')}>
                                    Clock in
                                </button>
                            )}
                            {today.can_start_break && (
                                <button type="button" className="inline-flex items-center gap-2 rounded-xl border border-slate-300 bg-white px-4 py-2.5 text-sm font-semibold text-slate-700 hover:bg-slate-50" disabled={busy} onClick={() => clock('break/start')}>
                                    Start break
                                </button>
                            )}
                            {today.can_end_break && (
                                <button type="button" className="inline-flex items-center gap-2 rounded-xl border border-slate-300 bg-white px-4 py-2.5 text-sm font-semibold text-slate-700 hover:bg-slate-50" disabled={busy} onClick={() => clock('break/end')}>
                                    End break
                                </button>
                            )}
                            {today.can_clock_out && (
                                <button type="button" className="inline-flex items-center gap-2 rounded-xl bg-brand-teal px-4 py-2.5 text-sm font-semibold text-white hover:bg-brand-teal-hover" disabled={busy} onClick={() => clock('clock-out')}>
                                    Clock out
                                </button>
                            )}
                        </div>
                    )}
                </div>
            )}

            <div className="rounded-2xl border border-slate-200 bg-white p-4 shadow-sm">
                <h3 className="mb-1 text-sm font-semibold text-slate-900">Summary for {filters.month}</h3>
                <p className="mb-3 text-xs text-slate-500">Counts every record that matches the filters, not just this page.</p>
                <p className="flex flex-wrap items-center gap-3 text-sm text-slate-700">
                    {Object.keys(summary.by_status).length === 0 && <span className="text-slate-500">No records.</span>}
                    {Object.entries(summary.by_status).map(([key, total]) => (
                        <span key={key}>
                            <Badge tone={tone(key)}>{key.replace('_', ' ')}</Badge> {total}
                        </span>
                    ))}
                    <span className="text-slate-500">Recorded working time (both punches, breaks taken off): {duration(summary.worked_minutes)}</span>
                    <span className="text-slate-500">Breaks: {duration(summary.break_minutes)}</span>
                    <span className="text-slate-500">Lateness: {summary.late_minutes} min</span>
                </p>
            </div>

            <div className="flex flex-wrap items-center justify-between gap-3">
                <div className="flex flex-wrap items-center gap-2">
                    <input
                        aria-label="Month"
                        type="month"
                        className={filterClass}
                        value={month}
                        onChange={(event) => {
                            setMonth(event.target.value);
                            refreshSummary({ month: event.target.value });
                        }}
                    />
                    <select
                        aria-label="Employee"
                        className={filterClass}
                        value={employee}
                        onChange={(event) => {
                            setEmployee(event.target.value);
                            refreshSummary({ employee: event.target.value });
                        }}
                    >
                        <option value="">Employee: All</option>
                        {options.employees.map((item) => (
                            <option key={item.id} value={item.id}>
                                {item.label}
                            </option>
                        ))}
                    </select>
                    <select
                        aria-label="Unit"
                        className={filterClass}
                        value={unit}
                        onChange={(event) => {
                            setUnit(event.target.value);
                            refreshSummary({ unit: event.target.value });
                        }}
                    >
                        <option value="">Unit: All</option>
                        {options.units.map((item) => (
                            <option key={item.id} value={item.id}>
                                {item.name}
                            </option>
                        ))}
                    </select>
                    <select
                        aria-label="Schedule"
                        className={filterClass}
                        value={schedule}
                        onChange={(event) => {
                            setSchedule(event.target.value);
                            refreshSummary({ schedule: event.target.value });
                        }}
                    >
                        <option value="">Schedule: All</option>
                        {options.schedules.map((item) => (
                            <option key={item.id} value={item.id}>
                                {item.name}
                            </option>
                        ))}
                    </select>
                    <select
                        aria-label="Status"
                        className={filterClass}
                        value={status}
                        onChange={(event) => {
                            setStatus(event.target.value);
                            refreshSummary({ status: event.target.value });
                        }}
                    >
                        <option value="">Status: All</option>
                        {options.statuses.map((item) => (
                            <option key={item} value={item}>
                                {item.replace('_', ' ')}
                            </option>
                        ))}
                    </select>
                </div>
                {can.manage && (
                    <Link
                        href="/attendance/records/create"
                        className="inline-flex items-center gap-2 rounded-xl bg-brand-teal px-4 py-2.5 text-sm font-semibold text-white hover:bg-brand-teal-hover"
                    >
                        Add record
                    </Link>
                )}
            </div>

            {/* order={null}: newest day first (server default) until the user sorts by a column. */}
            <YajraTable
                ajaxUrl="/attendance/data"
                columns={columns}
                order={null}
                pageLength={31}
                params={{ month, employee, unit, schedule, status }}
                reloadKey={reloadKey}
                emptyMessage="No attendance records to show."
                searchPlaceholder="Search by employee name or number"
            />
        </AccessShell>
    );
}
