import { type ColumnDef } from '@tanstack/react-table';
import { Link, router, usePage } from '@inertiajs/react';
import { useMemo, useState } from 'react';
import AccessShell from '../../components/access/access-shell';
import { Badge } from '../../components/access/ui';
import DataTable from '../../components/common/data-table';
import IconButton from '../../components/ui/icon-button';
import { IconPencil } from '../../components/ui/icons';
import AttendanceNav from '../../components/attendance/attendance-nav';
import { duration, exceptionTone, statusTone as tone, time } from '../../lib/attendance';

type RecordRow = {
    id: number;
    work_date: string;
    employee: { id: number; name: string; number: string };
    status: string;
    check_in_at: string | null;
    check_out_at: string | null;
    worked_minutes: number | null;
    break_minutes: number;
    late_minutes: number | null;
    early_departure_minutes: number | null;
    schedule: string | null;
    exceptions: string[];
    source: string;
    note: string | null;
    can_edit: boolean;
    can_request_correction: boolean;
};

type AttendancePageProps = {
    records: {
        data: RecordRow[];
        links: { url: string | null; label: string; active: boolean }[];
        from?: number | null;
        to?: number | null;
        total?: number;
    };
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
        exception_labels: Record<string, string>;
        units: { id: number; name: string }[];
        schedules: { id: number; name: string }[];
        employees: { id: number; label: string }[];
    };
    can: { record: boolean; manage: boolean; manage_schedules: boolean };
};

const filterClass =
    'rounded-xl border border-slate-200 bg-white px-3 py-2.5 text-sm text-slate-900 outline-none focus:border-brand-teal focus:ring-2 focus:ring-brand-teal/20';

export default function AttendanceIndex() {
    const { records, filters, summary, today, options, can } = usePage<AttendancePageProps>().props;
    const [month, setMonth] = useState(filters.month);
    const [employee, setEmployee] = useState(filters.employee === null ? '' : String(filters.employee));
    const [unit, setUnit] = useState(filters.unit === null ? '' : String(filters.unit));
    const [schedule, setSchedule] = useState(filters.schedule === null ? '' : String(filters.schedule));
    const [status, setStatus] = useState(filters.status);
    const [busy, setBusy] = useState(false);

    function applyFilters(next?: { month?: string; employee?: string; unit?: string; schedule?: string; status?: string }) {
        router.get(
            '/attendance',
            {
                month: next?.month ?? month,
                employee: next?.employee ?? employee,
                unit: next?.unit ?? unit,
                schedule: next?.schedule ?? schedule,
                status: next?.status ?? status,
            },
            { preserveState: true, replace: true },
        );
    }

    function clock(action: 'clock-in' | 'clock-out' | 'break/start' | 'break/end') {
        router.post(`/attendance/${action}`, {}, { preserveScroll: true, onStart: () => setBusy(true), onFinish: () => setBusy(false) });
    }

    const columns = useMemo<ColumnDef<RecordRow>[]>(
        () => [
            {
                id: 'work_date',
                accessorKey: 'work_date',
                header: 'Date',
                cell: ({ row }) => <span className="font-medium text-slate-900">{row.original.work_date}</span>,
            },
            {
                id: 'employee',
                accessorKey: 'employee.name',
                header: 'Employee',
                cell: ({ row }) => (
                    <span className="inline-flex flex-wrap items-center gap-2 font-medium text-slate-900">
                        {row.original.employee.name}
                        <span className="font-mono text-xs text-slate-500">{row.original.employee.number}</span>
                    </span>
                ),
            },
            {
                id: 'status',
                accessorKey: 'status',
                header: 'Status',
                cell: ({ row }) => (
                    <Badge tone={tone(row.original.status)}>{row.original.status.replace('_', ' ')}</Badge>
                ),
            },
            {
                id: 'check_in_at',
                accessorKey: 'check_in_at',
                header: 'In',
                cell: ({ row }) => <span className="text-slate-600">{time(row.original.check_in_at)}</span>,
            },
            {
                id: 'check_out_at',
                accessorKey: 'check_out_at',
                header: 'Out',
                cell: ({ row }) => <span className="text-slate-600">{time(row.original.check_out_at)}</span>,
            },
            {
                id: 'break_minutes',
                accessorKey: 'break_minutes',
                header: 'Breaks',
                cell: ({ row }) => <span className="text-slate-600">{row.original.break_minutes > 0 ? duration(row.original.break_minutes) : '-'}</span>,
            },
            {
                id: 'worked_minutes',
                accessorKey: 'worked_minutes',
                header: 'Worked',
                cell: ({ row }) => <span className="text-slate-600">{duration(row.original.worked_minutes)}</span>,
            },
            {
                id: 'late_minutes',
                accessorKey: 'late_minutes',
                header: 'Late',
                cell: ({ row }) => <span className="text-slate-600">{row.original.late_minutes ? `${row.original.late_minutes} min` : '-'}</span>,
            },
            {
                id: 'schedule',
                accessorKey: 'schedule',
                header: 'Schedule',
                cell: ({ row }) => <span className="text-slate-600">{row.original.schedule ?? 'Before schedules'}</span>,
            },
            {
                id: 'exceptions',
                header: 'Flags',
                enableSorting: false,
                cell: ({ row }) => (
                    <span className="inline-flex flex-wrap gap-1">
                        {row.original.exceptions.length === 0 && <span className="text-slate-400">-</span>}
                        {row.original.exceptions.map((code) => (
                            <Badge key={code} tone={exceptionTone(code)}>
                                {options.exception_labels[code] ?? code}
                            </Badge>
                        ))}
                    </span>
                ),
            },
            {
                id: 'source',
                accessorKey: 'source',
                header: 'Source',
                cell: ({ row }) => (
                    <span className="text-slate-600">{row.original.source === 'manual' ? 'Entered by someone' : 'Clocked'}</span>
                ),
            },
            {
                id: 'actions',
                header: 'Actions',
                enableSorting: false,
                cell: ({ row }) => (
                    <div className="inline-flex items-center justify-end gap-2">
                        {row.original.can_request_correction && (
                            <Link href={`/attendance/records/${row.original.id}/corrections/create`} className="text-sm font-medium text-brand-teal hover:text-brand-teal-hover">
                                Request correction
                            </Link>
                        )}
                        {row.original.can_edit && (
                            <IconButton
                                href={`/attendance/records/${row.original.id}/edit`}
                                label="Correct attendance"
                                icon={<IconPencil />}
                            />
                        )}
                    </div>
                ),
            },
        ],
        [options.exception_labels],
    );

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
                                    {today.on_break && <> · <Badge tone="amber">On a break</Badge></>}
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

            <DataTable
                data={records.data}
                columns={columns}
                getRowId={(row) => String(row.id)}
                emptyMessage="No attendance records to show."
                searchPlaceholder="Search by employee name or number"
                serverPagination={{
                    links: records.links,
                    from: records.from,
                    to: records.to,
                    total: records.total,
                }}
                csvFilename="attendance.csv"
                csvColumns={[
                    { header: 'Date', value: (row) => row.work_date },
                    { header: 'Employee', value: (row) => row.employee.name },
                    { header: 'Number', value: (row) => row.employee.number },
                    { header: 'Status', value: (row) => row.status.replace('_', ' ') },
                    { header: 'In', value: (row) => time(row.check_in_at) },
                    { header: 'Out', value: (row) => time(row.check_out_at) },
                    { header: 'Breaks', value: (row) => duration(row.break_minutes) },
                    { header: 'Worked', value: (row) => duration(row.worked_minutes) },
                    { header: 'Late (min)', value: (row) => String(row.late_minutes ?? '') },
                    { header: 'Early departure (min)', value: (row) => String(row.early_departure_minutes ?? '') },
                    { header: 'Schedule', value: (row) => row.schedule ?? '' },
                    { header: 'Flags', value: (row) => row.exceptions.map((code) => options.exception_labels[code] ?? code).join('; ') },
                    { header: 'Source', value: (row) => (row.source === 'manual' ? 'Entered by someone' : 'Clocked') },
                ]}
                filters={
                    <>
                        <input
                            aria-label="Month"
                            type="month"
                            className={filterClass}
                            value={month}
                            onChange={(event) => {
                                setMonth(event.target.value);
                                applyFilters({ month: event.target.value });
                            }}
                        />
                        <select
                            aria-label="Employee"
                            className={filterClass}
                            value={employee}
                            onChange={(event) => {
                                setEmployee(event.target.value);
                                applyFilters({ employee: event.target.value });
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
                                applyFilters({ unit: event.target.value });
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
                                applyFilters({ schedule: event.target.value });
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
                                applyFilters({ status: event.target.value });
                            }}
                        >
                            <option value="">Status: All</option>
                            {options.statuses.map((item) => (
                                <option key={item} value={item}>
                                    {item.replace('_', ' ')}
                                </option>
                            ))}
                        </select>
                    </>
                }
                primaryAction={
                    can.manage ? (
                        <Link
                            href="/attendance/records/create"
                            className="inline-flex items-center gap-2 rounded-xl bg-brand-teal px-4 py-2.5 text-sm font-semibold text-white hover:bg-brand-teal-hover"
                        >
                            Add record
                        </Link>
                    ) : undefined
                }
            />
        </AccessShell>
    );
}
