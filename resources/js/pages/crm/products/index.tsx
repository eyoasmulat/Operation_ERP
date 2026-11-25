import { FormEvent, useCallback, useState } from 'react';
import { Head, Link, router, useForm } from '@inertiajs/react';
import { ChevronDown, Download, Pencil, Plus, Trash2, X } from 'lucide-react';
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

type ProductPlanItem = {
    id: number;
    name: string;
    code: string | null;
    billing_cycle: string;
    unit_price: number;
    currency: string;
    description: string | null;
    is_active: boolean;
    sort_order: number;
};

type PlanProductTarget = {
    id: number;
    name: string;
    currency: string;
};

type DraftPlanRow = {
    name: string;
    billing_cycle: string;
    unit_price: string;
    currency: string;
};

type Props = {
    filters: { search: string; status: string | null };
    currencies: string[];
    defaultCurrency?: string;
    can: { manage: boolean };
    types?: { value: string; label: string }[];
    tiers?: { value: string; label: string }[];
};

const columns: YajraColumn[] = [
    { data: 'name', title: 'Product / SKU', orderable: true },
    { data: 'type', title: 'Type', orderable: true },
    { data: 'price', title: 'Unit Price', orderable: true },
    { data: 'status', title: 'Status', orderable: true },
    { data: 'actions', title: 'Actions', searchable: false, orderable: false, className: 'text-right' },
];

export default function ProductsIndex({ filters, currencies = ['ETB'], defaultCurrency, can, types = [], tiers = [] }: Props) {
    const [statusFilter, setStatusFilter] = useState<string>(filters.status || '');
    const [createOpen, setCreateOpen] = useState(false);
    const [editingProduct, setEditingProduct] = useState<Product | null>(null);
    const [deleteTarget, setDeleteTarget] = useState<Product | null>(null);
    const [reloadKey, setReloadKey] = useState(0);

    const [plansTarget, setPlansTarget] = useState<PlanProductTarget | null>(null);
    const [plansList, setPlansList] = useState<ProductPlanItem[]>([]);
    const [loadingPlans, setLoadingPlans] = useState(false);
    const [editingPlanId, setEditingPlanId] = useState<number | null>(null);

    const planForm = useForm({
        name: '',
        code: '',
        billing_cycle: 'monthly',
        unit_price: '',
        currency: defaultCurrency || currencies[0] || 'ETB',
        description: '',
        is_active: true,
        sort_order: '0',
    });

    async function loadProductPlans(productId: number) {
        setLoadingPlans(true);
        try {
            const response = await fetch(`/crm/products/${productId}/plans`, {
                headers: { Accept: 'application/json' },
            });
            if (response.ok) {
                const payload = await response.json();
                setPlansList(payload.plans ?? []);
            }
        } finally {
            setLoadingPlans(false);
        }
    }

    function openPlansModal(target: PlanProductTarget) {
        setPlansTarget(target);
        setPlansList([]);
        setEditingPlanId(null);
        planForm.clearErrors();
        planForm.setData({
            name: '',
            code: '',
            billing_cycle: 'monthly',
            unit_price: '',
            currency: target.currency || defaultCurrency || 'ETB',
            description: '',
            is_active: true,
            sort_order: '0',
        });
        void loadProductPlans(target.id);
    }

    function startEditPlan(plan: ProductPlanItem) {
        setEditingPlanId(plan.id);
        planForm.clearErrors();
        planForm.setData({
            name: plan.name,
            code: plan.code ?? '',
            billing_cycle: plan.billing_cycle,
            unit_price: String(plan.unit_price),
            currency: plan.currency || plansTarget?.currency || 'ETB',
            description: plan.description ?? '',
            is_active: plan.is_active,
            sort_order: String(plan.sort_order ?? 0),
        });
    }

    function resetPlanForm() {
        setEditingPlanId(null);
        planForm.clearErrors();
        planForm.setData({
            name: '',
            code: '',
            billing_cycle: 'monthly',
            unit_price: '',
            currency: plansTarget?.currency || defaultCurrency || 'ETB',
            description: '',
            is_active: true,
            sort_order: String(plansList.length),
        });
    }

    function submitPlan(e: FormEvent) {
        e.preventDefault();
        if (!plansTarget) return;

        const options = {
            preserveScroll: true,
            onSuccess: () => {
                resetPlanForm();
                setReloadKey((k) => k + 1);
                void loadProductPlans(plansTarget.id);
            },
        };

        if (editingPlanId !== null) {
            planForm.put(`/crm/products/${plansTarget.id}/plans/${editingPlanId}`, options);
        } else {
            planForm.post(`/crm/products/${plansTarget.id}/plans`, options);
        }
    }

    function deletePlan(planId: number) {
        if (!plansTarget) return;
        router.delete(`/crm/products/${plansTarget.id}/plans/${planId}`, {
            preserveScroll: true,
            onSuccess: () => {
                if (editingPlanId === planId) {
                    resetPlanForm();
                }
                setReloadKey((k) => k + 1);
                void loadProductPlans(plansTarget.id);
            },
        });
    }

    const defaultType = types[0]?.value || '';

    const createForm = useForm<{
        name: string;
        sku: string;
        description: string;
        type: string;
        unit_price: string;
        currency: string;
        is_active: boolean;
        plans: DraftPlanRow[];
    }>({
        name: '',
        sku: '',
        description: '',
        type: defaultType,
        unit_price: '',
        currency: defaultCurrency || currencies[0] || 'ETB',
        is_active: true,
        plans: [],
    });

    function addCreatePlanRow() {
        const used = new Set(createForm.data.plans.map((p) => p.name));
        const nextTier = tiers.find((t) => !used.has(t.label));
        createForm.setData('plans', [
            ...createForm.data.plans,
            {
                name: nextTier?.label ?? '',
                billing_cycle: 'monthly',
                unit_price: createForm.data.unit_price || '',
                currency: createForm.data.currency || defaultCurrency || 'ETB',
            },
        ]);
    }

    function updateCreatePlanRow(index: number, patch: Partial<DraftPlanRow>) {
        createForm.setData(
            'plans',
            createForm.data.plans.map((row, idx) => (idx === index ? { ...row, ...patch } : row)),
        );
    }

    function removeCreatePlanRow(index: number) {
        createForm.setData(
            'plans',
            createForm.data.plans.filter((_, idx) => idx !== index),
        );
    }

    const editForm = useForm({
        name: '',
        sku: '',
        description: '',
        type: defaultType,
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
        if (action === 'plans') {
            openPlansModal({
                id: Number(data.id),
                name: data.name || '',
                currency: data.currency || defaultCurrency || 'ETB',
            });
            return;
        }
        if (action === 'edit') {
            openEdit({
                id: Number(data.id),
                name: data.name || '',
                sku: data.sku || null,
                description: data.description || null,
                type: data.type || defaultType,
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
                <DialogContent className="max-h-[90vh] max-w-xl overflow-y-auto">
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
                                        {types.map((t) => (
                                            <SelectItem key={t.value} value={t.value}>
                                                {t.label}
                                            </SelectItem>
                                        ))}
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

                        <div className="space-y-2.5 rounded-xl border border-border bg-muted/20 p-3">
                            <div className="flex items-center justify-between gap-2">
                                <div>
                                    <span className="text-xs font-semibold text-foreground">Product Tiers &amp; Pricing (Optional)</span>
                                    <p className="text-[11px] text-muted-foreground">
                                        Assign dynamic tiers from{' '}
                                        <Link href="/crm/products/tiers" className="font-semibold text-primary hover:underline">
                                            Product Tiers
                                        </Link>{' '}
                                        with pricing for this product.
                                    </p>
                                </div>
                                <Button type="button" size="sm" variant="outline" onClick={addCreatePlanRow} className="h-7 gap-1 px-2 text-[11px]">
                                    <Plus className="size-3" /> Add Tier
                                </Button>
                            </div>

                            {createForm.data.plans.length > 0 && (
                                <div className="space-y-2">
                                    {createForm.data.plans.map((row, idx) => (
                                        <div key={idx} className="grid grid-cols-12 items-center gap-2">
                                            <div className="col-span-5">
                                                {tiers.length > 0 ? (
                                                    <Select
                                                        value={row.name}
                                                        onValueChange={(val) => updateCreatePlanRow(idx, { name: val })}
                                                    >
                                                        <SelectTrigger className="h-8 text-xs">
                                                            <SelectValue placeholder="Choose tier" />
                                                        </SelectTrigger>
                                                        <SelectContent>
                                                            {tiers.map((t) => (
                                                                <SelectItem key={t.value} value={t.label}>
                                                                    {t.label}
                                                                </SelectItem>
                                                            ))}
                                                        </SelectContent>
                                                    </Select>
                                                ) : (
                                                    <Input
                                                        className="h-8 text-xs"
                                                        value={row.name}
                                                        onChange={(e) => updateCreatePlanRow(idx, { name: e.target.value })}
                                                        placeholder="Tier name"
                                                    />
                                                )}
                                            </div>
                                            <div className="col-span-3">
                                                <Select
                                                    value={row.billing_cycle}
                                                    onValueChange={(val) => updateCreatePlanRow(idx, { billing_cycle: val })}
                                                >
                                                    <SelectTrigger className="h-8 text-xs">
                                                        <SelectValue />
                                                    </SelectTrigger>
                                                    <SelectContent>
                                                        <SelectItem value="monthly">Monthly</SelectItem>
                                                        <SelectItem value="quarterly">Quarterly</SelectItem>
                                                        <SelectItem value="yearly">Yearly</SelectItem>
                                                        <SelectItem value="one_time">One-time</SelectItem>
                                                    </SelectContent>
                                                </Select>
                                            </div>
                                            <div className="col-span-3">
                                                <Input
                                                    type="number"
                                                    step="0.01"
                                                    min="0"
                                                    className="h-8 text-right font-mono text-xs"
                                                    value={row.unit_price}
                                                    onChange={(e) => updateCreatePlanRow(idx, { unit_price: e.target.value })}
                                                    placeholder="Price"
                                                />
                                            </div>
                                            <div className="col-span-1 text-right">
                                                <button
                                                    type="button"
                                                    onClick={() => removeCreatePlanRow(idx)}
                                                    aria-label="Remove tier"
                                                    className="rounded p-1 text-muted-foreground hover:bg-rose-50 hover:text-destructive"
                                                >
                                                    <Trash2 className="size-3.5" />
                                                </button>
                                            </div>
                                        </div>
                                    ))}
                                </div>
                            )}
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
                                            {types.map((t) => (
                                                <SelectItem key={t.value} value={t.value}>
                                                    {t.label}
                                                </SelectItem>
                                            ))}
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

            {/* Dynamic Tiers & Pricing Modal */}
            <Dialog open={plansTarget !== null} onOpenChange={(open) => !open && setPlansTarget(null)}>
                <DialogContent className="sm:max-w-2xl">
                    <DialogHeader>
                        <DialogTitle>Tiers &amp; Pricing — {plansTarget?.name}</DialogTitle>
                        <DialogDescription>
                            Define dynamic versions or tiers (e.g. Normal, Pro, Premium, Enterprise, or custom packages) and their pricing.
                        </DialogDescription>
                    </DialogHeader>

                    <div className="space-y-4">
                        {loadingPlans ? (
                            <p className="py-6 text-center text-xs text-muted-foreground">Loading tiers…</p>
                        ) : plansList.length === 0 ? (
                            <div className="rounded-xl border border-dashed border-border bg-muted/20 px-4 py-5 text-center text-xs text-muted-foreground">
                                No tiers configured yet. Add your first dynamic tier below.
                            </div>
                        ) : (
                            <div className="max-h-56 overflow-y-auto rounded-xl border border-border">
                                <table className="w-full text-left text-xs">
                                    <thead className="sticky top-0 border-b border-border bg-muted/50 text-[10px] font-bold tracking-wider text-muted-foreground uppercase">
                                        <tr>
                                            <th className="px-3 py-2">Tier / Version</th>
                                            <th className="px-3 py-2">Billing</th>
                                            <th className="px-3 py-2 text-right">Price</th>
                                            <th className="px-3 py-2">Status</th>
                                            <th className="px-3 py-2 text-right">Actions</th>
                                        </tr>
                                    </thead>
                                    <tbody className="divide-y divide-border bg-card">
                                        {plansList.map((plan) => (
                                            <tr key={plan.id} className="hover:bg-muted/20">
                                                <td className="px-3 py-2">
                                                    <div className="font-semibold text-foreground">
                                                        {plan.name}
                                                        {plan.code && (
                                                            <span className="ml-1.5 font-mono text-[10px] text-muted-foreground">
                                                                ({plan.code})
                                                            </span>
                                                        )}
                                                    </div>
                                                    {plan.description && (
                                                        <div className="line-clamp-1 text-[11px] text-muted-foreground">{plan.description}</div>
                                                    )}
                                                </td>
                                                <td className="px-3 py-2 capitalize text-muted-foreground">
                                                    {plan.billing_cycle.replace('_', ' ')}
                                                </td>
                                                <td className="px-3 py-2 text-right font-mono font-semibold text-foreground">
                                                    {plan.currency} {plan.unit_price.toLocaleString(undefined, { minimumFractionDigits: 2 })}
                                                </td>
                                                <td className="px-3 py-2">
                                                    <span
                                                        className={`inline-flex rounded-full px-2 py-0.5 text-[10px] font-semibold ${
                                                            plan.is_active
                                                                ? 'bg-emerald-50 text-emerald-700'
                                                                : 'bg-muted text-muted-foreground'
                                                        }`}
                                                    >
                                                        {plan.is_active ? 'Active' : 'Inactive'}
                                                    </span>
                                                </td>
                                                <td className="px-3 py-2 text-right">
                                                    <div className="inline-flex items-center justify-end gap-1">
                                                        <button
                                                            type="button"
                                                            title="Edit tier"
                                                            onClick={() => startEditPlan(plan)}
                                                            className="rounded p-1 text-muted-foreground hover:bg-secondary hover:text-foreground"
                                                        >
                                                            <Pencil className="size-3.5" />
                                                        </button>
                                                        <button
                                                            type="button"
                                                            title="Delete tier"
                                                            onClick={() => deletePlan(plan.id)}
                                                            className="rounded p-1 text-muted-foreground hover:bg-rose-50 hover:text-destructive"
                                                        >
                                                            <Trash2 className="size-3.5" />
                                                        </button>
                                                    </div>
                                                </td>
                                            </tr>
                                        ))}
                                    </tbody>
                                </table>
                            </div>
                        )}

                        <form onSubmit={submitPlan} className="space-y-3 rounded-xl border border-border bg-muted/20 p-3.5">
                            <div className="flex items-center justify-between">
                                <p className="text-xs font-bold text-foreground">
                                    {editingPlanId !== null ? 'Edit Tier' : 'Add Tier / Version'}
                                </p>
                                {editingPlanId !== null && (
                                    <button
                                        type="button"
                                        onClick={resetPlanForm}
                                        className="text-[11px] font-semibold text-primary hover:underline"
                                    >
                                        Cancel edit
                                    </button>
                                )}
                            </div>

                            <div className="grid grid-cols-1 gap-3 sm:grid-cols-3">
                                <FormField label="Tier" htmlFor="plan_name" required error={planForm.errors.name}>
                                    {tiers.length > 0 ? (
                                        <Select
                                            value={planForm.data.name}
                                            onValueChange={(val) => planForm.setData('name', val)}
                                        >
                                            <SelectTrigger id="plan_name">
                                                <SelectValue placeholder="Choose product tier" />
                                            </SelectTrigger>
                                            <SelectContent>
                                                {tiers.map((t) => (
                                                    <SelectItem key={t.value} value={t.label}>
                                                        {t.label}
                                                    </SelectItem>
                                                ))}
                                                {planForm.data.name && !tiers.some((t) => t.label === planForm.data.name) && (
                                                    <SelectItem value={planForm.data.name}>{planForm.data.name}</SelectItem>
                                                )}
                                            </SelectContent>
                                        </Select>
                                    ) : (
                                        <Input
                                            id="plan_name"
                                            value={planForm.data.name}
                                            onChange={(e) => planForm.setData('name', e.target.value)}
                                            placeholder="Create tiers in Product Tiers"
                                        />
                                    )}
                                </FormField>
                                <FormField label="Billing Cycle" htmlFor="plan_cycle" required error={planForm.errors.billing_cycle}>
                                    <Select
                                        value={planForm.data.billing_cycle}
                                        onValueChange={(val) => planForm.setData('billing_cycle', val)}
                                    >
                                        <SelectTrigger id="plan_cycle">
                                            <SelectValue />
                                        </SelectTrigger>
                                        <SelectContent>
                                            <SelectItem value="monthly">Monthly</SelectItem>
                                            <SelectItem value="quarterly">Quarterly</SelectItem>
                                            <SelectItem value="yearly">Yearly</SelectItem>
                                            <SelectItem value="one_time">One-time</SelectItem>
                                        </SelectContent>
                                    </Select>
                                </FormField>
                                <FormField label="Price" htmlFor="plan_price" required error={planForm.errors.unit_price}>
                                    <Input
                                        id="plan_price"
                                        type="number"
                                        step="0.01"
                                        min="0"
                                        value={planForm.data.unit_price}
                                        onChange={(e) => planForm.setData('unit_price', e.target.value)}
                                        placeholder="0.00"
                                    />
                                </FormField>
                            </div>

                            <div className="grid grid-cols-1 gap-3 sm:grid-cols-3">
                                <FormField label="Currency" htmlFor="plan_currency" error={planForm.errors.currency}>
                                    <Select value={planForm.data.currency} onValueChange={(val) => planForm.setData('currency', val)}>
                                        <SelectTrigger id="plan_currency">
                                            <SelectValue />
                                        </SelectTrigger>
                                        <SelectContent>
                                            {currencies.map((c) => (
                                                <SelectItem key={c} value={c}>
                                                    {c}
                                                </SelectItem>
                                            ))}
                                        </SelectContent>
                                    </Select>
                                </FormField>
                                <FormField label="Short Code" htmlFor="plan_code" error={planForm.errors.code}>
                                    <Input
                                        id="plan_code"
                                        value={planForm.data.code}
                                        onChange={(e) => planForm.setData('code', e.target.value.toUpperCase())}
                                        placeholder="Optional (e.g. PRO)"
                                        className="font-mono uppercase"
                                    />
                                </FormField>
                                <FormField label="Description" htmlFor="plan_desc" error={planForm.errors.description}>
                                    <Input
                                        id="plan_desc"
                                        value={planForm.data.description}
                                        onChange={(e) => planForm.setData('description', e.target.value)}
                                        placeholder="Included features / limits"
                                    />
                                </FormField>
                            </div>

                            <div className="flex items-center justify-between pt-1">
                                <div className="flex items-center gap-2">
                                    <Switch
                                        checked={planForm.data.is_active}
                                        onCheckedChange={(val) => planForm.setData('is_active', val)}
                                    />
                                    <span className="text-xs text-muted-foreground">Active tier</span>
                                </div>
                                <Button type="submit" size="sm" disabled={planForm.processing}>
                                    {planForm.processing ? 'Saving…' : editingPlanId !== null ? 'Update Tier' : 'Add Tier'}
                                </Button>
                            </div>
                        </form>
                    </div>
                </DialogContent>
            </Dialog>
        </div>
    );
}

ProductsIndex.layout = (page: React.ReactNode) => <AppLayout>{page}</AppLayout>;
