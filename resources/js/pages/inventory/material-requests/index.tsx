import React, { useState } from 'react';
import { usePage, Head } from '@inertiajs/react';
import {
    ListChecks,
    Plus,
    RefreshCw,
    Eye,
    CheckCircle2,
    AlertCircle,
    ArrowRight,
    Check,
    Send,
    X,
    XCircle,
} from 'lucide-react';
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

type RequestLine = {
    id: number;
    quantity_requested: number;
    quantity_issued: number;
    notes?: string | null;
    item?: { id: number; sku: string; name: string; unit?: { name: string; symbol: string } };
};

type RequestDetail = {
    id: number;
    request_no: string;
    status: string | { value: string };
    notes?: string | null;
    reject_reason?: string | null;
    approved_at?: string | null;
    warehouse?: { id: number; code: string; name: string };
    requester?: { id: number; name: string; email: string };
    approver?: { id: number; name: string; email: string };
    project?: { id: number; name: string };
    department?: { id: number; name: string };
    ticket?: { id: number; ticket_number: string; subject: string };
    lines?: RequestLine[];
};

type PageProps = {
    warehouses: Warehouse[];
    projects: Project[];
    items: Item[];
    can: { create: boolean; approve: boolean; issue: boolean };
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

function getStatus(r: RequestDetail): string {
    return typeof r.status === 'object' ? (r.status?.value ?? '') : (r.status ?? '');
}

export default function MaterialRequestsIndex() {
    const { warehouses, projects, items, can } = usePage<PageProps>().props;
    const [reloadKey, setReloadKey] = useState(0);
    const [isCreateOpen, setIsCreateOpen] = useState(false);
    const [isSubmitting, setIsSubmitting] = useState(false);
    const [statusMessage, setStatusMessage] = useState<string | null>(null);
    const [errorMessage, setErrorMessage] = useState<string | null>(null);

    // View modal
    const [isViewOpen, setIsViewOpen] = useState(false);
    const [viewRequest, setViewRequest] = useState<RequestDetail | null>(null);
    const [isLoadingView, setIsLoadingView] = useState(false);
    const [isActing, setIsActing] = useState(false);
    const [modalError, setModalError] = useState<string | null>(null);

    // Reject modal
    const [isRejectOpen, setIsRejectOpen] = useState(false);
    const [rejectReason, setRejectReason] = useState('');
    const [isRejecting, setIsRejecting] = useState(false);

    // Issue modal
    const [isIssueOpen, setIsIssueOpen] = useState(false);
    const [issueLines, setIssueLines] = useState<Array<{ line_id: number; quantity_to_issue: string; item_name: string; max_qty: number }>>([]);
    const [isIssuing, setIsIssuing] = useState(false);

    // Create form
    const [warehouseId, setWarehouseId] = useState(String(warehouses[0]?.id ?? ''));
    const [projectId, setProjectId] = useState('');
    const [notes, setNotes] = useState('');
    const [lines, setLines] = useState<Array<{ item_id: number; quantity_requested: string }>>([
        { item_id: items[0]?.id ?? 1, quantity_requested: '1' },
    ]);

    const addLine = () => setLines([...lines, { item_id: items[0]?.id ?? 1, quantity_requested: '1' }]);
    const removeLine = (i: number) => { if (lines.length > 1) setLines(lines.filter((_, idx) => idx !== i)); };
    const updateLine = (i: number, field: string, value: string | number) => {
        const next = [...lines];
        next[i] = { ...next[i], [field]: value };
        setLines(next);
    };

    // ── Fetch a single request and open view modal ──────────────────────────
    function openViewModal(id: number) {
        setModalError(null);
        setIsLoadingView(true);
        fetch(`/inventory/material-requests/${id}`, {
            headers: { Accept: 'application/json', 'X-Requested-With': 'XMLHttpRequest' },
        })
            .then(async (res) => {
                if (!res.ok) throw new Error('Failed to load request details');
                return res.json();
            })
            .then((data) => {
                // The controller returns { material_request: ... }
                setViewRequest(data.material_request);
                setIsViewOpen(true);
            })
            .catch((err) => setErrorMessage(err.message ?? 'Failed to load details'))
            .finally(() => setIsLoadingView(false));
    }

    // ── Refresh view data after an action without closing the modal ─────────
    function refreshViewRequest(id: number): Promise<RequestDetail> {
        return fetch(`/inventory/material-requests/${id}`, {
            headers: { Accept: 'application/json', 'X-Requested-With': 'XMLHttpRequest' },
        })
            .then((r) => r.json())
            .then((d) => d.material_request as RequestDetail);
    }

    // ── Submit (draft → submitted) ──────────────────────────────────────────
    function handleSubmit(id: number) {
        setIsActing(true);
        setModalError(null);
        const csrf = document.querySelector('meta[name="csrf-token"]')?.getAttribute('content') ?? '';
        fetch(`/inventory/material-requests/${id}/submit`, {
            method: 'POST',
            headers: { Accept: 'application/json', 'X-Requested-With': 'XMLHttpRequest', 'X-CSRF-TOKEN': csrf },
        })
            .then(async (res) => {
                const body = await res.json();
                if (!res.ok) throw new Error(body.message ?? 'Failed to submit');
                return body;
            })
            .then(async (body) => {
                setStatusMessage(body.message ?? 'Request submitted.');
                const fresh = await refreshViewRequest(id);
                setViewRequest(fresh);
                setReloadKey((k) => k + 1);
            })
            .catch((err) => setModalError(err.message))
            .finally(() => setIsActing(false));
    }

    // ── Approve ─────────────────────────────────────────────────────────────
    function handleApprove(id: number) {
        setIsActing(true);
        setModalError(null);
        const csrf = document.querySelector('meta[name="csrf-token"]')?.getAttribute('content') ?? '';
        fetch(`/inventory/material-requests/${id}/approve`, {
            method: 'POST',
            headers: {
                Accept: 'application/json',
                'Content-Type': 'application/json',
                'X-Requested-With': 'XMLHttpRequest',
                'X-CSRF-TOKEN': csrf,
            },
            body: JSON.stringify({ action: 'approve' }),
        })
            .then(async (res) => {
                const body = await res.json();
                if (!res.ok) throw new Error(body.message ?? 'Failed to approve');
                return body;
            })
            .then(async (body) => {
                setStatusMessage(body.message ?? 'Request approved.');
                const fresh = await refreshViewRequest(id);
                setViewRequest(fresh);
                setReloadKey((k) => k + 1);
            })
            .catch((err) => setModalError(err.message))
            .finally(() => setIsActing(false));
    }

    // ── Reject (opens reason modal) ─────────────────────────────────────────
    function openRejectModal() {
        setRejectReason('');
        setIsRejectOpen(true);
    }

    function handleReject() {
        if (!viewRequest) return;
        if (!rejectReason.trim()) {
            setModalError('A rejection reason is required.');
            return;
        }
        setIsRejecting(true);
        setModalError(null);
        const csrf = document.querySelector('meta[name="csrf-token"]')?.getAttribute('content') ?? '';
        fetch(`/inventory/material-requests/${viewRequest.id}/approve`, {
            method: 'POST',
            headers: {
                Accept: 'application/json',
                'Content-Type': 'application/json',
                'X-Requested-With': 'XMLHttpRequest',
                'X-CSRF-TOKEN': csrf,
            },
            body: JSON.stringify({ action: 'reject', reject_reason: rejectReason }),
        })
            .then(async (res) => {
                const body = await res.json();
                if (!res.ok) throw new Error(body.message ?? 'Failed to reject');
                return body;
            })
            .then(async (body) => {
                setIsRejectOpen(false);
                setStatusMessage(body.message ?? 'Request rejected.');
                const fresh = await refreshViewRequest(viewRequest.id);
                setViewRequest(fresh);
                setReloadKey((k) => k + 1);
            })
            .catch((err) => setModalError(err.message))
            .finally(() => setIsRejecting(false));
    }

    // ── Open issue modal ────────────────────────────────────────────────────
    function openIssueModal() {
        if (!viewRequest?.lines) return;
        setIssueLines(
            viewRequest.lines
                .filter((l) => Number(l.quantity_requested) > Number(l.quantity_issued))
                .map((l) => ({
                    line_id: l.id,
                    item_name: l.item?.name ?? '—',
                    max_qty: Number(l.quantity_requested) - Number(l.quantity_issued),
                    quantity_to_issue: String(Number(l.quantity_requested) - Number(l.quantity_issued)),
                })),
        );
        setIsIssueOpen(true);
    }

    function handleIssue() {
        if (!viewRequest) return;
        setIsIssuing(true);
        setModalError(null);
        const csrf = document.querySelector('meta[name="csrf-token"]')?.getAttribute('content') ?? '';
        fetch(`/inventory/material-requests/${viewRequest.id}/issue`, {
            method: 'POST',
            headers: {
                Accept: 'application/json',
                'Content-Type': 'application/json',
                'X-Requested-With': 'XMLHttpRequest',
                'X-CSRF-TOKEN': csrf,
            },
            body: JSON.stringify({
                lines: issueLines.map((l) => ({
                    line_id: l.line_id,
                    quantity_to_issue: Number(l.quantity_to_issue),
                })),
            }),
        })
            .then(async (res) => {
                const body = await res.json();
                if (!res.ok) throw new Error(body.message ?? 'Failed to issue materials');
                return body;
            })
            .then(async (body) => {
                setIsIssueOpen(false);
                setStatusMessage(body.message ?? 'Materials issued successfully.');
                const fresh = await refreshViewRequest(viewRequest.id);
                setViewRequest(fresh);
                setReloadKey((k) => k + 1);
            })
            .catch((err) => setModalError(err.message))
            .finally(() => setIsIssuing(false));
    }

    // ── DataTable action dispatcher ─────────────────────────────────────────
    const handleAction = (action: string, dataset: DOMStringMap) => {
        const id = Number(dataset.id);
        if (!id) return;
        setStatusMessage(null);
        setErrorMessage(null);
        if (action === 'view') {
            openViewModal(id);
        } else if (action === 'submit') {
            // Quick submit from table row (draft status)
            handleSubmitFromTable(id);
        } else if (action === 'approve') {
            // Quick approve from table row
            handleApproveFromTable(id);
        } else if (action === 'issue') {
            // Quick issue: open view first so we have lines
            openViewModal(id);
        }
    };

    function handleSubmitFromTable(id: number) {
        const csrf = document.querySelector('meta[name="csrf-token"]')?.getAttribute('content') ?? '';
        fetch(`/inventory/material-requests/${id}/submit`, {
            method: 'POST',
            headers: { Accept: 'application/json', 'X-Requested-With': 'XMLHttpRequest', 'X-CSRF-TOKEN': csrf },
        })
            .then(async (res) => { const b = await res.json(); if (!res.ok) throw new Error(b.message); return b; })
            .then((b) => { setStatusMessage(b.message ?? 'Submitted.'); setReloadKey((k) => k + 1); })
            .catch((err) => setErrorMessage(err.message));
    }

    function handleApproveFromTable(id: number) {
        const csrf = document.querySelector('meta[name="csrf-token"]')?.getAttribute('content') ?? '';
        fetch(`/inventory/material-requests/${id}/approve`, {
            method: 'POST',
            headers: { Accept: 'application/json', 'Content-Type': 'application/json', 'X-Requested-With': 'XMLHttpRequest', 'X-CSRF-TOKEN': csrf },
            body: JSON.stringify({ action: 'approve' }),
        })
            .then(async (res) => { const b = await res.json(); if (!res.ok) throw new Error(b.message); return b; })
            .then((b) => { setStatusMessage(b.message ?? 'Approved.'); setReloadKey((k) => k + 1); })
            .catch((err) => setErrorMessage(err.message));
    }

    // ── Create request ──────────────────────────────────────────────────────
    const handleCreateRequest = (e: React.FormEvent) => {
        e.preventDefault();
        setIsSubmitting(true);
        setStatusMessage(null);
        setErrorMessage(null);
        const csrf = document.querySelector('meta[name="csrf-token"]')?.getAttribute('content') ?? '';
        fetch('/inventory/material-requests', {
            method: 'POST',
            headers: {
                'Content-Type': 'application/json',
                Accept: 'application/json',
                'X-Requested-With': 'XMLHttpRequest',
                'X-CSRF-TOKEN': csrf,
            },
            body: JSON.stringify({
                warehouse_id: Number(warehouseId),
                project_id: projectId ? Number(projectId) : null,
                notes,
                lines: lines.map((l) => ({ item_id: Number(l.item_id), quantity_requested: Number(l.quantity_requested) })),
            }),
        })
            .then(async (res) => { const d = await res.json(); if (!res.ok) throw new Error(d.message ?? 'Failed'); return d; })
            .then((d) => {
                setIsCreateOpen(false);
                setStatusMessage(d.message ?? 'Material request created.');
                setLines([{ item_id: items[0]?.id ?? 1, quantity_requested: '1' }]);
                setProjectId('');
                setNotes('');
                setReloadKey((k) => k + 1);
            })
            .catch((err) => setErrorMessage(err.message))
            .finally(() => setIsSubmitting(false));
    };

    return (
        <AccessShell
            title="Material Requests"
            description="Manage internal store requisitions, approvals, and item fulfillment for projects and tasks."
            breadcrumbs={[{ label: 'Inventory' }, { label: 'Material Requests' }]}
            actions={
                <div className="flex items-center gap-2">
                    <Button variant="outline" size="sm" onClick={() => setReloadKey((k) => k + 1)} className="gap-1.5">
                        <RefreshCw className="size-4" /> Refresh
                    </Button>
                    {can.create && (
                        <Button size="sm" onClick={() => setIsCreateOpen(true)} className="gap-1.5 bg-[#0057C6] hover:bg-[#0046A0] text-white">
                            <Plus className="size-4" /> New Request
                        </Button>
                    )}
                </div>
            }
        >
            <Head title="Material Requests - Inventory" />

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
                    ajaxUrl="/inventory/material-requests/data"
                    columns={columns}
                    order={[0, 'desc']}
                    pageLength={20}
                    reloadKey={reloadKey}
                    searchPlaceholder="Search by request number..."
                    onAction={handleAction}
                />
            </div>

            {/* ── View Modal ───────────────────────────────────────────────── */}
            <Dialog open={isViewOpen} onOpenChange={setIsViewOpen}>
                <DialogContent className="sm:max-w-2xl max-h-[90vh] overflow-y-auto">
                    <DialogHeader>
                        <DialogTitle className="flex items-center gap-2">
                            <Eye className="size-5 text-[#0057C6]" />
                            Material Request [{viewRequest?.request_no}]
                        </DialogTitle>
                        <DialogDescription>Review items, requester details, and workflow actions.</DialogDescription>
                    </DialogHeader>

                    {isLoadingView && (
                        <div className="flex items-center justify-center py-10 text-sm text-muted-foreground">
                            <RefreshCw className="mr-2 size-4 animate-spin" /> Loading…
                        </div>
                    )}

                    {!isLoadingView && viewRequest && (
                        <div className="space-y-4 py-2 text-xs">
                            {/* Meta cards */}
                            <div className="grid grid-cols-2 gap-3 sm:grid-cols-4">
                                <div className="rounded-lg border border-border bg-card p-2.5">
                                    <span className="block text-[11px] text-muted-foreground">Warehouse</span>
                                    <span className="font-semibold text-foreground">{viewRequest.warehouse?.name ?? '—'}</span>
                                </div>
                                <div className="rounded-lg border border-border bg-card p-2.5">
                                    <span className="block text-[11px] text-muted-foreground">Requester</span>
                                    <span className="font-semibold text-foreground">{viewRequest.requester?.name ?? '—'}</span>
                                </div>
                                <div className="rounded-lg border border-border bg-card p-2.5">
                                    <span className="block text-[11px] text-muted-foreground">Destination</span>
                                    <span className="font-semibold text-foreground">
                                        {viewRequest.project?.name ?? viewRequest.ticket?.ticket_number ?? viewRequest.department?.name ?? 'General'}
                                    </span>
                                </div>
                                <div className="rounded-lg border border-border bg-card p-2.5">
                                    <span className="block text-[11px] text-muted-foreground">Status</span>
                                    <span className="font-semibold capitalize text-foreground">{getStatus(viewRequest).replace('_', ' ')}</span>
                                </div>
                            </div>

                            {/* Rejection reason banner */}
                            {getStatus(viewRequest) === 'rejected' && viewRequest.reject_reason && (
                                <div className="rounded-lg border border-rose-200 bg-rose-50 p-3 dark:border-rose-800 dark:bg-rose-950/40">
                                    <span className="block text-[11px] font-semibold text-rose-700 dark:text-rose-400">Rejection Reason</span>
                                    <p className="mt-1 text-rose-800 dark:text-rose-300">{viewRequest.reject_reason}</p>
                                </div>
                            )}

                            {/* Lines table */}
                            <div className="overflow-hidden rounded-lg border border-border">
                                <table className="w-full text-left">
                                    <thead className="border-b border-border bg-muted/50 text-[11px] text-muted-foreground">
                                        <tr>
                                            <th className="p-2.5">Item</th>
                                            <th className="p-2.5 text-right">Requested</th>
                                            <th className="p-2.5 text-right">Issued</th>
                                        </tr>
                                    </thead>
                                    <tbody className="divide-y divide-border">
                                        {viewRequest.lines?.map((line) => (
                                            <tr key={line.id} className="hover:bg-muted/20">
                                                <td className="p-2.5">
                                                    <span className="block font-semibold text-foreground">{line.item?.name}</span>
                                                    <span className="font-mono text-[11px] text-muted-foreground">{line.item?.sku}</span>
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

                            {viewRequest.notes && (
                                <div className="rounded-lg border border-border bg-muted/20 p-3">
                                    <span className="block text-[11px] font-semibold text-muted-foreground">Notes</span>
                                    <p className="mt-0.5 text-foreground">{viewRequest.notes}</p>
                                </div>
                            )}

                            {modalError && (
                                <div className="flex items-center gap-2 rounded-md border border-destructive/20 bg-destructive/10 p-2.5 text-destructive">
                                    <AlertCircle className="size-4 shrink-0" /><span>{modalError}</span>
                                </div>
                            )}

                            <DialogFooter className="flex flex-wrap items-center justify-between gap-2 border-t pt-3">
                                <div className="flex flex-wrap gap-2">
                                    {getStatus(viewRequest) === 'draft' && (
                                        <Button size="sm" disabled={isActing} onClick={() => handleSubmit(viewRequest.id)} className="gap-1.5 bg-primary text-white hover:bg-primary/90">
                                            <Send className="size-3.5" />{isActing ? 'Submitting…' : 'Submit for Approval'}
                                        </Button>
                                    )}
                                    {getStatus(viewRequest) === 'submitted' && can.approve && (
                                        <>
                                            <Button size="sm" disabled={isActing} onClick={() => handleApprove(viewRequest.id)} className="gap-1.5 bg-emerald-600 text-white hover:bg-emerald-700">
                                                <Check className="size-3.5" />{isActing ? 'Approving…' : 'Approve'}
                                            </Button>
                                            <Button size="sm" variant="outline" disabled={isActing} onClick={openRejectModal} className="gap-1.5 border-rose-300 text-rose-600 hover:bg-rose-50">
                                                <XCircle className="size-3.5" />Reject
                                            </Button>
                                        </>
                                    )}
                                    {(getStatus(viewRequest) === 'approved' || getStatus(viewRequest) === 'partially_issued') && can.issue && (
                                        <Button size="sm" disabled={isActing} onClick={openIssueModal} className="gap-1.5 bg-blue-600 text-white hover:bg-blue-700">
                                            <ArrowRight className="size-3.5" />{isActing ? 'Issuing…' : 'Issue Materials'}
                                        </Button>
                                    )}
                                </div>
                                <Button type="button" variant="outline" size="sm" onClick={() => setIsViewOpen(false)}>Close</Button>
                            </DialogFooter>
                        </div>
                    )}
                </DialogContent>
            </Dialog>

            {/* ── Reject Reason Modal ───────────────────────────────────────── */}
            <Dialog open={isRejectOpen} onOpenChange={setIsRejectOpen}>
                <DialogContent className="sm:max-w-md">
                    <DialogHeader>
                        <DialogTitle className="flex items-center gap-2 text-rose-600">
                            <XCircle className="size-5" /> Reject Material Request
                        </DialogTitle>
                        <DialogDescription>
                            Provide a reason for rejecting this request. The requester will be able to see this reason.
                        </DialogDescription>
                    </DialogHeader>
                    <div className="space-y-3 py-2">
                        <label className="text-xs font-semibold text-foreground">
                            Rejection reason <span className="text-destructive">*</span>
                        </label>
                        <textarea
                            rows={4}
                            className="w-full rounded-md border border-input bg-background px-3 py-2 text-sm focus:border-primary focus:outline-none"
                            placeholder="Explain why this request is being rejected…"
                            value={rejectReason}
                            onChange={(e) => setRejectReason(e.target.value)}
                        />
                        {modalError && (
                            <p className="text-xs text-destructive">{modalError}</p>
                        )}
                    </div>
                    <DialogFooter className="gap-2">
                        <Button variant="outline" size="sm" onClick={() => setIsRejectOpen(false)}>Cancel</Button>
                        <Button size="sm" disabled={isRejecting || !rejectReason.trim()} onClick={handleReject} className="gap-1.5 bg-rose-600 text-white hover:bg-rose-700">
                            <XCircle className="size-3.5" />{isRejecting ? 'Rejecting…' : 'Confirm Rejection'}
                        </Button>
                    </DialogFooter>
                </DialogContent>
            </Dialog>

            {/* ── Issue Materials Modal ─────────────────────────────────────── */}
            <Dialog open={isIssueOpen} onOpenChange={setIsIssueOpen}>
                <DialogContent className="sm:max-w-lg">
                    <DialogHeader>
                        <DialogTitle className="flex items-center gap-2">
                            <ArrowRight className="size-5 text-blue-600" /> Issue Materials
                        </DialogTitle>
                        <DialogDescription>
                            Confirm quantities to issue. Issued amounts will be deducted from warehouse stock.
                        </DialogDescription>
                    </DialogHeader>
                    <div className="space-y-3 py-2">
                        {issueLines.map((il, idx) => (
                            <div key={il.line_id} className="flex items-center gap-3 rounded-lg border border-border bg-card p-3">
                                <div className="min-w-0 flex-1">
                                    <span className="block text-sm font-semibold text-foreground">{il.item_name}</span>
                                    <span className="text-xs text-muted-foreground">Max: {il.max_qty} pcs</span>
                                </div>
                                <input
                                    type="number"
                                    min="0.0001"
                                    max={il.max_qty}
                                    step="0.0001"
                                    value={il.quantity_to_issue}
                                    onChange={(e) => {
                                        const next = [...issueLines];
                                        next[idx] = { ...next[idx], quantity_to_issue: e.target.value };
                                        setIssueLines(next);
                                    }}
                                    className="w-24 rounded-md border border-input bg-background px-2 py-1.5 text-right text-sm font-mono focus:border-primary focus:outline-none"
                                />
                            </div>
                        ))}
                        {modalError && (
                            <div className="flex items-center gap-2 rounded-md border border-destructive/20 bg-destructive/10 p-2.5 text-xs text-destructive">
                                <AlertCircle className="size-4 shrink-0" /><span>{modalError}</span>
                            </div>
                        )}
                    </div>
                    <DialogFooter className="gap-2">
                        <Button variant="outline" size="sm" onClick={() => setIsIssueOpen(false)}>Cancel</Button>
                        <Button size="sm" disabled={isIssuing} onClick={handleIssue} className="gap-1.5 bg-blue-600 text-white hover:bg-blue-700">
                            <ArrowRight className="size-3.5" />{isIssuing ? 'Issuing…' : 'Confirm Issue'}
                        </Button>
                    </DialogFooter>
                </DialogContent>
            </Dialog>

            {/* ── Create Request Modal ──────────────────────────────────────── */}
            <Dialog open={isCreateOpen} onOpenChange={setIsCreateOpen}>
                <DialogContent className="sm:max-w-lg max-h-[88vh] overflow-y-auto">
                    <DialogHeader>
                        <DialogTitle className="flex items-center gap-2">
                            <ListChecks className="size-5 text-[#0057C6]" /> New Material Request
                        </DialogTitle>
                        <DialogDescription>Request stock for a project, ticket, or general department use.</DialogDescription>
                    </DialogHeader>
                    <form onSubmit={handleCreateRequest} className="space-y-4 py-2">
                        <div className="grid grid-cols-2 gap-4">
                            <div className="space-y-1">
                                <label className="text-xs font-semibold text-foreground">Source Warehouse</label>
                                <select value={warehouseId} onChange={(e) => setWarehouseId(e.target.value)}
                                    className="w-full rounded-md border border-input bg-background px-3 py-1.5 text-sm focus:border-primary focus:outline-none">
                                    {warehouses.map((w) => <option key={w.id} value={w.id}>{w.name} ({w.code})</option>)}
                                </select>
                            </div>
                            <div className="space-y-1">
                                <label className="text-xs font-semibold text-foreground">Project (Optional)</label>
                                <select value={projectId} onChange={(e) => setProjectId(e.target.value)}
                                    className="w-full rounded-md border border-input bg-background px-3 py-1.5 text-sm focus:border-primary focus:outline-none">
                                    <option value="">— General Requisition —</option>
                                    {projects.map((p) => <option key={p.id} value={p.id}>{p.name}</option>)}
                                </select>
                            </div>
                        </div>

                        <div className="space-y-2 border-t pt-3">
                            <div className="flex items-center justify-between">
                                <label className="text-xs font-bold uppercase tracking-wider text-muted-foreground">Items</label>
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
                                            <input type="number" min="1" placeholder="Qty" value={line.quantity_requested}
                                                onChange={(e) => updateLine(idx, 'quantity_requested', e.target.value)}
                                                className="w-full rounded border border-input bg-background px-2 py-1 text-right text-xs font-mono focus:border-primary focus:outline-none" />
                                        </div>
                                        <button type="button" onClick={() => removeLine(idx)} className="px-1 text-xs text-destructive hover:underline">
                                            <X className="size-3.5" />
                                        </button>
                                    </div>
                                ))}
                            </div>
                        </div>

                        <div className="space-y-1">
                            <label className="text-xs font-semibold text-foreground">Notes</label>
                            <textarea rows={2} placeholder="Purpose or notes for this request…" value={notes} onChange={(e) => setNotes(e.target.value)}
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
