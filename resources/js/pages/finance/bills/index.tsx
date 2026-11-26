import { useMemo, useState } from 'react';
import { Link, router, usePage } from '@inertiajs/react';
import { CalendarClock, Plus, RefreshCw, Repeat, TrendingDown, X } from 'lucide-react';
import AccessShell from '@/components/access/access-shell';
import YajraTable, { type YajraColumn } from '@/components/common/yajra-table';
import CalendarModeToggle from '@/components/finance/calendar-mode-toggle';
import FinanceExportMenu from '@/components/finance/finance-export-menu';
import { useCalendarMode } from '@/lib/ethiopian-calendar';
import { Badge } from '@/components/shadcn/badge';
import { Button } from '@/components/shadcn/button';
import { Card, CardContent } from '@/components/shadcn/card';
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

type RecurringBillSummaryRow = {
    id: number;
    billing_cycle: 'monthly' | 'quarterly' | 'yearly';
    recurring_active: boolean;
    total: number;
    monthly_equivalent: number;
    next_bill_date: string | null;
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
    recurring_bills: RecurringBillSummaryRow[];
    status_options: { value: string; label: string }[];
    can: { create: boolean };
};

const allBillsColumns: YajraColumn[] = [
    { data: 'bill_number', title: 'Bill #' },
    { data: 'vendor_name', title: 'Vendor', orderable: false, searchable: false },
    { data: 'bill_date', title: 'Bill Date' },
    { data: 'due_date', title: 'Due Date' },
    { data: 'total', title: 'Total' },
    { data: 'balance_due', title: 'Balance Due' },
    { data: 'status_badge', title: 'Status', orderable: false, searchable: false },
    { data: 'actions', title: '', orderable: false, searchable: false, className: 'text-right w-16' },
];

const recurringColumns: YajraColumn[] = [
    { data: 'bill_number', title: 'Template Bill' },
    { data: 'vendor_name', title: 'Vendor', orderable: false, searchable: false },
    { data: 'billing_cycle', title: 'Cycle' },
    { data: 'total', title: 'Amount' },
    { data: 'next_bill_date', title: 'Next Bill Date' },
    { data: 'recurring_status', title: 'Status', orderable: false, searchable: false },
    { data: 'actions', title: '', orderable: false, searchable: false, className: 'text-right w-20' },
];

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
    const [reloadKey, setReloadKey] = useState(0);

    // Recurring tab filters
    const currentPeriod = useMemo(() => fiscal_periods.find((p) => p.is_current) ?? null, [fiscal_periods]);
    const [recCycle, setRecCycle] = useState<string>('all');
    const [recYearId, setRecYearId] = useState<string>(defaultYearId);
    const [recPeriod, setRecPeriod] = useState<string>('all');
    const [recStatus, setRecStatus] = useState<string>('all');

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

    const recurringTableParams = useMemo((): Record<string, string> => {
        const next: Record<string, string> = {
            calendar_mode: calendarMode,
        };
        if (recCycle !== 'all') {
            next.billing_cycle = recCycle;
        }
        if (recStatus !== 'all') {
            next.recurring_status = recStatus;
        }
        if (recPeriod !== 'all') {
            next.recurring_period = recPeriod;
        }
        if (recYearId !== 'all') {
            next.fiscal_year_id = recYearId;
        }
        return next;
    }, [calendarMode, recCycle, recStatus, recPeriod, recYearId]);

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

    const hasAllBillsFilters = statusFilter !== 'all' || allBillsYearId !== defaultYearId || allBillsPeriodId !== 'all';
    const hasRecFilters = recCycle !== 'all' || recYearId !== defaultYearId || recPeriod !== 'all' || recStatus !== 'all';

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
                onSuccess: () => setReloadKey((k) => k + 1),
                onFinish: () => setGenerating(false),
            },
        );
    }

    function handleExportAll(format: 'csv' | 'xlsx') {
        const exportParams = new URLSearchParams({ format, ...tableParams });
        window.location.href = `/finance/bills/export?${exportParams.toString()}`;
    }

    function handleExportRecurring(format: 'csv' | 'xlsx') {
        const exportParams = new URLSearchParams({ format, ...recurringTableParams });
        window.location.href = `/finance/bills/recurring-export?${exportParams.toString()}`;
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
                <YajraTable
                    key="bills-all-table"
                    ajaxUrl="/finance/bills/data"
                    params={tableParams}
                    reloadKey={reloadKey}
                    columns={allBillsColumns}
                    order={[2, 'desc']}
                    pageLength={25}
                    emptyMessage="No vendor bills match the current filter."
                    searchPlaceholder="Search by bill # or vendor reference..."
                    toolbar={
                        <div className="flex flex-wrap items-center gap-2">
                            <div className="w-40">
                                <Select value={statusFilter} onValueChange={setStatusFilter}>
                                    <SelectTrigger className="h-10 text-xs">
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

                            <div className="w-44">
                                <Select
                                    value={allBillsYearId}
                                    onValueChange={(nextYear) => {
                                        setAllBillsYearId(nextYear);
                                        setAllBillsPeriodId('all');
                                    }}
                                >
                                    <SelectTrigger className="h-10 text-xs">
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

                            <div className="w-52">
                                <Select value={allBillsPeriodId} onValueChange={setAllBillsPeriodId}>
                                    <SelectTrigger className="h-10 text-xs">
                                        <SelectValue placeholder="All periods" />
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
                                    className="h-10 text-xs"
                                    onClick={() => {
                                        setStatusFilter('all');
                                        setAllBillsYearId(defaultYearId);
                                        setAllBillsPeriodId('all');
                                    }}
                                >
                                    <X className="size-3.5" /> Reset
                                </Button>
                            )}

                            <FinanceExportMenu onExport={handleExportAll} />
                        </div>
                    }
                />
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

                    <YajraTable
                        key="bills-recurring-table"
                        ajaxUrl="/finance/bills/recurring-data"
                        params={recurringTableParams}
                        reloadKey={reloadKey}
                        columns={recurringColumns}
                        order={[4, 'asc']}
                        pageLength={25}
                        emptyMessage="No recurring vendor bills match your current filters."
                        searchPlaceholder="Search by bill # or vendor reference..."
                        toolbar={
                            <div className="flex flex-wrap items-center gap-2">
                                <div className="w-36">
                                    <Select value={recCycle} onValueChange={setRecCycle}>
                                        <SelectTrigger className="h-10 text-xs">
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

                                <div className="w-40">
                                    <Select
                                        value={recYearId}
                                        onValueChange={(nextYear) => {
                                            setRecYearId(nextYear);
                                            setRecPeriod('all');
                                        }}
                                    >
                                        <SelectTrigger className="h-10 text-xs">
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

                                <div className="w-48">
                                    <Select value={recPeriod} onValueChange={setRecPeriod}>
                                        <SelectTrigger className="h-10 text-xs">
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

                                <div className="w-28">
                                    <Select value={recStatus} onValueChange={setRecStatus}>
                                        <SelectTrigger className="h-10 text-xs">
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
                                        className="h-10 text-xs"
                                        onClick={() => {
                                            setRecCycle('all');
                                            setRecYearId(defaultYearId);
                                            setRecPeriod('all');
                                            setRecStatus('all');
                                        }}
                                    >
                                        <X className="size-3.5" /> Reset
                                    </Button>
                                )}

                                <FinanceExportMenu onExport={handleExportRecurring} />
                            </div>
                        }
                        onAction={(action, dataset) => {
                            const id = Number(dataset.id);
                            if (!id) {
                                return;
                            }
                            if (action === 'activate' || action === 'deactivate') {
                                router.post(
                                    `/finance/bills/${id}/toggle-recurring`,
                                    {},
                                    { preserveScroll: true, onSuccess: () => setReloadKey((k) => k + 1) },
                                );
                            }
                        }}
                    />
                </div>
            )}
        </AccessShell>
    );
}
