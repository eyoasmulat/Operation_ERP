import { FormEvent, useCallback, useState } from 'react';
import { Head, router, useForm } from '@inertiajs/react';
import { ChevronDown, Download, Plus, X } from 'lucide-react';
import PageHeader from '../../../components/common/page-header';
import ModuleSubnav from '../../../components/common/module-subnav';
import { FilterSelect } from '../../../components/common/filter-select';
import YajraTable, { type YajraColumn } from '../../../components/common/yajra-table';
import { AlertDialog, AlertDialogAction, AlertDialogCancel, AlertDialogContent, AlertDialogDescription, AlertDialogFooter, AlertDialogHeader, AlertDialogTitle } from '../../../components/shadcn/alert-dialog';
import { Button } from '../../../components/shadcn/button';
import { Dialog, DialogContent, DialogDescription, DialogFooter, DialogHeader, DialogTitle } from '../../../components/shadcn/dialog';
import {
    DropdownMenu,
    DropdownMenuContent,
    DropdownMenuItem,
    DropdownMenuTrigger,
} from '../../../components/shadcn/dropdown-menu';
import FormField from '../../../components/ui/form-field';
import { Input } from '../../../components/shadcn/input';
import { Select, SelectContent, SelectItem, SelectTrigger, SelectValue } from '../../../components/shadcn/select';
import { Switch } from '../../../components/shadcn/switch';
import { Textarea } from '../../../components/shadcn/textarea';
import AppLayout from '../../../layouts/app-layout';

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
    filters: { search: string; status: string | null };
    currencies: string[];
    defaultCurrency?: string;
    can: { manage: boolean };
};

const columns: YajraColumn[] = [
    { data: 'name', title: 'Product / SKU', orderable: true },
    { data: 'type', title: 'Type', orderable: true },
    { data: 'price', title: 'Unit Price', orderable: true },
    { data: 'status', title: 'Status', orderable: true },
    { data: 'actions', title: 'Actions', searchable: false, orderable: false, className: 'text-right' },
];

export default function ProductsIndex({ filters, currencies = ['ETB'], defaultCurrency, can }: Props) {
    const [statusFilter, setStatusFilter] = useState<string>(filters.status || '');
    const [createOpen, setCreateOpen] = useState(false);
    const [editingProduct, setEditingProduct] = useState<Product | null>(null);
    const [deleteTarget, setDeleteTarget] = useState<Product | null>(null);
    const [reloadKey, setReloadKey] = useState(0);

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
        currency: 'ETB',
        is_active: true,
    });

    const params: Record<string, string> = {};
    if (statusFilter && statusFilter !== 'all') params.status = statusFilter;

    const hasActiveFilters = Boolean(statusFilter && statusFilter !== 'all');

    function clearFilters() {
        setStatusFilter('');
    }

    function handleExport(format: 'csv' | 'xlsx') {
        const searchInput = document.querySelector<HTMLInputElement>('.dataTables_filter input, input[type="search"]');
        const currentSearch = searchInput?.value || '';

        const exportParams = new URLSearchParams({
            format,
            ...(statusFilter && statusFilter !== 'all' ? { status: statusFilter } : {}),
            ...(currentSearch ? { search: currentSearch } : {}),
        });

        window.location.href = `/crm/products/export?${exportParams.toString()}`;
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
            currency: product.currency || defaultCurrency || 'ETB',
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
                setReloadKey((k) => k + 1);
            },
        });
    }

    function submitEdit(e: FormEvent) {
        e.preventDefault();
        if (!editingProduct) return;

        editForm.put(`/crm/products/${editingProduct.id}`, {
            preserveScroll: true,
            onSuccess: () => {
                setEditingProduct(null);
                setReloadKey((k) => k + 1);
            },
        });
    }

    const onAction = useCallback((action: string, data: DOMStringMap) => {
        if (action === 'edit') {
            openEdit({
                id: Number(data.id),
                name: data.name || '',
                sku: data.sku || null,
                description: data.description || null,
                type: data.type || 'service',
                unit_price: data.unitPrice || null,
                currency: data.currency || 'ETB',
                is_active: data.isActive === '1',
            });
        } else if (action === 'toggle') {
            router.patch(`/crm/products/${data.id}/toggle`, {}, {
                preserveScroll: true,
                onSuccess: () => setReloadKey((k) => k + 1),
            });
        } else if (action === 'delete') {
            setDeleteTarget({
                id: Number(data.id),
                name: data.name || '',
                sku: null,
                description: null,
                type: null,
                unit_price: null,
                currency: 'ETB',
                is_active: false,
            });
        }
    }, []);

    function handleDelete() {
        if (!deleteTarget) return;

        router.delete(`/crm/products/${deleteTarget.id}`, {
            preserveScroll: true,
            onSuccess: () => {
                setDeleteTarget(null);
                setReloadKey((k) => k + 1);
            },
        });
    }

    const productToolbar = (
        <div className="flex flex-wrap items-center gap-2">
            <FilterSelect
                label="Status"
                value={statusFilter}
                onChange={setStatusFilter}
                options={[
                    { value: 'active', label: 'Active' },
                    { value: 'inactive', label: 'Inactive' },
                ]}
            />

            {hasActiveFilters && (
                <Button variant="ghost" size="sm" onClick={clearFilters} className="h-9 rounded-lg text-xs text-muted-foreground hover:text-foreground">
                    <X className="mr-1 size-3.5" /> Clear
                </Button>
            )}

            <DropdownMenu>
                <DropdownMenuTrigger asChild>
                    <Button variant="outline" size="sm" className="h-9 rounded-lg text-xs font-semibold">
                        <Download className="mr-1 size-3.5" />
                        Export
                        <ChevronDown className="ml-1 size-3 opacity-60" />
                    </Button>
                </DropdownMenuTrigger>
                <DropdownMenuContent align="end" className="w-48">
                    <DropdownMenuItem onClick={() => handleExport('csv')}>
                        Export CSV
                    </DropdownMenuItem>
                    <DropdownMenuItem onClick={() => handleExport('xlsx')}>
                        Export Excel
                    </DropdownMenuItem>
                </DropdownMenuContent>
            </DropdownMenu>
        </div>
    );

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

            <ModuleSubnav module="opportunities" />

            <YajraTable
                ajaxUrl="/crm/products/data"
                columns={columns}
                order={[0, 'asc']}
                params={params}
                reloadKey={reloadKey}
                toolbar={productToolbar}
                variant="table"
                itemsLabel="products"
                searchPlaceholder="Search products by name, SKU, description..."
                emptyMessage="No products or services found."
                onAction={onAction}
            />

            {/* Create Modal */}
            <Dialog open={createOpen} onOpenChange={setCreateOpen}>
                <DialogContent className="max-w-md">
                    <DialogHeader>
                        <DialogTitle>New Product / Service</DialogTitle>
                        <DialogDescription>Add a new item to your commercial catalog.</DialogDescription>
                    </DialogHeader>
                    <form onSubmit={submitCreate} className="space-y-4 pt-2">
                        <FormField label="Name" htmlFor="name" error={createForm.errors.name} required>
                            <Input
                                value={createForm.data.name}
                                onChange={(e) => createForm.setData('name', e.target.value)}
                                placeholder="e.g. Enterprise CRM License"
                                className="mt-1"
                                autoFocus
                            />
                            {createForm.errors.name && <p className="mt-1 text-xs text-destructive">{createForm.errors.name}</p>}
                        </FormField>

                        <div className="grid grid-cols-2 gap-3">
                            <div>
                                <label className="text-xs font-semibold text-foreground">SKU / Code</label>
                                <Input
                                    value={createForm.data.sku}
                                    onChange={(e) => createForm.setData('sku', e.target.value)}
                                    placeholder="PROD-001"
                                    className="mt-1 font-mono uppercase"
                                />
                                {createForm.errors.sku && <p className="mt-1 text-xs text-destructive">{createForm.errors.sku}</p>}
                            </div>

                            <FormField label="Type" htmlFor="type" error={createForm.errors.type} required>
                                <Select value={createForm.data.type} onValueChange={(val) => createForm.setData('type', val)}>
                                    <SelectTrigger className="mt-1">
                                        <SelectValue placeholder="Select type" />
                                    </SelectTrigger>
                                    <SelectContent>
                                        <SelectItem value="service">Service</SelectItem>
                                        <SelectItem value="subscription">Subscription</SelectItem>
                                        <SelectItem value="physical">Physical Product</SelectItem>
                                        <SelectItem value="license">License</SelectItem>
                                    </SelectContent>
                                </Select>
                            </FormField>
                        </div>

                        <div className="grid grid-cols-3 gap-3">
                            <div className="col-span-2">
                                <label className="text-xs font-semibold text-foreground">Unit Price</label>
                                <Input
                                    type="number"
                                    step="0.01"
                                    min="0"
                                    value={createForm.data.unit_price}
                                    onChange={(e) => createForm.setData('unit_price', e.target.value)}
                                    placeholder="0.00"
                                    className="mt-1"
                                />
                                {createForm.errors.unit_price && <p className="mt-1 text-xs text-destructive">{createForm.errors.unit_price}</p>}
                            </div>

                            <div>
                                <label className="text-xs font-semibold text-foreground">Currency</label>
                                <Select value={createForm.data.currency} onValueChange={(val) => createForm.setData('currency', val)}>
                                    <SelectTrigger className="mt-1">
                                        <SelectValue />
                                    </SelectTrigger>
                                    <SelectContent>
                                        {currencies.map((curr) => (
                                            <SelectItem key={curr} value={curr}>
                                                {curr}
                                            </SelectItem>
                                        ))}
                                    </SelectContent>
                                </Select>
                            </div>
                        </div>

                        <div>
                            <label className="text-xs font-semibold text-foreground">Description</label>
                            <Textarea
                                value={createForm.data.description}
                                onChange={(e) => createForm.setData('description', e.target.value)}
                                placeholder="Commercial details, inclusions, rate card notes..."
                                rows={2}
                                className="mt-1"
                            />
                        </div>

                        <div className="flex items-center justify-between rounded-lg border border-border p-3">
                            <div>
                                <span className="text-xs font-semibold text-foreground">Available for quotes</span>
                                <p className="text-[11px] text-muted-foreground">Inactive products cannot be selected on new opportunity line items.</p>
                            </div>
                            <Switch checked={createForm.data.is_active} onCheckedChange={(val) => createForm.setData('is_active', val)} />
                        </div>

                        <DialogFooter className="pt-2">
                            <Button type="button" variant="outline" onClick={() => setCreateOpen(false)}>
                                Cancel
                            </Button>
                            <Button type="submit" disabled={createForm.processing}>
                                {createForm.processing ? 'Creating...' : 'Create Product'}
                            </Button>
                        </DialogFooter>
                    </form>
                </DialogContent>
            </Dialog>

            {/* Edit Modal */}
            <Dialog open={!!editingProduct} onOpenChange={(open) => !open && setEditingProduct(null)}>
                <DialogContent className="max-w-md">
                    <DialogHeader>
                        <DialogTitle>Edit Product</DialogTitle>
                        <DialogDescription>Update commercial catalog item details.</DialogDescription>
                    </DialogHeader>
                    {editingProduct && (
                        <form onSubmit={submitEdit} className="space-y-4 pt-2">
                            <div>
                                <label className="text-xs font-semibold text-foreground">Name *</label>
                                <Input
                                    value={editForm.data.name}
                                    onChange={(e) => editForm.setData('name', e.target.value)}
                                    className="mt-1"
                                    autoFocus
                                />
                                {editForm.errors.name && <p className="mt-1 text-xs text-destructive">{editForm.errors.name}</p>}
                            </div>

                            <div className="grid grid-cols-2 gap-3">
                                <div>
                                    <label className="text-xs font-semibold text-foreground">SKU / Code</label>
                                    <Input
                                        value={editForm.data.sku}
                                        onChange={(e) => editForm.setData('sku', e.target.value)}
                                        className="mt-1 font-mono uppercase"
                                    />
                                    {editForm.errors.sku && <p className="mt-1 text-xs text-destructive">{editForm.errors.sku}</p>}
                                </div>

                                <div>
                                    <label className="text-xs font-semibold text-foreground">Type</label>
                                    <Select value={editForm.data.type} onValueChange={(val) => editForm.setData('type', val)}>
                                        <SelectTrigger className="mt-1">
                                            <SelectValue />
                                        </SelectTrigger>
                                        <SelectContent>
                                            <SelectItem value="service">Service</SelectItem>
                                            <SelectItem value="subscription">Subscription</SelectItem>
                                            <SelectItem value="physical">Physical Product</SelectItem>
                                            <SelectItem value="license">License</SelectItem>
                                        </SelectContent>
                                    </Select>
                                </div>
                            </div>

                            <div className="grid grid-cols-3 gap-3">
                                <div className="col-span-2">
                                    <label className="text-xs font-semibold text-foreground">Unit Price</label>
                                    <Input
                                        type="number"
                                        step="0.01"
                                        min="0"
                                        value={editForm.data.unit_price}
                                        onChange={(e) => editForm.setData('unit_price', e.target.value)}
                                        className="mt-1"
                                    />
                                    {editForm.errors.unit_price && <p className="mt-1 text-xs text-destructive">{editForm.errors.unit_price}</p>}
                                </div>

                                <div>
                                    <label className="text-xs font-semibold text-foreground">Currency</label>
                                    <Select value={editForm.data.currency} onValueChange={(val) => editForm.setData('currency', val)}>
                                        <SelectTrigger className="mt-1">
                                            <SelectValue />
                                        </SelectTrigger>
                                        <SelectContent>
                                            {currencies.map((curr) => (
                                                <SelectItem key={curr} value={curr}>
                                                    {curr}
                                                </SelectItem>
                                            ))}
                                        </SelectContent>
                                    </Select>
                                </div>
                            </div>

                            <div>
                                <label className="text-xs font-semibold text-foreground">Description</label>
                                <Textarea
                                    value={editForm.data.description}
                                    onChange={(e) => editForm.setData('description', e.target.value)}
                                    rows={2}
                                    className="mt-1"
                                />
                            </div>

                            <div className="flex items-center justify-between rounded-lg border border-border p-3">
                                <div>
                                    <span className="text-xs font-semibold text-foreground">Available for quotes</span>
                                    <p className="text-[11px] text-muted-foreground">Inactive products cannot be selected on new opportunity line items.</p>
                                </div>
                                <Switch checked={editForm.data.is_active} onCheckedChange={(val) => editForm.setData('is_active', val)} />
                            </div>

                            <DialogFooter className="pt-2">
                                <Button type="button" variant="outline" onClick={() => setEditingProduct(null)}>
                                    Cancel
                                </Button>
                                <Button type="submit" disabled={editForm.processing}>
                                    {editForm.processing ? 'Saving...' : 'Save Changes'}
                                </Button>
                            </DialogFooter>
                        </form>
                    )}
                </DialogContent>
            </Dialog>

            {/* Delete Confirmation Alert */}
            <AlertDialog open={!!deleteTarget} onOpenChange={(open) => !open && setDeleteTarget(null)}>
                <AlertDialogContent>
                    <AlertDialogHeader>
                        <AlertDialogTitle>Delete product?</AlertDialogTitle>
                        <AlertDialogDescription>
                            Are you sure you want to delete <span className="font-semibold text-foreground">{deleteTarget?.name}</span>?
                            This will fail if this product is actively referenced on contracted services or opportunity line items.
                        </AlertDialogDescription>
                    </AlertDialogHeader>
                    <AlertDialogFooter>
                        <AlertDialogCancel>Cancel</AlertDialogCancel>
                        <AlertDialogAction onClick={handleDelete} className="bg-destructive text-destructive-foreground hover:bg-destructive/90">
                            Delete
                        </AlertDialogAction>
                    </AlertDialogFooter>
                </AlertDialogContent>
            </AlertDialog>
        </div>
    );
}

ProductsIndex.layout = (page: React.ReactNode) => <AppLayout>{page}</AppLayout>;
