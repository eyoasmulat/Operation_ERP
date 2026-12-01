import { useMemo, useState } from 'react';
import { Head, usePage } from '@inertiajs/react';
import { Pencil, Plus, Trash2 } from 'lucide-react';
import AccessShell from '@/components/access/access-shell';
import InventoryFilterBar, {
    emptyInventoryFilters,
    matchesInventoryFilters,
} from '@/components/inventory/filters';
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

type Category = {
    id: number;
    created_at?: string | null;
    name: string;
    code: string;
    track_individually: boolean;
    handling: string;
    items_count: number;
    description: string | null;
    is_active: boolean;
};

type PageProps = {
    categories: Category[];
    can: { manage: boolean };
};

type FormState = {
    name: string;
    code: string;
    track_individually: boolean;
    description: string;
    is_active: boolean;
};

const emptyForm: FormState = {
    name: '',
    code: '',
    track_individually: false,
    description: '',
    is_active: true,
};

export default function InventoryCategoriesIndex() {
    const { categories: initialCategories, can } = usePage<PageProps>().props;
    const [categories, setCategories] = useState<Category[]>(initialCategories ?? []);
    const [filters, setFilters] = useState(emptyInventoryFilters);
    const [isModalOpen, setIsModalOpen] = useState(false);
    const [editingId, setEditingId] = useState<number | null>(null);
    const [form, setForm] = useState<FormState>(emptyForm);
    const [errors, setErrors] = useState<Record<string, string>>({});
    const [message, setMessage] = useState<string | null>(null);
    const [failure, setFailure] = useState<string | null>(null);
    const [isSaving, setIsSaving] = useState(false);

    const visibleCategories = useMemo(
        () =>
            categories.filter((category) =>
                matchesInventoryFilters(filters, category.created_at, [
                    category.name,
                    category.code,
                    category.description,
                    category.handling,
                ])
            ),
        [categories, filters]
    );

    const openCreate = () => {
        setEditingId(null);
        setForm(emptyForm);
        setErrors({});
        setFailure(null);
        setIsModalOpen(true);
    };

    const openEdit = (category: Category) => {
        setEditingId(category.id);
        setForm({
            name: category.name,
            code: category.code,
            track_individually: category.track_individually,
            description: category.description ?? '',
            is_active: category.is_active,
        });
        setErrors({});
        setFailure(null);
        setIsModalOpen(true);
    };

    const remove = async (category: Category) => {
        if (!window.confirm(`Delete category [${category.name}]?`)) {
            return;
        }

        setMessage(null);
        setFailure(null);

        try {
            const response = await inventoryFetch<{ message: string }>(
                `/inventory/categories/${category.id}`,
                'DELETE'
            );
            setCategories((current) => current.filter((item) => item.id !== category.id));
            setMessage(response.message ?? `Category [${category.name}] deleted.`);
        } catch (error) {
            setFailure(error instanceof InventoryRequestError ? error.message : 'Unable to delete the category.');
        }
    };

    const save = async (event: React.FormEvent) => {
        event.preventDefault();
        setIsSaving(true);
        setErrors({});
        setFailure(null);

        try {
            const response = await inventoryFetch<{ message: string; category: Category }>(
                editingId ? `/inventory/categories/${editingId}` : '/inventory/categories',
                editingId ? 'PUT' : 'POST',
                {
                    name: form.name,
                    code: form.code.toUpperCase(),
                    track_individually: form.track_individually,
                    description: form.description || null,
                    is_active: form.is_active,
                }
            );

            setCategories((current) =>
                [...current.filter((item) => item.id !== response.category.id), response.category].sort((a, b) =>
                    a.name.localeCompare(b.name)
                )
            );
            setMessage(response.message ?? 'Category saved.');
            setIsModalOpen(false);
        } catch (error) {
            if (error instanceof InventoryRequestError) {
                setErrors(error.errors);
                setFailure(error.message);
            } else {
                setFailure('Unable to save the category.');
            }
        } finally {
            setIsSaving(false);
        }
    };

    return (
        <AccessShell
            title="Categories"
            description="Categories group items and determine how items are managed."
            breadcrumbs={[{ label: 'Inventory' }, { label: 'Categories' }]}
            actions={
                can.manage ? (
                    <Button size="sm" onClick={openCreate}>
                        <Plus className="size-4" /> Add Category
                    </Button>
                ) : undefined
            }
        >
            <Head title="Categories - Inventory" />

            <InventoryFilterBar
                filters={filters}
                onChange={setFilters}
                contentPlaceholder="Search categories by name, code or description..."
            />

            {message && <p className="mb-4 text-sm font-semibold text-emerald-700">{message}</p>}
            {failure && <p className="mb-4 text-sm font-semibold text-destructive">{failure}</p>}

            <Panel
                title="Category Register"
                subtitle="New categories become available immediately in Add Item."
                right={<Badge tone="blue">{visibleCategories.length} categories</Badge>}
            >
                <div className="overflow-x-auto rounded-lg border border-border">
                    <table className={tableClass}>
                        <thead>
                            <tr>
                                <th className={thClass}>Category</th>
                                <th className={thClass}>Code</th>
                                <th className={thClass}>Item handling</th>
                                <th className={thClass}>Items</th>
                                <th className={thClass}>Status</th>
                                <th className={thClass}>Actions</th>
                            </tr>
                        </thead>
                        <tbody>
                            {visibleCategories.length === 0 ? (
                                <EmptyRow colSpan={6}>No categories have been created yet.</EmptyRow>
                            ) : (
                                visibleCategories.map((category) => (
                                    <tr key={category.id}>
                                        <td className={tdClass}>
                                            <span className="font-bold text-foreground">{category.name}</span>
                                            {category.description && (
                                                <span className="block text-[11px] text-muted-foreground">
                                                    {category.description}
                                                </span>
                                            )}
                                        </td>
                                        <td className={`${tdClass} font-mono text-xs`}>{category.code}</td>
                                        <td className={tdClass}>{category.handling}</td>
                                        <td className={tdClass}>{category.items_count}</td>
                                        <td className={tdClass}>
                                            <Badge tone={category.is_active ? 'green' : 'neutral'}>
                                                {category.is_active ? 'Active' : 'Inactive'}
                                            </Badge>
                                        </td>
                                        <td className={tdClass}>
                                            {can.manage && (
                                                <div className="flex gap-1">
                                                    <Button size="sm" variant="outline" onClick={() => openEdit(category)}>
                                                        <Pencil className="size-3.5" /> Edit
                                                    </Button>
                                                    <Button size="sm" variant="ghost" onClick={() => remove(category)}>
                                                        <Trash2 className="size-3.5 text-destructive" /> Delete
                                                    </Button>
                                                </div>
                                            )}
                                        </td>
                                    </tr>
                                ))
                            )}
                        </tbody>
                    </table>
                </div>

                <Notice>
                    No Tracking Mode field is shown in Add Item. Category controls the individual-versus-quantity
                    handling rule.
                </Notice>
            </Panel>

            <Dialog open={isModalOpen} onOpenChange={setIsModalOpen}>
                <DialogContent className="sm:max-w-lg">
                    <DialogHeader>
                        <DialogTitle>{editingId ? 'Edit Category' : 'Add Category'}</DialogTitle>
                        <DialogDescription>Define how items in this category are managed.</DialogDescription>
                    </DialogHeader>

                    <form id="category-form" onSubmit={save} className="grid gap-4 sm:grid-cols-2">
                        <div>
                            <Label htmlFor="category-name">Category Name *</Label>
                            <Input
                                id="category-name"
                                value={form.name}
                                onChange={(event) => setForm({ ...form, name: event.target.value })}
                                placeholder="Computer Equipment"
                                aria-invalid={Boolean(errors.name)}
                            />
                            {errors.name && <p className="mt-1 text-xs text-destructive">{errors.name}</p>}
                        </div>
                        <div>
                            <Label htmlFor="category-code">Category Code *</Label>
                            <Input
                                id="category-code"
                                maxLength={4}
                                value={form.code}
                                onChange={(event) => setForm({ ...form, code: event.target.value.toUpperCase() })}
                                placeholder="CMP"
                                aria-invalid={Boolean(errors.code)}
                            />
                            {errors.code && <p className="mt-1 text-xs text-destructive">{errors.code}</p>}
                        </div>
                        <div className="sm:col-span-2">
                            <Label htmlFor="category-handling">Item Handling *</Label>
                            <select
                                id="category-handling"
                                className={selectClass}
                                value={form.track_individually ? 'individual' : 'quantity'}
                                onChange={(event) =>
                                    setForm({ ...form, track_individually: event.target.value === 'individual' })
                                }
                            >
                                <option value="individual">Individually managed (one record per physical unit)</option>
                                <option value="quantity">Quantity-based (one record with quantity)</option>
                            </select>
                            <p className="mt-1 text-[10px] text-muted-foreground">
                                Replaces a Tracking Mode field on the Item form.
                            </p>
                        </div>
                        <div className="sm:col-span-2">
                            <Label htmlFor="category-description">Description</Label>
                            <Textarea
                                id="category-description"
                                rows={2}
                                value={form.description}
                                onChange={(event) => setForm({ ...form, description: event.target.value })}
                            />
                        </div>
                        <label className="flex items-center gap-2 text-xs font-semibold text-foreground sm:col-span-2">
                            <input
                                type="checkbox"
                                checked={form.is_active}
                                onChange={(event) => setForm({ ...form, is_active: event.target.checked })}
                                className="size-4 rounded border-input"
                            />
                            Active category
                        </label>
                    </form>

                    <DialogFooter>
                        <Button variant="outline" onClick={() => setIsModalOpen(false)}>
                            Cancel
                        </Button>
                        <Button type="submit" form="category-form" disabled={isSaving}>
                            {isSaving ? 'Saving…' : 'Save Category'}
                        </Button>
                    </DialogFooter>
                </DialogContent>
            </Dialog>
        </AccessShell>
    );
}
