import { FormEvent, useState } from 'react';
import { Link, router, useForm, usePage } from '@inertiajs/react';
import { Ban, CreditCard, Pencil, Printer, Send } from 'lucide-react';
import AccessShell from '../../../components/access/access-shell';
import DetailHeader from '../../../components/common/detail-header';
import { SearchableSelect } from '../../../components/common/searchable-select';
import { Badge } from '../../../components/shadcn/badge';
import { Button } from '../../../components/shadcn/button';
import { Card, CardContent, CardHeader, CardTitle } from '../../../components/shadcn/card';
import { Dialog, DialogContent, DialogDescription, DialogFooter, DialogHeader, DialogTitle } from '../../../components/shadcn/dialog';
import { Input } from '../../../components/shadcn/input';
import { Select, SelectContent, SelectItem, SelectTrigger, SelectValue } from '../../../components/shadcn/select';
import { Textarea } from '../../../components/shadcn/textarea';
import FormField from '../../../components/ui/form-field';

type InvoiceDetail = {
    id: number;
    invoice_number: string;
    customer_name: string;
    opportunity_label: string | null;
    project_label: string | null;
    cost_center_label: string | null;
    issue_date: string;
    due_date: string;
    status: string;
    status_label: string;
    currency: string;
    subtotal: number;
    tax_total: number;
    total: number;
    amount_paid: number;
    balance_due: number;
    notes: string | null;
    terms: string | null;
    sent_at: string | null;
    voided_at: string | null;
    void_reason: string | null;
    created_by: string | null;
    items: {
        id: number;
        product_label: string | null;
        description: string;
        quantity: number;
        unit_price: number;
        discount_amount: number;
        tax_label: string;
        account_label: string;
        line_subtotal: number;
        line_tax: number;
        line_total: number;
    }[];
    payments: {
        id: number;
        payment_number: string;
        payment_date: string;
        amount: number;
        currency: string;
        payment_method_label: string;
        reference: string | null;
        deposit_account: string;
        recorded_by: string | null;
    }[];
};

type JournalEntry = {
    id: number;
    entry_number: string;
    entry_date: string;
    description: string;
    total_debit: number;
    total_credit: number;
    lines: {
        id: number;
        account: string;
        description: string | null;
        debit: number;
        credit: number;
    }[];
};

type PageProps = {
    invoice: InvoiceDetail;
    journal_entries: JournalEntry[];
    payment_methods: { value: string; label: string }[];
    deposit_accounts: { id: number; label: string }[];
    can: { update: boolean; send: boolean; record_payment: boolean; void: boolean };
};

const fmt = (amount: number, currency: string) =>
    `${amount.toLocaleString(undefined, { minimumFractionDigits: 2, maximumFractionDigits: 2 })} ${currency}`;

export default function FinanceInvoiceShow() {
    const { invoice, journal_entries, payment_methods, deposit_accounts, can } = usePage<PageProps>().props;
    const [paymentOpen, setPaymentOpen] = useState(false);
    const [voidOpen, setVoidOpen] = useState(false);

    const paymentForm = useForm({
        payment_date: new Date().toISOString().slice(0, 10),
        amount: String(invoice.balance_due),
        payment_method: 'bank_transfer',
        deposit_account_id: deposit_accounts[0] ? String(deposit_accounts[0].id) : '',
        reference: '',
        notes: '',
    });

    const voidForm = useForm({ reason: '' });

    function submitPayment(event: FormEvent<HTMLFormElement>) {
        event.preventDefault();
        paymentForm.post(`/finance/invoices/${invoice.id}/payments`, {
            preserveScroll: true,
            onSuccess: () => {
                setPaymentOpen(false);
                paymentForm.reset();
            },
        });
    }

    function submitVoid(event: FormEvent<HTMLFormElement>) {
        event.preventDefault();
        voidForm.post(`/finance/invoices/${invoice.id}/void`, {
            preserveScroll: true,
            onSuccess: () => {
                setVoidOpen(false);
                voidForm.reset();
            },
        });
    }

    return (
        <AccessShell title={`Invoice ${invoice.invoice_number}`} hideHeader>
            <div className="space-y-6">
                <DetailHeader
                    breadcrumbs={[
                        { label: 'Finance', href: '/finance/invoices' },
                        { label: 'Invoices', href: '/finance/invoices' },
                        { label: invoice.invoice_number },
                    ]}
                    avatar={invoice.invoice_number}
                    title={invoice.invoice_number}
                    meta={invoice.customer_name}
                    badges={<Badge variant={invoice.status === 'paid' ? 'default' : invoice.status === 'overdue' ? 'destructive' : 'secondary'}>{invoice.status_label}</Badge>}
                    actions={
                        <div className="flex flex-wrap items-center gap-2 print:hidden">
                            <Button variant="outline" onClick={() => window.print()}>
                                <Printer /> Print
                            </Button>
                            {can.update && (
                                <Button variant="outline" asChild>
                                    <Link href={`/finance/invoices/${invoice.id}/edit`}>
                                        <Pencil /> Edit Draft
                                    </Link>
                                </Button>
                            )}
                            {can.send && (
                                <Button onClick={() => router.post(`/finance/invoices/${invoice.id}/send`, {}, { preserveScroll: true })}>
                                    <Send /> Issue &amp; Post
                                </Button>
                            )}
                            {can.record_payment && (
                                <Button
                                    onClick={() => {
                                        paymentForm.setData('amount', String(invoice.balance_due));
                                        setPaymentOpen(true);
                                    }}
                                >
                                    <CreditCard /> Record Payment
                                </Button>
                            )}
                            {can.void && (
                                <Button variant="destructive" onClick={() => setVoidOpen(true)}>
                                    <Ban /> Void
                                </Button>
                            )}
                        </div>
                    }
                />

                <div className="grid gap-4 sm:grid-cols-2 lg:grid-cols-4">
                    <Card>
                        <CardContent className="p-4">
                            <p className="text-[11px] font-bold tracking-[0.06em] text-muted-foreground uppercase">Total</p>
                            <p className="mt-1 font-mono text-lg font-bold">{fmt(invoice.total, invoice.currency)}</p>
                        </CardContent>
                    </Card>
                    <Card>
                        <CardContent className="p-4">
                            <p className="text-[11px] font-bold tracking-[0.06em] text-muted-foreground uppercase">Amount Paid</p>
                            <p className="mt-1 font-mono text-lg font-bold text-emerald-700">{fmt(invoice.amount_paid, invoice.currency)}</p>
                        </CardContent>
                    </Card>
                    <Card>
                        <CardContent className="p-4">
                            <p className="text-[11px] font-bold tracking-[0.06em] text-muted-foreground uppercase">Balance Due</p>
                            <p className="mt-1 font-mono text-lg font-bold text-amber-700">{fmt(invoice.balance_due, invoice.currency)}</p>
                        </CardContent>
                    </Card>
                    <Card>
                        <CardContent className="p-4">
                            <p className="text-[11px] font-bold tracking-[0.06em] text-muted-foreground uppercase">Issue / Due Date</p>
                            <p className="mt-1 font-mono text-sm font-semibold">
                                {invoice.issue_date} → {invoice.due_date}
                            </p>
                        </CardContent>
                    </Card>
                </div>

                <Card>
                    <CardHeader>
                        <CardTitle>Invoice Line Items</CardTitle>
                    </CardHeader>
                    <CardContent className="overflow-x-auto">
                        <table className="w-full text-sm">
                            <thead className="border-b border-border text-left text-xs uppercase text-muted-foreground">
                                <tr>
                                    <th className="py-2 pr-4">Description</th>
                                    <th className="py-2 pr-4 text-right">Qty</th>
                                    <th className="py-2 pr-4 text-right">Unit Price</th>
                                    <th className="py-2 pr-4">Tax</th>
                                    <th className="py-2 text-right">Line Total</th>
                                </tr>
                            </thead>
                            <tbody className="divide-y divide-border">
                                {invoice.items.map((item) => (
                                    <tr key={item.id}>
                                        <td className="py-3 pr-4">
                                            <div className="font-medium text-foreground">{item.description}</div>
                                            <div className="text-xs text-muted-foreground">
                                                {item.product_label ? `${item.product_label} · ` : ''}
                                                {item.account_label}
                                                {item.discount_amount > 0 ? ` · Discount: -${fmt(item.discount_amount, invoice.currency)}` : ''}
                                            </div>
                                        </td>
                                        <td className="py-3 pr-4 text-right font-mono">{item.quantity}</td>
                                        <td className="py-3 pr-4 text-right font-mono">{fmt(item.unit_price, invoice.currency)}</td>
                                        <td className="py-3 pr-4 text-xs text-muted-foreground">{item.tax_label}</td>
                                        <td className="py-3 text-right font-mono font-semibold">{fmt(item.line_total, invoice.currency)}</td>
                                    </tr>
                                ))}
                            </tbody>
                            <tfoot className="border-t border-border text-sm">
                                <tr>
                                    <td colSpan={4} className="py-2 pr-4 text-right text-muted-foreground">
                                        Subtotal
                                    </td>
                                    <td className="py-2 text-right font-mono font-medium">{fmt(invoice.subtotal, invoice.currency)}</td>
                                </tr>
                                <tr>
                                    <td colSpan={4} className="py-2 pr-4 text-right text-muted-foreground">
                                        Tax Total
                                    </td>
                                    <td className="py-2 text-right font-mono font-medium">{fmt(invoice.tax_total, invoice.currency)}</td>
                                </tr>
                                <tr className="text-base font-bold">
                                    <td colSpan={4} className="py-2 pr-4 text-right">
                                        Total
                                    </td>
                                    <td className="py-2 text-right font-mono">{fmt(invoice.total, invoice.currency)}</td>
                                </tr>
                            </tfoot>
                        </table>

                        {(invoice.notes || invoice.terms) && (
                            <div className="mt-6 grid gap-4 border-t border-border pt-4 text-sm md:grid-cols-2">
                                {invoice.notes && (
                                    <div>
                                        <p className="text-xs font-bold uppercase text-muted-foreground">Notes</p>
                                        <p className="mt-1 whitespace-pre-line text-foreground">{invoice.notes}</p>
                                    </div>
                                )}
                                {invoice.terms && (
                                    <div>
                                        <p className="text-xs font-bold uppercase text-muted-foreground">Terms</p>
                                        <p className="mt-1 whitespace-pre-line text-foreground">{invoice.terms}</p>
                                    </div>
                                )}
                            </div>
                        )}
                    </CardContent>
                </Card>

                <Card className="print:hidden">
                    <CardHeader>
                        <CardTitle>Recorded Payments ({invoice.payments.length})</CardTitle>
                    </CardHeader>
                    <CardContent>
                        {invoice.payments.length === 0 ? (
                            <p className="text-sm text-muted-foreground">No payments recorded yet.</p>
                        ) : (
                            <div className="overflow-x-auto">
                                <table className="w-full text-sm">
                                    <thead className="border-b border-border text-left text-xs uppercase text-muted-foreground">
                                        <tr>
                                            <th className="py-2 pr-4">Payment #</th>
                                            <th className="py-2 pr-4">Date</th>
                                            <th className="py-2 pr-4">Method</th>
                                            <th className="py-2 pr-4">Deposit Account</th>
                                            <th className="py-2 pr-4">Reference</th>
                                            <th className="py-2 text-right">Amount</th>
                                        </tr>
                                    </thead>
                                    <tbody className="divide-y divide-border">
                                        {invoice.payments.map((p) => (
                                            <tr key={p.id}>
                                                <td className="py-2.5 pr-4 font-mono text-xs font-semibold">{p.payment_number}</td>
                                                <td className="py-2.5 pr-4 font-mono text-xs">{p.payment_date}</td>
                                                <td className="py-2.5 pr-4">{p.payment_method_label}</td>
                                                <td className="py-2.5 pr-4 text-xs text-muted-foreground">{p.deposit_account}</td>
                                                <td className="py-2.5 pr-4 text-xs text-muted-foreground">{p.reference ?? '—'}</td>
                                                <td className="py-2.5 text-right font-mono font-semibold text-emerald-700">{fmt(p.amount, p.currency)}</td>
                                            </tr>
                                        ))}
                                    </tbody>
                                </table>
                            </div>
                        )}
                    </CardContent>
                </Card>

                {journal_entries.length > 0 && (
                    <Card className="print:hidden">
                        <CardHeader>
                            <CardTitle>Posted General Ledger Entries ({journal_entries.length})</CardTitle>
                        </CardHeader>
                        <CardContent className="space-y-4">
                            {journal_entries.map((entry) => (
                                <div key={entry.id} className="rounded-xl border border-border p-4">
                                    <div className="mb-2 flex flex-wrap items-center justify-between gap-2 text-xs">
                                        <span className="font-mono font-bold text-primary">{entry.entry_number}</span>
                                        <span className="text-muted-foreground">
                                            {entry.entry_date} · {entry.description}
                                        </span>
                                    </div>
                                    <table className="w-full text-xs">
                                        <thead className="border-b border-border text-left uppercase text-muted-foreground">
                                            <tr>
                                                <th className="py-1.5 pr-4">Account</th>
                                                <th className="py-1.5 pr-4 text-right">Debit</th>
                                                <th className="py-1.5 text-right">Credit</th>
                                            </tr>
                                        </thead>
                                        <tbody className="divide-y divide-border/60">
                                            {entry.lines.map((line) => (
                                                <tr key={line.id}>
                                                    <td className="py-1.5 pr-4 font-medium">{line.account}</td>
                                                    <td className="py-1.5 pr-4 text-right font-mono">{line.debit > 0 ? line.debit.toFixed(2) : '—'}</td>
                                                    <td className="py-1.5 text-right font-mono">{line.credit > 0 ? line.credit.toFixed(2) : '—'}</td>
                                                </tr>
                                            ))}
                                        </tbody>
                                    </table>
                                </div>
                            ))}
                        </CardContent>
                    </Card>
                )}
            </div>

            <Dialog open={paymentOpen} onOpenChange={setPaymentOpen}>
                <DialogContent className="sm:max-w-md">
                    <DialogHeader>
                        <DialogTitle>Record Payment</DialogTitle>
                        <DialogDescription>
                            Remaining balance: {fmt(invoice.balance_due, invoice.currency)}
                        </DialogDescription>
                    </DialogHeader>

                    <form onSubmit={submitPayment} className="space-y-4">
                        <div className="grid grid-cols-1 gap-4 sm:grid-cols-2">
                            <FormField label="Payment Date" htmlFor="pay_date" required error={paymentForm.errors.payment_date}>
                                <Input
                                    id="pay_date"
                                    type="date"
                                    value={paymentForm.data.payment_date}
                                    onChange={(e) => paymentForm.setData('payment_date', e.target.value)}
                                />
                            </FormField>

                            <FormField label="Amount" htmlFor="pay_amount" required error={paymentForm.errors.amount}>
                                <Input
                                    id="pay_amount"
                                    type="number"
                                    step="0.01"
                                    min="0.01"
                                    max={invoice.balance_due}
                                    value={paymentForm.data.amount}
                                    onChange={(e) => paymentForm.setData('amount', e.target.value)}
                                />
                            </FormField>
                        </div>

                        <FormField label="Payment Method" htmlFor="pay_method" required error={paymentForm.errors.payment_method}>
                            <Select value={paymentForm.data.payment_method} onValueChange={(value) => paymentForm.setData('payment_method', value)}>
                                <SelectTrigger id="pay_method">
                                    <SelectValue />
                                </SelectTrigger>
                                <SelectContent>
                                    {payment_methods.map((m) => (
                                        <SelectItem key={m.value} value={m.value}>
                                            {m.label}
                                        </SelectItem>
                                    ))}
                                </SelectContent>
                            </Select>
                        </FormField>

                        <FormField label="Deposit Account" htmlFor="pay_account" error={paymentForm.errors.deposit_account_id}>
                            <SearchableSelect
                                id="pay_account"
                                value={paymentForm.data.deposit_account_id}
                                onChange={(value) => paymentForm.setData('deposit_account_id', value)}
                                options={deposit_accounts.map((a) => ({ value: String(a.id), label: a.label }))}
                                placeholder="Default Cash & Bank"
                                searchPlaceholder="Search asset accounts..."
                                clearable
                                hasError={Boolean(paymentForm.errors.deposit_account_id)}
                            />
                        </FormField>

                        <FormField
                            label="Reference"
                            htmlFor="pay_ref"
                            required
                            hint="Enter carefully — this reference number will be cross-checked against bank or payment records for verification."
                            error={paymentForm.errors.reference}
                        >
                            <Input
                                id="pay_ref"
                                required
                                value={paymentForm.data.reference}
                                onChange={(e) => paymentForm.setData('reference', e.target.value)}
                                placeholder="e.g. CBE-TXN-98431"
                            />
                        </FormField>

                        <DialogFooter>
                            <Button type="button" variant="outline" onClick={() => setPaymentOpen(false)}>
                                Cancel
                            </Button>
                            <Button type="submit" disabled={paymentForm.processing}>
                                {paymentForm.processing ? 'Recording...' : 'Record Payment'}
                            </Button>
                        </DialogFooter>
                    </form>
                </DialogContent>
            </Dialog>

            <Dialog open={voidOpen} onOpenChange={setVoidOpen}>
                <DialogContent className="sm:max-w-md">
                    <DialogHeader>
                        <DialogTitle>Void {invoice.invoice_number}</DialogTitle>
                        <DialogDescription>
                            Voiding cancels this invoice and posts a reversing ledger entry if it was already issued.
                        </DialogDescription>
                    </DialogHeader>
                    <form onSubmit={submitVoid} className="space-y-4">
                        <FormField label="Reason for voiding" htmlFor="void_reason" required error={voidForm.errors.reason}>
                            <Textarea
                                id="void_reason"
                                rows={3}
                                value={voidForm.data.reason}
                                onChange={(e) => voidForm.setData('reason', e.target.value)}
                                placeholder="Explain why this invoice is being voided..."
                            />
                        </FormField>
                        <DialogFooter>
                            <Button type="button" variant="outline" onClick={() => setVoidOpen(false)}>
                                Cancel
                            </Button>
                            <Button type="submit" variant="destructive" disabled={voidForm.processing}>
                                {voidForm.processing ? 'Voiding...' : 'Confirm Void'}
                            </Button>
                        </DialogFooter>
                    </form>
                </DialogContent>
            </Dialog>
        </AccessShell>
    );
}
