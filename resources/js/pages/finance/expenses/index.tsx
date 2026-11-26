import { useMemo, useState } from 'react';
import { Link, usePage } from '@inertiajs/react';
import { Plus } from 'lucide-react';
import AccessShell from '@/components/access/access-shell';
import FinanceExportMenu from '@/components/finance/finance-export-menu';
import { getCalendarMode } from '@/lib/ethiopian-calendar';
import YajraTable, { type YajraColumn } from '@/components/common/yajra-table';
import { Button } from '@/components/shadcn/button';
import { Card, CardContent } from '@/components/shadcn/card';
import { Select, SelectContent, SelectItem, SelectTrigger, SelectValue } from '@/components/shadcn/select';

type PageProps = {
    summary: {
        pending_count: number;
        pending_total: number;
        approved_unpaid_total: number;
        paid_total: number;
    };
    status_options: { value: string; label: string }[];
    can: { create: boolean };
};

const columns: YajraColumn[] = [
    { data: 'expense_number', title: 'Expense #' },
    { data: 'title', title: 'Claim' },
    { data: 'submitter_name', title: 'Submitted By', orderable: false, searchable: false },
    { data: 'category', title: 'Category' },
    { data: 'expense_date', title: 'Date' },
    { data: 'amount', title: 'Amount' },
    { data: 'status_badge', title: 'Status', orderable: false, searchable: false },
    { data: 'actions', title: '', orderable: false, searchable: false, className: 'text-right w-16' },
];

const fmtEtb = (amount: number) =>
    `${amount.toLocaleString(undefined, { minimumFractionDigits: 2, maximumFractionDigits: 2 })} ETB`;

export default function FinanceExpensesIndex() {
    const { summary, status_options, can } = usePage<PageProps>().props;
    const [statusFilter, setStatusFilter] = useState('all');

    const params = useMemo((): Record<string, string> => (statusFilter === 'all' ? {} : { status: statusFilter }), [statusFilter]);

    function handleExport(format: 'csv' | 'xlsx') {
        const exportParams = new URLSearchParams({
            format,
            calendar_mode: getCalendarMode(),
            ...params,
        });
        window.location.href = `/finance/expenses/export?${exportParams.toString()}`;
    }

    return (
        <AccessShell
            title="Employee Expense Claims"
            description="Submit expense claims with receipts, approve claims, and record reimbursements."
            actions={
                can.create && (
                    <Button asChild>
                        <Link href="/finance/expenses/create">
                            <Plus /> Submit Expense
                        </Link>
                    </Button>
                )
            }
        >
            <div className="mb-5 grid gap-4 sm:grid-cols-2 lg:grid-cols-4">
                <Card>
                    <CardContent className="p-4">
                        <p className="text-[11px] font-bold tracking-[0.06em] text-muted-foreground uppercase">Pending Claims</p>
                        <p className="mt-1 font-mono text-xl font-bold text-amber-700">{summary.pending_count}</p>
                    </CardContent>
                </Card>
                <Card>
                    <CardContent className="p-4">
                        <p className="text-[11px] font-bold tracking-[0.06em] text-muted-foreground uppercase">Pending Amount</p>
                        <p className="mt-1 font-mono text-xl font-bold text-amber-700">{fmtEtb(summary.pending_total)}</p>
                    </CardContent>
                </Card>
                <Card>
                    <CardContent className="p-4">
                        <p className="text-[11px] font-bold tracking-[0.06em] text-muted-foreground uppercase">Approved (Unpaid)</p>
                        <p className="mt-1 font-mono text-xl font-bold text-primary">{fmtEtb(summary.approved_unpaid_total)}</p>
                    </CardContent>
                </Card>
                <Card>
                    <CardContent className="p-4">
                        <p className="text-[11px] font-bold tracking-[0.06em] text-muted-foreground uppercase">Reimbursed Total</p>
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
                ajaxUrl="/finance/expenses/data"
                params={params}
                columns={columns}
                order={[4, 'desc']}
                pageLength={25}
                toolbar={<FinanceExportMenu onExport={handleExport} />}
                emptyMessage="No expense claims submitted yet."
                searchPlaceholder="Search expenses by number or title..."
            />
        </AccessShell>
    );
}
