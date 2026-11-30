import { Head, Link, router } from '@inertiajs/react';
import { Briefcase, Plus, Search } from 'lucide-react';
import { useState, type ReactNode } from 'react';
import FlashMessage from '../../../components/common/flash-message';
import PageHeader from '../../../components/common/page-header';
import { Badge } from '../../../components/shadcn/badge';
import { Button } from '../../../components/shadcn/button';
import { Input } from '../../../components/shadcn/input';
import AppLayout from '../../../layouts/app-layout';

type TenderRow = {
    id: number;
    number: string;
    name: string;
    tender_reference: string | null;
    customer_name: string;
    customer_id: number | null;
    team_name: string;
    project_name: string | null;
    project_id: number | null;
    award_date: string | null;
    currency: string;
    contract_value: number;
    invoiced_amount: number;
    collected_amount: number;
    invoices: Array<{
        id: number;
        invoice_number: string;
        status: string;
        total: number;
        amount_paid: number;
    }>;
};

type Props = {
    tenders: TenderRow[];
    summary: {
        count: number;
        total_contract_value: number;
        total_invoiced: number;
        total_collected: number;
    };
    units: Array<{ id: number; name: string; code: string | null }>;
    filters: { organizational_unit_id: string; search: string };
    can: { create: boolean };
};

function fmt(amount: number, currency = 'ETB'): string {
    return `${amount.toLocaleString('en-US', { minimumFractionDigits: 2, maximumFractionDigits: 2 })} ${currency}`;
}

export default function FinanceTendersIndex({ tenders, summary, units, filters, can }: Props) {
    const [unitId, setUnitId] = useState(filters.organizational_unit_id || '');
    const [search, setSearch] = useState(filters.search || '');

    function applyFilters(nextUnit: string, nextSearch: string) {
        router.get(
            '/finance/tenders',
            {
                ...(nextUnit ? { organizational_unit_id: nextUnit } : {}),
                ...(nextSearch ? { search: nextSearch } : {}),
            },
            { preserveState: true, replace: true },
        );
    }

    return (
        <div className="w-full space-y-6">
            <Head title="Won Tenders" />
            <PageHeader
                variant="hero"
                breadcrumbs={[{ label: 'Finance' }, { label: 'Won Tenders' }]}
                title="Won Tenders"
                description="Tender-sourced revenue contracts unified with CRM Opportunities, Projects, and Finance AR Invoicing."
                actions={
                    can.create ? (
                        <Button asChild className="rounded-xl">
                            <Link href="/finance/tenders/create">
                                <Plus className="mr-1.5 size-4" />
                                Register Won Tender
                            </Link>
                        </Button>
                    ) : undefined
                }
            />

            <FlashMessage />

            <div className="grid gap-4 sm:grid-cols-2 lg:grid-cols-4">
                <div className="rounded-2xl border border-border bg-card p-5">
                    <p className="text-xs font-semibold uppercase tracking-wide text-muted-foreground">Won Tenders</p>
                    <p className="mt-1.5 text-2xl font-bold text-foreground">{summary.count}</p>
                </div>
                <div className="rounded-2xl border border-border bg-card p-5">
                    <p className="text-xs font-semibold uppercase tracking-wide text-muted-foreground">Total Contract Value</p>
                    <p className="mt-1.5 text-2xl font-bold text-foreground">{fmt(summary.total_contract_value)}</p>
                </div>
                <div className="rounded-2xl border border-border bg-card p-5">
                    <p className="text-xs font-semibold uppercase tracking-wide text-muted-foreground">Finance Invoiced</p>
                    <p className="mt-1.5 text-2xl font-bold text-primary">{fmt(summary.total_invoiced)}</p>
                </div>
                <div className="rounded-2xl border border-border bg-card p-5">
                    <p className="text-xs font-semibold uppercase tracking-wide text-muted-foreground">Cash Collected</p>
                    <p className="mt-1.5 text-2xl font-bold text-emerald-600">{fmt(summary.total_collected)}</p>
                </div>
            </div>

            <div className="rounded-2xl border border-border bg-card">
                <div className="flex flex-wrap items-center gap-3 border-b border-border p-4">
                    <div className="relative flex-1 min-w-[220px]">
                        <Search className="pointer-events-none absolute left-3 top-1/2 size-4 -translate-y-1/2 text-muted-foreground" />
                        <Input
                            value={search}
                            onChange={(e) => setSearch(e.target.value)}
                            onKeyDown={(e) => {
                                if (e.key === 'Enter') applyFilters(unitId, search);
                            }}
                            placeholder="Search tender name, ref, or number…"
                            className="h-9 rounded-xl pl-9"
                        />
                    </div>
                    <select
                        aria-label="Filter by Team"
                        value={unitId}
                        onChange={(e) => {
                            setUnitId(e.target.value);
                            applyFilters(e.target.value, search);
                        }}
                        className="h-9 rounded-xl border border-input bg-background px-3 text-xs font-semibold text-foreground"
                    >
                        <option value="">Department / Team: All</option>
                        {units.map((u) => (
                            <option key={u.id} value={String(u.id)}>
                                {u.name}
                            </option>
                        ))}
                    </select>
                    <Button variant="outline" size="sm" onClick={() => applyFilters(unitId, search)} className="h-9 rounded-xl">
                        Apply
                    </Button>
                </div>

                <div className="overflow-x-auto">
                    <table className="w-full text-left text-sm">
                        <thead className="border-b border-border bg-muted/40 text-xs font-semibold uppercase tracking-wide text-muted-foreground">
                            <tr>
                                <th className="px-4 py-3">Tender & Ref</th>
                                <th className="px-4 py-3">Customer / Project</th>
                                <th className="px-4 py-3">Department</th>
                                <th className="px-4 py-3">Award Date</th>
                                <th className="px-4 py-3 text-right">Contract Value</th>
                                <th className="px-4 py-3 text-right">Invoiced</th>
                                <th className="px-4 py-3 text-right">Collected</th>
                                <th className="px-4 py-3">Invoices</th>
                            </tr>
                        </thead>
                        <tbody className="divide-y divide-border">
                            {tenders.length === 0 ? (
                                <tr>
                                    <td colSpan={8} className="px-4 py-12 text-center text-muted-foreground">
                                        <Briefcase className="mx-auto mb-2 size-8 opacity-30" />
                                        No won tenders registered yet.
                                    </td>
                                </tr>
                            ) : (
                                tenders.map((t) => (
                                    <tr key={t.id} className="hover:bg-muted/20">
                                        <td className="px-4 py-3">
                                            <Link href={`/crm/opportunities/${t.id}`} className="font-semibold text-foreground hover:text-primary">
                                                {t.name}
                                            </Link>
                                            <div className="mt-0.5 flex items-center gap-2 text-xs text-muted-foreground">
                                                <span className="font-mono">{t.number}</span>
                                                {t.tender_reference && (
                                                    <Badge variant="outline" className="font-mono text-[10px]">
                                                        Ref: {t.tender_reference}
                                                    </Badge>
                                                )}
                                            </div>
                                        </td>
                                        <td className="px-4 py-3">
                                            <div className="font-medium text-foreground">{t.customer_name}</div>
                                            {t.project_name && (
                                                <div className="text-xs text-muted-foreground">Project: {t.project_name}</div>
                                            )}
                                        </td>
                                        <td className="px-4 py-3 text-xs font-medium text-foreground">{t.team_name}</td>
                                        <td className="px-4 py-3 font-mono text-xs text-muted-foreground">{t.award_date ?? '—'}</td>
                                        <td className="px-4 py-3 text-right font-semibold text-foreground">
                                            {fmt(t.contract_value, t.currency)}
                                        </td>
                                        <td className="px-4 py-3 text-right text-primary font-medium">
                                            {fmt(t.invoiced_amount, t.currency)}
                                        </td>
                                        <td className="px-4 py-3 text-right text-emerald-600 font-medium">
                                            {fmt(t.collected_amount, t.currency)}
                                        </td>
                                        <td className="px-4 py-3">
                                            {t.invoices.length === 0 ? (
                                                <Link
                                                    href={`/finance/invoices/create?customer_id=${t.customer_id ?? ''}&opportunity_id=${t.id}`}
                                                    className="text-xs font-semibold text-primary hover:underline"
                                                >
                                                    + Create Invoice
                                                </Link>
                                            ) : (
                                                <div className="flex flex-wrap gap-1.5">
                                                    {t.invoices.map((inv) => (
                                                        <Link
                                                            key={inv.id}
                                                            href={`/finance/invoices/${inv.id}`}
                                                            className="inline-flex items-center rounded-md border border-border bg-muted/50 px-2 py-0.5 font-mono text-[11px] font-semibold text-foreground hover:border-primary hover:text-primary"
                                                        >
                                                            {inv.invoice_number}
                                                        </Link>
                                                    ))}
                                                </div>
                                            )}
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

FinanceTendersIndex.layout = (page: ReactNode) => <AppLayout>{page}</AppLayout>;
