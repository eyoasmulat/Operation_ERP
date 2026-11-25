import { useState } from 'react';
import { usePage } from '@inertiajs/react';
import { Plus, Share2, RefreshCw, Trash2 } from 'lucide-react';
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
type Item = { id: number; sku: string; name: string };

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
    { data: 'actions', title: 'Actions', orderable: false, searchable: false },
];

export default function StockTransfersIndex() {
    const { warehouses, items, can } = usePage<PageProps>().props;
    const [reloadKey, setReloadKey] = useState(0);
    const [isCreateOpen, setIsCreateOpen] = useState(false);
    const [isSubmitting, setIsSubmitting] = useState(false);
    const [statusMessage, setStatusMessage] = useState<string | null>(null);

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
        setLines(lines.filter((_, i) => i !== index));
    };

    const updateLine = (index: number, field: string, value: any) => {
        const next = [...lines];
        next[index] = { ...next[index], [field]: value };
        setLines(next);
    };

    const handleCreateTransfer = (e: React.FormEvent) => {
        e.preventDefault();
        setIsSubmitting(true);
        setStatusMessage(null);

        if (fromWarehouseId === toWarehouseId) {
            setStatusMessage('Source and destination warehouses must be different.');
            setIsSubmitting(false);
            return;
        }

        const payload = {
            from_warehouse_id: Number(fromWarehouseId),
            to_warehouse_id: Number(toWarehouseId),
            notes: notes || null,
            lines: lines.map((l) => ({
                item_id: Number(l.item_id),
                quantity_sent: parseFloat(l.quantity_sent),
            })),
        };

        fetch('/inventory/transfers', {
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
                    throw new Error(err.message || 'Failed to create transfer.');
                }
                return res.json();
            })
            .then(() => {
                setIsCreateOpen(false);
                setNotes('');
                setLines([{ item_id: items[0]?.id || 1, quantity_sent: '1' }]);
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
            title="Inter-Warehouse Transfers (TRF)"
            description="Transfer inventory items between fulfillment hubs, branch stores, and regional depots."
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
            <ModuleSubnav module="inventory" />

            <div className="space-y-4">
                <YajraTable
                    ajaxUrl="/inventory/transfers/data"
                    columns={columns}
                    order={[0, 'desc']}
                    pageLength={20}
                    reloadKey={reloadKey}
                    searchPlaceholder="Search by transfer number..."
                />
            </div>

            {/* Create Transfer Dialog */}
            <Dialog open={isCreateOpen} onOpenChange={setIsCreateOpen}>
                <DialogContent className="sm:max-w-[700px] max-h-[85vh] overflow-y-auto">
                    <DialogHeader>
                        <DialogTitle className="flex items-center gap-2">
                            <Share2 className="size-5 text-[#0057C6]" />
                            Create Stock Transfer
                        </DialogTitle>
                        <DialogDescription>
                            Initiate an inter-warehouse transfer to dispatch items into in-transit status.
                        </DialogDescription>
                    </DialogHeader>

                    {statusMessage && (
                        <div className="p-3 text-xs rounded bg-destructive/10 text-destructive">{statusMessage}</div>
                    )}

                    <form onSubmit={handleCreateTransfer} className="space-y-4 py-2">
                        <div className="grid grid-cols-2 gap-4">
                            <div className="space-y-1">
                                <label className="text-xs font-semibold text-foreground">
                                    Source Warehouse (From) <span className="text-destructive">*</span>
                                </label>
                                <select
                                    value={fromWarehouseId}
                                    onChange={(e) => setFromWarehouseId(Number(e.target.value))}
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
                                    Destination Warehouse (To) <span className="text-destructive">*</span>
                                </label>
                                <select
                                    value={toWarehouseId}
                                    onChange={(e) => setToWarehouseId(Number(e.target.value))}
                                    className="w-full rounded-md border border-input bg-background px-3 py-1.5 text-sm focus:border-primary focus:outline-none"
                                >
                                    {warehouses.map((w) => (
                                        <option key={w.id} value={w.id}>
                                            {w.name} ({w.code})
                                        </option>
                                    ))}
                                </select>
                            </div>
                        </div>

                        {/* Line Items */}
                        <div className="space-y-2 border-t pt-3">
                            <div className="flex items-center justify-between">
                                <span className="text-xs font-semibold text-foreground uppercase tracking-wider">
                                    Transferred Items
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
                                        <div className="col-span-8">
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

                                        <div className="col-span-3">
                                            <label className="text-[10px] text-muted-foreground block mb-0.5">Quantity</label>
                                            <input
                                                type="number"
                                                min="0.0001"
                                                step="any"
                                                required
                                                value={line.quantity_sent}
                                                onChange={(e) => updateLine(idx, 'quantity_sent', e.target.value)}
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
                            <label className="text-xs font-semibold text-foreground">Transfer Instructions</label>
                            <textarea
                                rows={2}
                                value={notes}
                                onChange={(e) => setNotes(e.target.value)}
                                className="w-full rounded-md border border-input bg-background px-3 py-1.5 text-sm focus:border-primary focus:outline-none"
                                placeholder="Logistics route, truck dispatch details, or special handling notes..."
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
                                {isSubmitting ? 'Saving...' : 'Create Draft Transfer'}
                            </Button>
                        </DialogFooter>
                    </form>
                </DialogContent>
            </Dialog>
        </AccessShell>
    );
}
