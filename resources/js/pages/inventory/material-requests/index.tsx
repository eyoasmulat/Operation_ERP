import React, { useState } from 'react';
import { usePage, Head } from '@inertiajs/react';
import { ListChecks, Plus, RefreshCw, Eye, CheckCircle2, AlertCircle, ArrowRight, Check, Send } from 'lucide-react';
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
type Project = { id: number; name: string };
type Item = { id: number; sku: string; name: string };

type RequestDetail = {
    id: number;
    request_number: string;
    status: string | { value?: string };
    required_date?: string | null;
    purpose?: string | null;
    warehouse?: { id: number; code: string; name: string };
    requester?: { id: number; name: string; email: string };
    approver?: { id: number; name: string; email: string };
    project?: { id: number; name: string };
    department?: { id: number; name: string };
    ticket?: { id: number; ticket_number: string; subject: string };
    lines?: Array<{
        id: number;
        quantity_requested: number;
        quantity_issued: number;
        notes?: string | null;
        item?: { id: number; sku: string; name: string; unit?: { name: string; symbol: string } };
    }>;
};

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
    { data: 'actions', title: 'Actions', orderable: false, searchable: false, className: 'text-right' },
];

export default function MaterialRequestsIndex() {
    const { warehouses, projects, items, can } = usePage<PageProps>().props;
    const [reloadKey, setReloadKey] = useState(0);
    const [isCreateOpen, setIsCreateOpen] = useState(false);
    const [isSubmitting, setIsSubmitting] = useState(false);
    const [statusMessage, setStatusMessage] = useState<string | null>(null);
    const [errorMessage, setErrorMessage] = useState<string | null>(null);

    // View Modal State
    const [isViewOpen, setIsViewOpen] = useState(false);
    const [viewRequest, setViewRequest] = useState<RequestDetail | null>(null);
    const [isActing, setIsActing] = useState(false);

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

        fetch(`/inventory/material-requests/${id}`, {
            headers: { Accept: 'application/json', 'X-Requested-With': 'XMLHttpRequest' },
        })
            .then(async (res) => {
                if (!res.ok) throw new Error('Failed to load request details');
                return res.json();
            })
            .then((data) => {
                setViewRequest(data.request);
                setIsViewOpen(true);
            })
            .catch((err) => {
                setErrorMessage(err.message || 'Failed to load details');
            });
    };

    const executeWorkflowAction = (id: number, actionName: 'submit' | 'approve' | 'issue') => {
        const confirmMsg =
            actionName === 'submit'
                ? 'Submit this requisition for manager approval?'
                : actionName === 'approve'
                ? 'Approve this requisition for store issue?'
                : 'Issue materials from the warehouse? This will deduct physical stock.';

        if (!confirm(confirmMsg)) return;

        setIsActing(true);
        setStatusMessage(null);
        setErrorMessage(null);

        const csrfToken = document.querySelector('meta[name="csrf-token"]')?.getAttribute('content') || '';

        fetch(`/inventory/material-requests/${id}/${actionName}`, {
            method: 'POST',
            headers: {
                Accept: 'application/json',
                'X-Requested-With': 'XMLHttpRequest',
                'X-CSRF-TOKEN': csrfToken,
            },
        })
            .then(async (res) => {
                const data = await res.json();
                if (!res.ok) throw new Error(data.message || `Failed to ${actionName} request`);
                return data;
            })
            .then((data) => {
                setStatusMessage(data.message || `Request ${actionName}d successfully.`);
                setIsViewOpen(false);
                setReloadKey((prev) => prev + 1);
            })
            .catch((err) => {
                setErrorMessage(err.message || `Failed to ${actionName} request`);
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
        } else if (action === 'submit' || action === 'approve' || action === 'issue') {
            executeWorkflowAction(id, action);
        }
    };

    const handleCreateRequest = (e: React.FormEvent) => {
        e.preventDefault();
        setIsSubmitting(true);
        setStatusMessage(null);
        setErrorMessage(null);

        const csrfToken = document.querySelector('meta[name="csrf-token"]')?.getAttribute('content') || '';

        fetch('/inventory/material-requests', {
            method: 'POST',
            headers: {
                'Content-Type': 'application/json',
                Accept: 'application/json',
                'X-Requested-With': 'XMLHttpRequest',
                'X-CSRF-TOKEN': csrfToken,
            },
            body: JSON.stringify({
                warehouse_id: Number(warehouseId),
                project_id: projectId ? Number(projectId) : null,
                purpose: notes,
                lines: lines.map((l) => ({
                    item_id: Number(l.item_id),
                    quantity_requested: Number(l.quantity_requested),
                    notes: l.notes,
                })),
            }),
        })
            .then(async (res) => {
                const data = await res.json();
                if (!res.ok) throw new Error(data.message || 'Failed to create requisition request');
                return data;
            })
            .then((data) => {
                setIsCreateOpen(false);
                setStatusMessage(data.message || 'Material request drafted successfully.');
                setLines([{ item_id: items[0]?.id || 1, quantity_requested: '1' }]);
                setProjectId('');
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
            title="Material Requests (MRQ)"
            description="Manage internal store requisitions, team approvals, and item fulfillment for projects and tasks."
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
            <Head title="Material Requests - Inventory" />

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
                    ajaxUrl="/inventory/material-requests/data"
                    columns={columns}
                    order={[0, 'desc']}
                    pageLength={20}
                    reloadKey={reloadKey}
                    searchPlaceholder="Search by request number, project, or requester..."
                    onAction={handleAction}
                />
            </div>

            {/* View Request Details Modal */}
            <Dialog open={isViewOpen} onOpenChange={setIsViewOpen}>
                <DialogContent className="sm:max-w-xl max-h-[90vh] overflow-y-auto">
                    <DialogHeader>
                        <DialogTitle className="flex items-center gap-2">
                            <Eye className="size-5 text-[#0057C6]" />
                            Material Requisition [{viewRequest?.request_number}]
                        </DialogTitle>
                        <DialogDescription>
                            Review requisition items, requester details, and fulfillment workflow.
                        </DialogDescription>
                    </DialogHeader>

                    {viewRequest && (
                        <div className="space-y-4 py-2 text-xs">
                            <div className="grid grid-cols-2 sm:grid-cols-3 gap-3">
                                <div className="p-2.5 rounded-lg border border-border bg-card">
                                    <span className="text-muted-foreground block text-[11px]">Source Warehouse</span>
                                    <span className="font-semibold text-foreground">
                                        {viewRequest.warehouse?.name} ({viewRequest.warehouse?.code})
                                    </span>
                                </div>
                                <div className="p-2.5 rounded-lg border border-border bg-card">
                                    <span className="text-muted-foreground block text-[11px]">Requester</span>
                                    <span className="font-semibold text-foreground">{viewRequest.requester?.name}</span>
                                </div>
                                <div className="p-2.5 rounded-lg border border-border bg-card">
                                    <span className="text-muted-foreground block text-[11px]">Destination</span>
                                    <span className="font-semibold text-foreground">
                                        {viewRequest.project?.name ||
                                            viewRequest.ticket?.ticket_number ||
                                            viewRequest.department?.name ||
                                            'General Issue'}
                                    </span>
                                </div>
                            </div>

                            {/* Lines Table */}
                            <div className="rounded-lg border border-border overflow-hidden">
                                <table className="w-full text-left">
                                    <thead className="bg-muted/50 border-b border-border text-[11px] text-muted-foreground">
                                        <tr>
                                            <th className="p-2.5">Item & SKU</th>
                                            <th className="p-2.5 text-right">Requested Qty</th>
                                            <th className="p-2.5 text-right">Issued Qty</th>
                                        </tr>
                                    </thead>
                                    <tbody className="divide-y divide-border">
                                        {viewRequest.lines?.map((line) => (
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
                                                    {line.quantity_requested} {line.item?.unit?.symbol ?? 'pcs'}
                                                </td>
                                                <td className="p-2.5 text-right font-mono">
                                                    {line.quantity_issued} {line.item?.unit?.symbol ?? 'pcs'}
                                                </td>
                                            </tr>
                                        ))}
                                    </tbody>
                                </table>
                            </div>

                            {viewRequest.purpose && (
                                <div className="p-3 rounded-lg border border-border bg-muted/20">
                                    <span className="text-muted-foreground block text-[11px] font-semibold mb-1">
                                        Purpose / Notes
                                    </span>
                                    <p className="text-foreground">{viewRequest.purpose}</p>
                                </div>
                            )}

                            <DialogFooter className="pt-2 border-t flex justify-between sm:justify-between items-center">
                                {(typeof viewRequest.status === 'object'
                                    ? viewRequest.status?.value
                                    : viewRequest.status) === 'draft' && (
                                    <Button
                                        type="button"
                                        disabled={isActing}
                                        onClick={() => executeWorkflowAction(viewRequest.id, 'submit')}
                                        className="bg-primary hover:bg-primary/90 text-white gap-1.5"
                                    >
                                        <Send className="size-3.5" />
                                        {isActing ? 'Submitting...' : 'Submit Request'}
                                    </Button>
                                )}

                                {(typeof viewRequest.status === 'object'
                                    ? viewRequest.status?.value
                                    : viewRequest.status) === 'submitted' && (
                                    <Button
                                        type="button"
                                        disabled={isActing}
                                        onClick={() => executeWorkflowAction(viewRequest.id, 'approve')}
                                        className="bg-emerald-600 hover:bg-emerald-700 text-white gap-1.5"
                                    >
                                        <Check className="size-3.5" />
                                        {isActing ? 'Approving...' : 'Approve Request'}
                                    </Button>
                                )}

                                {(typeof viewRequest.status === 'object'
                                    ? viewRequest.status?.value
                                    : viewRequest.status) === 'approved' && (
                                    <Button
                                        type="button"
                                        disabled={isActing}
                                        onClick={() => executeWorkflowAction(viewRequest.id, 'issue')}
                                        className="bg-blue-600 hover:bg-blue-700 text-white gap-1.5"
                                    >
                                        <ArrowRight className="size-3.5" />
                                        {isActing ? 'Issuing...' : 'Issue Materials'}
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

            {/* Create MRQ Dialog */}
            <Dialog open={isCreateOpen} onOpenChange={setIsCreateOpen}>
                <DialogContent className="sm:max-w-lg max-h-[88vh] overflow-y-auto">
                    <DialogHeader>
                        <DialogTitle className="flex items-center gap-2">
                            <ListChecks className="size-5 text-[#0057C6]" />
                            Draft Material Requisition Request
                        </DialogTitle>
                        <DialogDescription>
                            Request stock allocation for project work orders, ticket items, or department needs.
                        </DialogDescription>
                    </DialogHeader>

                    <form onSubmit={handleCreateRequest} className="space-y-4 py-2">
                        <div className="grid grid-cols-2 gap-4">
                            <div className="space-y-1">
                                <label className="text-xs font-semibold text-foreground">Source Warehouse</label>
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
                                    Project Allocation (Optional)
                                </label>
                                <select
                                    value={projectId}
                                    onChange={(e) => setProjectId(e.target.value)}
                                    className="w-full rounded-md border border-input bg-background px-3 py-1.5 text-sm focus:border-primary focus:outline-none"
                                >
                                    <option value="">-- General Requisition --</option>
                                    {projects.map((p) => (
                                        <option key={p.id} value={p.id}>
                                            {p.name}
                                        </option>
                                    ))}
                                </select>
                            </div>
                        </div>

                        {/* Line Items Container */}
                        <div className="space-y-2 border-t pt-3">
                            <div className="flex items-center justify-between">
                                <label className="text-xs font-bold uppercase tracking-wider text-muted-foreground">
                                    Requested Items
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
                                                value={line.quantity_requested}
                                                onChange={(e) => updateLine(idx, 'quantity_requested', e.target.value)}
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
                            <label className="text-xs font-semibold text-foreground">Purpose / Requisition Notes</label>
                            <textarea
                                rows={2}
                                placeholder="State task or project milestone requirement..."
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
                                {isSubmitting ? 'Saving Draft...' : 'Save Draft Request'}
                            </Button>
                        </DialogFooter>
                    </form>
                </DialogContent>
            </Dialog>
        </AccessShell>
    );
}
