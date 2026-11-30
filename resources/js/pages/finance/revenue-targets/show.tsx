import { Head, Link, router } from '@inertiajs/react';
import { Edit3, Lock, Trash2 } from 'lucide-react';
import { useState, type ReactNode } from 'react';
import FlashMessage from '../../../components/common/flash-message';
import PageHeader from '../../../components/common/page-header';
import { Badge } from '../../../components/shadcn/badge';
import { Button } from '../../../components/shadcn/button';
import { Dialog, DialogContent, DialogDescription, DialogFooter, DialogHeader, DialogTitle } from '../../../components/shadcn/dialog';
import AppLayout from '../../../layouts/app-layout';

type ScorecardRow = {
    allocation_id: number;
    organizational_unit_id: number;
    team_name: string;
    team_code: string | null;
    deal_type: string;
    target_amount: number;
    won_count: number;
    won_revenue: number;
    variance: number;
    achievement_pct: number;
    invoiced_amount: number;
    collected_amount: number;
    notes: string | null;
};

type Props = {
    batch: {
        id: number;
        target_number: string;
        name: string;
        fiscal_year: string | null;
        duration_label: string;
        starts_on: string;
        ends_on: string;
        currency: string;
        total_target: number;
        status: string;
        status_label: string;
        notes: string | null;
        posted_at: string | null;
        poster_name: string | null;
        creator_name: string | null;
    };
    scorecard: {
        rows: ScorecardRow[];
        totals: {
            target_amount: number;
            won_count: number;
            won_revenue: number;
            variance: number;
            achievement_pct: number;
            invoiced_amount: number;
            collected_amount: number;
        };
    };
    can: { manage: boolean };
};

function fmt(amount: number, currency = 'ETB'): string {
    return `${amount.toLocaleString('en-US', { minimumFractionDigits: 2, maximumFractionDigits: 2 })} ${currency}`;
}

export default function FinanceRevenueTargetShow({ batch, scorecard, can }: Props) {
    const [confirmAction, setConfirmAction] = useState<'post' | 'delete' | null>(null);
    const isDraft = batch.status === 'draft';

    function runConfirmedAction() {
        if (confirmAction === 'post') {
            router.post(`/finance/revenue-targets/${batch.id}/post`, {}, { onFinish: () => setConfirmAction(null) });
        } else if (confirmAction === 'delete') {
            router.delete(`/finance/revenue-targets/${batch.id}`, { onFinish: () => setConfirmAction(null) });
        }
    }

    return (
        <div className="w-full space-y-6">
            <Head title={`${batch.name} (${batch.target_number})`} />
            <PageHeader
                breadcrumbs={[
                    { label: 'Finance' },
                    { label: 'Revenue Targets', href: '/finance/revenue-targets' },
                    { label: batch.target_number },
                ]}
                title={batch.name}
                description={`${batch.target_number} • ${batch.starts_on} to ${batch.ends_on} (${batch.duration_label})`}
                actions={
                    <div className="flex items-center gap-2">
                        <Badge variant={isDraft ? 'secondary' : 'default'} className="gap-1 px-3 py-1">
                            {!isDraft && <Lock className="size-3" />}
                            {batch.status_label}
                        </Badge>
                        {can.manage && isDraft && (
                            <>
                                <Button variant="outline" size="sm" asChild className="rounded-xl">
                                    <Link href={`/finance/revenue-targets/${batch.id}/edit`}>
                                        <Edit3 className="mr-1.5 size-3.5" />
                                        Edit Draft
                                    </Link>
                                </Button>
                                <Button size="sm" onClick={() => setConfirmAction('post')} className="rounded-xl">
                                    <Lock className="mr-1.5 size-3.5" />
                                    Post & Lock
                                </Button>
                                <Button variant="destructive" size="sm" onClick={() => setConfirmAction('delete')} className="rounded-xl">
                                    <Trash2 className="mr-1.5 size-3.5" />
                                    Delete
                                </Button>
                            </>
                        )}
                    </div>
                }
            />

            <FlashMessage />

            <div className="grid gap-4 sm:grid-cols-2 lg:grid-cols-5">
                <div className="rounded-2xl border border-border bg-card p-4">
                    <p className="text-xs font-semibold uppercase tracking-wide text-muted-foreground">Total Target</p>
                    <p className="mt-1 text-xl font-bold text-foreground">{fmt(scorecard.totals.target_amount, batch.currency)}</p>
                </div>
                <div className="rounded-2xl border border-border bg-card p-4">
                    <p className="text-xs font-semibold uppercase tracking-wide text-muted-foreground">Won Revenue</p>
                    <p className="mt-1 text-xl font-bold text-primary">{fmt(scorecard.totals.won_revenue, batch.currency)}</p>
                    <p className="mt-0.5 text-xs text-muted-foreground">{scorecard.totals.won_count} won deals/tenders</p>
                </div>
                <div className="rounded-2xl border border-border bg-card p-4">
                    <p className="text-xs font-semibold uppercase tracking-wide text-muted-foreground">Achievement</p>
                    <p className="mt-1 text-xl font-bold text-foreground">{scorecard.totals.achievement_pct}%</p>
                </div>
                <div className="rounded-2xl border border-border bg-card p-4">
                    <p className="text-xs font-semibold uppercase tracking-wide text-muted-foreground">Finance Invoiced</p>
                    <p className="mt-1 text-xl font-bold text-foreground">{fmt(scorecard.totals.invoiced_amount, batch.currency)}</p>
                </div>
                <div className="rounded-2xl border border-border bg-card p-4">
                    <p className="text-xs font-semibold uppercase tracking-wide text-muted-foreground">Cash Collected</p>
                    <p className="mt-1 text-xl font-bold text-emerald-600">{fmt(scorecard.totals.collected_amount, batch.currency)}</p>
                </div>
            </div>

            <div className="rounded-2xl border border-border bg-card">
                <div className="border-b border-border px-5 py-4">
                    <h2 className="text-base font-bold text-foreground">Team Revenue Scorecard (Target vs. Won vs. Collected)</h2>
                </div>
                <div className="overflow-x-auto">
                    <table className="w-full text-left text-sm">
                        <thead className="border-b border-border bg-muted/40 text-xs font-semibold uppercase tracking-wide text-muted-foreground">
                            <tr>
                                <th className="px-4 py-3">Team / Department</th>
                                <th className="px-4 py-3">Stream</th>
                                <th className="px-4 py-3 text-right">Target</th>
                                <th className="px-4 py-3 text-right">Won Deals</th>
                                <th className="px-4 py-3 text-right">Won Revenue</th>
                                <th className="px-4 py-3 text-right">Variance</th>
                                <th className="px-4 py-3">Achievement</th>
                                <th className="px-4 py-3 text-right">Invoiced</th>
                                <th className="px-4 py-3 text-right">Collected</th>
                            </tr>
                        </thead>
                        <tbody className="divide-y divide-border">
                            {scorecard.rows.map((row) => (
                                <tr key={row.allocation_id} className="hover:bg-muted/20">
                                    <td className="px-4 py-3 font-semibold text-foreground">
                                        {row.team_name}
                                        {row.notes && <div className="text-xs font-normal text-muted-foreground">{row.notes}</div>}
                                    </td>
                                    <td className="px-4 py-3">
                                        <Badge variant="outline" className="capitalize">
                                            {row.deal_type === 'all' ? 'Deals + Tenders' : row.deal_type}
                                        </Badge>
                                    </td>
                                    <td className="px-4 py-3 text-right font-mono">{fmt(row.target_amount, batch.currency)}</td>
                                    <td className="px-4 py-3 text-right font-mono">{row.won_count}</td>
                                    <td className="px-4 py-3 text-right font-mono font-semibold text-primary">
                                        {fmt(row.won_revenue, batch.currency)}
                                    </td>
                                    <td className={`px-4 py-3 text-right font-mono ${row.variance >= 0 ? 'text-emerald-600' : 'text-rose-600'}`}>
                                        {row.variance >= 0 ? '+' : ''}
                                        {fmt(row.variance, batch.currency)}
                                    </td>
                                    <td className="px-4 py-3 min-w-[140px]">
                                        <div className="flex items-center gap-2">
                                            <div className="h-2 flex-1 overflow-hidden rounded-full bg-muted">
                                                <div
                                                    className={`h-full rounded-full ${row.achievement_pct >= 100 ? 'bg-emerald-500' : 'bg-primary'}`}
                                                    style={{ width: `${Math.min(100, row.achievement_pct)}%` }}
                                                />
                                            </div>
                                            <span className="w-12 text-right font-mono text-xs font-semibold">{row.achievement_pct}%</span>
                                        </div>
                                    </td>
                                    <td className="px-4 py-3 text-right font-mono">{fmt(row.invoiced_amount, batch.currency)}</td>
                                    <td className="px-4 py-3 text-right font-mono font-semibold text-emerald-600">
                                        {fmt(row.collected_amount, batch.currency)}
                                    </td>
                                </tr>
                            ))}
                        </tbody>
                    </table>
                </div>
            </div>

            <Dialog open={confirmAction !== null} onOpenChange={(open) => !open && setConfirmAction(null)}>
                <DialogContent className="sm:max-w-md rounded-2xl">
                    <DialogHeader>
                        <DialogTitle>
                            {confirmAction === 'post' ? 'Post & Lock Revenue Target Batch?' : 'Delete Draft Target Batch?'}
                        </DialogTitle>
                        <DialogDescription>
                            {confirmAction === 'post'
                                ? 'Once posted, this revenue target batch becomes immutable and cannot be edited or deleted.'
                                : 'This draft target batch and all its team allocations will be permanently removed.'}
                        </DialogDescription>
                    </DialogHeader>
                    <DialogFooter>
                        <Button variant="outline" onClick={() => setConfirmAction(null)} className="rounded-xl">
                            Cancel
                        </Button>
                        <Button
                            variant={confirmAction === 'delete' ? 'destructive' : 'default'}
                            onClick={runConfirmedAction}
                            className="rounded-xl"
                        >
                            {confirmAction === 'post' ? 'Post & Lock' : 'Delete Draft'}
                        </Button>
                    </DialogFooter>
                </DialogContent>
            </Dialog>
        </div>
    );
}

FinanceRevenueTargetShow.layout = (page: ReactNode) => <AppLayout>{page}</AppLayout>;
