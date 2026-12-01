import { useMemo, useState } from 'react';
import { Head, Link, usePage } from '@inertiajs/react';
import { Pencil, Plus } from 'lucide-react';
import AccessShell from '@/components/access/access-shell';
import InventoryFilterBar, {
    emptyInventoryFilters,
    matchesInventoryFilters,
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

type Warehouse = {
    id: number;
    created_at?: string | null;
    code: string;
    name: string;
    location: string;
    manager_id: number | null;
    manager: string | null;
    description: string | null;
    is_active: boolean;
    allow_negative_stock: boolean;
    items_count: number;
    total_quantity: number;
};

type StockItem = {
    id: number;
    code: string;
    name: string;
    category: string;
    warehouse_id: number;
    quantity: number;
    unit: string;
    stock_status: string;
    stock_status_label: string;
    stock_status_badge: string;
};

type PageProps = {
    warehouses: Warehouse[];
    items: StockItem[];
    managers: Array<{ id: number; name: string }>;
    can: { manage: boolean };
};

type WarehouseForm = {
    name: string;
    code: string;
    location: string;
    manager_id: string;
    description: string;
    is_active: boolean;
};

const emptyForm: WarehouseForm = {
    name: '',
    code: '',
    location: '',
    manager_id: '',
    description: '',
    is_active: true,
};

const stockTones = { in_stock: 'green', low_stock: 'amber', out_of_stock: 'red' } as const;

export default function InventoryWarehousesIndex() {
    const { warehouses: initialWarehouses, items, managers, can } = usePage<PageProps>().props;
    const [warehouses, setWarehouses] = useState<Warehouse[]>(initialWarehouses ?? []);
    const [filters, setFilters] = useState(emptyInventoryFilters);
    const [selectedId, setSelectedId] = useState(() => {
        const active = (initialWarehouses ?? []).find((warehouse) => warehouse.is_active);
        return active ? String(active.id) : '';
    });
    const [itemSearch, setItemSearch] = useState('');
    const [isModalOpen, setIsModalOpen] = useState(false);
    const [editingId, setEditingId] = useState<number | null>(null);
    const [form, setForm] = useState<WarehouseForm>(emptyForm);
    const [errors, setErrors] = useState<Record<string, string>>({});
    const [message, setMessage] = useState<string | null>(null);
    const [failure, setFailure] = useState<string | null>(null);
    const [isSaving, setIsSaving] = useState(false);

    const visibleWarehouses = useMemo(
        () =>
            warehouses.filter((warehouse) =>
                matchesInventoryFilters(filters, warehouse.created_at, [
                    warehouse.name,
                    warehouse.code,
                    warehouse.location,
                    warehouse.manager,
                    warehouse.description,
                ])
            ),
        [warehouses, filters]
    );

    const selected = visibleWarehouses.find((warehouse) => String(warehouse.id) === selectedId) ?? null;
    const warehouseItems = selected
        ? items.filter(
              (item) =>
                  String(item.warehouse_id) === String(selected.id) &&
                  (!itemSearch.trim() ||
                      `${item.name} ${item.code}`.toLowerCase().includes(itemSearch.trim().toLowerCase()))
          )
        : [];

    const openEdit = () => {
        if (!selected) {
            return;
        }

        setEditingId(selected.id);
        setForm({
            name: selected.name,
            code: selected.code,
            location: selected.location,
            manager_id: selected.manager_id ? String(selected.manager_id) : '',
            description: selected.description ?? '',
            is_active: selected.is_active,
        });
        setErrors({});
        setFailure(null);
        setIsModalOpen(true);
    };

    const save = async (event: React.FormEvent) => {
        event.preventDefault();
        if (editingId === null) {
            return;
        }

        setIsSaving(true);
        setErrors({});
        setFailure(null);

        try {
            const response = await inventoryFetch<{ message: string; warehouse: Warehouse }>(
                `/inventory/warehouses/${editingId}`,
                'PUT',
                {
                    name: form.name,
                    code: form.code.toUpperCase(),
                    location: form.location,
                    manager_id: form.manager_id ? Number(form.manager_id) : null,
                    description: form.description || null,
                    is_active: form.is_active,
                }
            );

            setWarehouses((current) => {
                const exists = current.some((warehouse) => warehouse.id === response.warehouse.id);
                return exists
                    ? current.map((warehouse) => (warehouse.id === response.warehouse.id ? response.warehouse : warehouse))
                    : [...current, response.warehouse];
            });
            setSelectedId(String(response.warehouse.id));
            setMessage(response.message ?? 'Warehouse updated.');
            setIsModalOpen(false);
        } catch (error) {
            if (error instanceof InventoryRequestError) {
                setErrors(error.errors);
                setFailure(error.message);
            } else {
                setFailure('Unable to save the warehouse.');
            }
        } finally {
            setIsSaving(false);
        }
    };

    return (
        <AccessShell
            title="Warehouses"
            description="Select a warehouse to see the items and available quantities stored there."
            breadcrumbs={[{ label: 'Inventory' }, { label: 'Warehouses' }]}
            actions={
                can.manage ? (
                    <Button size="sm" asChild>
                        <Link href="/inventory/warehouses/create">
                            <Plus className="size-4" /> Add Warehouse
                        </Link>
                    </Button>
                ) : undefined
            }
        >
            <Head title="Warehouses - Inventory" />

            <InventoryFilterBar
                filters={filters}
                onChange={setFilters}
                contentPlaceholder="Search warehouses by name, code or location..."
            />
            {message && <p className="mb-4 text-sm font-semibold text-emerald-700">{message}</p>}
            {failure && <p className="mb-4 text-sm font-semibold text-destructive">{failure}</p>}

            <Panel
                title="Select Warehouse"
                subtitle="Choose a warehouse from the dropdown to view its item list and stock balances."
                right={<Badge tone="blue">{warehouseItems.length} items</Badge>}
            >
                <div className="flex flex-wrap gap-2">
                    <select
                        aria-label="Select warehouse"
                        className={`${selectClass} min-w-0 flex-1`}
                        value={selectedId}
                        onChange={(event) => {
                            setSelectedId(event.target.value);
                            setItemSearch('');
                        }}
                    >
                        <option value="">Select warehouse</option>
                        {visibleWarehouses.map((warehouse) => (
                            <option key={warehouse.id} value={warehouse.id}>
                                {warehouse.name} ({warehouse.code}){warehouse.is_active ? '' : ' — Inactive'}
                            </option>
                        ))}
                    </select>
                    {selected && can.manage && (
                        <Button size="sm" variant="outline" onClick={openEdit}>
                            <Pencil className="size-3.5" /> Edit
                        </Button>
                    )}
                </div>
                <p className="mt-3 text-[11px] text-muted-foreground">
                    {selected
                        ? `${selected.code}  •  ${selected.location}  •  Manager: ${selected.manager ?? 'Not assigned'}  •  ${selected.is_active ? 'Active' : 'Inactive'}  •  ${selected.items_count} item records  •  ${selected.total_quantity} total units`
                        : 'Select a warehouse to see its details.'}
                </p>
            </Panel>

            <Panel
                className="mt-4"
                title={selected ? `${selected.name} — Item List` : 'Warehouse Items'}
                subtitle={
                    selected
                        ? `${selected.code} · ${selected.location} · Items currently recorded in this warehouse`
                        : 'Select a warehouse above to view its stock.'
                }
            >
                <div className="mb-3">
                    <Input
                        aria-label="Search items in this warehouse"
                        className="w-full sm:w-64"
                        placeholder="Search items in this warehouse..."
                        value={itemSearch}
                        onChange={(event) => setItemSearch(event.target.value)}
                    />
                </div>
                <div className="overflow-x-auto rounded-lg border border-border">
                    <table className={tableClass}>
                        <thead>
                            <tr>
                                <th className={thClass}>Item / Code</th>
                                <th className={thClass}>Category</th>
                                <th className={thClass}>Quantity</th>
                                <th className={thClass}>Unit</th>
                                <th className={thClass}>Stock Status</th>
                            </tr>
                        </thead>
                        <tbody>
                            {warehouseItems.length === 0 ? (
                                <EmptyRow colSpan={5}>
                                    {selected
                                        ? 'No items are currently recorded in this warehouse.'
                                        : 'Please select a warehouse first.'}
                                </EmptyRow>
                            ) : (
                                warehouseItems.map((item) => (
                                    <tr key={item.id}>
                                        <td className={tdClass}>
                                            <span className="block font-bold text-foreground">{item.name}</span>
                                            <span className="font-mono text-[11px] text-muted-foreground">{item.code}</span>
                                        </td>
                                        <td className={tdClass}>{item.category}</td>
                                        <td className={`${tdClass} font-bold`}>{item.quantity}</td>
                                        <td className={tdClass}>{item.unit}</td>
                                        <td className={tdClass}>
                                            <Badge tone={stockTones[item.stock_status as keyof typeof stockTones] ?? 'neutral'}>
                                                {item.stock_status_label}
                                            </Badge>
                                        </td>
                                    </tr>
                                ))
                            )}
                        </tbody>
                    </table>
                </div>
            </Panel>

            <Dialog open={isModalOpen} onOpenChange={setIsModalOpen}>
                <DialogContent className="sm:max-w-lg">
                    <DialogHeader>
                        <DialogTitle>Edit Warehouse</DialogTitle>
                        <DialogDescription>Update the selected warehouse or store location.</DialogDescription>
                    </DialogHeader>
                    <form id="warehouse-form" onSubmit={save} className="grid gap-4 sm:grid-cols-2">
                        <div>
                            <Label htmlFor="warehouse-name">Warehouse Name *</Label>
                            <Input
                                id="warehouse-name"
                                value={form.name}
                                onChange={(event) => setForm({ ...form, name: event.target.value })}
                                placeholder="e.g. Central Warehouse"
                                aria-invalid={Boolean(errors.name)}
                            />
                            {errors.name && <p className="mt-1 text-xs text-destructive">{errors.name}</p>}
                        </div>
                        <div>
                            <Label htmlFor="warehouse-code">Warehouse Code *</Label>
                            <Input
                                id="warehouse-code"
                                value={form.code}
                                onChange={(event) => setForm({ ...form, code: event.target.value.toUpperCase() })}
                                placeholder="e.g. WH-CENTRAL"
                                aria-invalid={Boolean(errors.code)}
                            />
                            {errors.code && <p className="mt-1 text-xs text-destructive">{errors.code}</p>}
                        </div>
                        <div>
                            <Label htmlFor="warehouse-location">Location *</Label>
                            <Input
                                id="warehouse-location"
                                value={form.location}
                                onChange={(event) => setForm({ ...form, location: event.target.value })}
                                placeholder="City / branch / building"
                                aria-invalid={Boolean(errors.location)}
                            />
                            {errors.location && <p className="mt-1 text-xs text-destructive">{errors.location}</p>}
                        </div>
                        <div>
                            <Label htmlFor="warehouse-manager">Warehouse Manager</Label>
                            <select
                                id="warehouse-manager"
                                className={selectClass}
                                value={form.manager_id}
                                onChange={(event) => setForm({ ...form, manager_id: event.target.value })}
                            >
                                <option value="">Not assigned</option>
                                {managers.map((manager) => (
                                    <option key={manager.id} value={manager.id}>
                                        {manager.name}
                                    </option>
                                ))}
                            </select>
                        </div>
                        <div>
                            <Label htmlFor="warehouse-status">Status *</Label>
                            <select
                                id="warehouse-status"
                                className={selectClass}
                                value={form.is_active ? 'active' : 'inactive'}
                                onChange={(event) => setForm({ ...form, is_active: event.target.value === 'active' })}
                            >
                                <option value="active">Active</option>
                                <option value="inactive">Inactive</option>
                            </select>
                        </div>
                        <div>
                            <Label htmlFor="warehouse-description">Description</Label>
                            <Input
                                id="warehouse-description"
                                value={form.description}
                                onChange={(event) => setForm({ ...form, description: event.target.value })}
                                placeholder="Optional notes"
                            />
                        </div>
                    </form>
                    <DialogFooter>
                        <Button variant="outline" onClick={() => setIsModalOpen(false)}>
                            Cancel
                        </Button>
                        <Button type="submit" form="warehouse-form" disabled={isSaving}>
                            {isSaving ? 'Saving…' : 'Save Warehouse'}
                        </Button>
                    </DialogFooter>
                </DialogContent>
            </Dialog>
        </AccessShell>
    );
}
