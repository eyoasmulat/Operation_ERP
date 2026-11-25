import { useState } from 'react';
import { usePage } from '@inertiajs/react';
import { Plus, ClipboardCheck, RefreshCw } from 'lucide-react';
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
    { data: 'actions', title: 'Actions', orderable: false, searchable: false },
];

export default function StocktakesIndex() {
    const { warehouses, can } = usePage<PageProps>().props;
    const [reloadKey, setReloadKey] = useState(0);
    const [isCreateOpen, setIsCreateOpen] = useState(false);
    const [isSubmitting, setIsSubmitting] = useState(false);
    const [statusMessage, setStatusMessage] = useState<string | null>(null);

    // Form State
    const [warehouseId, setWarehouseId] = useState(warehouses[0]?.id || '');
    const [scope, setScope] = useState<'full' | 'partial'>('full');
    const [notes, setNotes] = useState('');

    const handleCreateStocktake = (e: React.FormEvent) => {
        e.preventDefault();
        setIsSubmitting(true);
        setStatusMessage(null);

        const payload = {
            warehouse_id: Number(warehouseId),
            scope: scope,
            notes: notes || null,
        };

        fetch('/inventory/stocktakes', {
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
                    throw new Error(err.message || 'Failed to initiate stocktake.');
                }
                return res.json();
            })
            .then(() => {
                setIsCreateOpen(false);
                setNotes('');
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
            title="Physical Stocktakes & Audits"
            description="Initiate inventory cycle counts, record physical on-shelf quantities, analyze variances, and post ledger adjustments."
            breadcrumbs={[{ label: 'Inventory' }, { label: 'Physical Stocktakes' }]}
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
            <ModuleSubnav module="inventory" />

            <div className="space-y-4">
                <YajraTable
                    ajaxUrl="/inventory/stocktakes/data"
                    columns={columns}
                    order={[0, 'desc']}
                    pageLength={20}
                    reloadKey={reloadKey}
                    searchPlaceholder="Search count sheet numbers..."
                />
            </div>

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

                    {statusMessage && (
                        <div className="p-3 text-xs rounded bg-destructive/10 text-destructive">{statusMessage}</div>
                    )}

                    <form onSubmit={handleCreateStocktake} className="space-y-4 py-2">
                        <div className="space-y-1">
                            <label className="text-xs font-semibold text-foreground">
                                Warehouse <span className="text-destructive">*</span>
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
                            <label className="text-xs font-semibold text-foreground">
                                Audit Scope <span className="text-destructive">*</span>
                            </label>
                            <select
                                value={scope}
                                onChange={(e) => setScope(e.target.value as 'full' | 'partial')}
                                className="w-full rounded-md border border-input bg-background px-3 py-1.5 text-sm focus:border-primary focus:outline-none"
                            >
                                <option value="full">Full Warehouse Stocktake (All Items)</option>
                                <option value="partial">Partial / Cycle Count</option>
                            </select>
                        </div>

                        <div className="space-y-1">
                            <label className="text-xs font-semibold text-foreground">Count Sheet Notes</label>
                            <textarea
                                rows={2}
                                value={notes}
                                onChange={(e) => setNotes(e.target.value)}
                                className="w-full rounded-md border border-input bg-background px-3 py-1.5 text-sm focus:border-primary focus:outline-none"
                                placeholder="Audit team members, count date/time, or reason for count..."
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
                                {isSubmitting ? 'Snapshotting...' : 'Create Count Sheet'}
                            </Button>
                        </DialogFooter>
                    </form>
                </DialogContent>
            </Dialog>
        </AccessShell>
    );
}
