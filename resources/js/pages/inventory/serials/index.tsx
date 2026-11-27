import React, { useState, useEffect } from 'react';
import { usePage, Head } from '@inertiajs/react';
import { Hash, RefreshCw, AlertTriangle, Clock, Eye, Layers, UserCheck, RotateCcw, Trash2, CheckCircle2, AlertCircle } from 'lucide-react';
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

type Item = { id: number; sku: string; name: string };
type Warehouse = { id: number; code: string; name: string };

type SerialDetail = {
    id: number;
    serial_no: string;
    status: string | { value?: string };
    created_at?: string | null;
    item?: { id: number; sku: string; name: string; category?: { name: string } };
    warehouse?: { id: number; code: string; name: string };
    holder?: { id: number; name?: string; title?: string };
    holder_type?: string | null;
    holder_id?: number | null;
};

type BatchDetail = {
    id: number;
    batch_no: string;
    expires_at?: string | null;
    manufacturing_date?: string | null;
    manufacturer?: string | null;
    item?: { id: number; sku: string; name: string; unit?: { symbol: string } };
    stock_levels?: Array<{
        quantity_on_hand: number;
        warehouse?: { id: number; code: string; name: string };
        location?: { id: number; code: string; name: string };
    }>;
};

type PageProps = {
    items: Item[];
    warehouses: Warehouse[];
    can: {
        manage: boolean;
    };
};

const serialColumns: YajraColumn[] = [
    { data: 'serial_info', title: 'Serial Number & Item' },
    { data: 'warehouse_name', title: 'Warehouse' },
    { data: 'holder_info', title: 'Current Holder' },
    { data: 'status_badge', title: 'Status' },
    { data: 'actions', title: 'Actions', orderable: false, searchable: false, className: 'text-right' },
];

const batchColumns: YajraColumn[] = [
    { data: 'batch_info', title: 'Batch # & Item' },
    { data: 'expires_at', title: 'Shelf Life / Expiry' },
    { data: 'total_stock', title: 'Stock On Hand', className: 'text-right font-mono' },
    { data: 'actions', title: 'Actions', orderable: false, searchable: false, className: 'text-right' },
];

export default function SerialsAndBatchesIndex() {
    const { items, warehouses, can } = usePage<PageProps>().props;
    const [activeTab, setActiveTab] = useState<'serials' | 'batches'>('serials');
    const [reloadKey, setReloadKey] = useState(0);

    // Expiry metrics state
    const [expiringCount, setExpiringCount] = useState<number>(0);
    const [expiredCount, setExpiredCount] = useState<number>(0);

    // Messages
    const [statusMessage, setStatusMessage] = useState<string | null>(null);
    const [errorMessage, setErrorMessage] = useState<string | null>(null);

    // View Serial State
    const [viewSerial, setViewSerial] = useState<SerialDetail | null>(null);
    const [isViewSerialOpen, setIsViewSerialOpen] = useState(false);

    // View Batch State
    const [viewBatch, setViewBatch] = useState<BatchDetail | null>(null);
    const [isViewBatchOpen, setIsViewBatchOpen] = useState(false);

    // Assign Dialog State
    const [assignTarget, setAssignTarget] = useState<{ id: number; serial_no: string } | null>(null);
    const [holderId, setHolderId] = useState('1');
    const [holderType, setHolderType] = useState('App\\Models\\User');
    const [isSubmitting, setIsSubmitting] = useState(false);

    // Fetch batch expiry metrics
    useEffect(() => {
        fetch('/inventory/batches/expiring?days=30', {
            headers: { Accept: 'application/json' },
        })
            .then((r) => r.json())
            .then((data) => setExpiringCount(data.expiring_count ?? 0))
            .catch(() => { });

        fetch('/inventory/batches/expired', {
            headers: { Accept: 'application/json' },
        })
            .then((r) => r.json())
            .then((data) => setExpiredCount(data.expired_count ?? 0))
            .catch(() => { });
    }, [reloadKey]);

    const openViewSerialModal = (id: number) => {
        setStatusMessage(null);
        setErrorMessage(null);

        fetch(`/inventory/serials/${id}`, {
            headers: { Accept: 'application/json', 'X-Requested-With': 'XMLHttpRequest' },
        })
            .then(async (res) => {
                if (!res.ok) throw new Error('Failed to load serial details');
                return res.json();
            })
            .then((data) => {
                setViewSerial(data.serial);
                setIsViewSerialOpen(true);
            })
            .catch((err) => {
                setErrorMessage(err.message || 'Failed to load serial details');
            });
    };

    const openViewBatchModal = (id: number) => {
        setStatusMessage(null);
        setErrorMessage(null);

        fetch(`/inventory/batches/${id}`, {
            headers: { Accept: 'application/json', 'X-Requested-With': 'XMLHttpRequest' },
        })
            .then(async (res) => {
                if (!res.ok) throw new Error('Failed to load batch details');
                return res.json();
            })
            .then((data) => {
                setViewBatch(data.batch);
                setIsViewBatchOpen(true);
            })
            .catch((err) => {
                setErrorMessage(err.message || 'Failed to load batch details');
            });
    };

    const handleReturnSerial = (id: number) => {
        if (!confirm('Return this serialized unit back into available warehouse stock?')) {
            return;
        }

        setStatusMessage(null);
        setErrorMessage(null);
        const csrfToken = document.querySelector('meta[name="csrf-token"]')?.getAttribute('content') || '';

        fetch(`/inventory/serials/${id}/return`, {
            method: 'POST',
            headers: { Accept: 'application/json', 'X-CSRF-TOKEN': csrfToken },
        })
            .then(async (res) => {
                const data = await res.json();
                if (!res.ok) throw new Error(data.message || 'Return failed');
                return data;
            })
            .then((data) => {
                setStatusMessage(data.message || 'Serial unit returned to stock.');
                setReloadKey((prev) => prev + 1);
            })
            .catch((err) => {
                setErrorMessage(err.message);
            });
    };

    const handleDisposeSerial = (id: number) => {
        if (!confirm('Mark this serialized unit as disposed / decommissioned?')) {
            return;
        }

        setStatusMessage(null);
        setErrorMessage(null);
        const csrfToken = document.querySelector('meta[name="csrf-token"]')?.getAttribute('content') || '';

        fetch(`/inventory/serials/${id}/dispose`, {
            method: 'POST',
            headers: { Accept: 'application/json', 'X-CSRF-TOKEN': csrfToken },
        })
            .then(async (res) => {
                const data = await res.json();
                if (!res.ok) throw new Error(data.message || 'Disposal failed');
                return data;
            })
            .then((data) => {
                setStatusMessage(data.message || 'Serial unit marked as disposed.');
                setReloadKey((prev) => prev + 1);
            })
            .catch((err) => {
                setErrorMessage(err.message);
            });
    };

    const handleSerialAction = (action: string, dataset: DOMStringMap) => {
        const id = Number(dataset.id);
        if (!id) return;

        if (action === 'view') {
            openViewSerialModal(id);
        } else if (action === 'assign') {
            setAssignTarget({ id, serial_no: dataset.serial || '' });
        } else if (action === 'return') {
            handleReturnSerial(id);
        } else if (action === 'dispose') {
            handleDisposeSerial(id);
        }
    };

    const handleBatchAction = (action: string, dataset: DOMStringMap) => {
        const id = Number(dataset.id);
        if (!id) return;

        if (action === 'view-batch') {
            openViewBatchModal(id);
        }
    };

    const handleAssign = (e: React.FormEvent) => {
        e.preventDefault();
        if (!assignTarget) return;

        setIsSubmitting(true);
        setStatusMessage(null);
        setErrorMessage(null);
        const csrfToken = document.querySelector('meta[name="csrf-token"]')?.getAttribute('content') || '';

        fetch(`/inventory/serials/${assignTarget.id}/assign`, {
            method: 'POST',
            headers: {
                'Content-Type': 'application/json',
                Accept: 'application/json',
                'X-Requested-With': 'XMLHttpRequest',
                'X-CSRF-TOKEN': csrfToken,
            },
            body: JSON.stringify({
                holder_type: holderType,
                holder_id: Number(holderId),
            }),
        })
            .then(async (res) => {
                const data = await res.json();
                if (!res.ok) throw new Error(data.message || 'Assignment failed.');
                return data;
            })
            .then((data) => {
                setAssignTarget(null);
                setStatusMessage(data.message || 'Serial unit assigned successfully.');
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
            title="Serial Numbers & Batch Expiry"
            description="Track individually serialized physical units and monitor shelf life with FEFO (First-Expiry-First-Out) batch control."
            breadcrumbs={[{ label: 'Inventory' }, { label: 'Serials & Batches' }]}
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
                </div>
            }
        >
            <Head title="Serials & Batches - Inventory" />

            {/* Batch Expiry Alerts / Summary Cards */}
            <div className="grid grid-cols-1 md:grid-cols-2 gap-4 mb-6">
                <div className="flex items-center justify-between p-4 rounded-xl border border-amber-200 bg-amber-50/50 dark:bg-amber-950/20">
                    <div className="flex items-center gap-3">
                        <div className="p-2.5 rounded-lg bg-amber-100 text-amber-700 dark:bg-amber-900/50">
                            <Clock className="size-5" />
                        </div>
                        <div>
                            <span className="text-xs font-semibold uppercase tracking-wider text-amber-800 dark:text-amber-300">
                                Expiring Batches (Next 30 Days)
                            </span>
                            <p className="text-2xl font-bold text-amber-950 dark:text-amber-100">{expiringCount}</p>
                        </div>
                    </div>
                    <span className="text-xs text-amber-700 bg-amber-100/80 px-2.5 py-1 rounded-full font-medium">
                        FEFO Priority
                    </span>
                </div>

                <div className="flex items-center justify-between p-4 rounded-xl border border-rose-200 bg-rose-50/50 dark:bg-rose-950/20">
                    <div className="flex items-center gap-3">
                        <div className="p-2.5 rounded-lg bg-rose-100 text-rose-700 dark:bg-rose-900/50">
                            <AlertTriangle className="size-5" />
                        </div>
                        <div>
                            <span className="text-xs font-semibold uppercase tracking-wider text-rose-800 dark:text-rose-300">
                                Expired Batches (With Stock)
                            </span>
                            <p className="text-2xl font-bold text-rose-950 dark:text-rose-100">{expiredCount}</p>
                        </div>
                    </div>
                    <span className="text-xs text-rose-700 bg-rose-100/80 px-2.5 py-1 rounded-full font-medium">
                        Disposal / Quarantine
                    </span>
                </div>
            </div>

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

                {/* Sub Tab Switcher: Serials vs Batches */}
                <div className="flex items-center gap-2 border-b border-border pb-3">
                    <button
                        type="button"
                        onClick={() => setActiveTab('serials')}
                        className={`flex items-center gap-2 px-3.5 py-1.5 rounded-lg text-xs font-semibold transition ${activeTab === 'serials'
                                ? 'bg-[#0057C6] text-white shadow-xs'
                                : 'bg-muted/50 text-muted-foreground hover:bg-muted hover:text-foreground'
                            }`}
                    >
                        <Hash className="size-3.5" />
                        Tracked Serial Numbers
                    </button>
                    <button
                        type="button"
                        onClick={() => setActiveTab('batches')}
                        className={`flex items-center gap-2 px-3.5 py-1.5 rounded-lg text-xs font-semibold transition ${activeTab === 'batches'
                                ? 'bg-[#0057C6] text-white shadow-xs'
                                : 'bg-muted/50 text-muted-foreground hover:bg-muted hover:text-foreground'
                            }`}
                    >
                        <Layers className="size-3.5" />
                        Batch Numbers & Shelf Life
                    </button>
                </div>

                {/* Serials Table */}
                {activeTab === 'serials' && (
                    <YajraTable
                        ajaxUrl="/inventory/serials/data"
                        columns={serialColumns}
                        order={[0, 'desc']}
                        pageLength={20}
                        reloadKey={reloadKey}
                        searchPlaceholder="Search by serial number..."
                        onAction={handleSerialAction}
                    />
                )}

                {/* Batches Table */}
                {activeTab === 'batches' && (
                    <YajraTable
                        ajaxUrl="/inventory/batches/data"
                        columns={batchColumns}
                        order={[0, 'desc']}
                        pageLength={20}
                        reloadKey={reloadKey}
                        searchPlaceholder="Search by batch number..."
                        onAction={handleBatchAction}
                    />
                )}
            </div>

            {/* View Serial Details Modal */}
            <Dialog open={isViewSerialOpen} onOpenChange={setIsViewSerialOpen}>
                <DialogContent className="sm:max-w-md">
                    <DialogHeader>
                        <DialogTitle className="flex items-center gap-2">
                            <Eye className="size-5 text-[#0057C6]" />
                            Serial Unit [{viewSerial?.serial_no}]
                        </DialogTitle>
                        <DialogDescription>Individual asset tracking and custodian allocation.</DialogDescription>
                    </DialogHeader>

                    {viewSerial && (
                        <div className="space-y-3 py-1 text-xs">
                            <div className="p-3 rounded-lg border border-border bg-card space-y-2">
                                <div>
                                    <span className="text-muted-foreground block text-[11px]">Associated Item</span>
                                    <span className="font-semibold text-foreground text-sm block">
                                        {viewSerial.item?.name}
                                    </span>
                                    <span className="font-mono text-muted-foreground">{viewSerial.item?.sku}</span>
                                </div>
                                <div className="grid grid-cols-2 gap-2 pt-2 border-t">
                                    <div>
                                        <span className="text-muted-foreground block text-[11px]">Warehouse</span>
                                        <span className="font-semibold text-foreground">
                                            {viewSerial.warehouse?.name}
                                        </span>
                                    </div>
                                    <div>
                                        <span className="text-muted-foreground block text-[11px]">Status</span>
                                        <span className="font-semibold text-foreground capitalize">
                                            {typeof viewSerial.status === 'object'
                                                ? viewSerial.status?.value || 'in_stock'
                                                : viewSerial.status}
                                        </span>
                                    </div>
                                </div>
                                <div className="pt-2 border-t">
                                    <span className="text-muted-foreground block text-[11px]">Current Custodian</span>
                                    <span className="font-semibold text-foreground">
                                        {viewSerial.holder?.name || viewSerial.holder?.title || 'None (In Warehouse)'}
                                    </span>
                                </div>
                            </div>

                            <DialogFooter className="pt-2 border-t">
                                <Button type="button" variant="outline" onClick={() => setIsViewSerialOpen(false)}>
                                    Close
                                </Button>
                            </DialogFooter>
                        </div>
                    )}
                </DialogContent>
            </Dialog>

            {/* View Batch Details Modal */}
            <Dialog open={isViewBatchOpen} onOpenChange={setIsViewBatchOpen}>
                <DialogContent className="sm:max-w-md">
                    <DialogHeader>
                        <DialogTitle className="flex items-center gap-2">
                            <Eye className="size-5 text-[#0057C6]" />
                            Batch Lot [{viewBatch?.batch_no}]
                        </DialogTitle>
                        <DialogDescription>Manufacturing, expiration, and multi-location balances.</DialogDescription>
                    </DialogHeader>

                    {viewBatch && (
                        <div className="space-y-3 py-1 text-xs">
                            <div className="p-3 rounded-lg border border-border bg-card space-y-2">
                                <div>
                                    <span className="text-muted-foreground block text-[11px]">Item</span>
                                    <span className="font-semibold text-foreground text-sm block">
                                        {viewBatch.item?.name}
                                    </span>
                                    <span className="font-mono text-muted-foreground">{viewBatch.item?.sku}</span>
                                </div>
                                <div className="grid grid-cols-2 gap-2 pt-2 border-t">
                                    <div>
                                        <span className="text-muted-foreground block text-[11px]">Expiration Date</span>
                                        <span className="font-semibold text-foreground font-mono">
                                            {viewBatch.expires_at ?? 'No Expiration'}
                                        </span>
                                    </div>
                                    <div>
                                        <span className="text-muted-foreground block text-[11px]">Manufacturer</span>
                                        <span className="font-semibold text-foreground">
                                            {viewBatch.manufacturer || '—'}
                                        </span>
                                    </div>
                                </div>
                            </div>

                            {/* Stock by Warehouse */}
                            <div className="space-y-1">
                                <span className="font-semibold text-[11px] uppercase tracking-wider text-muted-foreground">
                                    Stock by Location
                                </span>
                                <div className="rounded-lg border border-border divide-y divide-border">
                                    {viewBatch.stock_levels?.map((sl, idx) => (
                                        <div key={idx} className="flex items-center justify-between p-2">
                                            <span>{sl.warehouse?.name}</span>
                                            <span className="font-mono font-bold">
                                                {sl.quantity_on_hand} {viewBatch.item?.unit?.symbol ?? 'pcs'}
                                            </span>
                                        </div>
                                    ))}
                                    {(!viewBatch.stock_levels || viewBatch.stock_levels.length === 0) && (
                                        <div className="p-2 text-muted-foreground text-center">
                                            No active stock on hand.
                                        </div>
                                    )}
                                </div>
                            </div>

                            <DialogFooter className="pt-2 border-t">
                                <Button type="button" variant="outline" onClick={() => setIsViewBatchOpen(false)}>
                                    Close
                                </Button>
                            </DialogFooter>
                        </div>
                    )}
                </DialogContent>
            </Dialog>

            {/* Assign Serial Unit Modal */}
            <Dialog open={!!assignTarget} onOpenChange={(open) => !open && setAssignTarget(null)}>
                <DialogContent className="sm:max-w-md">
                    <DialogHeader>
                        <DialogTitle className="flex items-center gap-2">
                            <Hash className="size-5 text-[#0057C6]" />
                            Assign Serial Unit [{assignTarget?.serial_no}]
                        </DialogTitle>
                        <DialogDescription>
                            Assign this individual serialized unit to an employee, user, or active project.
                        </DialogDescription>
                    </DialogHeader>

                    <form onSubmit={handleAssign} className="space-y-4 py-2">
                        <div className="space-y-1">
                            <label className="text-xs font-semibold text-foreground">Holder Model Type</label>
                            <select
                                value={holderType}
                                onChange={(e) => setHolderType(e.target.value)}
                                className="w-full rounded-md border border-input bg-background px-3 py-1.5 text-sm focus:border-primary focus:outline-none"
                            >
                                <option value="App\Models\User">System User / Employee</option>
                                <option value="App\Models\Project">Project Allocation</option>
                            </select>
                        </div>

                        <div className="space-y-1">
                            <label className="text-xs font-semibold text-foreground">Holder ID / User ID</label>
                            <input
                                type="number"
                                required
                                value={holderId}
                                onChange={(e) => setHolderId(e.target.value)}
                                className="w-full rounded-md border border-input bg-background px-3 py-1.5 text-sm font-mono focus:border-primary focus:outline-none"
                            />
                        </div>

                        <DialogFooter className="pt-2 border-t">
                            <Button type="button" variant="outline" onClick={() => setAssignTarget(null)}>
                                Cancel
                            </Button>
                            <Button
                                type="submit"
                                disabled={isSubmitting}
                                className="bg-[#0057C6] hover:bg-[#0046A0] text-white"
                            >
                                {isSubmitting ? 'Assigning...' : 'Confirm Assignment'}
                            </Button>
                        </DialogFooter>
                    </form>
                </DialogContent>
            </Dialog>
        </AccessShell>
    );
}
