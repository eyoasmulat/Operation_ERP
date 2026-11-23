import { useMemo, useState } from 'react';
import { Link, router, usePage } from '@inertiajs/react';
import { ArrowLeft, CheckCircle2, Save, Trash2 } from 'lucide-react';
import AccessShell from '@/components/access/access-shell';
import DetailHeader from '@/components/common/detail-header';
import { Badge } from '@/components/shadcn/badge';
import { Button } from '@/components/shadcn/button';
import { Card, CardContent, CardHeader, CardTitle } from '@/components/shadcn/card';
import { Checkbox } from '@/components/shadcn/checkbox';

type CandidateLine = {
    id: number;
    entry_id: number;
    entry_number: string;
    entry_date: string;
    description: string;
    debit: number;
    credit: number;
    signed_amount: number;
    cleared: boolean;
};

type PageProps = {
    reconciliation: {
        id: number;
        reconciliation_number: string;
        bank_account_id: number;
        bank_account_name: string;
        gl_account_label: string;
        currency: string;
        statement_date: string;
        statement_ending_balance: number;
        book_balance: number;
        prior_cleared_balance: number;
        cleared_balance: number;
        difference: number;
        status: string;
        notes: string;
        completed_at: string | null;
        completed_by: string | null;
    };
    lines: CandidateLine[];
    can: { manage: boolean };
};

const fmt = (amount: number, currency: string) =>
    `${amount.toLocaleString(undefined, { minimumFractionDigits: 2, maximumFractionDigits: 2 })} ${currency}`;

export default function FinanceBankReconcileShow() {
    const { reconciliation, lines, can } = usePage<PageProps>().props;
    const isCompleted = reconciliation.status === 'completed';

    const [checkedIds, setCheckedIds] = useState<number[]>(() => lines.filter((l) => l.cleared).map((l) => l.id));
    const [saving, setSaving] = useState(false);

    const live = useMemo(() => {
        if (isCompleted) {
            return {
                sessionCleared: Math.round((reconciliation.cleared_balance - reconciliation.prior_cleared_balance) * 100) / 100,
                clearedBalance: reconciliation.cleared_balance,
                difference: reconciliation.difference,
            };
        }

        const sessionCleared = lines
            .filter((l) => checkedIds.includes(l.id))
            .reduce((acc, l) => Math.round((acc + l.signed_amount) * 100) / 100, 0);
        const clearedBalance = Math.round((reconciliation.prior_cleared_balance + sessionCleared) * 100) / 100;
        const difference = Math.round((reconciliation.statement_ending_balance - clearedBalance) * 100) / 100;
        return { sessionCleared, clearedBalance, difference };
    }, [
        isCompleted,
        lines,
        checkedIds,
        reconciliation.prior_cleared_balance,
        reconciliation.statement_ending_balance,
        reconciliation.cleared_balance,
        reconciliation.difference,
    ]);

    function toggleLine(id: number, checked: boolean) {
        if (!can.manage) {
            return;
        }
        setCheckedIds((prev) => (checked ? Array.from(new Set([...prev, id])) : prev.filter((x) => x !== id)));
    }

    function submit(complete: boolean) {
        setSaving(true);
        router.post(
            `/finance/reconciliations/${reconciliation.id}`,
            {
                journal_line_ids: checkedIds,
                complete,
            },
            {
                preserveScroll: true,
                onFinish: () => setSaving(false),
            },
        );
    }

    const isZeroDiff = Math.abs(live.difference) < 0.01;

    return (
        <AccessShell title={reconciliation.reconciliation_number} hideHeader>
            <div className="space-y-6">
                <DetailHeader
                    breadcrumbs={[
                        { label: 'Finance', href: '/finance/bank-accounts' },
                        { label: 'Bank Accounts', href: '/finance/bank-accounts' },
                        { label: reconciliation.reconciliation_number },
                    ]}
                    avatar="BR"
                    title={reconciliation.reconciliation_number}
                    meta={`${reconciliation.bank_account_name} · Statement Date: ${reconciliation.statement_date} · GL: ${reconciliation.gl_account_label}`}
                    badges={
                        <Badge variant={isCompleted ? 'default' : 'secondary'}>
                            {isCompleted ? 'Completed' : 'In Progress'}
                        </Badge>
                    }
                    actions={
                        <div className="flex flex-wrap items-center gap-2">
                            {can.manage && (
                                <>
                                    <Button variant="outline" disabled={saving} onClick={() => submit(false)}>
                                        <Save /> Save Progress
                                    </Button>
                                    <Button disabled={saving || !isZeroDiff} onClick={() => submit(true)}>
                                        <CheckCircle2 /> Complete Reconciliation
                                    </Button>
                                    <Button
                                        variant="destructive"
                                        disabled={saving}
                                        onClick={() => {
                                            if (window.confirm('Cancel and delete this in-progress reconciliation?')) {
                                                router.delete(`/finance/reconciliations/${reconciliation.id}`);
                                            }
                                        }}
                                    >
                                        <Trash2 /> Cancel
                                    </Button>
                                </>
                            )}
                            <Button variant="outline" asChild>
                                <Link href="/finance/bank-accounts">
                                    <ArrowLeft /> Back
                                </Link>
                            </Button>
                        </div>
                    }
                />

                <div className="grid gap-4 sm:grid-cols-2 lg:grid-cols-4">
                    <Card>
                        <CardContent className="p-4">
                            <p className="text-[11px] font-bold tracking-[0.06em] text-muted-foreground uppercase">Statement Ending Balance</p>
                            <p className="mt-1 font-mono text-lg font-bold">
                                {fmt(reconciliation.statement_ending_balance, reconciliation.currency)}
                            </p>
                        </CardContent>
                    </Card>
                    <Card>
                        <CardContent className="p-4">
                            <p className="text-[11px] font-bold tracking-[0.06em] text-muted-foreground uppercase">Prior Cleared + Opening</p>
                            <p className="mt-1 font-mono text-lg font-bold text-muted-foreground">
                                {fmt(reconciliation.prior_cleared_balance, reconciliation.currency)}
                            </p>
                        </CardContent>
                    </Card>
                    <Card>
                        <CardContent className="p-4">
                            <p className="text-[11px] font-bold tracking-[0.06em] text-muted-foreground uppercase">Cleared Balance</p>
                            <p className="mt-1 font-mono text-lg font-bold text-primary">
                                {fmt(live.clearedBalance, reconciliation.currency)}
                            </p>
                        </CardContent>
                    </Card>
                    <Card>
                        <CardContent className="p-4">
                            <p className="text-[11px] font-bold tracking-[0.06em] text-muted-foreground uppercase">Difference</p>
                            <p className={`mt-1 font-mono text-lg font-bold ${isZeroDiff ? 'text-emerald-700' : 'text-destructive'}`}>
                                {fmt(live.difference, reconciliation.currency)}
                            </p>
                            <p className="mt-0.5 text-xs text-muted-foreground">
                                {isZeroDiff ? 'Reconciled — ready to complete' : 'Must reach 0.00 to complete'}
                            </p>
                        </CardContent>
                    </Card>
                </div>

                <Card>
                    <CardHeader className="flex flex-row items-center justify-between space-y-0">
                        <CardTitle className="text-base">
                            {isCompleted ? 'Cleared Ledger Transactions' : 'Check Off Cleared Bank Statement Transactions'} ({checkedIds.length} / {lines.length})
                        </CardTitle>
                        {can.manage && lines.length > 0 && (
                            <Button
                                type="button"
                                variant="outline"
                                size="sm"
                                onClick={() => setCheckedIds(checkedIds.length === lines.length ? [] : lines.map((l) => l.id))}
                            >
                                {checkedIds.length === lines.length ? 'Uncheck All' : 'Check All'}
                            </Button>
                        )}
                    </CardHeader>
                    <CardContent className="p-0">
                        {lines.length === 0 ? (
                            <p className="p-6 text-sm text-muted-foreground">
                                No uncleared posted ledger transactions found on {reconciliation.gl_account_label} on or before {reconciliation.statement_date}.
                            </p>
                        ) : (
                            <div className="overflow-x-auto">
                                <table className="w-full text-sm">
                                    <thead className="border-y bg-muted/40 text-left text-xs uppercase text-muted-foreground">
                                        <tr>
                                            <th className="w-12 px-4 py-2.5 text-center">Cleared</th>
                                            <th className="px-4 py-2.5">Date</th>
                                            <th className="px-4 py-2.5">Journal #</th>
                                            <th className="px-4 py-2.5">Description</th>
                                            <th className="px-4 py-2.5 text-right">Deposit (DR)</th>
                                            <th className="px-4 py-2.5 text-right">Withdrawal (CR)</th>
                                        </tr>
                                    </thead>
                                    <tbody className="divide-y">
                                        {lines.map((line) => (
                                            <tr key={line.id} className="hover:bg-muted/30">
                                                <td className="px-4 py-2.5 text-center">
                                                    <Checkbox
                                                        disabled={!can.manage}
                                                        checked={checkedIds.includes(line.id)}
                                                        onCheckedChange={(c) => toggleLine(line.id, c === true)}
                                                    />
                                                </td>
                                                <td className="px-4 py-2.5 font-mono text-xs">{line.entry_date}</td>
                                                <td className="px-4 py-2.5">
                                                    <Link
                                                        href={`/finance/journals/${line.entry_id}`}
                                                        className="font-mono text-xs font-semibold text-primary hover:underline"
                                                    >
                                                        {line.entry_number}
                                                    </Link>
                                                </td>
                                                <td className="px-4 py-2.5 text-muted-foreground">{line.description}</td>
                                                <td className="px-4 py-2.5 text-right font-mono text-xs font-semibold text-emerald-700">
                                                    {line.debit > 0 ? line.debit.toFixed(2) : '—'}
                                                </td>
                                                <td className="px-4 py-2.5 text-right font-mono text-xs font-semibold text-rose-700">
                                                    {line.credit > 0 ? line.credit.toFixed(2) : '—'}
                                                </td>
                                            </tr>
                                        ))}
                                    </tbody>
                                </table>
                            </div>
                        )}
                    </CardContent>
                </Card>
            </div>
        </AccessShell>
    );
}
