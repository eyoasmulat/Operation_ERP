import { useMemo, useState } from 'react';
import { router, usePage } from '@inertiajs/react';
import { AlertCircle, CalendarClock, RefreshCw, Repeat, TrendingUp, X } from 'lucide-react';
import AccessShell from '../../../components/access/access-shell';
import YajraTable, { type YajraColumn } from '../../../components/common/yajra-table';
import CalendarModeToggle from '../../../components/finance/calendar-mode-toggle';
import FinanceExportMenu from '../../../components/finance/finance-export-menu';
import { useCalendarMode } from '../../../lib/ethiopian-calendar';
import { Badge } from '../../../components/shadcn/badge';
import { Button } from '../../../components/shadcn/button';
import { Card, CardContent } from '../../../components/shadcn/card';
import { Select, SelectContent, SelectItem, SelectTrigger, SelectValue } from '../../../components/shadcn/select';

type PageProps = {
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

const columns: YajraColumn[] = [
    { data: 'customer_name', title: 'Customer', orderable: false, searchable: false },
    { data: 'product_tier', title: 'Product & Tier', orderable: false, searchable: false },
    { data: 'billing_cycle', title: 'Cycle' },
    { data: 'amount_display', title: 'Amount', orderable: false, searchable: false },
    { data: 'next_billing_date', title: 'Next Billing' },
    { data: 'status', title: 'Status' },
    { data: 'actions', title: '', orderable: false, searchable: false, className: 'text-right w-32' },
];

function fmtMoney(amount: number, currency = 'ETB'): string {
    return `${currency} ${amount.toLocaleString(undefined, { minimumFractionDigits: 2, maximumFractionDigits: 2 })}`;
}

export default function FinanceRecurringBillingIndex() {
    const { summary, can } = usePage<PageProps>().props;
    const [calendarMode] = useCalendarMode();

    const [statusFilter, setStatusFilter] = useState<string>('all');
    const [cycleFilter, setCycleFilter] = useState<string>('all');
    const [generatingAll, setGeneratingAll] = useState(false);
    const [reloadKey, setReloadKey] = useState(0);

    const tableParams = useMemo((): Record<string, string> => {
        const next: Record<string, string> = {
            calendar_mode: calendarMode,
        };
        if (statusFilter !== 'all') {
            next.status = statusFilter;
        }
        if (cycleFilter !== 'all') {
            next.billing_cycle = cycleFilter;
        }
        return next;
    }, [calendarMode, statusFilter, cycleFilter]);

    const hasFilters = statusFilter !== 'all' || cycleFilter !== 'all';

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
                onSuccess: () => setReloadKey((k) => k + 1),
                onFinish: () => setGeneratingAll(false),
            },
        );
    }

    function handleExport(format: 'csv' | 'xlsx') {
        const exportParams = new URLSearchParams({ format, ...tableParams });
        window.location.href = `/finance/recurring-billing/export?${exportParams.toString()}`;
    }

    return (
        <AccessShell
            title="Recurring Billing"
            description="Track all active customer subscriptions and rentals across CRM, monitor MRR, and generate due draft invoices."
            actions={
                <div className="flex flex-wrap items-center gap-2">
                    <CalendarModeToggle />
                    {can.create && (
                        <Button onClick={handleGenerateAll} disabled={generatingAll || summary.due_now_count === 0}>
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

            <YajraTable
                ajaxUrl="/finance/recurring-billing/data"
                params={tableParams}
                reloadKey={reloadKey}
                columns={columns}
                order={[4, 'asc']}
                pageLength={25}
                emptyMessage="No recurring subscriptions match the current filters."
                searchPlaceholder="Search by contract ref or plan name..."
                toolbar={
                    <div className="flex flex-wrap items-center gap-2">
                        <div className="w-44">
                            <Select value={statusFilter} onValueChange={setStatusFilter}>
                                <SelectTrigger className="h-10 text-xs">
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

                        {hasFilters && (
                            <Button
                                type="button"
                                variant="ghost"
                                size="sm"
                                className="h-10 text-xs"
                                onClick={() => {
                                    setStatusFilter('all');
                                    setCycleFilter('all');
                                }}
                            >
                                <X className="size-3.5" /> Reset
                            </Button>
                        )}

                        <FinanceExportMenu onExport={handleExport} />
                    </div>
                }
                onAction={(action, dataset) => {
                    const id = Number(dataset.id);
                    if (!id) {
                        return;
                    }
                    if (action === 'bill-now') {
                        router.post(`/finance/recurring-billing/${id}/generate`, {}, { preserveScroll: true });
                    } else if (action === 'deactivate') {
                        router.post(
                            `/finance/recurring-billing/${id}/status`,
                            { status: 'suspended' },
                            { preserveScroll: true, onSuccess: () => setReloadKey((k) => k + 1) },
                        );
                    } else if (action === 'activate') {
                        router.post(
                            `/finance/recurring-billing/${id}/status`,
                            { status: 'active' },
                            { preserveScroll: true, onSuccess: () => setReloadKey((k) => k + 1) },
                        );
                    }
                }}
            />
        </AccessShell>
    );
}
