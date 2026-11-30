import { Head, Link, router } from '@inertiajs/react';
import { Lock, Plus, TrendingUp } from 'lucide-react';
import { type ReactNode } from 'react';
import FlashMessage from '../../../components/common/flash-message';
import PageHeader from '../../../components/common/page-header';
import { Badge } from '../../../components/shadcn/badge';
import { Button } from '../../../components/shadcn/button';
import AppLayout from '../../../layouts/app-layout';

type BatchRow = {
    id: number;
    target_number: string;
    name: string;
    fiscal_year: string | null;
    duration_label: string;
    starts_on: string;
    ends_on: string;
    currency: string;
    status: string;
    status_label: string;
    allocations_count: number;
    posted_at: string | null;
    poster_name: string | null;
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

type Props = {
    batches: BatchRow[];
    summary: {
        posted_count: number;
        draft_count: number;
        total_target: number;
        total_won: number;
        total_collected: number;
    };
    filters: { status: string };
    can: { manage: boolean };
};

function fmt(amount: number, currency = 'ETB'): string {
    return `${amount.toLocaleString('en-US', { minimumFractionDigits: 2, maximumFractionDigits: 2 })} ${currency}`;
}

export default function FinanceRevenueTargetsIndex({ batches, summary, filters, can }: Props) {
    const overallPct = summary.total_target > 0 ? Math.round((summary.total_won / summary.total_target) * 1000) / 10 : 0;

    return (
        <div className="w-full space-y-6">
            <Head title="Team Revenue Targets" />
            <PageHeader
                variant="hero"
                breadcrumbs={[{ label: 'Finance' }, { label: 'Revenue Targets' }]}
                title="Team Revenue Targets"
                description="Dynamic-duration revenue targets (Monthly, Quarterly, Semi-Annual, Annual, or Custom) tracked against Won Deals, Tenders, and Finance Collections."
                actions={
                    can.manage ? (
                        <Button asChild className="rounded-xl">
                            <Link href="/finance/revenue-targets/create">
                                <Plus className="mr-1.5 size-4" />
                                New Target Batch
                            </Link>
                        </Button>
                    ) : undefined
                }
            />

            <FlashMessage />

            <div className="grid gap-4 sm:grid-cols-2 lg:grid-cols-4">
                <div className="rounded-2xl border border-border bg-card p-5">
                    <p className="text-xs font-semibold uppercase tracking-wide text-muted-foreground">Posted Target Total</p>
                    <p className="mt-1.5 text-2xl font-bold text-foreground">{fmt(summary.total_target)}</p>
                    <p className="mt-1 text-xs text-muted-foreground">
                        {summary.posted_count} locked • {summary.draft_count} draft
                    </p>
                </div>
                <div className="rounded-2xl border border-border bg-card p-5">
                    <p className="text-xs font-semibold uppercase tracking-wide text-muted-foreground">Won Revenue (Deals + Tenders)</p>
                    <p className="mt-1.5 text-2xl font-bold text-primary">{fmt(summary.total_won)}</p>
                </div>
                <div className="rounded-2xl border border-border bg-card p-5">
                    <p className="text-xs font-semibold uppercase tracking-wide text-muted-foreground">Overall Achievement</p>
                    <p className="mt-1.5 text-2xl font-bold text-foreground">{overallPct}%</p>
                </div>
                <div className="rounded-2xl border border-border bg-card p-5">
                    <p className="text-xs font-semibold uppercase tracking-wide text-muted-foreground">Finance Cash Collected</p>
                    <p className="mt-1.5 text-2xl font-bold text-emerald-600">{fmt(summary.total_collected)}</p>
                </div>
            </div>

            <div className="rounded-2xl border border-border bg-card">
                <div className="flex items-center justify-between border-b border-border p-4">
                    <div className="flex items-center gap-2">
                        {['', 'posted', 'draft'].map((st) => (
                            <Button
                                key={st || 'all'}
                                size="sm"
                                variant={(filters.status || '') === st ? 'default' : 'outline'}
                                onClick={() => router.get('/finance/revenue-targets', st ? { status: st } : {}, { preserveState: true, replace: true })}
                                className="h-8 rounded-lg text-xs"
                            >
                                {st === '' ? 'All' : st === 'posted' ? 'Posted & Locked' : 'Drafts'}
                            </Button>
                        ))}
                    </div>
                </div>

                <div className="overflow-x-auto">
                    <table className="w-full text-left text-sm">
                        <thead className="border-b border-border bg-muted/40 text-xs font-semibold uppercase tracking-wide text-muted-foreground">
                            <tr>
                                <th className="px-4 py-3">Target Batch</th>
                                <th className="px-4 py-3">Window</th>
                                <th className="px-4 py-3">Status</th>
                                <th className="px-4 py-3 text-right">Target</th>
                                <th className="px-4 py-3 text-right">Won Revenue</th>
                                <th className="px-4 py-3">Achievement</th>
                                <th className="px-4 py-3 text-right">Collected</th>
                            </tr>
                        </thead>
                        <tbody className="divide-y divide-border">
                            {batches.length === 0 ? (
                                <tr>
                                    <td colSpan={7} className="px-4 py-12 text-center text-muted-foreground">
                                        <TrendingUp className="mx-auto mb-2 size-8 opacity-30" />
                                        No revenue target batches created yet.
                                    </td>
                                </tr>
                            ) : (
                                batches.map((b) => (
                                    <tr key={b.id} className="hover:bg-muted/20">
                                        <td className="px-4 py-3">
                                            <Link href={`/finance/revenue-targets/${b.id}`} className="font-semibold text-foreground hover:text-primary">
                                                {b.name}
                                            </Link>
                                            <div className="mt-0.5 text-xs text-muted-foreground">
                                                <span className="font-mono">{b.target_number}</span> • {b.allocations_count} teams
                                            </div>
                                        </td>
                                        <td className="px-4 py-3">
                                            <div className="font-mono text-xs text-foreground">
                                                {b.starts_on} → {b.ends_on}
                                            </div>
                                            <div className="text-[11px] text-muted-foreground">{b.duration_label}</div>
                                        </td>
                                        <td className="px-4 py-3">
                                            <Badge variant={b.status === 'posted' ? 'default' : 'secondary'} className="gap-1">
                                                {b.status === 'posted' && <Lock className="size-3" />}
                                                {b.status_label}
                                            </Badge>
                                        </td>
                                        <td className="px-4 py-3 text-right font-semibold">{fmt(b.totals.target_amount, b.currency)}</td>
                                        <td className="px-4 py-3 text-right font-semibold text-primary">
                                            {fmt(b.totals.won_revenue, b.currency)}
                                            <div className="text-[11px] font-normal text-muted-foreground">{b.totals.won_count} won</div>
                                        </td>
                                        <td className="px-4 py-3 min-w-[140px]">
                                            <div className="flex items-center gap-2">
                                                <div className="h-2 flex-1 overflow-hidden rounded-full bg-muted">
                                                    <div
                                                        className={`h-full rounded-full ${b.totals.achievement_pct >= 100 ? 'bg-emerald-500' : 'bg-primary'}`}
                                                        style={{ width: `${Math.min(100, b.totals.achievement_pct)}%` }}
                                                    />
                                                </div>
                                                <span className="w-12 text-right font-mono text-xs font-semibold">
                                                    {b.totals.achievement_pct}%
                                                </span>
                                            </div>
                                        </td>
                                        <td className="px-4 py-3 text-right font-medium text-emerald-600">
                                            {fmt(b.totals.collected_amount, b.currency)}
                                        </td>
                                    </tr>
                                ))
                            )}
                        </tbody>
                    </table>
                </div>
            </div>
        </div>
    );
}

FinanceRevenueTargetsIndex.layout = (page: ReactNode) => <AppLayout>{page}</AppLayout>;
