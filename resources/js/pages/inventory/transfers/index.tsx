import React, { useState } from 'react';
import { usePage, Head } from '@inertiajs/react';
import { Plus, Share2, RefreshCw, Eye, CheckCircle2, AlertCircle, ArrowRight, Truck } from 'lucide-react';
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
type Item = { id: number; sku: string; name: string };

type TransferDetail = {
    id: number;
    transfer_number: string;
    status: string | { value?: string };
    tracking_reference?: string | null;
    dispatched_at?: string | null;
    received_at?: string | null;
    notes?: string | null;
    fromWarehouse?: { id: number; code: string; name: string };
    from_warehouse?: { id: number; code: string; name: string };
    toWarehouse?: { id: number; code: string; name: string };
    to_warehouse?: { id: number; code: string; name: string };
    creator?: { id: number; name: string; email: string };
    dispatcher?: { id: number; name: string; email: string };
    receiver?: { id: number; name: string; email: string };
    lines?: Array<{
        id: number;
        quantity_sent: number;
        quantity_received: number;
        item?: { id: number; sku: string; name: string; unit?: { name: string; symbol: string } };
    }>;
};

type PageProps = {
    warehouses: Warehouse[];
    items: Item[];
    can: {
        create: boolean;
        dispatch: boolean;
        receive: boolean;
    };
};

const columns: YajraColumn[] = [
    { data: 'transfer_no_col', title: 'Transfer #' },
    { data: 'from_warehouse_name', title: 'From Warehouse' },
    { data: 'to_warehouse_name', title: 'To Warehouse' },
    { data: 'lines_badge', title: 'Items' },
    { data: 'status_badge', title: 'Status' },
    { data: 'actions', title: 'Actions', orderable: false, searchable: false, className: 'text-right' },
];

export default function StockTransfersIndex() {
    const { warehouses, items, can } = usePage<PageProps>().props;
    const [reloadKey, setReloadKey] = useState(0);
    const [isCreateOpen, setIsCreateOpen] = useState(false);
    const [isSubmitting, setIsSubmitting] = useState(false);
    const [statusMessage, setStatusMessage] = useState<string | null>(null);
    const [errorMessage, setErrorMessage] = useState<string | null>(null);

    // View Modal State
    const [isViewOpen, setIsViewOpen] = useState(false);
    const [viewTransfer, setViewTransfer] = useState<TransferDetail | null>(null);
    const [isActing, setIsActing] = useState(false);

    // Form State
    const [fromWarehouseId, setFromWarehouseId] = useState(warehouses[0]?.id || '');
    const [toWarehouseId, setToWarehouseId] = useState(warehouses[1]?.id || warehouses[0]?.id || '');
    const [notes, setNotes] = useState('');
    const [lines, setLines] = useState<Array<{ item_id: number; quantity_sent: string }>>([
        { item_id: items[0]?.id || 1, quantity_sent: '1' },
    ]);

    const addLine = () => {
        setLines([...lines, { item_id: items[0]?.id || 1, quantity_sent: '1' }]);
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

        fetch(`/inventory/transfers/${id}`, {
            headers: { Accept: 'application/json', 'X-Requested-With': 'XMLHttpRequest' },
        })
            .then(async (res) => {
                if (!res.ok) throw new Error('Failed to load transfer details');
                return res.json();
            })
            .then((data) => {
                setViewTransfer(data.transfer);
                setIsViewOpen(true);
            })
            .catch((err) => {
                setErrorMessage(err.message || 'Failed to load details');
            });
    };

    const executeWorkflowAction = (id: number, actionName: 'dispatch' | 'receive') => {
        const confirmMsg =
            actionName === 'dispatch'
                ? 'Dispatch this stock transfer? Items will be deducted from source and placed into in-transit status.'
                : 'Confirm receipt of this stock transfer? Items will be credited to destination warehouse.';

        if (!confirm(confirmMsg)) return;

        setIsActing(true);
        setStatusMessage(null);
        setErrorMessage(null);

        const csrfToken = document.querySelector('meta[name="csrf-token"]')?.getAttribute('content') || '';

        fetch(`/inventory/transfers/${id}/${actionName}`, {
            method: 'POST',
            headers: {
                Accept: 'application/json',
                'X-Requested-With': 'XMLHttpRequest',
                'X-CSRF-TOKEN': csrfToken,
            },
        })
            .then(async (res) => {
                const data = await res.json();
                if (!res.ok) throw new Error(data.message || `Failed to ${actionName} transfer`);
                return data;
            })
            .then((data) => {
                setStatusMessage(data.message || `Transfer ${actionName}ed successfully.`);
                setIsViewOpen(false);
                setReloadKey((prev) => prev + 1);
            })
            .catch((err) => {
                setErrorMessage(err.message || `Failed to ${actionName} transfer`);
            })
            .finally(() => {
                setIsActing(false);
            });
    };

    const handleAction = (action: string, dataset: DOMStringMap) => {
        const id = Number(dataset.id);
        if (!id) return;

        if (action === 'view') {
            openViewModal(id);
        } else if (action === 'dispatch' || action === 'receive') {
            executeWorkflowAction(id, action);
        }
    };

    const handleCreateTransfer = (e: React.FormEvent) => {
        e.preventDefault();
        setIsSubmitting(true);
        setStatusMessage(null);
        setErrorMessage(null);

        const csrfToken = document.querySelector('meta[name="csrf-token"]')?.getAttribute('content') || '';

        fetch('/inventory/transfers', {
            method: 'POST',
            headers: {
                'Content-Type': 'application/json',
                Accept: 'application/json',
                'X-Requested-With': 'XMLHttpRequest',
                'X-CSRF-TOKEN': csrfToken,
            },
            body: JSON.stringify({
                from_warehouse_id: Number(fromWarehouseId),
                to_warehouse_id: Number(toWarehouseId),
                notes,
                lines: lines.map((l) => ({
                    item_id: Number(l.item_id),
                    quantity_sent: Number(l.quantity_sent),
                })),
            }),
        })
            .then(async (res) => {
                const data = await res.json();
                if (!res.ok) throw new Error(data.message || 'Failed to create transfer');
                return data;
            })
            .then((data) => {
                setIsCreateOpen(false);
                setStatusMessage(data.message || 'Stock transfer drafted successfully.');
                setLines([{ item_id: items[0]?.id || 1, quantity_sent: '1' }]);
                setNotes('');
                setReloadKey((prev) => prev + 1);
            })
            .catch((err) => {
                setErrorMessage(err.message);
            })
            .finally(() => {
                setIsSubmitting(false);
            });
    };

    return (
        <AccessShell
            title="Stock Transfers"
            description="Manage inter-warehouse stock relocations, transit tracking, and multi-location balancing."
            breadcrumbs={[{ label: 'Inventory' }, { label: 'Stock Transfers' }]}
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
                            New Transfer
                        </Button>
                    )}
                </div>
            }
        >
            <Head title="Stock Transfers - Inventory" />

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
                    ajaxUrl="/inventory/transfers/data"
                    columns={columns}
                    order={[0, 'desc']}
                    pageLength={20}
                    reloadKey={reloadKey}
                    searchPlaceholder="Search by transfer number..."
                    onAction={handleAction}
                />
            </div>

            {/* View Transfer Details Modal */}
            <Dialog open={isViewOpen} onOpenChange={setIsViewOpen}>
                <DialogContent className="sm:max-w-xl max-h-[90vh] overflow-y-auto">
                    <DialogHeader>
                        <DialogTitle className="flex items-center gap-2">
                            <Eye className="size-5 text-[#0057C6]" />
                            Transfer Details [{viewTransfer?.transfer_number}]
                        </DialogTitle>
                        <DialogDescription>
                            Review origin, destination, items dispatched, and transit status.
                        </DialogDescription>
                    </DialogHeader>

                    {viewTransfer && (
                        <div className="space-y-4 py-2 text-xs">
                            <div className="grid grid-cols-2 sm:grid-cols-3 gap-3">
                                <div className="p-2.5 rounded-lg border border-border bg-card">
                                    <span className="text-muted-foreground block text-[11px]">From (Origin)</span>
                                    <span className="font-semibold text-foreground">
                                        {(viewTransfer.fromWarehouse ?? viewTransfer.from_warehouse)?.name}
                                    </span>
                                </div>
                                <div className="p-2.5 rounded-lg border border-border bg-card">
                                    <span className="text-muted-foreground block text-[11px]">To (Destination)</span>
                                    <span className="font-semibold text-foreground">
                                        {(viewTransfer.toWarehouse ?? viewTransfer.to_warehouse)?.name}
                                    </span>
                                </div>
                                <div className="p-2.5 rounded-lg border border-border bg-card">
                                    <span className="text-muted-foreground block text-[11px]">Status</span>
                                    <span className="font-semibold text-foreground capitalize">
                                        {typeof viewTransfer.status === 'object'
                                            ? viewTransfer.status?.value || 'draft'
                                            : viewTransfer.status}
                                    </span>
                                </div>
                            </div>

                            {/* Lines Table */}
                            <div className="rounded-lg border border-border overflow-hidden">
                                <table className="w-full text-left">
                                    <thead className="bg-muted/50 border-b border-border text-[11px] text-muted-foreground">
                                        <tr>
                                            <th className="p-2.5">Item & SKU</th>
                                            <th className="p-2.5 text-right">Sent Quantity</th>
                                            <th className="p-2.5 text-right">Received Quantity</th>
                                        </tr>
                                    </thead>
                                    <tbody className="divide-y divide-border">
                                        {viewTransfer.lines?.map((line) => (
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
                                                    {line.quantity_sent} {line.item?.unit?.symbol ?? 'pcs'}
                                                </td>
                                                <td className="p-2.5 text-right font-mono">
                                                    {line.quantity_received} {line.item?.unit?.symbol ?? 'pcs'}
                                                </td>
                                            </tr>
                                        ))}
                                    </tbody>
                                </table>
                            </div>

                            {viewTransfer.notes && (
                                <div className="p-3 rounded-lg border border-border bg-muted/20">
                                    <span className="text-muted-foreground block text-[11px] font-semibold mb-1">
                                        Transfer Notes
                                    </span>
                                    <p className="text-foreground">{viewTransfer.notes}</p>
                                </div>
                            )}

                            <DialogFooter className="pt-2 border-t flex justify-between sm:justify-between items-center">
                                {(typeof viewTransfer.status === 'object'
                                    ? viewTransfer.status?.value
                                    : viewTransfer.status) === 'draft' && (
                                    <Button
                                        type="button"
                                        disabled={isActing}
                                        onClick={() => executeWorkflowAction(viewTransfer.id, 'dispatch')}
                                        className="bg-primary hover:bg-primary/90 text-white gap-1.5"
                                    >
                                        <Truck className="size-3.5" />
                                        {isActing ? 'Dispatching...' : 'Dispatch Transfer'}
                                    </Button>
                                )}

                                {(typeof viewTransfer.status === 'object'
                                    ? viewTransfer.status?.value
                                    : viewTransfer.status) === 'in_transit' && (
                                    <Button
                                        type="button"
                                        disabled={isActing}
                                        onClick={() => executeWorkflowAction(viewTransfer.id, 'receive')}
                                        className="bg-emerald-600 hover:bg-emerald-700 text-white gap-1.5"
                                    >
                                        <ArrowRight className="size-3.5" />
                                        {isActing ? 'Receiving...' : 'Receive Transfer'}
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

            {/* Create Transfer Dialog */}
            <Dialog open={isCreateOpen} onOpenChange={setIsCreateOpen}>
                <DialogContent className="sm:max-w-lg max-h-[85vh] overflow-y-auto">
                    <DialogHeader>
                        <DialogTitle className="flex items-center gap-2">
                            <Share2 className="size-5 text-[#0057C6]" />
                            Create Stock Transfer
                        </DialogTitle>
                        <DialogDescription>
                            Initiate an inter-warehouse transfer to dispatch items into in-transit status.
                        </DialogDescription>
                    </DialogHeader>

                    <form onSubmit={handleCreateTransfer} className="space-y-4 py-2">
                        <div className="grid grid-cols-2 gap-4">
                            <div className="space-y-1">
                                <label className="text-xs font-semibold text-foreground">Origin (From)</label>
                                <select
                                    value={fromWarehouseId}
                                    onChange={(e) => setFromWarehouseId(e.target.value)}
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
                                <label className="text-xs font-semibold text-foreground">Destination (To)</label>
                                <select
                                    value={toWarehouseId}
                                    onChange={(e) => setToWarehouseId(e.target.value)}
                                    className="w-full rounded-md border border-input bg-background px-3 py-1.5 text-sm focus:border-primary focus:outline-none"
                                >
                                    {warehouses
                                        .filter((w) => String(w.id) !== String(fromWarehouseId))
                                        .map((w) => (
                                            <option key={w.id} value={w.id}>
                                                {w.name} ({w.code})
                                            </option>
                                        ))}
                                </select>
                            </div>
                        </div>

                        {/* Line Items Container */}
                        <div className="space-y-2 border-t pt-3">
                            <div className="flex items-center justify-between">
                                <label className="text-xs font-bold uppercase tracking-wider text-muted-foreground">
                                    Transfer Items
                                </label>
                                <button
                                    type="button"
                                    onClick={addLine}
                                    className="text-xs font-semibold text-[#0057C6] hover:underline"
                                >
                                    + Add Item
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

                                        <div className="w-24">
                                            <input
                                                type="number"
                                                min="1"
                                                placeholder="Qty"
                                                value={line.quantity_sent}
                                                onChange={(e) => updateLine(idx, 'quantity_sent', e.target.value)}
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
                            <label className="text-xs font-semibold text-foreground">Transfer Reason / Notes</label>
                            <textarea
                                rows={2}
                                placeholder="Transport carrier, vehicle plate number, or driver details..."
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
                                disabled={isSubmitting}
                                className="bg-[#0057C6] hover:bg-[#0046A0] text-white"
                            >
                                {isSubmitting ? 'Saving Draft...' : 'Save Draft Transfer'}
                            </Button>
                        </DialogFooter>
                    </form>
                </DialogContent>
            </Dialog>
        </AccessShell>
    );
}
