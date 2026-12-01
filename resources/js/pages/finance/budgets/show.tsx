import { useState } from 'react';
import { Link, router, usePage } from '@inertiajs/react';
import { ArrowLeft, FileEdit, Lock, Trash2 } from 'lucide-react';
import AccessShell from '@/components/access/access-shell';
import { Button } from '@/components/shadcn/button';
import { Card, CardContent, CardHeader, CardTitle } from '@/components/shadcn/card';
import {
    Dialog,
    DialogContent,
    DialogDescription,
    DialogFooter,
    DialogHeader,
    DialogTitle,
} from '@/components/shadcn/dialog';
import { formatFinanceDate, useCalendarMode } from '@/lib/ethiopian-calendar';

type AllocationDetail = {
    id: number;
    cost_center_id: number;
    cost_center_code: string;
    cost_center_name: string;
    budget_amount: number;
    actual_spend: number;
    remaining: number;
    utilization_pct: number;
    notes: string | null;
};

type BudgetDetail = {
    id: number;
    budget_number: string;
    name: string;
    fiscal_year_name: string | null;
    duration_months: number | null;
    duration_label: string;
    starts_on: string;
    ends_on: string;
    currency: string;
    total_amount: number;
    status: string;
    status_label: string;
    status_tone: string;
    notes: string | null;
    created_by_name: string | null;
    posted_by_name: string | null;
    posted_at: string | null;
    allocations: AllocationDetail[];
};

type PageProps = {
    budget: BudgetDetail;
    can: {
        update: boolean;
        post: boolean;
        delete: boolean;
    };
};

const fmtMoney = (amount: number, currency: string) =>
    `${amount.toLocaleString(undefined, { minimumFractionDigits: 2, maximumFractionDigits: 2 })} ${currency}`;

export default function FinanceBudgetShow() {
    const { budget, can } = usePage<PageProps>().props;
    const [calendarMode] = useCalendarMode();
    const isPosted = budget.status === 'posted';
    const [postOpen, setPostOpen] = useState(false);
    const [deleteOpen, setDeleteOpen] = useState(false);
    const [submitting, setSubmitting] = useState(false);

    function confirmPost() {
        setSubmitting(true);
        router.post(`/finance/budgets/${budget.id}/post`, {}, {
            onFinish: () => {
                setSubmitting(false);
                setPostOpen(false);
            },
        });
    }

    function confirmDelete() {
        setSubmitting(true);
        router.delete(`/finance/budgets/${budget.id}`, {
            onFinish: () => {
                setSubmitting(false);
                setDeleteOpen(false);
            },
        });
    }

    const totalActual = budget.allocations.reduce((sum, a) => sum + a.actual_spend, 0);
    const totalRemaining = budget.total_amount - totalActual;

    return (
        <AccessShell
            title={`${budget.budget_number} — ${budget.name}`}
            description={`${budget.duration_label} · ${formatFinanceDate(budget.starts_on, calendarMode)} → ${formatFinanceDate(budget.ends_on, calendarMode)}`}
            actions={
                <div className="flex flex-wrap items-center gap-2">
                    <Button variant="outline" asChild>
                        <Link href="/finance/budgets">
                            <ArrowLeft /> Back
                        </Link>
                    </Button>
                    {can.update && (
                        <Button variant="outline" asChild>
                            <Link href={`/finance/budgets/${budget.id}/edit`}>
                                <FileEdit /> Edit Draft
                            </Link>
                        </Button>
                    )}
                    {can.post && (
                        <Button className="bg-emerald-600 text-white hover:bg-emerald-700" onClick={() => setPostOpen(true)}>
                            <Lock /> Post &amp; Lock Budget
                        </Button>
                    )}
                    {can.delete && (
                        <Button variant="destructive" onClick={() => setDeleteOpen(true)}>
                            <Trash2 /> Delete Draft
                        </Button>
                    )}
                </div>
            }
        >
            {isPosted ? (
                <div className="mb-5 flex items-center gap-3 rounded-xl border border-emerald-200 bg-emerald-50 px-4 py-3 text-sm text-emerald-900">
                    <Lock className="size-4 shrink-0 text-emerald-700" />
                    <div>
                        <span className="font-semibold">Posted &amp; Permanently Locked.</span> This budget was posted
                        {budget.posted_by_name ? ` by ${budget.posted_by_name}` : ''} and can no longer be modified or deleted.
                    </div>
                </div>
            ) : (
                <div className="mb-5 rounded-xl border border-amber-200 bg-amber-50 px-4 py-3 text-sm text-amber-900">
                    <span className="font-semibold">Draft Budget.</span> Review all Cost Center allocations carefully — once you click{' '}
                    <strong>Post &amp; Lock Budget</strong>, no further changes will be allowed.
                </div>
            )}

            <div className="mb-5 grid gap-4 sm:grid-cols-2 lg:grid-cols-4">
                <Card>
                    <CardContent className="p-4">
                        <p className="text-[11px] font-bold tracking-[0.06em] text-muted-foreground uppercase">Budget Window</p>
                        <p className="mt-1 font-mono text-sm font-semibold">{budget.duration_label}</p>
                        <p className="mt-0.5 text-xs text-muted-foreground">{budget.fiscal_year_name ?? 'Standalone'}</p>
                    </CardContent>
                </Card>
                <Card>
                    <CardContent className="p-4">
                        <p className="text-[11px] font-bold tracking-[0.06em] text-muted-foreground uppercase">Total Allocated</p>
                        <p className="mt-1 font-mono text-xl font-bold text-primary">
                            {fmtMoney(budget.total_amount, budget.currency)}
                        </p>
                    </CardContent>
                </Card>
                <Card>
                    <CardContent className="p-4">
                        <p className="text-[11px] font-bold tracking-[0.06em] text-muted-foreground uppercase">Window Actual Spend</p>
                        <p className="mt-1 font-mono text-xl font-bold text-foreground">{fmtMoney(totalActual, budget.currency)}</p>
                    </CardContent>
                </Card>
                <Card>
                    <CardContent className="p-4">
                        <p className="text-[11px] font-bold tracking-[0.06em] text-muted-foreground uppercase">Remaining Balance</p>
                        <p className={`mt-1 font-mono text-xl font-bold ${totalRemaining < 0 ? 'text-red-700' : 'text-emerald-700'}`}>
                            {fmtMoney(totalRemaining, budget.currency)}
                        </p>
                    </CardContent>
                </Card>
            </div>

            <Card>
                <CardHeader className="pb-3">
                    <CardTitle className="text-base">Cost Center Allocations ({budget.allocations.length})</CardTitle>
                </CardHeader>
                <CardContent className="p-0">
                    <div className="overflow-x-auto">
                        <table className="w-full text-sm">
                            <thead className="border-y border-border bg-muted/40 text-xs text-muted-foreground uppercase">
                                <tr>
                                    <th className="px-4 py-2.5 text-left">Cost Center</th>
                                    <th className="px-4 py-2.5 text-right">Budget</th>
                                    <th className="px-4 py-2.5 text-right">Actual Spend</th>
                                    <th className="px-4 py-2.5 text-right">Remaining</th>
                                    <th className="w-40 px-4 py-2.5 text-right">Utilization</th>
                                </tr>
                            </thead>
                            <tbody className="divide-y divide-border">
                                {budget.allocations.map((row) => (
                                    <tr key={row.id}>
                                        <td className="px-4 py-3">
                                            <span className="font-mono text-xs font-semibold">{row.cost_center_code}</span>
                                            <span className="ml-2 font-medium text-foreground">{row.cost_center_name}</span>
                                            {row.notes && <p className="mt-0.5 text-xs text-muted-foreground">{row.notes}</p>}
                                        </td>
                                        <td className="px-4 py-3 text-right font-mono text-xs font-semibold">
                                            {fmtMoney(row.budget_amount, budget.currency)}
                                        </td>
                                        <td className="px-4 py-3 text-right font-mono text-xs">
                                            {fmtMoney(row.actual_spend, budget.currency)}
                                        </td>
                                        <td
                                            className={`px-4 py-3 text-right font-mono text-xs font-semibold ${
                                                row.remaining < 0 ? 'text-red-700' : 'text-emerald-700'
                                            }`}
                                        >
                                            {fmtMoney(row.remaining, budget.currency)}
                                        </td>
                                        <td className="px-4 py-3">
                                            <div className="flex items-center justify-end gap-2">
                                                <div className="h-2 w-20 overflow-hidden rounded-full bg-muted">
                                                    <div
                                                        className={`h-full ${
                                                            row.utilization_pct >= 100
                                                                ? 'bg-red-600'
                                                                : row.utilization_pct >= 80
                                                                  ? 'bg-amber-500'
                                                                  : 'bg-emerald-600'
                                                        }`}
                                                        style={{ width: `${Math.min(100, row.utilization_pct)}%` }}
                                                    />
                                                </div>
                                                <span className="w-11 text-right font-mono text-xs">{row.utilization_pct}%</span>
                                            </div>
                                        </td>
                                    </tr>
                                ))}
                            </tbody>
                        </table>
                    </div>
                </CardContent>
            </Card>

            {budget.notes && (
                <Card className="mt-5">
                    <CardHeader className="pb-2">
                        <CardTitle className="text-sm">Notes</CardTitle>
                    </CardHeader>
                    <CardContent>
                        <p className="whitespace-pre-wrap text-sm text-muted-foreground">{budget.notes}</p>
                    </CardContent>
                </Card>
            )}

            <Dialog open={postOpen} onOpenChange={setPostOpen}>
                <DialogContent>
                    <DialogHeader>
                        <DialogTitle>Post &amp; Permanently Lock Budget</DialogTitle>
                        <DialogDescription>
                            You are about to post <strong>{budget.budget_number}</strong> ({fmtMoney(budget.total_amount, budget.currency)}) for{' '}
                            <strong>{budget.duration_label}</strong>. Once posted, this budget is permanently locked and cannot be edited or deleted.
                        </DialogDescription>
                    </DialogHeader>
                    <DialogFooter>
                        <Button type="button" variant="outline" onClick={() => setPostOpen(false)} disabled={submitting}>
                            Cancel
                        </Button>
                        <Button
                            type="button"
                            className="bg-emerald-600 text-white hover:bg-emerald-700"
                            onClick={confirmPost}
                            disabled={submitting}
                        >
                            <Lock className="size-4" /> {submitting ? 'Posting…' : 'Confirm & Lock Budget'}
                        </Button>
                    </DialogFooter>
                </DialogContent>
            </Dialog>

            <Dialog open={deleteOpen} onOpenChange={setDeleteOpen}>
                <DialogContent>
                    <DialogHeader>
                        <DialogTitle>Delete Draft Budget</DialogTitle>
                        <DialogDescription>
                            Are you sure you want to permanently delete draft budget <strong>{budget.budget_number}</strong> ({budget.name})?
                        </DialogDescription>
                    </DialogHeader>
                    <DialogFooter>
                        <Button type="button" variant="outline" onClick={() => setDeleteOpen(false)} disabled={submitting}>
                            Cancel
                        </Button>
                        <Button type="button" variant="destructive" onClick={confirmDelete} disabled={submitting}>
                            {submitting ? 'Deleting…' : 'Delete Draft'}
                        </Button>
                    </DialogFooter>
                </DialogContent>
            </Dialog>
        </AccessShell>
    );
}
