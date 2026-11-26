import { useEffect, useState } from 'react';
import { Loader2, Printer, ReceiptText } from 'lucide-react';
import { Badge } from '../shadcn/badge';
import { Button } from '../shadcn/button';
import { Dialog, DialogContent, DialogDescription, DialogFooter, DialogHeader, DialogTitle } from '../shadcn/dialog';
import type { FiscalPeriodItem } from './fiscal-year-panel';

type VendorWhtRow = {
    id: number;
    payment_number: string;
    payment_date: string;
    vendor_name: string;
    bill_number: string;
    gross_amount: number;
    wht_amount: number;
    withholding_reference: string | null;
    currency: string;
};

type CustomerWhtRow = {
    id: number;
    payment_number: string;
    payment_date: string;
    customer_name: string;
    invoice_number: string;
    gross_amount: number;
    wht_amount: number;
    withholding_reference: string | null;
    currency: string;
};

type TaxSummaryPayload = {
    period: {
        id: number;
        name: string;
        starts_on: string;
        ends_on: string;
        starts_on_ec: string;
        ends_on_ec: string;
        is_closed: boolean;
    };
    vat: {
        taxable_sales_subtotal: number;
        gross_output_vat: number;
        credit_note_vat_adjustments: number;
        net_output_vat: number;
        taxable_purchases_subtotal: number;
        net_input_vat: number;
        net_vat_payable: number;
    };
    wht: {
        wht_payable: number;
        wht_receivable: number;
        vendor_payments: VendorWhtRow[];
        customer_payments: CustomerWhtRow[];
    };
};

type PeriodTaxSummaryDialogProps = {
    period: FiscalPeriodItem | null;
    onOpenChange: (open: boolean) => void;
};

function fmtMoney(amount: number, currency = 'ETB'): string {
    return `${currency} ${amount.toLocaleString(undefined, { minimumFractionDigits: 2, maximumFractionDigits: 2 })}`;
}

export default function PeriodTaxSummaryDialog({ period, onOpenChange }: PeriodTaxSummaryDialogProps) {
    const [loading, setLoading] = useState(false);
    const [error, setError] = useState<string | null>(null);
    const [data, setData] = useState<TaxSummaryPayload | null>(null);

    useEffect(() => {
        if (!period) {
            setData(null);
            setError(null);
            return;
        }

        let cancelled = false;
        setLoading(true);
        setError(null);

        fetch(`/finance/fiscal-periods/${period.id}/tax-summary`, {
            headers: { Accept: 'application/json' },
        })
            .then(async (res) => {
                if (!res.ok) {
                    throw new Error('Failed to load VAT & Withholding Tax summary.');
                }
                return (await res.json()) as TaxSummaryPayload;
            })
            .then((payload) => {
                if (!cancelled) {
                    setData(payload);
                }
            })
            .catch((err: unknown) => {
                if (!cancelled) {
                    setError(err instanceof Error ? err.message : 'Unable to load tax summary.');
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

    return (
        <Dialog open={period !== null} onOpenChange={onOpenChange}>
            <DialogContent className="max-h-[90vh] overflow-y-auto sm:max-w-3xl print:max-h-none print:max-w-none print:border-0 print:shadow-none">
                <DialogHeader>
                    <DialogTitle className="flex flex-wrap items-center gap-2">
                        <ReceiptText className="size-4 text-primary print:hidden" />
                        <span>Monthly VAT &amp; Withholding Tax Summary</span>
                        {data && (
                            <Badge variant={data.period.is_closed ? 'secondary' : 'default'}>
                                {data.period.is_closed ? 'Closed Period' : 'Open Period'}
                            </Badge>
                        )}
                    </DialogTitle>
                    <DialogDescription>
                        {data ? (
                            <span className="flex flex-wrap items-center gap-x-2 gap-y-0.5 text-xs">
                                <span className="font-semibold text-foreground">{data.period.name}</span>
                                <span className="text-muted-foreground/60">·</span>
                                <span className="font-mono">
                                    {data.period.starts_on} → {data.period.ends_on}
                                </span>
                                <span className="text-muted-foreground/60">·</span>
                                <span>
                                    EC: {data.period.starts_on_ec} → {data.period.ends_on_ec}
                                </span>
                            </span>
                        ) : (
                            'Ethiopian Ministry of Revenues (MOR / ERCA) monthly VAT and Withholding Tax declaration summary.'
                        )}
                    </DialogDescription>
                </DialogHeader>

                {loading && (
                    <div className="flex items-center justify-center gap-2 py-12 text-xs text-muted-foreground">
                        <Loader2 className="size-4 animate-spin" />
                        Calculating posted VAT (2100 / 1160) and Withholding Tax (2150 / 1150) balances…
                    </div>
                )}

                {error && !loading && (
                    <div className="rounded-lg border border-destructive/40 bg-destructive/5 px-4 py-3 text-xs text-destructive">
                        {error}
                    </div>
                )}

                {data && !loading && (
                    <div className="space-y-6">
                        {/* Section 1: VAT Declaration Summary */}
                        <div className="space-y-2">
                            <h4 className="text-[11px] font-bold tracking-wider text-muted-foreground uppercase">
                                1. Value Added Tax (VAT) Declaration
                            </h4>
                            <div className="overflow-hidden rounded-lg border border-border">
                                <table className="w-full text-left text-xs">
                                    <thead className="border-b border-border bg-muted/40 text-[10px] font-bold tracking-wider text-muted-foreground uppercase">
                                        <tr>
                                            <th className="px-3.5 py-2">Description</th>
                                            <th className="px-3.5 py-2">GL Account</th>
                                            <th className="px-3.5 py-2 text-right">Taxable Base</th>
                                            <th className="px-3.5 py-2 text-right">VAT Amount</th>
                                        </tr>
                                    </thead>
                                    <tbody className="divide-y divide-border bg-card">
                                        <tr>
                                            <td className="px-3.5 py-2.5 font-medium text-foreground">
                                                Output VAT on Customer Sales
                                            </td>
                                            <td className="px-3.5 py-2.5 font-mono text-muted-foreground">2100 (Cr)</td>
                                            <td className="px-3.5 py-2.5 text-right font-mono text-muted-foreground">
                                                {fmtMoney(data.vat.taxable_sales_subtotal)}
                                            </td>
                                            <td className="px-3.5 py-2.5 text-right font-mono font-medium text-foreground">
                                                {fmtMoney(data.vat.gross_output_vat)}
                                            </td>
                                        </tr>
                                        <tr>
                                            <td className="px-3.5 py-2.5 text-muted-foreground">
                                                Less: Credit Note &amp; Void VAT Adjustments
                                            </td>
                                            <td className="px-3.5 py-2.5 font-mono text-muted-foreground">2100 (Dr)</td>
                                            <td className="px-3.5 py-2.5 text-right font-mono text-muted-foreground">—</td>
                                            <td className="px-3.5 py-2.5 text-right font-mono text-rose-600">
                                                ({fmtMoney(data.vat.credit_note_vat_adjustments)})
                                            </td>
                                        </tr>
                                        <tr className="bg-muted/20 font-semibold">
                                            <td className="px-3.5 py-2.5 text-foreground" colSpan={3}>
                                                Net Output VAT
                                            </td>
                                            <td className="px-3.5 py-2.5 text-right font-mono text-foreground">
                                                {fmtMoney(data.vat.net_output_vat)}
                                            </td>
                                        </tr>
                                        <tr>
                                            <td className="px-3.5 py-2.5 font-medium text-foreground">
                                                Less: Input VAT on Vendor Purchases
                                            </td>
                                            <td className="px-3.5 py-2.5 font-mono text-muted-foreground">1160 (Dr−Cr)</td>
                                            <td className="px-3.5 py-2.5 text-right font-mono text-muted-foreground">
                                                {fmtMoney(data.vat.taxable_purchases_subtotal)}
                                            </td>
                                            <td className="px-3.5 py-2.5 text-right font-mono text-emerald-700">
                                                ({fmtMoney(data.vat.net_input_vat)})
                                            </td>
                                        </tr>
                                        <tr
                                            className={`font-bold ${
                                                data.vat.net_vat_payable >= 0
                                                    ? 'bg-primary/5 text-foreground'
                                                    : 'bg-emerald-50 text-emerald-900'
                                            }`}
                                        >
                                            <td className="px-3.5 py-3" colSpan={3}>
                                                {data.vat.net_vat_payable >= 0
                                                    ? 'Net VAT Payable to MOR / ERCA'
                                                    : 'Net VAT Credit / Carry-Forward'}
                                            </td>
                                            <td className="px-3.5 py-3 text-right font-mono text-sm">
                                                {fmtMoney(Math.abs(data.vat.net_vat_payable))}
                                            </td>
                                        </tr>
                                    </tbody>
                                </table>
                            </div>
                        </div>

                        {/* Section 2: Withholding Tax (WHT) */}
                        <div className="space-y-4">
                            <h4 className="text-[11px] font-bold tracking-wider text-muted-foreground uppercase">
                                2. Withholding Tax (WHT) Summary
                            </h4>

                            <div className="grid grid-cols-1 gap-3 sm:grid-cols-2">
                                <div className="rounded-lg border border-border bg-muted/20 p-3.5">
                                    <div className="text-[11px] font-medium text-muted-foreground">
                                        WHT Payable to MOR (GL 2150)
                                    </div>
                                    <div className="mt-1 font-mono text-base font-bold text-foreground">
                                        {fmtMoney(data.wht.wht_payable)}
                                    </div>
                                    <div className="mt-0.5 text-[11px] text-muted-foreground">
                                        Withheld from {data.wht.vendor_payments.length} vendor payment(s)
                                    </div>
                                </div>
                                <div className="rounded-lg border border-border bg-muted/20 p-3.5">
                                    <div className="text-[11px] font-medium text-muted-foreground">
                                        WHT Receivable / Tax Credit (GL 1150)
                                    </div>
                                    <div className="mt-1 font-mono text-base font-bold text-emerald-700">
                                        {fmtMoney(data.wht.wht_receivable)}
                                    </div>
                                    <div className="mt-0.5 text-[11px] text-muted-foreground">
                                        Withheld by {data.wht.customer_payments.length} customer payment(s)
                                    </div>
                                </div>
                            </div>

                            {/* Vendor WHT Payable Schedule */}
                            <div className="space-y-1.5">
                                <div className="text-xs font-semibold text-foreground">
                                    Vendor Withholding Tax Schedule (Payable)
                                </div>
                                {data.wht.vendor_payments.length === 0 ? (
                                    <p className="rounded-lg border border-dashed border-border px-3.5 py-3 text-xs text-muted-foreground">
                                        No vendor payments with withholding tax recorded in this period.
                                    </p>
                                ) : (
                                    <div className="overflow-x-auto rounded-lg border border-border">
                                        <table className="w-full text-left text-xs">
                                            <thead className="border-b border-border bg-muted/30 text-[10px] font-bold tracking-wider text-muted-foreground uppercase">
                                                <tr>
                                                    <th className="px-3 py-2">Date</th>
                                                    <th className="px-3 py-2">Vendor</th>
                                                    <th className="px-3 py-2">Bill #</th>
                                                    <th className="px-3 py-2">Receipt Ref</th>
                                                    <th className="px-3 py-2 text-right">Gross Settled</th>
                                                    <th className="px-3 py-2 text-right">WHT Withheld</th>
                                                </tr>
                                            </thead>
                                            <tbody className="divide-y divide-border bg-card">
                                                {data.wht.vendor_payments.map((row) => (
                                                    <tr key={row.id}>
                                                        <td className="px-3 py-2 font-mono text-muted-foreground">
                                                            {row.payment_date}
                                                        </td>
                                                        <td className="px-3 py-2 font-medium text-foreground">{row.vendor_name}</td>
                                                        <td className="px-3 py-2 font-mono text-muted-foreground">
                                                            {row.bill_number}
                                                        </td>
                                                        <td className="px-3 py-2 font-mono text-muted-foreground">
                                                            {row.withholding_reference ?? '—'}
                                                        </td>
                                                        <td className="px-3 py-2 text-right font-mono text-muted-foreground">
                                                            {fmtMoney(row.gross_amount, row.currency)}
                                                        </td>
                                                        <td className="px-3 py-2 text-right font-mono font-semibold text-foreground">
                                                            {fmtMoney(row.wht_amount, row.currency)}
                                                        </td>
                                                    </tr>
                                                ))}
                                            </tbody>
                                        </table>
                                    </div>
                                )}
                            </div>

                            {/* Customer WHT Receivable Schedule */}
                            <div className="space-y-1.5">
                                <div className="text-xs font-semibold text-foreground">
                                    Customer Withholding Tax Schedule (Credit / Receivable)
                                </div>
                                {data.wht.customer_payments.length === 0 ? (
                                    <p className="rounded-lg border border-dashed border-border px-3.5 py-3 text-xs text-muted-foreground">
                                        No customer payments with withholding tax recorded in this period.
                                    </p>
                                ) : (
                                    <div className="overflow-x-auto rounded-lg border border-border">
                                        <table className="w-full text-left text-xs">
                                            <thead className="border-b border-border bg-muted/30 text-[10px] font-bold tracking-wider text-muted-foreground uppercase">
                                                <tr>
                                                    <th className="px-3 py-2">Date</th>
                                                    <th className="px-3 py-2">Customer</th>
                                                    <th className="px-3 py-2">Invoice #</th>
                                                    <th className="px-3 py-2">Receipt Ref</th>
                                                    <th className="px-3 py-2 text-right">Gross Settled</th>
                                                    <th className="px-3 py-2 text-right">WHT Credit</th>
                                                </tr>
                                            </thead>
                                            <tbody className="divide-y divide-border bg-card">
                                                {data.wht.customer_payments.map((row) => (
                                                    <tr key={row.id}>
                                                        <td className="px-3 py-2 font-mono text-muted-foreground">
                                                            {row.payment_date}
                                                        </td>
                                                        <td className="px-3 py-2 font-medium text-foreground">
                                                            {row.customer_name}
                                                        </td>
                                                        <td className="px-3 py-2 font-mono text-muted-foreground">
                                                            {row.invoice_number}
                                                        </td>
                                                        <td className="px-3 py-2 font-mono text-muted-foreground">
                                                            {row.withholding_reference ?? '—'}
                                                        </td>
                                                        <td className="px-3 py-2 text-right font-mono text-muted-foreground">
                                                            {fmtMoney(row.gross_amount, row.currency)}
                                                        </td>
                                                        <td className="px-3 py-2 text-right font-mono font-semibold text-emerald-700">
                                                            {fmtMoney(row.wht_amount, row.currency)}
                                                        </td>
                                                    </tr>
                                                ))}
                                            </tbody>
                                        </table>
                                    </div>
                                )}
                            </div>
                        </div>
                    </div>
                )}

                <DialogFooter className="gap-2 sm:justify-between print:hidden">
                    <Button type="button" variant="outline" onClick={() => onOpenChange(false)}>
                        Close
                    </Button>
                    <Button type="button" disabled={loading || !data} onClick={() => window.print()}>
                        <Printer className="size-4" /> Print Tax Summary
                    </Button>
                </DialogFooter>
            </DialogContent>
        </Dialog>
    );
}
