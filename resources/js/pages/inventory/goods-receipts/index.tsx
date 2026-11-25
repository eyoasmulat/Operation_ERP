import { useState } from 'react';
import { usePage } from '@inertiajs/react';
import { Plus, ClipboardList, RefreshCw, Trash2 } from 'lucide-react';
import AccessShell from '@/components/access/access-shell';
import ModuleSubnav from '@/components/common/module-subnav';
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
    { data: 'actions', title: 'Actions', orderable: false, searchable: false },
];

export default function GoodsReceiptsIndex() {
    const { warehouses, items, can } = usePage<PageProps>().props;
    const [reloadKey, setReloadKey] = useState(0);
    const [isCreateOpen, setIsCreateOpen] = useState(false);
    const [isSubmitting, setIsSubmitting] = useState(false);
    const [statusMessage, setStatusMessage] = useState<string | null>(null);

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
        setLines(lines.filter((_, i) => i !== index));
    };

    const updateLine = (index: number, field: string, value: any) => {
        const next = [...lines];
        next[index] = { ...next[index], [field]: value };
        setLines(next);
    };

    const handleCreateGRN = (e: React.FormEvent) => {
        e.preventDefault();
        setIsSubmitting(true);
        setStatusMessage(null);

        const payload = {
            warehouse_id: warehouseId,
            supplier_ref: supplierRef || null,
            notes: notes || null,
            lines: lines.map((l) => ({
                item_id: Number(l.item_id),
                quantity: parseFloat(l.quantity),
                unit_cost: parseFloat(l.unit_cost),
                batch_no: l.batch_no || null,
            })),
        };

        fetch('/inventory/goods-receipts', {
            method: 'POST',
            headers: {
                'Content-Type': 'application/json',
                'Accept': 'application/json',
                'X-Requested-With': 'XMLHttpRequest',
            },
            body: JSON.stringify(payload),
        })
            .then(async (res) => {
                if (!res.ok) {
                    const err = await res.json();
                    throw new Error(err.message || 'Failed to create goods receipt.');
                }
                return res.json();
            })
            .then(() => {
                setIsCreateOpen(false);
                setSupplierRef('');
                setNotes('');
                setLines([{ item_id: items[0]?.id || 1, quantity: '1', unit_cost: '0' }]);
                setReloadKey((prev) => prev + 1);
            })
            .catch((err) => {
                setStatusMessage(err.message);
            })
            .finally(() => {
                setIsSubmitting(false);
            });
    };

    return (
        <AccessShell
            title="Goods Receipts (GRN)"
            description="Manage inbound inventory receipts, vendor deliveries, lot batches, and warehouse intake."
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
            <ModuleSubnav module="inventory" />

            <div className="space-y-4">
                <YajraTable
                    ajaxUrl="/inventory/goods-receipts/data"
                    columns={columns}
                    order={[0, 'desc']}
                    pageLength={20}
                    reloadKey={reloadKey}
                    searchPlaceholder="Search by GRN number or vendor invoice..."
                />
            </div>

            {/* Create GRN Dialog */}
            <Dialog open={isCreateOpen} onOpenChange={setIsCreateOpen}>
                <DialogContent className="sm:max-w-[700px] max-h-[85vh] overflow-y-auto">
                    <DialogHeader>
                        <DialogTitle className="flex items-center gap-2">
                            <ClipboardList className="size-5 text-[#0057C6]" />
                            Create Inbound Goods Receipt (GRN)
                        </DialogTitle>
                        <DialogDescription>
                            Record incoming physical items into receiving dock before confirming to stock ledger.
                        </DialogDescription>
                    </DialogHeader>

                    {statusMessage && (
                        <div className="p-3 text-xs rounded bg-destructive/10 text-destructive">{statusMessage}</div>
                    )}

                    <form onSubmit={handleCreateGRN} className="space-y-4 py-2">
                        <div className="grid grid-cols-2 gap-4">
                            <div className="space-y-1">
                                <label className="text-xs font-semibold text-foreground">
                                    Destination Warehouse <span className="text-destructive">*</span>
                                </label>
                                <select
                                    value={warehouseId}
                                    onChange={(e) => setWarehouseId(Number(e.target.value))}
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
                                <label className="text-xs font-semibold text-foreground">Supplier Invoice / PO Ref</label>
                                <input
                                    type="text"
                                    placeholder="e.g. INV-2026-998"
                                    value={supplierRef}
                                    onChange={(e) => setSupplierRef(e.target.value)}
                                    className="w-full rounded-md border border-input bg-background px-3 py-1.5 text-sm focus:border-primary focus:outline-none"
                                />
                            </div>
                        </div>

                        {/* Line Items */}
                        <div className="space-y-2 border-t pt-3">
                            <div className="flex items-center justify-between">
                                <span className="text-xs font-semibold text-foreground uppercase tracking-wider">
                                    Received Line Items
                                </span>
                                <Button type="button" variant="outline" size="sm" onClick={addLine} className="h-7 text-xs">
                                    <Plus className="size-3 mr-1" /> Add Line
                                </Button>
                            </div>

                            <div className="space-y-2">
                                {lines.map((line, idx) => (
                                    <div
                                        key={idx}
                                        className="grid grid-cols-12 gap-2 items-center p-2 rounded-md bg-muted/40 border text-xs"
                                    >
                                        <div className="col-span-5">
                                            <label className="text-[10px] text-muted-foreground block mb-0.5">Item SKU</label>
                                            <select
                                                value={line.item_id}
                                                onChange={(e) => updateLine(idx, 'item_id', Number(e.target.value))}
                                                className="w-full rounded border bg-background px-2 py-1"
                                            >
                                                {items.map((it) => (
                                                    <option key={it.id} value={it.id}>
                                                        {it.sku} - {it.name}
                                                    </option>
                                                ))}
                                            </select>
                                        </div>

                                        <div className="col-span-2">
                                            <label className="text-[10px] text-muted-foreground block mb-0.5">Qty</label>
                                            <input
                                                type="number"
                                                min="0.0001"
                                                step="any"
                                                required
                                                value={line.quantity}
                                                onChange={(e) => updateLine(idx, 'quantity', e.target.value)}
                                                className="w-full rounded border bg-background px-2 py-1 font-mono"
                                            />
                                        </div>

                                        <div className="col-span-2">
                                            <label className="text-[10px] text-muted-foreground block mb-0.5">Unit Cost</label>
                                            <input
                                                type="number"
                                                min="0"
                                                step="0.01"
                                                required
                                                value={line.unit_cost}
                                                onChange={(e) => updateLine(idx, 'unit_cost', e.target.value)}
                                                className="w-full rounded border bg-background px-2 py-1 font-mono"
                                            />
                                        </div>

                                        <div className="col-span-2">
                                            <label className="text-[10px] text-muted-foreground block mb-0.5">Batch No</label>
                                            <input
                                                type="text"
                                                placeholder="Optional"
                                                value={line.batch_no || ''}
                                                onChange={(e) => updateLine(idx, 'batch_no', e.target.value)}
                                                className="w-full rounded border bg-background px-2 py-1 font-mono"
                                            />
                                        </div>

                                        <div className="col-span-1 flex justify-center pt-3">
                                            {lines.length > 1 && (
                                                <button
                                                    type="button"
                                                    onClick={() => removeLine(idx)}
                                                    className="text-destructive hover:opacity-80"
                                                >
                                                    <Trash2 className="size-4" />
                                                </button>
                                            )}
                                        </div>
                                    </div>
                                ))}
                            </div>
                        </div>

                        <div className="space-y-1">
                            <label className="text-xs font-semibold text-foreground">Delivery Notes</label>
                            <textarea
                                rows={2}
                                value={notes}
                                onChange={(e) => setNotes(e.target.value)}
                                className="w-full rounded-md border border-input bg-background px-3 py-1.5 text-sm focus:border-primary focus:outline-none"
                                placeholder="Carrier notes, driver details, or packaging inspection remarks..."
                            />
                        </div>

                        <DialogFooter className="pt-2">
                            <Button type="button" variant="outline" onClick={() => setIsCreateOpen(false)}>
                                Cancel
                            </Button>
                            <Button
                                type="submit"
                                disabled={isSubmitting}
                                className="bg-[#0057C6] hover:bg-[#0046A0] text-white"
                            >
                                {isSubmitting ? 'Saving...' : 'Save Draft Receipt'}
                            </Button>
                        </DialogFooter>
                    </form>
                </DialogContent>
            </Dialog>
        </AccessShell>
    );
}
