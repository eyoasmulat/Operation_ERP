import { useMemo, useState } from 'react';
import { Link, router, usePage } from '@inertiajs/react';
import { Plus, RefreshCw } from 'lucide-react';
import AccessShell from '../../../components/access/access-shell';
import CalendarModeToggle from '../../../components/finance/calendar-mode-toggle';
import FinanceExportMenu from '../../../components/finance/finance-export-menu';
import { useCalendarMode } from '../../../lib/ethiopian-calendar';
import YajraTable, { type YajraColumn } from '../../../components/common/yajra-table';
import { Badge } from '../../../components/shadcn/badge';
import { Button } from '../../../components/shadcn/button';
import { Card, CardContent } from '../../../components/shadcn/card';
import { Select, SelectContent, SelectItem, SelectTrigger, SelectValue } from '../../../components/shadcn/select';

type PageProps = {
    summary: {
        total_invoiced: number;
        total_collected: number;
        total_outstanding: number;
        overdue_count: number;
    };
    due_recurring_count: number;
    status_options: { value: string; label: string }[];
    can: { create: boolean };
};

const columns: YajraColumn[] = [
    { data: 'invoice_number', title: 'Invoice #' },
    { data: 'customer_name', title: 'Customer', orderable: false, searchable: false },
    { data: 'issue_date', title: 'Issue Date' },
    { data: 'due_date', title: 'Due Date' },
    { data: 'total', title: 'Total' },
    { data: 'balance_due', title: 'Balance Due' },
    { data: 'status_badge', title: 'Status', orderable: false, searchable: false },
    { data: 'actions', title: '', orderable: false, searchable: false, className: 'text-right w-24' },
];

const fmtEtb = (amount: number) =>
    `${amount.toLocaleString(undefined, { minimumFractionDigits: 2, maximumFractionDigits: 2 })} ETB`;

export default function FinanceInvoicesIndex() {
    const { summary, due_recurring_count, status_options, can } = usePage<PageProps>().props;
    const [calendarMode] = useCalendarMode();
    const [statusFilter, setStatusFilter] = useState('all');
    const [generating, setGenerating] = useState(false);
    const [reloadKey, setReloadKey] = useState(0);

    function handleGenerateRecurring() {
        setGenerating(true);
        router.post(
            '/finance/invoices/generate-recurring',
            {},
            {
                preserveScroll: true,
                onSuccess: () => setReloadKey((k) => k + 1),
                onFinish: () => setGenerating(false),
            },
        );
    }

    const params = useMemo(() => {
        const p: Record<string, string> = {
            calendar_mode: calendarMode,
        };
        if (statusFilter !== 'all') {
            p.status = statusFilter;
        }
        return p;
    }, [calendarMode, statusFilter]);

    function handleExport(format: 'csv' | 'xlsx') {
        const exportParams = new URLSearchParams({
            format,
            ...params,
        });
        window.location.href = `/finance/invoices/export?${exportParams.toString()}`;
    }

    return (
        <AccessShell
            title="Customer Invoices"
            description="Create, issue, and track customer invoices, recurring rentals, payments, and accounts receivable balances."
            actions={
                <div className="flex flex-wrap items-center gap-2">
                    <CalendarModeToggle />
                    {can.create && (
                        <>
                            <Button
                                type="button"
                                variant="outline"
                                disabled={generating}
                                onClick={handleGenerateRecurring}
                            >
                                <RefreshCw className={generating ? 'animate-spin' : ''} />
                                {generating ? 'Generating…' : 'Generate Due Rentals'}
                                {due_recurring_count > 0 && (
                                    <Badge variant="default" className="ml-1 px-1.5 py-0 text-[10px]">
                                        {due_recurring_count}
                                    </Badge>
                                )}
                            </Button>
                            <Button asChild>
                                <Link href="/finance/invoices/create">
                                    <Plus /> New Invoice
                                </Link>
                            </Button>
                        </>
                    )}
                </div>
            }
        >
            <div className="mb-5 grid gap-4 sm:grid-cols-2 lg:grid-cols-4">
                <Card>
                    <CardContent className="p-4">
                        <p className="text-[11px] font-bold tracking-[0.06em] text-muted-foreground uppercase">Total Invoiced</p>
                        <p className="mt-1 font-mono text-xl font-bold text-foreground">{fmtEtb(summary.total_invoiced)}</p>
                    </CardContent>
                </Card>
                <Card>
                    <CardContent className="p-4">
                        <p className="text-[11px] font-bold tracking-[0.06em] text-muted-foreground uppercase">Collected</p>
                        <p className="mt-1 font-mono text-xl font-bold text-emerald-700">{fmtEtb(summary.total_collected)}</p>
                    </CardContent>
                </Card>
                <Card>
                    <CardContent className="p-4">
                        <p className="text-[11px] font-bold tracking-[0.06em] text-muted-foreground uppercase">Outstanding AR</p>
                        <p className="mt-1 font-mono text-xl font-bold text-amber-700">{fmtEtb(summary.total_outstanding)}</p>
                    </CardContent>
                </Card>
                <Card>
                    <CardContent className="p-4">
                        <p className="text-[11px] font-bold tracking-[0.06em] text-muted-foreground uppercase">Overdue Invoices</p>
                        <p className="mt-1 font-mono text-xl font-bold text-destructive">{summary.overdue_count}</p>
                    </CardContent>
                </Card>
            </div>

            <div className="mb-4 flex flex-wrap items-center gap-3">
                <div className="w-52">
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
            </div>

            <YajraTable
                ajaxUrl="/finance/invoices/data"
                params={params}
                reloadKey={reloadKey}
                columns={columns}
                order={[2, 'desc']}
                pageLength={25}
                toolbar={<FinanceExportMenu onExport={handleExport} />}
                emptyMessage="No customer invoices yet."
                searchPlaceholder="Search invoices by number..."
            />
        </AccessShell>
    );
}
