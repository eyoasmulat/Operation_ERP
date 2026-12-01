import { type FormEvent, useState } from 'react';
import { Link, router, useForm, usePage } from '@inertiajs/react';
import { AlertTriangle, ArrowLeft, CheckCircle2, FileEdit, FilePlus2, Send, ShieldCheck, XCircle } from 'lucide-react';
import AccessShell from '@/components/access/access-shell';
import { SearchableSelect } from '@/components/common/searchable-select';
import LinkedDocuments from '@/components/documents/linked-documents';
import FinanceDateInput from '@/components/finance/finance-date-input';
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
import { Textarea } from '@/components/shadcn/textarea';
import FormField from '@/components/ui/form-field';
import { formatFinanceDate, useCalendarMode } from '@/lib/ethiopian-calendar';

type BudgetImpact = {
    cost_center_id: number;
    cost_center_code: string;
    cost_center_name: string;
    fiscal_label: string;
    currency: string;
    budget_amount: number | null;
    ytd_posted_spend: number;
    open_po_commitments: number;
    this_requisition_total: number;
    projected_total: number;
    remaining_after_pr: number | null;
    utilization_pct: number | null;
    will_exceed: boolean;
};

type RequisitionDetail = {
    id: number;
    requisition_number: string;
    title: string;
    requester_name: string;
    requester_email: string | null;
    department_name: string | null;
    cost_center_label: string | null;
    project_label: string | null;
    preferred_vendor_id: number | null;
    preferred_vendor_name: string | null;
    needed_by_date: string | null;
    priority: string;
    priority_label: string;
    priority_tone: string;
    currency: string;
    estimated_total: number;
    status: string;
    status_label: string;
    status_tone: string;
    justification: string | null;
    submitted_at: string | null;
    approved_by_name: string | null;
    approved_at: string | null;
    rejected_by_name: string | null;
    rejected_at: string | null;
    rejection_reason: string | null;
    items: {
        id: number;
        inventory_item_id: number | null;
        inventory_item_code: string | null;
        inventory_item_name: string | null;
        description: string;
        quantity: number;
        unit_of_measure: string | null;
        estimated_unit_price: number;
        estimated_line_total: number;
        account_label: string | null;
        notes: string | null;
    }[];
    purchase_orders: {
        id: number;
        po_number: string;
        vendor_name: string;
        total: number;
        currency: string;
        status_label: string;
        status_tone: string;
    }[];
};

type PageProps = {
    requisition: RequisitionDetail;
    budget_impact: BudgetImpact | null;
    vendor_options: { id: number; label: string; payment_terms_days: number }[];
    tax_rate_options: { id: number; label: string }[];
    can: {
        update: boolean;
        submit: boolean;
        approve: boolean;
        reject: boolean;
        cancel: boolean;
        convert_to_order: boolean;
    };
};

const toneClass = (tone: string) => {
    switch (tone) {
        case 'success':
            return 'bg-emerald-100 text-emerald-800 border-emerald-200';
        case 'warning':
            return 'bg-amber-100 text-amber-800 border-amber-200';
        case 'danger':
            return 'bg-red-100 text-red-800 border-red-200';
        case 'info':
            return 'bg-blue-100 text-blue-800 border-blue-200';
        default:
            return 'bg-slate-100 text-slate-700 border-slate-200';
    }
};

const fmtMoney = (amount: number, currency: string) =>
    `${amount.toLocaleString(undefined, { minimumFractionDigits: 2, maximumFractionDigits: 2 })} ${currency}`;

export default function ProcurementRequisitionShow() {
    const { requisition, budget_impact, vendor_options, tax_rate_options, can } = usePage<PageProps>().props;
    const [calendarMode] = useCalendarMode();
    const [rejectOpen, setRejectOpen] = useState(false);
    const [convertOpen, setConvertOpen] = useState(false);
    const [cancelOpen, setCancelOpen] = useState(false);
    const [cancelling, setCancelling] = useState(false);

    const rejectForm = useForm({ rejection_reason: '' });
    const convertForm = useForm({
        vendor_id: requisition.preferred_vendor_id ? String(requisition.preferred_vendor_id) : '',
        tax_rate_id: '',
        order_date: new Date().toISOString().slice(0, 10),
        expected_delivery_date: requisition.needed_by_date ?? '',
        delivery_address: '',
        notes: '',
    });

    function handleSubmitForApproval() {
        router.post(`/procurement/requisitions/${requisition.id}/submit`);
    }

    function handleApprove() {
        router.post(`/procurement/requisitions/${requisition.id}/approve`);
    }

    function confirmCancel() {
        setCancelling(true);
        router.post(`/procurement/requisitions/${requisition.id}/cancel`, {}, {
            onFinish: () => {
                setCancelling(false);
                setCancelOpen(false);
            },
        });
    }

    function submitReject(e: FormEvent) {
        e.preventDefault();
        rejectForm.post(`/procurement/requisitions/${requisition.id}/reject`, {
            onSuccess: () => {
                setRejectOpen(false);
                rejectForm.reset();
            },
        });
    }

    function submitConvert(e: FormEvent) {
        e.preventDefault();
        convertForm.post(`/procurement/requisitions/${requisition.id}/convert-to-order`, {
            onSuccess: () => setConvertOpen(false),
        });
    }

    return (
        <AccessShell
            title={`${requisition.requisition_number} — ${requisition.title}`}
            description={`Requested by ${requisition.requester_name}`}
            actions={
                <div className="flex flex-wrap items-center gap-2">
                    <Button variant="outline" asChild>
                        <Link href="/procurement/requisitions">
                            <ArrowLeft /> Back
                        </Link>
                    </Button>
                    {can.update && (
                        <Button variant="outline" asChild>
                            <Link href={`/procurement/requisitions/${requisition.id}/edit`}>
                                <FileEdit /> Edit Draft
                            </Link>
                        </Button>
                    )}
                    {can.submit && (
                        <Button onClick={handleSubmitForApproval}>
                            <Send /> Submit for Approval
                        </Button>
                    )}
                    {can.approve && (
                        <Button className="bg-emerald-600 text-white hover:bg-emerald-700" onClick={handleApprove}>
                            <CheckCircle2 /> Approve
                        </Button>
                    )}
                    {can.reject && (
                        <Button variant="destructive" onClick={() => setRejectOpen(true)}>
                            <XCircle /> Reject
                        </Button>
                    )}
                    {can.convert_to_order && (
                        <Button onClick={() => setConvertOpen(true)}>
                            <FilePlus2 /> Convert to PO
                        </Button>
                    )}
                    {can.cancel && (
                        <Button variant="outline" onClick={() => setCancelOpen(true)}>
                            Cancel PR
                        </Button>
                    )}
                </div>
            }
        >
            <div className="grid gap-5 lg:grid-cols-3">
                <div className="space-y-5 lg:col-span-2">
                    <Card>
                        <CardHeader className="flex flex-row items-center justify-between space-y-0 pb-3">
                            <CardTitle className="text-base">Requisition Overview</CardTitle>
                            <div className="flex items-center gap-2">
                                <span
                                    className={`inline-flex items-center rounded-full border px-2.5 py-0.5 text-xs font-semibold ${toneClass(requisition.priority_tone)}`}
                                >
                                    {requisition.priority_label} Priority
                                </span>
                                <span
                                    className={`inline-flex items-center rounded-full border px-2.5 py-0.5 text-xs font-semibold ${toneClass(requisition.status_tone)}`}
                                >
                                    {requisition.status_label}
                                </span>
                            </div>
                        </CardHeader>
                        <CardContent className="grid gap-4 text-sm sm:grid-cols-2">
                            <div>
                                <p className="text-xs text-muted-foreground">Requested By</p>
                                <p className="font-medium">{requisition.requester_name}</p>
                            </div>
                            <div>
                                <p className="text-xs text-muted-foreground">Department</p>
                                <p className="font-medium">{requisition.department_name ?? '—'}</p>
                            </div>
                            <div>
                                <p className="text-xs text-muted-foreground">Cost Center</p>
                                <p className="font-mono text-xs font-medium">{requisition.cost_center_label ?? '—'}</p>
                            </div>
                            <div>
                                <p className="text-xs text-muted-foreground">Project</p>
                                <p className="font-medium">{requisition.project_label ?? '—'}</p>
                            </div>
                            <div>
                                <p className="text-xs text-muted-foreground">Preferred Vendor</p>
                                <p className="font-medium">{requisition.preferred_vendor_name ?? '—'}</p>
                            </div>
                            <div>
                                <p className="text-xs text-muted-foreground">Needed By</p>
                                <p className="font-mono text-xs font-medium">
                                    {requisition.needed_by_date
                                        ? formatFinanceDate(requisition.needed_by_date, calendarMode)
                                        : '—'}
                                </p>
                            </div>
                            {requisition.justification && (
                                <div className="sm:col-span-2">
                                    <p className="text-xs text-muted-foreground">Business Justification</p>
                                    <p className="mt-1 whitespace-pre-wrap text-foreground">{requisition.justification}</p>
                                </div>
                            )}
                            {requisition.rejection_reason && (
                                <div className="rounded-md border border-red-200 bg-red-50 p-3 sm:col-span-2">
                                    <p className="text-xs font-semibold text-red-800">
                                        Rejection / Cancellation Note
                                        {requisition.rejected_by_name ? ` (by ${requisition.rejected_by_name})` : ''}
                                    </p>
                                    <p className="mt-1 text-sm text-red-700">{requisition.rejection_reason}</p>
                                </div>
                            )}
                            {requisition.approved_by_name && (
                                <div className="rounded-md border border-emerald-200 bg-emerald-50 p-3 sm:col-span-2">
                                    <p className="text-xs font-semibold text-emerald-800">
                                        Approved by {requisition.approved_by_name}
                                    </p>
                                </div>
                            )}
                        </CardContent>
                    </Card>

                    <Card>
                        <CardHeader className="pb-3">
                            <CardTitle className="text-base">Requested Items</CardTitle>
                        </CardHeader>
                        <CardContent className="p-0">
                            <div className="overflow-x-auto">
                                <table className="w-full text-sm">
                                    <thead className="border-y border-border bg-muted/40 text-xs text-muted-foreground uppercase">
                                        <tr>
                                            <th className="px-4 py-2.5 text-left">Description</th>
                                            <th className="px-4 py-2.5 text-right">Qty</th>
                                            <th className="px-4 py-2.5 text-right">Est. Unit Price</th>
                                            <th className="px-4 py-2.5 text-right">Est. Total</th>
                                        </tr>
                                    </thead>
                                    <tbody className="divide-y divide-border">
                                        {requisition.items.map((item) => (
                                            <tr key={item.id}>
                                                <td className="px-4 py-3">
                                                    <div className="flex flex-wrap items-center gap-2">
                                                        {item.inventory_item_code && (
                                                            <span className="rounded bg-primary/10 px-1.5 py-0.5 font-mono text-[11px] font-semibold text-primary">
                                                                {item.inventory_item_code}
                                                            </span>
                                                        )}
                                                        <p className="font-medium text-foreground">{item.description}</p>
                                                    </div>
                                                    {item.account_label && (
                                                        <p className="font-mono text-xs text-muted-foreground">{item.account_label}</p>
                                                    )}
                                                </td>
                                                <td className="px-4 py-3 text-right font-mono text-xs">
                                                    {item.quantity} {item.unit_of_measure ?? ''}
                                                </td>
                                                <td className="px-4 py-3 text-right font-mono text-xs">
                                                    {fmtMoney(item.estimated_unit_price, requisition.currency)}
                                                </td>
                                                <td className="px-4 py-3 text-right font-mono text-xs font-semibold">
                                                    {fmtMoney(item.estimated_line_total, requisition.currency)}
                                                </td>
                                            </tr>
                                        ))}
                                    </tbody>
                                    <tfoot className="border-t-2 border-border bg-muted/20">
                                        <tr>
                                            <td colSpan={3} className="px-4 py-3 text-right text-xs font-bold uppercase">
                                                Estimated Total
                                            </td>
                                            <td className="px-4 py-3 text-right font-mono text-sm font-bold">
                                                {fmtMoney(requisition.estimated_total, requisition.currency)}
                                            </td>
                                        </tr>
                                    </tfoot>
                                </table>
                            </div>
                        </CardContent>
                    </Card>

                    {requisition.purchase_orders.length > 0 && (
                        <Card>
                            <CardHeader className="pb-3">
                                <CardTitle className="text-base">Linked Purchase Orders</CardTitle>
                            </CardHeader>
                            <CardContent className="space-y-2">
                                {requisition.purchase_orders.map((po) => (
                                    <div
                                        key={po.id}
                                        className="flex items-center justify-between rounded-md border border-border p-3 text-sm"
                                    >
                                        <div>
                                            <Link
                                                href={`/procurement/orders/${po.id}`}
                                                className="font-mono font-semibold text-primary hover:underline"
                                            >
                                                {po.po_number}
                                            </Link>
                                            <p className="text-xs text-muted-foreground">{po.vendor_name}</p>
                                        </div>
                                        <div className="flex items-center gap-3">
                                            <span className="font-mono text-xs font-semibold">
                                                {fmtMoney(po.total, po.currency)}
                                            </span>
                                            <span
                                                className={`inline-flex items-center rounded-full border px-2 py-0.5 text-xs font-semibold ${toneClass(po.status_tone)}`}
                                            >
                                                {po.status_label}
                                            </span>
                                        </div>
                                    </div>
                                ))}
                            </CardContent>
                        </Card>
                    )}

                    <LinkedDocuments type="procurement_requisition" id={requisition.id} />
                </div>

                <div className="space-y-5">
                    <Card>
                        <CardHeader className="pb-3">
                            <CardTitle className="flex items-center gap-2 text-base">
                                <ShieldCheck className="size-4 text-primary" />
                                Cost Center Budget Impact
                            </CardTitle>
                        </CardHeader>
                        <CardContent>
                            {budget_impact === null ? (
                                <p className="text-xs text-muted-foreground">
                                    No Cost Center assigned to this requisition. Assign a Cost Center to check real-time budget availability.
                                </p>
                            ) : (
                                <div className="space-y-3 text-sm">
                                    <div>
                                        <p className="font-mono text-xs font-semibold text-foreground">
                                            {budget_impact.cost_center_code} — {budget_impact.cost_center_name}
                                        </p>
                                        <p className="text-xs text-muted-foreground">{budget_impact.fiscal_label}</p>
                                    </div>

                                    {budget_impact.will_exceed && (
                                        <div className="flex items-start gap-2 rounded-md border border-red-200 bg-red-50 p-2.5 text-xs text-red-800">
                                            <AlertTriangle className="mt-0.5 size-4 shrink-0 text-red-600" />
                                            <span>
                                                This requisition will push projected spend above the Cost Center annual budget!
                                            </span>
                                        </div>
                                    )}

                                    <dl className="space-y-2 border-t border-border pt-3 text-xs">
                                        <div className="flex justify-between">
                                            <dt className="text-muted-foreground">Annual Budget</dt>
                                            <dd className="font-mono font-semibold">
                                                {budget_impact.budget_amount !== null
                                                    ? fmtMoney(budget_impact.budget_amount, budget_impact.currency)
                                                    : 'Not set'}
                                            </dd>
                                        </div>
                                        <div className="flex justify-between">
                                            <dt className="text-muted-foreground">YTD Posted Spend</dt>
                                            <dd className="font-mono">{fmtMoney(budget_impact.ytd_posted_spend, budget_impact.currency)}</dd>
                                        </div>
                                        <div className="flex justify-between">
                                            <dt className="text-muted-foreground">Open PO Commitments</dt>
                                            <dd className="font-mono">{fmtMoney(budget_impact.open_po_commitments, budget_impact.currency)}</dd>
                                        </div>
                                        <div className="flex justify-between">
                                            <dt className="text-muted-foreground">This Requisition</dt>
                                            <dd className="font-mono font-semibold text-primary">
                                                + {fmtMoney(budget_impact.this_requisition_total, budget_impact.currency)}
                                            </dd>
                                        </div>
                                        <div className="flex justify-between border-t border-border pt-2">
                                            <dt className="font-semibold">Projected Total</dt>
                                            <dd className="font-mono font-bold">
                                                {fmtMoney(budget_impact.projected_total, budget_impact.currency)}
                                            </dd>
                                        </div>
                                        {budget_impact.remaining_after_pr !== null && (
                                            <div className="flex justify-between">
                                                <dt className="font-semibold">Remaining After PR</dt>
                                                <dd
                                                    className={`font-mono font-bold ${
                                                        budget_impact.will_exceed ? 'text-red-700' : 'text-emerald-700'
                                                    }`}
                                                >
                                                    {fmtMoney(budget_impact.remaining_after_pr, budget_impact.currency)}
                                                </dd>
                                            </div>
                                        )}
                                    </dl>

                                    {budget_impact.utilization_pct !== null && (
                                        <div>
                                            <div className="mb-1 flex justify-between text-[11px] text-muted-foreground">
                                                <span>Projected Utilization</span>
                                                <span className="font-mono font-semibold">{budget_impact.utilization_pct}%</span>
                                            </div>
                                            <div className="h-2 w-full overflow-hidden rounded-full bg-muted">
                                                <div
                                                    className={`h-full transition-all ${
                                                        budget_impact.utilization_pct >= 100
                                                            ? 'bg-red-600'
                                                            : budget_impact.utilization_pct >= 80
                                                              ? 'bg-amber-500'
                                                              : 'bg-emerald-600'
                                                    }`}
                                                    style={{ width: `${Math.min(100, budget_impact.utilization_pct)}%` }}
                                                />
                                            </div>
                                        </div>
                                    )}
                                </div>
                            )}
                        </CardContent>
                    </Card>
                </div>
            </div>

            {/* Reject Modal */}
            <Dialog open={rejectOpen} onOpenChange={setRejectOpen}>
                <DialogContent>
                    <form onSubmit={submitReject}>
                        <DialogHeader>
                            <DialogTitle>Reject Requisition</DialogTitle>
                            <DialogDescription>
                                Provide a clear reason for rejecting {requisition.requisition_number}.
                            </DialogDescription>
                        </DialogHeader>
                        <div className="py-4">
                            <FormField label="Rejection Reason" required error={rejectForm.errors.rejection_reason}>
                                <Textarea
                                    rows={3}
                                    value={rejectForm.data.rejection_reason}
                                    onChange={(e) => rejectForm.setData('rejection_reason', e.target.value)}
                                    placeholder="Explain why this request cannot be approved..."
                                />
                            </FormField>
                        </div>
                        <DialogFooter>
                            <Button type="button" variant="outline" onClick={() => setRejectOpen(false)}>
                                Cancel
                            </Button>
                            <Button type="submit" variant="destructive" disabled={rejectForm.processing}>
                                Confirm Rejection
                            </Button>
                        </DialogFooter>
                    </form>
                </DialogContent>
            </Dialog>

            {/* Convert to PO Modal */}
            <Dialog open={convertOpen} onOpenChange={setConvertOpen}>
                <DialogContent className="sm:max-w-lg">
                    <form onSubmit={submitConvert}>
                        <DialogHeader>
                            <DialogTitle>Convert Requisition to Purchase Order</DialogTitle>
                            <DialogDescription>
                                Select the supplier to issue a draft Purchase Order for {requisition.requisition_number}.
                            </DialogDescription>
                        </DialogHeader>
                        <div className="space-y-4 py-4">
                            <FormField label="Vendor / Supplier" required error={convertForm.errors.vendor_id}>
                                <SearchableSelect
                                    options={vendor_options.map((v) => ({ value: String(v.id), label: v.label }))}
                                    value={convertForm.data.vendor_id}
                                    onChange={(val) => convertForm.setData('vendor_id', val)}
                                    placeholder="Select vendor"
                                />
                            </FormField>

                            <FormField label="Default Tax Rate (applied to lines)" error={convertForm.errors.tax_rate_id}>
                                <SearchableSelect
                                    options={tax_rate_options.map((t) => ({ value: String(t.id), label: t.label }))}
                                    value={convertForm.data.tax_rate_id}
                                    onChange={(val) => convertForm.setData('tax_rate_id', val)}
                                    placeholder="None / Exempt"
                                    clearable
                                />
                            </FormField>

                            <div className="grid gap-3 sm:grid-cols-2">
                                <FormField label="Order Date" error={convertForm.errors.order_date}>
                                    <FinanceDateInput
                                        value={convertForm.data.order_date}
                                        onChange={(val) => convertForm.setData('order_date', val)}
                                    />
                                </FormField>
                                <FormField label="Expected Delivery" error={convertForm.errors.expected_delivery_date}>
                                    <FinanceDateInput
                                        value={convertForm.data.expected_delivery_date}
                                        onChange={(val) => convertForm.setData('expected_delivery_date', val)}
                                    />
                                </FormField>
                            </div>

                            <FormField label="Delivery Address" error={convertForm.errors.delivery_address}>
                                <Input
                                    value={convertForm.data.delivery_address}
                                    onChange={(e) => convertForm.setData('delivery_address', e.target.value)}
                                    placeholder="Optional delivery location"
                                />
                            </FormField>
                        </div>
                        <DialogFooter>
                            <Button type="button" variant="outline" onClick={() => setConvertOpen(false)}>
                                Cancel
                            </Button>
                            <Button type="submit" disabled={convertForm.processing}>
                                Create Draft PO
                            </Button>
                        </DialogFooter>
                    </form>
                </DialogContent>
            </Dialog>

            {/* Cancel PR Confirmation Modal */}
            <Dialog open={cancelOpen} onOpenChange={setCancelOpen}>
                <DialogContent>
                    <DialogHeader>
                        <DialogTitle>Cancel Purchase Requisition</DialogTitle>
                        <DialogDescription>
                            Are you sure you want to cancel requisition <strong>{requisition.requisition_number}</strong> ({requisition.title})?
                        </DialogDescription>
                    </DialogHeader>
                    <DialogFooter>
                        <Button type="button" variant="outline" onClick={() => setCancelOpen(false)} disabled={cancelling}>
                            Keep Requisition
                        </Button>
                        <Button type="button" variant="destructive" onClick={confirmCancel} disabled={cancelling}>
                            {cancelling ? 'Cancelling…' : 'Confirm Cancellation'}
                        </Button>
                    </DialogFooter>
                </DialogContent>
            </Dialog>
        </AccessShell>
    );
}
