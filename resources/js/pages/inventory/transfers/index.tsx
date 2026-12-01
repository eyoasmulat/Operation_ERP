import { useMemo, useState } from 'react';
import { Head, usePage } from '@inertiajs/react';
import { Plus } from 'lucide-react';
import AccessShell from '@/components/access/access-shell';
import InventoryFilterBar, {
    emptyInventoryFilters,
    matchesInventoryFilters,
    type InventoryFilters,
} from '@/components/inventory/filters';
import { Badge, EmptyRow, Panel, selectClass, tdClass, thClass, tableClass } from '@/components/inventory/ui';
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

type Transfer = {
    id: number;
    created_at?: string | null;
    transfer_no: string;
    from_warehouse: string;
    to_warehouse: string;
    item: string;
    item_code: string;
    quantity: number;
    quantity_received: number | null;
    unit: string;
    transfer_date: string | null;
    status: string;
    status_label: string;
    status_badge: string;
    action: 'dispatch' | 'receive' | null;
    notes: string | null;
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
    transfers: Transfer[];
    warehouses: Array<{ id: number; code: string; name: string }>;
    items: ItemOption[];
    can: { create: boolean; dispatch: boolean; receive: boolean };
};

const statusTones = {
    draft: 'neutral',
    in_transit: 'amber',
    received: 'green',
    cancelled: 'red',
} as const;

export default function InventoryTransfersIndex() {
    const { transfers: initialTransfers, warehouses, items, can } = usePage<PageProps>().props;
    const [transfers, setTransfers] = useState<Transfer[]>(initialTransfers ?? []);
    const [filters, setFilters] = useState<InventoryFilters>(emptyInventoryFilters);
    const [isCreateOpen, setIsCreateOpen] = useState(false);
    const [form, setForm] = useState({ item_id: '', to_warehouse_id: '', quantity: '1', transfer_date: '', notes: '' });
    const [errors, setErrors] = useState<Record<string, string>>({});
    const [message, setMessage] = useState<string | null>(null);
    const [failure, setFailure] = useState<string | null>(null);
    const [isSaving, setIsSaving] = useState(false);

    const selectedItem = items.find((item) => String(item.id) === form.item_id) ?? null;
    const fromWarehouse = warehouses.find((warehouse) => warehouse.id === selectedItem?.warehouse_id)?.name ?? '—';

    const visibleTransfers = useMemo(
        () =>
            transfers.filter((transfer) =>
                matchesInventoryFilters(filters, transfer.created_at, [
                    transfer.transfer_no,
                    transfer.from_warehouse,
                    transfer.to_warehouse,
                    transfer.item,
                    transfer.item_code,
                    transfer.status_label,
                ])
            ),
        [filters, transfers]
    );

    const replaceTransfer = (updated: Transfer) => {
        setTransfers((current) => current.map((transfer) => (transfer.id === updated.id ? updated : transfer)));
    };

    const create = async (event: React.FormEvent) => {
        event.preventDefault();
        setIsSaving(true);
        setErrors({});
        setFailure(null);

        if (selectedItem && String(selectedItem.warehouse_id) === form.to_warehouse_id) {
            setFailure('Select a destination warehouse different from the source warehouse.');
            setIsSaving(false);
            return;
        }

        try {
            const response = await inventoryFetch<{ message: string; transfer: Transfer }>(
                '/inventory/transfers',
                'POST',
                {
                    item_id: Number(form.item_id),
                    to_warehouse_id: Number(form.to_warehouse_id),
                    quantity: Number(form.quantity),
                    transfer_date: form.transfer_date || null,
                    notes: form.notes || null,
                }
            );
            setTransfers((current) => [response.transfer, ...current]);
            setMessage(response.message ?? 'Transfer created.');
            setIsCreateOpen(false);
        } catch (error) {
            if (error instanceof InventoryRequestError) {
                setErrors(error.errors);
                setFailure(error.message);
            } else {
                setFailure('Unable to create the transfer.');
            }
        } finally {
            setIsSaving(false);
        }
    };

    const advance = async (transfer: Transfer, action: 'dispatch' | 'receive') => {
        setFailure(null);

        try {
            const response = await inventoryFetch<{ message: string; transfer: Transfer }>(
                `/inventory/transfers/${transfer.id}/${action}`,
                'POST'
            );
            replaceTransfer(response.transfer);
            setMessage(response.message ?? 'Transfer updated.');
        } catch (error) {
            setFailure(error instanceof InventoryRequestError ? error.message : 'Unable to update the transfer.');
        }
    };

    return (
        <AccessShell
            title="Stock Transfers"
            description="Move stock between warehouses with dispatch and receipt confirmation."
            breadcrumbs={[{ label: 'Inventory' }, { label: 'Stock Transfers' }]}
            actions={
                can.create ? (
                    <Button
                        size="sm"
                        onClick={() => {
                            setErrors({});
                            setFailure(null);
                            setForm({ item_id: '', to_warehouse_id: '', quantity: '1', transfer_date: '', notes: '' });
                            setIsCreateOpen(true);
                        }}
                    >
                        <Plus className="size-4" /> New Transfer
                    </Button>
                ) : undefined
            }
        >
            <Head title="Stock Transfers - Inventory" />

            <InventoryFilterBar
                filters={filters}
                onChange={setFilters}
                contentPlaceholder="Search transfer no., item or warehouse..."
            />
            {message && <p className="mb-4 text-sm font-semibold text-emerald-700">{message}</p>}
            {failure && <p className="mb-4 text-sm font-semibold text-destructive">{failure}</p>}

            <Panel>
                <div className="overflow-x-auto rounded-lg border border-border">
                    <table className={tableClass}>
                        <thead>
                            <tr>
                                <th className={thClass}>Transfer</th>
                                <th className={thClass}>From</th>
                                <th className={thClass}>To</th>
                                <th className={thClass}>Item</th>
                                <th className={thClass}>Qty</th>
                                <th className={thClass}>Status</th>
                                <th className={thClass}>Action</th>
                            </tr>
                        </thead>
                        <tbody>
                            {visibleTransfers.length === 0 ? (
                                <EmptyRow colSpan={7}>
                                    {transfers.length === 0
                                        ? 'No stock transfers have been created.'
                                        : 'No stock transfers match the current filters.'}
                                </EmptyRow>
                            ) : (
                                visibleTransfers.map((transfer) => (
                                    <tr key={transfer.id}>
                                        <td className={`${tdClass} font-mono text-xs font-bold`}>{transfer.transfer_no}</td>
                                        <td className={tdClass}>{transfer.from_warehouse}</td>
                                        <td className={tdClass}>{transfer.to_warehouse}</td>
                                        <td className={tdClass}>
                                            <span className="block font-semibold text-foreground">{transfer.item}</span>
                                            <span className="font-mono text-[11px] text-muted-foreground">
                                                {transfer.item_code}
                                            </span>
                                        </td>
                                        <td className={`${tdClass} font-bold`}>
                                            {transfer.quantity} {transfer.unit}
                                        </td>
                                        <td className={tdClass}>
                                            <Badge tone={statusTones[transfer.status as keyof typeof statusTones] ?? 'neutral'}>
                                                {transfer.status_label}
                                            </Badge>
                                        </td>
                                        <td className={tdClass}>
                                            {transfer.action === 'dispatch' && can.dispatch && (
                                                <Button size="sm" variant="secondary" onClick={() => advance(transfer, 'dispatch')}>
                                                    Dispatch
                                                </Button>
                                            )}
                                            {transfer.action === 'receive' && can.receive && (
                                                <Button size="sm" variant="secondary" onClick={() => advance(transfer, 'receive')}>
                                                    Receive
                                                </Button>
                                            )}
                                            {!transfer.action && <span className="text-xs text-muted-foreground">—</span>}
                                        </td>
                                    </tr>
                                ))
                            )}
                        </tbody>
                    </table>
                </div>
            </Panel>

            <Dialog open={isCreateOpen} onOpenChange={setIsCreateOpen}>
                <DialogContent className="sm:max-w-lg">
                    <DialogHeader>
                        <DialogTitle>New Stock Transfer</DialogTitle>
                        <DialogDescription>Move stock from one warehouse to another.</DialogDescription>
                    </DialogHeader>
                    <form id="transfer-form" onSubmit={create} className="grid gap-4 sm:grid-cols-2">
                        <div className="sm:col-span-2">
                            <Label htmlFor="transfer-item">Item *</Label>
                            <select
                                id="transfer-item"
                                className={selectClass}
                                value={form.item_id}
                                onChange={(event) => setForm({ ...form, item_id: event.target.value })}
                                aria-invalid={Boolean(errors.item_id)}
                            >
                                <option value="">Select item</option>
                                {items.map((item) => (
                                    <option key={item.id} value={item.id}>
                                        {item.name} ({item.code}) — {item.quantity} {item.unit}
                                    </option>
                                ))}
                            </select>
                            {errors.item_id && <p className="mt-1 text-xs text-destructive">{errors.item_id}</p>}
                        </div>
                        <div>
                            <Label htmlFor="transfer-from">From Warehouse</Label>
                            <Input id="transfer-from" value={fromWarehouse} readOnly className="bg-muted/40" />
                        </div>
                        <div>
                            <Label htmlFor="transfer-to">To Warehouse *</Label>
                            <select
                                id="transfer-to"
                                className={selectClass}
                                value={form.to_warehouse_id}
                                onChange={(event) => setForm({ ...form, to_warehouse_id: event.target.value })}
                                aria-invalid={Boolean(errors.to_warehouse_id)}
                            >
                                <option value="">Select warehouse</option>
                                {warehouses
                                    .filter((warehouse) => warehouse.id !== selectedItem?.warehouse_id)
                                    .map((warehouse) => (
                                        <option key={warehouse.id} value={warehouse.id}>
                                            {warehouse.name}
                                        </option>
                                    ))}
                            </select>
                            {errors.to_warehouse_id && (
                                <p className="mt-1 text-xs text-destructive">{errors.to_warehouse_id}</p>
                            )}
                        </div>
                        <div>
                            <Label htmlFor="transfer-quantity">Quantity *</Label>
                            <Input
                                id="transfer-quantity"
                                type="number"
                                min="0.0001"
                                step="0.0001"
                                value={form.quantity}
                                onChange={(event) => setForm({ ...form, quantity: event.target.value })}
                                aria-invalid={Boolean(errors.quantity)}
                            />
                            {errors.quantity && <p className="mt-1 text-xs text-destructive">{errors.quantity}</p>}
                        </div>
                        <div>
                            <Label htmlFor="transfer-date">Transfer Date</Label>
                            <Input
                                id="transfer-date"
                                type="date"
                                value={form.transfer_date}
                                onChange={(event) => setForm({ ...form, transfer_date: event.target.value })}
                            />
                        </div>
                        <div className="sm:col-span-2">
                            <Label htmlFor="transfer-notes">Notes</Label>
                            <Textarea
                                id="transfer-notes"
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
                        <Button type="submit" form="transfer-form" disabled={isSaving}>
                            {isSaving ? 'Saving…' : 'Save Transfer'}
                        </Button>
                    </DialogFooter>
                </DialogContent>
            </Dialog>
        </AccessShell>
    );
}
