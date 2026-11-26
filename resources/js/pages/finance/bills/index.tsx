import { useMemo, useState } from 'react';
import { Link, router, usePage } from '@inertiajs/react';
import { Plus, RefreshCw } from 'lucide-react';
import AccessShell from '@/components/access/access-shell';
import YajraTable, { type YajraColumn } from '@/components/common/yajra-table';
import { Badge } from '@/components/shadcn/badge';
import { Button } from '@/components/shadcn/button';
import { Card, CardContent } from '@/components/shadcn/card';
import { Select, SelectContent, SelectItem, SelectTrigger, SelectValue } from '@/components/shadcn/select';

type PageProps = {
    summary: {
        draft_count: number;
        open_ap_total: number;
        overdue_total: number;
        paid_total: number;
    };
    due_recurring_count: number;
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

const fmtEtb = (amount: number) =>
    `${amount.toLocaleString(undefined, { minimumFractionDigits: 2, maximumFractionDigits: 2 })} ETB`;

export default function FinanceBillsIndex() {
    const { summary, due_recurring_count, status_options, can } = usePage<PageProps>().props;
    const [statusFilter, setStatusFilter] = useState('all');
    const [generating, setGenerating] = useState(false);

    const params = useMemo((): Record<string, string> => (statusFilter === 'all' ? {} : { status: statusFilter }), [statusFilter]);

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

    return (
        <AccessShell
            title="Vendor Bills (AP)"
            description="Record supplier bills, post expenses to Accounts Payable, and track outgoing payments with WHT."
            actions={
                can.create && (
                    <div className="flex flex-wrap items-center gap-2">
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
                    </div>
                )
            }
        >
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
                        <p className="mt-1 font-mono text-xl font-bold text-amber-700">{fmtEtb(summary.open_ap_total)}</p>
                    </CardContent>
                </Card>
                <Card>
                    <CardContent className="p-4">
                        <p className="text-[11px] font-bold tracking-[0.06em] text-muted-foreground uppercase">Overdue Payables</p>
                        <p className="mt-1 font-mono text-xl font-bold text-destructive">{fmtEtb(summary.overdue_total)}</p>
                    </CardContent>
                </Card>
                <Card>
                    <CardContent className="p-4">
                        <p className="text-[11px] font-bold tracking-[0.06em] text-muted-foreground uppercase">Paid Total</p>
                        <p className="mt-1 font-mono text-xl font-bold text-emerald-700">{fmtEtb(summary.paid_total)}</p>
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
                ajaxUrl="/finance/bills/data"
                params={params}
                columns={columns}
                order={[2, 'desc']}
                pageLength={25}
                emptyMessage="No vendor bills recorded yet."
                searchPlaceholder="Search by bill # or vendor reference..."
            />
        </AccessShell>
    );
}
