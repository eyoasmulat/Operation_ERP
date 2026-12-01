import FinanceDateInput from '@/components/finance/finance-date-input';
import { FormEvent, useState } from 'react';
import { router, useForm, usePage } from '@inertiajs/react';
import { CheckCircle2, CreditCard, Download, Printer, XCircle } from 'lucide-react';
import AccessShell from '@/components/access/access-shell';
import DetailHeader from '@/components/common/detail-header';
import LinkedDocuments from '@/components/documents/linked-documents';
import { SearchableSelect } from '@/components/common/searchable-select';
import { formatEthiopianDate } from '@/lib/ethiopian-calendar';
import { Badge } from '@/components/shadcn/badge';
import { Button } from '@/components/shadcn/button';
import { Card, CardContent, CardHeader, CardTitle } from '@/components/shadcn/card';
import { Dialog, DialogContent, DialogDescription, DialogFooter, DialogHeader, DialogTitle } from '@/components/shadcn/dialog';
import { Input } from '@/components/shadcn/input';
import { Textarea } from '@/components/shadcn/textarea';
import FormField from '@/components/ui/form-field';

type ExpenseDetail = {
    id: number;
    expense_number: string;
    title: string;
    category_label: string;
    expense_date: string;
    amount: number;
    currency: string;
    status: string;
    status_label: string;
    merchant: string | null;
    description: string | null;
    submitter_name: string | null;
    unit_label: string | null;
    project_label: string | null;
    cost_center_label: string | null;
    expense_account_label: string;
    has_receipt: boolean;
    receipt_name: string | null;
    approved_by: string | null;
    approved_at: string | null;
    rejected_by: string | null;
    rejected_at: string | null;
    rejection_reason: string | null;
    paid_by: string | null;
    paid_at: string | null;
    payment_reference: string | null;
    payment_account_label: string | null;
};

type JournalEntry = {
    id: number;
    entry_number: string;
    entry_date: string;
    description: string;
    lines: {
        id: number;
        account: string;
        debit: number;
        credit: number;
    }[];
};

type PageProps = {
    expense: ExpenseDetail;
    journal_entries: JournalEntry[];
    payment_accounts: { id: number; label: string }[];
    can: { approve: boolean; reject: boolean; pay: boolean };
};

const fmt = (amount: number, currency: string) =>
    `${amount.toLocaleString(undefined, { minimumFractionDigits: 2, maximumFractionDigits: 2 })} ${currency}`;

export default function FinanceExpenseShow() {
    const { expense, journal_entries, payment_accounts, can, errors } = usePage<
        PageProps & { errors?: Record<string, string> }
    >().props;
    const actionError = errors?.date ?? errors?.expense ?? errors?.status ?? null;
    const [rejectOpen, setRejectOpen] = useState(false);
    const [payOpen, setPayOpen] = useState(false);

    const rejectForm = useForm({ reason: '' });
    const payForm = useForm({
        payment_date: new Date().toISOString().slice(0, 10),
        payment_reference: '',
        payment_account_id: payment_accounts[0] ? String(payment_accounts[0].id) : '',
    });

    function submitReject(event: FormEvent<HTMLFormElement>) {
        event.preventDefault();
        rejectForm.post(`/finance/expenses/${expense.id}/reject`, {
            preserveScroll: true,
            onSuccess: () => {
                setRejectOpen(false);
                rejectForm.reset();
            },
        });
    }

    function submitPay(event: FormEvent<HTMLFormElement>) {
        event.preventDefault();
        payForm.post(`/finance/expenses/${expense.id}/pay`, {
            preserveScroll: true,
            onSuccess: () => {
                setPayOpen(false);
                payForm.reset();
            },
        });
    }

    return (
        <AppShellWrapper expense={expense}>
            {/* Dedicated Print-Only Expense Voucher Sheet */}
            <div className="hidden text-slate-900 print:block">
                <div className="flex items-start justify-between border-b-2 border-slate-900 pb-5">
                    <div>
                        <p className="text-xs font-bold tracking-[0.14em] text-slate-500 uppercase">Expense Claim Voucher</p>
                        <h1 className="mt-1 font-mono text-2xl font-bold text-slate-900">{expense.expense_number}</h1>
                        <p className="mt-1 text-xs font-semibold tracking-wide text-slate-700 uppercase">
                            Status: {expense.status_label}
                        </p>
                    </div>
                    <div className="space-y-1 text-right text-xs text-slate-700">
                        <div>
                            <span className="text-slate-500">Expense Date: </span>
                            <span className="font-mono font-semibold text-slate-900">
                                {expense.expense_date} ({formatEthiopianDate(expense.expense_date, 'en')})
                            </span>
                        </div>
                        <div>
                            <span className="text-slate-500">Currency: </span>
                            <span className="font-mono font-semibold text-slate-900">{expense.currency}</span>
                        </div>
                        <div>
                            <span className="text-slate-500">Amount: </span>
                            <span className="font-mono text-sm font-bold text-slate-900">
                                {fmt(expense.amount, expense.currency)}
                            </span>
                        </div>
                    </div>
                </div>

                {expense.status === 'rejected' && (
                    <div className="mt-4 rounded border border-rose-300 bg-rose-50 px-3 py-2 text-xs text-rose-900">
                        <span className="font-bold uppercase">Rejected</span>
                        {expense.rejected_by ? ` by ${expense.rejected_by}` : ''}
                        {expense.rejected_at ? ` on ${expense.rejected_at}` : ''}
                        {expense.rejection_reason ? ` — ${expense.rejection_reason}` : ''}
                    </div>
                )}

                <div className="mt-5 grid grid-cols-2 gap-4 text-xs">
                    <div className="space-y-1.5">
                        <div>
                            <span className="text-slate-500">Title: </span>
                            <span className="font-semibold text-slate-900">{expense.title}</span>
                        </div>
                        <div>
                            <span className="text-slate-500">Submitted By: </span>
                            <span className="font-semibold text-slate-900">{expense.submitter_name ?? '—'}</span>
                        </div>
                        <div>
                            <span className="text-slate-500">Category: </span>
                            <span className="font-semibold text-slate-900">{expense.category_label}</span>
                        </div>
                        <div>
                            <span className="text-slate-500">Merchant / Vendor: </span>
                            <span className="font-semibold text-slate-900">{expense.merchant ?? '—'}</span>
                        </div>
                    </div>
                    <div className="space-y-1.5">
                        <div>
                            <span className="text-slate-500">Expense Account: </span>
                            <span className="font-mono font-semibold text-slate-900">{expense.expense_account_label}</span>
                        </div>
                        {expense.cost_center_label && (
                            <div>
                                <span className="text-slate-500">Cost Center: </span>
                                <span className="font-semibold text-slate-900">{expense.cost_center_label}</span>
                            </div>
                        )}
                        {expense.unit_label && (
                            <div>
                                <span className="text-slate-500">Unit: </span>
                                <span className="font-semibold text-slate-900">{expense.unit_label}</span>
                            </div>
                        )}
                        {expense.project_label && (
                            <div>
                                <span className="text-slate-500">Project: </span>
                                <span className="font-semibold text-slate-900">{expense.project_label}</span>
                            </div>
                        )}
                        <div>
                            <span className="text-slate-500">Receipt Attached: </span>
                            <span className="font-semibold text-slate-900">
                                {expense.has_receipt ? (expense.receipt_name ?? 'Yes') : 'No'}
                            </span>
                        </div>
                    </div>
                </div>

                {expense.description && (
                    <div className="mt-5 rounded border border-slate-200 p-3 text-xs">
                        <p className="text-[10px] font-bold tracking-[0.1em] text-slate-500 uppercase">Business Purpose</p>
                        <p className="mt-1 whitespace-pre-line text-slate-800">{expense.description}</p>
                    </div>
                )}

                <div className="mt-5 grid grid-cols-2 gap-4 rounded border border-slate-200 bg-slate-50 p-3 text-xs">
                    <div>
                        <p className="text-[10px] font-bold tracking-[0.1em] text-slate-500 uppercase">Approval Status</p>
                        <p className="mt-1 font-semibold text-slate-900">
                            {expense.approved_by
                                ? `Approved by ${expense.approved_by}${expense.approved_at ? ` (${expense.approved_at})` : ''}`
                                : expense.status === 'rejected'
                                  ? 'Rejected'
                                  : 'Pending Approval'}
                        </p>
                    </div>
                    <div>
                        <p className="text-[10px] font-bold tracking-[0.1em] text-slate-500 uppercase">Reimbursement Status</p>
                        <p className="mt-1 font-semibold text-slate-900">
                            {expense.paid_by
                                ? `Reimbursed by ${expense.paid_by}${expense.paid_at ? ` (${expense.paid_at})` : ''}`
                                : 'Unpaid'}
                        </p>
                        {expense.payment_reference && (
                            <p className="mt-0.5 font-mono text-[11px] text-slate-600">Ref: {expense.payment_reference}</p>
                        )}
                    </div>
                </div>

                <div className="mt-12 grid grid-cols-3 gap-8 text-xs">
                    <div className="border-t border-slate-400 pt-2">
                        <p className="font-semibold text-slate-700">Submitted By</p>
                        <p className="text-slate-500">{expense.submitter_name ?? 'Signature & Date'}</p>
                    </div>
                    <div className="border-t border-slate-400 pt-2">
                        <p className="font-semibold text-slate-700">Approved By</p>
                        <p className="text-slate-500">{expense.approved_by ?? 'Signature & Date'}</p>
                    </div>
                    <div className="border-t border-slate-400 pt-2">
                        <p className="font-semibold text-slate-700">Paid / Finance</p>
                        <p className="text-slate-500">{expense.paid_by ?? 'Signature & Date'}</p>
                    </div>
                </div>
            </div>

            <div className="space-y-6 print:hidden">
                <DetailHeader
                    breadcrumbs={[
                        { label: 'Finance', href: '/finance/expenses' },
                        { label: 'Expenses', href: '/finance/expenses' },
                        { label: expense.expense_number },
                    ]}
                    avatar="EX"
                    title={expense.expense_number}
                    meta={expense.title}
                    badges={
                        <Badge variant={expense.status === 'paid' ? 'default' : expense.status === 'rejected' ? 'destructive' : 'secondary'}>
                            {expense.status_label}
                        </Badge>
                    }
                    actions={
                        <div className="flex flex-wrap items-center gap-2">
                            <Button variant="outline" onClick={() => window.print()}>
                                <Printer /> Print
                            </Button>
                            {expense.has_receipt && (
                                <Button variant="outline" asChild>
                                    <a href={`/finance/expenses/${expense.id}/receipt`}>
                                        <Download /> Download Receipt
                                    </a>
                                </Button>
                            )}
                            {can.approve && (
                                <Button onClick={() => router.post(`/finance/expenses/${expense.id}/approve`, {}, { preserveScroll: true })}>
                                    <CheckCircle2 /> Approve &amp; Post
                                </Button>
                            )}
                            {can.reject && (
                                <Button variant="destructive" onClick={() => setRejectOpen(true)}>
                                    <XCircle /> Reject
                                </Button>
                            )}
                            {can.pay && (
                                <Button onClick={() => setPayOpen(true)}>
                                    <CreditCard /> Mark Reimbursed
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
                            <p className="text-[11px] font-bold tracking-[0.06em] text-muted-foreground uppercase">Amount</p>
                            <p className="mt-1 font-mono text-lg font-bold">{fmt(expense.amount, expense.currency)}</p>
                        </CardContent>
                    </Card>
                    <Card>
                        <CardContent className="p-4">
                            <p className="text-[11px] font-bold tracking-[0.06em] text-muted-foreground uppercase">Submitted By</p>
                            <p className="mt-1 text-sm font-semibold">{expense.submitter_name ?? '—'}</p>
                        </CardContent>
                    </Card>
                    <Card>
                        <CardContent className="p-4">
                            <p className="text-[11px] font-bold tracking-[0.06em] text-muted-foreground uppercase">Expense Date</p>
                            <p className="mt-1 font-mono text-sm font-semibold">{expense.expense_date}</p>
                        </CardContent>
                    </Card>
                    <Card>
                        <CardContent className="p-4">
                            <p className="text-[11px] font-bold tracking-[0.06em] text-muted-foreground uppercase">Category</p>
                            <p className="mt-1 text-sm font-semibold">{expense.category_label}</p>
                        </CardContent>
                    </Card>
                </div>

                <Card>
                    <CardHeader>
                        <CardTitle>Claim Details</CardTitle>
                    </CardHeader>
                    <CardContent className="grid gap-4 text-sm md:grid-cols-2">
                        <div>
                            <p className="text-xs font-bold uppercase text-muted-foreground">Expense Account</p>
                            <p className="mt-1 font-medium">{expense.expense_account_label}</p>
                        </div>
                        <div>
                            <p className="text-xs font-bold uppercase text-muted-foreground">Merchant / Vendor</p>
                            <p className="mt-1 font-medium">{expense.merchant ?? '—'}</p>
                        </div>
                        <div>
                            <p className="text-xs font-bold uppercase text-muted-foreground">Organizational Unit</p>
                            <p className="mt-1 font-medium">{expense.unit_label ?? '—'}</p>
                        </div>
                        <div>
                            <p className="text-xs font-bold uppercase text-muted-foreground">Project / Cost Center</p>
                            <p className="mt-1 font-medium">
                                {[expense.project_label, expense.cost_center_label].filter(Boolean).join(' · ') || '—'}
                            </p>
                        </div>
                        {expense.description && (
                            <div className="md:col-span-2">
                                <p className="text-xs font-bold uppercase text-muted-foreground">Business Purpose</p>
                                <p className="mt-1 whitespace-pre-line">{expense.description}</p>
                            </div>
                        )}
                        {expense.rejection_reason && (
                            <div className="rounded-xl border border-destructive/30 bg-destructive/5 p-3 md:col-span-2">
                                <p className="text-xs font-bold uppercase text-destructive">
                                    Rejected by {expense.rejected_by} ({expense.rejected_at})
                                </p>
                                <p className="mt-1 text-sm">{expense.rejection_reason}</p>
                            </div>
                        )}
                        {expense.payment_reference && (
                            <div className="rounded-xl border border-emerald-200 bg-emerald-50 p-3 md:col-span-2">
                                <p className="text-xs font-bold uppercase text-emerald-800">
                                    Reimbursed by {expense.paid_by} ({expense.paid_at})
                                </p>
                                <p className="mt-1 text-sm text-emerald-950">
                                    Reference: <span className="font-mono font-semibold">{expense.payment_reference}</span>
                                    {expense.payment_account_label ? ` · Paid from ${expense.payment_account_label}` : ''}
                                </p>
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

                <LinkedDocuments type="finance_expense" id={expense.id} />
            </div>

            <Dialog open={rejectOpen} onOpenChange={setRejectOpen}>
                <DialogContent className="sm:max-w-md">
                    <DialogHeader>
                        <DialogTitle>Reject {expense.expense_number}</DialogTitle>
                        <DialogDescription>Provide a clear reason so the employee knows why this claim was rejected.</DialogDescription>
                    </DialogHeader>
                    <form onSubmit={submitReject} className="space-y-4">
                        <FormField label="Rejection Reason" htmlFor="rej_reason" required error={rejectForm.errors.reason}>
                            <Textarea
                                id="rej_reason"
                                rows={3}
                                value={rejectForm.data.reason}
                                onChange={(e) => rejectForm.setData('reason', e.target.value)}
                            />
                        </FormField>
                        <DialogFooter>
                            <Button type="button" variant="outline" onClick={() => setRejectOpen(false)}>
                                Cancel
                            </Button>
                            <Button type="submit" variant="destructive" disabled={rejectForm.processing}>
                                {rejectForm.processing ? 'Rejecting...' : 'Confirm Reject'}
                            </Button>
                        </DialogFooter>
                    </form>
                </DialogContent>
            </Dialog>

            <Dialog open={payOpen} onOpenChange={setPayOpen}>
                <DialogContent className="sm:max-w-md">
                    <DialogHeader>
                        <DialogTitle>Mark {expense.expense_number} Reimbursed</DialogTitle>
                        <DialogDescription>Amount to reimburse: {fmt(expense.amount, expense.currency)}</DialogDescription>
                    </DialogHeader>
                    <form onSubmit={submitPay} className="space-y-4">
                        <FormField label="Payment Date" htmlFor="exp_pay_date" required error={payForm.errors.payment_date}>
                            <FinanceDateInput
                                id="exp_pay_date"
                                value={payForm.data.payment_date}
                                onChange={(value) => payForm.setData('payment_date', value)}
                                blockClosedPeriods
                            />
                        </FormField>

                        <FormField label="Paid From Account" htmlFor="exp_pay_account" error={payForm.errors.payment_account_id}>
                            <SearchableSelect
                                id="exp_pay_account"
                                value={payForm.data.payment_account_id}
                                onChange={(value) => payForm.setData('payment_account_id', value)}
                                options={payment_accounts.map((a) => ({ value: String(a.id), label: a.label }))}
                                placeholder="Default Cash & Bank (1000)"
                                searchPlaceholder="Search cash/bank accounts..."
                                clearable
                                hasError={Boolean(payForm.errors.payment_account_id)}
                            />
                        </FormField>

                        <FormField
                            label="Payment Reference"
                            htmlFor="exp_pay_ref"
                            required
                            hint="Enter carefully — this reference number will be cross-checked against bank or payment records for verification."
                            error={payForm.errors.payment_reference}
                        >
                            <Input
                                id="exp_pay_ref"
                                required
                                value={payForm.data.payment_reference}
                                onChange={(e) => payForm.setData('payment_reference', e.target.value)}
                                placeholder="e.g. CBE-REIMB-4421"
                            />
                        </FormField>

                        <DialogFooter>
                            <Button type="button" variant="outline" onClick={() => setPayOpen(false)}>
                                Cancel
                            </Button>
                            <Button type="submit" disabled={payForm.processing}>
                                {payForm.processing ? 'Recording...' : 'Confirm Reimbursement'}
                            </Button>
                        </DialogFooter>
                    </form>
                </DialogContent>
            </Dialog>
        </AppShellWrapper>
    );
}

function AppShellWrapper({ expense, children }: { expense: ExpenseDetail; children: React.ReactNode }) {
    return (
        <AccessShell title={`Expense ${expense.expense_number}`} hideHeader>
            {children}
        </AccessShell>
    );
}
