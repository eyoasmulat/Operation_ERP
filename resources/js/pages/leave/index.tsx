
import { Link, router, usePage } from '@inertiajs/react';
import { CalendarDays, ChevronDown, ListChecks, Plus, X } from 'lucide-react';
import { useState } from 'react';
import AccessShell from '@/components/access/access-shell';
import YajraTable, { type YajraColumn } from '@/components/common/yajra-table';
import { initialsOf } from '@/components/common/detail-header';
import LeaveCalendar from '@/components/hr/leave-calendar';
import { Button } from '@/components/shadcn/button';
import { Checkbox } from '@/components/shadcn/checkbox';
import { DropdownMenu, DropdownMenuContent, DropdownMenuItem, DropdownMenuLabel, DropdownMenuSeparator, DropdownMenuTrigger } from '@/components/shadcn/dropdown-menu';
import { Input } from '@/components/shadcn/input';
import { Label } from '@/components/shadcn/label';
import { Progress } from '@/components/shadcn/progress';
import { Select, SelectContent, SelectItem, SelectTrigger, SelectValue } from '@/components/shadcn/select';
import { Switch } from '@/components/shadcn/switch';
import { IconDownload } from '@/components/ui/icons';

type Balance = {
    leave_type_id: number;
    name: string;
    code: string;
    entitlement: number | null;
    used: number;
    pending: number;
    remaining: number | null;
};

type LeavePageProps = {
    filters: {
        status: string;
        leave_type: number | null;
        employee: number | null;
        unit: number | null;
        year: number;
        mine: boolean;
    };
    balances: {
        employee: { id: number; name: string } | null;
        year: number;
        items: Balance[];
    };
    awaiting_decision: number | null;
    first_awaiting_id: number | null;
    today: string;
    away_today: {
        id: number;
        employee: string;
        type: string;
        back: string;
    }[];
    options: {
        statuses: string[];
        types: { id: number; name: string }[];
        units: { id: number; name: string }[];
        employees: { id: number; label: string }[];
    };
    can: {
        request: boolean;
        manageTypes: boolean;
    };
};

const ALL = '__all__';

const days = (value: number) =>
    Number.isInteger(value) ? String(value) : value.toFixed(1);

const longDate = (date: string, options: Intl.DateTimeFormatOptions) =>
    new Date(`${date}T00:00:00`).toLocaleDateString('en-GB', options);

/** "Henok Kebede" -> "Henok K." */
const shortName = (name: string) => {
    const parts = name.trim().split(/\s+/);

    return parts.length > 1
        ? `${parts[0]} ${parts[parts.length - 1][0]}.`
        : name;
};

const columns: YajraColumn[] = [
    { data: 'employee', title: 'Employee' },
    { data: 'type', title: 'Type', searchable: false },
    { data: 'start_date', title: 'From', searchable: false },
    { data: 'end_date', title: 'To', searchable: false },
    { data: 'days', title: 'Days', searchable: false },
    { data: 'status', title: 'Status', searchable: false },
    {
        data: 'actions',
        title: 'Actions',
        orderable: false,
        searchable: false,
        className: 'text-right',
    },
];

type FilterSelectProps = {
    label: string;
    value: string;
    onChange: (value: string) => void;
    options: { value: string; label: string }[];
    className?: string;
};

function FilterSelect({
    label,
    value,
    onChange,
    options,
    className,
}: FilterSelectProps) {
    return (
        <Select
            value={value || ALL}
            onValueChange={(next) => onChange(next === ALL ? '' : next)}
        >
            <SelectTrigger
                size="sm"
                aria-label={label}
                className={
                    className ??
                    'h-9 w-auto min-w-36 rounded-lg text-xs font-semibold bg-(--ait-card-header-well)'
                }
            >
                <SelectValue />
            </SelectTrigger>

            <SelectContent>
                <SelectItem value={ALL}>{label}: All</SelectItem>

                {options.map((option) => (
                    <SelectItem
                        key={option.value}
                        value={option.value}
                        className="capitalize"
                    >
                        {option.label}
                    </SelectItem>
                ))}
            </SelectContent>
        </Select>
    );
}

export default function LeaveIndex() {
    const {
        filters,
        balances,
        awaiting_decision,
        first_awaiting_id,
        today,
        away_today,
        options,
        can,
    } = usePage<LeavePageProps>().props;

    const [status, setStatus] = useState(filters.status);
    const [type, setType] = useState(
        filters.leave_type === null ? '' : String(filters.leave_type),
    );
    const [employee, setEmployee] = useState(
        filters.employee === null ? '' : String(filters.employee),
    );
    const [unit, setUnit] = useState(
        filters.unit === null ? '' : String(filters.unit),
    );
    const [year, setYear] = useState(String(filters.year));
    const [mine, setMine] = useState(filters.mine);
    const [view, setView] = useState<'calendar' | 'list'>('list');
    const [showPending, setShowPending] = useState(true);
    const [day, setDay] = useState('');

    // Refresh the balance cards and decision notice when filters change.
    function refreshPageData(next: {
        status?: string;
        leave_type?: string;
        employee?: string;
        unit?: string;
        year?: string;
        mine?: boolean;
    }) {
        router.get(
            '/leave',
            {
                status: next.status ?? status,
                leave_type: next.leave_type ?? type,
                employee: next.employee ?? employee,
                unit: next.unit ?? unit,
                year: next.year ?? year,
                mine: (next.mine ?? mine) ? 1 : '',
            },
            {
                preserveState: true,
                preserveScroll: true,
                replace: true,
                only: [
                    'balances',
                    'awaiting_decision',
                    'first_awaiting_id',
                    'filters',
                ],
            },
        );
    }

    const params = {
        status,
        leave_type: type,
        employee,
        unit,
        year,
        mine: mine ? '1' : '',
    };

    const listParams = { ...params, date: day };

    function openDay(date: string) {
        setDay(date);
        setView('list');
    }

    const unitOptions = options.units.map((item) => ({
        value: String(item.id),
        label: item.name,
    }));

    const typeOptions = options.types.map((item) => ({
        value: String(item.id),
        label: item.name,
    }));

    function handleExport(format: 'csv' | 'xlsx', queue: boolean = false) {
        const searchInput = document.querySelector(
            '.yajra-table-container .dt-search input',
        ) as HTMLInputElement | null;

        const currentSearch = searchInput?.value || '';

        const params = new URLSearchParams({
            format,
            ...(status ? { status } : {}),
            ...(type ? { leave_type: type } : {}),
            ...(employee ? { employee } : {}),
            ...(unit ? { unit } : {}),
            ...(year ? { year } : {}),
            ...(mine ? { mine: '1' } : {}),
            ...(day ? { date: day } : {}),
            ...(currentSearch ? { search: currentSearch } : {}),
            ...(queue ? { queue: '1' } : {}),
        });

        const exportUrl = `/leave/export?${params.toString()}`;

        if (queue) {
            router.get(exportUrl, {}, { preserveScroll: true });
        } else {
            window.location.href = exportUrl;
        }
    }

    const hasActiveFilters = Boolean(
        status || type || employee || unit || mine || day,
    );

    function clearFilters() {
        setStatus('');
        setType('');
        setEmployee('');
        setUnit('');
        setMine(false);
        setDay('');

        refreshPageData({
            status: '',
            leave_type: '',
            employee: '',
            unit: '',
            mine: false,
        });
    }

    const tableToolbar = (
        <div className="flex flex-wrap items-center gap-2">
            <FilterSelect
                label="Status"
                value={status}
                onChange={(value) => {
                    setStatus(value);
                    refreshPageData({ status: value });
                }}
                options={options.statuses.map((item) => ({
                    value: item,
                    label: item,
                }))}
            />

            <FilterSelect
                label="Type"
                value={type}
                onChange={(value) => {
                    setType(value);
                    refreshPageData({ leave_type: value });
                }}
                options={typeOptions}
            />

            <FilterSelect
                label="Employee"
                value={employee}
                className="w-auto min-w-44"
                onChange={(value) => {
                    setEmployee(value);
                    refreshPageData({ employee: value });
                }}
                options={options.employees.map((item) => ({
                    value: String(item.id),
                    label: item.label,
                }))}
            />

            <FilterSelect
                label="Unit"
                value={unit}
                onChange={(value) => {
                    setUnit(value);
                    refreshPageData({ unit: value });
                }}
                options={unitOptions}
            />

            <Input
                aria-label="Year"
                type="number"
                min={2000}
                max={2100}
                className="h-9 w-20 text-xs bg-(--ait-card-header-well)"
                value={year}
                onChange={(event) => {
                    setYear(event.target.value);
                    refreshPageData({ year: event.target.value });
                }}
            />

            <div className="flex items-center gap-1.5 px-1">
                <Checkbox
                    id="leave-mine"
                    checked={mine}
                    onCheckedChange={(checked) => {
                        setMine(checked === true);
                        refreshPageData({ mine: checked === true });
                    }}
                />

                <Label
                    htmlFor="leave-mine"
                    className="mb-0 cursor-pointer text-xs font-medium"
                >
                    My requests
                </Label>
            </div>

            {day !== '' && (
                <button
                    type="button"
                    onClick={() => setDay('')}
                    className="inline-flex h-8 items-center gap-1.5 rounded-full bg-secondary px-2.5 text-xs font-semibold text-secondary-foreground hover:bg-secondary/70"
                >
                    {longDate(day, {
                        weekday: 'short',
                        day: 'numeric',
                        month: 'short',
                    })}
                    <X className="size-3" aria-label="Clear day filter" />
                </button>
            )}

            {hasActiveFilters && (
                <Button
                    variant="ghost"
                    size="sm"
                    onClick={clearFilters}
                    className="h-8 text-xs text-muted-foreground hover:text-foreground"
                >
                    <X className="mr-1 size-3.5" /> Clear
                </Button>
            )}

            <DropdownMenu>
                <DropdownMenuTrigger asChild>
                    <Button
                        variant="outline"
                        size="sm"
                        className="h-9 rounded-lg text-xs font-semibold"
                    >
                        <IconDownload className="mr-1 size-3.5" />
                        Export
                        <ChevronDown className="ml-1 size-3 opacity-60" />
                    </Button>
                </DropdownMenuTrigger>

                <DropdownMenuContent align="end" className="w-56">
                    <DropdownMenuLabel>Direct Download</DropdownMenuLabel>

                    <DropdownMenuItem
                        onClick={() => handleExport('csv', false)}
                    >
                        Export CSV (direct)
                    </DropdownMenuItem>

                    <DropdownMenuItem
                        onClick={() => handleExport('xlsx', false)}
                    >
                        Export Excel (direct)
                    </DropdownMenuItem>

                    <DropdownMenuSeparator />

                    <DropdownMenuLabel>
                        Background Queue (&gt; 500 rows)
                    </DropdownMenuLabel>

                    <DropdownMenuItem
                        onClick={() => handleExport('csv', true)}
                    >
                        Queue CSV export
                    </DropdownMenuItem>

                    <DropdownMenuItem
                        onClick={() => handleExport('xlsx', true)}
                    >
                        Queue Excel export
                    </DropdownMenuItem>
                </DropdownMenuContent>
            </DropdownMenu>
        </div>
    );

    return (
        <AccessShell
            variant="hero"
            title="Leave"
            description="Plan time off and see who is away. You only see the people your role's data scope, shares and cross-department rules allow."
            breadcrumbs={[{ label: 'HR' }, { label: 'Leave' }]}
            actions={
                <div className="flex items-center gap-2">
                    {can.manageTypes && (
                        <DropdownMenu>
                            <DropdownMenuTrigger asChild>
                                <Button variant="outline">
                                    Manage <ChevronDown />
                                </Button>
                            </DropdownMenuTrigger>

                            <DropdownMenuContent align="end" className="w-52">
                                <DropdownMenuItem
                                    onSelect={() =>
                                        router.visit('/leave/types')
                                    }
                                >
                                    <ListChecks /> Leave types
                                </DropdownMenuItem>

                                <DropdownMenuItem
                                    onSelect={() =>
                                        router.visit('/leave/holidays')
                                    }
                                >
                                    <CalendarDays /> Holidays
                                </DropdownMenuItem>
                            </DropdownMenuContent>
                        </DropdownMenu>
                    )}

                    <Button
                        variant="outline"
                        onClick={() => {
                            setDay('');
                            setView(
                                view === 'calendar' ? 'list' : 'calendar',
                            );
                        }}
                    >
                        {view === 'calendar' ? 'List' : 'Calendar'}
                    </Button>

                    {can.request && (
                        <Button asChild>
                            <Link href="/leave/create">
                                <Plus /> Request leave
                            </Link>
                        </Button>
                    )}
                </div>
            }
        >
            {awaiting_decision !== null && awaiting_decision > 0 && (
                <div className="flex flex-wrap items-center justify-between gap-3 rounded-xl bg-brand-amber-soft px-4 py-3 text-sm text-brand-amber-ink">
                    <span className="font-medium">
                        {awaiting_decision}{' '}
                        {awaiting_decision === 1
                            ? 'request is'
                            : 'requests are'}{' '}
                        waiting for your decision.
                    </span>

                    <Button
                        size="sm"
                        variant="outline"
                        className="bg-card"
                        disabled={first_awaiting_id === null}
                        onClick={() => {
                            if (first_awaiting_id !== null) {
                                router.visit(
                                    `/leave/${first_awaiting_id}`,
                                );
                            }
                        }}
                    >
                        Review now
                    </Button>
                </div>
            )}

            {view === 'calendar' ? (
                <div className="grid items-start gap-6 xl:grid-cols-[minmax(0,1fr)_320px]">
                    <LeaveCalendar
                        params={params}
                        showPending={showPending}
                        onOpenDay={openDay}
                    />

                    <aside className="space-y-5">
                        <section
                            aria-label="Filters"
                            className="rounded-2xl border border-border bg-card p-5"
                        >
                            <h2 className="text-lg font-bold tracking-tight">
                                Filters
                            </h2>

                            <div className="mt-4 space-y-4">
                                <div>
                                    <Label htmlFor="cal-unit">Unit</Label>

                                    <Select
                                        value={unit || ALL}
                                        onValueChange={(value) => {
                                            const next =
                                                value === ALL ? '' : value;
                                            setUnit(next);
                                            refreshPageData({ unit: next });
                                        }}
                                    >
                                        <SelectTrigger id="cal-unit">
                                            <SelectValue />
                                        </SelectTrigger>

                                        <SelectContent>
                                            <SelectItem value={ALL}>
                                                All units
                                            </SelectItem>

                                            {unitOptions.map((option) => (
                                                <SelectItem
                                                    key={option.value}
                                                    value={option.value}
                                                >
                                                    {option.label}
                                                </SelectItem>
                                            ))}
                                        </SelectContent>
                                    </Select>
                                </div>

                                <div>
                                    <Label htmlFor="cal-type">
                                        Leave type
                                    </Label>

                                    <Select
                                        value={type || ALL}
                                        onValueChange={(value) => {
                                            const next =
                                                value === ALL ? '' : value;
                                            setType(next);
                                            refreshPageData({
                                                leave_type: next,
                                            });
                                        }}
                                    >
                                        <SelectTrigger id="cal-type">
                                            <SelectValue />
                                        </SelectTrigger>

                                        <SelectContent>
                                            <SelectItem value={ALL}>
                                                All types
                                            </SelectItem>

                                            {typeOptions.map((option) => (
                                                <SelectItem
                                                    key={option.value}
                                                    value={option.value}
                                                >
                                                    {option.label}
                                                </SelectItem>
                                            ))}
                                        </SelectContent>
                                    </Select>
                                </div>

                                <div className="flex items-center justify-between gap-3">
                                    <Label
                                        htmlFor="cal-pending"
                                        className="mb-0 cursor-pointer text-[15px]"
                                    >
                                        Show pending
                                    </Label>

                                    <Switch
                                        id="cal-pending"
                                        checked={showPending}
                                        onCheckedChange={setShowPending}
                                    />
                                </div>
                            </div>
                        </section>

                        <section
                            aria-label="Away today"
                            className="rounded-2xl border border-border bg-card p-5"
                        >
                            <h2 className="text-lg font-bold tracking-tight">
                                Away today
                            </h2>

                            <p className="mt-0.5 text-sm text-muted-foreground">
                                {longDate(today, {
                                    weekday: 'long',
                                    day: 'numeric',
                                    month: 'long',
                                })}
                            </p>

                            {away_today.length === 0 ? (
                                <p className="mt-4 text-sm text-muted-foreground">
                                    Nobody is away today.
                                </p>
                            ) : (
                                <ul className="mt-4 space-y-3">
                                    {away_today.map((item) => (
                                        <li key={item.id}>
                                            <Link
                                                href={`/leave/${item.id}`}
                                                className="flex items-center gap-3 rounded-lg hover:opacity-80 focus-visible:ring-[3px] focus-visible:ring-ring/30 focus-visible:outline-none"
                                            >
                                                <span className="grid size-10 shrink-0 place-items-center rounded-full bg-secondary text-xs font-bold text-secondary-foreground">
                                                    {initialsOf(item.employee)}
                                                </span>

                                                <span className="min-w-0">
                                                    <span className="block truncate font-bold">
                                                        {shortName(item.employee)}
                                                    </span>

                                                    <span className="block truncate text-sm text-muted-foreground">
                                                        {item.type} · back{' '}
                                                        {longDate(item.back, {
                                                            weekday: 'short',
                                                            day: 'numeric',
                                                            month: 'short',
                                                        })}
                                                    </span>
                                                </span>
                                            </Link>
                                        </li>
                                    ))}
                                </ul>
                            )}
                        </section>

                        {balances.employee !== null &&
                            balances.items.length > 0 && (
                                <section
                                    aria-label="Leave balance"
                                    className="rounded-2xl border border-border bg-card p-5"
                                >
                                    <h2 className="text-lg font-bold tracking-tight">
                                        Balance {balances.year}
                                    </h2>

                                    <p className="mt-0.5 text-sm text-muted-foreground">
                                        {balances.employee.name}
                                    </p>

                                    <ul className="mt-4 space-y-4">
                                        {balances.items.map((item) => {
                                            const taken =
                                                item.used + item.pending;
                                            const percent = item.entitlement
                                                ? Math.min(
                                                      100,
                                                      Math.round(
                                                          (taken /
                                                              item.entitlement) *
                                                              100,
                                                      ),
                                                  )
                                                : 0;

                                            return (
                                                <li key={item.leave_type_id}>
                                                    <div className="flex items-baseline justify-between gap-2 text-sm">
                                                        <span className="font-semibold">
                                                            {item.name}
                                                        </span>

                                                        <span className="font-bold">
                                                            {item.remaining ===
                                                            null
                                                                ? 'No limit'
                                                                : `${days(item.remaining)} left`}
                                                        </span>
                                                    </div>

                                                    {item.entitlement !==
                                                        null && (
                                                        <Progress
                                                            value={percent}
                                                            className="mt-2"
                                                            aria-label={`${item.name} used`}
                                                        />
                                                    )}
                                                </li>
                                            );
                                        })}
                                    </ul>
                                </section>
                            )}
                    </aside>
                </div>
            ) : (
                <>
                    {balances.employee !== null && (
                        <section aria-label="Leave balance">
                            <div className="mb-3 flex flex-wrap items-baseline justify-between gap-2">
                                <h2 className="text-base font-bold tracking-tight">
                                    Leave balance {balances.year}:{' '}
                                    {balances.employee.name}
                                </h2>

                                <p className="text-xs text-muted-foreground">
                                    Allowance minus approved and pending days,
                                    in working days.
                                </p>
                            </div>

                            {balances.items.length === 0 ? (
                                <p className="rounded-2xl border border-border bg-card p-6 text-sm text-muted-foreground">
                                    No leave types are set up yet.
                                </p>
                            ) : (
                                <div className="grid gap-4 sm:grid-cols-2 xl:grid-cols-4">
                                    {balances.items.map((item) => {
                                        const taken =
                                            item.used + item.pending;
                                        const percent = item.entitlement
                                            ? Math.min(
                                                  100,
                                                  Math.round(
                                                      (taken /
                                                          item.entitlement) *
                                                          100,
                                                  ),
                                              )
                                            : 0;

                                        return (
                                            <div
                                                key={item.leave_type_id}
                                                className="rounded-2xl border border-border bg-card p-5"
                                            >
                                                <p className="text-sm font-semibold">
                                                    {item.name}
                                                </p>

                                                <p className="mt-2 text-2xl font-bold tracking-tight">
                                                    {item.remaining === null
                                                        ? 'No limit'
                                                        : `${days(item.remaining)} left`}
                                                </p>

                                                {item.entitlement !== null && (
                                                    <Progress
                                                        value={percent}
                                                        className="mt-3"
                                                        aria-label={`${item.name} used`}
                                                    />
                                                )}

                                                <p className="mt-3 text-xs text-muted-foreground">
                                                    {item.entitlement !==
                                                        null &&
                                                        `Allowance ${days(item.entitlement)} · `}
                                                    Used {days(item.used)} ·
                                                    Pending {days(item.pending)}
                                                </p>
                                            </div>
                                        );
                                    })}
                                </div>
                            )}
                        </section>
                    )}

                    <YajraTable
                        ajaxUrl="/leave/data"
                        columns={columns}
                        order={null}
                        variant="table"
                        pageLength={20}
                        params={listParams}
                        toolbar={tableToolbar}
                        emptyMessage="No leave requests to show."
                        searchPlaceholder="Search by employee name or number"
                    />
                </>
            )}
        </AccessShell>
    );
}
