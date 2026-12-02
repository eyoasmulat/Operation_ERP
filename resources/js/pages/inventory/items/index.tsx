import { useMemo, useState } from 'react';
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
import { Input } from '@/components/shadcn/input';
import { Label } from '@/components/shadcn/label';
import { Textarea } from '@/components/shadcn/textarea';
import { InventoryRequestError, inventoryFetch } from '@/lib/inventory-request';

type Stat  = { label: string; value: number | string };
type Category  = { id: number; name: string; code: string; track_individually: boolean };
type Warehouse = { id: number; code: string; name: string };

type Movement = {
    id: number;
    movement_no: string;
    type_label: string;
    quantity: number;
    balance_after: number;
    reference: string | null;
    performer: string | null;
    moved_at: string;
};

type ItemDetail = {
    id: number;
    code: string;
    name: string;
    description: string | null;
    brand: string | null;
    category_name: string;
    warehouse_name: string;
    unit: string;
    quantity: number;
    reserved_quantity: number;
    available_quantity: number;
    reorder_level: number;
    expiry_date: string | null;
    condition_label: string | null;
    item_status_label: string;
    stock_status_label: string;
    image_url: string | null;
    document_name: string | null;
    document_url: string | null;
    warehouse_id: number;
};

type PageProps = {
    stats: Stat[];
    categories: Category[];
    warehouses: Warehouse[];
    units: string[];
    brands: string[];
    material_types: Array<{ id: number; name: string; description: string | null }>;
    can: { create: boolean; edit: boolean; archive: boolean; export: boolean };
};

const columns: YajraColumn[] = [
    { data: 'item_details',       title: 'Item / Code',   orderable: false, searchable: true  },
    { data: 'category_name',      title: 'Category',      orderable: false, searchable: false },
    { data: 'warehouse_name',     title: 'Warehouse',     orderable: false, searchable: false },
    { data: 'quantity',           title: 'On Hand',       orderable: false, searchable: false, className: 'text-right' },
    { data: 'item_status_badge',  title: 'Item Status',   orderable: false, searchable: false },
    { data: 'stock_status_badge', title: 'Stock Status',  orderable: false, searchable: false },
    { data: 'actions',            title: 'Actions',       orderable: false, searchable: false, className: 'text-right' },
];

const selectCls = 'flex h-9 w-full rounded-md border border-input bg-background px-3 py-1 text-sm shadow-sm focus:outline-none focus:ring-1 focus:ring-ring';
const thCls = 'px-3 py-2 text-left text-[11px] font-bold tracking-[0.06em] text-muted-foreground uppercase bg-muted/50 border-b border-border';
const tdCls = 'px-3 py-2.5 text-sm border-b border-border';

export default function InventoryItemsIndex() {
    const { stats, categories, warehouses, units, brands, material_types, can } = usePage<PageProps>().props;

    const [reloadKey, setReloadKey] = useState(0);
    const [categoryId, setCategoryId] = useState('');
    const [warehouseId, setWarehouseId] = useState('');
    const [stockStatus, setStockStatus] = useState('');
    const [brand, setBrand] = useState('');
    const [materialTypeId, setMaterialTypeId] = useState('');

    // View modal
    const [viewItem, setViewItem] = useState<ItemDetail | null>(null);
    const [movements, setMovements] = useState<Movement[]>([]);
    const [isViewOpen, setIsViewOpen] = useState(false);

    // Stock-in modal
    const [isStockOpen, setIsStockOpen] = useState(false);
    const [stockItemId, setStockItemId] = useState('');
    const [stockWarehouseId, setStockWarehouseId] = useState('');
    const [stockItemOptions, setStockItemOptions] = useState<Array<{ id: number; code: string; name: string; warehouse_id: number; quantity: number | string; unit: string }>>([]);
    const [isLoadingItems, setIsLoadingItems] = useState(false);
    const [stockForm, setStockForm] = useState({ quantity: '1', moved_at: '', reference: '', notes: '' });
    const [stockErrors, setStockErrors] = useState<Record<string, string>>({});
    const [isSavingStock, setIsSavingStock] = useState(false);

    // Edit modal
    const [isEditOpen, setIsEditOpen] = useState(false);
    const [editId, setEditId] = useState<number | null>(null);
    const [editForm, setEditForm] = useState({ name: '', unit: '', reorder_level: '', expiry_date: '', brand: '', description: '' });
    const [editErrors, setEditErrors] = useState<Record<string, string>>({});
    const [isSavingEdit, setIsSavingEdit] = useState(false);

    const [failure, setFailure] = useState<string | null>(null);

    const params = useMemo((): Record<string, string> => {
        const p: Record<string, string> = {};
        if (categoryId)  p.category_id  = categoryId;
        if (warehouseId) p.warehouse_id  = warehouseId;
        if (stockStatus) p.stock_status  = stockStatus;
        if (brand)       p.brand = brand;
        if (materialTypeId) p.material_type_id = materialTypeId;
        return p;
    }, [categoryId, warehouseId, stockStatus, brand, materialTypeId]);

    // ── handlers ──────────────────────────────────────────────────────────────

    /**
     * Opens the Stock In modal. Loads the full item list from
     * /inventory/items/list so the dropdown is populated (items are no
     * longer passed as page props since the table moved server-side).
     * Pass an itemId to pre-select a row's item.
     */
    const openStockModal = async (itemId = '', warehouseId = '') => {
        setStockItemId(itemId);
        setStockWarehouseId(warehouseId);
        setStockForm({ quantity: '1', moved_at: '', reference: '', notes: '' });
        setStockErrors({});
        setFailure(null);
        setIsStockOpen(true);

        setIsLoadingItems(true);
        try {
            const res = await inventoryFetch<{
                items: Array<{ id: number; code: string; name: string; warehouse_id: number; quantity: number | string; unit: string }>;
            }>('/inventory/items/list');
            setStockItemOptions(res.items ?? []);
            // If no item was pre-selected but a warehouse was given, keep it; otherwise nothing yet.
            if (!itemId) {
                setStockWarehouseId('');
            }
        } catch {
            setFailure('Unable to load items for the dropdown. Try again.');
        } finally {
            setIsLoadingItems(false);
        }
    };

    /** Fired when the user picks an item in the stock-in dropdown. */
    const handleStockItemChange = (itemId: string) => {
        setStockItemId(itemId);
        const selected = stockItemOptions.find((option) => String(option.id) === itemId);
        // Stock-in always goes to the item's registered warehouse.
        setStockWarehouseId(selected ? String(selected.warehouse_id) : '');
    };

    const handleAction = async (action: string, dataset: DOMStringMap) => {
        setFailure(null);

        const id = dataset.id;
        if (!id) {
            setFailure('Invalid item ID.');
            return;
        }

        if (action === 'view') {
            setIsViewOpen(true);
            setViewItem(null);
            setMovements([]);
            try {
                const res = await inventoryFetch<{ item: ItemDetail; movements: Movement[] }>(`/inventory/items/${id}`);
                setViewItem(res.item);
                setMovements(res.movements ?? []);
            } catch { setFailure('Unable to load item details.'); }
            return;
        }

        if (action === 'stock') {
            await openStockModal(id, String(dataset.warehouse ?? ''));
            return;
        }

        if (action === 'edit') {
            try {
                const res = await inventoryFetch<{ item: ItemDetail }>(`/inventory/items/${id}`);
                const i = res.item;
                setEditId(Number(id));
                setEditForm({
                    name: i.name,
                    unit: i.unit,
                    reorder_level: String(i.reorder_level ?? 0),
                    expiry_date: i.expiry_date ?? '',
                    brand: i.brand ?? '',
                    description: i.description ?? '',
                });
                setEditErrors({});
                setIsEditOpen(true);
            } catch { setFailure('Unable to load item.'); }
            return;
        }

        if (action === 'delete') {
            if (!window.confirm(`Delete item "${dataset.name ?? ''}"?`)) return;
            try {
                await inventoryFetch(`/inventory/items/${id}`, 'DELETE');
                setReloadKey((k) => k + 1);
            } catch (err) {
                setFailure(err instanceof InventoryRequestError ? err.message : 'Unable to delete item.');
            }
        }
    };

    const saveStock = async (e: React.FormEvent) => {
        e.preventDefault();

        if (!stockItemId) {
            setStockErrors({ item_id: 'Select an item before recording stock in.' });
            return;
        }
        if (!stockWarehouseId) {
            setStockErrors({ item_id: 'Could not determine the warehouse for this item. Please select the item again.' });
            return;
        }

        setIsSavingStock(true);
        setStockErrors({});
        try {
            await inventoryFetch(`/inventory/items/${stockItemId}/stock-in`, 'POST', {
                warehouse_id: Number(stockWarehouseId),
                quantity: Number(stockForm.quantity),
                moved_at: stockForm.moved_at || null,
                reference: stockForm.reference || null,
                notes: stockForm.notes || null,
            });
            setIsStockOpen(false);
            setReloadKey((k) => k + 1);
        } catch (err) {
            if (err instanceof InventoryRequestError) setStockErrors(err.errors);
            setFailure(err instanceof InventoryRequestError ? err.message : 'Unable to record stock in.');
        } finally { setIsSavingStock(false); }
    };

    const saveEdit = async (e: React.FormEvent) => {
        e.preventDefault();
        if (!editId) return;
        setIsSavingEdit(true);
        setEditErrors({});
        try {
            await inventoryFetch(`/inventory/items/${editId}`, 'PUT', editForm);
            setIsEditOpen(false);
            setReloadKey((k) => k + 1);
        } catch (err) {
            if (err instanceof InventoryRequestError) setEditErrors(err.errors);
            setFailure(err instanceof InventoryRequestError ? err.message : 'Unable to update item.');
        } finally { setIsSavingEdit(false); }
    };

    // ── render ─────────────────────────────────────────────────────────────────
    return (
        <AccessShell
            title="Items"
            description="One central register for warehouse stock and individually managed equipment."
            breadcrumbs={[{ label: 'Inventory', href: '/inventory/items' }, { label: 'Items' }]}
            actions={
                <div className="flex flex-wrap gap-2">
                    {can.edit && (
                        <Button size="sm" variant="outline" onClick={() => openStockModal()}>
                            <Plus className="size-4" /> Add Stock
                        </Button>
                    )}
                    {can.create && (
                        <Button size="sm" asChild>
                            <Link href="/inventory/items/create"><Plus className="size-4" /> Add Item</Link>
                        </Button>
                    )}
                </div>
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

            {/* Filters */}
            <div className="mb-4 flex flex-wrap gap-3">
                <div className="w-52">
                    <SearchableSelect options={categories.map((c) => ({ value: String(c.id), label: c.name }))} value={categoryId} onChange={setCategoryId} placeholder="All categories" clearable />
                </div>
                <div className="w-52">
                    <SearchableSelect options={warehouses.map((w) => ({ value: String(w.id), label: `${w.name} (${w.code})` }))} value={warehouseId} onChange={setWarehouseId} placeholder="All warehouses" clearable />
                </div>
                <div className="w-44">
                    <select value={stockStatus} onChange={(e) => setStockStatus(e.target.value)} className={selectCls}>
                        <option value="">All stock</option>
                        <option value="in_stock">In Stock</option>
                        <option value="low_stock">Low Stock</option>
                        <option value="out_of_stock">Out of Stock</option>
                    </select>
                </div>
                <div className="w-44">
                    <select value={brand} onChange={(e) => setBrand(e.target.value)} className={selectCls}>
                        <option value="">All brands</option>
                        {brands.map((b) => (
                            <option key={b} value={b}>{b}</option>
                        ))}
                    </select>
                </div>
                <div className="w-52">
                    <select value={materialTypeId} onChange={(e) => setMaterialTypeId(e.target.value)} className={selectCls}>
                        <option value="">All material types</option>
                        {material_types.map((mt) => (
                            <option key={mt.id} value={mt.id}>{mt.name}</option>
                        ))}
                    </select>
                </div>
            </div>

            <YajraTable
                ajaxUrl="/inventory/items/data"
                params={params}
                columns={columns}
                order={[0, 'asc']}
                pageLength={25}
                reloadKey={reloadKey}
                emptyMessage="No items found."
                searchPlaceholder="Search by item name or code..."
                onAction={handleAction}
            />

            {/* ── View modal ───────────────────────────────────────────────── */}
            <Dialog open={isViewOpen} onOpenChange={setIsViewOpen}>
                <DialogContent className="sm:max-w-2xl max-h-[90vh] overflow-y-auto">
                    <DialogHeader>
                        <DialogTitle>{viewItem?.name ?? 'Item Details'}</DialogTitle>
                        <DialogDescription>
                            {viewItem && <span className="font-mono text-xs">{viewItem.code} · {viewItem.category_name} · {viewItem.warehouse_name}</span>}
                        </DialogDescription>
                    </DialogHeader>
                    {viewItem && (
                        <div className="space-y-4">
                            <div className="grid gap-3 sm:grid-cols-3">
                                {[['On Hand', viewItem.quantity + ' ' + viewItem.unit], ['Reserved', viewItem.reserved_quantity], ['Available', viewItem.available_quantity]].map(([label, val]) => (
                                    <div key={String(label)} className="rounded-lg bg-muted/40 p-3">
                                        <p className="text-[10px] font-bold uppercase text-muted-foreground">{label}</p>
                                        <p className="text-lg font-black text-foreground">{val}</p>
                                    </div>
                                ))}
                            </div>
                            <div className="grid gap-2 text-sm sm:grid-cols-2">
                                {[['Status', viewItem.item_status_label], ['Stock', viewItem.stock_status_label], ['Brand', viewItem.brand ?? '—'], ['Condition', viewItem.condition_label ?? '—'], ['Expiry', viewItem.expiry_date ?? 'None'], ['Reorder Level', viewItem.reorder_level]].map(([k, v]) => (
                                    <div key={String(k)} className="flex justify-between rounded-lg border border-border bg-card p-2.5">
                                        <span className="text-muted-foreground">{k}</span>
                                        <span className="font-semibold">{v}</span>
                                    </div>
                                ))}
                            </div>
                            {viewItem.document_url && (
                                <a href={viewItem.document_url} className="text-sm font-semibold text-primary hover:underline">
                                    Download {viewItem.document_name ?? 'document'}
                                </a>
                            )}
                            <div>
                                <h3 className="mb-2 text-sm font-bold text-foreground">Recent Movements</h3>
                                {movements.length === 0 ? (
                                    <p className="text-xs text-muted-foreground">No movements recorded yet.</p>
                                ) : (
                                    <div className="overflow-x-auto rounded-lg border border-border">
                                        <table className="w-full border-collapse text-sm">
                                            <thead>
                                                <tr>
                                                    <th className={thCls}>Movement #</th>
                                                    <th className={thCls}>Type</th>
                                                    <th className={`${thCls} text-right`}>Qty</th>
                                                    <th className={`${thCls} text-right`}>Balance</th>
                                                    <th className={thCls}>Date</th>
                                                </tr>
                                            </thead>
                                            <tbody>
                                                {movements.map((m) => (
                                                    <tr key={m.id} className="hover:bg-muted/30">
                                                        <td className={`${tdCls} font-mono text-xs`}>{m.movement_no}</td>
                                                        <td className={tdCls}>{m.type_label}</td>
                                                        <td className={`${tdCls} text-right font-mono font-semibold ${Number(m.quantity) >= 0 ? 'text-emerald-700' : 'text-rose-700'}`}>{Number(m.quantity) > 0 ? '+' : ''}{m.quantity}</td>
                                                        <td className={`${tdCls} text-right font-mono`}>{m.balance_after}</td>
                                                        <td className={`${tdCls} text-xs text-muted-foreground`}>{m.moved_at ? new Date(m.moved_at).toLocaleDateString() : '—'}</td>
                                                    </tr>
                                                ))}
                                            </tbody>
                                        </table>
                                    </div>
                                )}
                            </div>
                        </div>
                    )}
                    <DialogFooter>
                        <Button variant="outline" onClick={() => setIsViewOpen(false)}>Close</Button>
                    </DialogFooter>
                </DialogContent>
            </Dialog>

            {/* ── Stock In modal ───────────────────────────────────────────── */}
            <Dialog open={isStockOpen} onOpenChange={setIsStockOpen}>
                <DialogContent className="sm:max-w-md">
                    <DialogHeader>
                        <DialogTitle>Stock In</DialogTitle>
                        <DialogDescription>Increase stock for an existing item. Creates an immutable movement.</DialogDescription>
                    </DialogHeader>
                    <form id="stock-form" onSubmit={saveStock} className="grid gap-4 sm:grid-cols-2">
                        <div className="sm:col-span-2">
                            <Label htmlFor="si-item">Item <span className="text-destructive">*</span></Label>
                            <select id="si-item" className={selectCls} value={stockItemId} required
                                disabled={isLoadingItems}
                                onChange={(e) => handleStockItemChange(e.target.value)}>
                                <option value="">{isLoadingItems ? 'Loading items…' : 'Select item'}</option>
                                {stockItemOptions.map((item) => (
                                    <option key={item.id} value={item.id}>
                                        {item.name} ({item.code}) — {item.quantity} {item.unit}
                                    </option>
                                ))}
                            </select>
                            {stockErrors.item_id && <p className="mt-1 text-xs text-destructive">{stockErrors.item_id}</p>}
                            {stockItemOptions.length === 0 && !isLoadingItems && (
                                <p className="mt-1 text-[11px] text-muted-foreground">No items available to receive stock.</p>
                            )}
                        </div>
                        <div className="sm:col-span-2">
                            <Label htmlFor="si-warehouse">Warehouse (auto — from the item's location)</Label>
                            <select id="si-warehouse" className={selectCls} value={stockWarehouseId} disabled>
                                <option value="">{stockWarehouseId ? '' : 'Select an item first'}</option>
                                {warehouses.filter((w) => String(w.id) === stockWarehouseId).map((w) => (
                                    <option key={w.id} value={w.id}>{w.name} ({w.code})</option>
                                ))}
                            </select>
                            <p className="mt-1 text-[11px] text-muted-foreground">
                                Stock-in is recorded in the item's registered warehouse; use Transfers to move it elsewhere.
                            </p>
                        </div>
                        <div>
                            <Label htmlFor="si-qty">Quantity <span className="text-destructive">*</span></Label>
                            <Input id="si-qty" type="number" min="0.0001" step="0.0001" required value={stockForm.quantity} onChange={(e) => setStockForm({ ...stockForm, quantity: e.target.value })} />
                            {stockErrors.quantity && <p className="mt-1 text-xs text-destructive">{stockErrors.quantity}</p>}
                        </div>
                        <div>
                            <Label htmlFor="si-date">Transaction Date</Label>
                            <Input id="si-date" type="date" value={stockForm.moved_at} onChange={(e) => setStockForm({ ...stockForm, moved_at: e.target.value })} />
                        </div>
                        <div className="sm:col-span-2">
                            <Label htmlFor="si-ref">Reference</Label>
                            <Input id="si-ref" placeholder="PO / GRN / delivery note" value={stockForm.reference} onChange={(e) => setStockForm({ ...stockForm, reference: e.target.value })} />
                        </div>
                        <div className="sm:col-span-2">
                            <Label htmlFor="si-notes">Notes</Label>
                            <Textarea id="si-notes" rows={2} value={stockForm.notes} onChange={(e) => setStockForm({ ...stockForm, notes: e.target.value })} />
                        </div>
                    </form>
                    <DialogFooter>
                        <Button variant="outline" onClick={() => setIsStockOpen(false)}>Cancel</Button>
                        <Button type="submit" form="stock-form" disabled={isSavingStock}>{isSavingStock ? 'Saving…' : 'Save Stock In'}</Button>
                    </DialogFooter>
                </DialogContent>
            </Dialog>

            {/* ── Edit modal ───────────────────────────────────────────────── */}
            <Dialog open={isEditOpen} onOpenChange={setIsEditOpen}>
                <DialogContent className="sm:max-w-lg">
                    <DialogHeader>
                        <DialogTitle>Edit Item</DialogTitle>
                        <DialogDescription>Update item details. Code and category cannot be changed.</DialogDescription>
                    </DialogHeader>
                    <form id="edit-form" onSubmit={saveEdit} className="grid gap-4 sm:grid-cols-2">
                        <div className="sm:col-span-2">
                            <Label htmlFor="ed-name">Name <span className="text-destructive">*</span></Label>
                            <Input id="ed-name" required value={editForm.name} onChange={(e) => setEditForm({ ...editForm, name: e.target.value })} />
                            {editErrors.name && <p className="mt-1 text-xs text-destructive">{editErrors.name}</p>}
                        </div>
                        <div>
                            <Label htmlFor="ed-unit">Unit</Label>
                            <select id="ed-unit" className={selectCls} value={editForm.unit} onChange={(e) => setEditForm({ ...editForm, unit: e.target.value })}>
                                {units.map((u) => <option key={u} value={u}>{u}</option>)}
                            </select>
                        </div>
                        <div>
                            <Label htmlFor="ed-reorder">Reorder Level</Label>
                            <Input id="ed-reorder" type="number" min="0" step="0.01" value={editForm.reorder_level} onChange={(e) => setEditForm({ ...editForm, reorder_level: e.target.value })} />
                        </div>
                        <div>
                            <Label htmlFor="ed-expiry">Expiry Date</Label>
                            <Input id="ed-expiry" type="date" value={editForm.expiry_date} onChange={(e) => setEditForm({ ...editForm, expiry_date: e.target.value })} />
                        </div>
                        <div>
                            <Label htmlFor="ed-brand">Brand</Label>
                            <Input id="ed-brand" value={editForm.brand} onChange={(e) => setEditForm({ ...editForm, brand: e.target.value })} />
                        </div>
                        <div className="sm:col-span-2">
                            <Label htmlFor="ed-desc">Description</Label>
                            <Textarea id="ed-desc" rows={2} value={editForm.description} onChange={(e) => setEditForm({ ...editForm, description: e.target.value })} />
                        </div>
                    </form>
                    <DialogFooter>
                        <Button variant="outline" onClick={() => setIsEditOpen(false)}>Cancel</Button>
                        <Button type="submit" form="edit-form" disabled={isSavingEdit}>{isSavingEdit ? 'Saving…' : 'Save Changes'}</Button>
                    </DialogFooter>
                </DialogContent>
            </Dialog>
        </AccessShell>
    );
}
