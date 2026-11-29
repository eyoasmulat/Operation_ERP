import { useState } from 'react';
import { Head, usePage } from '@inertiajs/react';
import { Eye, Plus } from 'lucide-react';
import AccessShell from '@/components/access/access-shell';
import StatCards, { type Stat } from '@/components/crm/stat-cards';
import { Badge, EmptyRow, Notice, Panel, selectClass, tdClass, thClass, tableClass, Workflow } from '@/components/inventory/ui';
import { Button } from '@/components/shadcn/button';
import {
    Dialog,
    DialogContent,
    DialogDescription,
    DialogFooter,
    DialogHeader,
    DialogTitle,
} from '@/components/shadcn/dialog';
import { Input } from '@/components/shadcn/input';
import { Label } from '@/components/shadcn/label';
import { Textarea } from '@/components/shadcn/textarea';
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

type ItemOption = {
    id: number;
    code: string;
    name: string;
    unit: string;
    warehouse_id: number;
    quantity: number;
};

type PageProps = {
    requests: MaterialRequest[];
    warehouses: Array<{ id: number; code: string; name: string }>;
    departments: Array<{ id: number; name: string }>;
    items: ItemOption[];
    stats?: Stat[];
    can: { create: boolean; approve: boolean; issue: boolean };
};

type DraftLine = { item_id: string; quantity: string };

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
    const { requests: initialRequests, warehouses, departments, items, stats, can } = usePage<PageProps>().props;
    const [requests, setRequests] = useState<MaterialRequest[]>(initialRequests ?? []);
    const [isCreateOpen, setIsCreateOpen] = useState(false);
    const [isViewOpen, setIsViewOpen] = useState(false);
    const [selected, setSelected] = useState<MaterialRequest | null>(null);
    const [form, setForm] = useState({
        warehouse_id: '',
        department_id: '',
        required_date: '',
        purpose: '',
        notes: '',
    });
    const [lines, setLines] = useState<DraftLine[]>([{ item_id: '', quantity: '1' }]);
    const [errors, setErrors] = useState<Record<string, string>>({});
    const [message, setMessage] = useState<string | null>(null);
    const [failure, setFailure] = useState<string | null>(null);
    const [isSaving, setIsSaving] = useState(false);

    const replaceRequest = (updated: MaterialRequest) => {
        setRequests((current) => current.map((request) => (request.id === updated.id ? updated : request)));
        setSelected((current) => (current?.id === updated.id ? updated : current));
    };

    const create = async (event: React.FormEvent) => {
        event.preventDefault();
        setIsSaving(true);
        setErrors({});
        setFailure(null);

        try {
            const response = await inventoryFetch<{ message: string; request: MaterialRequest }>(
                '/inventory/material-requests',
                'POST',
                {
                    warehouse_id: Number(form.warehouse_id),
                    department_id: form.department_id ? Number(form.department_id) : null,
                    required_date: form.required_date || null,
                    purpose: form.purpose || null,
                    notes: form.notes || null,
                    lines: lines.map((line) => ({
                        item_id: Number(line.item_id),
                        quantity: Number(line.quantity),
                    })),
                }
            );
            setRequests((current) => [response.request, ...current]);
            setMessage(response.message ?? 'Material request created.');
            setIsCreateOpen(false);
        } catch (error) {
            if (error instanceof InventoryRequestError) {
                setErrors(error.errors);
                setFailure(error.message);
            } else {
                setFailure('Unable to create the request.');
            }
        } finally {
            setIsSaving(false);
        }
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
                    <Button
                        size="sm"
                        onClick={() => {
                            setErrors({});
                            setFailure(null);
                            setForm({ warehouse_id: '', department_id: '', required_date: '', purpose: '', notes: '' });
                            setLines([{ item_id: '', quantity: '1' }]);
                            setIsCreateOpen(true);
                        }}
                    >
                        <Plus className="size-4" /> New Request
                    </Button>
                ) : undefined
            }
        >
            <Head title="Material Requests - Inventory" />

            {stats && <StatCards stats={stats} />}
            {message && <p className="mb-4 text-sm font-semibold text-emerald-700">{message}</p>}
            {failure && <p className="mb-4 text-sm font-semibold text-destructive">{failure}</p>}

            <Panel title="Request status workflow">
                <Workflow
                    steps={[
                        { label: 'Draft', note: 'Requester edits', state: 'done' },
                        { label: 'Submitted', note: 'Awaiting approval', state: 'current' },
                        { label: 'Approved / Rejected', note: 'Reserve / reason' },
                        { label: 'Partially Fulfilled', note: 'Partial issue' },
                        { label: 'Fulfilled', note: 'All issued' },
                        { label: 'Closed', note: 'Confirmed' },
                    ]}
                />
                <Notice>
                    Approval reserves stock. Rejection requires a reason. Stock decreases only when an authorized store
                    officer issues the item.
                </Notice>
            </Panel>

            <Panel className="mt-4">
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
                            {requests.length === 0 ? (
                                <EmptyRow colSpan={7}>No material requests have been submitted.</EmptyRow>
                            ) : (
                                requests.map((request) => (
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

            <Dialog open={isCreateOpen} onOpenChange={setIsCreateOpen}>
                <DialogContent className="sm:max-w-2xl">
                    <DialogHeader>
                        <DialogTitle>New Material Request</DialogTitle>
                        <DialogDescription>Request items from an available warehouse.</DialogDescription>
                    </DialogHeader>
                    <form id="request-form" onSubmit={create} className="grid gap-4 sm:grid-cols-2">
                        <div>
                            <Label htmlFor="request-warehouse">Warehouse *</Label>
                            <select
                                id="request-warehouse"
                                className={selectClass}
                                value={form.warehouse_id}
                                onChange={(event) => setForm({ ...form, warehouse_id: event.target.value })}
                                aria-invalid={Boolean(errors.warehouse_id)}
                            >
                                <option value="">Select warehouse</option>
                                {warehouses.map((warehouse) => (
                                    <option key={warehouse.id} value={warehouse.id}>
                                        {warehouse.name}
                                    </option>
                                ))}
                            </select>
                            {errors.warehouse_id && <p className="mt-1 text-xs text-destructive">{errors.warehouse_id}</p>}
                        </div>
                        <div>
                            <Label htmlFor="request-department">Department</Label>
                            <select
                                id="request-department"
                                className={selectClass}
                                value={form.department_id}
                                onChange={(event) => setForm({ ...form, department_id: event.target.value })}
                            >
                                <option value="">Not specified</option>
                                {departments.map((department) => (
                                    <option key={department.id} value={department.id}>
                                        {department.name}
                                    </option>
                                ))}
                            </select>
                        </div>
                        <div>
                            <Label htmlFor="request-date">Required Date</Label>
                            <Input
                                id="request-date"
                                type="date"
                                value={form.required_date}
                                onChange={(event) => setForm({ ...form, required_date: event.target.value })}
                            />
                        </div>
                        <div className="sm:col-span-2">
                            <Label htmlFor="request-purpose">Purpose / Justification</Label>
                            <Textarea
                                id="request-purpose"
                                rows={2}
                                value={form.purpose}
                                onChange={(event) => setForm({ ...form, purpose: event.target.value })}
                                placeholder="Why is this item needed?"
                            />
                        </div>
                        <div className="sm:col-span-2">
                            <div className="mb-2 flex items-center justify-between">
                                <Label>Requested items *</Label>
                                <Button
                                    type="button"
                                    size="sm"
                                    variant="outline"
                                    onClick={() => setLines((current) => [...current, { item_id: '', quantity: '1' }])}
                                >
                                    <Plus className="size-3.5" /> Add line
                                </Button>
                            </div>
                            {lines.map((line, index) => (
                                <div key={index} className="mb-2 grid gap-2 sm:grid-cols-[1fr_120px_auto]">
                                    <select
                                        aria-label={`Item for line ${index + 1}`}
                                        className={selectClass}
                                        value={line.item_id}
                                        onChange={(event) =>
                                            setLines((current) =>
                                                current.map((candidate, position) =>
                                                    position === index ? { ...candidate, item_id: event.target.value } : candidate
                                                )
                                            )
                                        }
                                    >
                                        <option value="">Select item</option>
                                        {items.map((item) => (
                                            <option key={item.id} value={item.id}>
                                                {item.name} ({item.code}) — {item.quantity} {item.unit}
                                            </option>
                                        ))}
                                    </select>
                                    <Input
                                        aria-label={`Quantity for line ${index + 1}`}
                                        type="number"
                                        min="0.0001"
                                        step="0.0001"
                                        value={line.quantity}
                                        onChange={(event) =>
                                            setLines((current) =>
                                                current.map((candidate, position) =>
                                                    position === index ? { ...candidate, quantity: event.target.value } : candidate
                                                )
                                            )
                                        }
                                    />
                                    {lines.length > 1 && (
                                        <Button
                                            type="button"
                                            size="sm"
                                            variant="ghost"
                                            onClick={() => setLines((current) => current.filter((_, position) => position !== index))}
                                        >
                                            Remove
                                        </Button>
                                    )}
                                </div>
                            ))}
                            {errors.lines && <p className="mt-1 text-xs text-destructive">{errors.lines}</p>}
                        </div>
                        <div className="sm:col-span-2">
                            <Label htmlFor="request-notes">Notes</Label>
                            <Textarea
                                id="request-notes"
                                rows={2}
                                value={form.notes}
                                onChange={(event) => setForm({ ...form, notes: event.target.value })}
                            />
                        </div>
                    </form>
                    <DialogFooter>
                        <Button variant="outline" onClick={() => setIsCreateOpen(false)}>
                            Cancel
                        </Button>
                        <Button type="submit" form="request-form" disabled={isSaving}>
                            {isSaving ? 'Saving…' : 'Save Request'}
                        </Button>
                    </DialogFooter>
                </DialogContent>
            </Dialog>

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
