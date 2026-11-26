import { useMemo, useState } from 'react';
import { Link, router, usePage } from '@inertiajs/react';
import { CalendarClock, Pause, Play, Plus, RefreshCw, Repeat, Search, TrendingDown, X } from 'lucide-react';
import AccessShell from '@/components/access/access-shell';
import CalendarModeToggle from '@/components/finance/calendar-mode-toggle';
import YajraTable, { type YajraColumn } from '@/components/common/yajra-table';
import { formatFinanceDate, useCalendarMode } from '@/lib/ethiopian-calendar';
import { Badge } from '@/components/shadcn/badge';
import { Button } from '@/components/shadcn/button';
import { Card, CardContent } from '@/components/shadcn/card';
import { Input } from '@/components/shadcn/input';
import { Select, SelectContent, SelectItem, SelectTrigger, SelectValue } from '@/components/shadcn/select';

type FiscalYearOption = {
    id: number;
    name: string;
    starts_on: string;
    ends_on: string;
    is_current: boolean;
};

type FiscalPeriodOption = {
    id: number;
    fiscal_year_id: number | null;
    name: string;
    starts_on: string;
    ends_on: string;
    is_current: boolean;
};

type RecurringBillRow = {
    id: number;
    bill_number: string;
    vendor_name: string;
    vendor_reference: string | null;
    billing_cycle: 'monthly' | 'quarterly' | 'yearly';
    recurring_active: boolean;
    total: number;
    monthly_equivalent: number;
    currency: string;
    bill_date: string;
    next_bill_date: string | null;
    recurring_ends_on: string | null;
    is_due_now: boolean;
};

type PageProps = {
    summary: {
        draft_count: number;
        open_ap_total: number;
        overdue_total: number;
        paid_total: number;
    };
    due_recurring_count: number;
    fiscal_years: FiscalYearOption[];
    fiscal_periods: FiscalPeriodOption[];
    recurring_bills: RecurringBillRow[];
    status_options: { value: string; label: string }[];
    can: { create: boolean };
};

const columns: YajraColumn[] = [
    { data: 'bill_number', title: 'Bill #' },
    { data: 'vendor_name', title: 'Vendor', orderable: false, searchable: false },
    { data: 'bill_date', title: 'Bill Date' },
    { data: 'due_date', title: 'Due Date' },
    { data: 'total', title: 'Total' },
    { data: 'balance_due', title: 'Balance Due' },
    { data: 'status_badge', title: 'Status', orderable: false, searchable: false },
    { data: 'actions', title: '', orderable: false, searchable: false, className: 'text-right w-16' },
];

const CYCLE_LABELS: Record<string, string> = {
    monthly: 'Monthly',
    quarterly: 'Quarterly',
    yearly: 'Yearly',
};

const fmtMoney = (amount: number, currency = 'ETB') =>
    `${amount.toLocaleString(undefined, { minimumFractionDigits: 2, maximumFractionDigits: 2 })} ${currency}`;

export default function FinanceBillsIndex() {
    const { summary, due_recurring_count, fiscal_years, fiscal_periods, recurring_bills, status_options, can } =
        usePage<PageProps>().props;
    const [calendarMode] = useCalendarMode();

    const defaultYearId = useMemo(() => {
        const current = fiscal_years.find((y) => y.is_current);
        return current ? String(current.id) : 'all';
    }, [fiscal_years]);

    const [activeTab, setActiveTab] = useState<'all' | 'recurring'>('all');
    const [statusFilter, setStatusFilter] = useState('all');
    const [allBillsYearId, setAllBillsYearId] = useState<string>(defaultYearId);
    const [allBillsPeriodId, setAllBillsPeriodId] = useState<string>('all');
    const [generating, setGenerating] = useState(false);

    // Recurring tab filters
    const currentPeriod = useMemo(() => fiscal_periods.find((p) => p.is_current) ?? null, [fiscal_periods]);
    const [recSearch, setRecSearch] = useState('');
    const [recCycle, setRecCycle] = useState<string>('all');
    const [recYearId, setRecYearId] = useState<string>(defaultYearId);
    const [recPeriod, setRecPeriod] = useState<string>('all');
    const [recStatus, setRecStatus] = useState<string>('all');
    const [togglingId, setTogglingId] = useState<number | null>(null);

    const allBillsPeriods = useMemo(
        () =>
            allBillsYearId === 'all'
                ? fiscal_periods
                : fiscal_periods.filter((p) => String(p.fiscal_year_id) === allBillsYearId),
        [fiscal_periods, allBillsYearId],
    );

    const recPeriods = useMemo(
        () =>
            recYearId === 'all'
                ? fiscal_periods
                : fiscal_periods.filter((p) => String(p.fiscal_year_id) === recYearId),
        [fiscal_periods, recYearId],
    );

    const tableParams = useMemo((): Record<string, string> => {
        const next: Record<string, string> = {
            calendar_mode: calendarMode,
        };
        if (statusFilter !== 'all') {
            next.status = statusFilter;
        }
        if (allBillsPeriodId !== 'all') {
            next.fiscal_period_id = allBillsPeriodId;
        } else if (allBillsYearId !== 'all') {
            next.fiscal_year_id = allBillsYearId;
        }
        return next;
    }, [calendarMode, statusFilter, allBillsYearId, allBillsPeriodId]);

    const selectedRecYear = useMemo(
        () => fiscal_years.find((y) => String(y.id) === recYearId) ?? null,
        [fiscal_years, recYearId],
    );

    const selectedRecPeriod = useMemo(
        () => recPeriods.find((p) => String(p.id) === recPeriod) ?? null,
        [recPeriods, recPeriod],
    );

    const activeRecurringSummary = useMemo(() => {
        const active = recurring_bills.filter((b) => b.recurring_active);
        const monthlyBurn = active.reduce((acc, b) => acc + b.monthly_equivalent, 0);

        const targetRange = selectedRecPeriod ?? selectedRecYear ?? currentPeriod;
        const dueInPeriodTotal = active
            .filter((b) => {
                if (!b.next_bill_date) {
                    return false;
                }
                if (targetRange) {
                    return b.next_bill_date >= targetRange.starts_on && b.next_bill_date <= targetRange.ends_on;
                }
                return b.is_due_now;
            })
            .reduce((acc, b) => acc + b.total, 0);

        return {
            activeCount: active.length,
            monthlyBurn,
            dueInPeriodTotal,
            periodLabel: targetRange ? targetRange.name : 'Due Now',
        };
    }, [recurring_bills, selectedRecPeriod, selectedRecYear, currentPeriod]);

    const filteredRecurring = useMemo(() => {
        const needle = recSearch.trim().toLowerCase();

        return recurring_bills.filter((row) => {
            if (recCycle !== 'all' && row.billing_cycle !== recCycle) {
                return false;
            }
            if (recStatus === 'active' && !row.recurring_active) {
                return false;
            }
            if (recStatus === 'paused' && row.recurring_active) {
                return false;
            }
            if (recPeriod === 'due_now' && !row.is_due_now) {
                return false;
            }
            if (selectedRecPeriod) {
                if (
                    !row.next_bill_date ||
                    row.next_bill_date < selectedRecPeriod.starts_on ||
                    row.next_bill_date > selectedRecPeriod.ends_on
                ) {
                    return false;
                }
            } else if (selectedRecYear && recPeriod === 'all') {
                if (
                    !row.next_bill_date ||
                    row.next_bill_date < selectedRecYear.starts_on ||
                    row.next_bill_date > selectedRecYear.ends_on
                ) {
                    return false;
                }
            }
            if (needle !== '') {
                const haystack = `${row.bill_number} ${row.vendor_name} ${row.vendor_reference ?? ''}`.toLowerCase();
                if (!haystack.includes(needle)) {
                    return false;
                }
            }
            return true;
        });
    }, [recurring_bills, recSearch, recCycle, recStatus, recPeriod, selectedRecPeriod, selectedRecYear]);

    const hasAllBillsFilters = statusFilter !== 'all' || allBillsYearId !== defaultYearId || allBillsPeriodId !== 'all';
    const hasRecFilters =
        recSearch.trim() !== '' || recCycle !== 'all' || recYearId !== defaultYearId || recPeriod !== 'all' || recStatus !== 'all';

    function handleGenerateRecurring() {
        if (generating) {
            return;
        }
        setGenerating(true);
        router.post(
            '/finance/bills/generate-recurring',
            {},
            {
                preserveScroll: true,
                onFinish: () => setGenerating(false),
            },
        );
    }

    function handleToggleRecurring(billId: number) {
        setTogglingId(billId);
        router.post(
            `/finance/bills/${billId}/toggle-recurring`,
            {},
            {
                preserveScroll: true,
                onFinish: () => setTogglingId(null),
            },
        );
    }

    return (
        <AccessShell
            title="Vendor Bills (AP)"
            description="Record supplier bills, manage recurring overhead schedules, and track outgoing payments with WHT."
            actions={
                <div className="flex flex-wrap items-center gap-2">
                    <CalendarModeToggle />
                    {can.create && (
                        <>
                            <Button
                                type="button"
                                variant="outline"
                                disabled={generating || due_recurring_count === 0}
                                onClick={handleGenerateRecurring}
                            >
                                <RefreshCw className={generating ? 'animate-spin' : ''} />
                                Generate Due Recurring
                                {due_recurring_count > 0 && (
                                    <Badge variant="secondary" className="ml-1">
                                        {due_recurring_count}
                                    </Badge>
                                )}
                            </Button>
                            <Button asChild>
                                <Link href="/finance/bills/create">
                                    <Plus /> New Vendor Bill
                                </Link>
                            </Button>
                        </>
                    )}
                </div>
            }
        >
            {/* Top AP Summary Cards */}
            <div className="mb-5 grid gap-4 sm:grid-cols-2 lg:grid-cols-4">
                <Card>
                    <CardContent className="p-4">
                        <p className="text-[11px] font-bold tracking-[0.06em] text-muted-foreground uppercase">Draft Bills</p>
                        <p className="mt-1 font-mono text-xl font-bold">{summary.draft_count}</p>
                    </CardContent>
                </Card>
                <Card>
                    <CardContent className="p-4">
                        <p className="text-[11px] font-bold tracking-[0.06em] text-muted-foreground uppercase">Open Payables (AP)</p>
                        <p className="mt-1 font-mono text-xl font-bold text-amber-700">{fmtMoney(summary.open_ap_total)}</p>
                    </CardContent>
                </Card>
                <Card>
                    <CardContent className="p-4">
                        <p className="text-[11px] font-bold tracking-[0.06em] text-muted-foreground uppercase">Overdue Payables</p>
                        <p className="mt-1 font-mono text-xl font-bold text-destructive">{fmtMoney(summary.overdue_total)}</p>
                    </CardContent>
                </Card>
                <Card>
                    <CardContent className="p-4">
                        <p className="text-[11px] font-bold tracking-[0.06em] text-muted-foreground uppercase">Paid Total</p>
                        <p className="mt-1 font-mono text-xl font-bold text-emerald-700">{fmtMoney(summary.paid_total)}</p>
                    </CardContent>
                </Card>
            </div>

            {/* Tab Switcher */}
            <div className="mb-4 flex flex-wrap items-center gap-2 border-b border-border pb-3">
                <button
                    type="button"
                    onClick={() => setActiveTab('all')}
                    className={`inline-flex items-center gap-2 rounded-lg px-3.5 py-2 text-xs font-semibold transition-colors ${
                        activeTab === 'all'
                            ? 'bg-primary text-primary-foreground shadow-xs'
                            : 'bg-muted/50 text-muted-foreground hover:bg-muted hover:text-foreground'
                    }`}
                >
                    All Bills
                </button>
                <button
                    type="button"
                    onClick={() => setActiveTab('recurring')}
                    className={`inline-flex items-center gap-2 rounded-lg px-3.5 py-2 text-xs font-semibold transition-colors ${
                        activeTab === 'recurring'
                            ? 'bg-primary text-primary-foreground shadow-xs'
                            : 'bg-muted/50 text-muted-foreground hover:bg-muted hover:text-foreground'
                    }`}
                >
                    <Repeat className="size-3.5" />
                    Recurring Schedules
                    <Badge
                        variant="secondary"
                        className={activeTab === 'recurring' ? 'bg-white/20 text-white hover:bg-white/25' : ''}
                    >
                        {recurring_bills.length}
                    </Badge>
                </button>
            </div>

            {activeTab === 'all' ? (
                <>
                    <div className="mb-4 flex flex-wrap items-center gap-3">
                        <div className="w-48">
                            <Select value={statusFilter} onValueChange={setStatusFilter}>
                                <SelectTrigger>
                                    <SelectValue placeholder="All statuses" />
                                </SelectTrigger>
                                <SelectContent>
                                    <SelectItem value="all">All statuses</SelectItem>
                                    {status_options.map((s) => (
                                        <SelectItem key={s.value} value={s.value}>
                                            {s.label}
                                        </SelectItem>
                                    ))}
                                </SelectContent>
                            </Select>
                        </div>

                        <div className="w-48">
                            <Select
                                value={allBillsYearId}
                                onValueChange={(nextYear) => {
                                    setAllBillsYearId(nextYear);
                                    setAllBillsPeriodId('all');
                                }}
                            >
                                <SelectTrigger>
                                    <SelectValue placeholder="All fiscal years" />
                                </SelectTrigger>
                                <SelectContent>
                                    <SelectItem value="all">All fiscal years</SelectItem>
                                    {fiscal_years.map((y) => (
                                        <SelectItem key={y.id} value={String(y.id)}>
                                            {y.name}
                                            {y.is_current ? ' (Current)' : ''}
                                        </SelectItem>
                                    ))}
                                </SelectContent>
                            </Select>
                        </div>

                        <div className="w-56">
                            <Select value={allBillsPeriodId} onValueChange={setAllBillsPeriodId}>
                                <SelectTrigger>
                                    <SelectValue placeholder="All periods in year" />
                                </SelectTrigger>
                                <SelectContent>
                                    <SelectItem value="all">All periods</SelectItem>
                                    {allBillsPeriods.map((p) => (
                                        <SelectItem key={p.id} value={String(p.id)}>
                                            Due in {p.name}
                                            {p.is_current ? ' (Current)' : ''}
                                        </SelectItem>
                                    ))}
                                </SelectContent>
                            </Select>
                        </div>

                        {hasAllBillsFilters && (
                            <Button
                                type="button"
                                variant="ghost"
                                size="sm"
                                onClick={() => {
                                    setStatusFilter('all');
                                    setAllBillsYearId(defaultYearId);
                                    setAllBillsPeriodId('all');
                                }}
                            >
                                <X className="size-3.5" /> Reset
                            </Button>
                        )}
                    </div>

                    <YajraTable
                        ajaxUrl="/finance/bills/data"
                        params={tableParams}
                        columns={columns}
                        order={[2, 'desc']}
                        pageLength={25}
                        emptyMessage="No vendor bills match the current filter."
                        searchPlaceholder="Search by bill # or vendor reference..."
                    />
                </>
            ) : (
                <div className="space-y-4">
                    {/* Recurring Schedules KPI Strip */}
                    <div className="grid grid-cols-1 gap-4 sm:grid-cols-3">
                        <Card>
                            <CardContent className="flex items-center justify-between p-4">
                                <div>
                                    <p className="text-[11px] font-bold tracking-wider text-muted-foreground uppercase">
                                        Active Recurring Bills
                                    </p>
                                    <p className="mt-1 font-mono text-2xl font-black text-foreground">
                                        {activeRecurringSummary.activeCount}
                                    </p>
                                </div>
                                <div className="grid size-10 place-items-center rounded-xl bg-primary/10 text-primary">
                                    <Repeat className="size-5" />
                                </div>
                            </CardContent>
                        </Card>

                        <Card>
                            <CardContent className="flex items-center justify-between p-4">
                                <div>
                                    <p className="text-[11px] font-bold tracking-wider text-muted-foreground uppercase">
                                        Scheduled in {activeRecurringSummary.periodLabel}
                                    </p>
                                    <p className="mt-1 font-mono text-xl font-black text-amber-700">
                                        {fmtMoney(activeRecurringSummary.dueInPeriodTotal)}
                                    </p>
                                </div>
                                <div className="grid size-10 place-items-center rounded-xl bg-amber-100 text-amber-700">
                                    <CalendarClock className="size-5" />
                                </div>
                            </CardContent>
                        </Card>

                        <Card>
                            <CardContent className="flex items-center justify-between p-4">
                                <div>
                                    <p className="text-[11px] font-bold tracking-wider text-muted-foreground uppercase">
                                        Est. Monthly Fixed Cost
                                    </p>
                                    <p className="mt-1 font-mono text-xl font-black text-rose-700">
                                        {fmtMoney(activeRecurringSummary.monthlyBurn)}
                                    </p>
                                </div>
                                <div className="grid size-10 place-items-center rounded-xl bg-rose-50 text-rose-600">
                                    <TrendingDown className="size-5" />
                                </div>
                            </CardContent>
                        </Card>
                    </div>

                    {/* Recurring Filters */}
                    <div className="flex flex-wrap items-center gap-3 rounded-xl border border-border bg-card p-3 shadow-xs">
                        <div className="relative min-w-52 flex-1">
                            <Search className="pointer-events-none absolute top-1/2 left-2.5 size-3.5 -translate-y-1/2 text-muted-foreground" />
                            <Input
                                value={recSearch}
                                onChange={(e) => setRecSearch(e.target.value)}
                                placeholder="Search vendor, bill #, or reference…"
                                className="h-9 pl-8 text-xs"
                            />
                        </div>

                        <div className="w-36">
                            <Select value={recCycle} onValueChange={setRecCycle}>
                                <SelectTrigger className="h-9 text-xs">
                                    <SelectValue />
                                </SelectTrigger>
                                <SelectContent>
                                    <SelectItem value="all">All Cycles</SelectItem>
                                    <SelectItem value="monthly">Monthly</SelectItem>
                                    <SelectItem value="quarterly">Quarterly</SelectItem>
                                    <SelectItem value="yearly">Yearly</SelectItem>
                                </SelectContent>
                            </Select>
                        </div>

                        <div className="w-44">
                            <Select
                                value={recYearId}
                                onValueChange={(nextYear) => {
                                    setRecYearId(nextYear);
                                    setRecPeriod('all');
                                }}
                            >
                                <SelectTrigger className="h-9 text-xs">
                                    <SelectValue />
                                </SelectTrigger>
                                <SelectContent>
                                    <SelectItem value="all">All Fiscal Years</SelectItem>
                                    {fiscal_years.map((y) => (
                                        <SelectItem key={y.id} value={String(y.id)}>
                                            {y.name}
                                            {y.is_current ? ' (Current)' : ''}
                                        </SelectItem>
                                    ))}
                                </SelectContent>
                            </Select>
                        </div>

                        <div className="w-52">
                            <Select value={recPeriod} onValueChange={setRecPeriod}>
                                <SelectTrigger className="h-9 text-xs">
                                    <SelectValue />
                                </SelectTrigger>
                                <SelectContent>
                                    <SelectItem value="all">All Periods</SelectItem>
                                    <SelectItem value="due_now">Due Now ({due_recurring_count})</SelectItem>
                                    {recPeriods.map((p) => (
                                        <SelectItem key={p.id} value={String(p.id)}>
                                            {p.name}
                                            {p.is_current ? ' (This Period)' : ''}
                                        </SelectItem>
                                    ))}
                                </SelectContent>
                            </Select>
                        </div>

                        <div className="w-32">
                            <Select value={recStatus} onValueChange={setRecStatus}>
                                <SelectTrigger className="h-9 text-xs">
                                    <SelectValue />
                                </SelectTrigger>
                                <SelectContent>
                                    <SelectItem value="all">All</SelectItem>
                                    <SelectItem value="active">Active</SelectItem>
                                    <SelectItem value="paused">Paused</SelectItem>
                                </SelectContent>
                            </Select>
                        </div>

                        {hasRecFilters && (
                            <Button
                                type="button"
                                variant="ghost"
                                size="sm"
                                className="h-9 text-xs"
                                onClick={() => {
                                    setRecSearch('');
                                    setRecCycle('all');
                                    setRecYearId(defaultYearId);
                                    setRecPeriod('all');
                                    setRecStatus('all');
                                }}
                            >
                                <X className="size-3.5" /> Reset
                            </Button>
                        )}
                    </div>

                    {/* Recurring Bills Table */}
                    <div className="overflow-hidden rounded-xl border border-border bg-card shadow-xs">
                        {filteredRecurring.length === 0 ? (
                            <div className="px-6 py-12 text-center">
                                <p className="text-sm font-semibold text-foreground">
                                    {recurring_bills.length === 0
                                        ? 'No recurring vendor bills scheduled yet'
                                        : 'No recurring bills match your current filters'}
                                </p>
                                <p className="mt-1 text-xs text-muted-foreground">
                                    {recurring_bills.length === 0
                                        ? 'Create a Vendor Bill and set its Billing Schedule to Monthly, Quarterly, or Yearly.'
                                        : 'Try clearing or adjusting your cycle or fiscal period filter.'}
                                </p>
                            </div>
                        ) : (
                            <div className="overflow-x-auto">
                                <table className="w-full text-left text-xs">
                                    <thead className="border-b border-border bg-muted/30 text-[10px] font-bold tracking-wider text-muted-foreground uppercase">
                                        <tr>
                                            <th className="px-4 py-2.5">Template Bill</th>
                                            <th className="px-4 py-2.5">Vendor</th>
                                            <th className="px-4 py-2.5">Cycle</th>
                                            <th className="px-4 py-2.5 text-right">Amount</th>
                                            <th className="px-4 py-2.5">Next Bill Date</th>
                                            <th className="px-4 py-2.5">Status</th>
                                            {can.create && <th className="px-4 py-2.5 text-right">Actions</th>}
                                        </tr>
                                    </thead>
                                    <tbody className="divide-y divide-border bg-card">
                                        {filteredRecurring.map((row) => (
                                            <tr key={row.id} className="hover:bg-muted/20">
                                                <td className="px-4 py-3">
                                                    <Link
                                                        href={`/finance/bills/${row.id}`}
                                                        className="font-mono font-semibold text-primary hover:underline"
                                                    >
                                                        {row.bill_number}
                                                    </Link>
                                                    {row.vendor_reference && (
                                                        <div className="mt-0.5 font-mono text-[11px] text-muted-foreground">
                                                            Ref: {row.vendor_reference}
                                                        </div>
                                                    )}
                                                </td>
                                                <td className="px-4 py-3 font-medium text-foreground">{row.vendor_name}</td>
                                                <td className="px-4 py-3">
                                                    <Badge variant="outline">
                                                        {CYCLE_LABELS[row.billing_cycle] ?? row.billing_cycle}
                                                    </Badge>
                                                </td>
                                                <td className="px-4 py-3 text-right">
                                                    <div className="font-mono font-semibold text-foreground">
                                                        {fmtMoney(row.total, row.currency)}
                                                    </div>
                                                    {row.billing_cycle !== 'monthly' && (
                                                        <div className="mt-0.5 font-mono text-[11px] text-muted-foreground">
                                                            ≈ {fmtMoney(row.monthly_equivalent, row.currency)}/mo
                                                        </div>
                                                    )}
                                                </td>
                                                <td className="px-4 py-3">
                                                    <div className="flex flex-wrap items-center gap-1.5">
                                                        <span className="font-mono text-foreground">
                                                            {row.next_bill_date
                                                                ? formatFinanceDate(row.next_bill_date, calendarMode)
                                                                : '—'}
                                                        </span>
                                                        {row.is_due_now && (
                                                            <span className="inline-flex rounded-full bg-amber-100 px-2 py-0.5 text-[10px] font-bold text-amber-800">
                                                                Due Now
                                                            </span>
                                                        )}
                                                    </div>
                                                    {row.recurring_ends_on && (
                                                        <div className="mt-0.5 text-[11px] text-muted-foreground">
                                                            Ends {formatFinanceDate(row.recurring_ends_on, calendarMode)}
                                                        </div>
                                                    )}
                                                </td>
                                                <td className="px-4 py-3">
                                                    <span
                                                        className={`inline-flex h-6 items-center gap-1.5 rounded-full px-2.5 text-xs font-semibold ${
                                                            row.recurring_active
                                                                ? 'bg-emerald-50 text-emerald-700'
                                                                : 'bg-amber-50 text-amber-800'
                                                        }`}
                                                    >
                                                        <span className="size-1.5 rounded-full bg-current" />
                                                        {row.recurring_active ? 'Active' : 'Paused'}
                                                    </span>
                                                </td>
                                                {can.create && (
                                                    <td className="px-4 py-3 text-right">
                                                        <button
                                                            type="button"
                                                            title={row.recurring_active ? 'Pause schedule' : 'Resume schedule'}
                                                            aria-label={
                                                                row.recurring_active
                                                                    ? `Pause ${row.bill_number}`
                                                                    : `Resume ${row.bill_number}`
                                                            }
                                                            disabled={togglingId === row.id}
                                                            onClick={() => handleToggleRecurring(row.id)}
                                                            className={`inline-grid size-7 place-items-center rounded-lg border border-input bg-card text-muted-foreground shadow-xs transition-colors ${
                                                                row.recurring_active
                                                                    ? 'hover:bg-amber-50 hover:text-amber-700'
                                                                    : 'hover:bg-emerald-50 hover:text-emerald-700'
                                                            }`}
                                                        >
                                                            {row.recurring_active ? (
                                                                <Pause className="size-3.5" />
                                                            ) : (
                                                                <Play className="size-3.5" />
                                                            )}
                                                        </button>
                                                    </td>
                                                )}
                                            </tr>
                                        ))}
                                    </tbody>
                                </table>
                            </div>
                        )}
                    </div>
                </div>
            )}
        </AccessShell>
    );
}
