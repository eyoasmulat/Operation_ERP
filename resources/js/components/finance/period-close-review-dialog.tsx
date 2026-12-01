import { useEffect, useState } from 'react';
import { Link, router } from '@inertiajs/react';
import { AlertTriangle, CheckCircle2, ExternalLink, Landmark, Loader2, Lock, ReceiptText, ShieldAlert } from 'lucide-react';
import { Badge } from '../shadcn/badge';
import { Button } from '../shadcn/button';
import { Dialog, DialogContent, DialogDescription, DialogFooter, DialogHeader, DialogTitle } from '../shadcn/dialog';
import type { FiscalPeriodItem } from './fiscal-year-panel';

type ReviewItemPreview = {
    id: number;
    number: string;
    date: string;
    total: number;
    currency: string;
    title?: string;
    status?: string;
};

type BankAccountReconRow = {
    id: number;
    name: string;
    bank_name: string;
    account_number: string | null;
    currency: string;
    is_reconciled: boolean;
    latest_statement_date: string | null;
};

type CloseReviewPayload = {
    period: {
        id: number;
        name: string;
        starts_on: string;
        ends_on: string;
        starts_on_ec: string;
        ends_on_ec: string;
        is_closed: boolean;
    };
    can_close: boolean;
    blocking_reason: string | null;
    warnings_count: number;
    snapshot: {
        posted_journals_count: number;
        total_revenue: number;
        total_expenses: number;
        net_profit: number;
    };
    tax_snapshot: {
        net_vat_payable: number;
        wht_payable: number;
        wht_receivable: number;
    };
    draft_invoices: {
        count: number;
        total: number;
        items: ReviewItemPreview[];
    };
    draft_bills: {
        count: number;
        total: number;
        items: ReviewItemPreview[];
    };
    pending_expenses: {
        count: number;
        total: number;
        items: ReviewItemPreview[];
    };
    bank_reconciliations: {
        total_accounts: number;
        reconciled_count: number;
        unreconciled_count: number;
        accounts: BankAccountReconRow[];
    };
};

type PeriodCloseReviewDialogProps = {
    period: FiscalPeriodItem | null;
    onOpenChange: (open: boolean) => void;
    onOpenTaxSummary?: (period: FiscalPeriodItem) => void;
};

function fmtMoney(amount: number, currency = 'ETB'): string {
    return `${currency} ${amount.toLocaleString(undefined, { minimumFractionDigits: 2, maximumFractionDigits: 2 })}`;
}

export default function PeriodCloseReviewDialog({ period, onOpenChange, onOpenTaxSummary }: PeriodCloseReviewDialogProps) {
    const [loading, setLoading] = useState(false);
    const [closing, setClosing] = useState(false);
    const [error, setError] = useState<string | null>(null);
    const [data, setData] = useState<CloseReviewPayload | null>(null);

    useEffect(() => {
        if (!period) {
            setData(null);
            setError(null);
            return;
        }

        let cancelled = false;
        setLoading(true);
        setError(null);

        fetch(`/finance/fiscal-periods/${period.id}/close-review`, {
            headers: { Accept: 'application/json' },
        })
            .then(async (res) => {
                if (!res.ok) {
                    throw new Error('Failed to load period close readiness.');
                }
                return (await res.json()) as CloseReviewPayload;
            })
            .then((payload) => {
                if (!cancelled) {
                    setData(payload);
                }
            })
            .catch((err: unknown) => {
                if (!cancelled) {
                    setError(err instanceof Error ? err.message : 'Unable to load period review.');
                }
            })
            .finally(() => {
                if (!cancelled) {
                    setLoading(false);
                }
            });

        return () => {
            cancelled = true;
        };
    }, [period]);

    function handleConfirmClose() {
        if (!period || !data?.can_close || closing) {
            return;
        }

        setClosing(true);
        router.post(
            `/finance/fiscal-periods/${period.id}/close`,
            {},
            {
                preserveScroll: true,
                onSuccess: () => onOpenChange(false),
                onFinish: () => setClosing(false),
            },
        );
    }

    return (
        <Dialog open={period !== null} onOpenChange={onOpenChange}>
            <DialogContent className="max-h-[90vh] overflow-y-auto sm:max-w-2xl">
                <DialogHeader>
                    <DialogTitle className="flex items-center gap-2">
                        <Lock className="size-4 text-primary" />
                        Month-End Close Review {period ? `— ${period.name}` : ''}
                    </DialogTitle>
                    <DialogDescription>
                        {data ? (
                            <span className="flex flex-wrap items-center gap-x-2 gap-y-0.5 text-xs">
                                <span className="font-mono">
                                    {data.period.starts_on} → {data.period.ends_on}
                                </span>
                                <span className="text-muted-foreground/60">·</span>
                                <span>
                                    {data.period.starts_on_ec} → {data.period.ends_on_ec}
                                </span>
                            </span>
                        ) : (
                            'Verify unposted drafts, bank reconciliations, and tax balances before locking this period.'
                        )}
                    </DialogDescription>
                </DialogHeader>

                {loading && (
                    <div className="flex items-center justify-center gap-2 py-12 text-xs text-muted-foreground">
                        <Loader2 className="size-4 animate-spin" />
                        Checking unposted transactions, bank reconciliations, and ledger balances…
                    </div>
                )}

                {error && !loading && (
                    <div className="rounded-lg border border-destructive/40 bg-destructive/5 px-4 py-3 text-xs text-destructive">
                        {error}
                    </div>
                )}

                {data && !loading && (
                    <div className="space-y-5">
                        {/* Blocking Banner */}
                        {!data.can_close && data.blocking_reason && (
                            <div className="flex items-start gap-2.5 rounded-lg border border-destructive/40 bg-destructive/5 px-3.5 py-3 text-xs text-destructive">
                                <ShieldAlert className="mt-0.5 size-4 shrink-0" />
                                <div>
                                    <p className="font-semibold">Period cannot be closed yet</p>
                                    <p className="mt-0.5">{data.blocking_reason}</p>
                                </div>
                            </div>
                        )}

                        {/* Warning / Ready Summary Banner */}
                        {data.can_close && data.warnings_count > 0 && (
                            <div className="flex items-start gap-2.5 rounded-lg border border-amber-300 bg-amber-50 px-3.5 py-3 text-xs text-amber-900">
                                <AlertTriangle className="mt-0.5 size-4 shrink-0 text-amber-600" />
                                <div>
                                    <p className="font-semibold">
                                        {data.warnings_count} item(s) need attention before closing
                                    </p>
                                    <p className="mt-0.5 text-amber-800/90">
                                        Review the unposted drafts or unreconciled bank accounts below. Once closed, drafts dated in
                                        this period must be redated to an open period before posting.
                                    </p>
                                </div>
                            </div>
                        )}

                        {data.can_close && data.warnings_count === 0 && (
                            <div className="flex items-start gap-2.5 rounded-lg border border-emerald-200 bg-emerald-50 px-3.5 py-3 text-xs text-emerald-900">
                                <CheckCircle2 className="mt-0.5 size-4 shrink-0 text-emerald-600" />
                                <div>
                                    <p className="font-semibold">Ready to close</p>
                                    <p className="mt-0.5 text-emerald-800/90">
                                        No unposted drafts, pending expenses, or unreconciled bank accounts were found for this period.
                                    </p>
                                </div>
                            </div>
                        )}

                        {/* Financial Snapshot KPI Cards */}
                        <div>
                            <div className="mb-2 flex items-center justify-between">
                                <h4 className="text-[11px] font-bold tracking-wider text-muted-foreground uppercase">
                                    Period Ledger Snapshot ({data.snapshot.posted_journals_count} posted journal
                                    {data.snapshot.posted_journals_count === 1 ? '' : 's'})
                                </h4>
                                {period && onOpenTaxSummary && (
                                    <button
                                        type="button"
                                        onClick={() => {
                                            onOpenChange(false);
                                            onOpenTaxSummary(period);
                                        }}
                                        className="inline-flex items-center gap-1 text-xs font-medium text-primary hover:underline"
                                    >
                                        <ReceiptText className="size-3.5" />
                                        Full VAT & WHT Summary
                                    </button>
                                )}
                            </div>
                            <div className="grid grid-cols-2 gap-2.5 sm:grid-cols-4">
                                <div className="rounded-lg border border-border bg-muted/20 p-3">
                                    <div className="text-[11px] text-muted-foreground">Revenue</div>
                                    <div className="mt-1 font-mono text-sm font-bold text-foreground">
                                        {fmtMoney(data.snapshot.total_revenue)}
                                    </div>
                                </div>
                                <div className="rounded-lg border border-border bg-muted/20 p-3">
                                    <div className="text-[11px] text-muted-foreground">Expenses</div>
                                    <div className="mt-1 font-mono text-sm font-bold text-foreground">
                                        {fmtMoney(data.snapshot.total_expenses)}
                                    </div>
                                </div>
                                <div className="rounded-lg border border-border bg-muted/20 p-3">
                                    <div className="text-[11px] text-muted-foreground">Net Profit</div>
                                    <div
                                        className={`mt-1 font-mono text-sm font-bold ${
                                            data.snapshot.net_profit >= 0 ? 'text-emerald-700' : 'text-rose-600'
                                        }`}
                                    >
                                        {fmtMoney(data.snapshot.net_profit)}
                                    </div>
                                </div>
                                <div className="rounded-lg border border-border bg-muted/20 p-3">
                                    <div className="text-[11px] text-muted-foreground">
                                        {data.tax_snapshot.net_vat_payable >= 0 ? 'Net VAT Payable' : 'Net VAT Credit'}
                                    </div>
                                    <div className="mt-1 font-mono text-sm font-bold text-foreground">
                                        {fmtMoney(Math.abs(data.tax_snapshot.net_vat_payable))}
                                    </div>
                                </div>
                            </div>
                        </div>

                        {/* Pre-Close Checklist */}
                        <div className="space-y-3">
                            <h4 className="text-[11px] font-bold tracking-wider text-muted-foreground uppercase">
                                Pre-Close Checklist
                            </h4>

                            {/* Draft Invoices */}
                            <ChecklistSection
                                title="Draft Customer Invoices"
                                count={data.draft_invoices.count}
                                total={data.draft_invoices.total}
                                items={data.draft_invoices.items}
                                itemHref={(item) => `/finance/invoices/${item.id}`}
                                emptyLabel="No unposted draft invoices dated in this period."
                            />

                            {/* Draft Bills */}
                            <ChecklistSection
                                title="Draft Vendor Bills"
                                count={data.draft_bills.count}
                                total={data.draft_bills.total}
                                items={data.draft_bills.items}
                                itemHref={(item) => `/finance/bills/${item.id}`}
                                emptyLabel="No unposted draft vendor bills dated in this period."
                            />

                            {/* Pending Expenses */}
                            <ChecklistSection
                                title="Pending Employee Expenses"
                                count={data.pending_expenses.count}
                                total={data.pending_expenses.total}
                                items={data.pending_expenses.items}
                                itemHref={(item) => `/finance/expenses/${item.id}`}
                                emptyLabel="No submitted or unpaid employee expenses dated in this period."
                            />

                            {/* Bank Reconciliations */}
                            <div className="rounded-lg border border-border bg-card p-3">
                                <div className="flex items-center justify-between gap-2">
                                    <div className="flex items-center gap-2">
                                        {data.bank_reconciliations.unreconciled_count === 0 ? (
                                            <CheckCircle2 className="size-4 text-emerald-600" />
                                        ) : (
                                            <AlertTriangle className="size-4 text-amber-500" />
                                        )}
                                        <span className="text-xs font-semibold text-foreground">Bank Reconciliations</span>
                                    </div>
                                    <div className="flex items-center gap-2">
                                        <Badge
                                            variant={
                                                data.bank_reconciliations.unreconciled_count === 0 ? 'secondary' : 'destructive'
                                            }
                                        >
                                            {data.bank_reconciliations.reconciled_count}/{data.bank_reconciliations.total_accounts}{' '}
                                            reconciled
                                        </Badge>
                                        <Link
                                            href="/finance/bank-accounts"
                                            className="inline-flex items-center gap-1 text-[11px] font-medium text-primary hover:underline"
                                        >
                                            Bank Accounts <ExternalLink className="size-3" />
                                        </Link>
                                    </div>
                                </div>

                                {data.bank_reconciliations.accounts.length === 0 ? (
                                    <p className="mt-1.5 pl-6 text-xs text-muted-foreground">No active bank accounts configured.</p>
                                ) : (
                                    <div className="mt-2 divide-y divide-border/60 rounded-md border border-border/60 bg-muted/10">
                                        {data.bank_reconciliations.accounts.map((acc) => (
                                            <div
                                                key={acc.id}
                                                className="flex flex-wrap items-center justify-between gap-2 px-3 py-2 text-xs"
                                            >
                                                <div className="flex items-center gap-2">
                                                    <Landmark className="size-3.5 text-muted-foreground" />
                                                    <span className="font-medium text-foreground">
                                                        {acc.bank_name} — {acc.name}
                                                    </span>
                                                    {acc.account_number && (
                                                        <span className="font-mono text-[11px] text-muted-foreground">
                                                            ({acc.account_number})
                                                        </span>
                                                    )}
                                                </div>
                                                {acc.is_reconciled ? (
                                                    <span className="text-[11px] font-medium text-emerald-700">
                                                        Reconciled through {acc.latest_statement_date}
                                                    </span>
                                                ) : (
                                                    <span className="text-[11px] font-medium text-amber-700">
                                                        {acc.latest_statement_date
                                                            ? `Last reconciled ${acc.latest_statement_date}`
                                                            : 'Never reconciled'}
                                                    </span>
                                                )}
                                            </div>
                                        ))}
                                    </div>
                                )}
                            </div>
                        </div>
                    </div>
                )}

                <DialogFooter className="gap-2 sm:justify-between">
                    <Button type="button" variant="outline" onClick={() => onOpenChange(false)}>
                        Cancel
                    </Button>
                    <Button
                        type="button"
                        variant="destructive"
                        disabled={loading || !data?.can_close || closing}
                        onClick={handleConfirmClose}
                    >
                        {closing ? (
                            <>
                                <Loader2 className="size-4 animate-spin" /> Closing…
                            </>
                        ) : (
                            <>
                                <Lock className="size-4" /> Confirm Close Period
                            </>
                        )}
                    </Button>
                </DialogFooter>
            </DialogContent>
        </Dialog>
    );
}

function ChecklistSection({
    title,
    count,
    total,
    items,
    itemHref,
    emptyLabel,
}: {
    title: string;
    count: number;
    total: number;
    items: ReviewItemPreview[];
    itemHref: (item: ReviewItemPreview) => string;
    emptyLabel: string;
}) {
    return (
        <div className="rounded-lg border border-border bg-card p-3">
            <div className="flex items-center justify-between gap-2">
                <div className="flex items-center gap-2">
                    {count === 0 ? (
                        <CheckCircle2 className="size-4 text-emerald-600" />
                    ) : (
                        <AlertTriangle className="size-4 text-amber-500" />
                    )}
                    <span className="text-xs font-semibold text-foreground">{title}</span>
                </div>
                <div className="flex items-center gap-2">
                    {count > 0 && (
                        <span className="font-mono text-xs font-semibold text-amber-800">{fmtMoney(total)}</span>
                    )}
                    <Badge variant={count === 0 ? 'secondary' : 'destructive'}>{count}</Badge>
                </div>
            </div>

            {count === 0 ? (
                <p className="mt-1.5 pl-6 text-xs text-muted-foreground">{emptyLabel}</p>
            ) : (
                <div className="mt-2 divide-y divide-border/60 rounded-md border border-border/60 bg-muted/10">
                    {items.map((item) => (
                        <div key={item.id} className="flex items-center justify-between gap-2 px-3 py-1.5 text-xs">
                            <div className="flex min-w-0 items-center gap-2">
                                <Link
                                    href={itemHref(item)}
                                    className="inline-flex items-center gap-1 font-mono font-semibold text-primary hover:underline"
                                >
                                    {item.number}
                                    <ExternalLink className="size-3" />
                                </Link>
                                {item.title && <span className="truncate text-muted-foreground">{item.title}</span>}
                                <span className="font-mono text-[11px] text-muted-foreground">{item.date}</span>
                            </div>
                            <span className="shrink-0 font-mono font-medium text-foreground">
                                {fmtMoney(item.total, item.currency)}
                            </span>
                        </div>
                    ))}
                    {count > items.length && (
                        <div className="px-3 py-1.5 text-[11px] text-muted-foreground">
                            + {count - items.length} more item(s) not shown
                        </div>
                    )}
                </div>
            )}
        </div>
    );
}
