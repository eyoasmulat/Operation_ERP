import { useMemo, useState } from 'react';
import { Link, usePage } from '@inertiajs/react';
import { PackagePlus, Plus } from 'lucide-react';
import AccessShell from '@/components/access/access-shell';
import YajraTable, { type YajraColumn } from '@/components/common/yajra-table';
import CalendarModeToggle from '@/components/finance/calendar-mode-toggle';
import FinanceExportMenu from '@/components/finance/finance-export-menu';
import { Button } from '@/components/shadcn/button';
import { Card, CardContent } from '@/components/shadcn/card';
import { Select, SelectContent, SelectItem, SelectTrigger, SelectValue } from '@/components/shadcn/select';
import { useCalendarMode } from '@/lib/ethiopian-calendar';

type PageProps = {
    summary: {
        draft_count: number;
        pending_count: number;
        pending_total: number;
        approved_unconverted_count: number;
        approved_unconverted_total: number;
    };
    status_options: { value: string; label: string }[];
    priority_options: { value: string; label: string }[];
    can: { create: boolean };
};

const columns: YajraColumn[] = [
    { data: 'requisition_number', title: 'PR #' },
    { data: 'title', title: 'Requisition' },
    { data: 'requester_name', title: 'Requested By', orderable: false, searchable: false },
    { data: 'cost_center_label', title: 'Cost Center', orderable: false, searchable: false },
    { data: 'needed_by_date', title: 'Needed By' },
    { data: 'priority_badge', title: 'Priority', orderable: false, searchable: false },
    { data: 'estimated_total', title: 'Estimated Total' },
    { data: 'status_badge', title: 'Status', orderable: false, searchable: false },
    { data: 'actions', title: '', orderable: false, searchable: false, className: 'text-right w-20' },
];

const fmtEtb = (amount: number) =>
    `${amount.toLocaleString(undefined, { minimumFractionDigits: 2, maximumFractionDigits: 2 })} ETB`;

export default function ProcurementRequisitionsIndex() {
    const { summary, status_options, priority_options, can } = usePage<PageProps>().props;
    const [statusFilter, setStatusFilter] = useState('all');
    const [priorityFilter, setPriorityFilter] = useState('all');
    const [calendarMode] = useCalendarMode();

    const params = useMemo((): Record<string, string> => {
        const next: Record<string, string> = { calendar_mode: calendarMode };
        if (statusFilter !== 'all') {
            next.status = statusFilter;
        }
        if (priorityFilter !== 'all') {
            next.priority = priorityFilter;
        }
        return next;
    }, [statusFilter, priorityFilter, calendarMode]);

    function handleExport(format: 'csv' | 'xlsx') {
        const exportParams = new URLSearchParams({ format, ...params });
        window.location.href = `/procurement/requisitions/export?${exportParams.toString()}`;
    }

    return (
        <AccessShell
            title="Purchase Requisitions"
            description="Request goods or services, verify Cost Center budget availability, and route for manager approval."
            actions={
                <div className="flex items-center gap-2">
                    <CalendarModeToggle />
                    {can.create && (
                        <Button asChild>
                            <Link href="/procurement/requisitions/create">
                                <Plus /> New Requisition
                            </Link>
                        </Button>
                    )}
                </div>
            }
        >
            <div className="mb-5 grid gap-4 sm:grid-cols-2 lg:grid-cols-4">
                <Card>
                    <CardContent className="p-4">
                        <p className="text-[11px] font-bold tracking-[0.06em] text-muted-foreground uppercase">Drafts</p>
                        <p className="mt-1 font-mono text-xl font-bold text-foreground">{summary.draft_count}</p>
                    </CardContent>
                </Card>
                <Card>
                    <CardContent className="p-4">
                        <p className="text-[11px] font-bold tracking-[0.06em] text-muted-foreground uppercase">Pending Approval</p>
                        <p className="mt-1 font-mono text-xl font-bold text-amber-700">
                            {summary.pending_count}{' '}
                            <span className="text-xs font-normal text-muted-foreground">({fmtEtb(summary.pending_total)})</span>
                        </p>
                    </CardContent>
                </Card>
                <Card>
                    <CardContent className="p-4">
                        <p className="text-[11px] font-bold tracking-[0.06em] text-muted-foreground uppercase">Approved (Ready for PO)</p>
                        <p className="mt-1 font-mono text-xl font-bold text-emerald-700">{summary.approved_unconverted_count}</p>
                    </CardContent>
                </Card>
                <Card>
                    <CardContent className="p-4">
                        <p className="text-[11px] font-bold tracking-[0.06em] text-muted-foreground uppercase">Approved Pipeline Value</p>
                        <p className="mt-1 font-mono text-xl font-bold text-primary">{fmtEtb(summary.approved_unconverted_total)}</p>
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
                <div className="w-48">
                    <Select value={priorityFilter} onValueChange={setPriorityFilter}>
                        <SelectTrigger>
                            <SelectValue placeholder="All priorities" />
                        </SelectTrigger>
                        <SelectContent>
                            <SelectItem value="all">All priorities</SelectItem>
                            {priority_options.map((p) => (
                                <SelectItem key={p.value} value={p.value}>
                                    {p.label}
                                </SelectItem>
                            ))}
                        </SelectContent>
                    </Select>
                </div>
            </div>

            <YajraTable
                ajaxUrl="/procurement/requisitions/data"
                params={params}
                columns={columns}
                order={[0, 'desc']}
                pageLength={25}
                toolbar={<FinanceExportMenu onExport={handleExport} />}
                emptyMessage="No purchase requisitions found."
                searchPlaceholder="Search by PR number or title..."
            />
        </AccessShell>
    );
}
