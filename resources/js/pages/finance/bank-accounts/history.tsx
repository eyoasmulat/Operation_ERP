import { Link, usePage } from '@inertiajs/react';
import { ArrowLeft } from 'lucide-react';
import AccessShell from '@/components/access/access-shell';
import DetailHeader from '@/components/common/detail-header';
import YajraTable, { type YajraColumn } from '@/components/common/yajra-table';
import { Button } from '@/components/shadcn/button';
import { Card, CardContent } from '@/components/shadcn/card';

type PageProps = {
    bank_account: {
        id: number;
        account_code: string;
        name: string;
        bank_name: string;
        account_number: string | null;
        gl_account_label: string;
        currency: string;
        opening_balance: number;
        book_balance: number;
    };
};

const columns: YajraColumn[] = [
    { data: 'reconciliation_number', title: 'Reconciliation #' },
    { data: 'statement_date', title: 'Statement Date' },
    { data: 'statement_ending_balance', title: 'Statement Ending' },
    { data: 'cleared_balance', title: 'Cleared Balance' },
    { data: 'difference', title: 'Difference' },
    { data: 'cleared_count', title: 'Lines', orderable: false, searchable: false, className: 'text-center w-16' },
    { data: 'status_badge', title: 'Status', orderable: false, searchable: false },
    { data: 'completed_info', title: 'Completed', orderable: false, searchable: false },
    { data: 'actions', title: '', orderable: false, searchable: false, className: 'text-right w-16' },
];

const fmt = (amount: number, currency: string) =>
    `${amount.toLocaleString(undefined, { minimumFractionDigits: 2, maximumFractionDigits: 2 })} ${currency}`;

export default function FinanceBankReconciliationHistory() {
    const { bank_account } = usePage<PageProps>().props;

    return (
        <AccessShell title={`${bank_account.name} — Reconciliation History`} hideHeader>
            <div className="space-y-6">
                <DetailHeader
                    breadcrumbs={[
                        { label: 'Finance', href: '/finance/bank-accounts' },
                        { label: 'Bank Accounts', href: '/finance/bank-accounts' },
                        { label: `${bank_account.account_code} History` },
                    ]}
                    avatar="BH"
                    title={`${bank_account.name} — Reconciliation History`}
                    meta={`${bank_account.bank_name}${bank_account.account_number ? ` · Acct # ${bank_account.account_number}` : ''} · GL: ${bank_account.gl_account_label}`}
                    actions={
                        <Button variant="outline" asChild>
                            <Link href="/finance/bank-accounts">
                                <ArrowLeft /> Back to Bank Accounts
                            </Link>
                        </Button>
                    }
                />

                <div className="grid gap-4 sm:grid-cols-2">
                    <Card>
                        <CardContent className="p-4">
                            <p className="text-[11px] font-bold tracking-[0.06em] text-muted-foreground uppercase">Opening Balance</p>
                            <p className="mt-1 font-mono text-lg font-bold">
                                {fmt(bank_account.opening_balance, bank_account.currency)}
                            </p>
                        </CardContent>
                    </Card>
                    <Card>
                        <CardContent className="p-4">
                            <p className="text-[11px] font-bold tracking-[0.06em] text-muted-foreground uppercase">Current Book Balance</p>
                            <p className="mt-1 font-mono text-lg font-bold text-primary">
                                {fmt(bank_account.book_balance, bank_account.currency)}
                            </p>
                        </CardContent>
                    </Card>
                </div>

                <YajraTable
                    ajaxUrl={`/finance/bank-accounts/${bank_account.id}/history/data`}
                    columns={columns}
                    order={[1, 'desc']}
                    pageLength={25}
                    emptyMessage="No reconciliations recorded for this bank account yet."
                    searchPlaceholder="Search by reconciliation #..."
                />
            </div>
        </AccessShell>
    );
}
