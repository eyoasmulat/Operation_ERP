import { Link, usePage } from '@inertiajs/react';
import { ArrowLeft, ExternalLink } from 'lucide-react';
import AccessShell from '@/components/access/access-shell';
import DetailHeader from '@/components/common/detail-header';
import { Badge } from '@/components/shadcn/badge';
import { Button } from '@/components/shadcn/button';
import { Card, CardContent, CardHeader, CardTitle } from '@/components/shadcn/card';

type JournalLine = {
    id: number;
    account_code: string;
    account_name: string;
    account_type: string;
    cost_center: string | null;
    description: string | null;
    debit: number;
    credit: number;
};

type PageProps = {
    entry: {
        id: number;
        entry_number: string;
        entry_date: string | null;
        description: string;
        currency: string;
        status: string;
        total_debit: number;
        total_credit: number;
        fiscal_period: string | null;
        posted_by: string;
        posted_at: string | null;
        source_type: string;
        source_label: string | null;
        source_url: string | null;
        lines: JournalLine[];
    };
};

const fmt = (amount: number, currency: string) =>
    `${amount.toLocaleString(undefined, { minimumFractionDigits: 2, maximumFractionDigits: 2 })} ${currency}`;

export default function FinanceJournalShow() {
    const { entry } = usePage<PageProps>().props;

    return (
        <AccessShell title={entry.entry_number} hideHeader>
            <div className="space-y-6">
                <DetailHeader
                    breadcrumbs={[
                        { label: 'Finance', href: '/finance/journals' },
                        { label: 'General Ledger', href: '/finance/journals' },
                        { label: entry.entry_number },
                    ]}
                    avatar="GL"
                    title={entry.entry_number}
                    meta={entry.description}
                    badges={
                        <div className="flex items-center gap-2">
                            <Badge variant="default" className="capitalize">
                                {entry.status}
                            </Badge>
                            <Badge variant="outline">{entry.source_type}</Badge>
                        </div>
                    }
                    actions={
                        <div className="flex flex-wrap items-center gap-2">
                            {entry.source_url && entry.source_label && (
                                <Button variant="outline" asChild>
                                    <Link href={entry.source_url}>
                                        <ExternalLink /> Open {entry.source_label}
                                    </Link>
                                </Button>
                            )}
                            <Button variant="outline" asChild>
                                <Link href="/finance/journals">
                                    <ArrowLeft /> Back to Ledger
                                </Link>
                            </Button>
                        </div>
                    }
                />

                <div className="grid gap-4 sm:grid-cols-2 lg:grid-cols-4">
                    <Card>
                        <CardContent className="p-4">
                            <p className="text-[11px] font-bold tracking-[0.06em] text-muted-foreground uppercase">Entry Date</p>
                            <p className="mt-1 font-mono text-base font-semibold">{entry.entry_date ?? '—'}</p>
                        </CardContent>
                    </Card>
                    <Card>
                        <CardContent className="p-4">
                            <p className="text-[11px] font-bold tracking-[0.06em] text-muted-foreground uppercase">Fiscal Period</p>
                            <p className="mt-1 text-base font-semibold">{entry.fiscal_period ?? '—'}</p>
                        </CardContent>
                    </Card>
                    <Card>
                        <CardContent className="p-4">
                            <p className="text-[11px] font-bold tracking-[0.06em] text-muted-foreground uppercase">Posted By</p>
                            <p className="mt-1 text-base font-semibold">{entry.posted_by}</p>
                            {entry.posted_at && <p className="text-xs text-muted-foreground">{entry.posted_at}</p>}
                        </CardContent>
                    </Card>
                    <Card>
                        <CardContent className="p-4">
                            <p className="text-[11px] font-bold tracking-[0.06em] text-muted-foreground uppercase">Entry Total</p>
                            <p className="mt-1 font-mono text-base font-bold">{fmt(entry.total_debit, entry.currency)}</p>
                        </CardContent>
                    </Card>
                </div>

                <Card>
                    <CardHeader>
                        <CardTitle className="text-base">Double-Entry Journal Lines</CardTitle>
                    </CardHeader>
                    <CardContent className="p-0">
                        <div className="overflow-x-auto">
                            <table className="w-full text-sm">
                                <thead className="border-y bg-muted/40 text-left text-xs uppercase text-muted-foreground">
                                    <tr>
                                        <th className="px-4 py-2.5">Account</th>
                                        <th className="px-4 py-2.5">Type</th>
                                        <th className="px-4 py-2.5">Cost Center</th>
                                        <th className="px-4 py-2.5">Line Description</th>
                                        <th className="px-4 py-2.5 text-right">Debit</th>
                                        <th className="px-4 py-2.5 text-right">Credit</th>
                                    </tr>
                                </thead>
                                <tbody className="divide-y">
                                    {entry.lines.map((line) => (
                                        <tr key={line.id}>
                                            <td className="px-4 py-2.5">
                                                <span className="font-mono text-xs font-semibold">{line.account_code}</span>{' '}
                                                <span>{line.account_name}</span>
                                            </td>
                                            <td className="px-4 py-2.5">
                                                <Badge variant="outline">{line.account_type}</Badge>
                                            </td>
                                            <td className="px-4 py-2.5 text-xs text-muted-foreground">{line.cost_center ?? '—'}</td>
                                            <td className="px-4 py-2.5 text-muted-foreground">{line.description ?? '—'}</td>
                                            <td className="px-4 py-2.5 text-right font-mono text-xs font-semibold">
                                                {line.debit > 0 ? fmt(line.debit, entry.currency) : '—'}
                                            </td>
                                            <td className="px-4 py-2.5 text-right font-mono text-xs font-semibold">
                                                {line.credit > 0 ? fmt(line.credit, entry.currency) : '—'}
                                            </td>
                                        </tr>
                                    ))}
                                </tbody>
                                <tfoot className="border-t bg-muted/40 font-mono text-xs font-bold">
                                    <tr>
                                        <td colSpan={4} className="px-4 py-3 font-sans text-sm">
                                            Total
                                        </td>
                                        <td className="px-4 py-3 text-right">{fmt(entry.total_debit, entry.currency)}</td>
                                        <td className="px-4 py-3 text-right">{fmt(entry.total_credit, entry.currency)}</td>
                                    </tr>
                                </tfoot>
                            </table>
                        </div>
                    </CardContent>
                </Card>
            </div>
        </AccessShell>
    );
}
