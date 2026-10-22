import { Link, router, usePage } from '@inertiajs/react';
import { Coffee, LogIn, LogOut, Plus } from 'lucide-react';
import { useState } from 'react';
import AccessShell from '@/components/access/access-shell';
import AttendanceNav from '@/components/attendance/attendance-nav';
import YajraTable, { type YajraColumn } from '@/components/common/yajra-table';
import { Badge } from '@/components/shadcn/badge';
import { Button } from '@/components/shadcn/button';
import { Input } from '@/components/shadcn/input';
import { Select, SelectContent, SelectItem, SelectTrigger, SelectValue } from '@/components/shadcn/select';
import { duration, time } from '@/lib/attendance';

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

const ALL = '__all__';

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
    { data: 'actions', title: '', orderable: false, searchable: false, className: 'text-right' },
];

function statusVariant(status: string): 'default' | 'accent' | 'muted' {
    return status === 'present' || status === 'remote' ? 'default' : status === 'late' || status === 'half_day' || status === 'absent' ? 'accent' : 'muted';
}

function Stat({ label, value }: { label: string; value: string | number }) {
    return (
        <div className="rounded-xl bg-background px-4 py-3.5">
            <p className="text-2xl font-bold tracking-tight">{value}</p>
            <p className="mt-0.5 text-xs text-muted-foreground capitalize">{label}</p>
        </div>
    );
}

export default function AttendanceIndex() {
    const { filters, summary, today, options, can } = usePage<AttendancePageProps>().props;
    const [month, setMonth] = useState(filters.month);
    const [employee, setEmployee] = useState(filters.employee === null ? '' : String(filters.employee));
    const [unit, setUnit] = useState(filters.unit === null ? '' : String(filters.unit));
    const [schedule, setSchedule] = useState(filters.schedule === null ? '' : String(filters.schedule));
    const [status, setStatus] = useState(filters.status);
    const [busy, setBusy] = useState(false);
    const [reloadKey, setReloadKey] = useState(0);

    // The table reloads by itself when a filter changes. The summary is page data, so refresh just that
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

    function filterSelect(label: string, value: string, set: (v: string) => void, key: 'employee' | 'unit' | 'schedule' | 'status', items: { value: string; label: string }[], className = 'w-auto min-w-40') {
        return (
            <Select
                value={value || ALL}
                onValueChange={(next) => {
                    const clean = next === ALL ? '' : next;
                    set(clean);
                    refreshSummary({ [key]: clean } as Parameters<typeof refreshSummary>[0]);
                }}
            >
                <SelectTrigger size="sm" aria-label={label} className={className}>
                    <SelectValue />
                </SelectTrigger>
                <SelectContent>
                    <SelectItem value={ALL}>{label}: All</SelectItem>
                    {items.map((item) => (
                        <SelectItem key={item.value} value={item.value} className="capitalize">
                            {item.label}
                        </SelectItem>
                    ))}
                </SelectContent>
            </Select>
        );
    }

    return (
        <AccessShell
            title="Attendance"
            description="Clock in, track your hours and review attendance. You only see the people your role's data scope, shares and cross-department rules allow."
            actions={
                can.manage && (
                    <Button asChild>
                        <Link href="/attendance/records/create">
                            <Plus /> Add record
                        </Link>
                    </Button>
                )
            }
        >
            <AttendanceNav current="records" />

            {can.manage_schedules && today.schedule_error !== null && (
                <p role="alert" className="rounded-xl bg-brand-amber-soft px-4 py-3 text-sm font-medium text-brand-amber-ink">
                    Attendance is paused until the default work schedule is configured and activated.{' '}
                    <Link href="/attendance/schedules" className="font-semibold underline">
                        Set up work schedules
                    </Link>
                </p>
            )}

            {can.record && (
                <section className="rounded-2xl border border-border bg-card p-6" aria-label="Today">
                    <div className="flex flex-wrap items-center justify-between gap-5">
                        <div>
                            <p className="text-sm text-muted-foreground">Today, {today.date}</p>

                            {today.schedule_error !== null ? (
                                <p role="alert" className="mt-2 text-sm font-medium text-brand-amber-ink">
                                    {today.schedule_error}
                                </p>
                            ) : today.record !== null ? (
                                <div className="mt-2 flex flex-wrap items-center gap-x-4 gap-y-2">
                                    <Badge variant={statusVariant(today.record.status)} className="capitalize">
                                        {today.record.status.replace('_', ' ')}
                                    </Badge>
                                    <span className="text-2xl font-bold tracking-tight">
                                        {time(today.record.check_in_at)} <span className="text-muted-foreground">to</span> {time(today.record.check_out_at)}
                                    </span>
                                    {today.record.break_minutes > 0 && <span className="text-sm text-muted-foreground">Breaks {duration(today.record.break_minutes)}</span>}
                                    {today.on_break && <Badge variant="accent">On a break</Badge>}
                                </div>
                            ) : (
                                <p className="mt-2 text-lg font-semibold">No attendance recorded yet today.</p>
                            )}

                            <p className="mt-3 text-xs text-muted-foreground">
                                The server records the time; your browser clock is not used.
                                {today.schedule !== null &&
                                    ` Schedule: ${today.schedule.name}, ${today.schedule.start_time}-${today.schedule.end_time} (${today.schedule.timezone}), ${today.schedule.grace_minutes} min grace.`}
                            </p>
                        </div>

                        {today.schedule_error === null && (
                            <div className="flex flex-wrap items-center gap-2">
                                {today.can_start_break && (
                                    <Button variant="outline" disabled={busy} onClick={() => clock('break/start')}>
                                        <Coffee /> Start break
                                    </Button>
                                )}
                                {today.can_end_break && (
                                    <Button variant="outline" disabled={busy} onClick={() => clock('break/end')}>
                                        <Coffee /> End break
                                    </Button>
                                )}
                                {today.can_clock_in && (
                                    <Button size="lg" disabled={busy} onClick={() => clock('clock-in')}>
                                        <LogIn /> Clock in
                                    </Button>
                                )}
                                {today.can_clock_out && (
                                    <Button size="lg" disabled={busy} onClick={() => clock('clock-out')}>
                                        <LogOut /> Clock out
                                    </Button>
                                )}
                            </div>
                        )}
                    </div>
                </section>
            )}

            <section className="rounded-2xl border border-border bg-card p-6" aria-label="Summary">
                <div className="mb-4 flex flex-wrap items-baseline justify-between gap-2">
                    <h2 className="text-base font-bold tracking-tight">Summary for {filters.month}</h2>
                    <p className="text-xs text-muted-foreground">Counts every record that matches the filters, not just this page.</p>
                </div>
                <div className="grid gap-3 sm:grid-cols-3 xl:grid-cols-6">
                    {Object.keys(summary.by_status).length === 0 && <p className="text-sm text-muted-foreground sm:col-span-3 xl:col-span-6">No records.</p>}
                    {Object.entries(summary.by_status).map(([key, total]) => (
                        <Stat key={key} label={key.replace('_', ' ')} value={total} />
                    ))}
                    <Stat label="Worked (breaks taken off)" value={duration(summary.worked_minutes)} />
                    <Stat label="Breaks" value={duration(summary.break_minutes)} />
                    <Stat label="Lateness" value={`${summary.late_minutes} min`} />
                </div>
            </section>

            <div className="flex flex-wrap items-center gap-3">
                <Input
                    aria-label="Month"
                    type="month"
                    className="h-10 w-44"
                    value={month}
                    onChange={(event) => {
                        setMonth(event.target.value);
                        refreshSummary({ month: event.target.value });
                    }}
                />
                {filterSelect('Employee', employee, setEmployee, 'employee', options.employees.map((item) => ({ value: String(item.id), label: item.label })), 'w-auto min-w-48')}
                {filterSelect('Unit', unit, setUnit, 'unit', options.units.map((item) => ({ value: String(item.id), label: item.name })))}
                {filterSelect('Schedule', schedule, setSchedule, 'schedule', options.schedules.map((item) => ({ value: String(item.id), label: item.name })))}
                {filterSelect('Status', status, setStatus, 'status', options.statuses.map((item) => ({ value: item, label: item.replace('_', ' ') })))}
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
