import { Link, router, usePage } from '@inertiajs/react';
import { BookOpen, CheckCircle2, Filter, Scale, TriangleAlert } from 'lucide-react';
import { useMemo, useState } from 'react';
import AccessShell from '@/components/access/access-shell';
import CalendarModeToggle from '@/components/finance/calendar-mode-toggle';
import FinanceExportMenu from '@/components/finance/finance-export-menu';
import { getCalendarMode } from '@/lib/ethiopian-calendar';
import FinanceDateInput from '@/components/finance/finance-date-input';
import { SearchableSelect } from '@/components/common/searchable-select';
import YajraTable, { type YajraColumn } from '@/components/common/yajra-table';
import { Badge } from '@/components/shadcn/badge';
import { Button } from '@/components/shadcn/button';
import { Card, CardContent, CardHeader, CardTitle } from '@/components/shadcn/card';
import { Input } from '@/components/shadcn/input';
import { Select, SelectContent, SelectItem, SelectTrigger, SelectValue } from '@/components/shadcn/select';
import { Tabs, TabsContent, TabsList, TabsTrigger } from '@/components/shadcn/tabs';

type Option = { id: string; label: string };
type SourceOption = { value: string; label: string };

type TrialBalanceRow = {
    account_id: number;
    code: string;
    name: string;
    type: string;
    type_label: string;
    total_debit: number;
    total_credit: number;
    debit_balance: number;
    credit_balance: number;
    net_balance: number;
};

type ArAgingCustomer = {
    customer_id: number;
    customer_name: string;
    invoice_count: number;
    current: number;
    days_1_30: number;
    days_31_60: number;
    days_61_90: number;
    days_90_plus: number;
    total_outstanding: number;
};

type ApAgingVendor = {
    vendor_id: number;
    vendor_name: string;
    bill_count: number;
    current: number;
    days_1_30: number;
    days_31_60: number;
    days_61_90: number;
    days_90_plus: number;
    total_outstanding: number;
};

type BudgetVsActualRow = {
    cost_center_id: number;
    code: string;
    name: string;
    scope_label: string | null;
    manager_name: string | null;
    currency: string;
    annual_budget: number | null;
    actual_expense: number;
    actual_revenue: number;
    remaining_budget: number | null;
    utilization_pct: number | null;
    status: string;
};

type PageProps = {
    summary: {
        posted_entries_count: number;
        total_debits: number;
        total_credits: number;
        is_balanced: boolean;
        open_ar_total: number;
        pending_expenses_total: number;
    };
    trial_balance: {
        rows: TrialBalanceRow[];
        total_debit: number;
        total_credit: number;
        total_debit_balance: number;
        total_credit_balance: number;
        is_balanced: boolean;
    };
    ar_aging: {
        as_of: string;
        totals: {
            open_invoice_count: number;
            current: number;
            days_1_30: number;
            days_31_60: number;
            days_61_90: number;
            days_90_plus: number;
            total_outstanding: number;
        };
        customers: ArAgingCustomer[];
    };
    ap_aging: {
        as_of: string;
        totals: {
            open_bill_count: number;
            current: number;
            days_1_30: number;
            days_31_60: number;
            days_61_90: number;
            days_90_plus: number;
            total_outstanding: number;
        };
        vendors: ApAgingVendor[];
    };
    budget_vs_actual: {
        rows: BudgetVsActualRow[];
        total_budget: number;
        total_expense: number;
        total_revenue: number;
        over_budget_count: number;
    };
    filters: {
        fiscal_period_id: string;
        from_date: string;
        to_date: string;
        budget_scope?: 'year' | 'period';
    };
    fiscal_periods: Option[];
    accounts: Option[];
    source_options: SourceOption[];
};

const COLUMNS: YajraColumn[] = [
    { data: 'entry_number', title: 'Entry #' },
    { data: 'entry_date', title: 'Date' },
    { data: 'description', title: 'Description' },
    { data: 'source_badge', title: 'Source', orderable: false, searchable: false },
    { data: 'fiscal_period', title: 'Period', orderable: false, searchable: false },
    { data: 'total_debit', title: 'Debit', className: 'text-right' },
    { data: 'total_credit', title: 'Credit', className: 'text-right' },
    { data: 'posted_by', title: 'Posted By', orderable: false, searchable: false },
    { data: 'actions', title: '', orderable: false, searchable: false, className: 'text-right w-16' },
];

const fmt = (amount: number) =>
    amount.toLocaleString(undefined, { minimumFractionDigits: 2, maximumFractionDigits: 2 });

const fmtEtb = (amount: number) => `${fmt(amount)} ETB`;

export default function FinanceJournalsIndex() {
    const { summary, trial_balance, ar_aging, ap_aging, budget_vs_actual, filters, fiscal_periods, accounts, source_options } =
        usePage<PageProps>().props;

    const [fiscalPeriodId, setFiscalPeriodId] = useState(filters.fiscal_period_id);
    const [fromDate, setFromDate] = useState(filters.from_date);
    const [toDate, setToDate] = useState(filters.to_date);
    const [accountId, setAccountId] = useState('');
    const [sourceFilter, setSourceFilter] = useState('all');

    const periodOptions = useMemo(
        () => [{ value: '', label: 'All fiscal periods' }, ...fiscal_periods.map((p) => ({ value: p.id, label: p.label }))],
        [fiscal_periods],
    );

    const accountOptions = useMemo(
        () => [{ value: '', label: 'All accounts' }, ...accounts.map((a) => ({ value: a.id, label: a.label }))],
        [accounts],
    );

    const tableParams = useMemo((): Record<string, string> => {
        const next: Record<string, string> = {};
        if (fiscalPeriodId) {
            next.fiscal_period_id = fiscalPeriodId;
        }
        if (accountId) {
            next.account_id = accountId;
        }
        if (sourceFilter !== 'all') {
            next.source = sourceFilter;
        }
        if (fromDate) {
            next.from_date = fromDate;
        }
        if (toDate) {
            next.to_date = toDate;
        }
        return next;
    }, [fiscalPeriodId, accountId, sourceFilter, fromDate, toDate]);

    const [budgetScope, setBudgetScope] = useState<'year' | 'period'>(filters.budget_scope ?? 'year');

    function applyReportFilters(nextScope?: 'year' | 'period') {
        const effectiveScope = nextScope ?? budgetScope;
        const query: Record<string, string> = {};
        if (fiscalPeriodId) {
            query.fiscal_period_id = fiscalPeriodId;
        }
        if (fromDate) {
            query.from_date = fromDate;
        }
        if (toDate) {
            query.to_date = toDate;
        }
        if (effectiveScope === 'period') {
            query.budget_scope = 'period';
        }
        router.get('/finance/journals', query, { preserveState: true, preserveScroll: true });
    }

    function handleBudgetScopeChange(nextScope: 'year' | 'period') {
        setBudgetScope(nextScope);
        applyReportFilters(nextScope);
    }

    function resetFilters() {
        setFiscalPeriodId('');
        setFromDate('');
        setToDate('');
        setAccountId('');
        setSourceFilter('all');
        router.get('/finance/journals', {}, { preserveState: true, preserveScroll: true });
    }

    function handleExport(format: 'csv' | 'xlsx') {
        const exportParams = new URLSearchParams({
            format,
            calendar_mode: getCalendarMode(),
            ...(fiscalPeriodId ? { fiscal_period_id: fiscalPeriodId } : {}),
            ...(fromDate ? { from_date: fromDate } : {}),
            ...(toDate ? { to_date: toDate } : {}),
            ...(accountId ? { account_id: accountId } : {}),
            ...(sourceFilter && sourceFilter !== 'all' ? { source: sourceFilter } : {}),
        });
        window.location.href = `/finance/journals/export?${exportParams.toString()}`;
    }

    return (
        <AccessShell
            title="General Ledger & Financial Reports"
            description="Read-only double-entry journal register, live Trial Balance, and Accounts Receivable aging summary."
            actions={<CalendarModeToggle />}
        >
            <div className="mb-5 grid gap-4 sm:grid-cols-2 lg:grid-cols-4">
                <Card>
                    <CardContent className="p-4">
                        <p className="text-[11px] font-bold tracking-[0.06em] text-muted-foreground uppercase">Posted Journals</p>
                        <p className="mt-1 font-mono text-xl font-bold">{summary.posted_entries_count}</p>
                        <div className="mt-1 flex items-center gap-1.5 text-xs">
                            {summary.is_balanced ? (
                                <>
                                    <CheckCircle2 className="size-3.5 text-emerald-600" />
                                    <span className="text-emerald-700">Ledger balanced</span>
                                </>
                            ) : (
                                <>
                                    <TriangleAlert className="size-3.5 text-destructive" />
                                    <span className="text-destructive">Out of balance</span>
                                </>
                            )}
                        </div>
                    </CardContent>
                </Card>

                <Card>
                    <CardContent className="p-4">
                        <p className="text-[11px] font-bold tracking-[0.06em] text-muted-foreground uppercase">Total Debits / Credits</p>
                        <p className="mt-1 font-mono text-xl font-bold">{fmtEtb(summary.total_debits)}</p>
                        <p className="mt-0.5 font-mono text-xs text-muted-foreground">Credits: {fmtEtb(summary.total_credits)}</p>
                    </CardContent>
                </Card>

                <Card>
                    <CardContent className="p-4">
                        <p className="text-[11px] font-bold tracking-[0.06em] text-muted-foreground uppercase">Open Receivables (AR)</p>
                        <p className="mt-1 font-mono text-xl font-bold text-primary">{fmtEtb(summary.open_ar_total)}</p>
                        <p className="mt-0.5 text-xs text-muted-foreground">
                            {ar_aging.totals.open_invoice_count} open invoice(s)
                        </p>
                    </CardContent>
                </Card>

                <Card>
                    <CardContent className="p-4">
                        <p className="text-[11px] font-bold tracking-[0.06em] text-muted-foreground uppercase">Pending Expenses</p>
                        <p className="mt-1 font-mono text-xl font-bold text-amber-700">{fmtEtb(summary.pending_expenses_total)}</p>
                        <p className="mt-0.5 text-xs text-muted-foreground">Submitted &amp; approved unpaid</p>
                    </CardContent>
                </Card>
            </div>

            <Card className="mb-5">
                <CardContent className="flex flex-wrap items-end gap-3 p-4">
                    <div className="min-w-[220px] flex-1">
                        <label className="mb-1 block text-xs font-semibold text-muted-foreground">Fiscal Period</label>
                        <SearchableSelect
                            value={fiscalPeriodId}
                            onChange={setFiscalPeriodId}
                            options={periodOptions}
                            placeholder="All fiscal periods"
                            searchPlaceholder="Search fiscal periods..."
                        />
                    </div>
                    <div className="w-52">
                        <label className="mb-1 block text-xs font-semibold text-muted-foreground">From Date</label>
                        <FinanceDateInput value={fromDate} onChange={setFromDate} placeholder="From date" clearable />
                    </div>
                    <div className="w-52">
                        <label className="mb-1 block text-xs font-semibold text-muted-foreground">To Date</label>
                        <FinanceDateInput value={toDate} onChange={setToDate} placeholder="To date" clearable />
                    </div>
                    <div className="flex items-center gap-2">
                        <Button type="button" onClick={() => applyReportFilters()}>
                            <Filter /> Apply Period / Dates
                        </Button>
                        {(fiscalPeriodId || fromDate || toDate || accountId || sourceFilter !== 'all') && (
                            <Button type="button" variant="outline" onClick={resetFilters}>
                                Reset
                            </Button>
                        )}
                    </div>
                </CardContent>
            </Card>

            <Tabs defaultValue="journals">
                <div className="border-b">
                    <TabsList>
                        <TabsTrigger value="journals">
                            <BookOpen className="mr-2 size-4" />
                            Journal Entries
                        </TabsTrigger>
                        <TabsTrigger value="trial-balance">
                            <Scale className="mr-2 size-4" />
                            Trial Balance ({trial_balance.rows.length})
                        </TabsTrigger>
                        <TabsTrigger value="ar-aging">
                            AR Aging ({ar_aging.totals.open_invoice_count})
                        </TabsTrigger>
                        <TabsTrigger value="ap-aging">
                            AP Aging ({ap_aging.totals.open_bill_count})
                        </TabsTrigger>
                        <TabsTrigger value="budget-vs-actual">
                            Budget vs. Actual ({budget_vs_actual.rows.length})
                        </TabsTrigger>
                    </TabsList>
                </div>

                <TabsContent value="journals">
                    <div className="flex flex-wrap items-center gap-2">
                        <div className="w-60">
                            <SearchableSelect
                                value={accountId}
                                onChange={setAccountId}
                                options={accountOptions}
                                placeholder="Filter by account..."
                                searchPlaceholder="Search accounts..."
                            />
                        </div>
                        <Select value={sourceFilter} onValueChange={setSourceFilter}>
                            <SelectTrigger className="w-44">
                                <SelectValue placeholder="All sources" />
                            </SelectTrigger>
                            <SelectContent>
                                {source_options.map((opt) => (
                                    <SelectItem key={opt.value} value={opt.value}>
                                        {opt.label}
                                    </SelectItem>
                                ))}
                            </SelectContent>
                        </Select>
                    </div>
                    <YajraTable
                        ajaxUrl="/finance/journals/data"
                        params={tableParams}
                        columns={COLUMNS}
                        order={[1, 'desc']}
                        pageLength={25}
                        toolbar={<FinanceExportMenu onExport={handleExport} />}
                        emptyMessage="No posted journal entries match the selected filters."
                        searchPlaceholder="Search entry #, description..."
                    />
                </TabsContent>

                <TabsContent value="trial-balance">
                    <Card>
                        <CardHeader className="flex flex-row items-center justify-between space-y-0">
                            <CardTitle className="text-base">Trial Balance</CardTitle>
                            <Badge variant={trial_balance.is_balanced ? 'default' : 'destructive'}>
                                {trial_balance.is_balanced ? 'Balanced' : 'Unbalanced'}
                            </Badge>
                        </CardHeader>
                        <CardContent className="p-0">
                            {trial_balance.rows.length === 0 ? (
                                <p className="p-6 text-sm text-muted-foreground">
                                    No posted journal entries match the selected period or date range.
                                </p>
                            ) : (
                                <div className="overflow-x-auto">
                                    <table className="w-full text-sm">
                                        <thead className="border-y bg-muted/40 text-left text-xs uppercase text-muted-foreground">
                                            <tr>
                                                <th className="px-4 py-2.5">Code</th>
                                                <th className="px-4 py-2.5">Account</th>
                                                <th className="px-4 py-2.5">Type</th>
                                                <th className="px-4 py-2.5 text-right">Total Debit</th>
                                                <th className="px-4 py-2.5 text-right">Total Credit</th>
                                                <th className="px-4 py-2.5 text-right">Debit Balance</th>
                                                <th className="px-4 py-2.5 text-right">Credit Balance</th>
                                            </tr>
                                        </thead>
                                        <tbody className="divide-y">
                                            {trial_balance.rows.map((row) => (
                                                <tr key={row.account_id} className="hover:bg-muted/30">
                                                    <td className="px-4 py-2.5 font-mono text-xs font-semibold">{row.code}</td>
                                                    <td className="px-4 py-2.5 font-medium">{row.name}</td>
                                                    <td className="px-4 py-2.5">
                                                        <Badge variant="outline">{row.type_label}</Badge>
                                                    </td>
                                                    <td className="px-4 py-2.5 text-right font-mono text-xs">{fmt(row.total_debit)}</td>
                                                    <td className="px-4 py-2.5 text-right font-mono text-xs">{fmt(row.total_credit)}</td>
                                                    <td className="px-4 py-2.5 text-right font-mono text-xs font-semibold">
                                                        {row.debit_balance > 0 ? fmt(row.debit_balance) : '—'}
                                                    </td>
                                                    <td className="px-4 py-2.5 text-right font-mono text-xs font-semibold">
                                                        {row.credit_balance > 0 ? fmt(row.credit_balance) : '—'}
                                                    </td>
                                                </tr>
                                            ))}
                                        </tbody>
                                        <tfoot className="border-t bg-muted/40 font-mono text-xs font-bold">
                                            <tr>
                                                <td colSpan={3} className="px-4 py-3 font-sans text-sm">
                                                    Totals (ETB)
                                                </td>
                                                <td className="px-4 py-3 text-right">{fmt(trial_balance.total_debit)}</td>
                                                <td className="px-4 py-3 text-right">{fmt(trial_balance.total_credit)}</td>
                                                <td className="px-4 py-3 text-right">{fmt(trial_balance.total_debit_balance)}</td>
                                                <td className="px-4 py-3 text-right">{fmt(trial_balance.total_credit_balance)}</td>
                                            </tr>
                                        </tfoot>
                                    </table>
                                </div>
                            )}
                        </CardContent>
                    </Card>
                </TabsContent>

                <TabsContent value="ar-aging">
                    <div className="grid gap-3 sm:grid-cols-2 lg:grid-cols-5">
                        <Card>
                            <CardContent className="p-4">
                                <p className="text-[11px] font-bold tracking-[0.06em] text-muted-foreground uppercase">Current (Not Due)</p>
                                <p className="mt-1 font-mono text-lg font-bold text-emerald-700">{fmtEtb(ar_aging.totals.current)}</p>
                            </CardContent>
                        </Card>
                        <Card>
                            <CardContent className="p-4">
                                <p className="text-[11px] font-bold tracking-[0.06em] text-muted-foreground uppercase">1–30 Days</p>
                                <p className="mt-1 font-mono text-lg font-bold">{fmtEtb(ar_aging.totals.days_1_30)}</p>
                            </CardContent>
                        </Card>
                        <Card>
                            <CardContent className="p-4">
                                <p className="text-[11px] font-bold tracking-[0.06em] text-muted-foreground uppercase">31–60 Days</p>
                                <p className="mt-1 font-mono text-lg font-bold text-amber-700">{fmtEtb(ar_aging.totals.days_31_60)}</p>
                            </CardContent>
                        </Card>
                        <Card>
                            <CardContent className="p-4">
                                <p className="text-[11px] font-bold tracking-[0.06em] text-muted-foreground uppercase">61–90 Days</p>
                                <p className="mt-1 font-mono text-lg font-bold text-orange-700">{fmtEtb(ar_aging.totals.days_61_90)}</p>
                            </CardContent>
                        </Card>
                        <Card>
                            <CardContent className="p-4">
                                <p className="text-[11px] font-bold tracking-[0.06em] text-muted-foreground uppercase">90+ Days</p>
                                <p className="mt-1 font-mono text-lg font-bold text-destructive">{fmtEtb(ar_aging.totals.days_90_plus)}</p>
                            </CardContent>
                        </Card>
                    </div>

                    <Card>
                        <CardHeader className="flex flex-row items-center justify-between space-y-0">
                            <CardTitle className="text-base">Receivables Aging by Customer (as of {ar_aging.as_of})</CardTitle>
                            <Button variant="outline" size="sm" asChild>
                                <Link href="/finance/invoices">View All Invoices</Link>
                            </Button>
                        </CardHeader>
                        <CardContent className="p-0">
                            {ar_aging.customers.length === 0 ? (
                                <p className="p-6 text-sm text-muted-foreground">No open customer receivables.</p>
                            ) : (
                                <div className="overflow-x-auto">
                                    <table className="w-full text-sm">
                                        <thead className="border-y bg-muted/40 text-left text-xs uppercase text-muted-foreground">
                                            <tr>
                                                <th className="px-4 py-2.5">Customer</th>
                                                <th className="px-4 py-2.5 text-center">Invoices</th>
                                                <th className="px-4 py-2.5 text-right">Current</th>
                                                <th className="px-4 py-2.5 text-right">1–30 d</th>
                                                <th className="px-4 py-2.5 text-right">31–60 d</th>
                                                <th className="px-4 py-2.5 text-right">61–90 d</th>
                                                <th className="px-4 py-2.5 text-right">90+ d</th>
                                                <th className="px-4 py-2.5 text-right">Total Due</th>
                                            </tr>
                                        </thead>
                                        <tbody className="divide-y">
                                            {ar_aging.customers.map((row) => (
                                                <tr key={row.customer_id} className="hover:bg-muted/30">
                                                    <td className="px-4 py-2.5 font-medium">{row.customer_name}</td>
                                                    <td className="px-4 py-2.5 text-center font-mono text-xs">{row.invoice_count}</td>
                                                    <td className="px-4 py-2.5 text-right font-mono text-xs">{fmt(row.current)}</td>
                                                    <td className="px-4 py-2.5 text-right font-mono text-xs">{fmt(row.days_1_30)}</td>
                                                    <td className="px-4 py-2.5 text-right font-mono text-xs">{fmt(row.days_31_60)}</td>
                                                    <td className="px-4 py-2.5 text-right font-mono text-xs">{fmt(row.days_61_90)}</td>
                                                    <td className="px-4 py-2.5 text-right font-mono text-xs">{fmt(row.days_90_plus)}</td>
                                                    <td className="px-4 py-2.5 text-right font-mono text-xs font-bold">
                                                        {fmtEtb(row.total_outstanding)}
                                                    </td>
                                                </tr>
                                            ))}
                                        </tbody>
                                        <tfoot className="border-t bg-muted/40 font-mono text-xs font-bold">
                                            <tr>
                                                <td className="px-4 py-3 font-sans text-sm">Totals</td>
                                                <td className="px-4 py-3 text-center">{ar_aging.totals.open_invoice_count}</td>
                                                <td className="px-4 py-3 text-right">{fmt(ar_aging.totals.current)}</td>
                                                <td className="px-4 py-3 text-right">{fmt(ar_aging.totals.days_1_30)}</td>
                                                <td className="px-4 py-3 text-right">{fmt(ar_aging.totals.days_31_60)}</td>
                                                <td className="px-4 py-3 text-right">{fmt(ar_aging.totals.days_61_90)}</td>
                                                <td className="px-4 py-3 text-right">{fmt(ar_aging.totals.days_90_plus)}</td>
                                                <td className="px-4 py-3 text-right">{fmtEtb(ar_aging.totals.total_outstanding)}</td>
                                            </tr>
                                        </tfoot>
                                    </table>
                                </div>
                            )}
                        </CardContent>
                    </Card>
                </TabsContent>

                <TabsContent value="ap-aging">
                    <div className="grid gap-3 sm:grid-cols-2 lg:grid-cols-5">
                        <Card>
                            <CardContent className="p-4">
                                <p className="text-[11px] font-bold tracking-[0.06em] text-muted-foreground uppercase">Current (Not Due)</p>
                                <p className="mt-1 font-mono text-lg font-bold text-emerald-700">{fmtEtb(ap_aging.totals.current)}</p>
                            </CardContent>
                        </Card>
                        <Card>
                            <CardContent className="p-4">
                                <p className="text-[11px] font-bold tracking-[0.06em] text-muted-foreground uppercase">1–30 Days</p>
                                <p className="mt-1 font-mono text-lg font-bold">{fmtEtb(ap_aging.totals.days_1_30)}</p>
                            </CardContent>
                        </Card>
                        <Card>
                            <CardContent className="p-4">
                                <p className="text-[11px] font-bold tracking-[0.06em] text-muted-foreground uppercase">31–60 Days</p>
                                <p className="mt-1 font-mono text-lg font-bold text-amber-700">{fmtEtb(ap_aging.totals.days_31_60)}</p>
                            </CardContent>
                        </Card>
                        <Card>
                            <CardContent className="p-4">
                                <p className="text-[11px] font-bold tracking-[0.06em] text-muted-foreground uppercase">61–90 Days</p>
                                <p className="mt-1 font-mono text-lg font-bold text-orange-700">{fmtEtb(ap_aging.totals.days_61_90)}</p>
                            </CardContent>
                        </Card>
                        <Card>
                            <CardContent className="p-4">
                                <p className="text-[11px] font-bold tracking-[0.06em] text-muted-foreground uppercase">90+ Days</p>
                                <p className="mt-1 font-mono text-lg font-bold text-destructive">{fmtEtb(ap_aging.totals.days_90_plus)}</p>
                            </CardContent>
                        </Card>
                    </div>

                    <Card>
                        <CardHeader className="flex flex-row items-center justify-between space-y-0">
                            <CardTitle className="text-base">Payables Aging by Vendor (as of {ap_aging.as_of})</CardTitle>
                            <Button variant="outline" size="sm" asChild>
                                <Link href="/finance/bills">View All Vendor Bills</Link>
                            </Button>
                        </CardHeader>
                        <CardContent className="p-0">
                            {ap_aging.vendors.length === 0 ? (
                                <p className="p-6 text-sm text-muted-foreground">No open vendor payables.</p>
                            ) : (
                                <div className="overflow-x-auto">
                                    <table className="w-full text-sm">
                                        <thead className="border-y bg-muted/40 text-left text-xs uppercase text-muted-foreground">
                                            <tr>
                                                <th className="px-4 py-2.5">Vendor</th>
                                                <th className="px-4 py-2.5 text-center">Bills</th>
                                                <th className="px-4 py-2.5 text-right">Current</th>
                                                <th className="px-4 py-2.5 text-right">1–30 d</th>
                                                <th className="px-4 py-2.5 text-right">31–60 d</th>
                                                <th className="px-4 py-2.5 text-right">61–90 d</th>
                                                <th className="px-4 py-2.5 text-right">90+ d</th>
                                                <th className="px-4 py-2.5 text-right">Total Due</th>
                                            </tr>
                                        </thead>
                                        <tbody className="divide-y">
                                            {ap_aging.vendors.map((row) => (
                                                <tr key={row.vendor_id} className="hover:bg-muted/30">
                                                    <td className="px-4 py-2.5 font-medium">{row.vendor_name}</td>
                                                    <td className="px-4 py-2.5 text-center font-mono text-xs">{row.bill_count}</td>
                                                    <td className="px-4 py-2.5 text-right font-mono text-xs">{fmt(row.current)}</td>
                                                    <td className="px-4 py-2.5 text-right font-mono text-xs">{fmt(row.days_1_30)}</td>
                                                    <td className="px-4 py-2.5 text-right font-mono text-xs">{fmt(row.days_31_60)}</td>
                                                    <td className="px-4 py-2.5 text-right font-mono text-xs">{fmt(row.days_61_90)}</td>
                                                    <td className="px-4 py-2.5 text-right font-mono text-xs">{fmt(row.days_90_plus)}</td>
                                                    <td className="px-4 py-2.5 text-right font-mono text-xs font-bold">
                                                        {fmtEtb(row.total_outstanding)}
                                                    </td>
                                                </tr>
                                            ))}
                                        </tbody>
                                        <tfoot className="border-t bg-muted/40 font-mono text-xs font-bold">
                                            <tr>
                                                <td className="px-4 py-3 font-sans text-sm">Totals</td>
                                                <td className="px-4 py-3 text-center">{ap_aging.totals.open_bill_count}</td>
                                                <td className="px-4 py-3 text-right">{fmt(ap_aging.totals.current)}</td>
                                                <td className="px-4 py-3 text-right">{fmt(ap_aging.totals.days_1_30)}</td>
                                                <td className="px-4 py-3 text-right">{fmt(ap_aging.totals.days_31_60)}</td>
                                                <td className="px-4 py-3 text-right">{fmt(ap_aging.totals.days_61_90)}</td>
                                                <td className="px-4 py-3 text-right">{fmt(ap_aging.totals.days_90_plus)}</td>
                                                <td className="px-4 py-3 text-right">{fmtEtb(ap_aging.totals.total_outstanding)}</td>
                                            </tr>
                                        </tfoot>
                                    </table>
                                </div>
                            )}
                        </CardContent>
                    </Card>
                </TabsContent>

                <TabsContent value="budget-vs-actual">
                    <div className="grid gap-4 sm:grid-cols-2 lg:grid-cols-4">
                        <Card>
                            <CardContent className="p-4">
                                <p className="text-[11px] font-bold tracking-[0.06em] text-muted-foreground uppercase">Total Annual Budget</p>
                                <p className="mt-1 font-mono text-lg font-bold">{fmtEtb(budget_vs_actual.total_budget)}</p>
                            </CardContent>
                        </Card>
                        <Card>
                            <CardContent className="p-4">
                                <p className="text-[11px] font-bold tracking-[0.06em] text-muted-foreground uppercase">Actual Expense</p>
                                <p className="mt-1 font-mono text-lg font-bold text-amber-700">{fmtEtb(budget_vs_actual.total_expense)}</p>
                            </CardContent>
                        </Card>
                        <Card>
                            <CardContent className="p-4">
                                <p className="text-[11px] font-bold tracking-[0.06em] text-muted-foreground uppercase">Actual Revenue</p>
                                <p className="mt-1 font-mono text-lg font-bold text-emerald-700">{fmtEtb(budget_vs_actual.total_revenue)}</p>
                            </CardContent>
                        </Card>
                        <Card>
                            <CardContent className="p-4">
                                <p className="text-[11px] font-bold tracking-[0.06em] text-muted-foreground uppercase">Over-Budget Centers</p>
                                <p className="mt-1 font-mono text-lg font-bold text-destructive">{budget_vs_actual.over_budget_count}</p>
                            </CardContent>
                        </Card>
                    </div>

                    <Card>
                        <CardHeader className="flex flex-wrap flex-row items-center justify-between gap-3 space-y-0">
                            <CardTitle className="text-base">Cost Center Budget vs. Actual</CardTitle>
                            <div className="flex flex-wrap items-center gap-2">
                                <div
                                    className="inline-flex items-center rounded-lg border border-input bg-muted/40 p-0.5 text-xs"
                                    role="group"
                                    aria-label="Budget comparison scope"
                                >
                                    <button
                                        type="button"
                                        onClick={() => handleBudgetScopeChange('year')}
                                        className={`rounded-md px-2.5 py-1 font-semibold transition-colors ${
                                            budgetScope === 'year'
                                                ? 'bg-primary text-primary-foreground shadow-xs'
                                                : 'text-muted-foreground hover:text-foreground'
                                        }`}
                                    >
                                        Fiscal Year Total
                                    </button>
                                    <button
                                        type="button"
                                        onClick={() => handleBudgetScopeChange('period')}
                                        className={`rounded-md px-2.5 py-1 font-semibold transition-colors ${
                                            budgetScope === 'period'
                                                ? 'bg-primary text-primary-foreground shadow-xs'
                                                : 'text-muted-foreground hover:text-foreground'
                                        }`}
                                    >
                                        Period / Window
                                    </button>
                                </div>
                                <Button variant="outline" size="sm" asChild>
                                    <Link href="/finance/budgets">Manage Budgets</Link>
                                </Button>
                                <Button variant="outline" size="sm" asChild>
                                    <Link href="/finance/cost-centers">Cost Centers</Link>
                                </Button>
                            </div>
                        </CardHeader>
                        <CardContent className="p-0">
                            {budget_vs_actual.rows.length === 0 ? (
                                <p className="p-6 text-sm text-muted-foreground">No active cost centers configured yet.</p>
                            ) : (
                                <div className="overflow-x-auto">
                                    <table className="w-full text-sm">
                                        <thead className="border-y bg-muted/40 text-left text-xs uppercase text-muted-foreground">
                                            <tr>
                                                <th className="px-4 py-2.5">Cost Center</th>
                                                <th className="px-4 py-2.5">Unit / Project</th>
                                                <th className="px-4 py-2.5 text-right">
                                                    {budgetScope === 'period' ? 'Period / Window Budget' : 'Fiscal Year Budget'}
                                                </th>
                                                <th className="px-4 py-2.5 text-right">Actual Expense</th>
                                                <th className="px-4 py-2.5 text-right">Actual Revenue</th>
                                                <th className="px-4 py-2.5 text-right">Remaining</th>
                                                <th className="px-4 py-2.5">Utilization</th>
                                            </tr>
                                        </thead>
                                        <tbody className="divide-y">
                                            {budget_vs_actual.rows.map((row) => (
                                                <tr key={row.cost_center_id} className="hover:bg-muted/30">
                                                    <td className="px-4 py-2.5">
                                                        <span className="font-mono text-xs font-semibold">{row.code}</span>{' '}
                                                        <span className="font-medium">{row.name}</span>
                                                    </td>
                                                    <td className="px-4 py-2.5 text-xs text-muted-foreground">{row.scope_label ?? '—'}</td>
                                                    <td className="px-4 py-2.5 text-right font-mono text-xs">
                                                        {row.annual_budget !== null ? fmt(row.annual_budget) : '—'}
                                                    </td>
                                                    <td className="px-4 py-2.5 text-right font-mono text-xs font-semibold">
                                                        {fmt(row.actual_expense)}
                                                    </td>
                                                    <td className="px-4 py-2.5 text-right font-mono text-xs text-emerald-700">
                                                        {fmt(row.actual_revenue)}
                                                    </td>
                                                    <td
                                                        className={`px-4 py-2.5 text-right font-mono text-xs font-semibold ${
                                                            row.remaining_budget !== null && row.remaining_budget < 0
                                                                ? 'text-destructive'
                                                                : 'text-foreground'
                                                        }`}
                                                    >
                                                        {row.remaining_budget !== null ? fmt(row.remaining_budget) : '—'}
                                                    </td>
                                                    <td className="px-4 py-2.5">
                                                        {row.utilization_pct !== null ? (
                                                            <div className="flex items-center gap-2">
                                                                <div className="h-2 w-20 overflow-hidden rounded-full bg-muted">
                                                                    <div
                                                                        className={`h-full ${
                                                                            row.status === 'over_budget'
                                                                                ? 'bg-destructive'
                                                                                : row.status === 'near_limit'
                                                                                  ? 'bg-amber-500'
                                                                                  : 'bg-emerald-600'
                                                                        }`}
                                                                        style={{ width: `${Math.min(100, row.utilization_pct)}%` }}
                                                                    />
                                                                </div>
                                                                <span className="font-mono text-xs">{row.utilization_pct}%</span>
                                                            </div>
                                                        ) : (
                                                            <Badge variant="outline">No budget</Badge>
                                                        )}
                                                    </td>
                                                </tr>
                                            ))}
                                        </tbody>
                                    </table>
                                </div>
                            )}
                        </CardContent>
                    </Card>
                </TabsContent>
            </Tabs>
        </AccessShell>
    );
}
