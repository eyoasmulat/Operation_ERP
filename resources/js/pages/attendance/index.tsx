
import { Link, router, usePage } from '@inertiajs/react';
import { ChevronDown, Plus, X } from 'lucide-react';
import { useState } from 'react';
import AccessShell from '@/components/access/access-shell';
import AttendanceNav from '@/components/attendance/attendance-nav';
import YajraTable, { type YajraColumn } from '@/components/common/yajra-table';
import { Badge } from '@/components/shadcn/badge';
import { Button } from '@/components/shadcn/button';
import {
    DropdownMenu,
    DropdownMenuContent,
    DropdownMenuItem,
    DropdownMenuLabel,
    DropdownMenuSeparator,
    DropdownMenuTrigger,
} from '@/components/shadcn/dropdown-menu';
import { Select, SelectContent, SelectItem, SelectTrigger, SelectValue } from '@/components/shadcn/select';
import DateTimeField from '@/components/ui/date-time-field';
import { IconDownload } from '@/components/ui/icons';
import { clock, duration, longDate, longMonthLabel, monthLabel, shortDate, statusName } from '@/lib/attendance';

type AttendancePageProps = {
    filters: { month: string; date?: string | null; employee: number | null; unit: number | null; schedule: number | null; status: string };
    summary: { by_status: Record<string, number>; worked_minutes: number; break_minutes: number; late_minutes: number };
    today: {
        date: string;
        record: { status: string; check_in_at: string | null; check_out_at: string | null; break_minutes: number; worked_minutes: number } | null;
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
    { data: 'actions', title: 'Actions', orderable: false, searchable: false, className: 'text-right w-16' },
];

function statusVariant(status: string): 'default' | 'accent' | 'muted' {
    return status === 'present' || status === 'remote'
        ? 'default'
        : status === 'late' || status === 'half_day' || status === 'absent'
          ? 'accent'
          : 'muted';
}

function Tile({ label, value }: { label: string; value: string | number }) {
    return (
        <div className="rounded-xl bg-muted/70 px-5 py-4">
            <p className="text-[28px] leading-none font-bold tracking-tight text-foreground">{value}</p>
            <p className="mt-2 text-sm text-muted-foreground">{label}</p>
        </div>
    );
}

export default function AttendanceIndex() {
    const { filters, summary, today, options, can } = usePage<AttendancePageProps>().props;

    const [month, setMonth] = useState(filters.month);
    const [date, setDate] = useState(filters.date ?? '');
    const [employee, setEmployee] = useState(filters.employee === null ? '' : String(filters.employee));
    const [unit, setUnit] = useState(filters.unit === null ? '' : String(filters.unit));
    const [schedule, setSchedule] = useState(filters.schedule === null ? '' : String(filters.schedule));
    const [status, setStatus] = useState(filters.status);
    const [busy, setBusy] = useState(false);
    const [reloadKey, setReloadKey] = useState(0);

    // The table reloads by itself when a filter changes. The summary is page data,
    // so refresh that and the echoed filters from the server as well.
    function refreshSummary(next: {
        month?: string;
        date?: string;
        employee?: string;
        unit?: string;
        schedule?: string;
        status?: string;
    }) {
        router.get(
            '/attendance',
            {
                month: next.month !== undefined ? next.month : month,
                date: next.date !== undefined ? next.date : date,
                employee: next.employee ?? employee,
                unit: next.unit ?? unit,
                schedule: next.schedule ?? schedule,
                status: next.status ?? status,
            },
            { preserveState: true, preserveScroll: true, replace: true, only: ['summary', 'filters'] },
        );
    }

    function act(action: 'clock-in' | 'clock-out' | 'break/start' | 'break/end') {
        router.post(
            `/attendance/${action}`,
            {},
            {
                preserveScroll: true,
                onStart: () => setBusy(true),
                onFinish: () => setBusy(false),
                onSuccess: () => setReloadKey((key) => key + 1),
            },
        );
    }

    function filterSelect(
        label: string,
        value: string,
        set: (v: string) => void,
        key: 'employee' | 'unit' | 'schedule' | 'status',
        items: { value: string; label: string }[],
        className = 'min-w-32',
    ) {
        return (
            <Select
                value={value || ALL}
                onValueChange={(next) => {
                    const clean = next === ALL ? '' : next;
                    set(clean);
                    refreshSummary({ [key]: clean } as Parameters<typeof refreshSummary>[0]);
                }}
            >
                <SelectTrigger
                    size="sm"
                    aria-label={label}
                    className={`h-9 w-auto rounded-lg text-xs font-semibold bg-(--ait-card-header-well) ${className}`}
                >
                    <SelectValue />
                </SelectTrigger>
                <SelectContent>
                    <SelectItem value={ALL}>{label}: All</SelectItem>
                    {items.map((item) => (
                        <SelectItem key={item.value} value={item.value}>
                            {item.label}
                        </SelectItem>
                    ))}
                </SelectContent>
            </Select>
        );
    }

    function handleExport(format: 'csv' | 'xlsx', queue: boolean = false) {
        const searchInput = document.querySelector('.yajra-table-container .dt-search input') as HTMLInputElement | null;
        const currentSearch = searchInput?.value || '';

        const params = new URLSearchParams({
            format,
            ...(month ? { month } : {}),
            ...(date ? { date } : {}),
            ...(employee ? { employee } : {}),
            ...(unit ? { unit } : {}),
            ...(schedule ? { schedule } : {}),
            ...(status ? { status } : {}),
            ...(currentSearch ? { search: currentSearch } : {}),
            ...(queue ? { queue: '1' } : {}),
        });

        const exportUrl = `/attendance/export?${params.toString()}`;

        if (queue) {
            router.get(exportUrl, {}, { preserveScroll: true });
        } else {
            window.location.href = exportUrl;
        }
    }

    const hasActiveFilters = Boolean(date || employee || unit || schedule || status);

    function clearFilters() {
        setDate('');
        setEmployee('');
        setUnit('');
        setSchedule('');
        setStatus('');
        refreshSummary({ date: '', employee: '', unit: '', schedule: '', status: '' });
    }

    const attendanceToolbar = (
        <div className="flex flex-wrap items-center gap-2">
            <DateTimeField
                id="attendance-month"
                type="month"
                look="chip"
                value={month}
                display={monthLabel(month)}
                onChange={(value) => {
                    if (value !== '') {
                        setMonth(value);
                        setDate('');
                        refreshSummary({ month: value, date: '' });
                    }
                }}
                className="h-9 w-auto min-w-28 rounded-lg text-xs bg-(--ait-card-header-well)"
            />

            <div className="relative flex items-center">
                <DateTimeField
                    id="attendance-date"
                    type="date"
                    look="chip"
                    value={date}
                    display={date ? shortDate(date) : 'Filter by date'}
                    placeholder="Filter by date"
                    onChange={(value) => {
                        setDate(value);
                        if (value) {
                            const newMonth = value.slice(0, 7);
                            setMonth(newMonth);
                            refreshSummary({ date: value, month: newMonth });
                        } else {
                            refreshSummary({ date: '' });
                        }
                    }}
                    className="h-9 w-auto min-w-32 rounded-lg text-xs bg-(--ait-card-header-well) pr-7"
                />
                {date && (
                    <button
                        type="button"
                        onClick={() => {
                            setDate('');
                            refreshSummary({ date: '' });
                        }}
                        title="Clear date filter"
                        aria-label="Clear date filter"
                        className="absolute right-2 z-10 flex size-4 items-center justify-center rounded-full text-muted-foreground transition hover:bg-muted hover:text-foreground"
                    >
                        <X className="size-3" />
                    </button>
                )}
            </div>

            {filterSelect(
                'Employee',
                employee,
                setEmployee,
                'employee',
                options.employees.map((item) => ({ value: String(item.id), label: item.label })),
                'min-w-40',
            )}
            {filterSelect(
                'Unit',
                unit,
                setUnit,
                'unit',
                options.units.map((item) => ({ value: String(item.id), label: item.name })),
            )}
            {filterSelect(
                'Schedule',
                schedule,
                setSchedule,
                'schedule',
                options.schedules.map((item) => ({ value: String(item.id), label: item.name })),
            )}
            {filterSelect(
                'Status',
                status,
                setStatus,
                'status',
                options.statuses.map((item) => ({ value: item, label: statusName(item) })),
            )}

            {hasActiveFilters && (
                <Button
                    variant="ghost"
                    size="sm"
                    onClick={clearFilters}
                    className="h-9 rounded-lg text-xs text-muted-foreground hover:text-foreground"
                >
                    <X className="mr-1 size-3.5" /> Clear
                </Button>
            )}

            {/* Export dropdown is intentionally unchanged. */}
            <DropdownMenu>
                <DropdownMenuTrigger asChild>
                    <Button variant="outline" size="sm" className="h-9 rounded-lg text-xs font-semibold">
                        <IconDownload className="mr-1 size-3.5" />
                        Export
                        <ChevronDown className="ml-1 size-3 opacity-60" />
                    </Button>
                </DropdownMenuTrigger>
                <DropdownMenuContent align="end" className="w-56">
                    <DropdownMenuLabel>Direct Download</DropdownMenuLabel>
                    <DropdownMenuItem onClick={() => handleExport('csv', false)}>
                        Export CSV (direct)
                    </DropdownMenuItem>
                    <DropdownMenuItem onClick={() => handleExport('xlsx', false)}>
                        Export Excel (direct)
                    </DropdownMenuItem>
                    <DropdownMenuSeparator />
                    <DropdownMenuLabel>Background Queue (&gt; 500 rows)</DropdownMenuLabel>
                    <DropdownMenuItem onClick={() => handleExport('csv', true)}>
                        Queue CSV export
                    </DropdownMenuItem>
                    <DropdownMenuItem onClick={() => handleExport('xlsx', true)}>
                        Queue Excel export
                    </DropdownMenuItem>
                </DropdownMenuContent>
            </DropdownMenu>
        </div>
    );

    const by = (key: string) => summary.by_status[key] ?? 0;
    const record = today.record;
    const worked = record === null ? null : duration(record.worked_minutes);

    return (
        <AccessShell
            variant="hero"
            title="Attendance"
            description="Clock in, track your hours and review attendance for the people your role allows."
            breadcrumbs={[{ label: 'HR' }, { label: 'Attendance', href: '/attendance' }, { label: 'Records' }]}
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

            <div className="grid gap-5 lg:grid-cols-5">
                {can.record && (
                    <section className="rounded-2xl border border-border bg-card p-6 lg:col-span-2" aria-label="Today">
                        <div className="flex items-start justify-between gap-3">
                            <div>
                                <h2 className="text-lg font-bold tracking-tight text-foreground">Today</h2>
                                <p className="text-sm text-muted-foreground">{longDate(today.date)}</p>
                            </div>
                            {record !== null && (
                                <Badge variant={statusVariant(record.status)}>{statusName(record.status)}</Badge>
                            )}
                            {record !== null && today.on_break && <Badge variant="accent">On a break</Badge>}
                        </div>

                        {today.schedule_error !== null ? (
                            <p role="alert" className="mt-4 text-sm font-medium text-brand-amber-ink">
                                {today.schedule_error}
                            </p>
                        ) : record !== null ? (
                            <p className="mt-4">
                                <span className="text-[40px] leading-none font-bold tracking-tight text-foreground">
                                    {worked}
                                </span>{' '}
                                <span className="text-sm text-muted-foreground">
                                    worked &middot; in at {clock(record.check_in_at)}
                                    {record.check_out_at !== null && <> &middot; out at {clock(record.check_out_at)}</>}
                                </span>
                            </p>
                        ) : (
                            <p className="mt-4 text-lg font-semibold text-foreground">
                                No attendance recorded yet today.
                            </p>
                        )}

                        {today.schedule !== null && (
                            <p className="mt-3 text-xs text-muted-foreground">
                                {today.schedule.name} &middot; {today.schedule.start_time} to {today.schedule.end_time} &middot;{' '}
                                {today.schedule.grace_minutes} min grace &middot; {today.schedule.timezone}
                            </p>
                        )}

                        {today.schedule_error === null && (
                            <div className="mt-5 flex flex-wrap items-center gap-3">
                                {today.can_clock_in && (
                                    <Button size="lg" className="min-w-40" disabled={busy} onClick={() => act('clock-in')}>
                                        Clock in
                                    </Button>
                                )}
                                {today.can_clock_out && (
                                    <Button size="lg" className="min-w-40" disabled={busy} onClick={() => act('clock-out')}>
                                        Clock out
                                    </Button>
                                )}
                                {today.can_start_break && (
                                    <Button
                                        size="lg"
                                        variant="outline"
                                        className="min-w-40"
                                        disabled={busy}
                                        onClick={() => act('break/start')}
                                    >
                                        Start break
                                    </Button>
                                )}
                                {today.can_end_break && (
                                    <Button
                                        size="lg"
                                        variant="outline"
                                        className="min-w-40"
                                        disabled={busy}
                                        onClick={() => act('break/end')}
                                    >
                                        End break
                                    </Button>
                                )}
                            </div>
                        )}
                    </section>
                )}

                <section
                    className={`rounded-2xl border border-border bg-card p-6 ${can.record ? 'lg:col-span-3' : 'lg:col-span-5'}`}
                    aria-label="Summary"
                >
                    <h2 className="text-lg font-bold tracking-tight text-foreground">
                        {date ? `${shortDate(date)} summary` : `${longMonthLabel(filters.month)} summary`}
                    </h2>
                    <div className="mt-4 grid grid-cols-2 gap-3 sm:grid-cols-4">
                        <Tile label="Present" value={by('present')} />
                        <Tile label="Late" value={by('late')} />
                        <Tile label="Absent" value={by('absent')} />
                        <Tile label="Remote" value={by('remote')} />
                        <Tile label="Worked" value={duration(summary.worked_minutes)} />
                        <Tile label="Breaks" value={duration(summary.break_minutes)} />
                        <Tile label="Lateness" value={`${summary.late_minutes} min`} />
                        <Tile label="Half day" value={by('half_day')} />
                    </div>
                </section>
            </div>

            {/* Newest day first (server default) until the user sorts by a column. */}
            <YajraTable
                variant="table"
                ajaxUrl="/attendance/data"
                columns={columns}
                order={null}
                pageLength={15}
                params={{ month, date, employee, unit, schedule, status }}
                toolbar={attendanceToolbar}
                reloadKey={reloadKey}
                itemsLabel="records"
                emptyMessage="No attendance records to show."
                searchPlaceholder="Search employee"
            />
        </AccessShell>
    );
}
