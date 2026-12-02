import { useState } from 'react';
import { Head, usePage } from '@inertiajs/react';
import { CheckCircle2, Plus, Truck, Warehouse } from 'lucide-react';
import AccessShell from '@/components/access/access-shell';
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
import { Input } from '@/components/shadcn/input';
import { Label } from '@/components/shadcn/label';
import { Textarea } from '@/components/shadcn/textarea';
import { InventoryRequestError, inventoryFetch } from '@/lib/inventory-request';

type ItemOption = {
    id: number;
    code: string;
    name: string;
    unit: string;
    warehouse_id: number;
    quantity: number;
};

type Stat = { label: string; value: number };

type PageProps = {
    warehouses: Array<{ id: number; code: string; name: string }>;
    items: ItemOption[];
    stats: Stat[];
    can: { create: boolean; dispatch: boolean; receive: boolean };
};

const selectCls = 'flex h-9 w-full rounded-md border border-input bg-background px-3 py-1 text-sm shadow-sm focus:outline-none focus:ring-1 focus:ring-ring';

const columns: YajraColumn[] = [
    { data: 'transfer_no',     title: 'Transfer',  className: 'font-mono' },
    { data: 'route_cell',      title: 'Route',      orderable: false, searchable: false },
    { data: 'item_label',      title: 'Item',       orderable: false, searchable: false },
    { data: 'quantity',        title: 'Qty',        className: 'text-right' },
    { data: 'transfer_date',   title: 'Date' },
    { data: 'status_badge',    title: 'Status',     orderable: false, searchable: false },
    { data: 'actions',        title: 'Actions',            orderable: false, searchable: false, className: 'text-right w-32' },
];

const statIcons = [Truck, Warehouse, Truck, CheckCircle2];

export default function InventoryTransfersIndex() {
    const { warehouses, items, stats, can } = usePage<PageProps>().props;
    const [reloadKey, setReloadKey] = useState(0);
    const [isCreateOpen, setIsCreateOpen] = useState(false);
    const [form, setForm] = useState({ item_id: '', to_warehouse_id: '', quantity: '1', transfer_date: '', notes: '' });
    const [errors, setErrors] = useState<Record<string, string>>({});
    const [failure, setFailure] = useState<string | null>(null);
    const [isSaving, setIsSaving] = useState(false);

    const selectedItem = items.find((item) => String(item.id) === form.item_id) ?? null;
    const fromWarehouse = warehouses.find((warehouse) => warehouse.id === selectedItem?.warehouse_id)?.name ?? '—';

    const openCreate = () => {
        setErrors({});
        setFailure(null);
        setForm({ item_id: '', to_warehouse_id: '', quantity: '1', transfer_date: '', notes: '' });
        setIsCreateOpen(true);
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
            await inventoryFetch('/inventory/transfers', 'POST', {
                item_id: Number(form.item_id),
                to_warehouse_id: Number(form.to_warehouse_id),
                quantity: Number(form.quantity),
                transfer_date: form.transfer_date || null,
                notes: form.notes || null,
            });
            setIsCreateOpen(false);
            setReloadKey((k) => k + 1);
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

    const handleAction = async (action: string, dataset: DOMStringMap) => {
        const id = dataset.id;
        if (!id || (action !== 'dispatch' && action !== 'receive')) return;

        setFailure(null);

        try {
            await inventoryFetch(`/inventory/transfers/${id}/${action}`, 'POST');
            setReloadKey((k) => k + 1);
        } catch (error) {
            setFailure(error instanceof InventoryRequestError ? error.message : 'Unable to update the transfer.');
        }
    };

    return (
        <AccessShell
            title="Stock Transfers"
            description="Move stock between warehouses with two-phase dispatch and receipt confirmation."
            breadcrumbs={[{ label: 'Inventory', href: '/inventory/items' }, { label: 'Stock Transfers' }]}
            actions={can.create ? (
                <Button size="sm" onClick={openCreate}>
                    <Plus className="size-4" /> New Transfer
                </Button>
            ) : undefined}
        >
            <Head title="Stock Transfers - Inventory" />

            {/* Stats */}
            <div className="mb-5 grid gap-4 sm:grid-cols-2 lg:grid-cols-4">
                {(stats ?? []).map((stat, index) => {
                    const Icon = statIcons[index % statIcons.length];
                    return (
                        <Card key={stat.label}>
                            <CardContent className="flex items-start justify-between p-4">
                                <div>
                                    <p className="text-[11px] font-bold tracking-[0.06em] text-muted-foreground uppercase">{stat.label}</p>
                                    <p className="mt-1 font-mono text-xl font-bold text-foreground">{stat.value}</p>
                                </div>
                                <span className="grid size-9 place-items-center rounded-lg bg-[#E8F1FF] text-[#003F94]">
                                    <Icon className="size-4" />
                                </span>
                            </CardContent>
                        </Card>
                    );
                })}
            </div>

            {failure && (
                <p className="mb-4 rounded-xl border border-[#FECDCA] bg-[#FEF3F2] px-4 py-2.5 text-sm font-semibold text-[#B42318]">
                    {failure}
                </p>
            )}

            <div className="overflow-hidden rounded-2xl border border-border bg-card">
                <div className="flex flex-wrap items-center justify-between gap-2 border-b border-border px-5 py-4">
                    <div>
                        <h2 className="text-sm font-bold text-foreground">Transfer register</h2>
                        <p className="mt-0.5 text-xs text-muted-foreground">
                            Dispatch records the source stock-out; receive records the destination stock-in.
                        </p>
                    </div>
                </div>
                <div className="p-4">
                    <YajraTable
                        ajaxUrl="/inventory/transfers/data"
                        columns={columns}
                        order={[0, 'desc']}
                        pageLength={25}
                        reloadKey={reloadKey}
                        emptyMessage="No stock transfers have been created."
                        searchPlaceholder="Search transfer no..."
                        onAction={handleAction}
                    />
                </div>
            </div>

            {/* How it works strip */}
            <div className="mt-5 grid gap-4 sm:grid-cols-3">
                <div className="rounded-xl border border-border bg-card p-4">
                    <span className="grid size-8 place-items-center rounded-lg bg-[#EEF3FA] text-[#5B6B86]">
                        <Warehouse className="size-4" />
                    </span>
                    <p className="mt-2 text-[13px] font-bold text-foreground">1 · Create</p>
                    <p className="mt-0.5 text-[12px] leading-snug text-muted-foreground">
                        Pick the item and a destination warehouse different from the source. Stock is untouched while the transfer is a draft.
                    </p>
                </div>
                <div className="rounded-xl border border-border bg-card p-4">
                    <span className="grid size-8 place-items-center rounded-lg bg-[#FFF1CF] text-[#6B4200]">
                        <Truck className="size-4" />
                    </span>
                    <p className="mt-2 text-[13px] font-bold text-foreground">2 · Dispatch</p>
                    <p className="mt-0.5 text-[12px] leading-snug text-muted-foreground">
                        Dispatching records the stock-out at the source warehouse. While in transit the stock is unavailable at both ends.
                    </p>
                </div>
                <div className="rounded-xl border border-border bg-card p-4">
                    <span className="grid size-8 place-items-center rounded-lg bg-[#ECFDF3] text-[#067647]">
                        <CheckCircle2 className="size-4" />
                    </span>
                    <p className="mt-2 text-[13px] font-bold text-foreground">3 · Receive</p>
                    <p className="mt-0.5 text-[12px] leading-snug text-muted-foreground">
                        Receiving confirms the destination stock-in and closes the transfer.
                    </p>
                </div>
            </div>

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
                                className={selectCls}
                                value={form.item_id}
                                onChange={(event) => setForm({ ...form, item_id: event.target.value })}
                                aria-invalid={Boolean(errors.item_id)}
                                required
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
                                className={selectCls}
                                value={form.to_warehouse_id}
                                onChange={(event) => setForm({ ...form, to_warehouse_id: event.target.value })}
                                aria-invalid={Boolean(errors.to_warehouse_id)}
                                required
                            >
                                <option value="">Select warehouse</option>
                                {warehouses
                                    .filter((warehouse) => warehouse.id !== selectedItem?.warehouse_id)
                                    .map((warehouse) => (
                                        <option key={warehouse.id} value={warehouse.id}>
                                            {warehouse.name} ({warehouse.code})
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
                                required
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
                    {failure && <p className="text-xs font-medium text-destructive">{failure}</p>}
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
