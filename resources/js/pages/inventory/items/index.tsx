import { useMemo, useState } from 'react';
import { Head, usePage } from '@inertiajs/react';
import { Eye, Pencil, Plus, Trash2 } from 'lucide-react';
import AccessShell from '@/components/access/access-shell';
import StatCards, { type Stat } from '@/components/crm/stat-cards';
import { Badge, EmptyRow, Notice, Panel, selectClass, tdClass, thClass, tableClass } from '@/components/inventory/ui';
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

type Category = { id: number; name: string; code: string; track_individually: boolean };
type Warehouse = { id: number; code: string; name: string };

type Item = {
    id: number;
    code: string;
    name: string;
    description: string | null;
    brand: string | null;
    category_id: number;
    category_name: string;
    category_code: string;
    track_individually: boolean;
    warehouse_id: number;
    warehouse_name: string;
    unit: string;
    quantity: number;
    reserved_quantity: number;
    available_quantity: number;
    reorder_level: number;
    expiry_date: string | null;
    condition: string | null;
    condition_label: string | null;
    item_status: string;
    item_status_label: string;
    item_status_badge: string;
    stock_status: string;
    stock_status_label: string;
    stock_status_badge: string;
    image_url: string | null;
    document_name: string | null;
    document_url: string | null;
};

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

type PageProps = {
    items: Item[];
    categories: Category[];
    warehouses: Warehouse[];
    units: string[];
    stats: Stat[];
    filters: { search: string; category_id: string; warehouse_id: string; stock_status: string };
    can: { create: boolean; edit: boolean; archive: boolean; export: boolean };
};

type ItemForm = {
    name: string;
    category_id: string;
    warehouse_id: string;
    unit: string;
    quantity: string;
    reorder_level: string;
    expiry_date: string;
    brand: string;
    description: string;
};

type EditForm = {
    name: string;
    unit: string;
    reorder_level: string;
    expiry_date: string;
    brand: string;
    condition: string;
    item_status: string;
    description: string;
};

const stockTones = { in_stock: 'green', low_stock: 'amber', out_of_stock: 'red' } as const;
const itemTones = {
    available: 'green',
    assigned: 'blue',
    under_maintenance: 'amber',
    damaged: 'red',
    retired: 'purple',
} as const;

export default function InventoryItemsIndex() {
    const { items: initialItems, categories, warehouses, units, stats, filters, can } = usePage<PageProps>().props;
    const [items, setItems] = useState<Item[]>(initialItems ?? []);
    const [search, setSearch] = useState(filters?.search ?? '');
    const [categoryId, setCategoryId] = useState(filters?.category_id ?? '');
    const [warehouseId, setWarehouseId] = useState(filters?.warehouse_id ?? '');
    const [stockStatus, setStockStatus] = useState(filters?.stock_status ?? '');
    const [modal, setModal] = useState<'create' | 'stock' | 'view' | 'edit' | null>(null);
    const [selected, setSelected] = useState<Item | null>(null);
    const [movements, setMovements] = useState<Movement[]>([]);
    const [errors, setErrors] = useState<Record<string, string>>({});
    const [message, setMessage] = useState<string | null>(null);
    const [failure, setFailure] = useState<string | null>(null);
    const [isSaving, setIsSaving] = useState(false);
    const [imageFile, setImageFile] = useState<File | null>(null);
    const [documentFile, setDocumentFile] = useState<File | null>(null);
    const [removeDocument, setRemoveDocument] = useState(false);
    const [itemForm, setItemForm] = useState<ItemForm>({
        name: '',
        category_id: '',
        warehouse_id: '',
        unit: units?.[0] ?? 'pcs',
        quantity: '1',
        reorder_level: '0',
        expiry_date: '',
        brand: '',
        description: '',
    });
    const [stockForm, setStockForm] = useState({
        item_id: '',
        warehouse_id: '',
        quantity: '1',
        moved_at: '',
        reference: '',
        notes: '',
    });
    const [editForm, setEditForm] = useState<EditForm>({
        name: '',
        unit: 'pcs',
        reorder_level: '0',
        expiry_date: '',
        brand: '',
        condition: '',
        item_status: 'available',
        description: '',
    });

    const visibleItems = useMemo(() => {
        const query = search.trim().toLowerCase();

        return items.filter(
            (item) =>
                (!query || `${item.name} ${item.code}`.toLowerCase().includes(query)) &&
                (!categoryId || String(item.category_id) === categoryId) &&
                (!warehouseId || String(item.warehouse_id) === warehouseId) &&
                (!stockStatus || item.stock_status === stockStatus)
        );
    }, [items, search, categoryId, warehouseId, stockStatus]);

    const resetFiles = () => {
        setImageFile(null);
        setDocumentFile(null);
        setRemoveDocument(false);
    };

    const openCreate = () => {
        setErrors({});
        setFailure(null);
        resetFiles();
        setItemForm({
            name: '',
            category_id: '',
            warehouse_id: '',
            unit: units?.[0] ?? 'pcs',
            quantity: '1',
            reorder_level: '0',
            expiry_date: '',
            brand: '',
            description: '',
        });
        setModal('create');
    };

    const openStock = () => {
        setErrors({});
        setFailure(null);
        const item = items[0] ?? null;
        setStockForm({
            item_id: item ? String(item.id) : '',
            warehouse_id: item ? String(item.warehouse_id) : '',
            quantity: '1',
            moved_at: '',
            reference: '',
            notes: '',
        });
        setModal('stock');
    };

    const openView = async (item: Item) => {
        setSelected(item);
        setMovements([]);
        setModal('view');
        setFailure(null);

        try {
            const response = await inventoryFetch<{ movements: Movement[] }>(`/inventory/items/${item.id}`);
            setMovements(response.movements ?? []);
        } catch {
            setFailure('Unable to load the movement history.');
        }
    };

    const openEdit = (item: Item) => {
        setSelected(item);
        setErrors({});
        setFailure(null);
        resetFiles();
        setEditForm({
            name: item.name,
            unit: item.unit,
            reorder_level: String(item.reorder_level ?? 0),
            expiry_date: item.expiry_date ?? '',
            brand: item.brand ?? '',
            condition: item.condition ?? '',
            item_status: item.item_status,
            description: item.description ?? '',
        });
        setModal('edit');
    };

    const saveItem = async (event: React.FormEvent) => {
        event.preventDefault();
        setIsSaving(true);
        setErrors({});
        setFailure(null);

        const body = new FormData();
        body.append('name', itemForm.name);
        body.append('category_id', itemForm.category_id);
        body.append('warehouse_id', itemForm.warehouse_id);
        body.append('unit', itemForm.unit);
        body.append('quantity', itemForm.quantity);
        body.append('reorder_level', itemForm.reorder_level);
        if (itemForm.expiry_date) body.append('expiry_date', itemForm.expiry_date);
        if (itemForm.brand) body.append('brand', itemForm.brand);
        if (itemForm.description) body.append('description', itemForm.description);
        if (imageFile) body.append('image', imageFile);
        if (documentFile) body.append('document', documentFile);

        try {
            const response = await inventoryFetch<{ message: string; items: Array<{ id: number }> }>(
                '/inventory/items',
                'POST',
                body
            );
            const responseItems = await inventoryFetch<{ items: Item[] }>('/inventory/items/data');
            setItems(responseItems.items ?? []);
            setMessage(response.message ?? 'Items created.');
            setModal(null);
        } catch (error) {
            if (error instanceof InventoryRequestError) {
                setErrors(error.errors);
                setFailure(error.message);
            } else {
                setFailure('Unable to create the item.');
            }
        } finally {
            setIsSaving(false);
        }
    };

    const saveStock = async (event: React.FormEvent) => {
        event.preventDefault();
        setIsSaving(true);
        setErrors({});
        setFailure(null);

        try {
            const response = await inventoryFetch<{ message: string; item: Item }>(
                `/inventory/items/${stockForm.item_id}/stock-in`,
                'POST',
                {
                    warehouse_id: Number(stockForm.warehouse_id),
                    quantity: Number(stockForm.quantity),
                    moved_at: stockForm.moved_at || null,
                    reference: stockForm.reference || null,
                    notes: stockForm.notes || null,
                }
            );
            setItems((current) => current.map((item) => (item.id === response.item.id ? response.item : item)));
            setMessage(response.message ?? 'Stock in recorded.');
            setModal(null);
        } catch (error) {
            if (error instanceof InventoryRequestError) {
                setErrors(error.errors);
                setFailure(error.message);
            } else {
                setFailure('Unable to record stock in.');
            }
        } finally {
            setIsSaving(false);
        }
    };

    const saveEdit = async (event: React.FormEvent) => {
        event.preventDefault();
        if (!selected) {
            return;
        }

        setIsSaving(true);
        setErrors({});
        setFailure(null);

        const body = new FormData();
        body.append('_method', 'PUT');
        body.append('name', editForm.name);
        body.append('unit', editForm.unit);
        body.append('reorder_level', editForm.reorder_level);
        body.append('expiry_date', editForm.expiry_date);
        body.append('brand', editForm.brand);
        body.append('condition', editForm.condition);
        body.append('item_status', editForm.item_status);
        body.append('description', editForm.description);
        if (imageFile) body.append('image', imageFile);
        if (documentFile) body.append('document', documentFile);
        if (removeDocument) body.append('remove_document', '1');

        try {
            const response = await inventoryFetch<{ message: string; item: Item }>(
                `/inventory/items/${selected.id}`,
                'POST',
                body
            );
            setItems((current) => current.map((item) => (item.id === response.item.id ? response.item : item)));
            setMessage(response.message ?? 'Item updated.');
            setModal(null);
        } catch (error) {
            if (error instanceof InventoryRequestError) {
                setErrors(error.errors);
                setFailure(error.message);
            } else {
                setFailure('Unable to update the item.');
            }
        } finally {
            setIsSaving(false);
        }
    };

    const remove = async (item: Item) => {
        if (!window.confirm(`Delete item [${item.code}]? This cannot be undone.`)) {
            return;
        }

        setFailure(null);

        try {
            const response = await inventoryFetch<{ message: string }>(`/inventory/items/${item.id}`, 'DELETE');
            setItems((current) => current.filter((candidate) => candidate.id !== item.id));
            setMessage(response.message ?? `Item [${item.code}] deleted.`);
        } catch (error) {
            setFailure(error instanceof InventoryRequestError ? error.message : 'Unable to delete the item.');
        }
    };

    return (
        <AccessShell
            title="Items"
            description="One central register for warehouse stock and individually managed equipment."
            breadcrumbs={[{ label: 'Inventory' }, { label: 'Items' }]}
            actions={
                <div className="flex flex-wrap gap-2">
                    {can.edit && (
                        <Button size="sm" variant="outline" onClick={openStock}>
                            <Plus className="size-4" /> Add Stock
                        </Button>
                    )}
                    {can.create && (
                        <Button size="sm" onClick={openCreate}>
                            <Plus className="size-4" /> Add Item
                        </Button>
                    )}
                </div>
            }
        >
            <Head title="Items - Inventory" />

            {stats && <StatCards stats={stats} />}
            {message && <p className="mb-4 text-sm font-semibold text-emerald-700">{message}</p>}
            {failure && <p className="mb-4 text-sm font-semibold text-destructive">{failure}</p>}

            <Panel
                title="Item Register"
                subtitle="Search, filter, view and manage items"
                right={
                    can.export ? (
                        <Button size="sm" variant="outline" asChild>
                            <a href={`/inventory/items/export?search=${encodeURIComponent(search)}`}>Export ↓</a>
                        </Button>
                    ) : undefined
                }
            >
                <div className="mb-3 flex flex-wrap gap-2">
                    <Input
                        aria-label="Search items"
                        className="w-full sm:w-56"
                        placeholder="Search item or code..."
                        value={search}
                        onChange={(event) => setSearch(event.target.value)}
                    />
                    <select className={selectClass} value={categoryId} onChange={(event) => setCategoryId(event.target.value)}>
                        <option value="">All categories</option>
                        {categories.map((category) => (
                            <option key={category.id} value={category.id}>
                                {category.name}
                            </option>
                        ))}
                    </select>
                    <select className={selectClass} value={warehouseId} onChange={(event) => setWarehouseId(event.target.value)}>
                        <option value="">All warehouses</option>
                        {warehouses.map((warehouse) => (
                            <option key={warehouse.id} value={warehouse.id}>
                                {warehouse.name}
                            </option>
                        ))}
                    </select>
                    <select
                        className={selectClass}
                        value={stockStatus}
                        onChange={(event) => setStockStatus(event.target.value)}
                    >
                        <option value="">All stock statuses</option>
                        <option value="in_stock">In Stock</option>
                        <option value="low_stock">Low Stock</option>
                        <option value="out_of_stock">Out of Stock</option>
                    </select>
                </div>

                <div className="overflow-x-auto rounded-lg border border-border">
                    <table className={tableClass}>
                        <thead>
                            <tr>
                                <th className={thClass}>Item / Code</th>
                                <th className={thClass}>Category</th>
                                <th className={thClass}>Warehouse</th>
                                <th className={thClass}>On hand</th>
                                <th className={thClass}>Item status</th>
                                <th className={thClass}>Stock status</th>
                                <th className={thClass}>Actions</th>
                            </tr>
                        </thead>
                        <tbody>
                            {visibleItems.length === 0 ? (
                                <EmptyRow colSpan={7}>No matching items.</EmptyRow>
                            ) : (
                                visibleItems.map((item) => (
                                    <tr key={item.id}>
                                        <td className={tdClass}>
                                            <span className="block font-bold text-foreground">{item.name}</span>
                                            <span className="font-mono text-[11px] text-muted-foreground">{item.code}</span>
                                        </td>
                                        <td className={tdClass}>{item.category_name}</td>
                                        <td className={tdClass}>{item.warehouse_name}</td>
                                        <td className={`${tdClass} font-bold`}>
                                            {item.quantity} {item.unit}
                                        </td>
                                        <td className={tdClass}>
                                            <Badge tone={itemTones[item.item_status as keyof typeof itemTones] ?? 'neutral'}>
                                                {item.item_status_label}
                                            </Badge>
                                        </td>
                                        <td className={tdClass}>
                                            <Badge tone={stockTones[item.stock_status as keyof typeof stockTones] ?? 'neutral'}>
                                                {item.stock_status_label}
                                            </Badge>
                                        </td>
                                        <td className={tdClass}>
                                            <div className="flex gap-1">
                                                <Button size="sm" variant="outline" onClick={() => openView(item)}>
                                                    <Eye className="size-3.5" /> View
                                                </Button>
                                                {can.edit && (
                                                    <>
                                                        <Button size="sm" variant="outline" onClick={openStock}>
                                                            Add Stock
                                                        </Button>
                                                        <Button size="sm" variant="ghost" onClick={() => openEdit(item)}>
                                                            <Pencil className="size-3.5" />
                                                        </Button>
                                                    </>
                                                )}
                                                {can.archive && (
                                                    <Button size="sm" variant="ghost" onClick={() => remove(item)}>
                                                        <Trash2 className="size-3.5 text-destructive" />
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

            {/* Add item */}
            <Dialog open={modal === 'create'} onOpenChange={(open) => !open && setModal(null)}>
                <DialogContent className="sm:max-w-2xl">
                    <DialogHeader>
                        <DialogTitle>Add Item</DialogTitle>
                        <DialogDescription>Create the item and optionally add opening stock.</DialogDescription>
                    </DialogHeader>
                    <Notice>
                        Item Code is generated by the system. The Category defines individual or quantity-based
                        handling; there is no Tracking Mode field here.
                    </Notice>
                    <form id="item-form" onSubmit={saveItem} className="grid gap-4 sm:grid-cols-2">
                        <div>
                            <Label htmlFor="item-name">Item Name *</Label>
                            <Input
                                id="item-name"
                                value={itemForm.name}
                                onChange={(event) => setItemForm({ ...itemForm, name: event.target.value })}
                                placeholder="e.g. Dell Latitude 5420"
                                aria-invalid={Boolean(errors.name)}
                            />
                            {errors.name && <p className="mt-1 text-xs text-destructive">{errors.name}</p>}
                        </div>
                        <div>
                            <Label htmlFor="item-category">Category *</Label>
                            <select
                                id="item-category"
                                className={selectClass}
                                value={itemForm.category_id}
                                onChange={(event) => setItemForm({ ...itemForm, category_id: event.target.value })}
                                aria-invalid={Boolean(errors.category_id)}
                            >
                                <option value="">Select category</option>
                                {categories.map((category) => (
                                    <option key={category.id} value={category.id}>
                                        {category.name}
                                    </option>
                                ))}
                            </select>
                            {errors.category_id && <p className="mt-1 text-xs text-destructive">{errors.category_id}</p>}
                        </div>
                        <div>
                            <Label htmlFor="item-unit">Unit *</Label>
                            <select
                                id="item-unit"
                                className={selectClass}
                                value={itemForm.unit}
                                onChange={(event) => setItemForm({ ...itemForm, unit: event.target.value })}
                            >
                                {units.map((unit) => (
                                    <option key={unit} value={unit}>
                                        {unit}
                                    </option>
                                ))}
                            </select>
                            <p className="mt-1 text-[10px] text-muted-foreground">
                                Simple configured unit list; no separate unit admin page.
                            </p>
                        </div>
                        <div>
                            <Label htmlFor="item-warehouse">Warehouse *</Label>
                            <select
                                id="item-warehouse"
                                className={selectClass}
                                value={itemForm.warehouse_id}
                                onChange={(event) => setItemForm({ ...itemForm, warehouse_id: event.target.value })}
                                aria-invalid={Boolean(errors.warehouse_id)}
                            >
                                <option value="">Select warehouse</option>
                                {warehouses.map((warehouse) => (
                                    <option key={warehouse.id} value={warehouse.id}>
                                        {warehouse.name}
                                    </option>
                                ))}
                            </select>
                            {errors.warehouse_id && (
                                <p className="mt-1 text-xs text-destructive">{errors.warehouse_id}</p>
                            )}
                        </div>
                        <div>
                            <Label htmlFor="item-quantity">Opening Quantity *</Label>
                            <Input
                                id="item-quantity"
                                type="number"
                                min="0"
                                step="0.0001"
                                value={itemForm.quantity}
                                onChange={(event) => setItemForm({ ...itemForm, quantity: event.target.value })}
                                aria-invalid={Boolean(errors.quantity)}
                            />
                            {errors.quantity && <p className="mt-1 text-xs text-destructive">{errors.quantity}</p>}
                        </div>
                        <div>
                            <Label htmlFor="item-reorder">Reorder Level</Label>
                            <Input
                                id="item-reorder"
                                type="number"
                                min="0"
                                step="0.0001"
                                value={itemForm.reorder_level}
                                onChange={(event) => setItemForm({ ...itemForm, reorder_level: event.target.value })}
                            />
                        </div>
                        <div>
                            <Label htmlFor="item-expiry">Expiry Date</Label>
                            <Input
                                id="item-expiry"
                                type="date"
                                value={itemForm.expiry_date}
                                onChange={(event) => setItemForm({ ...itemForm, expiry_date: event.target.value })}
                            />
                        </div>
                        <div>
                            <Label htmlFor="item-brand">Brand / Model</Label>
                            <Input
                                id="item-brand"
                                value={itemForm.brand}
                                onChange={(event) => setItemForm({ ...itemForm, brand: event.target.value })}
                                placeholder="Optional"
                            />
                        </div>
                        <div className="sm:col-span-2">
                            <Label htmlFor="item-description">Description</Label>
                            <Textarea
                                id="item-description"
                                rows={2}
                                value={itemForm.description}
                                onChange={(event) => setItemForm({ ...itemForm, description: event.target.value })}
                            />
                        </div>
                        <div>
                            <Label htmlFor="item-image">Image</Label>
                            <Input
                                id="item-image"
                                type="file"
                                accept="image/*"
                                onChange={(event) => setImageFile(event.target.files?.[0] ?? null)}
                            />
                        </div>
                        <div>
                            <Label htmlFor="item-document">Document</Label>
                            <Input
                                id="item-document"
                                type="file"
                                accept=".pdf,.doc,.docx,.xls,.xlsx,.txt,.csv,.zip"
                                onChange={(event) => setDocumentFile(event.target.files?.[0] ?? null)}
                            />
                        </div>
                    </form>
                    <DialogFooter>
                        <Button variant="outline" onClick={() => setModal(null)}>
                            Cancel
                        </Button>
                        <Button type="submit" form="item-form" disabled={isSaving}>
                            {isSaving ? 'Saving…' : 'Save Item'}
                        </Button>
                    </DialogFooter>
                </DialogContent>
            </Dialog>

            {/* Stock in */}
            <Dialog open={modal === 'stock'} onOpenChange={(open) => !open && setModal(null)}>
                <DialogContent className="sm:max-w-lg">
                    <DialogHeader>
                        <DialogTitle>Stock In</DialogTitle>
                        <DialogDescription>Increase stock for an existing item.</DialogDescription>
                    </DialogHeader>
                    <form id="stock-form" onSubmit={saveStock} className="grid gap-4 sm:grid-cols-2">
                        <div className="sm:col-span-2">
                            <Label htmlFor="stock-item">Item *</Label>
                            <select
                                id="stock-item"
                                className={selectClass}
                                value={stockForm.item_id}
                                onChange={(event) => {
                                    const item = items.find((candidate) => String(candidate.id) === event.target.value);
                                    setStockForm({
                                        ...stockForm,
                                        item_id: event.target.value,
                                        warehouse_id: item ? String(item.warehouse_id) : '',
                                    });
                                }}
                            >
                                <option value="">Select item</option>
                                {items.map((item) => (
                                    <option key={item.id} value={item.id}>
                                        {item.name} ({item.code})
                                    </option>
                                ))}
                            </select>
                            {errors.item_id && <p className="mt-1 text-xs text-destructive">{errors.item_id}</p>}
                        </div>
                        <div>
                            <Label htmlFor="stock-warehouse">Warehouse *</Label>
                            <select
                                id="stock-warehouse"
                                className={selectClass}
                                value={stockForm.warehouse_id}
                                disabled
                                onChange={(event) => setStockForm({ ...stockForm, warehouse_id: event.target.value })}
                            >
                                <option value="">Select warehouse</option>
                                {warehouses.map((warehouse) => (
                                    <option key={warehouse.id} value={warehouse.id}>
                                        {warehouse.name}
                                    </option>
                                ))}
                            </select>
                            {errors.warehouse_id && (
                                <p className="mt-1 text-xs text-destructive">{errors.warehouse_id}</p>
                            )}
                        </div>
                        <div>
                            <Label htmlFor="stock-quantity">Quantity *</Label>
                            <Input
                                id="stock-quantity"
                                type="number"
                                min="0.0001"
                                step="0.0001"
                                value={stockForm.quantity}
                                onChange={(event) => setStockForm({ ...stockForm, quantity: event.target.value })}
                                aria-invalid={Boolean(errors.quantity)}
                            />
                            {errors.quantity && <p className="mt-1 text-xs text-destructive">{errors.quantity}</p>}
                        </div>
                        <div>
                            <Label htmlFor="stock-date">Transaction Date</Label>
                            <Input
                                id="stock-date"
                                type="date"
                                value={stockForm.moved_at}
                                onChange={(event) => setStockForm({ ...stockForm, moved_at: event.target.value })}
                            />
                        </div>
                        <div>
                            <Label htmlFor="stock-reference">Reference</Label>
                            <Input
                                id="stock-reference"
                                placeholder="PO / delivery / opening reference"
                                value={stockForm.reference}
                                onChange={(event) => setStockForm({ ...stockForm, reference: event.target.value })}
                            />
                        </div>
                        <div className="sm:col-span-2">
                            <Label htmlFor="stock-notes">Notes</Label>
                            <Textarea
                                id="stock-notes"
                                rows={2}
                                value={stockForm.notes}
                                onChange={(event) => setStockForm({ ...stockForm, notes: event.target.value })}
                            />
                        </div>
                    </form>
                    <Notice>
                        Production behavior: create an immutable stock movement and update the warehouse balance in one
                        database transaction.
                    </Notice>
                    <DialogFooter>
                        <Button variant="outline" onClick={() => setModal(null)}>
                            Cancel
                        </Button>
                        <Button type="submit" form="stock-form" disabled={isSaving}>
                            {isSaving ? 'Saving…' : 'Save Stock In'}
                        </Button>
                    </DialogFooter>
                </DialogContent>
            </Dialog>

            {/* View item */}
            <Dialog open={modal === 'view'} onOpenChange={(open) => !open && setModal(null)}>
                <DialogContent className="sm:max-w-2xl">
                    <DialogHeader>
                        <DialogTitle>{selected?.name ?? 'Item Details'}</DialogTitle>
                        <DialogDescription>
                            {selected && (
                                <span className="font-mono text-xs">
                                    {selected.code} · {selected.category_name} · {selected.warehouse_name}
                                </span>
                            )}
                        </DialogDescription>
                    </DialogHeader>
                    {selected && (
                        <div className="space-y-4">
                            <div className="grid gap-3 sm:grid-cols-3">
                                <div className="rounded-lg bg-muted/40 p-3">
                                    <p className="text-[10px] font-bold uppercase text-muted-foreground">On hand</p>
                                    <p className="text-lg font-black text-foreground">
                                        {selected.quantity} {selected.unit}
                                    </p>
                                </div>
                                <div className="rounded-lg bg-muted/40 p-3">
                                    <p className="text-[10px] font-bold uppercase text-muted-foreground">Reserved</p>
                                    <p className="text-lg font-black text-foreground">{selected.reserved_quantity}</p>
                                </div>
                                <div className="rounded-lg bg-muted/40 p-3">
                                    <p className="text-[10px] font-bold uppercase text-muted-foreground">Available</p>
                                    <p className="text-lg font-black text-foreground">{selected.available_quantity}</p>
                                </div>
                            </div>
                            <div className="flex flex-wrap gap-2">
                                <Badge tone={itemTones[selected.item_status as keyof typeof itemTones] ?? 'neutral'}>
                                    {selected.item_status_label}
                                </Badge>
                                <Badge tone={stockTones[selected.stock_status as keyof typeof stockTones] ?? 'neutral'}>
                                    {selected.stock_status_label}
                                </Badge>
                                {selected.condition_label && <Badge>{selected.condition_label}</Badge>}
                            </div>
                            {selected.image_url && (
                                <img
                                    src={selected.image_url}
                                    alt={selected.name}
                                    className="max-h-44 rounded-lg border border-border object-contain"
                                />
                            )}
                            {selected.document_url && (
                                <a
                                    href={selected.document_url}
                                    className="text-sm font-semibold text-[#075db8] hover:underline"
                                >
                                    Download {selected.document_name ?? 'document'}
                                </a>
                            )}
                            <div>
                                <h3 className="text-sm font-bold text-foreground">Recent movements</h3>
                                {movements.length === 0 ? (
                                    <p className="text-xs text-muted-foreground">No movements recorded yet.</p>
                                ) : (
                                    <div className="overflow-x-auto rounded-lg border border-border">
                                        <table className={tableClass}>
                                            <thead>
                                                <tr>
                                                    <th className={thClass}>Movement</th>
                                                    <th className={thClass}>Type</th>
                                                    <th className={thClass}>Qty</th>
                                                    <th className={thClass}>Balance</th>
                                                    <th className={thClass}>Date</th>
                                                </tr>
                                            </thead>
                                            <tbody>
                                                {movements.map((movement) => (
                                                    <tr key={movement.id}>
                                                        <td className={`${tdClass} font-mono text-xs`}>
                                                            {movement.movement_no}
                                                        </td>
                                                        <td className={tdClass}>{movement.type_label}</td>
                                                        <td className={tdClass}>{movement.quantity}</td>
                                                        <td className={tdClass}>{movement.balance_after}</td>
                                                        <td className={tdClass}>
                                                            {movement.moved_at ? movement.moved_at.slice(0, 10) : '—'}
                                                        </td>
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
                        {can.edit && selected && (
                            <Button variant="outline" onClick={() => openEdit(selected)}>
                                <Pencil className="size-4" /> Edit Item
                            </Button>
                        )}
                        <Button variant="outline" onClick={() => setModal(null)}>
                            Close
                        </Button>
                    </DialogFooter>
                </DialogContent>
            </Dialog>

            {/* Edit item */}
            <Dialog open={modal === 'edit'} onOpenChange={(open) => !open && setModal(null)}>
                <DialogContent className="sm:max-w-2xl">
                    <DialogHeader>
                        <DialogTitle>Edit Item</DialogTitle>
                        <DialogDescription>{selected?.code}</DialogDescription>
                    </DialogHeader>
                    <form id="edit-item-form" onSubmit={saveEdit} className="grid gap-4 sm:grid-cols-2">
                        <div className="sm:col-span-2">
                            <Label htmlFor="edit-name">Item Name *</Label>
                            <Input
                                id="edit-name"
                                value={editForm.name}
                                onChange={(event) => setEditForm({ ...editForm, name: event.target.value })}
                                aria-invalid={Boolean(errors.name)}
                            />
                            {errors.name && <p className="mt-1 text-xs text-destructive">{errors.name}</p>}
                        </div>
                        <div>
                            <Label htmlFor="edit-unit">Unit *</Label>
                            <select
                                id="edit-unit"
                                className={selectClass}
                                value={editForm.unit}
                                onChange={(event) => setEditForm({ ...editForm, unit: event.target.value })}
                            >
                                {units.map((unit) => (
                                    <option key={unit} value={unit}>
                                        {unit}
                                    </option>
                                ))}
                            </select>
                        </div>
                        <div>
                            <Label htmlFor="edit-reorder">Reorder Level</Label>
                            <Input
                                id="edit-reorder"
                                type="number"
                                min="0"
                                step="0.0001"
                                value={editForm.reorder_level}
                                onChange={(event) => setEditForm({ ...editForm, reorder_level: event.target.value })}
                            />
                        </div>
                        <div>
                            <Label htmlFor="edit-expiry">Expiry Date</Label>
                            <Input
                                id="edit-expiry"
                                type="date"
                                value={editForm.expiry_date}
                                onChange={(event) => setEditForm({ ...editForm, expiry_date: event.target.value })}
                            />
                        </div>
                        <div>
                            <Label htmlFor="edit-brand">Brand / Model</Label>
                            <Input
                                id="edit-brand"
                                value={editForm.brand}
                                onChange={(event) => setEditForm({ ...editForm, brand: event.target.value })}
                            />
                        </div>
                        <div>
                            <Label htmlFor="edit-condition">Condition</Label>
                            <select
                                id="edit-condition"
                                className={selectClass}
                                value={editForm.condition}
                                onChange={(event) => setEditForm({ ...editForm, condition: event.target.value })}
                            >
                                <option value="">Not set</option>
                                {['new', 'good', 'fair', 'poor', 'damaged'].map((condition) => (
                                    <option key={condition} value={condition}>
                                        {condition.charAt(0).toUpperCase() + condition.slice(1)}
                                    </option>
                                ))}
                            </select>
                        </div>
                        <div>
                            <Label htmlFor="edit-status">Item Status</Label>
                            <select
                                id="edit-status"
                                className={selectClass}
                                value={editForm.item_status}
                                onChange={(event) => setEditForm({ ...editForm, item_status: event.target.value })}
                            >
                                {[
                                    'available',
                                    'assigned',
                                    'returned',
                                    'under_maintenance',
                                    'damaged',
                                    'lost',
                                    'retired',
                                    'disposed',
                                ].map((status) => (
                                    <option key={status} value={status}>
                                        {status.replace(/_/g, ' ').replace(/\b\w/g, (char) => char.toUpperCase())}
                                    </option>
                                ))}
                            </select>
                        </div>
                        <div className="sm:col-span-2">
                            <Label htmlFor="edit-description">Description</Label>
                            <Textarea
                                id="edit-description"
                                rows={2}
                                value={editForm.description}
                                onChange={(event) => setEditForm({ ...editForm, description: event.target.value })}
                            />
                        </div>
                        <div>
                            <Label htmlFor="edit-image">Replace Image</Label>
                            <Input
                                id="edit-image"
                                type="file"
                                accept="image/*"
                                onChange={(event) => setImageFile(event.target.files?.[0] ?? null)}
                            />
                        </div>
                        <div>
                            <Label htmlFor="edit-document">Replace Document</Label>
                            <Input
                                id="edit-document"
                                type="file"
                                accept=".pdf,.doc,.docx,.xls,.xlsx,.txt,.csv,.zip"
                                onChange={(event) => setDocumentFile(event.target.files?.[0] ?? null)}
                            />
                            {selected?.document_url && (
                                <label className="mt-1 flex items-center gap-2 text-xs text-muted-foreground">
                                    <input
                                        type="checkbox"
                                        checked={removeDocument}
                                        onChange={(event) => setRemoveDocument(event.target.checked)}
                                        className="size-4 rounded border-input"
                                    />
                                    Remove current document
                                </label>
                            )}
                        </div>
                    </form>
                    <DialogFooter>
                        <Button variant="outline" onClick={() => setModal(null)}>
                            Cancel
                        </Button>
                        <Button type="submit" form="edit-item-form" disabled={isSaving}>
                            {isSaving ? 'Saving…' : 'Save Item'}
                        </Button>
                    </DialogFooter>
                </DialogContent>
            </Dialog>
        </AccessShell>
    );
}
