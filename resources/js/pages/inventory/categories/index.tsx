import React, { useState } from 'react';
import { Head, usePage } from '@inertiajs/react';
import { Tags, Plus, RefreshCw, CheckCircle2, AlertCircle } from 'lucide-react';
import AccessShell from '@/components/access/access-shell';
import YajraTable, { type YajraColumn } from '@/components/common/yajra-table';
import StatCards, { type Stat } from '@/components/crm/stat-cards';
import { Button } from '@/components/shadcn/button';
import {
    Dialog,
    DialogContent,
    DialogDescription,
    DialogFooter,
    DialogHeader,
    DialogTitle,
} from '@/components/shadcn/dialog';

type CategoryOption = {
    id: number;
    name: string;
    code: string;
    parent_id?: number | null;
    item_type_id?: number | null;
};

type ItemTypeOption = {
    id: number;
    name: string;
    code: string;
};

type PageProps = {
    categories: CategoryOption[];
    itemTypes: ItemTypeOption[];
    stats?: Stat[];
    can: {
        manage: boolean;
    };
};

const columns: YajraColumn[] = [
    { data: 'category_info', title: 'Category Name & Code' },
    { data: 'item_type_name', title: 'Item Type', orderable: false, searchable: false },
    { data: 'parent_name', title: 'Parent Category', orderable: false, searchable: false },
    { data: 'items_count_badge', title: 'Catalog Items', orderable: false, searchable: false },
    { data: 'is_active', title: 'Status', orderable: false, searchable: false },
    { data: 'actions', title: 'Actions', orderable: false, searchable: false, className: 'text-right' },
];

export default function InventoryCategoriesIndex() {
    const { categories: initialCategories, itemTypes = [], stats, can } = usePage<PageProps>().props;

    const [categories, setCategories] = useState<CategoryOption[]>(initialCategories || []);
    const [reloadKey, setReloadKey] = useState(0);
    const [statusMessage, setStatusMessage] = useState<string | null>(null);
    const [errorMessage, setErrorMessage] = useState<string | null>(null);

    // Modal state
    const [isModalOpen, setIsModalOpen] = useState(false);
    const [editingId, setEditingId] = useState<number | null>(null);
    const [formData, setFormData] = useState({
        name: '',
        code: '',
        parent_id: '',
        item_type_id: '',
        description: '',
        is_active: true,
    });
    const [formErrors, setFormErrors] = useState<Record<string, string>>({});
    const [isSaving, setIsSaving] = useState(false);

    const openCreateModal = () => {
        setEditingId(null);
        setFormData({
            name: '',
            code: '',
            parent_id: '',
            item_type_id: itemTypes[0]?.id ? String(itemTypes[0].id) : '',
            description: '',
            is_active: true,
        });
        setFormErrors({});
        setIsModalOpen(true);
    };

    const handleAction = (action: string, dataset: DOMStringMap) => {
        if (action === 'edit') {
            setEditingId(Number(dataset.id));
            setFormData({
                name: dataset.name ?? '',
                code: dataset.code ?? '',
                parent_id: dataset.parentId ?? '',
                item_type_id: dataset.itemTypeId ?? '',
                description: dataset.description ?? '',
                is_active: dataset.active === '1',
            });
            setFormErrors({});
            setIsModalOpen(true);
        } else if (action === 'delete') {
            const id = dataset.id;
            const name = dataset.name ?? 'this category';
            if (!id || !confirm(`Are you sure you want to delete category [${name}]?`)) {
                return;
            }

            const csrfToken = document.querySelector('meta[name="csrf-token"]')?.getAttribute('content') || '';
            setStatusMessage(null);
            setErrorMessage(null);

            fetch(`/inventory/categories/${id}`, {
                method: 'DELETE',
                headers: {
                    Accept: 'application/json',
                    'X-CSRF-TOKEN': csrfToken,
                },
            })
                .then(async (res) => {
                    const data = await res.json();
                    if (!res.ok) {
                        throw new Error(data.message || 'Failed to delete category');
                    }
                    return data;
                })
                .then((data) => {
                    setStatusMessage(data.message || `Category [${name}] deleted.`);
                    setCategories((prev) => prev.filter((c) => c.id !== Number(id)));
                    setReloadKey((prev) => prev + 1);
                })
                .catch((err) => {
                    setErrorMessage(err.message || 'Failed to delete category');
                });
        }
    };

    const handleSubmit = (e: React.FormEvent) => {
        e.preventDefault();
        setIsSaving(true);
        setFormErrors({});
        setStatusMessage(null);
        setErrorMessage(null);

        const csrfToken = document.querySelector('meta[name="csrf-token"]')?.getAttribute('content') || '';
        const url = editingId ? `/inventory/categories/${editingId}` : '/inventory/categories';
        const method = editingId ? 'PUT' : 'POST';

        const payload = {
            name: formData.name,
            code: formData.code.toUpperCase(),
            parent_id: formData.parent_id ? Number(formData.parent_id) : null,
            item_type_id: formData.item_type_id ? Number(formData.item_type_id) : null,
            description: formData.description || null,
            is_active: formData.is_active,
        };

        fetch(url, {
            method,
            headers: {
                'Content-Type': 'application/json',
                Accept: 'application/json',
                'X-CSRF-TOKEN': csrfToken,
            },
            body: JSON.stringify(payload),
        })
            .then(async (res) => {
                const data = await res.json();
                if (!res.ok) {
                    if (data.errors) {
                        setFormErrors(
                            Object.fromEntries(
                                Object.entries(data.errors).map(([k, v]) => [k, Array.isArray(v) ? v[0] : String(v)])
                            )
                        );
                    }
                    throw new Error(data.message || 'Validation failed');
                }
                return data;
            })
            .then((data) => {
                setIsModalOpen(false);
                setStatusMessage(data.message || (editingId ? 'Category updated.' : 'Category created.'));
                if (data.category) {
                    setCategories((prev) => {
                        const existing = prev.filter((c) => c.id !== data.category.id);
                        return [...existing, {
                            id: data.category.id,
                            name: data.category.name,
                            code: data.category.code,
                            parent_id: data.category.parent_id,
                            item_type_id: data.category.item_type_id,
                        }].sort((a, b) => a.name.localeCompare(b.name));
                    });
                }
                setReloadKey((prev) => prev + 1);
            })
            .catch((err) => {
                if (!formErrors || Object.keys(formErrors).length === 0) {
                    setErrorMessage(err.message);
                }
            })
            .finally(() => {
                setIsSaving(false);
            });
    };

    return (
        <AccessShell
            title="Item Categories"
            description="Manage multi-level category hierarchy, taxonomy, and item classifications."
            breadcrumbs={[{ label: 'Inventory' }, { label: 'Item & Catalog', href: '/inventory/items' }, { label: 'Categories' }]}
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
                    {can.manage && (
                        <Button
                            size="sm"
                            onClick={openCreateModal}
                            className="gap-1.5 bg-[#0057C6] hover:bg-[#0046A0] text-white"
                        >
                            <Plus className="size-4" />
                            Add Category
                        </Button>
                    )}
                </div>
            }
        >
            <Head title="Categories - Inventory" />

            {stats && <StatCards stats={stats} />}

            <div className="space-y-4">
                {statusMessage && (
                    <div className="p-3 text-xs rounded-md bg-emerald-500/10 border border-emerald-500/20 text-emerald-700 dark:text-emerald-400 flex items-center gap-2">
                        <CheckCircle2 className="size-4 shrink-0" />
                        <span>{statusMessage}</span>
                    </div>
                )}

                {errorMessage && (
                    <div className="p-3 text-xs rounded-md bg-destructive/10 border border-destructive/20 text-destructive flex items-center gap-2">
                        <AlertCircle className="size-4 shrink-0" />
                        <span>{errorMessage}</span>
                    </div>
                )}

                <YajraTable
                    ajaxUrl="/inventory/categories/data"
                    columns={columns}
                    order={[0, 'asc']}
                    pageLength={15}
                    reloadKey={reloadKey}
                    searchPlaceholder="Search categories by name, code..."
                    onAction={handleAction}
                />
            </div>

            {/* Create / Edit Category Modal */}
            <Dialog open={isModalOpen} onOpenChange={setIsModalOpen}>
                <DialogContent className="sm:max-w-md">
                    <DialogHeader>
                        <DialogTitle className="flex items-center gap-2">
                            <Tags className="size-5 text-[#0057C6]" />
                            {editingId ? 'Edit Category' : 'Create Category'}
                        </DialogTitle>
                        <DialogDescription>
                            {editingId
                                ? 'Update category code, name, parent hierarchy, item type, and status.'
                                : 'Define a new category to group related items in the catalog.'}
                        </DialogDescription>
                    </DialogHeader>

                    <form onSubmit={handleSubmit} className="space-y-3.5 py-1">
                        <div className="space-y-1">
                            <label className="text-xs font-semibold text-foreground">
                                Category Name <span className="text-destructive">*</span>
                            </label>
                            <input
                                type="text"
                                required
                                placeholder="e.g. IT Hardware & Peripherals"
                                value={formData.name}
                                onChange={(e) => setFormData({ ...formData, name: e.target.value })}
                                className="w-full rounded-md border border-input bg-background px-3 py-1.5 text-sm focus:border-primary focus:outline-none"
                            />
                            {formErrors.name && <p className="text-xs text-destructive">{formErrors.name}</p>}
                        </div>

                        <div className="space-y-1">
                            <label className="text-xs font-semibold text-foreground">
                                Category Code <span className="text-destructive">*</span>
                            </label>
                            <input
                                type="text"
                                required
                                placeholder="e.g. ITH"
                                value={formData.code}
                                onChange={(e) => setFormData({ ...formData, code: e.target.value.toUpperCase() })}
                                className="w-full rounded-md border border-input bg-background px-3 py-1.5 text-sm font-mono focus:border-primary focus:outline-none uppercase"
                            />
                            {formErrors.code && <p className="text-xs text-destructive">{formErrors.code}</p>}
                        </div>

                        {/* Item Type (Classification) Dropdown */}
                        <div className="space-y-1">
                            <label className="text-xs font-semibold text-foreground">
                                Item Type (Classification)
                            </label>
                            <select
                                value={formData.item_type_id}
                                onChange={(e) => setFormData({ ...formData, item_type_id: e.target.value })}
                                className="w-full rounded-md border border-input bg-background px-3 py-1.5 text-sm focus:border-primary focus:outline-none"
                            >
                                <option value="">-- General / Any Item Type --</option>
                                {itemTypes.map((t) => (
                                    <option key={t.id} value={t.id}>
                                        {t.name} ({t.code})
                                    </option>
                                ))}
                            </select>
                            {formErrors.item_type_id && (
                                <p className="text-xs text-destructive">{formErrors.item_type_id}</p>
                            )}
                        </div>

                        <div className="space-y-1">
                            <label className="text-xs font-semibold text-foreground">Parent Category (Optional)</label>
                            <select
                                value={formData.parent_id}
                                onChange={(e) => setFormData({ ...formData, parent_id: e.target.value })}
                                className="w-full rounded-md border border-input bg-background px-3 py-1.5 text-sm focus:border-primary focus:outline-none"
                            >
                                <option value="">-- None (Top-Level Category) --</option>
                                {categories
                                    .filter((c) => !editingId || c.id !== editingId)
                                    .map((c) => (
                                        <option key={c.id} value={c.id}>
                                            {c.name} ({c.code})
                                        </option>
                                    ))}
                            </select>
                            {formErrors.parent_id && <p className="text-xs text-destructive">{formErrors.parent_id}</p>}
                        </div>

                        <div className="space-y-1">
                            <label className="text-xs font-semibold text-foreground">Description (Optional)</label>
                            <textarea
                                rows={2}
                                placeholder="Notes about what belongs in this category..."
                                value={formData.description}
                                onChange={(e) => setFormData({ ...formData, description: e.target.value })}
                                className="w-full rounded-md border border-input bg-background px-3 py-1.5 text-sm focus:border-primary focus:outline-none resize-none"
                            />
                            {formErrors.description && <p className="text-xs text-destructive">{formErrors.description}</p>}
                        </div>

                        <div className="flex items-center gap-2 pt-1">
                            <input
                                type="checkbox"
                                id="is_active_cat_checkbox"
                                checked={formData.is_active}
                                onChange={(e) => setFormData({ ...formData, is_active: e.target.checked })}
                                className="size-4 rounded border-input text-[#0057C6] focus:ring-primary"
                            />
                            <label htmlFor="is_active_cat_checkbox" className="text-xs font-medium text-foreground cursor-pointer">
                                Active (available in item forms)
                            </label>
                        </div>

                        <DialogFooter className="pt-2 border-t">
                            <Button type="button" variant="outline" onClick={() => setIsModalOpen(false)}>
                                Cancel
                            </Button>
                            <Button
                                type="submit"
                                disabled={isSaving}
                                className="bg-[#0057C6] hover:bg-[#0046A0] text-white"
                            >
                                {isSaving ? 'Saving...' : editingId ? 'Update Category' : 'Create Category'}
                            </Button>
                        </DialogFooter>
                    </form>
                </DialogContent>
            </Dialog>
        </AccessShell>
    );
}
