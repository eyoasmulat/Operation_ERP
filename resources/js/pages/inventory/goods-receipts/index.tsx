import React, { useState } from 'react';
import { usePage, Head } from '@inertiajs/react';
import { ClipboardList, Plus, RefreshCw, Eye, CheckCircle2, AlertCircle, ArrowRight } from 'lucide-react';
import AccessShell from '@/components/access/access-shell';
import YajraTable, { type YajraColumn } from '@/components/common/yajra-table';
import { Button } from '@/components/shadcn/button';
import {
    Dialog,
    DialogContent,
    DialogDescription,
    DialogFooter,
    DialogHeader,
    DialogTitle,
} from '@/components/shadcn/dialog';

type Warehouse = { id: number; code: string; name: string };
type Item = { id: number; sku: string; name: string; tracking_type: string };

type ReceiptDetail = {
    id: number;
    receipt_number: string;
    supplier_delivery_note?: string | null;
    status: string | { value?: string };
    received_at?: string | null;
    notes?: string | null;
    warehouse?: { id: number; code: string; name: string };
    receiver?: { id: number; name: string; email: string };
    poster?: { id: number; name: string; email: string };
    lines?: Array<{
        id: number;
        quantity_received: number;
        unit_cost?: number | string | null;
        batch_number?: string | null;
        item?: { id: number; sku: string; name: string; unit?: { name: string; symbol: string } };
    }>;
};

type PageProps = {
    warehouses: Warehouse[];
    items: Item[];
    can: {
        create: boolean;
        post: boolean;
    };
};

const columns: YajraColumn[] = [
    { data: 'receipt_details', title: 'Receipt & Supplier' },
    { data: 'warehouse_name', title: 'Warehouse' },
    { data: 'receiver_name', title: 'Received By' },
    { data: 'received_at', title: 'Date Received' },
    { data: 'lines_badge', title: 'Items' },
    { data: 'status_badge', title: 'Status' },
    { data: 'actions', title: 'Actions', orderable: false, searchable: false, className: 'text-right' },
];

export default function GoodsReceiptsIndex() {
    const { warehouses, items, can } = usePage<PageProps>().props;
    const [reloadKey, setReloadKey] = useState(0);
    const [isCreateOpen, setIsCreateOpen] = useState(false);
    const [isSubmitting, setIsSubmitting] = useState(false);
    const [statusMessage, setStatusMessage] = useState<string | null>(null);
    const [errorMessage, setErrorMessage] = useState<string | null>(null);
    const [modalError, setModalError] = useState<string | null>(null);

    // View Modal State
    const [isViewOpen, setIsViewOpen] = useState(false);
    const [viewReceipt, setViewReceipt] = useState<ReceiptDetail | null>(null);
    const [isPosting, setIsPosting] = useState(false);

    // Form State
    const [warehouseId, setWarehouseId] = useState(warehouses[0]?.id || '');
    const [supplierRef, setSupplierRef] = useState('');
    const [notes, setNotes] = useState('');
    const [lines, setLines] = useState<
        Array<{ item_id: number; quantity: string; unit_cost: string; batch_no?: string }>
    >([
        { item_id: items[0]?.id || 1, quantity: '1', unit_cost: '0' },
    ]);

    const addLine = () => {
        setLines([...lines, { item_id: items[0]?.id || 1, quantity: '1', unit_cost: '0' }]);
    };

    const removeLine = (index: number) => {
        if (lines.length > 1) {
            setLines(lines.filter((_, i) => i !== index));
        }
    };

    const updateLine = (index: number, field: string, value: string | number) => {
        const next = [...lines];
        next[index] = { ...next[index], [field]: value };
        setLines(next);
    };

    const openViewModal = (id: number) => {
        setStatusMessage(null);
        setErrorMessage(null);

        fetch(`/inventory/goods-receipts/${id}`, {
            headers: { Accept: 'application/json', 'X-Requested-With': 'XMLHttpRequest' },
        })
            .then(async (res) => {
                if (!res.ok) throw new Error('Failed to load receipt details');
                return res.json();
            })
            .then((data) => {
                setViewReceipt(data.receipt);
                setIsViewOpen(true);
            })
            .catch((err) => {
                setErrorMessage(err.message || 'Failed to load details');
            });
    };

    const handlePostReceipt = (id: number) => {
        if (!confirm('Post this goods receipt into the stock ledger? This will increase on-hand inventory balances.')) {
            return;
        }

        setIsPosting(true);
        setStatusMessage(null);
        setErrorMessage(null);

        const csrfToken = document.querySelector('meta[name="csrf-token"]')?.getAttribute('content') || '';

        fetch(`/inventory/goods-receipts/${id}/post`, {
            method: 'POST',
            headers: {
                Accept: 'application/json',
                'X-Requested-With': 'XMLHttpRequest',
                'X-CSRF-TOKEN': csrfToken,
            },
        })
            .then(async (res) => {
                const data = await res.json();
                if (!res.ok) throw new Error(data.message || 'Failed to post receipt');
                return data;
            })
            .then((data) => {
                setStatusMessage(data.message || 'Goods receipt posted successfully.');
                setIsViewOpen(false);
                setReloadKey((prev) => prev + 1);
            })
            .catch((err) => {
                setErrorMessage(err.message || 'Failed to post receipt');
            })
            .finally(() => {
                setIsPosting(false);
            });
    };

    const handleAction = (action: string, dataset: DOMStringMap) => {
        const id = Number(dataset.id);
        if (!id) return;

        if (action === 'view') {
            openViewModal(id);
        } else if (action === 'post') {
            handlePostReceipt(id);
        }
    };

    const handleCreateGRN = (e: React.FormEvent) => {
        e.preventDefault();
        setModalError(null);

        if (!warehouseId) {
            setModalError('Please select a receiving warehouse.');
            return;
        }

        if (lines.length === 0 || !lines[0]?.item_id) {
            setModalError('Please select at least one item to receive.');
            return;
        }

        setIsSubmitting(true);
        setStatusMessage(null);
        setErrorMessage(null);

        const csrfToken = document.querySelector('meta[name="csrf-token"]')?.getAttribute('content') || '';

        fetch('/inventory/goods-receipts', {
            method: 'POST',
            headers: {
                'Content-Type': 'application/json',
                Accept: 'application/json',
                'X-Requested-With': 'XMLHttpRequest',
                'X-CSRF-TOKEN': csrfToken,
            },
            body: JSON.stringify({
                warehouse_id: Number(warehouseId),
                supplier_ref: supplierRef || null,
                notes: notes || null,
                lines: lines.map((l) => ({
                    item_id: Number(l.item_id),
                    quantity: Number(l.quantity),
                    unit_cost: Number(l.unit_cost),
                    batch_no: l.batch_no || null,
                })),
            }),
        })
            .then(async (res) => {
                const data = await res.json();
                if (!res.ok) {
                    if (data.errors) {
                        const errorList = Object.values(data.errors).flat().join(' ');
                        throw new Error(errorList || data.message || 'Validation failed');
                    }
                    throw new Error(data.message || 'Failed to create Goods Receipt');
                }
                return data;
            })
            .then((data) => {
                setIsCreateOpen(false);
                setStatusMessage(data.message || 'Goods receipt drafted successfully.');
                setLines([{ item_id: items[0]?.id || 1, quantity: '1', unit_cost: '0' }]);
                setSupplierRef('');
                setNotes('');
                setModalError(null);
                setReloadKey((prev) => prev + 1);
            })
            .catch((err) => {
                setModalError(err.message || 'Failed to create Goods Receipt');
            })
            .finally(() => {
                setIsSubmitting(false);
            });
    };

    return (
        <AccessShell
            title="Goods Receipts (GRN)"
            description="Manage inbound receiving logistics, vendor shipments, and confirmation to the stock ledger."
            breadcrumbs={[{ label: 'Inventory' }, { label: 'Goods Receipts' }]}
            actions={
                <div className="flex items-center gap-2">
                    <Button
                        variant="outline"
                        size="sm"
                        onClick={() => setReloadKey((prev) => prev + 1)}
                        className="gap-1.5"
                    >
                        <RefreshCw className="size-4" />
                        Refresh
                    </Button>
                    {can.create && (
                        <Button
                            size="sm"
                            onClick={() => setIsCreateOpen(true)}
                            className="gap-1.5 bg-[#0057C6] hover:bg-[#0046A0] text-white"
                        >
                            <Plus className="size-4" />
                            New Goods Receipt
                        </Button>
                    )}
                </div>
            }
        >
            <Head title="Goods Receipts - Inventory" />

            <div className="space-y-4">
                {statusMessage && (
                    <div className="p-3 text-xs rounded-md bg-emerald-500/10 border border-emerald-500/20 text-emerald-700 dark:text-emerald-400 flex items-center gap-2">
                        <CheckCircle2 className="size-4 shrink-0" />
                        <span>{statusMessage}</span>
                    </div>
                )}

                {errorMessage && (
                    <div className="p-3 text-xs rounded-md bg-destructive/10 border border-destructive/20 text-destructive flex items-center gap-2">
                        <AlertCircle className="size-4 shrink-0" />
                        <span>{errorMessage}</span>
                    </div>
                )}

                <YajraTable
                    ajaxUrl="/inventory/goods-receipts/data"
                    columns={columns}
                    order={[0, 'desc']}
                    pageLength={20}
                    reloadKey={reloadKey}
                    searchPlaceholder="Search by GRN number or vendor invoice..."
                    onAction={handleAction}
                />
            </div>

            {/* View Receipt Details Modal */}
            <Dialog open={isViewOpen} onOpenChange={setIsViewOpen}>
                <DialogContent className="sm:max-w-xl max-h-[90vh] overflow-y-auto">
                    <DialogHeader>
                        <DialogTitle className="flex items-center gap-2">
                            <Eye className="size-5 text-[#0057C6]" />
                            Goods Receipt Details [{viewReceipt?.receipt_number}]
                        </DialogTitle>
                        <DialogDescription>
                            Review incoming items, quantities, and stock ledger posting state.
                        </DialogDescription>
                    </DialogHeader>

                    {viewReceipt && (
                        <div className="space-y-4 py-2 text-xs">
                            <div className="grid grid-cols-2 sm:grid-cols-3 gap-3">
                                <div className="p-2.5 rounded-lg border border-border bg-card">
                                    <span className="text-muted-foreground block text-[11px]">Warehouse</span>
                                    <span className="font-semibold text-foreground">{viewReceipt.warehouse?.name}</span>
                                </div>
                                <div className="p-2.5 rounded-lg border border-border bg-card">
                                    <span className="text-muted-foreground block text-[11px]">Vendor / Delivery Ref</span>
                                    <span className="font-semibold text-foreground font-mono">
                                        {viewReceipt.supplier_delivery_note || '—'}
                                    </span>
                                </div>
                                <div className="p-2.5 rounded-lg border border-border bg-card">
                                    <span className="text-muted-foreground block text-[11px]">Status</span>
                                    <span className="font-semibold text-foreground capitalize">
                                        {typeof viewReceipt.status === 'object'
                                            ? viewReceipt.status?.value || 'draft'
                                            : viewReceipt.status}
                                    </span>
                                </div>
                            </div>

                            {/* Lines Table */}
                            <div className="rounded-lg border border-border overflow-hidden">
                                <table className="w-full text-left">
                                    <thead className="bg-muted/50 border-b border-border text-[11px] text-muted-foreground">
                                        <tr>
                                            <th className="p-2.5">Item & SKU</th>
                                            <th className="p-2.5 text-right">Qty Received</th>
                                            <th className="p-2.5 text-right">Unit Cost</th>
                                            <th className="p-2.5 text-right">Batch</th>
                                        </tr>
                                    </thead>
                                    <tbody className="divide-y divide-border">
                                        {viewReceipt.lines?.map((line) => (
                                            <tr key={line.id} className="hover:bg-muted/20">
                                                <td className="p-2.5">
                                                    <span className="font-semibold text-foreground block">
                                                        {line.item?.name}
                                                    </span>
                                                    <span className="text-[11px] font-mono text-muted-foreground">
                                                        {line.item?.sku}
                                                    </span>
                                                </td>
                                                <td className="p-2.5 text-right font-mono font-semibold">
                                                    {line.quantity_received} {line.item?.unit?.symbol ?? 'pcs'}
                                                </td>
                                                <td className="p-2.5 text-right font-mono">
                                                    ${Number(line.unit_cost ?? 0).toFixed(2)}
                                                </td>
                                                <td className="p-2.5 text-right font-mono text-muted-foreground">
                                                    {line.batch_number || '—'}
                                                </td>
                                            </tr>
                                        ))}
                                    </tbody>
                                </table>
                            </div>

                            {viewReceipt.notes && (
                                <div className="p-3 rounded-lg border border-border bg-muted/20">
                                    <span className="text-muted-foreground block text-[11px] font-semibold mb-1">
                                        Notes
                                    </span>
                                    <p className="text-foreground">{viewReceipt.notes}</p>
                                </div>
                            )}

                            <DialogFooter className="pt-2 border-t flex justify-between sm:justify-between items-center">
                                {(typeof viewReceipt.status === 'object'
                                    ? viewReceipt.status?.value
                                    : viewReceipt.status) === 'draft' && (
                                        <Button
                                            type="button"
                                            disabled={isPosting}
                                            onClick={() => handlePostReceipt(viewReceipt.id)}
                                            className="bg-emerald-600 hover:bg-emerald-700 text-white gap-1.5"
                                        >
                                            <ArrowRight className="size-4" />
                                            {isPosting ? 'Posting...' : 'Post to Stock Ledger'}
                                        </Button>
                                    )}
                                <Button type="button" variant="outline" onClick={() => setIsViewOpen(false)}>
                                    Close
                                </Button>
                            </DialogFooter>
                        </div>
                    )}
                </DialogContent>
            </Dialog>

            {/* Create GRN Dialog */}
            <Dialog open={isCreateOpen} onOpenChange={setIsCreateOpen}>
                <DialogContent className="sm:max-w-xl max-h-[85vh] overflow-y-auto">
                    <DialogHeader>
                        <DialogTitle className="flex items-center gap-2">
                            <ClipboardList className="size-5 text-[#0057C6]" />
                            Create Inbound Goods Receipt (GRN)
                        </DialogTitle>
                        <DialogDescription>
                            Record incoming physical items into receiving dock before confirming to stock ledger.
                        </DialogDescription>
                    </DialogHeader>

                    {modalError && (
                        <div className="p-3 text-xs rounded-md bg-destructive/10 border border-destructive/20 text-destructive flex items-center gap-2">
                            <AlertCircle className="size-4 shrink-0" />
                            <span>{modalError}</span>
                        </div>
                    )}

                    {warehouses.length === 0 && (
                        <div className="p-3 text-xs rounded-md bg-amber-500/10 border border-amber-500/20 text-amber-700 dark:text-amber-400 flex items-center gap-2">
                            <AlertCircle className="size-4 shrink-0" />
                            <span>No warehouses found. Please create a warehouse in Warehouses before creating a Goods Receipt.</span>
                        </div>
                    )}

                    {items.length === 0 && (
                        <div className="p-3 text-xs rounded-md bg-amber-500/10 border border-amber-500/20 text-amber-700 dark:text-amber-400 flex items-center gap-2">
                            <AlertCircle className="size-4 shrink-0" />
                            <span>No items found. Please create at least one item in Item & Catalog before creating a Goods Receipt.</span>
                        </div>
                    )}

                    <form onSubmit={handleCreateGRN} className="space-y-4 py-2">
                        <div className="grid grid-cols-2 gap-4">
                            <div className="space-y-1">
                                <label className="text-xs font-semibold text-foreground">Receiving Warehouse</label>
                                <select
                                    value={warehouseId}
                                    onChange={(e) => setWarehouseId(e.target.value)}
                                    className="w-full rounded-md border border-input bg-background px-3 py-1.5 text-sm focus:border-primary focus:outline-none"
                                >
                                    {warehouses.map((w) => (
                                        <option key={w.id} value={w.id}>
                                            {w.name} ({w.code})
                                        </option>
                                    ))}
                                </select>
                            </div>

                            <div className="space-y-1">
                                <label className="text-xs font-semibold text-foreground">
                                    Supplier Delivery Note / Invoice Ref
                                </label>
                                <input
                                    type="text"
                                    placeholder="e.g. INV-98231"
                                    value={supplierRef}
                                    onChange={(e) => setSupplierRef(e.target.value)}
                                    className="w-full rounded-md border border-input bg-background px-3 py-1.5 text-sm font-mono focus:border-primary focus:outline-none"
                                />
                            </div>
                        </div>

                        {/* Line Items Container */}
                        <div className="space-y-2 border-t pt-3">
                            <div className="flex items-center justify-between">
                                <label className="text-xs font-bold uppercase tracking-wider text-muted-foreground">
                                    Receiving Line Items
                                </label>
                                <button
                                    type="button"
                                    onClick={addLine}
                                    className="text-xs font-semibold text-[#0057C6] hover:underline"
                                >
                                    + Add Line Item
                                </button>
                            </div>

                            <div className="space-y-2 max-h-[220px] overflow-y-auto pr-1">
                                {lines.map((line, idx) => (
                                    <div
                                        key={idx}
                                        className="flex items-center gap-2 p-2 rounded-lg border border-border bg-card"
                                    >
                                        <div className="flex-1 min-w-0">
                                            <select
                                                value={line.item_id}
                                                onChange={(e) => updateLine(idx, 'item_id', Number(e.target.value))}
                                                className="w-full rounded border border-input bg-background px-2 py-1 text-xs focus:border-primary focus:outline-none"
                                            >
                                                {items.map((i) => (
                                                    <option key={i.id} value={i.id}>
                                                        {i.name} ({i.sku})
                                                    </option>
                                                ))}
                                            </select>
                                        </div>

                                        <div className="w-20">
                                            <input
                                                type="number"
                                                min="1"
                                                placeholder="Qty"
                                                value={line.quantity}
                                                onChange={(e) => updateLine(idx, 'quantity', e.target.value)}
                                                className="w-full rounded border border-input bg-background px-2 py-1 text-xs font-mono focus:border-primary focus:outline-none"
                                            />
                                        </div>

                                        <div className="w-24">
                                            <input
                                                type="number"
                                                step="0.01"
                                                placeholder="Unit Cost"
                                                value={line.unit_cost}
                                                onChange={(e) => updateLine(idx, 'unit_cost', e.target.value)}
                                                className="w-full rounded border border-input bg-background px-2 py-1 text-xs font-mono focus:border-primary focus:outline-none"
                                            />
                                        </div>

                                        <button
                                            type="button"
                                            onClick={() => removeLine(idx)}
                                            className="text-xs text-destructive hover:underline px-1"
                                        >
                                            ✕
                                        </button>
                                    </div>
                                ))}
                            </div>
                        </div>

                        <div className="space-y-1">
                            <label className="text-xs font-semibold text-foreground">Receiving Notes / Remarks</label>
                            <textarea
                                rows={2}
                                placeholder="Carrier details, condition upon arrival..."
                                value={notes}
                                onChange={(e) => setNotes(e.target.value)}
                                className="w-full rounded-md border border-input bg-background px-3 py-1.5 text-sm focus:border-primary focus:outline-none resize-none"
                            />
                        </div>

                        <DialogFooter className="pt-2 border-t">
                            <Button type="button" variant="outline" onClick={() => setIsCreateOpen(false)}>
                                Cancel
                            </Button>
                            <Button
                                type="submit"
                                disabled={isSubmitting || warehouses.length === 0 || items.length === 0}
                                className="bg-[#0057C6] hover:bg-[#0046A0] text-white"
                            >
                                {isSubmitting ? 'Saving Draft...' : 'Save Draft GRN'}
                            </Button>
                        </DialogFooter>
                    </form>
                </DialogContent>
            </Dialog>
        </AccessShell>
    );
}
