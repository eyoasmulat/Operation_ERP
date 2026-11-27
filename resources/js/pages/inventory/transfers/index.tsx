import React, { useState } from 'react';
import { usePage, Head } from '@inertiajs/react';
import { Plus, Share2, RefreshCw, Eye, CheckCircle2, AlertCircle, ArrowRight, Truck, X } from 'lucide-react';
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

type TransferLine = {
    id: number;
    quantity_sent: number;
    quantity_received: number;
    item?: { id: number; sku: string; name: string; unit?: { name: string; symbol: string } };
};

type TransferDetail = {
    id: number;
    transfer_no: string;
    status: string | { value: string };
    notes?: string | null;
    dispatched_at?: string | null;
    received_at?: string | null;
    fromWarehouse?: { id: number; code: string; name: string };
    toWarehouse?: { id: number; code: string; name: string };
    dispatcher?: { id: number; name: string };
    receiver?: { id: number; name: string };
    lines?: TransferLine[];
};

type PageProps = {
    warehouses: Warehouse[];
    items: Item[];
    can: { create: boolean; dispatch: boolean; receive: boolean };
};

const columns: YajraColumn[] = [
    { data: 'transfer_no_col', title: 'Transfer #' },
    { data: 'from_warehouse_name', title: 'From Warehouse' },
    { data: 'to_warehouse_name', title: 'To Warehouse' },
    { data: 'lines_badge', title: 'Items' },
    { data: 'status_badge', title: 'Status' },
    { data: 'actions', title: 'Actions', orderable: false, searchable: false, className: 'text-right' },
];

function getStatus(t: TransferDetail): string {
    return typeof t.status === 'object' ? (t.status?.value ?? '') : (t.status ?? '');
}

export default function StockTransfersIndex() {
    const { warehouses, items, can } = usePage<PageProps>().props;
    const [reloadKey, setReloadKey] = useState(0);
    const [isCreateOpen, setIsCreateOpen] = useState(false);
    const [isSubmitting, setIsSubmitting] = useState(false);
    const [statusMessage, setStatusMessage] = useState<string | null>(null);
    const [errorMessage, setErrorMessage] = useState<string | null>(null);

    // View modal
    const [isViewOpen, setIsViewOpen] = useState(false);
    const [viewTransfer, setViewTransfer] = useState<TransferDetail | null>(null);
    const [isLoadingView, setIsLoadingView] = useState(false);
    const [isActing, setIsActing] = useState(false);
    const [modalError, setModalError] = useState<string | null>(null);

    // Receive modal — lets the user confirm per-line quantities
    const [isReceiveOpen, setIsReceiveOpen] = useState(false);
    const [receiveLines, setReceiveLines] = useState<Array<{ line_id: number; quantity_received: string; item_name: string; sent: number }>>([]);
    const [isReceiving, setIsReceiving] = useState(false);

    // Create form
    const [fromWarehouseId, setFromWarehouseId] = useState(String(warehouses[0]?.id ?? ''));
    const [toWarehouseId, setToWarehouseId] = useState(String(warehouses[1]?.id ?? warehouses[0]?.id ?? ''));
    const [notes, setNotes] = useState('');
    const [lines, setLines] = useState<Array<{ item_id: number; quantity_sent: string }>>([
        { item_id: items[0]?.id ?? 1, quantity_sent: '1' },
    ]);

    const addLine = () => setLines([...lines, { item_id: items[0]?.id ?? 1, quantity_sent: '1' }]);
    const removeLine = (i: number) => { if (lines.length > 1) setLines(lines.filter((_, idx) => idx !== i)); };
    const updateLine = (i: number, field: string, value: string | number) => {
        const next = [...lines];
        next[i] = { ...next[i], [field]: value };
        setLines(next);
    };

    // ── Fetch a single transfer and open view modal ─────────────────────────
    function openViewModal(id: number) {
        setModalError(null);
        setIsLoadingView(true);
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
            .catch((err) => setErrorMessage(err.message ?? 'Failed to load details'))
            .finally(() => setIsLoadingView(false));
    }

    function refreshViewTransfer(id: number): Promise<TransferDetail> {
        return fetch(`/inventory/transfers/${id}`, {
            headers: { Accept: 'application/json', 'X-Requested-With': 'XMLHttpRequest' },
        })
            .then((r) => r.json())
            .then((d) => d.transfer as TransferDetail);
    }

    // ── Dispatch (draft → in_transit, deducts source stock) ────────────────
    function handleDispatch(id: number) {
        setIsActing(true);
        setModalError(null);
        const csrf = document.querySelector('meta[name="csrf-token"]')?.getAttribute('content') ?? '';
        fetch(`/inventory/transfers/${id}/dispatch`, {
            method: 'POST',
            headers: {
                Accept: 'application/json',
                'Content-Type': 'application/json',
                'X-Requested-With': 'XMLHttpRequest',
                'X-CSRF-TOKEN': csrf,
            },
            body: JSON.stringify({}),
        })
            .then(async (res) => {
                const body = await res.json();
                if (!res.ok) throw new Error(body.message ?? 'Dispatch failed');
                return body;
            })
            .then(async (body) => {
                setStatusMessage(body.message ?? 'Transfer dispatched. Stock deducted from source warehouse.');
                const fresh = await refreshViewTransfer(id);
                setViewTransfer(fresh);
                setReloadKey((k) => k + 1);
            })
            .catch((err) => setModalError(err.message))
            .finally(() => setIsActing(false));
    }

    // ── Open receive modal ──────────────────────────────────────────────────
    function openReceiveModal() {
        if (!viewTransfer?.lines) return;
        setReceiveLines(
            viewTransfer.lines.map((l) => ({
                line_id: l.id,
                item_name: l.item?.name ?? '—',
                sent: Number(l.quantity_sent),
                quantity_received: String(l.quantity_sent),
            })),
        );
        setIsReceiveOpen(true);
    }

    // ── Receive (in_transit → received, adds to destination stock) ──────────
    function handleReceive() {
        if (!viewTransfer) return;
        setIsReceiving(true);
        setModalError(null);
        const csrf = document.querySelector('meta[name="csrf-token"]')?.getAttribute('content') ?? '';
        fetch(`/inventory/transfers/${viewTransfer.id}/receive`, {
            method: 'POST',
            headers: {
                Accept: 'application/json',
                'Content-Type': 'application/json',
                'X-Requested-With': 'XMLHttpRequest',
                'X-CSRF-TOKEN': csrf,
            },
            body: JSON.stringify({
                lines: receiveLines.map((l) => ({
                    line_id: l.line_id,
                    quantity_received: Number(l.quantity_received),
                })),
            }),
        })
            .then(async (res) => {
                const body = await res.json();
                if (!res.ok) throw new Error(body.message ?? 'Receive failed');
                return body;
            })
            .then(async (body) => {
                setIsReceiveOpen(false);
                setStatusMessage(body.message ?? 'Transfer received. Stock added to destination warehouse.');
                const fresh = await refreshViewTransfer(viewTransfer.id);
                setViewTransfer(fresh);
                setReloadKey((k) => k + 1);
            })
            .catch((err) => setModalError(err.message))
            .finally(() => setIsReceiving(false));
    }

    // ── DataTable action dispatcher ─────────────────────────────────────────
    const handleAction = (action: string, dataset: DOMStringMap) => {
        const id = Number(dataset.id);
        if (!id) return;
        setStatusMessage(null);
        setErrorMessage(null);
        if (action === 'view') {
            openViewModal(id);
        } else if (action === 'dispatch') {
            openViewModal(id);   // open view so user confirms before dispatch
        } else if (action === 'receive') {
            openViewModal(id);   // open view so user confirms quantities
        }
    };

    // ── Create transfer ─────────────────────────────────────────────────────
    const handleCreateTransfer = (e: React.FormEvent) => {
        e.preventDefault();
        if (String(fromWarehouseId) === String(toWarehouseId)) {
            setErrorMessage('Source and destination warehouse must be different.');
            return;
        }
        setIsSubmitting(true);
        setStatusMessage(null);
        setErrorMessage(null);
        const csrf = document.querySelector('meta[name="csrf-token"]')?.getAttribute('content') ?? '';
        fetch('/inventory/transfers', {
            method: 'POST',
            headers: {
                'Content-Type': 'application/json',
                Accept: 'application/json',
                'X-Requested-With': 'XMLHttpRequest',
                'X-CSRF-TOKEN': csrf,
            },
            body: JSON.stringify({
                from_warehouse_id: Number(fromWarehouseId),
                to_warehouse_id: Number(toWarehouseId),
                notes,
                lines: lines.map((l) => ({ item_id: Number(l.item_id), quantity_sent: Number(l.quantity_sent) })),
            }),
        })
            .then(async (res) => { const d = await res.json(); if (!res.ok) throw new Error(d.message ?? 'Failed'); return d; })
            .then((d) => {
                setIsCreateOpen(false);
                setStatusMessage(d.message ?? 'Transfer created as draft.');
                setLines([{ item_id: items[0]?.id ?? 1, quantity_sent: '1' }]);
                setNotes('');
                setReloadKey((k) => k + 1);
            })
            .catch((err) => setErrorMessage(err.message))
            .finally(() => setIsSubmitting(false));
    };

    return (
        <AccessShell
            title="Stock Transfers"
            description="Manage inter-warehouse stock relocations. Dispatching deducts source stock; receiving adds to destination stock."
            breadcrumbs={[{ label: 'Inventory' }, { label: 'Stock Transfers' }]}
            actions={
                <div className="flex items-center gap-2">
                    <Button variant="outline" size="sm" onClick={() => setReloadKey((k) => k + 1)} className="gap-1.5">
                        <RefreshCw className="size-4" /> Refresh
                    </Button>
                    {can.create && (
                        <Button size="sm" onClick={() => setIsCreateOpen(true)} className="gap-1.5 bg-[#0057C6] hover:bg-[#0046A0] text-white">
                            <Plus className="size-4" /> New Transfer
                        </Button>
                    )}
                </div>
            }
        >
            <Head title="Stock Transfers - Inventory" />

            <div className="space-y-4">
                {statusMessage && (
                    <div className="flex items-center gap-2 rounded-md border border-emerald-500/20 bg-emerald-500/10 p-3 text-xs text-emerald-700 dark:text-emerald-400">
                        <CheckCircle2 className="size-4 shrink-0" /><span>{statusMessage}</span>
                    </div>
                )}
                {errorMessage && (
                    <div className="flex items-center gap-2 rounded-md border border-destructive/20 bg-destructive/10 p-3 text-xs text-destructive">
                        <AlertCircle className="size-4 shrink-0" /><span>{errorMessage}</span>
                    </div>
                )}

                <YajraTable
                    ajaxUrl="/inventory/transfers/data"
                    columns={columns}
                    order={[0, 'desc']}
                    pageLength={20}
                    reloadKey={reloadKey}
                    searchPlaceholder="Search by transfer number…"
                    onAction={handleAction}
                />
            </div>

            {/* ── View Modal ───────────────────────────────────────────────── */}
            <Dialog open={isViewOpen} onOpenChange={setIsViewOpen}>
                <DialogContent className="sm:max-w-2xl max-h-[90vh] overflow-y-auto">
                    <DialogHeader>
                        <DialogTitle className="flex items-center gap-2">
                            <Eye className="size-5 text-[#0057C6]" />
                            Transfer [{viewTransfer?.transfer_no}]
                        </DialogTitle>
                        <DialogDescription>
                            Review warehouses, items, and workflow actions. Dispatching removes stock from the source; receiving adds it to the destination.
                        </DialogDescription>
                    </DialogHeader>

                    {isLoadingView && (
                        <div className="flex items-center justify-center py-10 text-sm text-muted-foreground">
                            <RefreshCw className="mr-2 size-4 animate-spin" /> Loading…
                        </div>
                    )}

                    {!isLoadingView && viewTransfer && (
                        <div className="space-y-4 py-2 text-xs">
                            {/* Meta cards */}
                            <div className="grid grid-cols-2 gap-3 sm:grid-cols-4">
                                <div className="rounded-lg border border-border bg-card p-2.5">
                                    <span className="block text-[11px] text-muted-foreground">From (Source)</span>
                                    <span className="font-semibold text-foreground">{viewTransfer.fromWarehouse?.name ?? '—'}</span>
                                </div>
                                <div className="rounded-lg border border-border bg-card p-2.5">
                                    <span className="block text-[11px] text-muted-foreground">To (Destination)</span>
                                    <span className="font-semibold text-foreground">{viewTransfer.toWarehouse?.name ?? '—'}</span>
                                </div>
                                <div className="rounded-lg border border-border bg-card p-2.5">
                                    <span className="block text-[11px] text-muted-foreground">Status</span>
                                    <span className="font-semibold capitalize text-foreground">{getStatus(viewTransfer).replace('_', ' ')}</span>
                                </div>
                                <div className="rounded-lg border border-border bg-card p-2.5">
                                    <span className="block text-[11px] text-muted-foreground">Dispatcher</span>
                                    <span className="font-semibold text-foreground">{viewTransfer.dispatcher?.name ?? '—'}</span>
                                </div>
                            </div>

                            {/* Stock movement explanation banner */}
                            {getStatus(viewTransfer) === 'draft' && (
                                <div className="rounded-lg border border-blue-200 bg-blue-50 p-3 dark:border-blue-800 dark:bg-blue-950/40">
                                    <p className="text-blue-800 dark:text-blue-300">
                                        <strong>Dispatch</strong> will immediately deduct the transferred quantities from <strong>{viewTransfer.fromWarehouse?.name}</strong> and place them in transit.
                                    </p>
                                </div>
                            )}
                            {getStatus(viewTransfer) === 'in_transit' && (
                                <div className="rounded-lg border border-emerald-200 bg-emerald-50 p-3 dark:border-emerald-800 dark:bg-emerald-950/40">
                                    <p className="text-emerald-800 dark:text-emerald-300">
                                        <strong>Receive</strong> will add the quantities to <strong>{viewTransfer.toWarehouse?.name}</strong> and mark this transfer complete.
                                    </p>
                                </div>
                            )}

                            {/* Lines table */}
                            <div className="overflow-hidden rounded-lg border border-border">
                                <table className="w-full text-left">
                                    <thead className="border-b border-border bg-muted/50 text-[11px] text-muted-foreground">
                                        <tr>
                                            <th className="p-2.5">Item</th>
                                            <th className="p-2.5 text-right">Sent</th>
                                            <th className="p-2.5 text-right">Received</th>
                                        </tr>
                                    </thead>
                                    <tbody className="divide-y divide-border">
                                        {viewTransfer.lines?.map((line) => (
                                            <tr key={line.id} className="hover:bg-muted/20">
                                                <td className="p-2.5">
                                                    <span className="block font-semibold text-foreground">{line.item?.name}</span>
                                                    <span className="font-mono text-[11px] text-muted-foreground">{line.item?.sku}</span>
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
                                <div className="rounded-lg border border-border bg-muted/20 p-3">
                                    <span className="block text-[11px] font-semibold text-muted-foreground">Notes</span>
                                    <p className="mt-0.5 text-foreground">{viewTransfer.notes}</p>
                                </div>
                            )}

                            {modalError && (
                                <div className="flex items-center gap-2 rounded-md border border-destructive/20 bg-destructive/10 p-2.5 text-destructive">
                                    <AlertCircle className="size-4 shrink-0" /><span>{modalError}</span>
                                </div>
                            )}

                            <DialogFooter className="flex flex-wrap items-center justify-between gap-2 border-t pt-3">
                                <div className="flex flex-wrap gap-2">
                                    {getStatus(viewTransfer) === 'draft' && can.dispatch && (
                                        <Button size="sm" disabled={isActing} onClick={() => handleDispatch(viewTransfer.id)} className="gap-1.5 bg-primary text-white hover:bg-primary/90">
                                            <Truck className="size-3.5" />{isActing ? 'Dispatching…' : 'Dispatch Transfer'}
                                        </Button>
                                    )}
                                    {getStatus(viewTransfer) === 'in_transit' && can.receive && (
                                        <Button size="sm" disabled={isActing} onClick={openReceiveModal} className="gap-1.5 bg-emerald-600 text-white hover:bg-emerald-700">
                                            <ArrowRight className="size-3.5" />{isActing ? 'Processing…' : 'Receive Transfer'}
                                        </Button>
                                    )}
                                </div>
                                <Button type="button" variant="outline" size="sm" onClick={() => setIsViewOpen(false)}>Close</Button>
                            </DialogFooter>
                        </div>
                    )}
                </DialogContent>
            </Dialog>

            {/* ── Receive Quantities Modal ──────────────────────────────────── */}
            <Dialog open={isReceiveOpen} onOpenChange={setIsReceiveOpen}>
                <DialogContent className="sm:max-w-lg">
                    <DialogHeader>
                        <DialogTitle className="flex items-center gap-2">
                            <ArrowRight className="size-5 text-emerald-600" /> Receive Transfer
                        </DialogTitle>
                        <DialogDescription>
                            Confirm received quantities. These will be added to <strong>{viewTransfer?.toWarehouse?.name}</strong>.
                        </DialogDescription>
                    </DialogHeader>
                    <div className="space-y-3 py-2">
                        {receiveLines.map((rl, idx) => (
                            <div key={rl.line_id} className="flex items-center gap-3 rounded-lg border border-border bg-card p-3">
                                <div className="min-w-0 flex-1">
                                    <span className="block text-sm font-semibold text-foreground">{rl.item_name}</span>
                                    <span className="text-xs text-muted-foreground">Sent: {rl.sent} pcs</span>
                                </div>
                                <div className="flex flex-col items-end gap-1">
                                    <label className="text-[11px] text-muted-foreground">Received qty</label>
                                    <input
                                        type="number"
                                        min="0"
                                        max={rl.sent}
                                        step="0.0001"
                                        value={rl.quantity_received}
                                        onChange={(e) => {
                                            const next = [...receiveLines];
                                            next[idx] = { ...next[idx], quantity_received: e.target.value };
                                            setReceiveLines(next);
                                        }}
                                        className="w-24 rounded-md border border-input bg-background px-2 py-1.5 text-right text-sm font-mono focus:border-primary focus:outline-none"
                                    />
                                </div>
                            </div>
                        ))}
                        {modalError && (
                            <div className="flex items-center gap-2 rounded-md border border-destructive/20 bg-destructive/10 p-2.5 text-xs text-destructive">
                                <AlertCircle className="size-4 shrink-0" /><span>{modalError}</span>
                            </div>
                        )}
                    </div>
                    <DialogFooter className="gap-2">
                        <Button variant="outline" size="sm" onClick={() => setIsReceiveOpen(false)}>Cancel</Button>
                        <Button size="sm" disabled={isReceiving} onClick={handleReceive} className="gap-1.5 bg-emerald-600 text-white hover:bg-emerald-700">
                            <ArrowRight className="size-3.5" />{isReceiving ? 'Receiving…' : 'Confirm Receipt'}
                        </Button>
                    </DialogFooter>
                </DialogContent>
            </Dialog>

            {/* ── Create Transfer Modal ─────────────────────────────────────── */}
            <Dialog open={isCreateOpen} onOpenChange={setIsCreateOpen}>
                <DialogContent className="sm:max-w-lg max-h-[85vh] overflow-y-auto">
                    <DialogHeader>
                        <DialogTitle className="flex items-center gap-2">
                            <Share2 className="size-5 text-[#0057C6]" /> New Stock Transfer
                        </DialogTitle>
                        <DialogDescription>
                            Create a draft transfer. Dispatch it later to deduct from the source warehouse.
                        </DialogDescription>
                    </DialogHeader>
                    <form onSubmit={handleCreateTransfer} className="space-y-4 py-2">
                        <div className="grid grid-cols-2 gap-4">
                            <div className="space-y-1">
                                <label className="text-xs font-semibold text-foreground">From (Source) <span className="text-destructive">*</span></label>
                                <select value={fromWarehouseId} onChange={(e) => setFromWarehouseId(e.target.value)}
                                    className="w-full rounded-md border border-input bg-background px-3 py-1.5 text-sm focus:border-primary focus:outline-none">
                                    {warehouses.map((w) => <option key={w.id} value={w.id}>{w.name} ({w.code})</option>)}
                                </select>
                            </div>
                            <div className="space-y-1">
                                <label className="text-xs font-semibold text-foreground">To (Destination) <span className="text-destructive">*</span></label>
                                <select value={toWarehouseId} onChange={(e) => setToWarehouseId(e.target.value)}
                                    className="w-full rounded-md border border-input bg-background px-3 py-1.5 text-sm focus:border-primary focus:outline-none">
                                    {warehouses.filter((w) => String(w.id) !== String(fromWarehouseId)).map((w) => (
                                        <option key={w.id} value={w.id}>{w.name} ({w.code})</option>
                                    ))}
                                </select>
                            </div>
                        </div>

                        <div className="space-y-2 border-t pt-3">
                            <div className="flex items-center justify-between">
                                <label className="text-xs font-bold uppercase tracking-wider text-muted-foreground">Items to Transfer</label>
                                <button type="button" onClick={addLine} className="text-xs font-semibold text-[#0057C6] hover:underline">+ Add Item</button>
                            </div>
                            <div className="max-h-52 space-y-2 overflow-y-auto pr-1">
                                {lines.map((line, idx) => (
                                    <div key={idx} className="flex items-center gap-2 rounded-lg border border-border bg-card p-2">
                                        <div className="min-w-0 flex-1">
                                            <select value={line.item_id} onChange={(e) => updateLine(idx, 'item_id', Number(e.target.value))}
                                                className="w-full rounded border border-input bg-background px-2 py-1 text-xs focus:border-primary focus:outline-none">
                                                {items.map((i) => <option key={i.id} value={i.id}>{i.name} ({i.sku})</option>)}
                                            </select>
                                        </div>
                                        <div className="w-24">
                                            <input type="number" min="1" placeholder="Qty" value={line.quantity_sent}
                                                onChange={(e) => updateLine(idx, 'quantity_sent', e.target.value)}
                                                className="w-full rounded border border-input bg-background px-2 py-1 text-right text-xs font-mono focus:border-primary focus:outline-none" />
                                        </div>
                                        <button type="button" onClick={() => removeLine(idx)} className="px-1 text-xs text-destructive">
                                            <X className="size-3.5" />
                                        </button>
                                    </div>
                                ))}
                            </div>
                        </div>

                        <div className="space-y-1">
                            <label className="text-xs font-semibold text-foreground">Notes</label>
                            <textarea rows={2} placeholder="Carrier, vehicle, driver, or reason for transfer…" value={notes} onChange={(e) => setNotes(e.target.value)}
                                className="w-full resize-none rounded-md border border-input bg-background px-3 py-1.5 text-sm focus:border-primary focus:outline-none" />
                        </div>

                        <DialogFooter className="border-t pt-2">
                            <Button type="button" variant="outline" onClick={() => setIsCreateOpen(false)}>Cancel</Button>
                            <Button type="submit" disabled={isSubmitting} className="bg-[#0057C6] hover:bg-[#0046A0] text-white">
                                {isSubmitting ? 'Saving…' : 'Save Draft'}
                            </Button>
                        </DialogFooter>
                    </form>
                </DialogContent>
            </Dialog>
        </AccessShell>
    );
}
