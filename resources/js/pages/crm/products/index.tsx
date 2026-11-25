import { FormEvent, Fragment, useMemo, useState } from 'react';
import { Head, Link, router, useForm } from '@inertiajs/react';
import { ChevronDown, ChevronRight, CornerDownRight, Download, Pencil, Plus, Power, Search, Trash2, X } from 'lucide-react';
import PageHeader from '../../../components/common/page-header';
import ModuleSubnav from '../../../components/common/module-subnav';
import { FilterSelect } from '../../../components/common/filter-select';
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

type ProductPlanRow = {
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

type Product = {
    id: number;
    name: string;
    sku: string | null;
    description: string | null;
    type: string | null;
    unit_price: string | number | null;
    currency: string;
    is_active: boolean;
    plans: ProductPlanRow[];
};

type DraftPlanRow = {
    id?: number;
    name: string;
    billing_cycle: string;
    unit_price: string;
    currency: string;
};

type Props = {
    products: Product[];
    filters: { search: string; status: string | null };
    currencies: string[];
    defaultCurrency?: string;
    can: { manage: boolean };
    types?: { value: string; label: string }[];
    tiers?: { value: string; label: string }[];
};

const humanize = (value?: string | null) =>
    value ? value.replace(/_/g, ' ').replace(/\b\w/g, (c) => c.toUpperCase()) : '—';

const formatPrice = (amount: number | string | null | undefined, currency?: string | null) => {
    if (amount === null || amount === undefined || amount === '') {
        return '—';
    }
    const num = Number(amount);
    if (Number.isNaN(num)) {
        return '—';
    }
    return `${currency || 'ETB'} ${num.toLocaleString(undefined, { minimumFractionDigits: 2, maximumFractionDigits: 2 })}`;
};

export default function ProductsIndex({ products = [], filters, currencies = ['ETB'], defaultCurrency, can, types = [], tiers = [] }: Props) {
    const [statusFilter, setStatusFilter] = useState<string>(filters.status || '');
    const [searchQuery, setSearchQuery] = useState<string>(filters.search || '');
    const [collapsedIds, setCollapsedIds] = useState<Record<number, boolean>>({});
    const [createOpen, setCreateOpen] = useState(false);
    const [editingProduct, setEditingProduct] = useState<Product | null>(null);
    const [deleteTarget, setDeleteTarget] = useState<Product | null>(null);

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

    const editForm = useForm<{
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
        currency: 'ETB',
        is_active: true,
        plans: [],
    });

    function addEditPlanRow() {
        const used = new Set(editForm.data.plans.map((p) => p.name));
        const nextTier = tiers.find((t) => !used.has(t.label));
        editForm.setData('plans', [
            ...editForm.data.plans,
            {
                name: nextTier?.label ?? '',
                billing_cycle: 'monthly',
                unit_price: editForm.data.unit_price || '',
                currency: editForm.data.currency || defaultCurrency || 'ETB',
            },
        ]);
    }

    function updateEditPlanRow(index: number, patch: Partial<DraftPlanRow>) {
        editForm.setData(
            'plans',
            editForm.data.plans.map((row, idx) => (idx === index ? { ...row, ...patch } : row)),
        );
    }

    function removeEditPlanRow(index: number) {
        editForm.setData(
            'plans',
            editForm.data.plans.filter((_, idx) => idx !== index),
        );
    }

    const filteredProducts = useMemo(() => {
        const needle = searchQuery.trim().toLowerCase();

        return products.filter((p) => {
            if (statusFilter === 'active' && !p.is_active) return false;
            if (statusFilter === 'inactive' && p.is_active) return false;

            if (needle !== '') {
                const tierNames = (p.plans ?? []).map((plan) => plan.name).join(' ');
                const haystack = `${p.name} ${p.sku ?? ''} ${p.description ?? ''} ${p.type ?? ''} ${tierNames}`.toLowerCase();
                if (!haystack.includes(needle)) return false;
            }

            return true;
        });
    }, [products, statusFilter, searchQuery]);

    const hasActiveFilters = Boolean((statusFilter && statusFilter !== 'all') || searchQuery.trim() !== '');

    function clearFilters() {
        setStatusFilter('');
        setSearchQuery('');
    }

    function toggleCollapse(productId: number) {
        setCollapsedIds((prev) => ({ ...prev, [productId]: !prev[productId] }));
    }

    function handleExport(format: 'csv' | 'xlsx') {
        const exportParams = new URLSearchParams({
            format,
            ...(statusFilter && statusFilter !== 'all' ? { status: statusFilter } : {}),
            ...(searchQuery.trim() ? { search: searchQuery.trim() } : {}),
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
            plans: (product.plans ?? [])
                .filter((p) => p.is_active !== false)
                .map((p) => ({
                    id: p.id,
                    name: p.name,
                    billing_cycle: p.billing_cycle || 'monthly',
                    unit_price: String(p.unit_price ?? ''),
                    currency: p.currency || product.currency || defaultCurrency || 'ETB',
                })),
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
            onSuccess: () => {
                setEditingProduct(null);
            },
        });
    }

    function handleToggle(product: Product) {
        router.patch(`/crm/products/${product.id}/toggle`, {}, { preserveScroll: true });
    }

    function handleDelete() {
        if (!deleteTarget) return;

        router.delete(`/crm/products/${deleteTarget.id}`, {
            preserveScroll: true,
            onSuccess: () => {
                setDeleteTarget(null);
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

            <div className="overflow-hidden rounded-xl border border-border bg-card shadow-xs">
                <div className="flex flex-wrap items-center justify-between gap-3 border-b border-border bg-muted/20 px-4 py-3">
                    <div className="relative min-w-56 flex-1 max-w-sm">
                        <Search className="pointer-events-none absolute top-1/2 left-2.5 size-3.5 -translate-y-1/2 text-muted-foreground" />
                        <Input
                            value={searchQuery}
                            onChange={(e) => setSearchQuery(e.target.value)}
                            placeholder="Search products, SKU, or tiers..."
                            className="h-9 pl-8 text-xs"
                        />
                    </div>
                    {productToolbar}
                </div>

                <div className="overflow-x-auto">
                    <table className="w-full text-left text-sm">
                        <thead className="border-b border-border bg-muted/30 text-[11px] font-bold tracking-[0.06em] text-muted-foreground uppercase">
                            <tr>
                                <th className="px-4 py-3">Product / Tier</th>
                                <th className="px-4 py-3">Type</th>
                                <th className="px-4 py-3">Unit Price</th>
                                <th className="px-4 py-3">Status</th>
                                <th className="w-32 px-4 py-3 text-right">Actions</th>
                            </tr>
                        </thead>
                        <tbody className="divide-y divide-border bg-card">
                            {filteredProducts.length === 0 ? (
                                <tr>
                                    <td colSpan={5} className="px-4 py-10 text-center text-xs text-muted-foreground">
                                        No products or services found.
                                    </td>
                                </tr>
                            ) : (
                                filteredProducts.map((product) => {
                                    const hasTiers = (product.plans?.length ?? 0) > 0;
                                    const isExpanded = !collapsedIds[product.id];

                                    return (
                                        <Fragment key={product.id}>
                                            {/* Parent Product Row */}
                                            <tr className="transition-colors hover:bg-muted/25">
                                                <td className="px-4 py-3">
                                                    <div className="flex items-start gap-2">
                                                        {hasTiers ? (
                                                            <button
                                                                type="button"
                                                                onClick={() => toggleCollapse(product.id)}
                                                                aria-label={isExpanded ? `Collapse ${product.name}` : `Expand ${product.name}`}
                                                                className="mt-0.5 inline-grid size-5 shrink-0 place-items-center rounded text-muted-foreground hover:bg-muted hover:text-foreground"
                                                            >
                                                                {isExpanded ? <ChevronDown className="size-3.5" /> : <ChevronRight className="size-3.5" />}
                                                            </button>
                                                        ) : (
                                                            <span className="inline-block w-5 shrink-0" />
                                                        )}
                                                        <div className="min-w-0">
                                                            <div className="flex flex-wrap items-center gap-2">
                                                                <span className="font-semibold text-foreground">{product.name}</span>
                                                                {hasTiers && (
                                                                    <span className="inline-flex rounded-full bg-primary/10 px-2 py-0.5 text-[10px] font-semibold text-primary">
                                                                        {product.plans.length} {product.plans.length === 1 ? 'tier' : 'tiers'}
                                                                    </span>
                                                                )}
                                                            </div>
                                                            {product.sku && (
                                                                <span className="block font-mono text-xs text-muted-foreground">{product.sku}</span>
                                                            )}
                                                            {product.description && (
                                                                <span className="block line-clamp-1 text-xs text-muted-foreground">{product.description}</span>
                                                            )}
                                                        </div>
                                                    </div>
                                                </td>
                                                <td className="px-4 py-3">
                                                    <span className="inline-flex h-6 items-center gap-1.5 rounded-full bg-muted px-2.5 text-xs font-semibold whitespace-nowrap text-muted-foreground">
                                                        <span aria-hidden="true" className="size-1.5 rounded-full bg-current" />
                                                        {humanize(product.type || 'service')}
                                                    </span>
                                                </td>
                                                <td className="px-4 py-3 font-mono text-xs whitespace-nowrap">
                                                    {hasTiers ? (
                                                        <span className="text-muted-foreground">—</span>
                                                    ) : (
                                                        <span className="font-semibold text-foreground">
                                                            {formatPrice(product.unit_price, product.currency)}
                                                        </span>
                                                    )}
                                                </td>
                                                <td className="px-4 py-3">
                                                    <span
                                                        className={`inline-flex h-6 items-center gap-1.5 rounded-full px-2.5 text-xs font-semibold whitespace-nowrap ${
                                                            product.is_active
                                                                ? 'bg-emerald-50 text-emerald-700'
                                                                : 'bg-muted text-muted-foreground'
                                                        }`}
                                                    >
                                                        <span aria-hidden="true" className="size-1.5 rounded-full bg-current" />
                                                        {product.is_active ? 'Active' : 'Inactive'}
                                                    </span>
                                                </td>
                                                <td className="px-4 py-3 text-right">
                                                    {can.manage && (
                                                        <div className="inline-flex items-center justify-end gap-1">
                                                            <button
                                                                type="button"
                                                                title="Edit"
                                                                aria-label={`Edit ${product.name}`}
                                                                onClick={() => openEdit(product)}
                                                                className="rounded-lg p-1.5 text-muted-foreground transition hover:bg-secondary hover:text-foreground"
                                                            >
                                                                <Pencil className="size-4" />
                                                            </button>
                                                            <button
                                                                type="button"
                                                                title={product.is_active ? 'Deactivate' : 'Activate'}
                                                                aria-label={product.is_active ? `Deactivate ${product.name}` : `Activate ${product.name}`}
                                                                onClick={() => handleToggle(product)}
                                                                className={`rounded-lg p-1.5 transition ${
                                                                    product.is_active
                                                                        ? 'text-muted-foreground hover:text-destructive'
                                                                        : 'text-primary'
                                                                }`}
                                                            >
                                                                <Power className="size-4" />
                                                            </button>
                                                            <button
                                                                type="button"
                                                                title="Delete"
                                                                aria-label={`Delete ${product.name}`}
                                                                onClick={() => setDeleteTarget(product)}
                                                                className="rounded-lg p-1.5 text-muted-foreground transition hover:text-destructive"
                                                            >
                                                                <Trash2 className="size-4" />
                                                            </button>
                                                        </div>
                                                    )}
                                                </td>
                                            </tr>

                                            {/* Indented Sub-Task Tier Rows (Expanded by Default) */}
                                            {hasTiers &&
                                                isExpanded &&
                                                product.plans.map((plan) => (
                                                    <tr key={`plan-${plan.id}`} className="bg-muted/20 transition-colors hover:bg-muted/35">
                                                        <td className="py-2 pr-4 pl-11">
                                                            <div className="flex items-center gap-2">
                                                                <CornerDownRight className="size-3.5 shrink-0 text-muted-foreground/70" />
                                                                <span className="text-xs font-semibold text-foreground">{plan.name}</span>
                                                                <span className="inline-flex rounded-md bg-background px-1.5 py-0.5 text-[10px] font-medium text-muted-foreground ring-1 ring-border">
                                                                    {humanize(plan.billing_cycle)}
                                                                </span>
                                                            </div>
                                                        </td>
                                                        <td className="px-4 py-2 text-xs text-muted-foreground">Tier</td>
                                                        <td className="px-4 py-2 font-mono text-xs font-semibold whitespace-nowrap text-foreground">
                                                            {formatPrice(plan.unit_price, plan.currency)}
                                                        </td>
                                                        <td className="px-4 py-2">
                                                            <span
                                                                className={`inline-flex h-5 items-center gap-1 rounded-full px-2 text-[11px] font-semibold whitespace-nowrap ${
                                                                    plan.is_active
                                                                        ? 'bg-emerald-50 text-emerald-700'
                                                                        : 'bg-muted text-muted-foreground'
                                                                }`}
                                                            >
                                                                <span aria-hidden="true" className="size-1.5 rounded-full bg-current" />
                                                                {plan.is_active ? 'Active' : 'Inactive'}
                                                            </span>
                                                        </td>
                                                        <td className="px-4 py-2 text-right text-xs text-muted-foreground">—</td>
                                                    </tr>
                                                ))}
                                        </Fragment>
                                    );
                                })
                            )}
                        </tbody>
                    </table>
                </div>
            </div>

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
                <DialogContent className="max-h-[90vh] max-w-xl overflow-y-auto">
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

                            <div className="space-y-2.5 rounded-xl border border-border bg-muted/20 p-3">
                                <div className="flex items-center justify-between gap-2">
                                    <div>
                                        <span className="text-xs font-semibold text-foreground">Product Tiers &amp; Pricing</span>
                                        <p className="text-[11px] text-muted-foreground">
                                            Assign dynamic tiers from{' '}
                                            <Link href="/crm/products/tiers" className="font-semibold text-primary hover:underline">
                                                Product Tiers
                                            </Link>{' '}
                                            with pricing for this product.
                                        </p>
                                    </div>
                                    <Button type="button" size="sm" variant="outline" onClick={addEditPlanRow} className="h-7 gap-1 px-2 text-[11px]">
                                        <Plus className="size-3" /> Add Tier
                                    </Button>
                                </div>

                                {editForm.data.plans.length > 0 && (
                                    <div className="space-y-2">
                                        {editForm.data.plans.map((row, idx) => (
                                            <div key={row.id ?? idx} className="grid grid-cols-12 items-center gap-2">
                                                <div className="col-span-5">
                                                    {tiers.length > 0 ? (
                                                        <Select
                                                            value={row.name}
                                                            onValueChange={(val) => updateEditPlanRow(idx, { name: val })}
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
                                                                {row.name && !tiers.some((t) => t.label === row.name) && (
                                                                    <SelectItem value={row.name}>{row.name}</SelectItem>
                                                                )}
                                                            </SelectContent>
                                                        </Select>
                                                    ) : (
                                                        <Input
                                                            className="h-8 text-xs"
                                                            value={row.name}
                                                            onChange={(e) => updateEditPlanRow(idx, { name: e.target.value })}
                                                            placeholder="Tier name"
                                                        />
                                                    )}
                                                </div>
                                                <div className="col-span-3">
                                                    <Select
                                                        value={row.billing_cycle}
                                                        onValueChange={(val) => updateEditPlanRow(idx, { billing_cycle: val })}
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
                                                        onChange={(e) => updateEditPlanRow(idx, { unit_price: e.target.value })}
                                                        placeholder="Price"
                                                    />
                                                </div>
                                                <div className="col-span-1 text-right">
                                                    <button
                                                        type="button"
                                                        onClick={() => removeEditPlanRow(idx)}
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
