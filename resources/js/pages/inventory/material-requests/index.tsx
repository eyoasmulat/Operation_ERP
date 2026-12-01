import { useMemo, useState } from 'react';
import { Head, Link, usePage } from '@inertiajs/react';
import { Eye, Plus } from 'lucide-react';
import AccessShell from '@/components/access/access-shell';
import InventoryFilterBar, {
    emptyInventoryFilters,
    matchesInventoryFilters,
    type InventoryFilters,
} from '@/components/inventory/filters';
import { Badge, EmptyRow, Panel, tdClass, thClass, tableClass } from '@/components/inventory/ui';
import { Button } from '@/components/shadcn/button';
import {
    Dialog,
    DialogContent,
    DialogDescription,
    DialogFooter,
    DialogHeader,
    DialogTitle,
} from '@/components/shadcn/dialog';
import { InventoryRequestError, inventoryFetch } from '@/lib/inventory-request';

type RequestLine = {
    id: number;
    item_id: number;
    item: string;
    quantity_requested: number;
    quantity_reserved: number;
    quantity_issued: number;
};

type MaterialRequest = {
    id: number;
    created_at?: string | null;
    request_no: string;
    requester: string;
    department: string;
    warehouse: string;
    required_date: string | null;
    purpose: string | null;
    notes: string | null;
    status: string;
    status_label: string;
    status_badge: string;
    lines_count: number;
    lines: RequestLine[];
};

type PageProps = {
    requests: MaterialRequest[];
    can: { create: boolean; approve: boolean; issue: boolean };
};

const statusTones = {
    draft: 'neutral',
    submitted: 'blue',
    approved: 'green',
    rejected: 'red',
    partially_fulfilled: 'amber',
    fulfilled: 'green',
    closed: 'purple',
    cancelled: 'red',
} as const;

export default function InventoryMaterialRequestsIndex() {
    const { requests: initialRequests, can } = usePage<PageProps>().props;
    const [requests, setRequests] = useState<MaterialRequest[]>(initialRequests ?? []);
    const [filters, setFilters] = useState<InventoryFilters>(emptyInventoryFilters);
    const [isViewOpen, setIsViewOpen] = useState(false);
    const [selected, setSelected] = useState<MaterialRequest | null>(null);
    const [message, setMessage] = useState<string | null>(null);
    const [failure, setFailure] = useState<string | null>(null);

    const visibleRequests = useMemo(
        () =>
            requests.filter((request) =>
                matchesInventoryFilters(filters, request.created_at, [
                    request.request_no,
                    request.requester,
                    request.department,
                    request.warehouse,
                    request.required_date,
                    request.purpose,
                    request.status_label,
                ])
            ),
        [filters, requests]
    );

    const replaceRequest = (updated: MaterialRequest) => {
        setRequests((current) => current.map((request) => (request.id === updated.id ? updated : request)));
        setSelected((current) => (current?.id === updated.id ? updated : current));
    };

    const decide = async (request: MaterialRequest, action: 'approve' | 'reject') => {
        let rejectReason: string | null = null;

        if (action === 'reject') {
            rejectReason = window.prompt('Reason for rejecting this request:');
            if (!rejectReason) {
                return;
            }
        }

        setFailure(null);

        try {
            const response = await inventoryFetch<{ message: string; request: MaterialRequest }>(
                `/inventory/material-requests/${request.id}/approve`,
                'POST',
                { action, reject_reason: rejectReason }
            );
            replaceRequest(response.request);
            setMessage(response.message ?? 'Request updated.');
        } catch (error) {
            setFailure(error instanceof InventoryRequestError ? error.message : 'Unable to update the request.');
        }
    };

    const submit = async (request: MaterialRequest) => {
        setFailure(null);

        try {
            const response = await inventoryFetch<{ message: string; request: MaterialRequest }>(
                `/inventory/material-requests/${request.id}/submit`,
                'POST'
            );
            replaceRequest(response.request);
            setMessage(response.message ?? 'Request submitted.');
        } catch (error) {
            setFailure(error instanceof InventoryRequestError ? error.message : 'Unable to submit the request.');
        }
    };

    const issue = async (request: MaterialRequest) => {
        setFailure(null);

        try {
            const detail = await inventoryFetch<{ request: MaterialRequest }>(`/inventory/material-requests/${request.id}`);
            const issueLines = (detail.request.lines ?? [])
                .map((line) => ({
                    line_id: line.id,
                    quantity: Number(line.quantity_requested) - Number(line.quantity_issued),
                }))
                .filter((line) => line.quantity > 0);

            if (issueLines.length === 0) {
                setFailure('All lines on this request have already been issued.');
                return;
            }

            const response = await inventoryFetch<{ message: string; request: MaterialRequest }>(
                `/inventory/material-requests/${request.id}/issue`,
                'POST',
                { lines: issueLines }
            );
            replaceRequest(response.request);
            setMessage(response.message ?? 'Materials issued.');
        } catch (error) {
            setFailure(error instanceof InventoryRequestError ? error.message : 'Unable to issue the materials.');
        }
    };

    const openView = async (request: MaterialRequest) => {
        setSelected(request);
        setIsViewOpen(true);
        setFailure(null);

        try {
            const response = await inventoryFetch<{ request: MaterialRequest }>(`/inventory/material-requests/${request.id}`);
            setSelected(response.request);
        } catch {
            setFailure('Unable to load request details.');
        }
    };

    return (
        <AccessShell
            title="Material Requests"
            description="Requesters submit, managers approve, and store officers issue stock."
            breadcrumbs={[{ label: 'Inventory' }, { label: 'Material Requests' }]}
            actions={
                can.create ? (
                    <Button size="sm" asChild>
                        <Link href="/inventory/material-requests/create">
                            <Plus className="size-4" /> New Request
                        </Link>
                    </Button>
                ) : undefined
            }
        >
            <Head title="Material Requests - Inventory" />

            <InventoryFilterBar
                filters={filters}
                onChange={setFilters}
                contentPlaceholder="Search request no., requester, department or warehouse..."
            />
            {message && <p className="mb-4 text-sm font-semibold text-emerald-700">{message}</p>}
            {failure && <p className="mb-4 text-sm font-semibold text-destructive">{failure}</p>}

            <Panel>
                <div className="overflow-x-auto rounded-lg border border-border">
                    <table className={tableClass}>
                        <thead>
                            <tr>
                                <th className={thClass}>Request No.</th>
                                <th className={thClass}>Requester</th>
                                <th className={thClass}>Department</th>
                                <th className={thClass}>Required date</th>
                                <th className={thClass}>Lines</th>
                                <th className={thClass}>Status</th>
                                <th className={thClass}>Action</th>
                            </tr>
                        </thead>
                        <tbody>
                            {visibleRequests.length === 0 ? (
                                <EmptyRow colSpan={7}>
                                    {requests.length === 0
                                        ? 'No material requests have been submitted.'
                                        : 'No material requests match the current filters.'}
                                </EmptyRow>
                            ) : (
                                visibleRequests.map((request) => (
                                    <tr key={request.id}>
                                        <td className={`${tdClass} font-mono text-xs font-bold`}>{request.request_no}</td>
                                        <td className={tdClass}>{request.requester}</td>
                                        <td className={tdClass}>{request.department}</td>
                                        <td className={tdClass}>{request.required_date ?? '—'}</td>
                                        <td className={tdClass}>{request.lines_count}</td>
                                        <td className={tdClass}>
                                            <Badge tone={statusTones[request.status as keyof typeof statusTones] ?? 'neutral'}>
                                                {request.status_label}
                                            </Badge>
                                        </td>
                                        <td className={tdClass}>
                                            <div className="flex flex-wrap gap-1">
                                                <Button size="sm" variant="outline" onClick={() => openView(request)}>
                                                    <Eye className="size-3.5" /> View
                                                </Button>
                                                {can.create && request.status === 'draft' && (
                                                    <Button size="sm" variant="secondary" onClick={() => submit(request)}>
                                                        Submit
                                                    </Button>
                                                )}
                                                {can.approve && request.status === 'submitted' && (
                                                    <>
                                                        <Button size="sm" variant="secondary" onClick={() => decide(request, 'approve')}>
                                                            Approve
                                                        </Button>
                                                        <Button size="sm" variant="ghost" onClick={() => decide(request, 'reject')}>
                                                            Reject
                                                        </Button>
                                                    </>
                                                )}
                                                {can.issue && ['approved', 'partially_fulfilled'].includes(request.status) && (
                                                    <Button size="sm" variant="secondary" onClick={() => issue(request)}>
                                                        Issue
                                                    </Button>
                                                )}
                                            </div>
                                        </td>
                                    </tr>
                                ))
                            )}
                        </tbody>
                    </table>
                </div>
            </Panel>

            <Dialog open={isViewOpen} onOpenChange={setIsViewOpen}>
                <DialogContent className="sm:max-w-xl">
                    <DialogHeader>
                        <DialogTitle>{selected?.request_no ?? 'Request Details'}</DialogTitle>
                        <DialogDescription>
                            {selected?.requester} · {selected?.warehouse} · {selected?.status_label}
                        </DialogDescription>
                    </DialogHeader>
                    {selected?.purpose && <p className="text-sm text-muted-foreground">{selected.purpose}</p>}
                    <div className="overflow-x-auto rounded-lg border border-border">
                        <table className={tableClass}>
                            <thead>
                                <tr>
                                    <th className={thClass}>Item</th>
                                    <th className={thClass}>Requested</th>
                                    <th className={thClass}>Reserved</th>
                                    <th className={thClass}>Issued</th>
                                </tr>
                            </thead>
                            <tbody>
                                {(selected?.lines ?? []).length === 0 ? (
                                    <EmptyRow colSpan={4}>No lines loaded.</EmptyRow>
                                ) : (
                                    selected?.lines.map((line) => (
                                        <tr key={line.id}>
                                            <td className={tdClass}>{line.item}</td>
                                            <td className={tdClass}>{line.quantity_requested}</td>
                                            <td className={tdClass}>{line.quantity_reserved}</td>
                                            <td className={tdClass}>{line.quantity_issued}</td>
                                        </tr>
                                    ))
                                )}
                            </tbody>
                        </table>
                    </div>
                    <DialogFooter>
                        <Button variant="outline" onClick={() => setIsViewOpen(false)}>
                            Close
                        </Button>
                    </DialogFooter>
                </DialogContent>
            </Dialog>
        </AccessShell>
    );
}
