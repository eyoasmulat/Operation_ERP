import { useMemo, useState } from 'react';
import { Link, router, usePage } from '@inertiajs/react';
import { AlertCircle, CalendarClock, ExternalLink, FilePlus2, Pause, Play, RefreshCw, Repeat, Search, TrendingUp, X } from 'lucide-react';
import AccessShell from '../../../components/access/access-shell';
import CalendarModeToggle from '../../../components/finance/calendar-mode-toggle';
import { formatFinanceDate, useCalendarMode } from '../../../lib/ethiopian-calendar';
import { Badge } from '../../../components/shadcn/badge';
import { Button } from '../../../components/shadcn/button';
import { Card, CardContent } from '../../../components/shadcn/card';
import { Input } from '../../../components/shadcn/input';
import { Select, SelectContent, SelectItem, SelectTrigger, SelectValue } from '../../../components/shadcn/select';

type SubscriptionRow = {
    id: number;
    customer_id: number;
    customer_name: string;
    product_name: string;
    plan_name: string | null;
    contract_reference: string | null;
    billing_cycle: 'monthly' | 'quarterly' | 'yearly';
    status: string;
    quantity: number;
    unit_price: number;
    period_total: number;
    monthly_equivalent: number;
    currency_code: string;
    starts_on: string | null;
    ends_on: string | null;
    next_billing_date: string | null;
    last_billed_at: string | null;
    is_due: boolean;
    is_expiring_soon: boolean;
};

type PageProps = {
    subscriptions: SubscriptionRow[];
    summary: {
        active_count: number;
        due_now_count: number;
        expiring_soon_count: number;
        estimated_mrr: number;
    };
    can: {
        create: boolean;
    };
};

const CYCLE_LABELS: Record<string, string> = {
    monthly: 'Monthly',
    quarterly: 'Quarterly',
    yearly: 'Yearly',
};

const STATUS_STYLES: Record<string, string> = {
    active: 'bg-emerald-50 text-emerald-700',
    pending: 'bg-sky-50 text-sky-700',
    suspended: 'bg-amber-50 text-amber-800',
    expired: 'bg-muted text-muted-foreground',
    cancelled: 'bg-rose-50 text-rose-700',
};

function fmtMoney(amount: number, currency = 'ETB'): string {
    return `${currency} ${amount.toLocaleString(undefined, { minimumFractionDigits: 2, maximumFractionDigits: 2 })}`;
}

export default function FinanceRecurringBillingIndex() {
    const { subscriptions, summary, can } = usePage<PageProps>().props;
    const [calendarMode] = useCalendarMode();

    const [search, setSearch] = useState('');
    const [statusFilter, setStatusFilter] = useState<string>('all');
    const [cycleFilter, setCycleFilter] = useState<string>('all');
    const [generatingAll, setGeneratingAll] = useState(false);
    const [busyId, setBusyId] = useState<number | null>(null);

    const filtered = useMemo(() => {
        const needle = search.trim().toLowerCase();

        return subscriptions.filter((row) => {
            if (statusFilter === 'due' && !row.is_due) {
                return false;
            }
            if (statusFilter === 'expiring' && !row.is_expiring_soon) {
                return false;
            }
            if (!['all', 'due', 'expiring'].includes(statusFilter) && row.status !== statusFilter) {
                return false;
            }
            if (cycleFilter !== 'all' && row.billing_cycle !== cycleFilter) {
                return false;
            }
            if (needle !== '') {
                const haystack = `${row.customer_name} ${row.product_name} ${row.plan_name ?? ''} ${row.contract_reference ?? ''}`.toLowerCase();
                if (!haystack.includes(needle)) {
                    return false;
                }
            }
            return true;
        });
    }, [subscriptions, search, statusFilter, cycleFilter]);

    const hasFilters = search.trim() !== '' || statusFilter !== 'all' || cycleFilter !== 'all';

    function handleGenerateAll() {
        if (generatingAll) {
            return;
        }
        setGeneratingAll(true);
        router.post(
            '/finance/recurring-billing/generate',
            {},
            {
                preserveScroll: true,
                onFinish: () => setGeneratingAll(false),
            },
        );
    }

    function handleBillSingle(row: SubscriptionRow) {
        setBusyId(row.id);
        router.post(
            `/finance/recurring-billing/${row.id}/generate`,
            {},
            {
                preserveScroll: true,
                onFinish: () => setBusyId(null),
            },
        );
    }

    function handleToggleStatus(row: SubscriptionRow, nextStatus: 'active' | 'suspended') {
        setBusyId(row.id);
        router.post(
            `/finance/recurring-billing/${row.id}/status`,
            { status: nextStatus },
            {
                preserveScroll: true,
                onFinish: () => setBusyId(null),
            },
        );
    }

    return (
        <AccessShell
            title="Recurring Billing"
            description="Track all active customer subscriptions and rentals across CRM, monitor MRR, and generate due draft invoices."
            actions={
                <div className="flex flex-wrap items-center gap-2">
                    <CalendarModeToggle />
                    {can.create && (
                        <Button
                            onClick={handleGenerateAll}
                            disabled={generatingAll || summary.due_now_count === 0}
                        >
                            <RefreshCw className={generatingAll ? 'animate-spin' : ''} />
                            Generate Due Invoices
                            {summary.due_now_count > 0 && (
                                <Badge variant="secondary" className="ml-1 bg-white/20 text-white hover:bg-white/25">
                                    {summary.due_now_count}
                                </Badge>
                            )}
                        </Button>
                    )}
                </div>
            }
        >
            {/* Summary KPI Cards */}
            <div className="grid grid-cols-1 gap-4 sm:grid-cols-2 lg:grid-cols-4">
                <Card>
                    <CardContent className="flex items-center justify-between p-4">
                        <div>
                            <p className="text-[11px] font-bold tracking-wider text-muted-foreground uppercase">
                                Active Subscriptions
                            </p>
                            <p className="mt-1 font-mono text-2xl font-black text-foreground">{summary.active_count}</p>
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
                                Due for Billing
                            </p>
                            <p
                                className={`mt-1 font-mono text-2xl font-black ${
                                    summary.due_now_count > 0 ? 'text-amber-600' : 'text-foreground'
                                }`}
                            >
                                {summary.due_now_count}
                            </p>
                        </div>
                        <div className="grid size-10 place-items-center rounded-xl bg-amber-100 text-amber-700">
                            <AlertCircle className="size-5" />
                        </div>
                    </CardContent>
                </Card>

                <Card>
                    <CardContent className="flex items-center justify-between p-4">
                        <div>
                            <p className="text-[11px] font-bold tracking-wider text-muted-foreground uppercase">
                                Expiring in 30 Days
                            </p>
                            <p className="mt-1 font-mono text-2xl font-black text-foreground">
                                {summary.expiring_soon_count}
                            </p>
                        </div>
                        <div className="grid size-10 place-items-center rounded-xl bg-rose-50 text-rose-600">
                            <CalendarClock className="size-5" />
                        </div>
                    </CardContent>
                </Card>

                <Card>
                    <CardContent className="flex items-center justify-between p-4">
                        <div>
                            <p className="text-[11px] font-bold tracking-wider text-muted-foreground uppercase">
                                Estimated MRR
                            </p>
                            <p className="mt-1 font-mono text-xl font-black text-emerald-700">
                                {fmtMoney(summary.estimated_mrr)}
                            </p>
                        </div>
                        <div className="grid size-10 place-items-center rounded-xl bg-emerald-50 text-emerald-600">
                            <TrendingUp className="size-5" />
                        </div>
                    </CardContent>
                </Card>
            </div>

            {/* Filter Bar */}
            <div className="flex flex-wrap items-center gap-3 rounded-xl border border-border bg-card p-3 shadow-xs">
                <div className="relative min-w-56 flex-1">
                    <Search className="pointer-events-none absolute top-1/2 left-2.5 size-3.5 -translate-y-1/2 text-muted-foreground" />
                    <Input
                        value={search}
                        onChange={(e) => setSearch(e.target.value)}
                        placeholder="Search customer, product, tier, or contract ref…"
                        className="h-9 pl-8 text-xs"
                    />
                </div>

                <div className="w-44">
                    <Select value={statusFilter} onValueChange={setStatusFilter}>
                        <SelectTrigger className="h-9 text-xs">
                            <SelectValue />
                        </SelectTrigger>
                        <SelectContent>
                            <SelectItem value="all">All Statuses</SelectItem>
                            <SelectItem value="due">Due Now ({summary.due_now_count})</SelectItem>
                            <SelectItem value="expiring">Expiring in 30d ({summary.expiring_soon_count})</SelectItem>
                            <SelectItem value="active">Active</SelectItem>
                            <SelectItem value="suspended">Paused / Suspended</SelectItem>
                            <SelectItem value="pending">Pending</SelectItem>
                            <SelectItem value="expired">Expired</SelectItem>
                            <SelectItem value="cancelled">Cancelled</SelectItem>
                        </SelectContent>
                    </Select>
                </div>

                <div className="w-36">
                    <Select value={cycleFilter} onValueChange={setCycleFilter}>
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

                {hasFilters && (
                    <Button
                        type="button"
                        variant="ghost"
                        size="sm"
                        className="h-9 text-xs"
                        onClick={() => {
                            setSearch('');
                            setStatusFilter('all');
                            setCycleFilter('all');
                        }}
                    >
                        <X className="size-3.5" /> Reset
                    </Button>
                )}
            </div>

            {/* Subscriptions Table */}
            <div className="overflow-hidden rounded-xl border border-border bg-card shadow-xs">
                {filtered.length === 0 ? (
                    <div className="px-6 py-12 text-center">
                        <p className="text-sm font-semibold text-foreground">
                            {subscriptions.length === 0
                                ? 'No recurring subscriptions configured yet'
                                : 'No subscriptions match the current filters'}
                        </p>
                        <p className="mt-1 text-xs text-muted-foreground">
                            {subscriptions.length === 0
                                ? 'Add a monthly, quarterly, or yearly Contracted Service under CRM → Customers to track recurring billing here.'
                                : 'Try clearing or adjusting your filter criteria.'}
                        </p>
                    </div>
                ) : (
                    <div className="overflow-x-auto">
                        <table className="w-full text-left text-xs">
                            <thead className="border-b border-border bg-muted/30 text-[10px] font-bold tracking-wider text-muted-foreground uppercase">
                                <tr>
                                    <th className="px-4 py-2.5">Customer</th>
                                    <th className="px-4 py-2.5">Product &amp; Tier</th>
                                    <th className="px-4 py-2.5">Cycle</th>
                                    <th className="px-4 py-2.5 text-right">Amount</th>
                                    <th className="px-4 py-2.5">Next Billing</th>
                                    <th className="px-4 py-2.5">Status</th>
                                    {can.create && <th className="px-4 py-2.5 text-right">Actions</th>}
                                </tr>
                            </thead>
                            <tbody className="divide-y divide-border bg-card">
                                {filtered.map((row) => (
                                    <tr key={row.id} className="hover:bg-muted/20">
                                        <td className="px-4 py-3">
                                            <Link
                                                href={`/crm/customers/${row.customer_id}`}
                                                className="inline-flex items-center gap-1 font-semibold text-foreground hover:text-primary hover:underline"
                                            >
                                                {row.customer_name}
                                                <ExternalLink className="size-3 text-muted-foreground" />
                                            </Link>
                                            {row.contract_reference && (
                                                <div className="mt-0.5 font-mono text-[11px] text-muted-foreground">
                                                    Ref: {row.contract_reference}
                                                </div>
                                            )}
                                        </td>

                                        <td className="px-4 py-3">
                                            <div className="font-medium text-foreground">{row.product_name}</div>
                                            {row.plan_name && (
                                                <Badge variant="secondary" className="mt-1 text-[10px]">
                                                    {row.plan_name}
                                                </Badge>
                                            )}
                                        </td>

                                        <td className="px-4 py-3">
                                            <Badge variant="outline">{CYCLE_LABELS[row.billing_cycle] ?? row.billing_cycle}</Badge>
                                        </td>

                                        <td className="px-4 py-3 text-right">
                                            <div className="font-mono font-semibold text-foreground">
                                                {fmtMoney(row.period_total, row.currency_code)}
                                            </div>
                                            <div className="mt-0.5 font-mono text-[11px] text-muted-foreground">
                                                {row.quantity} × {row.unit_price.toLocaleString(undefined, { minimumFractionDigits: 2 })}
                                            </div>
                                        </td>

                                        <td className="px-4 py-3">
                                            <div className="flex flex-wrap items-center gap-1.5">
                                                <span className="font-mono text-foreground">
                                                    {row.next_billing_date
                                                        ? formatFinanceDate(row.next_billing_date, calendarMode)
                                                        : '—'}
                                                </span>
                                                {row.is_due && (
                                                    <span className="inline-flex rounded-full bg-amber-100 px-2 py-0.5 text-[10px] font-bold text-amber-800">
                                                        Due
                                                    </span>
                                                )}
                                            </div>
                                            {row.ends_on && (
                                                <div
                                                    className={`mt-0.5 text-[11px] ${
                                                        row.is_expiring_soon
                                                            ? 'font-medium text-rose-600'
                                                            : 'text-muted-foreground'
                                                    }`}
                                                >
                                                    Ends {formatFinanceDate(row.ends_on, calendarMode)}
                                                </div>
                                            )}
                                        </td>

                                        <td className="px-4 py-3">
                                            <span
                                                className={`inline-flex h-6 items-center gap-1.5 rounded-full px-2.5 text-xs font-semibold capitalize ${
                                                    STATUS_STYLES[row.status] ?? 'bg-muted text-muted-foreground'
                                                }`}
                                            >
                                                <span className="size-1.5 rounded-full bg-current" />
                                                {row.status === 'suspended' ? 'Paused' : row.status}
                                            </span>
                                        </td>

                                        {can.create && (
                                            <td className="px-4 py-3 text-right">
                                                <div className="inline-flex items-center justify-end gap-1.5">
                                                    {row.is_due && (
                                                        <Button
                                                            type="button"
                                                            size="sm"
                                                            variant="outline"
                                                            disabled={busyId === row.id}
                                                            onClick={() => handleBillSingle(row)}
                                                            className="h-7 gap-1 px-2.5 text-[11px] text-primary hover:bg-primary/5"
                                                        >
                                                            <FilePlus2 className="size-3.5" /> Bill Now
                                                        </Button>
                                                    )}

                                                    {row.status === 'active' && (
                                                        <button
                                                            type="button"
                                                            title="Pause subscription"
                                                            aria-label={`Pause ${row.product_name} for ${row.customer_name}`}
                                                            disabled={busyId === row.id}
                                                            onClick={() => handleToggleStatus(row, 'suspended')}
                                                            className="inline-grid size-7 place-items-center rounded-lg border border-input bg-card text-muted-foreground shadow-xs transition-colors hover:bg-amber-50 hover:text-amber-700"
                                                        >
                                                            <Pause className="size-3.5" />
                                                        </button>
                                                    )}

                                                    {(row.status === 'suspended' || row.status === 'pending') && (
                                                        <button
                                                            type="button"
                                                            title="Resume subscription"
                                                            aria-label={`Resume ${row.product_name} for ${row.customer_name}`}
                                                            disabled={busyId === row.id}
                                                            onClick={() => handleToggleStatus(row, 'active')}
                                                            className="inline-grid size-7 place-items-center rounded-lg border border-input bg-card text-muted-foreground shadow-xs transition-colors hover:bg-emerald-50 hover:text-emerald-700"
                                                        >
                                                            <Play className="size-3.5" />
                                                        </button>
                                                    )}
                                                </div>
                                            </td>
                                        )}
                                    </tr>
                                ))}
                            </tbody>
                        </table>
                    </div>
                )}
            </div>
        </AccessShell>
    );
}
