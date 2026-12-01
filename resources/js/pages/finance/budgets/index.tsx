import { useMemo, useState } from 'react';
import { Link, usePage } from '@inertiajs/react';
import { Lock, Plus } from 'lucide-react';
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
        posted_count: number;
        posted_total: number;
        draft_total: number;
    };
    fiscal_years: { id: number; label: string }[];
    status_options: { value: string; label: string }[];
    can: { manage: boolean };
};

const columns: YajraColumn[] = [
    { data: 'budget_number', title: 'Budget #' },
    { data: 'name', title: 'Budget Name' },
    { data: 'window_label', title: 'Duration & Window', orderable: false, searchable: false },
    { data: 'cost_centers_count', title: 'Cost Centers', orderable: false, searchable: false },
    { data: 'total_amount', title: 'Total Allocated' },
    { data: 'status_badge', title: 'Status', orderable: false, searchable: false },
    { data: 'actions', title: '', orderable: false, searchable: false, className: 'text-right w-20' },
];

const fmtEtb = (amount: number) =>
    `${amount.toLocaleString(undefined, { minimumFractionDigits: 2, maximumFractionDigits: 2 })} ETB`;

export default function FinanceBudgetsIndex() {
    const { summary, fiscal_years, status_options, can } = usePage<PageProps>().props;
    const [statusFilter, setStatusFilter] = useState('all');
    const [fiscalYearId, setFiscalYearId] = useState('all');
    const [calendarMode] = useCalendarMode();

    const params = useMemo((): Record<string, string> => {
        const next: Record<string, string> = { calendar_mode: calendarMode };
        if (statusFilter !== 'all') {
            next.status = statusFilter;
        }
        if (fiscalYearId !== 'all') {
            next.fiscal_year_id = fiscalYearId;
        }
        return next;
    }, [statusFilter, fiscalYearId, calendarMode]);

    function handleExport(format: 'csv' | 'xlsx') {
        const exportParams = new URLSearchParams({ format, ...params });
        window.location.href = `/finance/budgets/export?${exportParams.toString()}`;
    }

    return (
        <AccessShell
            title="Budgets (Dynamic Duration & Immutable Posting)"
            description="Prepare cost center budgets for any duration (e.g. 3 months / quarterly, monthly, semi-annual, annual, or custom). Once posted, a budget is permanently locked."
            actions={
                <div className="flex items-center gap-2">
                    <CalendarModeToggle />
                    {can.manage && (
                        <Button asChild>
                            <Link href="/finance/budgets/create">
                                <Plus /> New Budget
                            </Link>
                        </Button>
                    )}
                </div>
            }
        >
            <div className="mb-5 grid gap-4 sm:grid-cols-2 lg:grid-cols-4">
                <Card>
                    <CardContent className="p-4">
                        <p className="text-[11px] font-bold tracking-[0.06em] text-muted-foreground uppercase">Draft Budgets</p>
                        <p className="mt-1 font-mono text-xl font-bold text-amber-700">{summary.draft_count}</p>
                        <p className="mt-0.5 font-mono text-xs text-muted-foreground">{fmtEtb(summary.draft_total)}</p>
                    </CardContent>
                </Card>
                <Card>
                    <CardContent className="p-4">
                        <div className="flex items-center justify-between">
                            <p className="text-[11px] font-bold tracking-[0.06em] text-muted-foreground uppercase">Posted (Locked)</p>
                            <Lock className="size-3.5 text-emerald-600" />
                        </div>
                        <p className="mt-1 font-mono text-xl font-bold text-emerald-700">{summary.posted_count}</p>
                        <p className="mt-0.5 text-xs text-muted-foreground">Immutable budget periods</p>
                    </CardContent>
                </Card>
                <Card className="sm:col-span-2">
                    <CardContent className="p-4">
                        <p className="text-[11px] font-bold tracking-[0.06em] text-muted-foreground uppercase">Total Posted Budget Value</p>
                        <p className="mt-1 font-mono text-xl font-bold text-primary">{fmtEtb(summary.posted_total)}</p>
                        <p className="mt-0.5 text-xs text-muted-foreground">Feeds Budget vs. Actual, Alerts &amp; Procurement checks</p>
                    </CardContent>
                </Card>
            </div>

            <div className="mb-4 flex flex-wrap items-center gap-3">
                <div className="w-48">
                    <Select value={statusFilter} onValueChange={setStatusFilter}>
                        <SelectTrigger>
                            <SelectValue placeholder="All statuses" />
                        </SelectTrigger>
                        <SelectContent>
                            <SelectItem value="all">All Statuses</SelectItem>
                            {status_options.map((s) => (
                                <SelectItem key={s.value} value={s.value}>
                                    {s.label}
                                </SelectItem>
                            ))}
                        </SelectContent>
                    </Select>
                </div>

                <div className="w-52">
                    <Select value={fiscalYearId} onValueChange={setFiscalYearId}>
                        <SelectTrigger>
                            <SelectValue placeholder="All fiscal years" />
                        </SelectTrigger>
                        <SelectContent>
                            <SelectItem value="all">All Fiscal Years</SelectItem>
                            {fiscal_years.map((y) => (
                                <SelectItem key={y.id} value={String(y.id)}>
                                    {y.label}
                                </SelectItem>
                            ))}
                        </SelectContent>
                    </Select>
                </div>
            </div>

            <YajraTable
                ajaxUrl="/finance/budgets/data"
                params={params}
                columns={columns}
                order={[0, 'desc']}
                pageLength={25}
                toolbar={<FinanceExportMenu onExport={handleExport} />}
                emptyMessage="No budgets created yet."
                searchPlaceholder="Search by budget number or name..."
            />
        </AccessShell>
    );
}
