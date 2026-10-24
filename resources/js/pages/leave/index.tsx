import { Link, router, usePage } from '@inertiajs/react';
import { CalendarDays, ChevronDown, ListChecks, Plus } from 'lucide-react';
import { useState } from 'react';
import AccessShell from '@/components/access/access-shell';
import YajraTable, { type YajraColumn } from '@/components/common/yajra-table';
import LeaveCalendar from '@/components/hr/leave-calendar';
import { Button } from '@/components/shadcn/button';
import { Checkbox } from '@/components/shadcn/checkbox';
import { DropdownMenu, DropdownMenuContent, DropdownMenuItem, DropdownMenuTrigger } from '@/components/shadcn/dropdown-menu';
import { Input } from '@/components/shadcn/input';
import { Label } from '@/components/shadcn/label';
import { Progress } from '@/components/shadcn/progress';
import { Select, SelectContent, SelectItem, SelectTrigger, SelectValue } from '@/components/shadcn/select';
import { Tabs, TabsContent, TabsList, TabsTrigger } from '@/components/shadcn/tabs';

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
    filters: { status: string; leave_type: number | null; employee: number | null; unit: number | null; year: number; mine: boolean };
    balances: { employee: { id: number; name: string } | null; year: number; items: Balance[] };
    awaiting_decision: number | null;
    options: {
        statuses: string[];
        types: { id: number; name: string }[];
        units: { id: number; name: string }[];
        employees: { id: number; label: string }[];
    };
    can: { request: boolean; manageTypes: boolean };
};

const ALL = '__all__';
const days = (value: number) => (Number.isInteger(value) ? String(value) : value.toFixed(1));

const columns: YajraColumn[] = [
    { data: 'employee', title: 'Employee' },
    { data: 'type', title: 'Type', searchable: false },
    { data: 'start_date', title: 'From', searchable: false },
    { data: 'end_date', title: 'To', searchable: false },
    { data: 'days', title: 'Days', searchable: false },
    { data: 'status', title: 'Status', searchable: false },
    { data: 'actions', title: '', orderable: false, searchable: false, className: 'text-right' },
];

type FilterSelectProps = {
    label: string;
    value: string;
    onChange: (value: string) => void;
    options: { value: string; label: string }[];
    className?: string;
};

function FilterSelect({ label, value, onChange, options, className }: FilterSelectProps) {
    return (
        <Select value={value || ALL} onValueChange={(next) => onChange(next === ALL ? '' : next)}>
            <SelectTrigger size="sm" aria-label={label} className={className ?? 'w-auto min-w-40'}>
                <SelectValue />
            </SelectTrigger>
            <SelectContent>
                <SelectItem value={ALL}>{label}: All</SelectItem>
                {options.map((option) => (
                    <SelectItem key={option.value} value={option.value} className="capitalize">
                        {option.label}
                    </SelectItem>
                ))}
            </SelectContent>
        </Select>
    );
}

export default function LeaveIndex() {
    const { filters, balances, awaiting_decision, options, can } = usePage<LeavePageProps>().props;
    const [status, setStatus] = useState(filters.status);
    const [type, setType] = useState(filters.leave_type === null ? '' : String(filters.leave_type));
    const [employee, setEmployee] = useState(filters.employee === null ? '' : String(filters.employee));
    const [unit, setUnit] = useState(filters.unit === null ? '' : String(filters.unit));
    const [year, setYear] = useState(String(filters.year));
    const [mine, setMine] = useState(filters.mine);
    const [view, setView] = useState('list');

    // The table and the calendar reload by themselves when a filter changes. The balance cards and the
    // "waiting for your decision" notice are page data, so refresh just those from the server as well.
    function refreshPageData(next: { status?: string; leave_type?: string; employee?: string; unit?: string; year?: string; mine?: boolean }) {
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
            { preserveState: true, preserveScroll: true, replace: true, only: ['balances', 'awaiting_decision', 'filters'] },
        );
    }

    const params = { status, leave_type: type, employee, unit, year, mine: mine ? '1' : '' };

    return (
        <AccessShell
            title="Leave"
            description="Plan time off and see who is away. You only see the people your role's data scope, shares and cross-department rules allow."
            actions={
                <>
                    {can.manageTypes && (
                        <DropdownMenu>
                            <DropdownMenuTrigger asChild>
                                <Button variant="outline">
                                    Manage <ChevronDown />
                                </Button>
                            </DropdownMenuTrigger>
                            <DropdownMenuContent align="end" className="w-52">
                                <DropdownMenuItem onSelect={() => router.visit('/leave/types')}>
                                    <ListChecks /> Leave types
                                </DropdownMenuItem>
                                <DropdownMenuItem onSelect={() => router.visit('/leave/holidays')}>
                                    <CalendarDays /> Holidays
                                </DropdownMenuItem>
                            </DropdownMenuContent>
                        </DropdownMenu>
                    )}
                    {can.request && (
                        <Button asChild>
                            <Link href="/leave/create">
                                <Plus /> Request leave
                            </Link>
                        </Button>
                    )}
                </>
            }
        >
            {awaiting_decision !== null && awaiting_decision > 0 && (
                <div className="flex flex-wrap items-center justify-between gap-3 rounded-xl bg-brand-amber-soft px-4 py-3 text-sm text-brand-amber-ink">
                    <span className="font-medium">
                        {awaiting_decision} {awaiting_decision === 1 ? 'request is' : 'requests are'} waiting for your decision.
                    </span>
                    <Button
                        size="sm"
                        variant="outline"
                        className="bg-card"
                        onClick={() => {
                            setStatus('pending');
                            setView('list');
                            refreshPageData({ status: 'pending' });
                        }}
                    >
                        Review now
                    </Button>
                </div>
            )}

            {balances.employee !== null && (
                <section aria-label="Leave balance">
                    <div className="mb-3 flex flex-wrap items-baseline justify-between gap-2">
                        <h2 className="text-base font-bold tracking-tight">
                            Leave balance {balances.year}: {balances.employee.name}
                        </h2>
                        <p className="text-xs text-muted-foreground">Allowance minus approved and pending days, in working days.</p>
                    </div>

                    {balances.items.length === 0 ? (
                        <p className="rounded-2xl border border-border bg-card p-6 text-sm text-muted-foreground">No leave types are set up yet.</p>
                    ) : (
                        <div className="grid gap-4 sm:grid-cols-2 xl:grid-cols-4">
                            {balances.items.map((item) => {
                                const taken = item.used + item.pending;
                                const percent = item.entitlement ? Math.min(100, Math.round((taken / item.entitlement) * 100)) : 0;

                                return (
                                    <div key={item.leave_type_id} className="rounded-2xl border border-border bg-card p-5">
                                        <p className="text-sm font-semibold">{item.name}</p>
                                        <p className="mt-2 text-2xl font-bold tracking-tight">{item.remaining === null ? 'No limit' : `${days(item.remaining)} left`}</p>
                                        {item.entitlement !== null && <Progress value={percent} className="mt-3" aria-label={`${item.name} used`} />}
                                        <p className="mt-3 text-xs text-muted-foreground">
                                            {item.entitlement !== null && `Allowance ${days(item.entitlement)} · `}Used {days(item.used)} · Pending {days(item.pending)}
                                        </p>
                                    </div>
                                );
                            })}
                        </div>
                    )}
                </section>
            )}

            <div className="flex flex-wrap items-center gap-3">
                <FilterSelect
                    label="Status"
                    value={status}
                    onChange={(value) => {
                        setStatus(value);
                        refreshPageData({ status: value });
                    }}
                    options={options.statuses.map((item) => ({ value: item, label: item }))}
                />
                <FilterSelect
                    label="Type"
                    value={type}
                    onChange={(value) => {
                        setType(value);
                        refreshPageData({ leave_type: value });
                    }}
                    options={options.types.map((item) => ({ value: String(item.id), label: item.name }))}
                />
                <FilterSelect
                    label="Employee"
                    value={employee}
                    className="w-auto min-w-48"
                    onChange={(value) => {
                        setEmployee(value);
                        refreshPageData({ employee: value });
                    }}
                    options={options.employees.map((item) => ({ value: String(item.id), label: item.label }))}
                />
                <FilterSelect
                    label="Unit"
                    value={unit}
                    onChange={(value) => {
                        setUnit(value);
                        refreshPageData({ unit: value });
                    }}
                    options={options.units.map((item) => ({ value: String(item.id), label: item.name }))}
                />
                <Input
                    aria-label="Year"
                    type="number"
                    min={2000}
                    max={2100}
                    className="h-10 w-24"
                    value={year}
                    onChange={(event) => {
                        setYear(event.target.value);
                        refreshPageData({ year: event.target.value });
                    }}
                />
                <div className="flex items-center gap-2">
                    <Checkbox
                        id="leave-mine"
                        checked={mine}
                        onCheckedChange={(checked) => {
                            setMine(checked === true);
                            refreshPageData({ mine: checked === true });
                        }}
                    />
                    <Label htmlFor="leave-mine" className="mb-0 font-medium">
                        Only my own requests
                    </Label>
                </div>
            </div>

            <Tabs value={view} onValueChange={setView}>
                <div className="border-b border-border">
                    <TabsList aria-label="Leave views">
                        <TabsTrigger value="list">List</TabsTrigger>
                        <TabsTrigger value="calendar">Calendar</TabsTrigger>
                    </TabsList>
                </div>

                <TabsContent value="calendar">
                    <LeaveCalendar params={params} />
                </TabsContent>

                <TabsContent value="list">
                    {/* A real Yajra DataTable (search, sort, paging, filters), drawn as cards. order={null}: latest first until the user sorts. */}
                    <YajraTable
                        ajaxUrl="/leave/data"
                        columns={columns}
                        order={null}
                        variant="cards"
                        pageLength={20}
                        params={params}
                        emptyMessage="No leave requests to show."
                        searchPlaceholder="Search by employee name or number"
                    />
                </TabsContent>
            </Tabs>
        </AccessShell>
    );
}
