import { useState } from 'react';
import { usePage } from '@inertiajs/react';
import { Plus, ListChecks, RefreshCw, Trash2 } from 'lucide-react';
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
type Project = { id: number; name: string };
type Item = { id: number; sku: string; name: string };

type PageProps = {
    warehouses: Warehouse[];
    projects: Project[];
    items: Item[];
    can: {
        create: boolean;
        approve: boolean;
        issue: boolean;
    };
};

const columns: YajraColumn[] = [
    { data: 'request_details', title: 'Request Number' },
    { data: 'requester_name', title: 'Requester' },
    { data: 'destination', title: 'Project / Ticket' },
    { data: 'warehouse_name', title: 'Source Warehouse' },
    { data: 'lines_badge', title: 'Items' },
    { data: 'status_badge', title: 'Status' },
    { data: 'actions', title: 'Actions', orderable: false, searchable: false },
];

export default function MaterialRequestsIndex() {
    const { warehouses, projects, items, can } = usePage<PageProps>().props;
    const [reloadKey, setReloadKey] = useState(0);
    const [isCreateOpen, setIsCreateOpen] = useState(false);
    const [isSubmitting, setIsSubmitting] = useState(false);
    const [statusMessage, setStatusMessage] = useState<string | null>(null);

    // Form State
    const [warehouseId, setWarehouseId] = useState(warehouses[0]?.id || '');
    const [projectId, setProjectId] = useState('');
    const [notes, setNotes] = useState('');
    const [lines, setLines] = useState<Array<{ item_id: number; quantity_requested: string; notes?: string }>>([
        { item_id: items[0]?.id || 1, quantity_requested: '1' },
    ]);

    const addLine = () => {
        setLines([...lines, { item_id: items[0]?.id || 1, quantity_requested: '1' }]);
    };

    const removeLine = (index: number) => {
        setLines(lines.filter((_, i) => i !== index));
    };

    const updateLine = (index: number, field: string, value: any) => {
        const next = [...lines];
        next[index] = { ...next[index], [field]: value };
        setLines(next);
    };

    const handleCreateRequest = (e: React.FormEvent) => {
        e.preventDefault();
        setIsSubmitting(true);
        setStatusMessage(null);

        const payload = {
            warehouse_id: warehouseId,
            project_id: projectId ? Number(projectId) : null,
            notes: notes || null,
            lines: lines.map((l) => ({
                item_id: Number(l.item_id),
                quantity_requested: parseFloat(l.quantity_requested),
                notes: l.notes || null,
            })),
        };

        fetch('/inventory/material-requests', {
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
                    throw new Error(err.message || 'Failed to create material request.');
                }
                return res.json();
            })
            .then(() => {
                setIsCreateOpen(false);
                setNotes('');
                setLines([{ item_id: items[0]?.id || 1, quantity_requested: '1' }]);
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
            title="Material Requests (MRQ)"
            description="Requisition materials from warehouse stock for client projects, service tickets, or department activities."
            breadcrumbs={[{ label: 'Inventory' }, { label: 'Material Requests' }]}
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
                            New Material Request
                        </Button>
                    )}
                </div>
            }
        >
            <ModuleSubnav module="inventory" />

            <div className="space-y-4">
                <YajraTable
                    ajaxUrl="/inventory/material-requests/data"
                    columns={columns}
                    order={[0, 'desc']}
                    pageLength={20}
                    reloadKey={reloadKey}
                    searchPlaceholder="Search by request number, project, or requester..."
                />
            </div>

            {/* Create MRQ Dialog */}
            <Dialog open={isCreateOpen} onOpenChange={setIsCreateOpen}>
                <DialogContent className="sm:max-w-[700px] max-h-[85vh] overflow-y-auto">
                    <DialogHeader>
                        <DialogTitle className="flex items-center gap-2">
                            <ListChecks className="size-5 text-[#0057C6]" />
                            Draft Material Requisition Request
                        </DialogTitle>
                        <DialogDescription>
                            Specify items and project attribution to reserve stock and route for manager approval.
                        </DialogDescription>
                    </DialogHeader>

                    {statusMessage && (
                        <div className="p-3 text-xs rounded bg-destructive/10 text-destructive">{statusMessage}</div>
                    )}

                    <form onSubmit={handleCreateRequest} className="space-y-4 py-2">
                        <div className="grid grid-cols-2 gap-4">
                            <div className="space-y-1">
                                <label className="text-xs font-semibold text-foreground">
                                    Source Warehouse <span className="text-destructive">*</span>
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
                                <label className="text-xs font-semibold text-foreground">Linked Project (Optional)</label>
                                <select
                                    value={projectId}
                                    onChange={(e) => setProjectId(e.target.value)}
                                    className="w-full rounded-md border border-input bg-background px-3 py-1.5 text-sm focus:border-primary focus:outline-none"
                                >
                                    <option value="">-- No Project (General Use) --</option>
                                    {projects.map((p) => (
                                        <option key={p.id} value={p.id}>
                                            {p.name}
                                        </option>
                                    ))}
                                </select>
                            </div>
                        </div>

                        {/* Requisition Line Items */}
                        <div className="space-y-2 border-t pt-3">
                            <div className="flex items-center justify-between">
                                <span className="text-xs font-semibold text-foreground uppercase tracking-wider">
                                    Requested Items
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
                                        <div className="col-span-7">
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

                                        <div className="col-span-4">
                                            <label className="text-[10px] text-muted-foreground block mb-0.5">Quantity Requested</label>
                                            <input
                                                type="number"
                                                min="0.0001"
                                                step="any"
                                                required
                                                value={line.quantity_requested}
                                                onChange={(e) => updateLine(idx, 'quantity_requested', e.target.value)}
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
                            <label className="text-xs font-semibold text-foreground">Justification / Purpose</label>
                            <textarea
                                rows={2}
                                value={notes}
                                onChange={(e) => setNotes(e.target.value)}
                                className="w-full rounded-md border border-input bg-background px-3 py-1.5 text-sm focus:border-primary focus:outline-none"
                                placeholder="Explain why materials are needed for this work package..."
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
                                {isSubmitting ? 'Saving...' : 'Save Requisition Draft'}
                            </Button>
                        </DialogFooter>
                    </form>
                </DialogContent>
            </Dialog>
        </AccessShell>
    );
}
