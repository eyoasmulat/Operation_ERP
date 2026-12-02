import { useState } from 'react';
import { Link, usePage } from '@inertiajs/react';
import { Plus } from 'lucide-react';
import AccessShell from '@/components/access/access-shell';
import { SearchableSelect } from '@/components/common/searchable-select';
import YajraTable, { type YajraColumn } from '@/components/common/yajra-table';
import { Button } from '@/components/shadcn/button';
import { Card, CardContent } from '@/components/shadcn/card';
import {
    Dialog,
    DialogContent,
    DialogDescription,
    DialogFooter,
    DialogHeader,
    DialogTitle,
} from '@/components/shadcn/dialog';
import { InventoryRequestError, inventoryFetch } from '@/lib/inventory-request';

type Stat = { label: string; value: number };
type WarehouseOption = { id: number; code: string; name: string };

type RequestLine = {
    id: number;
    item: string;
    quantity_requested: number;
    quantity_reserved: number;
    quantity_issued: number;
};

type RequestDetail = {
    id: number;
    request_no: string;
    requester: string;
    department: string;
    warehouse: string;
    required_date: string | null;
    purpose: string | null;
    status: string;
    status_label: string;
    lines: RequestLine[];
};

type PageProps = {
    stats: Stat[];
    warehouses: WarehouseOption[];
    can: { create: boolean; approve: boolean; issue: boolean };
};

const thCls = 'px-3 py-2 text-left text-[11px] font-bold tracking-[0.06em] text-muted-foreground uppercase bg-muted/50 border-b border-border';
const tdCls = 'px-3 py-2.5 text-sm border-b border-border';

const columns: YajraColumn[] = [
    { data: 'request_no', title: 'Request No.' },
    { data: 'requester_name', title: 'Requester', orderable: false, searchable: false },
    { data: 'department_name', title: 'Department', orderable: false, searchable: false },
    { data: 'warehouse_name', title: 'Warehouse', orderable: false, searchable: false },
    { data: 'required_date', title: 'Required Date' },
    { data: 'lines_count', title: 'Lines', className: 'text-right', orderable: false, searchable: false },
    { data: 'status_badge', title: 'Status', orderable: false, searchable: false },
    { data: 'actions', title: 'Actions', orderable: false, searchable: false, className: 'text-right' },
];

export default function InventoryMaterialRequestsIndex() {
    const { stats, warehouses, can } = usePage<PageProps>().props;
    const [warehouseId, setWarehouseId] = useState('');
    const [reloadKey, setReloadKey] = useState(0);
    const [viewItem, setViewItem] = useState<RequestDetail | null>(null);
    const [isViewOpen, setIsViewOpen] = useState(false);
    const [failure, setFailure] = useState<string | null>(null);

    const params = warehouseId ? { warehouse_id: warehouseId } : {};

    const handleAction = async (action: string, dataset: DOMStringMap) => {
        setFailure(null);

        const id = dataset.id;
        if (!id) {
            setFailure('Invalid request ID.');
            return;
        }

        if (action === 'view') {
            try {
                const res = await inventoryFetch<{ request: RequestDetail }>(`/inventory/material-requests/${id}`);
                setViewItem(res.request);
                setIsViewOpen(true);
            } catch {
                setFailure('Unable to load request details.');
            }
            return;
        }

        if (action === 'submit') {
            try {
                await inventoryFetch(`/inventory/material-requests/${id}/submit`, 'POST');
                setReloadKey((k) => k + 1);
            } catch (err) {
                setFailure(err instanceof InventoryRequestError ? err.message : 'Unable to submit.');
            }
            return;
        }

        if (action === 'approve') {
            try {
                await inventoryFetch(`/inventory/material-requests/${id}/approve`, 'POST', { action: 'approve' });
                setReloadKey((k) => k + 1);
            } catch (err) {
                setFailure(err instanceof InventoryRequestError ? err.message : 'Unable to approve.');
            }
            return;
        }

        if (action === 'reject') {
            const reason = window.prompt('Reason for rejecting this request:');
            if (!reason) return;
            try {
                await inventoryFetch(`/inventory/material-requests/${id}/approve`, 'POST', { action: 'reject', reject_reason: reason });
                setReloadKey((k) => k + 1);
            } catch (err) {
                setFailure(err instanceof InventoryRequestError ? err.message : 'Unable to reject.');
            }
            return;
        }

        if (action === 'issue') {
            try {
                const detail = await inventoryFetch<{ request: RequestDetail }>(`/inventory/material-requests/${id}`);
                const issueLines = (detail.request.lines ?? [])
                    .map((line) => ({ line_id: line.id, quantity: Number(line.quantity_requested) - Number(line.quantity_issued) }))
                    .filter((line) => line.quantity > 0);

                if (!issueLines.length) {
                    setFailure('All lines on this request have already been issued.');
                    return;
                }
                await inventoryFetch(`/inventory/material-requests/${id}/issue`, 'POST', { lines: issueLines });
                setReloadKey((k) => k + 1);
            } catch (err) {
                setFailure(err instanceof InventoryRequestError ? err.message : 'Unable to issue materials.');
            }
        }
    };

    return (
        <AccessShell
            title="Material Requests"
            description="Requesters submit, managers approve, and store officers issue stock."
            breadcrumbs={[{ label: 'Inventory', href: '/inventory/items' }, { label: 'Material Requests' }]}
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
            {/* Stats */}
            <div className="mb-5 grid gap-4 sm:grid-cols-4">
                {stats.map((s) => (
                    <Card key={s.label}>
                        <CardContent className="p-4">
                            <p className="text-[11px] font-bold tracking-[0.06em] text-muted-foreground uppercase">{s.label}</p>
                            <p className="mt-1 font-mono text-xl font-bold text-foreground">{s.value}</p>
                        </CardContent>
                    </Card>
                ))}
            </div>

            {failure && <p className="mb-4 text-sm font-semibold text-destructive">{failure}</p>}

            {/* Warehouse filter */}
            <div className="mb-4 flex flex-wrap items-center gap-3">
                <div className="w-64">
                    <SearchableSelect
                        options={warehouses.map((w) => ({ value: String(w.id), label: `${w.name} (${w.code})` }))}
                        value={warehouseId}
                        onChange={setWarehouseId}
                        placeholder="All warehouses"
                        clearable
                    />
                </div>
            </div>

            <YajraTable
                ajaxUrl="/inventory/material-requests/data"
                params={params}
                columns={columns}
                order={[0, 'desc']}
                pageLength={25}
                reloadKey={reloadKey}
                emptyMessage="No material requests have been submitted yet."
                searchPlaceholder="Search by request no., requester, or department..."
                onAction={handleAction}
            />

            {/* View modal */}
            <Dialog open={isViewOpen} onOpenChange={setIsViewOpen}>
                <DialogContent className="sm:max-w-xl">
                    <DialogHeader>
                        <DialogTitle>{viewItem?.request_no ?? 'Request Details'}</DialogTitle>
                        <DialogDescription>
                            {viewItem?.requester} · {viewItem?.warehouse} · {viewItem?.status_label}
                        </DialogDescription>
                    </DialogHeader>
                    {viewItem?.purpose && <p className="text-sm text-muted-foreground">{viewItem.purpose}</p>}
                    <div className="overflow-x-auto rounded-lg border border-border">
                        <table className="w-full border-collapse text-sm">
                            <thead>
                                <tr>
                                    <th className={thCls}>Item</th>
                                    <th className={`${thCls} text-right`}>Requested</th>
                                    <th className={`${thCls} text-right`}>Reserved</th>
                                    <th className={`${thCls} text-right`}>Issued</th>
                                </tr>
                            </thead>
                            <tbody>
                                {(viewItem?.lines ?? []).length === 0 ? (
                                    <tr>
                                        <td colSpan={4} className="px-3 py-6 text-center text-sm text-muted-foreground">No lines loaded.</td>
                                    </tr>
                                ) : (
                                    viewItem?.lines.map((line) => (
                                        <tr key={line.id} className="hover:bg-muted/30">
                                            <td className={tdCls}>{line.item}</td>
                                            <td className={`${tdCls} text-right font-mono`}>{line.quantity_requested}</td>
                                            <td className={`${tdCls} text-right font-mono`}>{line.quantity_reserved}</td>
                                            <td className={`${tdCls} text-right font-mono`}>{line.quantity_issued}</td>
                                        </tr>
                                    ))
                                )}
                            </tbody>
                        </table>
                    </div>
                    <DialogFooter>
                        <Button variant="outline" onClick={() => setIsViewOpen(false)}>Close</Button>
                    </DialogFooter>
                </DialogContent>
            </Dialog>
        </AccessShell>
    );
}
