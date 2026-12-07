import { FormEvent, useState } from 'react';
import { router, usePage } from '@inertiajs/react';
import { Plus, Trash2 } from 'lucide-react';
import AccessShell from '@/components/access/access-shell';
import YajraTable, { type YajraColumn } from '@/components/common/yajra-table';
import { Button } from '@/components/shadcn/button';
import { Card, CardContent, CardHeader, CardTitle } from '@/components/shadcn/card';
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
import { Select, SelectContent, SelectItem, SelectTrigger, SelectValue } from '@/components/shadcn/select';
import { Tabs, TabsContent, TabsList, TabsTrigger } from '@/components/shadcn/tabs';
import { Textarea } from '@/components/shadcn/textarea';
import { InventoryRequestError, inventoryFetch } from '@/lib/inventory-request';

type UnitRow = {
    id: number;
    name: string;
    symbol: string;
    unit_type: string;
    items_count: number;
    is_active: boolean;
};

type CategoryRow = {
    id: number;
    code: string;
    name: string;
    track_individually: boolean;
    items_count: number;
};

type CategoryFormState = {
    name: string;
    code: string;
    track_individually: boolean;
    description: string;
    is_active: boolean;
};

type MaterialTypeFormState = {
    name: string;
    description: string;
    is_active: boolean;
};

type PageProps = {
    units: UnitRow[];
    unit_types: string[];
    categories: CategoryRow[];
    category_stats: Array<{ label: string; value: number }>;
    material_types_summary: { total: number; active: number };
    can: { manage: boolean };
};

// ─── Shared table styles ─────────────────────────────────────────────────────
const thCls = 'px-3 py-2 text-left text-[11px] font-bold tracking-[0.06em] text-muted-foreground uppercase bg-muted/50 border-b border-border';
const tdCls = 'px-3 py-2.5 text-sm border-b border-border last:border-0';

const emptyCategoryForm: CategoryFormState = { name: '', code: '', track_individually: false, description: '', is_active: true };
const emptyMaterialTypeForm: MaterialTypeFormState = { name: '', description: '', is_active: true };

const selectClass = 'flex h-9 w-full rounded-md border border-input bg-background px-3 py-1 text-sm shadow-sm focus:outline-none focus:ring-1 focus:ring-ring';

// ─── Category Columns ─────────────────────────────────────────────────────────
const categoryColumns: YajraColumn[] = [
    { data: 'code_badge', title: 'Code', orderable: false, searchable: false },
    { data: 'name', title: 'Category' },
    { data: 'handling', title: 'Item Handling', orderable: false, searchable: false },
    { data: 'items_count', title: 'Items', className: 'text-right', orderable: false, searchable: false },
    { data: 'status_badge', title: 'Status', orderable: false, searchable: false },
    { data: 'actions', title: 'Actions', orderable: false, searchable: false, className: 'text-right w-28' },
];

// ─── Material Type Columns ────────────────────────────────────────────────────
const materialTypeColumns: YajraColumn[] = [
    { data: 'name', title: 'Name', orderable: true, searchable: true },
    { data: 'description', title: 'Description', orderable: false, searchable: false },
    { data: 'items_count', title: 'Items', orderable: false, searchable: false, className: 'text-right' },
    { data: 'status_badge', title: 'Status', orderable: false, searchable: false },
    { data: 'actions', title: 'Actions', orderable: false, searchable: false, className: 'text-right' },
];

export default function InventoryConfigurationIndex() {
    const { units, unit_types, categories, category_stats, material_types_summary, can } = usePage<PageProps>().props;

    // Unit modal
    const [unitOpen, setUnitOpen] = useState(false);
    const [unitName, setUnitName] = useState('');
    const [unitSymbol, setUnitSymbol] = useState('');
    const [unitType, setUnitType] = useState(unit_types[0] ?? 'Count');
    const [unitProcessing, setUnitProcessing] = useState(false);

    // Category modal
    const [categoryOpen, setCategoryOpen] = useState(false);
    const [editingCategoryId, setEditingCategoryId] = useState<number | null>(null);
    const [categoryForm, setCategoryForm] = useState<CategoryFormState>(emptyCategoryForm);
    const [categoryErrors, setCategoryErrors] = useState<Record<string, string>>({});
    const [categoryFailure, setCategoryFailure] = useState<string | null>(null);
    const [categorySaving, setCategorySaving] = useState(false);
    const [categoryReloadKey, setCategoryReloadKey] = useState(0);

    // Material type modal
    const [materialTypeOpen, setMaterialTypeOpen] = useState(false);
    const [editingMaterialTypeId, setEditingMaterialTypeId] = useState<number | null>(null);
    const [materialTypeForm, setMaterialTypeForm] = useState<MaterialTypeFormState>(emptyMaterialTypeForm);
    const [materialTypeErrors, setMaterialTypeErrors] = useState<Record<string, string>>({});
    const [materialTypeFailure, setMaterialTypeFailure] = useState<string | null>(null);
    const [materialTypeSaving, setMaterialTypeSaving] = useState(false);
    const [materialTypeReloadKey, setMaterialTypeReloadKey] = useState(0);

    function openAddUnit() {
        setUnitName('');
        setUnitSymbol('');
        setUnitType(unit_types[0] ?? 'Count');
        setUnitOpen(true);
    }

    function saveUnit(e: FormEvent) {
        e.preventDefault();
        setUnitProcessing(true);
        router.post(
            '/inventory/configuration/units',
            { name: unitName, symbol: unitSymbol || unitName, unit_type: unitType },
            {
                preserveScroll: true,
                onFinish: () => {
                    setUnitProcessing(false);
                    setUnitOpen(false);
                },
            },
        );
    }

    function deleteUnit(id: number) {
        if (!window.confirm('Delete this unit?')) return;
        router.delete(`/inventory/configuration/units/${id}`, { preserveScroll: true });
    }

    // ─── Category Handlers ────────────────────────────────────────────────────
    function openAddCategory() {
        setEditingCategoryId(null);
        setCategoryForm(emptyCategoryForm);
        setCategoryErrors({});
        setCategoryFailure(null);
        setCategoryOpen(true);
    }

    async function handleCategoryAction(action: string, dataset: DOMStringMap) {
        const id = dataset.id;
        if (!id) return;

        if (action === 'edit') {
            try {
                const res = await inventoryFetch<{ category: CategoryFormState & { id: number } }>(`/inventory/categories/${id}`);
                const cat = res.category;
                setEditingCategoryId(Number(id));
                setCategoryForm({
                    name: cat.name,
                    code: cat.code,
                    track_individually: Boolean(cat.track_individually),
                    description: cat.description ?? '',
                    is_active: Boolean(cat.is_active ?? true),
                });
                setCategoryErrors({});
                setCategoryFailure(null);
                setCategoryOpen(true);
            } catch {
                setCategoryFailure('Unable to load category.');
            }
        }
        if (action === 'delete') {
            if (!window.confirm(`Delete category "${dataset.name}"?`)) return;
            try {
                await inventoryFetch(`/inventory/categories/${id}`, 'DELETE');
                setCategoryReloadKey((k) => k + 1);
            } catch (err) {
                setCategoryFailure(err instanceof InventoryRequestError ? err.message : 'Unable to delete.');
            }
        }
    }

    async function saveCategory(e: React.FormEvent) {
        e.preventDefault();
        setCategorySaving(true);
        setCategoryErrors({});
        setCategoryFailure(null);

        try {
            await inventoryFetch(
                editingCategoryId ? `/inventory/categories/${editingCategoryId}` : '/inventory/categories',
                editingCategoryId ? 'PUT' : 'POST',
                {
                    name: categoryForm.name,
                    code: categoryForm.code.toUpperCase(),
                    track_individually: categoryForm.track_individually,
                    description: categoryForm.description || null,
                    is_active: categoryForm.is_active,
                },
            );
            setCategoryOpen(false);
            setCategoryReloadKey((k) => k + 1);
            router.reload({ only: ['categories', 'category_stats'] });
        } catch (err) {
            if (err instanceof InventoryRequestError) {
                setCategoryErrors(err.errors);
                setCategoryFailure(err.message);
            } else {
                setCategoryFailure('Unable to save the category.');
            }
        } finally {
            setCategorySaving(false);
        }
    }

    // ─── Material Type Handlers ───────────────────────────────────────────────
    function openAddMaterialType() {
        setEditingMaterialTypeId(null);
        setMaterialTypeForm(emptyMaterialTypeForm);
        setMaterialTypeErrors({});
        setMaterialTypeFailure(null);
        setMaterialTypeOpen(true);
    }

    async function handleMaterialTypeAction(action: string, dataset: DOMStringMap) {
        const id = dataset.id ?? dataset.deleteId;
        if (!id) return;

        if (action === 'edit') {
            try {
                const res = await inventoryFetch<{ material_type: MaterialTypeFormState & { id: number } }>(`/inventory/material-types/${id}`);
                const mt = res.material_type;
                setEditingMaterialTypeId(Number(id));
                setMaterialTypeForm({
                    name: mt.name,
                    description: mt.description ?? '',
                    is_active: Boolean(mt.is_active ?? true),
                });
                setMaterialTypeErrors({});
                setMaterialTypeFailure(null);
                setMaterialTypeOpen(true);
            } catch {
                setMaterialTypeFailure('Unable to load material type.');
            }
        }
        if (action === 'delete') {
            if (!window.confirm('Delete this material type? Items using it will keep their assignment.')) return;
            try {
                await inventoryFetch(`/inventory/material-types/${id}`, 'DELETE');
                setMaterialTypeReloadKey((k) => k + 1);
            } catch (err) {
                setMaterialTypeFailure(err instanceof InventoryRequestError ? err.message : 'Unable to delete.');
            }
        }
    }

    async function saveMaterialType(e: React.FormEvent) {
        e.preventDefault();
        setMaterialTypeSaving(true);
        setMaterialTypeErrors({});
        setMaterialTypeFailure(null);

        try {
            await inventoryFetch(
                editingMaterialTypeId ? `/inventory/material-types/${editingMaterialTypeId}` : '/inventory/material-types',
                editingMaterialTypeId ? 'PUT' : 'POST',
                {
                    name: materialTypeForm.name,
                    description: materialTypeForm.description || null,
                    is_active: materialTypeForm.is_active,
                },
            );
            setMaterialTypeOpen(false);
            setMaterialTypeReloadKey((k) => k + 1);
            router.reload({ only: ['material_types_summary'] });
        } catch (err) {
            if (err instanceof InventoryRequestError) {
                setMaterialTypeErrors(err.errors);
                setMaterialTypeFailure(err.message);
            } else {
                setMaterialTypeFailure('Unable to save the material type.');
            }
        } finally {
            setMaterialTypeSaving(false);
        }
    }

    return (
        <AccessShell
            title="Inventory Configuration"
            description="Manage units of measure, item categories, and material types. Stock movement reasons are recorded directly on each movement."
            breadcrumbs={[{ label: 'Inventory', href: '/inventory/items' }, { label: 'Configuration' }]}
        >
            <Tabs defaultValue="units" className="w-full">
                <TabsList className="grid w-full grid-cols-3">
                    <TabsTrigger value="units">Units of Measure</TabsTrigger>
                    <TabsTrigger value="categories">Categories</TabsTrigger>
                    <TabsTrigger value="material-types">Material Types</TabsTrigger>
                </TabsList>

                {/* ── Units Tab ─────────────────────────────────────────────── */}
                <TabsContent value="units" className="space-y-4">
                    <Card>
                        <CardHeader className="flex flex-row items-center justify-between space-y-0 pb-3">
                            <CardTitle className="text-sm font-semibold">Units of Measure</CardTitle>
                            {can.manage && (
                                <Button size="sm" variant="outline" onClick={openAddUnit}>
                                    <Plus className="size-3.5" /> Add Unit
                                </Button>
                            )}
                        </CardHeader>
                        <CardContent className="p-0">
                            <div className="overflow-x-auto rounded-b-lg">
                                <table className="w-full border-collapse">
                                    <thead>
                                        <tr>
                                            <th className={thCls}>Unit</th>
                                            <th className={thCls}>Symbol</th>
                                            <th className={thCls}>Type</th>
                                            <th className={`${thCls} text-right`}>Items</th>
                                            {can.manage && <th className={`${thCls} w-10`} />}
                                        </tr>
                                    </thead>
                                    <tbody>
                                        {units.length === 0 ? (
                                            <tr>
                                                <td colSpan={5} className="px-3 py-6 text-center text-sm text-muted-foreground">
                                                    No units configured yet.
                                                </td>
                                            </tr>
                                        ) : (
                                            units.map((u) => (
                                                <tr key={u.id} className="hover:bg-muted/30">
                                                    <td className={tdCls}>
                                                        <span className="font-medium text-foreground">{u.name}</span>
                                                    </td>
                                                    <td className={tdCls}>
                                                        <span className="font-mono text-xs text-muted-foreground">{u.symbol}</span>
                                                    </td>
                                                    <td className={tdCls}>
                                                        <span className="text-xs text-muted-foreground">{u.unit_type}</span>
                                                    </td>
                                                    <td className={`${tdCls} text-right`}>
                                                        <span className="font-mono text-xs">{u.items_count}</span>
                                                    </td>
                                                    {can.manage && (
                                                        <td className={tdCls}>
                                                            <button
                                                                type="button"
                                                                onClick={() => deleteUnit(u.id)}
                                                                disabled={u.items_count > 0}
                                                                title={u.items_count > 0 ? 'Cannot delete — in use by items' : 'Delete unit'}
                                                                className="rounded p-1 text-muted-foreground hover:text-destructive disabled:cursor-not-allowed disabled:opacity-30"
                                                            >
                                                                <Trash2 className="size-3.5" />
                                                            </button>
                                                        </td>
                                                    )}
                                                </tr>
                                            ))
                                        )}
                                    </tbody>
                                </table>
                            </div>
                        </CardContent>
                    </Card>

                    {/* Stock Control Rules */}
                    <Card>
                        <CardHeader className="pb-3">
                            <CardTitle className="text-sm font-semibold">Stock Control Rules</CardTitle>
                        </CardHeader>
                        <CardContent>
                            <ul className="space-y-1.5 text-sm text-muted-foreground">
                                <li>• Negative stock is blocked by stock movement validation.</li>
                                <li>• Reservations reduce available quantity, not on-hand quantity.</li>
                                <li>• Replenishment uses reorder point and target maximum stock.</li>
                                <li>• Posted stock movements remain in the audit history and cannot be deleted.</li>
                                <li>• Every movement carries its reason on the ledger row, visible in All Movements.</li>
                            </ul>
                        </CardContent>
                    </Card>
                </TabsContent>

                {/* ── Categories Tab ────────────────────────────────────────── */}
                <TabsContent value="categories" className="space-y-4">
                    <div className="grid gap-4 sm:grid-cols-4">
                        {category_stats.map((s) => (
                            <Card key={s.label}>
                                <CardContent className="p-4">
                                    <p className="text-[11px] font-bold tracking-[0.06em] text-muted-foreground uppercase">{s.label}</p>
                                    <p className="mt-1 font-mono text-xl font-bold text-foreground">{s.value}</p>
                                </CardContent>
                            </Card>
                        ))}
                    </div>

                    {categoryFailure && <p className="text-sm font-semibold text-destructive">{categoryFailure}</p>}

                    <Card>
                        <CardHeader className="flex flex-row items-center justify-between space-y-0 pb-3">
                            <CardTitle className="text-sm font-semibold">Item Categories</CardTitle>
                            {can.manage && (
                                <Button size="sm" variant="outline" onClick={openAddCategory}>
                                    <Plus className="size-3.5" /> Add Category
                                </Button>
                            )}
                        </CardHeader>
                        <CardContent className="p-0">
                            <YajraTable
                                ajaxUrl="/inventory/categories/data"
                                columns={categoryColumns}
                                order={[1, 'asc']}
                                pageLength={25}
                                reloadKey={categoryReloadKey}
                                emptyMessage="No categories have been created yet."
                                searchPlaceholder="Search by category name or code..."
                                onAction={handleCategoryAction}
                            />
                        </CardContent>
                    </Card>
                </TabsContent>

                {/* ── Material Types Tab ────────────────────────────────────── */}
                <TabsContent value="material-types" className="space-y-4">
                    <div className="grid gap-4 sm:grid-cols-2">
                        <Card>
                            <CardContent className="p-4">
                                <p className="text-[11px] font-bold tracking-[0.06em] text-muted-foreground uppercase">Total Types</p>
                                <p className="mt-1 font-mono text-xl font-bold text-foreground">{material_types_summary.total}</p>
                            </CardContent>
                        </Card>
                        <Card>
                            <CardContent className="p-4">
                                <p className="text-[11px] font-bold tracking-[0.06em] text-muted-foreground uppercase">Active</p>
                                <p className="mt-1 font-mono text-xl font-bold text-foreground">{material_types_summary.active}</p>
                            </CardContent>
                        </Card>
                    </div>

                    {materialTypeFailure && <p className="text-sm font-semibold text-destructive">{materialTypeFailure}</p>}

                    <Card>
                        <CardHeader className="flex flex-row items-center justify-between space-y-0 pb-3">
                            <CardTitle className="text-sm font-semibold">Material Types</CardTitle>
                            {can.manage && (
                                <Button size="sm" variant="outline" onClick={openAddMaterialType}>
                                    <Plus className="size-3.5" /> Add Material Type
                                </Button>
                            )}
                        </CardHeader>
                        <CardContent className="p-0">
                            <YajraTable
                                ajaxUrl="/inventory/material-types/data"
                                columns={materialTypeColumns}
                                order={[0, 'asc']}
                                pageLength={25}
                                reloadKey={materialTypeReloadKey}
                                emptyMessage="No material types found."
                                searchPlaceholder="Search material types..."
                                onAction={handleMaterialTypeAction}
                            />
                        </CardContent>
                    </Card>
                </TabsContent>
            </Tabs>

            {/* ── Add Unit Modal ───────────────────────────────────────────── */}
            <Dialog open={unitOpen} onOpenChange={setUnitOpen}>
                <DialogContent className="sm:max-w-sm">
                    <DialogHeader>
                        <DialogTitle>Add Unit of Measure</DialogTitle>
                    </DialogHeader>
                    <form id="unit-form" onSubmit={saveUnit} className="grid gap-4">
                        <div className="grid gap-1.5">
                            <Label htmlFor="unit-name">Unit Name <span className="text-destructive">*</span></Label>
                            <Input
                                id="unit-name"
                                required
                                value={unitName}
                                onChange={(e) => setUnitName(e.target.value)}
                                placeholder="e.g. Kilogram, Piece, Box"
                            />
                        </div>
                        <div className="grid gap-1.5">
                            <Label htmlFor="unit-symbol">Symbol</Label>
                            <Input
                                id="unit-symbol"
                                value={unitSymbol}
                                onChange={(e) => setUnitSymbol(e.target.value)}
                                placeholder="e.g. kg, pcs, box (defaults to name)"
                            />
                        </div>
                        <div className="grid gap-1.5">
                            <Label htmlFor="unit-type">Unit Type <span className="text-destructive">*</span></Label>
                            <Select value={unitType} onValueChange={setUnitType}>
                                <SelectTrigger id="unit-type">
                                    <SelectValue />
                                </SelectTrigger>
                                <SelectContent>
                                    {unit_types.map((t) => (
                                        <SelectItem key={t} value={t}>{t}</SelectItem>
                                    ))}
                                </SelectContent>
                            </Select>
                        </div>
                    </form>
                    <DialogFooter>
                        <Button variant="outline" onClick={() => setUnitOpen(false)}>Cancel</Button>
                        <Button type="submit" form="unit-form" disabled={unitProcessing}>
                            {unitProcessing ? 'Saving…' : 'Save Unit'}
                        </Button>
                    </DialogFooter>
                </DialogContent>
            </Dialog>

            {/* ── Category Modal ────────────────────────────────────────────── */}
            <Dialog open={categoryOpen} onOpenChange={setCategoryOpen}>
                <DialogContent className="sm:max-w-lg">
                    <DialogHeader>
                        <DialogTitle>{editingCategoryId ? 'Edit Category' : 'Add Category'}</DialogTitle>
                        <DialogDescription>Define how items in this category are managed.</DialogDescription>
                    </DialogHeader>
                    <form id="cat-form" onSubmit={saveCategory} className="grid gap-4 sm:grid-cols-2">
                        <div>
                            <Label htmlFor="cat-name">Category Name <span className="text-destructive">*</span></Label>
                            <Input
                                id="cat-name"
                                required
                                value={categoryForm.name}
                                onChange={(e) => setCategoryForm({ ...categoryForm, name: e.target.value })}
                                placeholder="Computer Equipment"
                            />
                            {categoryErrors.name && <p className="mt-1 text-xs text-destructive">{categoryErrors.name}</p>}
                        </div>
                        <div>
                            <Label htmlFor="cat-code">Code <span className="text-destructive">*</span></Label>
                            <Input
                                id="cat-code"
                                required
                                maxLength={4}
                                value={categoryForm.code}
                                onChange={(e) => setCategoryForm({ ...categoryForm, code: e.target.value.toUpperCase() })}
                                placeholder="CMP"
                                className="font-mono uppercase"
                            />
                            {categoryErrors.code && <p className="mt-1 text-xs text-destructive">{categoryErrors.code}</p>}
                        </div>
                        <div className="sm:col-span-2">
                            <Label htmlFor="cat-handling">Item Handling <span className="text-destructive">*</span></Label>
                            <select
                                id="cat-handling"
                                className={selectClass}
                                value={categoryForm.track_individually ? 'individual' : 'quantity'}
                                onChange={(e) => setCategoryForm({ ...categoryForm, track_individually: e.target.value === 'individual' })}
                            >
                                <option value="individual">Individually managed (one record per physical unit)</option>
                                <option value="quantity">Quantity-based (one record with quantity)</option>
                            </select>
                            <p className="mt-1 text-[10px] text-muted-foreground">The Category controls tracking — no Tracking Mode field on the item form.</p>
                        </div>
                        <div className="sm:col-span-2">
                            <Label htmlFor="cat-desc">Description</Label>
                            <Textarea
                                id="cat-desc"
                                rows={2}
                                value={categoryForm.description}
                                onChange={(e) => setCategoryForm({ ...categoryForm, description: e.target.value })}
                            />
                        </div>
                        <label className="flex items-center gap-2 text-xs font-semibold text-foreground sm:col-span-2">
                            <input
                                type="checkbox"
                                checked={categoryForm.is_active}
                                onChange={(e) => setCategoryForm({ ...categoryForm, is_active: e.target.checked })}
                                className="size-4 rounded border-input"
                            />
                            Active category
                        </label>
                    </form>
                    {categoryFailure && <p className="text-xs text-destructive">{categoryFailure}</p>}
                    <DialogFooter>
                        <Button variant="outline" onClick={() => setCategoryOpen(false)}>Cancel</Button>
                        <Button type="submit" form="cat-form" disabled={categorySaving}>
                            {categorySaving ? 'Saving…' : 'Save Category'}
                        </Button>
                    </DialogFooter>
                </DialogContent>
            </Dialog>

            {/* ── Material Type Modal ───────────────────────────────────────── */}
            <Dialog open={materialTypeOpen} onOpenChange={setMaterialTypeOpen}>
                <DialogContent className="sm:max-w-lg">
                    <DialogHeader>
                        <DialogTitle>{editingMaterialTypeId ? 'Edit Material Type' : 'Add Material Type'}</DialogTitle>
                        <DialogDescription>Classify inventory items by material type (e.g., consumables, fixed assets, spare parts).</DialogDescription>
                    </DialogHeader>
                    <form id="mat-type-form" onSubmit={saveMaterialType} className="grid gap-4">
                        <div>
                            <Label htmlFor="mat-type-name">Name <span className="text-destructive">*</span></Label>
                            <Input
                                id="mat-type-name"
                                required
                                value={materialTypeForm.name}
                                onChange={(e) => setMaterialTypeForm({ ...materialTypeForm, name: e.target.value })}
                                placeholder="e.g., Consumables, Fixed Assets"
                            />
                            {materialTypeErrors.name && <p className="mt-1 text-xs text-destructive">{materialTypeErrors.name}</p>}
                        </div>
                        <div>
                            <Label htmlFor="mat-type-desc">Description</Label>
                            <Textarea
                                id="mat-type-desc"
                                rows={2}
                                value={materialTypeForm.description}
                                onChange={(e) => setMaterialTypeForm({ ...materialTypeForm, description: e.target.value })}
                                placeholder="Optional description"
                            />
                        </div>
                        <label className="flex items-center gap-2 text-xs font-semibold text-foreground">
                            <input
                                type="checkbox"
                                checked={materialTypeForm.is_active}
                                onChange={(e) => setMaterialTypeForm({ ...materialTypeForm, is_active: e.target.checked })}
                                className="size-4 rounded border-input"
                            />
                            Active material type
                        </label>
                    </form>
                    {materialTypeFailure && <p className="text-xs text-destructive">{materialTypeFailure}</p>}
                    <DialogFooter>
                        <Button variant="outline" onClick={() => setMaterialTypeOpen(false)}>Cancel</Button>
                        <Button type="submit" form="mat-type-form" disabled={materialTypeSaving}>
                            {materialTypeSaving ? 'Saving…' : 'Save Material Type'}
                        </Button>
                    </DialogFooter>
                </DialogContent>
            </Dialog>
        </AccessShell>
    );
}
