import React, { useState } from 'react';
import { usePage, Head } from '@inertiajs/react';
import { ClipboardCheck, Plus, RefreshCw, Eye, CheckCircle2, AlertCircle, Check } from 'lucide-react';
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

type StocktakeDetail = {
    id: number;
    count_number: string;
    status: string | { value?: string };
    scope: string;
    notes?: string | null;
    warehouse?: { id: number; code: string; name: string };
    creator?: { id: number; name: string; email: string };
    approver?: { id: number; name: string; email: string };
    lines?: Array<{
        id: number;
        item_id: number;
        snapshot_quantity: number;
        counted_quantity?: number | null;
        variance?: number | null;
        item?: { id: number; sku: string; name: string; unit?: { name: string; symbol: string } };
    }>;
};

type PageProps = {
    warehouses: Warehouse[];
    can: {
        create: boolean;
        record: boolean;
        approve: boolean;
    };
};

const columns: YajraColumn[] = [
    { data: 'count_details', title: 'Count #' },
    { data: 'warehouse_name', title: 'Warehouse' },
    { data: 'scope_badge', title: 'Scope' },
    { data: 'lines_badge', title: 'Count Lines' },
    { data: 'status_badge', title: 'Status' },
    { data: 'actions', title: 'Actions', orderable: false, searchable: false, className: 'text-right' },
];

export default function StocktakesIndex() {
    const { warehouses, can } = usePage<PageProps>().props;
    const [reloadKey, setReloadKey] = useState(0);
    const [isCreateOpen, setIsCreateOpen] = useState(false);
    const [isSubmitting, setIsSubmitting] = useState(false);
    const [statusMessage, setStatusMessage] = useState<string | null>(null);
    const [errorMessage, setErrorMessage] = useState<string | null>(null);

    // View / Count Modal State
    const [isViewOpen, setIsViewOpen] = useState(false);
    const [viewStocktake, setViewStocktake] = useState<StocktakeDetail | null>(null);
    const [countInputs, setCountInputs] = useState<Record<number, string>>({});
    const [isSavingCounts, setIsSavingCounts] = useState(false);
    const [isApproving, setIsApproving] = useState(false);

    // Form State
    const [warehouseId, setWarehouseId] = useState(warehouses[0]?.id || '');
    const [scope, setScope] = useState<'full' | 'partial'>('full');
    const [notes, setNotes] = useState('');

    const openViewModal = (id: number) => {
        setStatusMessage(null);
        setErrorMessage(null);

        fetch(`/inventory/stocktakes/${id}`, {
            headers: { Accept: 'application/json', 'X-Requested-With': 'XMLHttpRequest' },
        })
            .then(async (res) => {
                if (!res.ok) throw new Error('Failed to load count details');
                return res.json();
            })
            .then((data) => {
                const stocktake: StocktakeDetail = data.stocktake;
                setViewStocktake(stocktake);
                const initialCounts: Record<number, string> = {};
                stocktake.lines?.forEach((l) => {
                    initialCounts[l.id] = String(l.counted_quantity ?? l.snapshot_quantity ?? 0);
                });
                setCountInputs(initialCounts);
                setIsViewOpen(true);
            })
            .catch((err) => {
                setErrorMessage(err.message || 'Failed to load details');
            });
    };

    const handleSaveCounts = (e: React.FormEvent) => {
        e.preventDefault();
        if (!viewStocktake) return;

        setIsSavingCounts(true);
        setStatusMessage(null);
        setErrorMessage(null);

        const csrfToken = document.querySelector('meta[name="csrf-token"]')?.getAttribute('content') || '';

        const payload = {
            counts: Object.entries(countInputs).map(([lineId, qty]) => ({
                line_id: Number(lineId),
                counted_quantity: Number(qty),
            })),
        };

        fetch(`/inventory/stocktakes/${viewStocktake.id}/counts`, {
            method: 'POST',
            headers: {
                'Content-Type': 'application/json',
                Accept: 'application/json',
                'X-Requested-With': 'XMLHttpRequest',
                'X-CSRF-TOKEN': csrfToken,
            },
            body: JSON.stringify(payload),
        })
            .then(async (res) => {
                const data = await res.json();
                if (!res.ok) throw new Error(data.message || 'Failed to record counts');
                return data;
            })
            .then((data) => {
                setStatusMessage(data.message || 'Physical counts saved successfully.');
                openViewModal(viewStocktake.id);
                setReloadKey((prev) => prev + 1);
            })
            .catch((err) => {
                setErrorMessage(err.message || 'Failed to save counts');
            })
            .finally(() => {
                setIsSavingCounts(false);
            });
    };

    const handleApproveStocktake = (id: number) => {
        if (!confirm('Approve this stocktake and post reconciliation adjustments to the ledger?')) {
            return;
        }

        setIsApproving(true);
        setStatusMessage(null);
        setErrorMessage(null);

        const csrfToken = document.querySelector('meta[name="csrf-token"]')?.getAttribute('content') || '';

        fetch(`/inventory/stocktakes/${id}/approve`, {
            method: 'POST',
            headers: {
                Accept: 'application/json',
                'X-Requested-With': 'XMLHttpRequest',
                'X-CSRF-TOKEN': csrfToken,
            },
        })
            .then(async (res) => {
                const data = await res.json();
                if (!res.ok) throw new Error(data.message || 'Failed to approve stocktake');
                return data;
            })
            .then((data) => {
                setStatusMessage(data.message || 'Stocktake approved and adjustments posted.');
                setIsViewOpen(false);
                setReloadKey((prev) => prev + 1);
            })
            .catch((err) => {
                setErrorMessage(err.message || 'Failed to approve stocktake');
            })
            .finally(() => {
                setIsApproving(false);
            });
    };

    const handleAction = (action: string, dataset: DOMStringMap) => {
        const id = Number(dataset.id);
        if (!id) return;

        if (action === 'view') {
            openViewModal(id);
        } else if (action === 'approve') {
            handleApproveStocktake(id);
        }
    };

    const handleCreateStocktake = (e: React.FormEvent) => {
        e.preventDefault();
        setIsSubmitting(true);
        setStatusMessage(null);
        setErrorMessage(null);

        const csrfToken = document.querySelector('meta[name="csrf-token"]')?.getAttribute('content') || '';

        fetch('/inventory/stocktakes', {
            method: 'POST',
            headers: {
                'Content-Type': 'application/json',
                Accept: 'application/json',
                'X-Requested-With': 'XMLHttpRequest',
                'X-CSRF-TOKEN': csrfToken,
            },
            body: JSON.stringify({
                warehouse_id: Number(warehouseId),
                scope,
                notes,
            }),
        })
            .then(async (res) => {
                const data = await res.json();
                if (!res.ok) throw new Error(data.message || 'Failed to initiate stocktake');
                return data;
            })
            .then((data) => {
                setIsCreateOpen(false);
                setStatusMessage(data.message || 'Inventory stocktake initiated.');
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
            title="Physical Stocktakes"
            description="Perform physical count audits, reconcile book balances against shelf stock, and record adjustment entries."
            breadcrumbs={[{ label: 'Inventory' }, { label: 'Stocktakes' }]}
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
                            Initiate Stocktake
                        </Button>
                    )}
                </div>
            }
        >
            <Head title="Physical Stocktakes - Inventory" />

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
                    ajaxUrl="/inventory/stocktakes/data"
                    columns={columns}
                    order={[0, 'desc']}
                    pageLength={20}
                    reloadKey={reloadKey}
                    searchPlaceholder="Search count sheet numbers..."
                    onAction={handleAction}
                />
            </div>

            {/* View / Count Entry Modal */}
            <Dialog open={isViewOpen} onOpenChange={setIsViewOpen}>
                <DialogContent className="sm:max-w-2xl max-h-[90vh] overflow-y-auto">
                    <DialogHeader>
                        <DialogTitle className="flex items-center gap-2">
                            <Eye className="size-5 text-[#0057C6]" />
                            Stocktake Count Sheet [{viewStocktake?.count_number}]
                        </DialogTitle>
                        <DialogDescription>
                            Enter physical shelf counts and compare with system balance before ledger approval.
                        </DialogDescription>
                    </DialogHeader>

                    {viewStocktake && (
                        <form onSubmit={handleSaveCounts} className="space-y-4 py-2 text-xs">
                            <div className="grid grid-cols-2 sm:grid-cols-3 gap-3">
                                <div className="p-2.5 rounded-lg border border-border bg-card">
                                    <span className="text-muted-foreground block text-[11px]">Warehouse</span>
                                    <span className="font-semibold text-foreground">
                                        {viewStocktake.warehouse?.name} ({viewStocktake.warehouse?.code})
                                    </span>
                                </div>
                                <div className="p-2.5 rounded-lg border border-border bg-card">
                                    <span className="text-muted-foreground block text-[11px]">Scope</span>
                                    <span className="font-semibold text-foreground capitalize">
                                        {viewStocktake.scope} Count
                                    </span>
                                </div>
                                <div className="p-2.5 rounded-lg border border-border bg-card">
                                    <span className="text-muted-foreground block text-[11px]">Status</span>
                                    <span className="font-semibold text-foreground capitalize">
                                        {typeof viewStocktake.status === 'object'
                                            ? viewStocktake.status?.value || 'draft'
                                            : viewStocktake.status}
                                    </span>
                                </div>
                            </div>

                            {/* Lines Count Sheet Table */}
                            <div className="rounded-lg border border-border overflow-hidden">
                                <table className="w-full text-left">
                                    <thead className="bg-muted/50 border-b border-border text-[11px] text-muted-foreground">
                                        <tr>
                                            <th className="p-2.5">Item & SKU</th>
                                            <th className="p-2.5 text-right">System Balance</th>
                                            <th className="p-2.5 text-right w-32">Physical Count</th>
                                            <th className="p-2.5 text-right">Variance</th>
                                        </tr>
                                    </thead>
                                    <tbody className="divide-y divide-border">
                                        {viewStocktake.lines?.map((line) => {
                                            const counted = Number(countInputs[line.id] ?? line.snapshot_quantity ?? 0);
                                            const variance = counted - Number(line.snapshot_quantity);
                                            const isApproved =
                                                (typeof viewStocktake.status === 'object'
                                                    ? viewStocktake.status?.value
                                                    : viewStocktake.status) === 'approved';

                                            return (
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
                                                        {line.snapshot_quantity} {line.item?.unit?.symbol ?? 'pcs'}
                                                    </td>
                                                    <td className="p-2.5 text-right">
                                                        {isApproved ? (
                                                            <span className="font-mono font-semibold">
                                                                {line.counted_quantity}
                                                            </span>
                                                        ) : (
                                                            <input
                                                                type="number"
                                                                step="1"
                                                                value={countInputs[line.id] ?? ''}
                                                                onChange={(e) =>
                                                                    setCountInputs({
                                                                        ...countInputs,
                                                                        [line.id]: e.target.value,
                                                                    })
                                                                }
                                                                className="w-24 rounded border border-input bg-background px-2 py-1 text-right font-mono text-xs focus:border-primary focus:outline-none"
                                                            />
                                                        )}
                                                    </td>
                                                    <td className="p-2.5 text-right font-mono font-semibold">
                                                        {variance === 0 ? (
                                                            <span className="text-muted-foreground">0</span>
                                                        ) : variance > 0 ? (
                                                            <span className="text-emerald-600">+{variance}</span>
                                                        ) : (
                                                            <span className="text-rose-600">{variance}</span>
                                                        )}
                                                    </td>
                                                </tr>
                                            );
                                        })}
                                    </tbody>
                                </table>
                            </div>

                            <DialogFooter className="pt-2 border-t flex justify-between sm:justify-between items-center">
                                {(typeof viewStocktake.status === 'object'
                                    ? viewStocktake.status?.value
                                    : viewStocktake.status) !== 'approved' && (
                                        <div className="flex items-center gap-2">
                                            <Button
                                                type="submit"
                                                disabled={isSavingCounts}
                                                className="bg-[#0057C6] hover:bg-[#0046A0] text-white"
                                            >
                                                {isSavingCounts ? 'Saving...' : 'Save Physical Counts'}
                                            </Button>

                                            <Button
                                                type="button"
                                                disabled={isApproving}
                                                onClick={() => handleApproveStocktake(viewStocktake.id)}
                                                className="bg-emerald-600 hover:bg-emerald-700 text-white gap-1.5"
                                            >
                                                <Check className="size-3.5" />
                                                {isApproving ? 'Approving...' : 'Approve & Adjust Ledger'}
                                            </Button>
                                        </div>
                                    )}

                                <Button type="button" variant="outline" onClick={() => setIsViewOpen(false)}>
                                    Close
                                </Button>
                            </DialogFooter>
                        </form>
                    )}
                </DialogContent>
            </Dialog>

            {/* Initiate Stocktake Dialog */}
            <Dialog open={isCreateOpen} onOpenChange={setIsCreateOpen}>
                <DialogContent className="sm:max-w-[550px]">
                    <DialogHeader>
                        <DialogTitle className="flex items-center gap-2">
                            <ClipboardCheck className="size-5 text-[#0057C6]" />
                            Initiate Inventory Stocktake
                        </DialogTitle>
                        <DialogDescription>
                            Takes an immediate snapshot of current stock levels across warehouse bins to establish expected quantities.
                        </DialogDescription>
                    </DialogHeader>

                    <form onSubmit={handleCreateStocktake} className="space-y-4 py-2">
                        <div className="space-y-1">
                            <label className="text-xs font-semibold text-foreground">Audit Warehouse</label>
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
                            <label className="text-xs font-semibold text-foreground">Counting Scope</label>
                            <select
                                value={scope}
                                onChange={(e) => setScope(e.target.value as 'full' | 'partial')}
                                className="w-full rounded-md border border-input bg-background px-3 py-1.5 text-sm focus:border-primary focus:outline-none"
                            >
                                <option value="full">Full Warehouse Audit (All catalog lines)</option>
                                <option value="partial">Partial / Cycle Count</option>
                            </select>
                        </div>

                        <div className="space-y-1">
                            <label className="text-xs font-semibold text-foreground">Audit Notes / Reason</label>
                            <textarea
                                rows={2}
                                placeholder="Quarterly audit, fiscal year-end verification, or periodic cycle..."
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
                                {isSubmitting ? 'Taking Snapshot...' : 'Initiate Stocktake'}
                            </Button>
                        </DialogFooter>
                    </form>
                </DialogContent>
            </Dialog>
        </AccessShell>
    );
}
