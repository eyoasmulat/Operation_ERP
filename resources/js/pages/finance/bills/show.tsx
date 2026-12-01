import FinanceDateInput from '@/components/finance/finance-date-input';
import { FormEvent, useState } from 'react';
import { Link, router, useForm, usePage } from '@inertiajs/react';
import { Ban, CheckCircle2, CreditCard, Pause, Pencil, Play, Repeat } from 'lucide-react';
import AccessShell from '@/components/access/access-shell';
import DetailHeader from '@/components/common/detail-header';
import LinkedDocuments from '@/components/documents/linked-documents';
import { SearchableSelect } from '@/components/common/searchable-select';
import { Badge } from '@/components/shadcn/badge';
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
import { Input } from '@/components/shadcn/input';
import { Select, SelectContent, SelectItem, SelectTrigger, SelectValue } from '@/components/shadcn/select';
import { Textarea } from '@/components/shadcn/textarea';
import FormField from '@/components/ui/form-field';

type BillDetail = {
    id: number;
    bill_number: string;
    vendor_reference: string | null;
    vendor_name: string;
    vendor_tax_id: string | null;
    project_label: string | null;
    cost_center_label: string | null;
    bill_date: string;
    due_date: string;
    billing_cycle: string;
    is_recurring: boolean;
    recurring_active: boolean;
    next_bill_date: string | null;
    recurring_ends_on: string | null;
    status: string;
    status_label: string;
    currency: string;
    subtotal: number;
    tax_total: number;
    total: number;
    amount_paid: number;
    balance_due: number;
    notes: string | null;
    posted_at: string | null;
    voided_at: string | null;
    void_reason: string | null;
    created_by: string | null;
    items: {
        id: number;
        description: string;
        quantity: number;
        unit_price: number;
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
        withholding_amount: number;
        currency: string;
        payment_method_label: string;
        reference: string | null;
        withholding_reference: string | null;
        payment_account: string;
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
    bill: BillDetail;
    journal_entries: JournalEntry[];
    payment_methods: { value: string; label: string }[];
    payment_accounts: { id: number; label: string }[];
    can: { update: boolean; post: boolean; record_payment: boolean; void: boolean; toggle_recurring: boolean };
};

const fmt = (amount: number, currency: string) =>
    `${amount.toLocaleString(undefined, { minimumFractionDigits: 2, maximumFractionDigits: 2 })} ${currency}`;

export default function FinanceBillShow() {
    const { bill, journal_entries, payment_methods, payment_accounts, can, errors } = usePage<
        PageProps & { errors?: Record<string, string> }
    >().props;
    const actionError = errors?.date ?? errors?.bill ?? errors?.status ?? null;
    const [paymentOpen, setPaymentOpen] = useState(false);
    const [voidOpen, setVoidOpen] = useState(false);

    const paymentForm = useForm({
        payment_date: new Date().toISOString().slice(0, 10),
        amount: String(bill.balance_due),
        withholding_amount: '0',
        withholding_reference: '',
        payment_method: 'bank_transfer',
        payment_account_id: payment_accounts[0] ? String(payment_accounts[0].id) : '',
        reference: '',
        notes: '',
    });

    const voidForm = useForm({ reason: '' });

    const whtNumeric = Number(paymentForm.data.withholding_amount || 0);
    const cashNumeric = Number(paymentForm.data.amount || 0);
    const settledPreview = Math.round((cashNumeric + whtNumeric) * 100) / 100;

    function applyTwoPercentWht() {
        const wht = Math.round(bill.subtotal * 0.02 * 100) / 100;
        const cash = Math.max(0, Math.round((bill.balance_due - wht) * 100) / 100);
        paymentForm.setData({
            ...paymentForm.data,
            withholding_amount: wht.toFixed(2),
            amount: cash.toFixed(2),
        });
    }

    function submitPayment(event: FormEvent<HTMLFormElement>) {
        event.preventDefault();
        paymentForm.post(`/finance/bills/${bill.id}/payments`, {
            preserveScroll: true,
            onSuccess: () => {
                setPaymentOpen(false);
                paymentForm.reset();
            },
        });
    }

    function submitVoid(event: FormEvent<HTMLFormElement>) {
        event.preventDefault();
        voidForm.post(`/finance/bills/${bill.id}/void`, {
            preserveScroll: true,
            onSuccess: () => {
                setVoidOpen(false);
                voidForm.reset();
            },
        });
    }

    return (
        <AccessShell title={`Bill ${bill.bill_number}`} hideHeader>
            <div className="space-y-6">
                <DetailHeader
                    breadcrumbs={[
                        { label: 'Finance', href: '/finance/bills' },
                        { label: 'Vendor Bills', href: '/finance/bills' },
                        { label: bill.bill_number },
                    ]}
                    avatar="AP"
                    title={bill.bill_number}
                    meta={`${bill.vendor_name}${bill.vendor_reference ? ` · Vendor Ref: ${bill.vendor_reference}` : ''}`}
                    badges={
                        <div className="flex flex-wrap items-center gap-1.5">
                            <Badge variant={bill.status === 'paid' ? 'default' : bill.status === 'overdue' ? 'destructive' : 'secondary'}>
                                {bill.status_label}
                            </Badge>
                            {bill.is_recurring && (
                                <Badge variant="outline" className="gap-1">
                                    <Repeat className="size-3" />
                                    {bill.billing_cycle.charAt(0).toUpperCase() + bill.billing_cycle.slice(1)}
                                    {bill.recurring_active
                                        ? bill.next_bill_date
                                            ? ` · Next ${bill.next_bill_date}`
                                            : ''
                                        : ' · Paused'}
                                </Badge>
                            )}
                        </div>
                    }
                    actions={
                        <div className="flex flex-wrap items-center gap-2">
                            {can.toggle_recurring && (
                                <Button
                                    variant="outline"
                                    onClick={() =>
                                        router.post(`/finance/bills/${bill.id}/toggle-recurring`, {}, { preserveScroll: true })
                                    }
                                >
                                    {bill.recurring_active ? (
                                        <>
                                            <Pause /> Pause Recurring
                                        </>
                                    ) : (
                                        <>
                                            <Play /> Resume Recurring
                                        </>
                                    )}
                                </Button>
                            )}
                            {can.update && (
                                <Button variant="outline" asChild>
                                    <Link href={`/finance/bills/${bill.id}/edit`}>
                                        <Pencil /> Edit Draft
                                    </Link>
                                </Button>
                            )}
                            {can.post && (
                                <Button onClick={() => router.post(`/finance/bills/${bill.id}/post`, {}, { preserveScroll: true })}>
                                    <CheckCircle2 /> Post to AP
                                </Button>
                            )}
                            {can.record_payment && (
                                <Button
                                    onClick={() => {
                                        paymentForm.setData({
                                            ...paymentForm.data,
                                            amount: String(bill.balance_due),
                                            withholding_amount: '0',
                                            withholding_reference: '',
                                        });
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

                {actionError && (
                    <div
                        role="alert"
                        className="rounded-xl border border-destructive/40 bg-destructive/10 px-4 py-3 text-sm font-medium text-destructive"
                    >
                        {actionError}
                    </div>
                )}

                <div className="grid gap-4 sm:grid-cols-2 lg:grid-cols-4">
                    <Card>
                        <CardContent className="p-4">
                            <p className="text-[11px] font-bold tracking-[0.06em] text-muted-foreground uppercase">Bill Total</p>
                            <p className="mt-1 font-mono text-lg font-bold">{fmt(bill.total, bill.currency)}</p>
                        </CardContent>
                    </Card>
                    <Card>
                        <CardContent className="p-4">
                            <p className="text-[11px] font-bold tracking-[0.06em] text-muted-foreground uppercase">Paid / Settled</p>
                            <p className="mt-1 font-mono text-lg font-bold text-emerald-700">{fmt(bill.amount_paid, bill.currency)}</p>
                        </CardContent>
                    </Card>
                    <Card>
                        <CardContent className="p-4">
                            <p className="text-[11px] font-bold tracking-[0.06em] text-muted-foreground uppercase">Balance Due</p>
                            <p className="mt-1 font-mono text-lg font-bold text-amber-700">{fmt(bill.balance_due, bill.currency)}</p>
                        </CardContent>
                    </Card>
                    <Card>
                        <CardContent className="p-4">
                            <p className="text-[11px] font-bold tracking-[0.06em] text-muted-foreground uppercase">Bill / Due Date</p>
                            <p className="mt-1 font-mono text-sm font-semibold">
                                {bill.bill_date} → {bill.due_date}
                            </p>
                        </CardContent>
                    </Card>
                </div>

                <Card>
                    <CardHeader>
                        <CardTitle>Bill Line Items</CardTitle>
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
                                {bill.items.map((item) => (
                                    <tr key={item.id}>
                                        <td className="py-3 pr-4">
                                            <div className="font-medium text-foreground">{item.description}</div>
                                            <div className="text-xs text-muted-foreground">{item.account_label}</div>
                                        </td>
                                        <td className="py-3 pr-4 text-right font-mono">{item.quantity}</td>
                                        <td className="py-3 pr-4 text-right font-mono">{fmt(item.unit_price, bill.currency)}</td>
                                        <td className="py-3 pr-4 text-xs text-muted-foreground">{item.tax_label}</td>
                                        <td className="py-3 text-right font-mono font-semibold">{fmt(item.line_total, bill.currency)}</td>
                                    </tr>
                                ))}
                            </tbody>
                            <tfoot className="border-t border-border text-sm">
                                <tr>
                                    <td colSpan={4} className="py-2 pr-4 text-right text-muted-foreground">Subtotal</td>
                                    <td className="py-2 text-right font-mono font-medium">{fmt(bill.subtotal, bill.currency)}</td>
                                </tr>
                                <tr>
                                    <td colSpan={4} className="py-2 pr-4 text-right text-muted-foreground">Input Tax Total</td>
                                    <td className="py-2 text-right font-mono font-medium">{fmt(bill.tax_total, bill.currency)}</td>
                                </tr>
                                <tr className="text-base font-bold">
                                    <td colSpan={4} className="py-2 pr-4 text-right">Total</td>
                                    <td className="py-2 text-right font-mono">{fmt(bill.total, bill.currency)}</td>
                                </tr>
                            </tfoot>
                        </table>
                    </CardContent>
                </Card>

                <Card>
                    <CardHeader>
                        <CardTitle>Recorded Bill Payments ({bill.payments.length})</CardTitle>
                    </CardHeader>
                    <CardContent>
                        {bill.payments.length === 0 ? (
                            <p className="text-sm text-muted-foreground">No payments recorded yet.</p>
                        ) : (
                            <div className="overflow-x-auto">
                                <table className="w-full text-sm">
                                    <thead className="border-b border-border text-left text-xs uppercase text-muted-foreground">
                                        <tr>
                                            <th className="py-2 pr-4">Payment #</th>
                                            <th className="py-2 pr-4">Date</th>
                                            <th className="py-2 pr-4">Method</th>
                                            <th className="py-2 pr-4">Paid From</th>
                                            <th className="py-2 pr-4">Reference</th>
                                            <th className="py-2 pr-4 text-right">WHT Withheld</th>
                                            <th className="py-2 text-right">Cash Paid</th>
                                        </tr>
                                    </thead>
                                    <tbody className="divide-y divide-border">
                                        {bill.payments.map((p) => (
                                            <tr key={p.id}>
                                                <td className="py-2.5 pr-4 font-mono text-xs font-semibold">{p.payment_number}</td>
                                                <td className="py-2.5 pr-4 font-mono text-xs">{p.payment_date}</td>
                                                <td className="py-2.5 pr-4">{p.payment_method_label}</td>
                                                <td className="py-2.5 pr-4 text-xs text-muted-foreground">{p.payment_account}</td>
                                                <td className="py-2.5 pr-4 text-xs text-muted-foreground">
                                                    <div>{p.reference ?? '—'}</div>
                                                    {p.withholding_reference && (
                                                        <div className="font-mono text-[11px] text-amber-700">
                                                            WHT Cert: {p.withholding_reference}
                                                        </div>
                                                    )}
                                                </td>
                                                <td className="py-2.5 pr-4 text-right font-mono text-xs text-amber-700">
                                                    {p.withholding_amount > 0 ? fmt(p.withholding_amount, p.currency) : '—'}
                                                </td>
                                                <td className="py-2.5 text-right font-mono font-semibold text-emerald-700">
                                                    {fmt(p.amount, p.currency)}
                                                </td>
                                            </tr>
                                        ))}
                                    </tbody>
                                </table>
                            </div>
                        )}
                    </CardContent>
                </Card>

                {journal_entries.length > 0 && (
                    <Card>
                        <CardHeader>
                            <CardTitle>Posted General Ledger Entries ({journal_entries.length})</CardTitle>
                        </CardHeader>
                        <CardContent className="space-y-4">
                            {journal_entries.map((entry) => (
                                <div key={entry.id} className="rounded-xl border border-border p-4">
                                    <div className="mb-2 flex flex-wrap items-center justify-between gap-2 text-xs">
                                        <Link href={`/finance/journals/${entry.id}`} className="font-mono font-bold text-primary hover:underline">
                                            {entry.entry_number}
                                        </Link>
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

                <LinkedDocuments type="finance_bill" id={bill.id} />
            </div>

            <Dialog open={paymentOpen} onOpenChange={setPaymentOpen}>
                <DialogContent className="sm:max-w-lg">
                    <DialogHeader>
                        <DialogTitle>Record Vendor Bill Payment</DialogTitle>
                        <DialogDescription>
                            Remaining balance: {fmt(bill.balance_due, bill.currency)} (Pre-tax subtotal: {fmt(bill.subtotal, bill.currency)})
                        </DialogDescription>
                    </DialogHeader>

                    <form onSubmit={submitPayment} className="space-y-4">
                        <div className="grid grid-cols-1 gap-4 sm:grid-cols-2">
                            <FormField label="Payment Date" htmlFor="bpay_date" required error={paymentForm.errors.payment_date}>
                                <FinanceDateInput
                                    id="bpay_date"
                                    value={paymentForm.data.payment_date}
                                    onChange={(value) => paymentForm.setData('payment_date', value)}
                                    blockClosedPeriods
                                />
                            </FormField>

                            <FormField label="Cash Paid Out" htmlFor="bpay_amount" required error={paymentForm.errors.amount}>
                                <Input
                                    id="bpay_amount"
                                    type="number"
                                    step="0.01"
                                    min="0"
                                    max={bill.balance_due}
                                    value={paymentForm.data.amount}
                                    onChange={(e) => paymentForm.setData('amount', e.target.value)}
                                />
                            </FormField>
                        </div>

                        <div className="rounded-lg border border-border bg-muted/30 p-3 space-y-3">
                            <div className="flex items-center justify-between gap-2">
                                <span className="text-xs font-semibold text-foreground">
                                    Withholding Tax (WHT) Withheld for ERCA
                                </span>
                                <Button type="button" variant="outline" size="sm" onClick={applyTwoPercentWht}>
                                    Apply 2% WHT
                                </Button>
                            </div>
                            <div className="grid grid-cols-1 gap-3 sm:grid-cols-2">
                                <FormField
                                    label="WHT Amount"
                                    htmlFor="bpay_wht"
                                    error={paymentForm.errors.withholding_amount}
                                    hint="Credited to 2150 — WHT Payable"
                                >
                                    <Input
                                        id="bpay_wht"
                                        type="number"
                                        step="0.01"
                                        min="0"
                                        value={paymentForm.data.withholding_amount}
                                        onChange={(e) => paymentForm.setData('withholding_amount', e.target.value)}
                                    />
                                </FormField>
                                <FormField
                                    label="WHT Receipt #"
                                    htmlFor="bpay_wht_ref"
                                    required={whtNumeric > 0}
                                    error={paymentForm.errors.withholding_reference}
                                    hint="Required when WHT > 0"
                                >
                                    <Input
                                        id="bpay_wht_ref"
                                        required={whtNumeric > 0}
                                        value={paymentForm.data.withholding_reference}
                                        onChange={(e) => paymentForm.setData('withholding_reference', e.target.value)}
                                        placeholder="e.g. WHT-OUT-0012"
                                    />
                                </FormField>
                            </div>
                            <div className="flex items-center justify-between text-xs text-muted-foreground">
                                <span>Total AP Settled (Cash + WHT):</span>
                                <span className="font-mono font-bold text-foreground">
                                    {fmt(settledPreview, bill.currency)}
                                </span>
                            </div>
                        </div>

                        <FormField label="Payment Method" htmlFor="bpay_method" required error={paymentForm.errors.payment_method}>
                            <Select value={paymentForm.data.payment_method} onValueChange={(value) => paymentForm.setData('payment_method', value)}>
                                <SelectTrigger id="bpay_method">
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

                        <FormField label="Paid From Account" htmlFor="bpay_account" error={paymentForm.errors.payment_account_id}>
                            <SearchableSelect
                                id="bpay_account"
                                value={paymentForm.data.payment_account_id}
                                onChange={(value) => paymentForm.setData('payment_account_id', value)}
                                options={payment_accounts.map((a) => ({ value: String(a.id), label: a.label }))}
                                placeholder="Default Cash & Bank"
                                searchPlaceholder="Search cash/bank accounts..."
                                clearable
                            />
                        </FormField>

                        <FormField
                            label="Payment Reference"
                            htmlFor="bpay_ref"
                            required
                            hint="Enter carefully — this reference number will be cross-checked against bank or payment records for verification."
                            error={paymentForm.errors.reference}
                        >
                            <Input
                                id="bpay_ref"
                                required
                                value={paymentForm.data.reference}
                                onChange={(e) => paymentForm.setData('reference', e.target.value)}
                                placeholder="e.g. CBE-OUT-44910"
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
                        <DialogTitle>Void {bill.bill_number}</DialogTitle>
                        <DialogDescription>
                            Voiding cancels this vendor bill and posts a reversing ledger entry if it was already posted.
                        </DialogDescription>
                    </DialogHeader>
                    <form onSubmit={submitVoid} className="space-y-4">
                        <FormField label="Reason for voiding" htmlFor="bvoid_reason" required error={voidForm.errors.reason}>
                            <Textarea
                                id="bvoid_reason"
                                rows={3}
                                value={voidForm.data.reason}
                                onChange={(e) => voidForm.setData('reason', e.target.value)}
                                placeholder="Explain why this vendor bill is being voided..."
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
