import { type FormEvent, useState } from 'react';
import { Link, router, useForm, usePage } from '@inertiajs/react';
import {
    ArrowLeft,
    CheckCircle2,
    FileEdit,
    PackageCheck,
    Printer,
    Receipt,
    Send,
    XCircle,
} from 'lucide-react';
import AccessShell from '@/components/access/access-shell';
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

type OrderItem = {
    id: number;
    inventory_item_id: number | null;
    inventory_item_code: string | null;
    inventory_item_name: string | null;
    tracking_mode: string;
    description: string;
    quantity_ordered: number;
    quantity_received: number;
    remaining_quantity: number;
    unit_of_measure: string | null;
    unit_price: number;
    tax_rate_label: string | null;
    tax_rate_snapshot: number;
    account_label: string | null;
    line_subtotal: number;
    line_tax: number;
    line_total: number;
};

type ReceiptRecord = {
    id: number;
    receipt_number: string;
    received_date: string;
    received_date_ec: string;
    receiver_name: string;
    delivery_note_reference: string | null;
    notes: string | null;
    items: {
        id: number;
        description: string;
        unit_of_measure: string | null;
        quantity_received: number;
        condition_notes: string | null;
        serial_units: Array<{ asset_tag: string; serial_number: string | null; condition: string }>;
    }[];
};

type OrderDetail = {
    id: number;
    po_number: string;
    requisition: { id: number; requisition_number: string; title: string } | null;
    vendor: {
        id: number;
        vendor_number: string;
        name: string;
        tax_id: string | null;
        email: string | null;
        phone: string | null;
        address: string | null;
    } | null;
    cost_center_label: string | null;
    project_label: string | null;
    order_date: string;
    order_date_ec: string;
    expected_delivery_date: string | null;
    expected_delivery_date_ec: string | null;
    currency: string;
    subtotal: number;
    tax_total: number;
    total: number;
    status: string;
    status_label: string;
    status_tone: string;
    delivery_address: string | null;
    terms: string | null;
    notes: string | null;
    issued_at: string | null;
    issued_by_name: string | null;
    created_by_name: string | null;
    cancelled_at: string | null;
    cancel_reason: string | null;
    total_ordered_qty: number;
    total_received_qty: number;
    received_value_subtotal: number;
    finance_bill: { id: number; bill_number: string; status_label: string; total: number } | null;
    items: OrderItem[];
    receipts: ReceiptRecord[];
};

type PageProps = {
    order: OrderDetail;
    can: {
        update: boolean;
        issue: boolean;
        receive: boolean;
        cancel: boolean;
        convert_to_bill: boolean;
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

export default function ProcurementOrderShow() {
    const { order, can } = usePage<PageProps>().props;
    const [calendarMode] = useCalendarMode();
    const [receiveOpen, setReceiveOpen] = useState(false);
    const [cancelOpen, setCancelOpen] = useState(false);
    const [billOpen, setBillOpen] = useState(false);
    const [billing, setBilling] = useState(false);

    const receiveForm = useForm<{
        received_date: string;
        delivery_note_reference: string;
        notes: string;
        items: {
            purchase_order_item_id: number;
            description: string;
            remaining: number;
            unit: string;
            quantity_received: string;
            quantity_delivered: string;
            quantity_rejected: string;
            tracking_mode: string;
            inventory_item_code: string;
            serial_units: Array<{ serial_number: string; condition: string; notes: string }>;
            condition_notes: string;
        }[];
    }>({
        received_date: new Date().toISOString().slice(0, 10),
        delivery_note_reference: '',
        notes: '',
        items: order.items
            .filter((i) => i.remaining_quantity > 0)
            .map((i) => ({
                purchase_order_item_id: i.id,
                description: i.description,
                remaining: i.remaining_quantity,
                unit: i.unit_of_measure ?? '',
                quantity_received: String(i.remaining_quantity),
                quantity_delivered: String(i.remaining_quantity),
                quantity_rejected: '0',
                tracking_mode: i.tracking_mode,
                inventory_item_code: i.inventory_item_code ?? '',
                serial_units: i.tracking_mode === 'serial_number'
                    ? Array.from({ length: Math.floor(i.remaining_quantity) }, () => ({ serial_number: '', condition: '', notes: '' }))
                    : [],
                condition_notes: '',
            })),
    });

    const cancelForm = useForm({ cancel_reason: '' });

    function openReceiveModal() {
        receiveForm.setData({
            received_date: new Date().toISOString().slice(0, 10),
            delivery_note_reference: '',
            notes: '',
            items: order.items
                .filter((i) => i.remaining_quantity > 0)
                .map((i) => ({
                    purchase_order_item_id: i.id,
                    description: i.description,
                    remaining: i.remaining_quantity,
                    unit: i.unit_of_measure ?? '',
                    quantity_received: String(i.remaining_quantity),
                    quantity_delivered: String(i.remaining_quantity),
                    quantity_rejected: '0',
                    tracking_mode: i.tracking_mode,
                    inventory_item_code: i.inventory_item_code ?? '',
                    serial_units: i.tracking_mode === 'serial_number'
                        ? Array.from({ length: Math.floor(i.remaining_quantity) }, () => ({ serial_number: '', condition: '', notes: '' }))
                        : [],
                    condition_notes: '',
                })),
        });
        setReceiveOpen(true);
    }

    function handleIssue() {
        router.post(`/procurement/orders/${order.id}/issue`);
    }

    function confirmConvertToBill() {
        setBilling(true);
        router.post(`/procurement/orders/${order.id}/convert-to-bill`, {}, {
            onFinish: () => {
                setBilling(false);
                setBillOpen(false);
            },
        });
    }

    function submitReceipt(e: FormEvent) {
        e.preventDefault();
        receiveForm.post(`/procurement/orders/${order.id}/receive`, {
            onSuccess: () => setReceiveOpen(false),
        });
    }

    function submitCancel(e: FormEvent) {
        e.preventDefault();
        cancelForm.post(`/procurement/orders/${order.id}/cancel`, {
            onSuccess: () => {
                setCancelOpen(false);
                cancelForm.reset();
            },
        });
    }

    const receivePct =
        order.total_ordered_qty > 0
            ? Math.min(100, Math.round((order.total_received_qty / order.total_ordered_qty) * 100))
            : 0;

    return (
        <>
            <div className="print:hidden">
                <AccessShell
                    title={`${order.po_number} — ${order.vendor?.name ?? 'Purchase Order'}`}
                    description={
                        order.requisition
                            ? `Originated from ${order.requisition.requisition_number} (${order.requisition.title})`
                            : 'Direct Purchase Order'
                    }
                    actions={
                        <div className="flex flex-wrap items-center gap-2">
                            <Button variant="outline" asChild>
                                <Link href="/procurement/orders">
                                    <ArrowLeft /> Back
                                </Link>
                            </Button>
                            <Button variant="outline" onClick={() => window.print()}>
                                <Printer /> Print PO
                            </Button>
                            {can.update && (
                                <Button variant="outline" asChild>
                                    <Link href={`/procurement/orders/${order.id}/edit`}>
                                        <FileEdit /> Edit Draft
                                    </Link>
                                </Button>
                            )}
                            {can.issue && (
                                <Button onClick={handleIssue}>
                                    <Send /> Issue PO to Vendor
                                </Button>
                            )}
                            {can.receive && (
                                <Button className="bg-emerald-600 text-white hover:bg-emerald-700" onClick={openReceiveModal}>
                                    <PackageCheck /> Record Receipt (GRN)
                                </Button>
                            )}
                            {can.convert_to_bill && (
                                <Button onClick={() => setBillOpen(true)}>
                                    <Receipt /> Create Draft Vendor Bill
                                </Button>
                            )}
                            {can.cancel && (
                                <Button variant="destructive" onClick={() => setCancelOpen(true)}>
                                    <XCircle /> Cancel PO
                                </Button>
                            )}
                        </div>
                    }
                >
                    <div className="grid gap-5 lg:grid-cols-3">
                        <div className="space-y-5 lg:col-span-2">
                            <Card>
                                <CardHeader className="flex flex-row items-center justify-between space-y-0 pb-3">
                                    <CardTitle className="text-base">Purchase Order Details</CardTitle>
                                    <span
                                        className={`inline-flex items-center rounded-full border px-2.5 py-0.5 text-xs font-semibold ${toneClass(order.status_tone)}`}
                                    >
                                        {order.status_label}
                                    </span>
                                </CardHeader>
                                <CardContent className="grid gap-4 text-sm sm:grid-cols-2">
                                    <div>
                                        <p className="text-xs text-muted-foreground">Vendor</p>
                                        <p className="font-semibold">{order.vendor?.name ?? '—'}</p>
                                        {order.vendor?.tax_id && (
                                            <p className="font-mono text-xs text-muted-foreground">TIN: {order.vendor.tax_id}</p>
                                        )}
                                    </div>
                                    <div>
                                        <p className="text-xs text-muted-foreground">Order Date</p>
                                        <p className="font-mono text-xs font-medium">
                                            {formatFinanceDate(order.order_date, calendarMode)}
                                        </p>
                                    </div>
                                    <div>
                                        <p className="text-xs text-muted-foreground">Expected Delivery</p>
                                        <p className="font-mono text-xs font-medium">
                                            {order.expected_delivery_date
                                                ? formatFinanceDate(order.expected_delivery_date, calendarMode)
                                                : '—'}
                                        </p>
                                    </div>
                                    <div>
                                        <p className="text-xs text-muted-foreground">Cost Center / Project</p>
                                        <p className="font-mono text-xs font-medium">{order.cost_center_label ?? '—'}</p>
                                        {order.project_label && (
                                            <p className="text-xs text-muted-foreground">{order.project_label}</p>
                                        )}
                                    </div>
                                    {order.requisition && (
                                        <div>
                                            <p className="text-xs text-muted-foreground">Source Requisition</p>
                                            <Link
                                                href={`/procurement/requisitions/${order.requisition.id}`}
                                                className="font-mono text-xs font-semibold text-primary hover:underline"
                                            >
                                                {order.requisition.requisition_number}
                                            </Link>
                                        </div>
                                    )}
                                    {order.terms && (
                                        <div>
                                            <p className="text-xs text-muted-foreground">Terms</p>
                                            <p className="font-medium">{order.terms}</p>
                                        </div>
                                    )}
                                    {order.delivery_address && (
                                        <div className="sm:col-span-2">
                                            <p className="text-xs text-muted-foreground">Delivery Address</p>
                                            <p>{order.delivery_address}</p>
                                        </div>
                                    )}
                                    {order.notes && (
                                        <div className="sm:col-span-2">
                                            <p className="text-xs text-muted-foreground">Notes</p>
                                            <p className="whitespace-pre-wrap">{order.notes}</p>
                                        </div>
                                    )}
                                    {order.cancel_reason && (
                                        <div className="rounded-md border border-red-200 bg-red-50 p-3 sm:col-span-2">
                                            <p className="text-xs font-semibold text-red-800">Cancellation Reason</p>
                                            <p className="mt-1 text-sm text-red-700">{order.cancel_reason}</p>
                                        </div>
                                    )}
                                </CardContent>
                            </Card>

                            <Card>
                                <CardHeader className="pb-3">
                                    <CardTitle className="text-base">Line Items &amp; Delivery Progress</CardTitle>
                                </CardHeader>
                                <CardContent className="p-0">
                                    <div className="overflow-x-auto">
                                        <table className="w-full text-sm">
                                            <thead className="border-y border-border bg-muted/40 text-xs text-muted-foreground uppercase">
                                                <tr>
                                                    <th className="px-4 py-2.5 text-left">Item</th>
                                                    <th className="px-4 py-2.5 text-right">Ordered</th>
                                                    <th className="px-4 py-2.5 text-right">Received</th>
                                                    <th className="px-4 py-2.5 text-right">Unit Price</th>
                                                    <th className="px-4 py-2.5 text-right">Tax</th>
                                                    <th className="px-4 py-2.5 text-right">Line Total</th>
                                                </tr>
                                            </thead>
                                            <tbody className="divide-y divide-border">
                                                {order.items.map((item) => (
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
                                                            {item.quantity_ordered} {item.unit_of_measure ?? ''}
                                                        </td>
                                                        <td className="px-4 py-3 text-right font-mono text-xs">
                                                            <span
                                                                className={
                                                                    item.quantity_received >= item.quantity_ordered
                                                                        ? 'font-semibold text-emerald-700'
                                                                        : item.quantity_received > 0
                                                                          ? 'font-semibold text-amber-700'
                                                                          : 'text-muted-foreground'
                                                                }
                                                            >
                                                                {item.quantity_received}
                                                            </span>
                                                        </td>
                                                        <td className="px-4 py-3 text-right font-mono text-xs">
                                                            {fmtMoney(item.unit_price, order.currency)}
                                                        </td>
                                                        <td className="px-4 py-3 text-right font-mono text-xs text-muted-foreground">
                                                            {item.line_tax > 0 ? fmtMoney(item.line_tax, order.currency) : '—'}
                                                        </td>
                                                        <td className="px-4 py-3 text-right font-mono text-xs font-semibold">
                                                            {fmtMoney(item.line_total, order.currency)}
                                                        </td>
                                                    </tr>
                                                ))}
                                            </tbody>
                                            <tfoot className="border-t-2 border-border bg-muted/20 text-xs">
                                                <tr>
                                                    <td colSpan={5} className="px-4 py-2 text-right text-muted-foreground">
                                                        Subtotal
                                                    </td>
                                                    <td className="px-4 py-2 text-right font-mono font-medium">
                                                        {fmtMoney(order.subtotal, order.currency)}
                                                    </td>
                                                </tr>
                                                <tr>
                                                    <td colSpan={5} className="px-4 py-2 text-right text-muted-foreground">
                                                        Tax Total
                                                    </td>
                                                    <td className="px-4 py-2 text-right font-mono font-medium">
                                                        {fmtMoney(order.tax_total, order.currency)}
                                                    </td>
                                                </tr>
                                                <tr>
                                                    <td colSpan={5} className="px-4 py-2.5 text-right font-bold uppercase">
                                                        Order Total
                                                    </td>
                                                    <td className="px-4 py-2.5 text-right font-mono text-sm font-bold">
                                                        {fmtMoney(order.total, order.currency)}
                                                    </td>
                                                </tr>
                                            </tfoot>
                                        </table>
                                    </div>
                                </CardContent>
                            </Card>

                            <Card>
                                <CardHeader className="pb-3">
                                    <CardTitle className="text-base">Goods / Service Receipts (GRN History)</CardTitle>
                                </CardHeader>
                                <CardContent>
                                    {order.receipts.length === 0 ? (
                                        <p className="text-xs text-muted-foreground">
                                            No goods or service receipts have been recorded yet.
                                        </p>
                                    ) : (
                                        <div className="space-y-3">
                                            {order.receipts.map((grn) => (
                                                <div key={grn.id} className="rounded-lg border border-border p-3 text-sm">
                                                    <div className="flex flex-wrap items-center justify-between gap-2">
                                                        <div>
                                                            <span className="font-mono text-xs font-bold text-primary">
                                                                {grn.receipt_number}
                                                            </span>
                                                            <span className="ml-2 text-xs text-muted-foreground">
                                                                Received {formatFinanceDate(grn.received_date, calendarMode)} by{' '}
                                                                {grn.receiver_name}
                                                            </span>
                                                        </div>
                                                        {grn.delivery_note_reference && (
                                                            <span className="font-mono text-xs text-muted-foreground">
                                                                DN Ref: {grn.delivery_note_reference}
                                                            </span>
                                                        )}
                                                    </div>
                                                    <ul className="mt-2 space-y-1 border-t border-border pt-2 text-xs">
                                                        {grn.items.map((ri) => (
                                                            <li key={ri.id} className="flex flex-wrap justify-between gap-2">
                                                                <span>
                                                                    {ri.description}
                                                                    {ri.condition_notes ? (
                                                                        <span className="ml-1 text-muted-foreground">
                                                                            ({ri.condition_notes})
                                                                        </span>
                                                                    ) : null}
                                                                </span>
                                                                <span className="font-mono font-semibold text-emerald-700">
                                                                    +{ri.quantity_received} {ri.unit_of_measure ?? ''}
                                                                </span>
                                                                {ri.serial_units.length > 0 && <div className="w-full overflow-x-auto">
                                                                    <table className="w-full text-[11px]"><thead><tr className="text-left text-muted-foreground"><th className="p-1.5">Asset Tag</th><th className="p-1.5">Serial Number</th><th className="p-1.5">Condition</th></tr></thead><tbody>
                                                                        {ri.serial_units.map((unit) => <tr key={unit.asset_tag}><td className="p-1.5 font-mono">{unit.asset_tag}</td><td className="p-1.5 font-mono">{unit.serial_number ?? '—'}</td><td className="p-1.5">{unit.condition}</td></tr>)}
                                                                    </tbody></table>
                                                                </div>}
                                                            </li>
                                                        ))}
                                                    </ul>
                                                </div>
                                            ))}
                                        </div>
                                    )}
                                </CardContent>
                            </Card>

                            <LinkedDocuments type="procurement_order" id={order.id} />
                        </div>

                        <div className="space-y-5">
                            <Card>
                                <CardHeader className="pb-3">
                                    <CardTitle className="text-base">3-Way Match Status</CardTitle>
                                </CardHeader>
                                <CardContent className="space-y-4 text-xs">
                                    <div>
                                        <div className="mb-1 flex justify-between text-muted-foreground">
                                            <span>Receipt Progress</span>
                                            <span className="font-mono font-semibold text-foreground">{receivePct}%</span>
                                        </div>
                                        <div className="h-2 w-full overflow-hidden rounded-full bg-muted">
                                            <div
                                                className="h-full bg-emerald-600 transition-all"
                                                style={{ width: `${receivePct}%` }}
                                            />
                                        </div>
                                        <p className="mt-1 font-mono text-[11px] text-muted-foreground">
                                            {order.total_received_qty} of {order.total_ordered_qty} units received
                                        </p>
                                    </div>

                                    <div className="space-y-2 border-t border-border pt-3">
                                        <div className="flex items-center justify-between">
                                            <span className="text-muted-foreground">1. Purchase Order</span>
                                            <span className="font-mono font-semibold">{order.po_number}</span>
                                        </div>
                                        <div className="flex items-center justify-between">
                                            <span className="text-muted-foreground">2. Goods Receipts</span>
                                            <span className="font-mono font-semibold">{order.receipts.length} GRN(s)</span>
                                        </div>
                                        <div className="flex items-center justify-between">
                                            <span className="text-muted-foreground">3. Finance Vendor Bill</span>
                                            {order.finance_bill ? (
                                                <Link
                                                    href={`/finance/bills/${order.finance_bill.id}`}
                                                    className="inline-flex items-center gap-1 font-mono font-semibold text-primary hover:underline"
                                                >
                                                    <CheckCircle2 className="size-3.5 text-emerald-600" />
                                                    {order.finance_bill.bill_number}
                                                </Link>
                                            ) : (
                                                <span className="text-muted-foreground">Not billed yet</span>
                                            )}
                                        </div>
                                    </div>

                                    {order.finance_bill && (
                                        <div className="rounded-md border border-emerald-200 bg-emerald-50 p-3 text-emerald-900">
                                            <p className="font-semibold">Linked Finance Vendor Bill</p>
                                            <p className="mt-1">
                                                {order.finance_bill.bill_number} ({order.finance_bill.status_label}) —{' '}
                                                <span className="font-mono font-semibold">
                                                    {fmtMoney(order.finance_bill.total, order.currency)}
                                                </span>
                                            </p>
                                            <Button asChild size="sm" variant="outline" className="mt-2 w-full">
                                                <Link href={`/finance/bills/${order.finance_bill.id}`}>Open Vendor Bill</Link>
                                            </Button>
                                        </div>
                                    )}
                                </CardContent>
                            </Card>
                        </div>
                    </div>
                </AccessShell>
            </div>

            {/* Dedicated Printable Purchase Order Sheet */}
            <div className="hidden bg-white p-8 text-black print:block">
                <div className="flex items-start justify-between border-b-2 border-black pb-4">
                    <div>
                        <h1 className="text-2xl font-bold tracking-tight">PURCHASE ORDER</h1>
                        <p className="mt-1 font-mono text-sm font-semibold">{order.po_number}</p>
                        <p className="mt-0.5 text-xs uppercase">Status: {order.status_label}</p>
                    </div>
                    <div className="text-right text-xs">
                        <p>
                            <strong>Order Date (GC):</strong> {order.order_date}
                        </p>
                        <p>
                            <strong>Order Date (EC):</strong> {order.order_date_ec}
                        </p>
                        {order.expected_delivery_date && (
                            <p className="mt-1">
                                <strong>Expected Delivery:</strong> {order.expected_delivery_date} ({order.expected_delivery_date_ec})
                            </p>
                        )}
                    </div>
                </div>

                <div className="mt-6 grid grid-cols-2 gap-6 text-xs">
                    <div className="rounded border border-neutral-300 p-3">
                        <p className="font-bold uppercase">Vendor / Supplier</p>
                        <p className="mt-1 text-sm font-semibold">{order.vendor?.name ?? '—'}</p>
                        {order.vendor?.tax_id && <p>TIN: {order.vendor.tax_id}</p>}
                        {order.vendor?.address && <p>{order.vendor.address}</p>}
                        {order.vendor?.phone && <p>Tel: {order.vendor.phone}</p>}
                        {order.vendor?.email && <p>Email: {order.vendor.email}</p>}
                    </div>
                    <div className="rounded border border-neutral-300 p-3">
                        <p className="font-bold uppercase">Delivery &amp; Reference</p>
                        {order.delivery_address && <p className="mt-1">Ship To: {order.delivery_address}</p>}
                        {order.terms && <p>Terms: {order.terms}</p>}
                        {order.cost_center_label && <p>Cost Center: {order.cost_center_label}</p>}
                        {order.requisition && <p>Requisition Ref: {order.requisition.requisition_number}</p>}
                    </div>
                </div>

                <table className="mt-6 w-full border-collapse text-xs">
                    <thead>
                        <tr className="border-y border-black bg-neutral-100">
                            <th className="p-2 text-left">#</th>
                            <th className="p-2 text-left">Description</th>
                            <th className="p-2 text-right">Qty</th>
                            <th className="p-2 text-right">Unit Price</th>
                            <th className="p-2 text-right">Tax</th>
                            <th className="p-2 text-right">Total</th>
                        </tr>
                    </thead>
                    <tbody>
                        {order.items.map((item, idx) => (
                            <tr key={item.id} className="border-b border-neutral-200">
                                <td className="p-2">{idx + 1}</td>
                                <td className="p-2">{item.description}</td>
                                <td className="p-2 text-right font-mono">
                                    {item.quantity_ordered} {item.unit_of_measure ?? ''}
                                </td>
                                <td className="p-2 text-right font-mono">{fmtMoney(item.unit_price, order.currency)}</td>
                                <td className="p-2 text-right font-mono">{fmtMoney(item.line_tax, order.currency)}</td>
                                <td className="p-2 text-right font-mono font-semibold">{fmtMoney(item.line_total, order.currency)}</td>
                            </tr>
                        ))}
                    </tbody>
                </table>

                <div className="mt-4 flex justify-end">
                    <div className="w-64 space-y-1 text-xs">
                        <div className="flex justify-between">
                            <span>Subtotal:</span>
                            <span className="font-mono">{fmtMoney(order.subtotal, order.currency)}</span>
                        </div>
                        <div className="flex justify-between">
                            <span>Tax:</span>
                            <span className="font-mono">{fmtMoney(order.tax_total, order.currency)}</span>
                        </div>
                        <div className="flex justify-between border-t border-black pt-1 text-sm font-bold">
                            <span>Grand Total:</span>
                            <span className="font-mono">{fmtMoney(order.total, order.currency)}</span>
                        </div>
                    </div>
                </div>

                <div className="mt-12 grid grid-cols-3 gap-8 text-xs">
                    <div className="border-t border-black pt-2">
                        <p className="font-semibold">Prepared By</p>
                        <p className="mt-0.5 text-neutral-600">{order.created_by_name ?? '—'}</p>
                    </div>
                    <div className="border-t border-black pt-2">
                        <p className="font-semibold">Issued / Authorized By</p>
                        <p className="mt-0.5 text-neutral-600">{order.issued_by_name ?? '________________'}</p>
                    </div>
                    <div className="border-t border-black pt-2">
                        <p className="font-semibold">Vendor Acceptance</p>
                        <p className="mt-0.5 text-neutral-600">Signature &amp; Stamp</p>
                    </div>
                </div>
            </div>

            {/* Record Receipt (GRN) Modal */}
            <Dialog open={receiveOpen} onOpenChange={setReceiveOpen}>
                <DialogContent className="sm:max-w-2xl">
                    <form onSubmit={submitReceipt}>
                        <DialogHeader>
                            <DialogTitle>Record Goods / Service Receipt (GRN)</DialogTitle>
                            <DialogDescription>
                                Enter the quantities delivered against {order.po_number}. Partial deliveries are supported.
                            </DialogDescription>
                        </DialogHeader>
                        <div className="space-y-4 py-4">
                            <div className="grid gap-3 sm:grid-cols-2">
                                <FormField label="Received Date" required error={receiveForm.errors.received_date}>
                                    <FinanceDateInput
                                        value={receiveForm.data.received_date}
                                        onChange={(val) => receiveForm.setData('received_date', val)}
                                    />
                                </FormField>
                                <FormField label="Delivery Note / Packing Slip #" error={receiveForm.errors.delivery_note_reference}>
                                    <Input
                                        value={receiveForm.data.delivery_note_reference}
                                        onChange={(e) => receiveForm.setData('delivery_note_reference', e.target.value)}
                                        placeholder="e.g. DN-2026-441"
                                    />
                                </FormField>
                            </div>

                            {receiveForm.errors.items && (
                                <p className="text-xs text-destructive">{receiveForm.errors.items}</p>
                            )}

                            <div className="max-h-72 space-y-2 overflow-y-auto rounded-md border border-border p-3">
                                {receiveForm.data.items.map((row, idx) => {
                                    const errRec = receiveForm.errors as Record<string, string | undefined>;
                                    return (
                                        <div
                                            key={row.purchase_order_item_id}
                                            className="grid items-center gap-2 border-b border-border pb-2 last:border-b-0 last:pb-0 sm:grid-cols-12"
                                        >
                                            <div className="sm:col-span-5">
                                                <p className="text-sm font-medium">{row.description}</p>
                                                <p className="font-mono text-[11px] text-muted-foreground">
                                                    {row.inventory_item_code ? `${row.inventory_item_code} · ` : ''}Open: {row.remaining} {row.unit}
                                                </p>
                                            </div>
                                            <div className="sm:col-span-2">
                                                <Input type="number" min="0" step={row.tracking_mode === 'serial_number' ? '1' : '0.01'} value={row.quantity_delivered} onChange={(e) => receiveForm.setData('items', receiveForm.data.items.map((item, i) => i === idx ? { ...item, quantity_delivered: e.target.value } : item))} placeholder="Delivered" aria-label="Delivered quantity" />
                                            </div>
                                            <div className="sm:col-span-2">
                                                <Input
                                                    type="number"
                                                    step={row.tracking_mode === 'serial_number' ? '1' : '0.01'}
                                                    min="0"
                                                    max={row.remaining}
                                                    value={row.quantity_received}
                                                    placeholder="Accepted"
                                                    aria-label="Accepted quantity"
                                                    onChange={(e) => {
                                                        const count = Math.max(0, Math.floor(Number(e.target.value) || 0));
                                                        receiveForm.setData('items', receiveForm.data.items.map((item, i) => i === idx ? {
                                                            ...item,
                                                            quantity_received: e.target.value,
                                                            serial_units: item.tracking_mode === 'serial_number'
                                                                ? Array.from({ length: count }, (_, unitIndex) => item.serial_units[unitIndex] ?? { serial_number: '', condition: '', notes: '' })
                                                                : [],
                                                        } : item));
                                                    }}
                                                />
                                                {errRec[`items.${idx}.quantity_received`] && (
                                                    <p className="mt-1 text-[11px] text-destructive">
                                                        {errRec[`items.${idx}.quantity_received`]}
                                                    </p>
                                                )}
                                            </div>
                                            <div className="sm:col-span-2">
                                                <Input type="number" min="0" step={row.tracking_mode === 'serial_number' ? '1' : '0.01'} value={row.quantity_rejected} onChange={(e) => receiveForm.setData('items', receiveForm.data.items.map((item, i) => i === idx ? { ...item, quantity_rejected: e.target.value } : item))} placeholder="Rejected" aria-label="Rejected quantity" />
                                            </div>
                                            <div className="sm:col-span-4">
                                                <Input
                                                    value={row.condition_notes}
                                                    onChange={(e) =>
                                                        receiveForm.setData(
                                                            'items',
                                                            receiveForm.data.items.map((item, i) =>
                                                                i === idx ? { ...item, condition_notes: e.target.value } : item,
                                                            ),
                                                        )
                                                    }
                                                    placeholder="Condition notes (optional)"
                                                />
                                            </div>
                                            {row.tracking_mode === 'serial_number' && Number(row.quantity_received) > 0 && (
                                                <div className="col-span-full overflow-x-auto rounded-md border border-border p-3">
                                                    <p className="mb-2 text-xs font-semibold">Individual item identification · {row.inventory_item_code} · {row.quantity_received} accepted</p>
                                                    <table className="w-full min-w-[760px] text-xs">
                                                        <thead><tr className="text-left text-muted-foreground"><th className="p-2">No.</th><th className="p-2">Asset Tag</th><th className="p-2">Manufacturer Serial Number (optional)</th><th className="p-2">Condition</th><th className="p-2">Notes</th></tr></thead>
                                                        <tbody>{row.serial_units.map((unit, unitIndex) => <tr key={unitIndex}>
                                                            <td className="p-1">{unitIndex + 1}</td>
                                                            <td className="p-1"><Input readOnly disabled aria-label="System generated Asset Tag" value="Generated when posted" /></td>
                                                            <td className="p-1">
                                                                <Input aria-label="Manufacturer Serial Number (optional)" value={unit.serial_number} onChange={(e) => receiveForm.setData('items', receiveForm.data.items.map((item, i) => i === idx ? { ...item, serial_units: item.serial_units.map((current, j) => j === unitIndex ? { ...current, serial_number: e.target.value } : current) } : item))} placeholder="Enter if available" />
                                                                {errRec[`items.${idx}.serial_units.${unitIndex}.serial_number`] && <p className="mt-1 text-[11px] text-destructive">{errRec[`items.${idx}.serial_units.${unitIndex}.serial_number`]}</p>}
                                                            </td>
                                                            <td className="p-1"><select required aria-label="Condition" className="h-9 w-full rounded-md border border-input bg-background px-2" value={unit.condition} onChange={(e) => receiveForm.setData('items', receiveForm.data.items.map((item, i) => i === idx ? { ...item, serial_units: item.serial_units.map((current, j) => j === unitIndex ? { ...current, condition: e.target.value } : current) } : item))}><option value="">Select condition</option><option value="new">New</option><option value="good">Good</option><option value="fair">Fair</option><option value="poor">Poor</option><option value="damaged">Damaged</option></select>
                                                                {errRec[`items.${idx}.serial_units.${unitIndex}.condition`] && <p className="mt-1 text-[11px] text-destructive">{errRec[`items.${idx}.serial_units.${unitIndex}.condition`]}</p>}
                                                            </td>
                                                            <td className="p-1"><Input value={unit.notes} onChange={(e) => receiveForm.setData('items', receiveForm.data.items.map((item, i) => i === idx ? { ...item, serial_units: item.serial_units.map((current, j) => j === unitIndex ? { ...current, notes: e.target.value } : current) } : item))} placeholder="Optional" /></td>
                                                        </tr>)}</tbody>
                                                    </table>
                                                </div>
                                            )}
                                        </div>
                                    );
                                })}
                            </div>

                            <FormField label="Receipt Notes" error={receiveForm.errors.notes}>
                                <Textarea
                                    rows={2}
                                    value={receiveForm.data.notes}
                                    onChange={(e) => receiveForm.setData('notes', e.target.value)}
                                    placeholder="Optional receiving remarks..."
                                />
                            </FormField>
                        </div>
                        <DialogFooter>
                            <Button type="button" variant="outline" onClick={() => setReceiveOpen(false)}>
                                Cancel
                            </Button>
                            <Button type="submit" disabled={receiveForm.processing}>
                                Save Goods Receipt
                            </Button>
                        </DialogFooter>
                    </form>
                </DialogContent>
            </Dialog>

            {/* Cancel PO Modal */}
            <Dialog open={cancelOpen} onOpenChange={setCancelOpen}>
                <DialogContent>
                    <form onSubmit={submitCancel}>
                        <DialogHeader>
                            <DialogTitle>Cancel Purchase Order</DialogTitle>
                            <DialogDescription>
                                Provide a reason for cancelling {order.po_number}.
                            </DialogDescription>
                        </DialogHeader>
                        <div className="py-4">
                            <FormField label="Cancellation Reason" required error={cancelForm.errors.cancel_reason}>
                                <Textarea
                                    rows={3}
                                    value={cancelForm.data.cancel_reason}
                                    onChange={(e) => cancelForm.setData('cancel_reason', e.target.value)}
                                    placeholder="Explain why this PO is being cancelled..."
                                />
                            </FormField>
                        </div>
                        <DialogFooter>
                            <Button type="button" variant="outline" onClick={() => setCancelOpen(false)}>
                                Back
                            </Button>
                            <Button type="submit" variant="destructive" disabled={cancelForm.processing}>
                                Confirm Cancellation
                            </Button>
                        </DialogFooter>
                    </form>
                </DialogContent>
            </Dialog>

            {/* 3-Way Match Vendor Bill Confirmation Modal */}
            <Dialog open={billOpen} onOpenChange={setBillOpen}>
                <DialogContent>
                    <DialogHeader>
                        <DialogTitle>Create Finance Draft Vendor Bill</DialogTitle>
                        <DialogDescription>
                            Create a Finance Draft Vendor Bill from <strong>{order.po_number}</strong> using strictly the{' '}
                            <strong>{order.total_received_qty}</strong> received unit(s) (3-way match)?
                        </DialogDescription>
                    </DialogHeader>
                    <DialogFooter>
                        <Button type="button" variant="outline" onClick={() => setBillOpen(false)} disabled={billing}>
                            Cancel
                        </Button>
                        <Button type="button" onClick={confirmConvertToBill} disabled={billing}>
                            <Receipt className="size-4" /> {billing ? 'Creating Bill…' : 'Create Draft Vendor Bill'}
                        </Button>
                    </DialogFooter>
                </DialogContent>
            </Dialog>
        </>
    );
}
