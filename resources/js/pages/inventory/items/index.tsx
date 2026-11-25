import { useState, useMemo } from 'react';
import { usePage, router } from '@inertiajs/react';
import { Plus, Package, RefreshCw } from 'lucide-react';
import AccessShell from '@/components/access/access-shell';
import ModuleSubnav from '@/components/common/module-subnav';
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

type Category = { id: number; name: string; code: string };
type Unit = { id: number; name: string; symbol: string };
type Warehouse = { id: number; code: string; name: string };

type PageProps = {
    categories: Category[];
    units: Unit[];
    warehouses: Warehouse[];
    can: {
        create: boolean;
        manage: boolean;
    };
};

const columns: YajraColumn[] = [
    { data: 'item_details', title: 'Item & SKU' },
    { data: 'category_name', title: 'Category' },
    { data: 'unit_symbol', title: 'Unit' },
    { data: 'tracking_type', title: 'Tracking' },
    { data: 'total_on_hand', title: 'On Hand', className: 'text-right font-mono' },
    { data: 'total_reserved', title: 'Reserved', className: 'text-right font-mono' },
    { data: 'stock_status', title: 'Stock Status' },
    { data: 'actions', title: 'Actions', orderable: false, searchable: false },
];

export default function InventoryItemsIndex() {
    const { categories, units, can } = usePage<PageProps>().props;
    const [reloadKey, setReloadKey] = useState(0);
    const [isCreateOpen, setIsCreateOpen] = useState(false);
    const [isSubmitting, setIsSubmitting] = useState(false);

    // Form state
    const [formData, setFormData] = useState({
        sku: '',
        name: '',
        category_id: categories[0]?.id || '',
        unit_id: units[0]?.id || '',
        tracking_type: 'none',
        reorder_level: '0',
        standard_cost: '0',
        description: '',
    });

    const [formErrors, setFormErrors] = useState<Record<string, string>>({});

    const handleCreate = (e: React.FormEvent) => {
        e.preventDefault();
        setIsSubmitting(true);
        setFormErrors({});

        fetch('/inventory/items', {
            method: 'POST',
            headers: {
                'Content-Type': 'application/json',
                'Accept': 'application/json',
                'X-Requested-With': 'XMLHttpRequest',
            },
            body: JSON.stringify(formData),
        })
            .then(async (res) => {
                if (!res.ok) {
                    const errorData = await res.json();
                    throw errorData;
                }
                return res.json();
            })
            .then(() => {
                setIsCreateOpen(false);
                setFormData({
                    sku: '',
                    name: '',
                    category_id: categories[0]?.id || '',
                    unit_id: units[0]?.id || '',
                    tracking_type: 'none',
                    reorder_level: '0',
                    standard_cost: '0',
                    description: '',
                });
                setReloadKey((prev) => prev + 1);
            })
            .catch((err) => {
                if (err.errors) {
                    setFormErrors(
                        Object.fromEntries(
                            Object.entries(err.errors).map(([k, v]) => [k, Array.isArray(v) ? v[0] : String(v)])
                        )
                    );
                }
            })
            .finally(() => {
                setIsSubmitting(false);
            });
    };

    return (
        <AccessShell
            title="Items & Stock Catalog"
            description="Manage stock items, tracking mechanisms, on-hand balances, and replenishment thresholds."
            breadcrumbs={[{ label: 'Inventory' }, { label: 'Items & Catalog' }]}
            actions={
                <div className="flex items-center gap-2">
                    <Button
                        variant="outline"
                        size="sm"
                        onClick={() => setReloadKey((prev) => prev + 1)}
                        className="gap-1.5"
                    >
                        <RefreshCw className="size-4" />
                        Refresh
                    </Button>
                    {can.create && (
                        <Button
                            size="sm"
                            onClick={() => setIsCreateOpen(true)}
                            className="gap-1.5 bg-[#0057C6] hover:bg-[#0046A0] text-white"
                        >
                            <Plus className="size-4" />
                            Add Item
                        </Button>
                    )}
                </div>
            }
        >
            <ModuleSubnav module="inventory" />

            <div className="space-y-4">
                <YajraTable
                    ajaxUrl="/inventory/items/data"
                    columns={columns}
                    order={[0, 'asc']}
                    pageLength={20}
                    reloadKey={reloadKey}
                    searchPlaceholder="Search by SKU or item name..."
                />
            </div>

            {/* Create Item Modal */}
            <Dialog open={isCreateOpen} onOpenChange={setIsCreateOpen}>
                <DialogContent className="sm:max-w-[550px]">
                    <DialogHeader>
                        <DialogTitle className="flex items-center gap-2">
                            <Package className="size-5 text-[#0057C6]" />
                            Create New Inventory Item
                        </DialogTitle>
                        <DialogDescription>
                            Define a new SKU in the centralized inventory catalog with units and tracking rules.
                        </DialogDescription>
                    </DialogHeader>

                    <form onSubmit={handleCreate} className="space-y-4 py-2">
                        <div className="grid grid-cols-2 gap-4">
                            <div className="space-y-1">
                                <label className="text-xs font-semibold text-foreground">
                                    SKU Code <span className="text-destructive">*</span>
                                </label>
                                <input
                                    type="text"
                                    required
                                    placeholder="e.g. IT-LAP-001"
                                    value={formData.sku}
                                    onChange={(e) => setFormData({ ...formData, sku: e.target.value })}
                                    className="w-full rounded-md border border-input bg-background px-3 py-1.5 text-sm font-mono focus:border-primary focus:outline-none"
                                />
                                {formErrors.sku && <p className="text-xs text-destructive">{formErrors.sku}</p>}
                            </div>

                            <div className="space-y-1">
                                <label className="text-xs font-semibold text-foreground">
                                    Tracking Type <span className="text-destructive">*</span>
                                </label>
                                <select
                                    value={formData.tracking_type}
                                    onChange={(e) => setFormData({ ...formData, tracking_type: e.target.value })}
                                    className="w-full rounded-md border border-input bg-background px-3 py-1.5 text-sm focus:border-primary focus:outline-none"
                                >
                                    <option value="none">Standard Quantity (None)</option>
                                    <option value="serial">Serial Number Tracking</option>
                                    <option value="batch">Batch / Expiry Tracking</option>
                                </select>
                            </div>
                        </div>

                        <div className="space-y-1">
                            <label className="text-xs font-semibold text-foreground">
                                Item Name <span className="text-destructive">*</span>
                            </label>
                            <input
                                type="text"
                                required
                                placeholder="e.g. Dell Latitude 5420 i7 16GB"
                                value={formData.name}
                                onChange={(e) => setFormData({ ...formData, name: e.target.value })}
                                className="w-full rounded-md border border-input bg-background px-3 py-1.5 text-sm focus:border-primary focus:outline-none"
                            />
                            {formErrors.name && <p className="text-xs text-destructive">{formErrors.name}</p>}
                        </div>

                        <div className="grid grid-cols-2 gap-4">
                            <div className="space-y-1">
                                <label className="text-xs font-semibold text-foreground">
                                    Category <span className="text-destructive">*</span>
                                </label>
                                <select
                                    value={formData.category_id}
                                    onChange={(e) => setFormData({ ...formData, category_id: e.target.value })}
                                    className="w-full rounded-md border border-input bg-background px-3 py-1.5 text-sm focus:border-primary focus:outline-none"
                                >
                                    {categories.map((c) => (
                                        <option key={c.id} value={c.id}>
                                            {c.name} ({c.code})
                                        </option>
                                    ))}
                                </select>
                            </div>

                            <div className="space-y-1">
                                <label className="text-xs font-semibold text-foreground">
                                    Unit of Measure <span className="text-destructive">*</span>
                                </label>
                                <select
                                    value={formData.unit_id}
                                    onChange={(e) => setFormData({ ...formData, unit_id: e.target.value })}
                                    className="w-full rounded-md border border-input bg-background px-3 py-1.5 text-sm focus:border-primary focus:outline-none"
                                >
                                    {units.map((u) => (
                                        <option key={u.id} value={u.id}>
                                            {u.name} ({u.symbol})
                                        </option>
                                    ))}
                                </select>
                            </div>
                        </div>

                        <div className="grid grid-cols-2 gap-4">
                            <div className="space-y-1">
                                <label className="text-xs font-semibold text-foreground">Standard Cost</label>
                                <input
                                    type="number"
                                    step="0.01"
                                    value={formData.standard_cost}
                                    onChange={(e) => setFormData({ ...formData, standard_cost: e.target.value })}
                                    className="w-full rounded-md border border-input bg-background px-3 py-1.5 text-sm font-mono focus:border-primary focus:outline-none"
                                />
                            </div>

                            <div className="space-y-1">
                                <label className="text-xs font-semibold text-foreground">Reorder Level</label>
                                <input
                                    type="number"
                                    step="1"
                                    value={formData.reorder_level}
                                    onChange={(e) => setFormData({ ...formData, reorder_level: e.target.value })}
                                    className="w-full rounded-md border border-input bg-background px-3 py-1.5 text-sm font-mono focus:border-primary focus:outline-none"
                                />
                            </div>
                        </div>

                        <div className="space-y-1">
                            <label className="text-xs font-semibold text-foreground">Description / Notes</label>
                            <textarea
                                rows={2}
                                value={formData.description}
                                onChange={(e) => setFormData({ ...formData, description: e.target.value })}
                                className="w-full rounded-md border border-input bg-background px-3 py-1.5 text-sm focus:border-primary focus:outline-none"
                                placeholder="Specifications, model details, or storage instructions..."
                            />
                        </div>

                        <DialogFooter className="pt-2">
                            <Button type="button" variant="outline" onClick={() => setIsCreateOpen(false)}>
                                Cancel
                            </Button>
                            <Button
                                type="submit"
                                disabled={isSubmitting}
                                className="bg-[#0057C6] hover:bg-[#0046A0] text-white"
                            >
                                {isSubmitting ? 'Saving...' : 'Create Item'}
                            </Button>
                        </DialogFooter>
                    </form>
                </DialogContent>
            </Dialog>
        </AccessShell>
    );
}
