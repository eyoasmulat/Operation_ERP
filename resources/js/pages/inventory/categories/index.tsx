import { useState } from 'react';
import { usePage } from '@inertiajs/react';
import { Plus } from 'lucide-react';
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

type Stat = { label: string; value: number };

type PageProps = {
    stats: Stat[];
    can: { manage: boolean };
};

type FormState = {
    name: string;
    code: string;
    track_individually: boolean;
    description: string;
    is_active: boolean;
};

type CategoryRow = {
    id: number;
    name: string;
    code: string;
    track_individually: boolean;
    handling: string;
    items_count: number;
    description: string | null;
    is_active: boolean;
};

const emptyForm: FormState = { name: '', code: '', track_individually: false, description: '', is_active: true };

const selectClass = 'flex h-9 w-full rounded-md border border-input bg-background px-3 py-1 text-sm shadow-sm focus:outline-none focus:ring-1 focus:ring-ring';

const columns: YajraColumn[] = [
    { data: 'code_badge', title: 'Code', orderable: false, searchable: false },
    { data: 'name', title: 'Category' },
    { data: 'handling', title: 'Item Handling', orderable: false, searchable: false },
    { data: 'items_count', title: 'Items', className: 'text-right', orderable: false, searchable: false },
    { data: 'status_badge', title: 'Status', orderable: false, searchable: false },
    { data: 'actions', title: 'Actions', orderable: false, searchable: false, className: 'text-right w-28' },
];

export default function InventoryCategoriesIndex() {
    const { stats, can } = usePage<PageProps>().props;
    const [reloadKey, setReloadKey] = useState(0);
    const [isOpen, setIsOpen] = useState(false);
    const [editingId, setEditingId] = useState<number | null>(null);
    const [form, setForm] = useState<FormState>(emptyForm);
    const [errors, setErrors] = useState<Record<string, string>>({});
    const [failure, setFailure] = useState<string | null>(null);
    const [isSaving, setIsSaving] = useState(false);

    const openCreate = () => {
        setEditingId(null);
        setForm(emptyForm);
        setErrors({});
        setFailure(null);
        setIsOpen(true);
    };

    const handleAction = async (action: string, dataset: DOMStringMap) => {
        const id = dataset.id;
        if (!id) return;

        if (action === 'edit') {
            try {
                const res = await inventoryFetch<{ category: EditForm & { id: number } }>(`/inventory/categories/${id}`);
                const cat = res.category;
                setEditingId(Number(id));
                setForm({
                    name: cat.name,
                    code: cat.code,
                    track_individually: Boolean(cat.track_individually),
                    description: cat.description ?? '',
                    is_active: Boolean(cat.is_active ?? true),
                });
                setErrors({});
                setFailure(null);
                setIsOpen(true);
            } catch {
                setFailure('Unable to load category.');
            }
        }
        if (action === 'delete') {
            if (!window.confirm(`Delete category "${dataset.name}"?`)) return;
            try {
                await inventoryFetch(`/inventory/categories/${id}`, 'DELETE');
                setReloadKey((k) => k + 1);
            } catch (err) {
                setFailure(err instanceof InventoryRequestError ? err.message : 'Unable to delete.');
            }
        }
    };

    const save = async (e: React.FormEvent) => {
        e.preventDefault();
        setIsSaving(true);
        setErrors({});
        setFailure(null);

        try {
            await inventoryFetch(
                editingId ? `/inventory/categories/${editingId}` : '/inventory/categories',
                editingId ? 'PUT' : 'POST',
                {
                    name: form.name,
                    code: form.code.toUpperCase(),
                    track_individually: form.track_individually,
                    description: form.description || null,
                    is_active: form.is_active,
                },
            );
            setIsOpen(false);
            setReloadKey((k) => k + 1);
        } catch (err) {
            if (err instanceof InventoryRequestError) {
                setErrors(err.errors);
                setFailure(err.message);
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
            breadcrumbs={[{ label: 'Inventory', href: '/inventory/items' }, { label: 'Categories' }]}
            actions={
                can.manage ? (
                    <Button size="sm" onClick={openCreate}>
                        <Plus className="size-4" /> Add Category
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

            <YajraTable
                ajaxUrl="/inventory/categories/data"
                columns={columns}
                order={[1, 'asc']}
                pageLength={25}
                reloadKey={reloadKey}
                emptyMessage="No categories have been created yet."
                searchPlaceholder="Search by category name or code..."
                onAction={handleAction}
            />

            <Dialog open={isOpen} onOpenChange={setIsOpen}>
                <DialogContent className="sm:max-w-lg">
                    <DialogHeader>
                        <DialogTitle>{editingId ? 'Edit Category' : 'Add Category'}</DialogTitle>
                        <DialogDescription>Define how items in this category are managed.</DialogDescription>
                    </DialogHeader>
                    <form id="cat-form" onSubmit={save} className="grid gap-4 sm:grid-cols-2">
                        <div>
                            <Label htmlFor="cat-name">Category Name <span className="text-destructive">*</span></Label>
                            <Input id="cat-name" required value={form.name} onChange={(e) => setForm({ ...form, name: e.target.value })} placeholder="Computer Equipment" />
                            {errors.name && <p className="mt-1 text-xs text-destructive">{errors.name}</p>}
                        </div>
                        <div>
                            <Label htmlFor="cat-code">Code <span className="text-destructive">*</span></Label>
                            <Input id="cat-code" required maxLength={4} value={form.code} onChange={(e) => setForm({ ...form, code: e.target.value.toUpperCase() })} placeholder="CMP" className="font-mono uppercase" />
                            {errors.code && <p className="mt-1 text-xs text-destructive">{errors.code}</p>}
                        </div>
                        <div className="sm:col-span-2">
                            <Label htmlFor="cat-handling">Item Handling <span className="text-destructive">*</span></Label>
                            <select id="cat-handling" className={selectClass} value={form.track_individually ? 'individual' : 'quantity'} onChange={(e) => setForm({ ...form, track_individually: e.target.value === 'individual' })}>
                                <option value="individual">Individually managed (one record per physical unit)</option>
                                <option value="quantity">Quantity-based (one record with quantity)</option>
                            </select>
                            <p className="mt-1 text-[10px] text-muted-foreground">The Category controls tracking — no Tracking Mode field on the item form.</p>
                        </div>
                        <div className="sm:col-span-2">
                            <Label htmlFor="cat-desc">Description</Label>
                            <Textarea id="cat-desc" rows={2} value={form.description} onChange={(e) => setForm({ ...form, description: e.target.value })} />
                        </div>
                        <label className="flex items-center gap-2 text-xs font-semibold text-foreground sm:col-span-2">
                            <input type="checkbox" checked={form.is_active} onChange={(e) => setForm({ ...form, is_active: e.target.checked })} className="size-4 rounded border-input" />
                            Active category
                        </label>
                    </form>
                    {failure && <p className="text-xs text-destructive">{failure}</p>}
                    <DialogFooter>
                        <Button variant="outline" onClick={() => setIsOpen(false)}>Cancel</Button>
                        <Button type="submit" form="cat-form" disabled={isSaving}>{isSaving ? 'Saving…' : 'Save Category'}</Button>
                    </DialogFooter>
                </DialogContent>
            </Dialog>
        </AccessShell>
    );
}
