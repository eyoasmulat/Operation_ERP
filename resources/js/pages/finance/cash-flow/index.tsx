import { useEffect, useMemo, useState } from 'react';
import { usePage } from '@inertiajs/react';
import { ArrowDownLeft, ArrowUpRight, Wallet } from 'lucide-react';
import AccessShell from '@/components/access/access-shell';
import { SearchableSelect } from '@/components/common/searchable-select';
import YajraTable, { type YajraColumn } from '@/components/common/yajra-table';
import CalendarModeToggle from '@/components/finance/calendar-mode-toggle';
import FinanceExportMenu from '@/components/finance/finance-export-menu';
import { Card, CardContent } from '@/components/shadcn/card';
import { Select, SelectContent, SelectItem, SelectTrigger, SelectValue } from '@/components/shadcn/select';
import { useCalendarMode } from '@/lib/ethiopian-calendar';

type Summary = {
    total_in: number;
    total_out: number;
    net_cash_flow: number;
    in_count: number;
    out_count: number;
    total_count: number;
};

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

type PageProps = {
    summary: Summary;
    fiscal_years: FiscalYearOption[];
    fiscal_periods: FiscalPeriodOption[];
    cash_accounts: { id: number; label: string }[];
};

const columns: YajraColumn[] = [
    { data: 'date', title: 'Date' },
    { data: 'direction_badge', title: 'Flow', orderable: false, searchable: false },
    { data: 'source_label', title: 'Type / Reference #' },
    { data: 'counterparty', title: 'Counterparty' },
    { data: 'account_label', title: 'Cash / Bank Account' },
    { data: 'amount_formatted', title: 'Amount', className: 'text-right' },
    { data: 'actions', title: '', orderable: false, searchable: false, className: 'text-right w-14' },
];

const fmtEtb = (amount: number) =>
    `${amount.toLocaleString(undefined, { minimumFractionDigits: 2, maximumFractionDigits: 2 })} ETB`;

export default function FinanceCashFlowIndex() {
    const { summary: initialSummary, fiscal_years, fiscal_periods, cash_accounts } = usePage<PageProps>().props;
    const [calendarMode] = useCalendarMode();

    const [direction, setDirection] = useState('all');
    const [source, setSource] = useState('all');
    const [accountId, setAccountId] = useState('');
    const [fiscalYearId, setFiscalYearId] = useState('all');
    const [fiscalPeriodId, setFiscalPeriodId] = useState('all');
    const [summary, setSummary] = useState<Summary>(initialSummary);

    const scopedPeriods = useMemo(() => {
        if (fiscalYearId === 'all') {
            return fiscal_periods;
        }
        return fiscal_periods.filter((p) => String(p.fiscal_year_id) === fiscalYearId);
    }, [fiscal_periods, fiscalYearId]);

    const filterParams = useMemo((): Record<string, string> => {
        const next: Record<string, string> = {};
        if (direction !== 'all') {
            next.direction = direction;
        }
        if (source !== 'all') {
            next.source = source;
        }
        if (accountId !== '') {
            next.account_id = accountId;
        }
        if (fiscalYearId !== 'all') {
            next.fiscal_year_id = fiscalYearId;
        }
        if (fiscalPeriodId !== 'all') {
            next.fiscal_period_id = fiscalPeriodId;
        }
        return next;
    }, [direction, source, accountId, fiscalYearId, fiscalPeriodId]);

    const tableParams = useMemo(
        (): Record<string, string> => ({ ...filterParams, calendar_mode: calendarMode }),
        [filterParams, calendarMode],
    );

    useEffect(() => {
        const controller = new AbortController();
        const qs = new URLSearchParams(filterParams).toString();
        fetch(`/finance/cash-flow/summary${qs ? `?${qs}` : ''}`, {
            headers: { Accept: 'application/json' },
            signal: controller.signal,
        })
            .then((res) => (res.ok ? res.json() : null))
            .then((data: Summary | null) => {
                if (data) {
                    setSummary(data);
                }
            })
            .catch(() => {
                // Ignore abort errors
            });

        return () => controller.abort();
    }, [filterParams]);

    function handleFiscalYearChange(nextYear: string) {
        setFiscalYearId(nextYear);
        setFiscalPeriodId('all');
    }

    function handleExport(format: 'csv' | 'xlsx') {
        const exportParams = new URLSearchParams({ format, ...tableParams });
        window.location.href = `/finance/cash-flow/export?${exportParams.toString()}`;
    }

    return (
        <AccessShell
            title="Cash Flow (Money In & Out)"
            description="Unified register of customer receipts, vendor bill payments, and reimbursed employee expenses."
            actions={<CalendarModeToggle />}
        >
            <div className="mb-5 grid gap-4 sm:grid-cols-2 lg:grid-cols-4">
                <Card>
                    <CardContent className="p-4">
                        <div className="flex items-center justify-between">
                            <p className="text-[11px] font-bold tracking-[0.06em] text-muted-foreground uppercase">Total Money In</p>
                            <ArrowDownLeft className="size-4 text-emerald-600" />
                        </div>
                        <p className="mt-1 font-mono text-xl font-bold text-emerald-700">{fmtEtb(summary.total_in)}</p>
                        <p className="mt-0.5 text-xs text-muted-foreground">{summary.in_count} receipt(s)</p>
                    </CardContent>
                </Card>

                <Card>
                    <CardContent className="p-4">
                        <div className="flex items-center justify-between">
                            <p className="text-[11px] font-bold tracking-[0.06em] text-muted-foreground uppercase">Total Money Out</p>
                            <ArrowUpRight className="size-4 text-red-600" />
                        </div>
                        <p className="mt-1 font-mono text-xl font-bold text-red-700">{fmtEtb(summary.total_out)}</p>
                        <p className="mt-0.5 text-xs text-muted-foreground">{summary.out_count} disbursement(s)</p>
                    </CardContent>
                </Card>

                <Card>
                    <CardContent className="p-4">
                        <div className="flex items-center justify-between">
                            <p className="text-[11px] font-bold tracking-[0.06em] text-muted-foreground uppercase">Net Cash Flow</p>
                            <Wallet className="size-4 text-primary" />
                        </div>
                        <p
                            className={`mt-1 font-mono text-xl font-bold ${
                                summary.net_cash_flow >= 0 ? 'text-emerald-700' : 'text-red-700'
                            }`}
                        >
                            {summary.net_cash_flow >= 0 ? '+' : ''}
                            {fmtEtb(summary.net_cash_flow)}
                        </p>
                        <p className="mt-0.5 text-xs text-muted-foreground">Money In − Money Out</p>
                    </CardContent>
                </Card>

                <Card>
                    <CardContent className="p-4">
                        <p className="text-[11px] font-bold tracking-[0.06em] text-muted-foreground uppercase">Transactions</p>
                        <p className="mt-1 font-mono text-xl font-bold text-foreground">{summary.total_count}</p>
                        <p className="mt-0.5 text-xs text-muted-foreground">Matching current filters</p>
                    </CardContent>
                </Card>
            </div>

            <div className="mb-4 flex flex-wrap items-center gap-3">
                <div className="w-40">
                    <Select value={direction} onValueChange={setDirection}>
                        <SelectTrigger>
                            <SelectValue placeholder="All flows" />
                        </SelectTrigger>
                        <SelectContent>
                            <SelectItem value="all">All Flows</SelectItem>
                            <SelectItem value="in">Money In</SelectItem>
                            <SelectItem value="out">Money Out</SelectItem>
                        </SelectContent>
                    </Select>
                </div>

                <div className="w-48">
                    <Select value={source} onValueChange={setSource}>
                        <SelectTrigger>
                            <SelectValue placeholder="All types" />
                        </SelectTrigger>
                        <SelectContent>
                            <SelectItem value="all">All Types</SelectItem>
                            <SelectItem value="customer_payment">Customer Receipts</SelectItem>
                            <SelectItem value="vendor_payment">Vendor Payments</SelectItem>
                            <SelectItem value="expense">Expense Reimbursements</SelectItem>
                        </SelectContent>
                    </Select>
                </div>

                <div className="w-44">
                    <Select value={fiscalYearId} onValueChange={handleFiscalYearChange}>
                        <SelectTrigger>
                            <SelectValue placeholder="All fiscal years" />
                        </SelectTrigger>
                        <SelectContent>
                            <SelectItem value="all">All Fiscal Years</SelectItem>
                            {fiscal_years.map((y) => (
                                <SelectItem key={y.id} value={String(y.id)}>
                                    {y.name}
                                </SelectItem>
                            ))}
                        </SelectContent>
                    </Select>
                </div>

                <div className="w-48">
                    <Select value={fiscalPeriodId} onValueChange={setFiscalPeriodId}>
                        <SelectTrigger>
                            <SelectValue placeholder="All periods" />
                        </SelectTrigger>
                        <SelectContent>
                            <SelectItem value="all">All Periods</SelectItem>
                            {scopedPeriods.map((p) => (
                                <SelectItem key={p.id} value={String(p.id)}>
                                    {p.name}
                                </SelectItem>
                            ))}
                        </SelectContent>
                    </Select>
                </div>

                <div className="w-60">
                    <SearchableSelect
                        options={cash_accounts.map((a) => ({ value: String(a.id), label: a.label }))}
                        value={accountId}
                        onChange={setAccountId}
                        placeholder="All bank / cash accounts"
                        clearable
                    />
                </div>
            </div>

            <YajraTable
                ajaxUrl="/finance/cash-flow/data"
                params={tableParams}
                columns={columns}
                order={[0, 'desc']}
                pageLength={25}
                toolbar={<FinanceExportMenu onExport={handleExport} />}
                emptyMessage="No cash transactions recorded for the selected filters."
                searchPlaceholder="Search by number, counterparty, or reference..."
            />
        </AccessShell>
    );
}
