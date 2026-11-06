import { FormEvent, useState } from 'react';
import { Head, router, useForm } from '@inertiajs/react';
import { Package, Pencil, Plus, Power, Search, Trash2 } from 'lucide-react';
import PageHeader from '../../../components/common/page-header';
import ModuleSubnav from '../../../components/common/module-subnav';
import { AlertDialog, AlertDialogAction, AlertDialogCancel, AlertDialogContent, AlertDialogDescription, AlertDialogFooter, AlertDialogHeader, AlertDialogTitle } from '../../../components/shadcn/alert-dialog';
import { Badge } from '../../../components/shadcn/badge';
import { Button } from '../../../components/shadcn/button';
import { Dialog, DialogContent, DialogDescription, DialogFooter, DialogHeader, DialogTitle } from '../../../components/shadcn/dialog';
import { Input } from '../../../components/shadcn/input';
import { Select, SelectContent, SelectItem, SelectTrigger, SelectValue } from '../../../components/shadcn/select';
import { Switch } from '../../../components/shadcn/switch';
import { Textarea } from '../../../components/shadcn/textarea';
import AppLayout from '../../../layouts/app-layout';
import { cn } from '../../../lib/utils';

type Product = {
    id: number;
    name: string;
    sku: string | null;
    description: string | null;
    type: string | null;
    unit_price: string | number | null;
    currency: string;
    is_active: boolean;
};

type Props = {
    products: Product[];
    filters: { search: string; status: string | null };
    currencies: string[];
    defaultCurrency?: string;
    can: { manage: boolean };
};

export default function ProductsIndex({ products, filters, currencies = ['USD'], defaultCurrency, can }: Props) {
    const [search, setSearch] = useState(filters.search || '');
    const [statusFilter, setStatusFilter] = useState<string>(filters.status || 'all');
    const [createOpen, setCreateOpen] = useState(false);
    const [editingProduct, setEditingProduct] = useState<Product | null>(null);
    const [deleteTarget, setDeleteTarget] = useState<Product | null>(null);

    const createForm = useForm({
        name: '',
        sku: '',
        description: '',
        type: 'service',
        unit_price: '',
        currency: defaultCurrency || currencies[0] || 'ETB',
        is_active: true,
    });

    const editForm = useForm({
        name: '',
        sku: '',
        description: '',
        type: 'service',
        unit_price: '',
        currency: 'USD',
        is_active: true,
    });

    function handleSearch(e: FormEvent) {
        e.preventDefault();
        router.get('/crm/products', { search: search || undefined, status: statusFilter !== 'all' ? statusFilter : undefined }, { preserveState: true });
    }

    function handleFilterChange(newStatus: string) {
        setStatusFilter(newStatus);
        router.get('/crm/products', { search: search || undefined, status: newStatus !== 'all' ? newStatus : undefined }, { preserveState: true });
    }

    function openCreate() {
        createForm.reset();
        createForm.clearErrors();
        setCreateOpen(true);
    }

    function openEdit(product: Product) {
        setEditingProduct(product);
        editForm.setData({
            name: product.name,
            sku: product.sku ?? '',
            description: product.description ?? '',
            type: product.type ?? 'service',
            unit_price: product.unit_price != null ? String(product.unit_price) : '',
            currency: product.currency || defaultCurrency || 'USD',
            is_active: product.is_active,
        });
        editForm.clearErrors();
    }

    function submitCreate(e: FormEvent) {
        e.preventDefault();
        createForm.post('/crm/products', {
            preserveScroll: true,
            onSuccess: () => {
                setCreateOpen(false);
                createForm.reset();
            },
        });
    }

    function submitEdit(e: FormEvent) {
        e.preventDefault();
        if (!editingProduct) return;

        editForm.put(`/crm/products/${editingProduct.id}`, {
            preserveScroll: true,
            onSuccess: () => setEditingProduct(null),
        });
    }

    function handleToggle(product: Product) {
        router.patch(`/crm/products/${product.id}/toggle`, {}, { preserveScroll: true });
    }

    function handleDelete() {
        if (!deleteTarget) return;

        router.delete(`/crm/products/${deleteTarget.id}`, {
            preserveScroll: true,
            onSuccess: () => setDeleteTarget(null),
        });
    }

    return (
        <div className="space-y-6">
            <Head title="Products & Services" />
            <PageHeader
                variant="hero"
                breadcrumbs={[{ label: 'CRM', href: '/crm/opportunities' }, { label: 'Opportunities', href: '/crm/opportunities' }, { label: 'Products Catalog' }]}
                title="Products & Services"
                description="Manage catalog products, rate cards, and services offered to clients."
                actions={
                    can.manage ? (
                        <Button size="sm" onClick={openCreate} className="gap-1.5">
                            <Plus className="size-4" />
                            New product
                        </Button>
                    ) : undefined
                }
            />

            <ModuleSubnav
                items={[
                    { label: 'All Opportunities', href: '/crm/opportunities', exact: true },
                    { label: 'Kanban Board', href: '/crm/opportunities/board' },
                    { label: 'Pipeline Stages', href: '/crm/opportunities/stages' },
                    { label: 'Closed Lost Reasons', href: '/crm/opportunities/lost-reasons' },
                    { label: 'Products Catalog', href: '/crm/products' },
                ]}
            />

            <section className="rounded-2xl border border-border bg-card p-6">
                <div className="flex flex-col gap-4 sm:flex-row sm:items-center sm:justify-between">
                    <form onSubmit={handleSearch} className="relative flex-1 max-w-sm">
                        <Search className="absolute left-3 top-2.5 size-4 text-muted-foreground" />
                        <Input
                            placeholder="Search by name, SKU..."
                            value={search}
                            onChange={(e) => setSearch(e.target.value)}
                            className="pl-9"
                        />
                    </form>

                    <div className="flex items-center gap-1.5 self-start sm:self-auto">
                        {['all', 'active', 'inactive'].map((tab) => (
                            <button
                                key={tab}
                                type="button"
                                onClick={() => handleFilterChange(tab)}
                                className={cn(
                                    'rounded-lg px-3 py-1.5 text-xs font-semibold capitalize transition-colors',
                                    statusFilter === tab
                                        ? 'bg-secondary font-bold text-primary shadow-xs'
                                        : 'text-muted-foreground hover:bg-muted hover:text-foreground'
                                )}
                            >
                                {tab}
                            </button>
                        ))}
                    </div>
                </div>

                <div className="mt-5 overflow-x-auto rounded-xl border border-border">
                    <table className="w-full text-left text-sm">
                        <thead>
                            <tr className="border-b border-border bg-muted/40 text-xs font-semibold uppercase tracking-wider text-muted-foreground">
                                <th className="px-5 py-3">Product / SKU</th>
                                <th className="px-4 py-3">Type</th>
                                <th className="px-4 py-3">Unit Price</th>
                                <th className="px-4 py-3">Status</th>
                                <th className="w-24 px-5 py-3 text-right">Actions</th>
                            </tr>
                        </thead>
                        <tbody className="divide-y divide-border/60">
                            {products.length === 0 ? (
                                <tr>
                                    <td colSpan={5} className="py-12 text-center text-muted-foreground">
                                        <Package className="mx-auto size-8 text-muted-foreground/40 mb-2" />
                                        No products or services found.
                                    </td>
                                </tr>
                            ) : (
                                products.map((product) => (
                                    <tr key={product.id} className="hover:bg-muted/30 transition-colors">
                                        <td className="px-5 py-3.5">
                                            <div className="flex flex-col">
                                                <span className="font-semibold text-foreground">{product.name}</span>
                                                {product.sku && <span className="font-mono text-xs text-muted-foreground">{product.sku}</span>}
                                                {product.description && <span className="line-clamp-1 text-xs text-muted-foreground">{product.description}</span>}
                                            </div>
                                        </td>
                                        <td className="px-4 py-3.5">
                                            <Badge variant="outline" className="capitalize text-xs">
                                                {product.type || 'service'}
                                            </Badge>
                                        </td>
                                        <td className="px-4 py-3.5 font-medium">
                                            {product.unit_price != null ? (
                                                <span>
                                                    {product.currency} {Number(product.unit_price).toLocaleString(undefined, { minimumFractionDigits: 2, maximumFractionDigits: 2 })}
                                                </span>
                                            ) : (
                                                <span className="text-muted-foreground">—</span>
                                            )}
                                        </td>
                                        <td className="px-4 py-3.5">
                                            <Badge variant={product.is_active ? 'default' : 'muted'} className="text-xs">
                                                {product.is_active ? 'Active' : 'Inactive'}
                                            </Badge>
                                        </td>
                                        <td className="px-5 py-3.5 text-right">
                                            <div className="flex justify-end gap-1">
                                                {can.manage && (
                                                    <>
                                                        <Button variant="ghost" size="icon" className="size-8" onClick={() => openEdit(product)} title="Edit">
                                                            <Pencil className="size-3.5" />
                                                        </Button>
                                                        <Button
                                                            variant="ghost"
                                                            size="icon"
                                                            className={cn('size-8', product.is_active ? 'text-muted-foreground hover:text-destructive' : 'text-primary')}
                                                            onClick={() => handleToggle(product)}
                                                            title={product.is_active ? 'Deactivate' : 'Activate'}
                                                        >
                                                            <Power className="size-3.5" />
                                                        </Button>
                                                        <Button
                                                            variant="ghost"
                                                            size="icon"
                                                            className="size-8 text-muted-foreground hover:text-destructive"
                                                            onClick={() => setDeleteTarget(product)}
                                                            title="Delete"
                                                        >
                                                            <Trash2 className="size-3.5" />
                                                        </Button>
                                                    </>
                                                )}
                                            </div>
                                        </td>
                                    </tr>
                                ))
                            )}
                        </tbody>
                    </table>
                </div>
            </section>

            {/* Create Modal */}
            <Dialog open={createOpen} onOpenChange={setCreateOpen}>
                <DialogContent className="max-w-md">
                    <DialogHeader>
                        <DialogTitle>New Product / Service</DialogTitle>
                        <DialogDescription>Add a new item to your commercial catalog.</DialogDescription>
                    </DialogHeader>
                    <form onSubmit={submitCreate} className="space-y-4 pt-2">
                        <div className="space-y-1.5">
                            <label className="text-xs font-semibold text-muted-foreground">Product Name *</label>
                            <Input
                                placeholder="e.g. ERP Implementation Consulting"
                                value={createForm.data.name}
                                onChange={(e) => createForm.setData('name', e.target.value)}
                                autoFocus
                            />
                            {createForm.errors.name && <p className="text-xs text-destructive">{createForm.errors.name}</p>}
                        </div>

                        <div className="grid grid-cols-2 gap-3">
                            <div className="space-y-1.5">
                                <label className="text-xs font-semibold text-muted-foreground">SKU / Code</label>
                                <Input
                                    placeholder="e.g. SRV-001"
                                    value={createForm.data.sku}
                                    onChange={(e) => createForm.setData('sku', e.target.value)}
                                />
                                {createForm.errors.sku && <p className="text-xs text-destructive">{createForm.errors.sku}</p>}
                            </div>

                            <div className="space-y-1.5">
                                <label className="text-xs font-semibold text-muted-foreground">Type</label>
                                <Select value={createForm.data.type} onValueChange={(val) => createForm.setData('type', val)}>
                                    <SelectTrigger>
                                        <SelectValue />
                                    </SelectTrigger>
                                    <SelectContent>
                                        <SelectItem value="service">Service</SelectItem>
                                        <SelectItem value="product">Physical Product</SelectItem>
                                        <SelectItem value="subscription">Subscription</SelectItem>
                                        <SelectItem value="training">Training</SelectItem>
                                        <SelectItem value="license">License</SelectItem>
                                    </SelectContent>
                                </Select>
                            </div>
                        </div>

                        <div className="grid grid-cols-2 gap-3">
                            <div className="space-y-1.5">
                                <label className="text-xs font-semibold text-muted-foreground">Unit Price</label>
                                <Input
                                    type="number"
                                    step="0.01"
                                    placeholder="0.00"
                                    value={createForm.data.unit_price}
                                    onChange={(e) => createForm.setData('unit_price', e.target.value)}
                                />
                                {createForm.errors.unit_price && <p className="text-xs text-destructive">{createForm.errors.unit_price}</p>}
                            </div>

                            <div className="space-y-1.5">
                                <label className="text-xs font-semibold text-muted-foreground">Currency</label>
                                <Select value={createForm.data.currency} onValueChange={(val) => createForm.setData('currency', val)}>
                                    <SelectTrigger>
                                        <SelectValue />
                                    </SelectTrigger>
                                    <SelectContent>
                                        {currencies.map((c) => (
                                            <SelectItem key={c} value={c}>{c}</SelectItem>
                                        ))}
                                    </SelectContent>
                                </Select>
                            </div>
                        </div>

                        <div className="space-y-1.5">
                            <label className="text-xs font-semibold text-muted-foreground">Description</label>
                            <Textarea
                                placeholder="Commercial description, deliverables..."
                                rows={3}
                                value={createForm.data.description}
                                onChange={(e) => createForm.setData('description', e.target.value)}
                            />
                        </div>

                        <div className="flex items-center justify-between rounded-lg border border-border p-3">
                            <div>
                                <p className="text-xs font-semibold">Active in Catalog</p>
                                <p className="text-[11px] text-muted-foreground">Available for opportunity line items and quotes</p>
                            </div>
                            <Switch
                                checked={createForm.data.is_active}
                                onCheckedChange={(val) => createForm.setData('is_active', val)}
                            />
                        </div>

                        <DialogFooter className="pt-2">
                            <Button type="button" variant="outline" onClick={() => setCreateOpen(false)}>
                                Cancel
                            </Button>
                            <Button type="submit" disabled={createForm.processing}>
                                Create product
                            </Button>
                        </DialogFooter>
                    </form>
                </DialogContent>
            </Dialog>

            {/* Edit Modal */}
            <Dialog open={editingProduct !== null} onOpenChange={(open) => !open && setEditingProduct(null)}>
                <DialogContent className="max-w-md">
                    <DialogHeader>
                        <DialogTitle>Edit Product / Service</DialogTitle>
                        <DialogDescription>Update catalog specifications and pricing.</DialogDescription>
                    </DialogHeader>
                    <form onSubmit={submitEdit} className="space-y-4 pt-2">
                        <div className="space-y-1.5">
                            <label className="text-xs font-semibold text-muted-foreground">Product Name *</label>
                            <Input
                                value={editForm.data.name}
                                onChange={(e) => editForm.setData('name', e.target.value)}
                                autoFocus
                            />
                            {editForm.errors.name && <p className="text-xs text-destructive">{editForm.errors.name}</p>}
                        </div>

                        <div className="grid grid-cols-2 gap-3">
                            <div className="space-y-1.5">
                                <label className="text-xs font-semibold text-muted-foreground">SKU / Code</label>
                                <Input
                                    value={editForm.data.sku}
                                    onChange={(e) => editForm.setData('sku', e.target.value)}
                                />
                                {editForm.errors.sku && <p className="text-xs text-destructive">{editForm.errors.sku}</p>}
                            </div>

                            <div className="space-y-1.5">
                                <label className="text-xs font-semibold text-muted-foreground">Type</label>
                                <Select value={editForm.data.type} onValueChange={(val) => editForm.setData('type', val)}>
                                    <SelectTrigger>
                                        <SelectValue />
                                    </SelectTrigger>
                                    <SelectContent>
                                        <SelectItem value="service">Service</SelectItem>
                                        <SelectItem value="product">Physical Product</SelectItem>
                                        <SelectItem value="subscription">Subscription</SelectItem>
                                        <SelectItem value="training">Training</SelectItem>
                                        <SelectItem value="license">License</SelectItem>
                                    </SelectContent>
                                </Select>
                            </div>
                        </div>

                        <div className="grid grid-cols-2 gap-3">
                            <div className="space-y-1.5">
                                <label className="text-xs font-semibold text-muted-foreground">Unit Price</label>
                                <Input
                                    type="number"
                                    step="0.01"
                                    value={editForm.data.unit_price}
                                    onChange={(e) => editForm.setData('unit_price', e.target.value)}
                                />
                                {editForm.errors.unit_price && <p className="text-xs text-destructive">{editForm.errors.unit_price}</p>}
                            </div>

                            <div className="space-y-1.5">
                                <label className="text-xs font-semibold text-muted-foreground">Currency</label>
                                <Select value={editForm.data.currency} onValueChange={(val) => editForm.setData('currency', val)}>
                                    <SelectTrigger>
                                        <SelectValue />
                                    </SelectTrigger>
                                    <SelectContent>
                                        {currencies.map((c) => (
                                            <SelectItem key={c} value={c}>{c}</SelectItem>
                                        ))}
                                    </SelectContent>
                                </Select>
                            </div>
                        </div>

                        <div className="space-y-1.5">
                            <label className="text-xs font-semibold text-muted-foreground">Description</label>
                            <Textarea
                                rows={3}
                                value={editForm.data.description}
                                onChange={(e) => editForm.setData('description', e.target.value)}
                            />
                        </div>

                        <div className="flex items-center justify-between rounded-lg border border-border p-3">
                            <div>
                                <p className="text-xs font-semibold">Active in Catalog</p>
                                <p className="text-[11px] text-muted-foreground">Available for opportunity line items and quotes</p>
                            </div>
                            <Switch
                                checked={editForm.data.is_active}
                                onCheckedChange={(val) => editForm.setData('is_active', val)}
                            />
                        </div>

                        <DialogFooter className="pt-2">
                            <Button type="button" variant="outline" onClick={() => setEditingProduct(null)}>
                                Cancel
                            </Button>
                            <Button type="submit" disabled={editForm.processing}>
                                Save changes
                            </Button>
                        </DialogFooter>
                    </form>
                </DialogContent>
            </Dialog>

            {/* Delete Alert */}
            <AlertDialog open={deleteTarget !== null} onOpenChange={(open) => !open && setDeleteTarget(null)}>
                <AlertDialogContent>
                    <AlertDialogHeader>
                        <AlertDialogTitle>Delete {deleteTarget?.name}?</AlertDialogTitle>
                        <AlertDialogDescription>
                            Are you sure you want to permanently delete this product? If it is referenced by existing opportunity line items or contracted services, deletion will be blocked and you can deactivate it instead.
                        </AlertDialogDescription>
                    </AlertDialogHeader>
                    <AlertDialogFooter>
                        <AlertDialogCancel>Cancel</AlertDialogCancel>
                        <AlertDialogAction
                            onClick={handleDelete}
                            className="bg-destructive text-destructive-foreground hover:bg-destructive/90"
                        >
                            Delete product
                        </AlertDialogAction>
                    </AlertDialogFooter>
                </AlertDialogContent>
            </AlertDialog>
        </div>
    );
}

ProductsIndex.layout = (page: React.ReactNode) => <AppLayout>{page}</AppLayout>;
