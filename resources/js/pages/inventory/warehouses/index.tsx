import { useState } from 'react';
import { Link, usePage } from '@inertiajs/react';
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

type Stat = { label: string; value: number | string };
type Manager = { id: number; name: string };
type PageProps = {
    stats: Stat[];
    managers: Manager[];
    can: { manage: boolean };
};

type EditForm = {
    name: string;
    code: string;
    location: string;
    manager_id: string;
    description: string;
    allow_negative_stock: boolean;
    is_active: boolean;
};

const emptyEdit: EditForm = { name: '', code: '', location: '', manager_id: '', description: '', allow_negative_stock: false, is_active: true };
const selectCls = 'flex h-9 w-full rounded-md border border-input bg-background px-3 py-1 text-sm shadow-sm focus:outline-none focus:ring-1 focus:ring-ring';

const columns: YajraColumn[] = [
    { data: 'code', title: 'Code', orderable: false, searchable: false },
    { data: 'name', title: 'Warehouse' },
    { data: 'manager_name', title: 'Manager', orderable: false, searchable: false },
    { data: 'items_count_cell', title: 'Items', orderable: false, searchable: false, className: 'text-right' },
    { data: 'total_qty_cell', title: 'Total Units', orderable: false, searchable: false, className: 'text-right' },
    { data: 'status_badge', title: 'Status', orderable: false, searchable: false },
    { data: 'actions', title: 'Actions', orderable: false, searchable: false, className: 'text-right w-28' },
];

export default function InventoryWarehousesIndex() {
    const { stats, managers, can } = usePage<PageProps>().props;
    const [reloadKey, setReloadKey] = useState(0);
    const [isOpen, setIsOpen] = useState(false);
    const [editingId, setEditingId] = useState<number | null>(null);
    const [form, setForm] = useState<EditForm>(emptyEdit);
    const [errors, setErrors] = useState<Record<string, string>>({});
    const [failure, setFailure] = useState<string | null>(null);
    const [isSaving, setIsSaving] = useState(false);

    const openCreate = () => {
        setEditingId(null);
        setForm(emptyEdit);
        setErrors({});
        setFailure(null);
        setIsOpen(true);
    };

    const handleAction = async (action: string, dataset: DOMStringMap) => {
        const id = dataset.id;
        if (!id) return;

        if (action === 'edit') {
            try {
                const res = await inventoryFetch<{ warehouse: EditForm & { id: number } }>(`/inventory/warehouses/${id}`);
                const w = res.warehouse;
                setEditingId(Number(id));
                setForm({
                    name: w.name,
                    code: w.code,
                    location: (w as any).location ?? '',
                    manager_id: w.manager_id ? String(w.manager_id) : '',
                    description: (w as any).description ?? '',
                    allow_negative_stock: Boolean((w as any).allow_negative_stock),
                    is_active: Boolean((w as any).is_active ?? true),
                });
                setErrors({});
                setFailure(null);
                setIsOpen(true);
            } catch { setFailure('Unable to load warehouse.'); }
        }
    };

    const save = async (e: React.FormEvent) => {
        e.preventDefault();
        setIsSaving(true);
        setErrors({});
        setFailure(null);

        const payload = {
            name: form.name,
            code: form.code.toUpperCase(),
            location: form.location || null,
            manager_id: form.manager_id ? Number(form.manager_id) : null,
            description: form.description || null,
            allow_negative_stock: form.allow_negative_stock,
            is_active: form.is_active,
        };

        try {
            await inventoryFetch(
                editingId ? `/inventory/warehouses/${editingId}` : '/inventory/warehouses',
                editingId ? 'PUT' : 'POST',
                payload,
            );
            setIsOpen(false);
            setReloadKey((k) => k + 1);
        } catch (err) {
            if (err instanceof InventoryRequestError) {
                setErrors(err.errors);
                setFailure(err.message);
            } else {
                setFailure('Unable to save warehouse.');
            }
        } finally { setIsSaving(false); }
    };

    return (
        <AccessShell
            title="Warehouses"
            description="Storage locations with item balances and control settings."
            breadcrumbs={[{ label: 'Inventory', href: '/inventory/items' }, { label: 'Warehouses' }]}
            actions={
                can.manage ? (
                    <Button size="sm" onClick={openCreate}>
                        <Plus className="size-4" /> Add Warehouse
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
                ajaxUrl="/inventory/warehouses/data"
                columns={columns}
                order={[1, 'asc']}
                pageLength={25}
                reloadKey={reloadKey}
                emptyMessage="No warehouses configured yet."
                searchPlaceholder="Search by name, code, or location..."
                onAction={handleAction}
            />

            <Dialog open={isOpen} onOpenChange={setIsOpen}>
                <DialogContent className="sm:max-w-lg">
                    <DialogHeader>
                        <DialogTitle>{editingId ? 'Edit Warehouse' : 'Add Warehouse'}</DialogTitle>
                        <DialogDescription>Configure warehouse details and stock control settings.</DialogDescription>
                    </DialogHeader>
                    <form id="wh-form" onSubmit={save} className="grid gap-4 sm:grid-cols-2">
                        <div>
                            <Label htmlFor="wh-name">Name <span className="text-destructive">*</span></Label>
                            <Input id="wh-name" required value={form.name} onChange={(e) => setForm({ ...form, name: e.target.value })} placeholder="Main Warehouse" />
                            {errors.name && <p className="mt-1 text-xs text-destructive">{errors.name}</p>}
                        </div>
                        <div>
                            <Label htmlFor="wh-code">Code <span className="text-destructive">*</span></Label>
                            <Input id="wh-code" required value={form.code} onChange={(e) => setForm({ ...form, code: e.target.value.toUpperCase() })} placeholder="MAIN" className="font-mono uppercase" />
                            {errors.code && <p className="mt-1 text-xs text-destructive">{errors.code}</p>}
                        </div>
                        <div className="sm:col-span-2">
                            <Label htmlFor="wh-loc">Location / Address</Label>
                            <Input id="wh-loc" value={form.location} onChange={(e) => setForm({ ...form, location: e.target.value })} placeholder="Addis Ababa" />
                        </div>
                        <div className="sm:col-span-2">
                            <Label htmlFor="wh-mgr">Warehouse Manager</Label>
                            <select id="wh-mgr" className={selectCls} value={form.manager_id} onChange={(e) => setForm({ ...form, manager_id: e.target.value })}>
                                <option value="">— None —</option>
                                {managers.map((m) => <option key={m.id} value={m.id}>{m.name}</option>)}
                            </select>
                        </div>
                        <div className="sm:col-span-2">
                            <Label htmlFor="wh-desc">Description</Label>
                            <Textarea id="wh-desc" rows={2} value={form.description} onChange={(e) => setForm({ ...form, description: e.target.value })} />
                        </div>
                        <label className="flex items-center gap-2 text-xs font-semibold text-foreground">
                            <input type="checkbox" checked={form.allow_negative_stock} onChange={(e) => setForm({ ...form, allow_negative_stock: e.target.checked })} className="size-4 rounded border-input" />
                            Allow negative stock
                        </label>
                        <label className="flex items-center gap-2 text-xs font-semibold text-foreground">
                            <input type="checkbox" checked={form.is_active} onChange={(e) => setForm({ ...form, is_active: e.target.checked })} className="size-4 rounded border-input" />
                            Active warehouse
                        </label>
                    </form>
                    {failure && <p className="text-xs text-destructive">{failure}</p>}
                    <DialogFooter>
                        <Button variant="outline" onClick={() => setIsOpen(false)}>Cancel</Button>
                        <Button type="submit" form="wh-form" disabled={isSaving}>{isSaving ? 'Saving…' : 'Save Warehouse'}</Button>
                    </DialogFooter>
                </DialogContent>
            </Dialog>
        </AccessShell>
    );
}
