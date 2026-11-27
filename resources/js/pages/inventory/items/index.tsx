import React, { useState, useMemo } from 'react';
import { usePage, Head, Link } from '@inertiajs/react';
import {
    Plus,
    Package,
    RefreshCw,
    Upload,
    X,
    Filter,
    Layers,
    Tags,
    Scale,
    CheckCircle2,
    AlertCircle,
    Eye,
    Edit3,
    Trash2,
    FileText,
    Download,
    Paperclip,
} from 'lucide-react';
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

type Category = { id: number; name: string; code: string; item_type_id?: number | null };
type ItemType = { id: number; name: string; code: string };
type Unit = { id: number; name: string; symbol: string };
type Warehouse = { id: number; code: string; name: string };

type ItemDetail = {
    id: number;
    sku: string;
    name: string;
    description?: string | null;
    image_path?: string | null;
    image_url?: string | null;
    document_path?: string | null;
    document_name?: string | null;
    document_url?: string | null;
    category_id: number;
    item_type_id?: number | null;
    unit_id: number;
    tracking_type: string;
    reorder_level?: string | number | null;
    standard_cost?: string | number | null;
    category?: { id: number; name: string; code: string };
    item_type?: { id: number; name: string; code: string };
    itemType?: { id: number; name: string; code: string };
    unit?: { id: number; name: string; symbol: string };
    stock_levels?: Array<{
        quantity_on_hand: number;
        quantity_reserved: number;
        warehouse?: { id: number; code: string; name: string };
    }>;
};

type PageProps = {
    categories: Category[];
    itemTypes: ItemType[];
    units: Unit[];
    warehouses: Warehouse[];
    stats?: Stat[];
    can: {
        create: boolean;
        manage: boolean;
    };
};

const columns: YajraColumn[] = [
    { data: 'item_details', title: 'Item & SKU' },
    { data: 'category_name', title: 'Category & Type' },
    { data: 'unit_symbol', title: 'Unit' },
    { data: 'tracking_type', title: 'Tracking' },
    { data: 'total_on_hand', title: 'On Hand', className: 'text-right font-mono' },
    { data: 'total_reserved', title: 'Reserved', className: 'text-right font-mono' },
    { data: 'stock_status', title: 'Stock Status' },
    { data: 'actions', title: 'Actions', orderable: false, searchable: false, className: 'text-right' },
];

export default function InventoryItemsIndex() {
    const {
        categories: initialCategories,
        itemTypes: initialItemTypes,
        units,
        stats,
        can,
    } = usePage<PageProps>().props;

    const [categories, setCategories] = useState<Category[]>(initialCategories || []);
    const [itemTypes, setItemTypes] = useState<ItemType[]>(initialItemTypes || []);
    const [reloadKey, setReloadKey] = useState(0);

    // Filters
    const [filterCategory, setFilterCategory] = useState<string>('');
    const [filterType, setFilterType] = useState<string>('');
    const [filterTracking, setFilterTracking] = useState<string>('');
    const [filterStock, setFilterStock] = useState<string>('');

    // Messages
    const [statusMessage, setStatusMessage] = useState<string | null>(null);
    const [errorMessage, setErrorMessage] = useState<string | null>(null);

    // Create Modal
    const [isCreateOpen, setIsCreateOpen] = useState(false);
    const [isSubmitting, setIsSubmitting] = useState(false);
    const [imageFile, setImageFile] = useState<File | null>(null);
    const [imagePreview, setImagePreview] = useState<string | null>(null);
    const [documentFile, setDocumentFile] = useState<File | null>(null);

    // View Modal
    const [viewItem, setViewItem] = useState<ItemDetail | null>(null);
    const [isViewOpen, setIsViewOpen] = useState(false);
    const [isLoadingView, setIsLoadingView] = useState(false);

    // Edit Modal
    const [isEditOpen, setIsEditOpen] = useState(false);
    const [editingItem, setEditingItem] = useState<ItemDetail | null>(null);
    const [editImageFile, setEditImageFile] = useState<File | null>(null);
    const [editImagePreview, setEditImagePreview] = useState<string | null>(null);
    const [editDocumentFile, setEditDocumentFile] = useState<File | null>(null);
    const [removeEditDocument, setRemoveEditDocument] = useState(false);
    const [editFormData, setEditFormData] = useState({
        name: '',
        category_id: '',
        item_type_id: '',
        unit_id: '',
        tracking_type: 'none',
        reorder_level: '0',
        standard_cost: '0',
        description: '',
    });
    const [editErrors, setEditErrors] = useState<Record<string, string>>({});
    const [isSavingEdit, setIsSavingEdit] = useState(false);

    // Quick-add Category modal
    const [isQuickCategoryOpen, setIsQuickCategoryOpen] = useState(false);
    const [quickCategoryName, setQuickCategoryName] = useState('');
    const [quickCategoryCode, setQuickCategoryCode] = useState('');
    const [quickCategoryItemTypeId, setQuickCategoryItemTypeId] = useState('');
    const [isSavingQuickCategory, setIsSavingQuickCategory] = useState(false);

    // Quick-add Item Type modal
    const [isQuickTypeOpen, setIsQuickTypeOpen] = useState(false);
    const [quickTypeName, setQuickTypeName] = useState('');
    const [quickTypeCode, setQuickTypeCode] = useState('');
    const [isSavingQuickType, setIsSavingQuickType] = useState(false);

    // Create Form state
    const [formData, setFormData] = useState({
        sku: '',
        name: '',
        category_id: categories[0]?.id ? String(categories[0].id) : '',
        item_type_id: itemTypes[0]?.id ? String(itemTypes[0].id) : '',
        unit_id: units[0]?.id ? String(units[0].id) : '',
        tracking_type: 'none',
        reorder_level: '0',
        standard_cost: '0',
        description: '',
    });
    const [formErrors, setFormErrors] = useState<Record<string, string>>({});

    // Dynamic ajaxUrl based on active dropdown filters
    const ajaxUrl = useMemo(() => {
        const params = new URLSearchParams();
        if (filterCategory) params.set('category_id', filterCategory);
        if (filterType) params.set('item_type_id', filterType);
        if (filterTracking) params.set('tracking_type', filterTracking);
        if (filterStock) params.set('stock_status', filterStock);
        const query = params.toString();
        return query ? `/inventory/items/data?${query}` : '/inventory/items/data';
    }, [filterCategory, filterType, filterTracking, filterStock]);

    const handleImageChange = (e: React.ChangeEvent<HTMLInputElement>) => {
        const file = e.target.files?.[0];
        if (file) {
            setImageFile(file);
            const reader = new FileReader();
            reader.onloadend = () => {
                setImagePreview(reader.result as string);
            };
            reader.readAsDataURL(file);
        }
    };

    const handleEditImageChange = (e: React.ChangeEvent<HTMLInputElement>) => {
        const file = e.target.files?.[0];
        if (file) {
            setEditImageFile(file);
            const reader = new FileReader();
            reader.onloadend = () => {
                setEditImagePreview(reader.result as string);
            };
            reader.readAsDataURL(file);
        }
    };

    const removeImage = () => {
        setImageFile(null);
        setImagePreview(null);
    };

    const removeEditImage = () => {
        setEditImageFile(null);
        setEditImagePreview(null);
    };

    const handleDocumentChange = (e: React.ChangeEvent<HTMLInputElement>) => {
        const file = e.target.files?.[0];
        if (file) {
            setDocumentFile(file);
        }
    };

    const removeDocument = () => {
        setDocumentFile(null);
    };

    const handleEditDocumentChange = (e: React.ChangeEvent<HTMLInputElement>) => {
        const file = e.target.files?.[0];
        if (file) {
            setEditDocumentFile(file);
            setRemoveEditDocument(false);
        }
    };

    const removeEditDoc = () => {
        setEditDocumentFile(null);
        setRemoveEditDocument(true);
    };

    const handleCreate = (e: React.FormEvent) => {
        e.preventDefault();
        setIsSubmitting(true);
        setFormErrors({});
        setStatusMessage(null);
        setErrorMessage(null);

        const csrfToken = document.querySelector('meta[name="csrf-token"]')?.getAttribute('content') || '';
        const data = new FormData();
        data.append('sku', formData.sku);
        data.append('name', formData.name);
        data.append('category_id', formData.category_id);
        if (formData.item_type_id) {
            data.append('item_type_id', formData.item_type_id);
        }
        data.append('unit_id', formData.unit_id);
        data.append('tracking_type', formData.tracking_type);
        if (formData.reorder_level) data.append('reorder_level', formData.reorder_level);
        if (formData.standard_cost) data.append('standard_cost', formData.standard_cost);
        if (formData.description) data.append('description', formData.description);
        if (imageFile) {
            data.append('image', imageFile);
        }
        if (documentFile) {
            data.append('document', documentFile);
        }

        fetch('/inventory/items', {
            method: 'POST',
            headers: {
                Accept: 'application/json',
                'X-Requested-With': 'XMLHttpRequest',
                'X-CSRF-TOKEN': csrfToken,
            },
            body: data,
        })
            .then(async (res) => {
                const resData = await res.json();
                if (!res.ok) {
                    throw resData;
                }
                return resData;
            })
            .then((data) => {
                setIsCreateOpen(false);
                setStatusMessage(data.message || 'Item created successfully.');
                setFormData({
                    sku: '',
                    name: '',
                    category_id: categories[0]?.id ? String(categories[0].id) : '',
                    item_type_id: itemTypes[0]?.id ? String(itemTypes[0].id) : '',
                    unit_id: units[0]?.id ? String(units[0].id) : '',
                    tracking_type: 'none',
                    reorder_level: '0',
                    standard_cost: '0',
                    description: '',
                });
                setImageFile(null);
                setImagePreview(null);
                setDocumentFile(null);
                setReloadKey((prev) => prev + 1);
            })
            .catch((err) => {
                if (err.errors) {
                    setFormErrors(
                        Object.fromEntries(
                            Object.entries(err.errors).map(([k, v]) => [k, Array.isArray(v) ? v[0] : String(v)])
                        )
                    );
                } else if (err.message) {
                    setErrorMessage(err.message);
                }
            })
            .finally(() => {
                setIsSubmitting(false);
            });
    };

    // Open View Item Modal
    const openViewModal = (id: number) => {
        setIsLoadingView(true);
        setStatusMessage(null);
        setErrorMessage(null);

        fetch(`/inventory/items/${id}`, {
            headers: {
                Accept: 'application/json',
                'X-Requested-With': 'XMLHttpRequest',
            },
        })
            .then(async (res) => {
                if (!res.ok) throw new Error('Failed to load item details');
                return res.json();
            })
            .then((data) => {
                setViewItem(data.item);
                setIsViewOpen(true);
            })
            .catch((err) => {
                setErrorMessage(err.message || 'Failed to fetch item');
            })
            .finally(() => {
                setIsLoadingView(false);
            });
    };

    // Open Edit Item Modal
    const openEditModal = (id: number) => {
        setStatusMessage(null);
        setErrorMessage(null);

        fetch(`/inventory/items/${id}`, {
            headers: {
                Accept: 'application/json',
                'X-Requested-With': 'XMLHttpRequest',
            },
        })
            .then(async (res) => {
                if (!res.ok) throw new Error('Failed to load item for editing');
                return res.json();
            })
            .then((data) => {
                const item: ItemDetail = data.item;
                setEditingItem(item);
                setEditFormData({
                    name: item.name || '',
                    category_id: String(item.category_id || categories[0]?.id || ''),
                    item_type_id: item.item_type_id ? String(item.item_type_id) : '',
                    unit_id: String(item.unit_id || units[0]?.id || ''),
                    tracking_type: typeof item.tracking_type === 'object' && item.tracking_type !== null
                        ? (item.tracking_type as { value?: string }).value || 'none'
                        : String(item.tracking_type || 'none'),
                    reorder_level: String(item.reorder_level ?? 0),
                    standard_cost: String(item.standard_cost ?? 0),
                    description: item.description || '',
                });
                setEditImageFile(null);
                setEditImagePreview(item.image_url || (item.image_path ? `/storage/${item.image_path}` : null));
                setEditDocumentFile(null);
                setRemoveEditDocument(false);
                setEditErrors({});
                setIsEditOpen(true);
            })
            .catch((err) => {
                setErrorMessage(err.message || 'Failed to load item');
            });
    };

    // Handle Edit Save
    const handleEditSave = (e: React.FormEvent) => {
        e.preventDefault();
        if (!editingItem) return;

        setIsSavingEdit(true);
        setEditErrors({});
        setStatusMessage(null);
        setErrorMessage(null);

        const csrfToken = document.querySelector('meta[name="csrf-token"]')?.getAttribute('content') || '';
        const data = new FormData();
        data.append('_method', 'PUT');
        data.append('name', editFormData.name);
        data.append('category_id', editFormData.category_id);
        if (editFormData.item_type_id) {
            data.append('item_type_id', editFormData.item_type_id);
        }
        data.append('unit_id', editFormData.unit_id);
        data.append('tracking_type', editFormData.tracking_type);
        if (editFormData.reorder_level) data.append('reorder_level', editFormData.reorder_level);
        if (editFormData.standard_cost) data.append('standard_cost', editFormData.standard_cost);
        if (editFormData.description) data.append('description', editFormData.description);
        if (editImageFile) {
            data.append('image', editImageFile);
        }
        if (editDocumentFile) {
            data.append('document', editDocumentFile);
        } else if (removeEditDocument) {
            data.append('remove_document', '1');
        }

        fetch(`/inventory/items/${editingItem.id}`, {
            method: 'POST', // Using POST with _method PUT for multipart file upload
            headers: {
                Accept: 'application/json',
                'X-Requested-With': 'XMLHttpRequest',
                'X-CSRF-TOKEN': csrfToken,
            },
            body: data,
        })
            .then(async (res) => {
                const resData = await res.json();
                if (!res.ok) {
                    throw resData;
                }
                return resData;
            })
            .then((data) => {
                setIsEditOpen(false);
                setStatusMessage(data.message || 'Item updated successfully.');
                setReloadKey((prev) => prev + 1);
            })
            .catch((err) => {
                if (err.errors) {
                    setEditErrors(
                        Object.fromEntries(
                            Object.entries(err.errors).map(([k, v]) => [k, Array.isArray(v) ? v[0] : String(v)])
                        )
                    );
                } else if (err.message) {
                    setErrorMessage(err.message);
                }
            })
            .finally(() => {
                setIsSavingEdit(false);
            });
    };

    // Handle Delete Item
    const handleDeleteItem = (id: number, name: string) => {
        if (!confirm(`Are you sure you want to delete item [${name}]?`)) {
            return;
        }

        const csrfToken = document.querySelector('meta[name="csrf-token"]')?.getAttribute('content') || '';
        setStatusMessage(null);
        setErrorMessage(null);

        fetch(`/inventory/items/${id}`, {
            method: 'DELETE',
            headers: {
                Accept: 'application/json',
                'X-CSRF-TOKEN': csrfToken,
            },
        })
            .then(async (res) => {
                const data = await res.json();
                if (!res.ok) {
                    throw new Error(data.message || 'Failed to delete item');
                }
                return data;
            })
            .then((data) => {
                setStatusMessage(data.message || `Item [${name}] deleted successfully.`);
                setReloadKey((prev) => prev + 1);
            })
            .catch((err) => {
                setErrorMessage(err.message || 'Failed to delete item');
            });
    };

    // Action Dispatcher for YajraTable
    const handleAction = (action: string, dataset: DOMStringMap) => {
        const id = Number(dataset.id);
        if (!id) return;

        if (action === 'view') {
            openViewModal(id);
        } else if (action === 'edit') {
            openEditModal(id);
        } else if (action === 'delete') {
            handleDeleteItem(id, dataset.name || 'Item');
        }
    };

    // Handle Quick Add Category
    const handleQuickAddCategory = (e: React.FormEvent) => {
        e.preventDefault();
        setIsSavingQuickCategory(true);
        const csrfToken = document.querySelector('meta[name="csrf-token"]')?.getAttribute('content') || '';

        fetch('/inventory/categories', {
            method: 'POST',
            headers: {
                'Content-Type': 'application/json',
                Accept: 'application/json',
                'X-CSRF-TOKEN': csrfToken,
            },
            body: JSON.stringify({
                name: quickCategoryName,
                code: quickCategoryCode.toUpperCase(),
                item_type_id: quickCategoryItemTypeId ? Number(quickCategoryItemTypeId) : null,
                is_active: true,
            }),
        })
            .then(async (res) => {
                const data = await res.json();
                if (!res.ok) throw new Error(data.message || 'Failed to create category');
                return data;
            })
            .then((data) => {
                const newCat: Category = {
                    id: data.category.id,
                    name: data.category.name,
                    code: data.category.code,
                    item_type_id: data.category.item_type_id,
                };
                setCategories((prev) => [...prev, newCat].sort((a, b) => a.name.localeCompare(b.name)));
                setFormData((prev) => ({
                    ...prev,
                    category_id: String(newCat.id),
                    ...(newCat.item_type_id ? { item_type_id: String(newCat.item_type_id) } : {}),
                }));
                setEditFormData((prev) => ({
                    ...prev,
                    category_id: String(newCat.id),
                    ...(newCat.item_type_id ? { item_type_id: String(newCat.item_type_id) } : {}),
                }));
                setIsQuickCategoryOpen(false);
                setQuickCategoryName('');
                setQuickCategoryCode('');
                setQuickCategoryItemTypeId('');
            })
            .catch((err) => {
                alert(err.message);
            })
            .finally(() => {
                setIsSavingQuickCategory(false);
            });
    };

    // Handle Quick Add Item Type
    const handleQuickAddType = (e: React.FormEvent) => {
        e.preventDefault();
        setIsSavingQuickType(true);
        const csrfToken = document.querySelector('meta[name="csrf-token"]')?.getAttribute('content') || '';

        fetch('/inventory/item-types', {
            method: 'POST',
            headers: {
                'Content-Type': 'application/json',
                Accept: 'application/json',
                'X-CSRF-TOKEN': csrfToken,
            },
            body: JSON.stringify({
                name: quickTypeName,
                code: quickTypeCode.toUpperCase(),
                is_active: true,
            }),
        })
            .then(async (res) => {
                const data = await res.json();
                if (!res.ok) throw new Error(data.message || 'Failed to create item type');
                return data;
            })
            .then((data) => {
                const newType: ItemType = {
                    id: data.type.id,
                    name: data.type.name,
                    code: data.type.code,
                };
                setItemTypes((prev) => [...prev, newType].sort((a, b) => a.name.localeCompare(b.name)));
                setFormData((prev) => ({ ...prev, item_type_id: String(newType.id) }));
                setEditFormData((prev) => ({ ...prev, item_type_id: String(newType.id) }));
                setIsQuickTypeOpen(false);
                setQuickTypeName('');
                setQuickTypeCode('');
            })
            .catch((err) => {
                alert(err.message);
            })
            .finally(() => {
                setIsSavingQuickType(false);
            });
    };

    return (
        <AccessShell
            title="Items & Stock Catalog"
            description="Manage stock items, tracking mechanisms, on-hand balances, and replenishment thresholds."
            breadcrumbs={[{ label: 'Inventory' }, { label: 'Item & Catalog', href: '/inventory/items' }, { label: 'Items' }]}
            actions={
                <div className="flex items-center gap-2">
                    <Button
                        variant="outline"
                        size="sm"
                        asChild
                        className="gap-1.5"
                    >
                        <Link href="/inventory/units">
                            <Scale className="size-4" />
                            Units of Measure
                        </Link>
                    </Button>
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
                            asChild
                            className="gap-1.5 bg-[#0057C6] hover:bg-[#0046A0] text-white"
                        >
                            <Link href="/inventory/items/create">
                                <Plus className="size-4" />
                                Add Item
                            </Link>
                        </Button>
                    )}
                </div>
            }
        >
            <Head title="Items & Stock Catalog - Inventory" />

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

                {/* Dropdown Filters Bar */}
                <div className="rounded-xl border border-border bg-card p-3 shadow-xs">
                    <div className="flex items-center gap-2 mb-2 text-xs font-semibold text-muted-foreground uppercase tracking-wider">
                        <Filter className="size-3.5 text-[#0057C6]" />
                        Filter Catalog by Dropdown
                    </div>
                    <div className="grid grid-cols-2 md:grid-cols-4 gap-3">
                        {/* Category Dropdown */}
                        <div>
                            <label className="text-[11px] font-medium text-muted-foreground block mb-1">
                                Category
                            </label>
                            <select
                                value={filterCategory}
                                onChange={(e) => {
                                    setFilterCategory(e.target.value);
                                    setReloadKey((prev) => prev + 1);
                                }}
                                className="w-full rounded-md border border-input bg-background px-2.5 py-1.5 text-xs focus:border-primary focus:outline-none"
                            >
                                <option value="">All Categories ({categories.length})</option>
                                {categories.map((c) => (
                                    <option key={c.id} value={c.id}>
                                        {c.name} ({c.code})
                                    </option>
                                ))}
                            </select>
                        </div>

                        {/* Item Type Dropdown */}
                        <div>
                            <label className="text-[11px] font-medium text-muted-foreground block mb-1">
                                Item Type
                            </label>
                            <select
                                value={filterType}
                                onChange={(e) => {
                                    setFilterType(e.target.value);
                                    setReloadKey((prev) => prev + 1);
                                }}
                                className="w-full rounded-md border border-input bg-background px-2.5 py-1.5 text-xs focus:border-primary focus:outline-none"
                            >
                                <option value="">All Item Types ({itemTypes.length})</option>
                                {itemTypes.map((t) => (
                                    <option key={t.id} value={t.id}>
                                        {t.name}
                                    </option>
                                ))}
                            </select>
                        </div>

                        {/* Tracking Type Dropdown */}
                        <div>
                            <label className="text-[11px] font-medium text-muted-foreground block mb-1">
                                Tracking Type
                            </label>
                            <select
                                value={filterTracking}
                                onChange={(e) => {
                                    setFilterTracking(e.target.value);
                                    setReloadKey((prev) => prev + 1);
                                }}
                                className="w-full rounded-md border border-input bg-background px-2.5 py-1.5 text-xs focus:border-primary focus:outline-none"
                            >
                                <option value="">All Tracking Modes</option>
                                <option value="none">Standard Quantity</option>
                                <option value="serial">Serial Number Tracked</option>
                                <option value="batch">Batch / Expiry Tracked</option>
                            </select>
                        </div>

                        {/* Stock Status Dropdown */}
                        <div>
                            <label className="text-[11px] font-medium text-muted-foreground block mb-1">
                                Stock Status
                            </label>
                            <select
                                value={filterStock}
                                onChange={(e) => {
                                    setFilterStock(e.target.value);
                                    setReloadKey((prev) => prev + 1);
                                }}
                                className="w-full rounded-md border border-input bg-background px-2.5 py-1.5 text-xs focus:border-primary focus:outline-none"
                            >
                                <option value="">All Stock Levels</option>
                                <option value="in">In Stock (Available)</option>
                                <option value="out">Out of Stock</option>
                            </select>
                        </div>
                    </div>
                </div>

                <YajraTable
                    ajaxUrl={ajaxUrl}
                    columns={columns}
                    order={[0, 'asc']}
                    pageLength={20}
                    reloadKey={reloadKey}
                    searchPlaceholder="Search items by SKU, name, or description..."
                    onAction={handleAction}
                />
            </div>

            {/* View Item Details Modal */}
            <Dialog open={isViewOpen} onOpenChange={setIsViewOpen}>
                <DialogContent className="sm:max-w-lg max-h-[90vh] overflow-y-auto">
                    <DialogHeader>
                        <DialogTitle className="flex items-center gap-2">
                            <Eye className="size-5 text-[#0057C6]" />
                            Item Details
                        </DialogTitle>
                        <DialogDescription>
                            Complete specifications and inventory balance details.
                        </DialogDescription>
                    </DialogHeader>

                    {viewItem && (
                        <div className="space-y-4 py-2">
                            {/* Header preview */}
                            <div className="flex items-center gap-3.5 p-3 rounded-lg border border-border bg-muted/20">
                                {viewItem.image_url || viewItem.image_path ? (
                                    <img
                                        src={viewItem.image_url || `/storage/${viewItem.image_path}`}
                                        alt={viewItem.name}
                                        className="size-16 rounded-lg object-cover border border-border shrink-0 bg-muted"
                                    />
                                ) : (
                                    <div className="size-16 rounded-lg bg-blue-50 dark:bg-blue-950/40 border border-blue-200 dark:border-blue-800 text-[#0057C6] flex items-center justify-center shrink-0">
                                        <Package className="size-7" />
                                    </div>
                                )}
                                <div className="min-w-0 flex-1">
                                    <h3 className="font-bold text-foreground text-base leading-tight truncate">
                                        {viewItem.name}
                                    </h3>
                                    <div className="flex items-center gap-2 mt-1 flex-wrap">
                                        <span className="font-mono text-xs font-semibold px-2 py-0.5 rounded bg-muted border border-border">
                                            {viewItem.sku}
                                        </span>
                                        {viewItem.itemType?.name && (
                                            <span className="text-xs px-2 py-0.5 rounded bg-secondary text-secondary-foreground font-medium">
                                                {viewItem.itemType.name}
                                            </span>
                                        )}
                                    </div>
                                </div>
                            </div>

                            {/* Details grid */}
                            <div className="grid grid-cols-2 gap-3 text-xs">
                                <div className="p-2.5 rounded-lg border border-border bg-card">
                                    <span className="text-muted-foreground block text-[11px]">Category</span>
                                    <span className="font-semibold text-foreground">
                                        {viewItem.category?.name ?? '—'}
                                    </span>
                                </div>
                                <div className="p-2.5 rounded-lg border border-border bg-card">
                                    <span className="text-muted-foreground block text-[11px]">Unit of Measure</span>
                                    <span className="font-semibold text-foreground">
                                        {viewItem.unit ? `${viewItem.unit.name} (${viewItem.unit.symbol})` : 'pcs'}
                                    </span>
                                </div>
                                <div className="p-2.5 rounded-lg border border-border bg-card">
                                    <span className="text-muted-foreground block text-[11px]">Tracking Mode</span>
                                    <span className="font-semibold text-foreground capitalize">
                                        {typeof viewItem.tracking_type === 'object' && viewItem.tracking_type !== null
                                            ? (viewItem.tracking_type as { value?: string }).value || 'standard'
                                            : viewItem.tracking_type || 'standard'}
                                    </span>
                                </div>
                                <div className="p-2.5 rounded-lg border border-border bg-card">
                                    <span className="text-muted-foreground block text-[11px]">Reorder Threshold</span>
                                    <span className="font-semibold text-foreground font-mono">
                                        {viewItem.reorder_level ?? 0}
                                    </span>
                                </div>
                                <div className="p-2.5 rounded-lg border border-border bg-card">
                                    <span className="text-muted-foreground block text-[11px]">Standard Cost</span>
                                    <span className="font-semibold text-foreground font-mono">
                                        {viewItem.standard_cost ? `$${Number(viewItem.standard_cost).toFixed(2)}` : '—'}
                                    </span>
                                </div>
                                <div className="p-2.5 rounded-lg border border-border bg-card">
                                    <span className="text-muted-foreground block text-[11px]">Warehouses Stocked</span>
                                    <span className="font-semibold text-foreground">
                                        {viewItem.stock_levels?.length ?? 0} locations
                                    </span>
                                </div>
                            </div>

                            {/* Description */}
                            {viewItem.description && (
                                <div className="p-3 rounded-lg border border-border bg-muted/20 text-xs">
                                    <span className="text-muted-foreground block text-[11px] font-semibold mb-1">
                                        Description & Specifications
                                    </span>
                                    <p className="text-foreground whitespace-pre-wrap">{viewItem.description}</p>
                                </div>
                            )}

                            {/* Attached Document */}
                            {(viewItem.document_url || viewItem.document_path) && (
                                <div className="p-3 rounded-lg border border-border bg-muted/20 text-xs flex items-center justify-between gap-3">
                                    <div className="flex items-center gap-2.5 min-w-0">
                                        <div className="size-8 rounded bg-blue-50 dark:bg-blue-950/50 border border-blue-200 dark:border-blue-800 text-[#0057C6] flex items-center justify-center shrink-0">
                                            <FileText className="size-4" />
                                        </div>
                                        <div className="min-w-0">
                                            <span className="text-muted-foreground block text-[11px] font-semibold">Attached Document</span>
                                            <span className="font-medium text-foreground truncate block">
                                                {viewItem.document_name || 'Item Specification / Datasheet'}
                                            </span>
                                        </div>
                                    </div>
                                    <a
                                        href={viewItem.document_url || `/storage/${viewItem.document_path}`}
                                        target="_blank"
                                        rel="noreferrer"
                                        download={viewItem.document_name || undefined}
                                        className="inline-flex items-center gap-1.5 px-3 py-1.5 rounded-md text-xs font-semibold bg-[#0057C6] hover:bg-[#0046A0] text-white shrink-0 shadow-xs transition"
                                    >
                                        <Download className="size-3.5" />
                                        Download
                                    </a>
                                </div>
                            )}

                            <DialogFooter className="pt-2 border-t flex justify-between sm:justify-between items-center">
                                <Button
                                    type="button"
                                    variant="outline"
                                    onClick={() => {
                                        setIsViewOpen(false);
                                        openEditModal(viewItem.id);
                                    }}
                                    className="gap-1.5 text-[#0057C6] border-[#0057C6]/30 hover:bg-[#0057C6]/10"
                                >
                                    <Edit3 className="size-3.5" />
                                    Edit Item
                                </Button>
                                <Button type="button" onClick={() => setIsViewOpen(false)}>
                                    Close
                                </Button>
                            </DialogFooter>
                        </div>
                    )}
                </DialogContent>
            </Dialog>

            {/* Edit Item Modal */}
            <Dialog open={isEditOpen} onOpenChange={setIsEditOpen}>
                <DialogContent className="sm:max-w-lg max-h-[90vh] overflow-y-auto">
                    <DialogHeader>
                        <DialogTitle className="flex items-center gap-2">
                            <Edit3 className="size-5 text-[#0057C6]" />
                            Edit Inventory Item
                        </DialogTitle>
                        <DialogDescription>
                            Update item attributes, classification, image, and thresholds.
                        </DialogDescription>
                    </DialogHeader>

                    {editingItem && (
                        <form onSubmit={handleEditSave} className="space-y-3.5 py-1">
                            {/* Image Upload Area */}
                            <div className="space-y-1">
                                <label className="text-xs font-semibold text-foreground">Item Image</label>
                                <div className="flex items-center gap-3">
                                    {editImagePreview ? (
                                        <div className="relative size-16 rounded-lg border border-border overflow-hidden bg-muted shrink-0 group">
                                            <img
                                                src={editImagePreview}
                                                alt="Preview"
                                                className="size-full object-cover"
                                            />
                                            <button
                                                type="button"
                                                onClick={removeEditImage}
                                                aria-label="Remove image"
                                                className="absolute top-1 right-1 size-5 rounded-full bg-destructive text-white flex items-center justify-center text-xs opacity-90 hover:opacity-100 shadow-sm"
                                            >
                                                <X className="size-3" />
                                            </button>
                                        </div>
                                    ) : (
                                        <label className="flex flex-col items-center justify-center size-16 rounded-lg border-2 border-dashed border-input hover:border-primary cursor-pointer text-muted-foreground hover:text-foreground transition bg-muted/30 shrink-0">
                                            <Upload className="size-4 text-muted-foreground" />
                                            <span className="text-[10px] mt-0.5">Upload</span>
                                            <input
                                                type="file"
                                                accept="image/*"
                                                className="hidden"
                                                onChange={handleEditImageChange}
                                            />
                                        </label>
                                    )}
                                    <div className="text-xs text-muted-foreground leading-tight">
                                        <p className="font-medium text-foreground">Product photo / thumbnail</p>
                                        <p className="text-[11px]">PNG, JPG, or WEBP up to 4MB.</p>
                                    </div>
                                </div>
                                {editErrors.image && <p className="text-xs text-destructive">{editErrors.image}</p>}
                            </div>

                            {/* Document Upload Area */}
                            <div className="space-y-1">
                                <label className="text-xs font-semibold text-foreground">
                                    Document / Specification (PDF, Doc, Sheet)
                                </label>
                                <div className="flex items-center gap-3">
                                    {editDocumentFile ? (
                                        <div className="flex items-center gap-2 p-2 rounded-lg border border-border bg-muted/40 text-xs">
                                            <FileText className="size-4 text-[#0057C6] shrink-0" />
                                            <span className="font-medium truncate max-w-[200px]">{editDocumentFile.name}</span>
                                            <button
                                                type="button"
                                                onClick={removeEditDoc}
                                                aria-label="Remove new document"
                                                className="size-5 rounded-full hover:bg-destructive/10 text-muted-foreground hover:text-destructive flex items-center justify-center"
                                            >
                                                <X className="size-3" />
                                            </button>
                                        </div>
                                    ) : editingItem.document_path && !removeEditDocument ? (
                                        <div className="flex items-center gap-2 p-2 rounded-lg border border-border bg-muted/40 text-xs">
                                            <FileText className="size-4 text-[#0057C6] shrink-0" />
                                            <span className="font-medium truncate max-w-[200px]">
                                                {editingItem.document_name || 'Attached Document'}
                                            </span>
                                            <a
                                                href={editingItem.document_url || `/storage/${editingItem.document_path}`}
                                                target="_blank"
                                                rel="noreferrer"
                                                className="text-xs text-primary underline font-medium"
                                            >
                                                View
                                            </a>
                                            <button
                                                type="button"
                                                onClick={removeEditDoc}
                                                aria-label="Remove current document"
                                                className="size-5 rounded-full hover:bg-destructive/10 text-muted-foreground hover:text-destructive flex items-center justify-center ml-1"
                                                title="Remove document"
                                            >
                                                <X className="size-3" />
                                            </button>
                                        </div>
                                    ) : (
                                        <label className="flex items-center gap-2 px-3 py-2 rounded-lg border-2 border-dashed border-input hover:border-primary cursor-pointer text-muted-foreground hover:text-foreground transition bg-muted/30">
                                            <Upload className="size-4 text-muted-foreground" />
                                            <span className="text-xs">Attach Document</span>
                                            <input
                                                type="file"
                                                accept=".pdf,.doc,.docx,.xls,.xlsx,.txt,.csv,.zip"
                                                className="hidden"
                                                onChange={handleEditDocumentChange}
                                            />
                                        </label>
                                    )}
                                    <div className="text-xs text-muted-foreground leading-tight">
                                        <p className="font-medium text-foreground">Datasheet, manual, or certificate</p>
                                        <p className="text-[11px]">PDF, DOCX, XLSX up to 10MB.</p>
                                    </div>
                                </div>
                                {editErrors.document && <p className="text-xs text-destructive">{editErrors.document}</p>}
                            </div>

                            {/* SKU Code (Disabled) and Tracking Mode */}
                            <div className="grid grid-cols-2 gap-3">
                                <div className="space-y-1">
                                    <label className="text-xs font-semibold text-foreground">SKU Code</label>
                                    <input
                                        type="text"
                                        disabled
                                        value={editingItem.sku}
                                        className="w-full rounded-md border border-input bg-muted px-3 py-1.5 text-sm font-mono text-muted-foreground cursor-not-allowed"
                                    />
                                </div>

                                <div className="space-y-1">
                                    <label className="text-xs font-semibold text-foreground">
                                        Tracking Mode <span className="text-destructive">*</span>
                                    </label>
                                    <select
                                        value={editFormData.tracking_type}
                                        onChange={(e) =>
                                            setEditFormData({ ...editFormData, tracking_type: e.target.value })
                                        }
                                        className="w-full rounded-md border border-input bg-background px-3 py-1.5 text-sm focus:border-primary focus:outline-none"
                                    >
                                        <option value="none">Standard Quantity</option>
                                        <option value="serial">Serial Number Tracking</option>
                                        <option value="batch">Batch / Expiry Tracking</option>
                                    </select>
                                </div>
                            </div>

                            {/* Item Name */}
                            <div className="space-y-1">
                                <label className="text-xs font-semibold text-foreground">
                                    Item Name <span className="text-destructive">*</span>
                                </label>
                                <input
                                    type="text"
                                    required
                                    value={editFormData.name}
                                    onChange={(e) => setEditFormData({ ...editFormData, name: e.target.value })}
                                    className="w-full rounded-md border border-input bg-background px-3 py-1.5 text-sm focus:border-primary focus:outline-none"
                                />
                                {editErrors.name && <p className="text-xs text-destructive">{editErrors.name}</p>}
                            </div>

                            {/* Category & Item Type Dropdowns with Inline Add */}
                            <div className="grid grid-cols-2 gap-3">
                                <div className="space-y-1">
                                    <div className="flex items-center justify-between">
                                        <label className="text-xs font-semibold text-foreground">
                                            Category <span className="text-destructive">*</span>
                                        </label>
                                        <button
                                            type="button"
                                            onClick={() => setIsQuickCategoryOpen(true)}
                                            className="text-[11px] text-[#0057C6] hover:underline flex items-center gap-0.5"
                                        >
                                            <Plus className="size-3" /> New
                                        </button>
                                    </div>
                                    <select
                                        value={editFormData.category_id}
                                        onChange={(e) =>
                                            setEditFormData({ ...editFormData, category_id: e.target.value })
                                        }
                                        className="w-full rounded-md border border-input bg-background px-3 py-1.5 text-sm focus:border-primary focus:outline-none"
                                    >
                                        {categories.map((c) => (
                                            <option key={c.id} value={c.id}>
                                                {c.name} ({c.code})
                                            </option>
                                        ))}
                                    </select>
                                    {editErrors.category_id && (
                                        <p className="text-xs text-destructive">{editErrors.category_id}</p>
                                    )}
                                </div>

                                <div className="space-y-1">
                                    <div className="flex items-center justify-between">
                                        <label className="text-xs font-semibold text-foreground">Item Type</label>
                                        <button
                                            type="button"
                                            onClick={() => setIsQuickTypeOpen(true)}
                                            className="text-[11px] text-[#0057C6] hover:underline flex items-center gap-0.5"
                                        >
                                            <Plus className="size-3" /> New
                                        </button>
                                    </div>
                                    <select
                                        value={editFormData.item_type_id}
                                        onChange={(e) =>
                                            setEditFormData({ ...editFormData, item_type_id: e.target.value })
                                        }
                                        className="w-full rounded-md border border-input bg-background px-3 py-1.5 text-sm focus:border-primary focus:outline-none"
                                    >
                                        <option value="">-- General / Unspecified --</option>
                                        {itemTypes.map((t) => (
                                            <option key={t.id} value={t.id}>
                                                {t.name}
                                            </option>
                                        ))}
                                    </select>
                                    {editErrors.item_type_id && (
                                        <p className="text-xs text-destructive">{editErrors.item_type_id}</p>
                                    )}
                                </div>
                            </div>

                            {/* Unit and Standard Cost */}
                            <div className="grid grid-cols-2 gap-3">
                                <div className="space-y-1">
                                    <div className="flex items-center justify-between">
                                        <label className="text-xs font-semibold text-foreground">
                                            Unit of Measure <span className="text-destructive">*</span>
                                        </label>
                                        <Link
                                            href="/inventory/units"
                                            className="text-[11px] text-[#0057C6] hover:underline flex items-center gap-0.5"
                                        >
                                            Manage
                                        </Link>
                                    </div>
                                    <select
                                        value={editFormData.unit_id}
                                        onChange={(e) =>
                                            setEditFormData({ ...editFormData, unit_id: e.target.value })
                                        }
                                        className="w-full rounded-md border border-input bg-background px-3 py-1.5 text-sm focus:border-primary focus:outline-none"
                                    >
                                        {units.map((u) => (
                                            <option key={u.id} value={u.id}>
                                                {u.name} ({u.symbol})
                                            </option>
                                        ))}
                                    </select>
                                    {editErrors.unit_id && (
                                        <p className="text-xs text-destructive">{editErrors.unit_id}</p>
                                    )}
                                </div>

                                <div className="space-y-1">
                                    <label className="text-xs font-semibold text-foreground">Standard Cost</label>
                                    <input
                                        type="number"
                                        step="0.01"
                                        value={editFormData.standard_cost}
                                        onChange={(e) =>
                                            setEditFormData({ ...editFormData, standard_cost: e.target.value })
                                        }
                                        className="w-full rounded-md border border-input bg-background px-3 py-1.5 text-sm font-mono focus:border-primary focus:outline-none"
                                    />
                                </div>
                            </div>

                            {/* Reorder Level */}
                            <div className="space-y-1">
                                <label className="text-xs font-semibold text-foreground">Reorder Threshold</label>
                                <input
                                    type="number"
                                    step="1"
                                    value={editFormData.reorder_level}
                                    onChange={(e) =>
                                        setEditFormData({ ...editFormData, reorder_level: e.target.value })
                                    }
                                    className="w-full rounded-md border border-input bg-background px-3 py-1.5 text-sm font-mono focus:border-primary focus:outline-none"
                                />
                            </div>

                            {/* Description */}
                            <div className="space-y-1">
                                <label className="text-xs font-semibold text-foreground">Description / Notes</label>
                                <textarea
                                    rows={2}
                                    value={editFormData.description}
                                    onChange={(e) =>
                                        setEditFormData({ ...editFormData, description: e.target.value })
                                    }
                                    className="w-full rounded-md border border-input bg-background px-3 py-1.5 text-sm focus:border-primary focus:outline-none resize-none"
                                    placeholder="Specifications, model details, or storage instructions..."
                                />
                            </div>

                            <DialogFooter className="pt-2 border-t">
                                <Button type="button" variant="outline" onClick={() => setIsEditOpen(false)}>
                                    Cancel
                                </Button>
                                <Button
                                    type="submit"
                                    disabled={isSavingEdit}
                                    className="bg-[#0057C6] hover:bg-[#0046A0] text-white"
                                >
                                    {isSavingEdit ? 'Saving...' : 'Update Item'}
                                </Button>
                            </DialogFooter>
                        </form>
                    )}
                </DialogContent>
            </Dialog>

            {/* Create Item Modal */}
            <Dialog open={isCreateOpen} onOpenChange={setIsCreateOpen}>
                <DialogContent className="sm:max-w-lg max-h-[90vh] overflow-y-auto">
                    <DialogHeader>
                        <DialogTitle className="flex items-center gap-2">
                            <Package className="size-5 text-[#0057C6]" />
                            Create Inventory Item
                        </DialogTitle>
                        <DialogDescription>
                            Define a new item in the catalog with categorization, units, image, and tracking rules.
                        </DialogDescription>
                    </DialogHeader>

                    <form onSubmit={handleCreate} className="space-y-3.5 py-1">
                        {/* Image Upload Area */}
                        <div className="space-y-1">
                            <label className="text-xs font-semibold text-foreground">
                                Item Image (Optional)
                            </label>
                            <div className="flex items-center gap-3">
                                {imagePreview ? (
                                    <div className="relative size-16 rounded-lg border border-border overflow-hidden bg-muted shrink-0 group">
                                        <img src={imagePreview} alt="Preview" className="size-full object-cover" />
                                        <button
                                            type="button"
                                            onClick={removeImage}
                                            aria-label="Remove image"
                                            className="absolute top-1 right-1 size-5 rounded-full bg-destructive text-white flex items-center justify-center text-xs opacity-90 hover:opacity-100 shadow-sm"
                                        >
                                            <X className="size-3" />
                                        </button>
                                    </div>
                                ) : (
                                    <label className="flex flex-col items-center justify-center size-16 rounded-lg border-2 border-dashed border-input hover:border-primary cursor-pointer text-muted-foreground hover:text-foreground transition bg-muted/30 shrink-0">
                                        <Upload className="size-4 text-muted-foreground" />
                                        <span className="text-[10px] mt-0.5">Upload</span>
                                        <input
                                            type="file"
                                            accept="image/*"
                                            className="hidden"
                                            onChange={handleImageChange}
                                        />
                                    </label>
                                )}
                                <div className="text-xs text-muted-foreground leading-tight">
                                    <p className="font-medium text-foreground">Product photo / thumbnail</p>
                                    <p className="text-[11px]">PNG, JPG, or WEBP up to 4MB.</p>
                                </div>
                            </div>
                            {formErrors.image && <p className="text-xs text-destructive">{formErrors.image}</p>}
                        </div>

                        {/* Document Upload Area */}
                        <div className="space-y-1">
                            <label className="text-xs font-semibold text-foreground">
                                Item Document / Specification (Optional)
                            </label>
                            <div className="flex items-center gap-3">
                                {documentFile ? (
                                    <div className="flex items-center gap-2 p-2 rounded-lg border border-border bg-muted/40 text-xs">
                                        <FileText className="size-4 text-[#0057C6] shrink-0" />
                                        <span className="font-medium truncate max-w-[200px]">{documentFile.name}</span>
                                        <span className="text-muted-foreground text-[11px]">
                                            ({(documentFile.size / 1024).toFixed(0)} KB)
                                        </span>
                                        <button
                                            type="button"
                                            onClick={removeDocument}
                                            aria-label="Remove document"
                                            className="size-5 rounded-full hover:bg-destructive/10 text-muted-foreground hover:text-destructive flex items-center justify-center"
                                        >
                                            <X className="size-3" />
                                        </button>
                                    </div>
                                ) : (
                                    <label className="flex items-center gap-2 px-3 py-2 rounded-lg border-2 border-dashed border-input hover:border-primary cursor-pointer text-muted-foreground hover:text-foreground transition bg-muted/30">
                                        <Upload className="size-4 text-muted-foreground" />
                                        <span className="text-xs">Attach Document</span>
                                        <input
                                            type="file"
                                            accept=".pdf,.doc,.docx,.xls,.xlsx,.txt,.csv,.zip"
                                            className="hidden"
                                            onChange={handleDocumentChange}
                                        />
                                    </label>
                                )}
                                <div className="text-xs text-muted-foreground leading-tight">
                                    <p className="font-medium text-foreground">Datasheet, manual, or certificate</p>
                                    <p className="text-[11px]">PDF, DOCX, XLSX, TXT up to 10MB.</p>
                                </div>
                            </div>
                            {formErrors.document && <p className="text-xs text-destructive">{formErrors.document}</p>}
                        </div>

                        {/* SKU and Tracking Type */}
                        <div className="grid grid-cols-2 gap-3">
                            <div className="space-y-1">
                                <label className="text-xs font-semibold text-foreground">
                                    SKU Code <span className="text-destructive">*</span>
                                </label>
                                <input
                                    type="text"
                                    required
                                    placeholder="e.g. IT-LAP-001"
                                    value={formData.sku}
                                    onChange={(e) => setFormData({ ...formData, sku: e.target.value.toUpperCase() })}
                                    className="w-full rounded-md border border-input bg-background px-3 py-1.5 text-sm font-mono focus:border-primary focus:outline-none uppercase"
                                />
                                {formErrors.sku && <p className="text-xs text-destructive">{formErrors.sku}</p>}
                            </div>

                            <div className="space-y-1">
                                <label className="text-xs font-semibold text-foreground">
                                    Tracking Mode <span className="text-destructive">*</span>
                                </label>
                                <select
                                    value={formData.tracking_type}
                                    onChange={(e) => setFormData({ ...formData, tracking_type: e.target.value })}
                                    className="w-full rounded-md border border-input bg-background px-3 py-1.5 text-sm focus:border-primary focus:outline-none"
                                >
                                    <option value="none">Standard Quantity</option>
                                    <option value="serial">Serial Number Tracking</option>
                                    <option value="batch">Batch / Expiry Tracking</option>
                                </select>
                            </div>
                        </div>

                        {/* Item Name */}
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

                        {/* Category & Item Type Dropdowns with Inline Add Buttons */}
                        <div className="grid grid-cols-2 gap-3">
                            {/* Category with + Add */}
                            <div className="space-y-1">
                                <div className="flex items-center justify-between">
                                    <label className="text-xs font-semibold text-foreground">
                                        Category <span className="text-destructive">*</span>
                                    </label>
                                    <button
                                        type="button"
                                        onClick={() => setIsQuickCategoryOpen(true)}
                                        className="text-[11px] text-[#0057C6] hover:underline flex items-center gap-0.5"
                                    >
                                        <Plus className="size-3" /> New
                                    </button>
                                </div>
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
                                {formErrors.category_id && (
                                    <p className="text-xs text-destructive">{formErrors.category_id}</p>
                                )}
                            </div>

                            {/* Item Type with + Add */}
                            <div className="space-y-1">
                                <div className="flex items-center justify-between">
                                    <label className="text-xs font-semibold text-foreground">Item Type</label>
                                    <button
                                        type="button"
                                        onClick={() => setIsQuickTypeOpen(true)}
                                        className="text-[11px] text-[#0057C6] hover:underline flex items-center gap-0.5"
                                    >
                                        <Plus className="size-3" /> New
                                    </button>
                                </div>
                                <select
                                    value={formData.item_type_id}
                                    onChange={(e) => setFormData({ ...formData, item_type_id: e.target.value })}
                                    className="w-full rounded-md border border-input bg-background px-3 py-1.5 text-sm focus:border-primary focus:outline-none"
                                >
                                    <option value="">-- General / Unspecified --</option>
                                    {itemTypes.map((t) => (
                                        <option key={t.id} value={t.id}>
                                            {t.name}
                                        </option>
                                    ))}
                                </select>
                                {formErrors.item_type_id && (
                                    <p className="text-xs text-destructive">{formErrors.item_type_id}</p>
                                )}
                            </div>
                        </div>

                        {/* Unit and Standard Cost */}
                        <div className="grid grid-cols-2 gap-3">
                            <div className="space-y-1">
                                <div className="flex items-center justify-between">
                                    <label className="text-xs font-semibold text-foreground">
                                        Unit of Measure <span className="text-destructive">*</span>
                                    </label>
                                    <Link
                                        href="/inventory/units"
                                        className="text-[11px] text-[#0057C6] hover:underline flex items-center gap-0.5"
                                    >
                                        Manage
                                    </Link>
                                </div>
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
                                {formErrors.unit_id && (
                                    <p className="text-xs text-destructive">{formErrors.unit_id}</p>
                                )}
                            </div>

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
                        </div>

                        {/* Reorder Level */}
                        <div className="space-y-1">
                            <label className="text-xs font-semibold text-foreground">Reorder Threshold</label>
                            <input
                                type="number"
                                step="1"
                                value={formData.reorder_level}
                                onChange={(e) => setFormData({ ...formData, reorder_level: e.target.value })}
                                className="w-full rounded-md border border-input bg-background px-3 py-1.5 text-sm font-mono focus:border-primary focus:outline-none"
                            />
                        </div>

                        {/* Description */}
                        <div className="space-y-1">
                            <label className="text-xs font-semibold text-foreground">Description / Notes</label>
                            <textarea
                                rows={2}
                                value={formData.description}
                                onChange={(e) => setFormData({ ...formData, description: e.target.value })}
                                className="w-full rounded-md border border-input bg-background px-3 py-1.5 text-sm focus:border-primary focus:outline-none resize-none"
                                placeholder="Specifications, model details, or storage instructions..."
                            />
                        </div>

                        <DialogFooter className="pt-2 border-t">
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

            {/* Quick Add Category Modal */}
            <Dialog open={isQuickCategoryOpen} onOpenChange={setIsQuickCategoryOpen}>
                <DialogContent className="sm:max-w-md">
                    <DialogHeader>
                        <DialogTitle className="flex items-center gap-2">
                            <Tags className="size-5 text-[#0057C6]" />
                            Quick Add Category
                        </DialogTitle>
                        <DialogDescription>Create a new category immediately for this item.</DialogDescription>
                    </DialogHeader>

                    <form onSubmit={handleQuickAddCategory} className="space-y-3 py-2">
                        <div className="space-y-1">
                            <label className="text-xs font-semibold text-foreground">Category Name</label>
                            <input
                                type="text"
                                required
                                placeholder="e.g. Office Equipment"
                                value={quickCategoryName}
                                onChange={(e) => setQuickCategoryName(e.target.value)}
                                className="w-full rounded-md border border-input bg-background px-3 py-1.5 text-sm focus:border-primary focus:outline-none"
                            />
                        </div>
                        <div className="space-y-1">
                            <label className="text-xs font-semibold text-foreground">Category Code</label>
                            <input
                                type="text"
                                required
                                placeholder="e.g. OFF"
                                value={quickCategoryCode}
                                onChange={(e) => setQuickCategoryCode(e.target.value.toUpperCase())}
                                className="w-full rounded-md border border-input bg-background px-3 py-1.5 text-sm font-mono focus:border-primary focus:outline-none uppercase"
                            />
                        </div>
                        <div className="space-y-1">
                            <label className="text-xs font-semibold text-foreground">Item Type (Classification)</label>
                            <select
                                value={quickCategoryItemTypeId}
                                onChange={(e) => setQuickCategoryItemTypeId(e.target.value)}
                                className="w-full rounded-md border border-input bg-background px-3 py-1.5 text-sm focus:border-primary focus:outline-none"
                            >
                                <option value="">-- General / Any Item Type --</option>
                                {itemTypes.map((t) => (
                                    <option key={t.id} value={t.id}>
                                        {t.name} ({t.code})
                                    </option>
                                ))}
                            </select>
                        </div>
                        <DialogFooter className="pt-2 border-t">
                            <Button
                                type="button"
                                variant="outline"
                                onClick={() => setIsQuickCategoryOpen(false)}
                            >
                                Cancel
                            </Button>
                            <Button
                                type="submit"
                                disabled={isSavingQuickCategory}
                                className="bg-[#0057C6] hover:bg-[#0046A0] text-white"
                            >
                                {isSavingQuickCategory ? 'Saving...' : 'Add Category'}
                            </Button>
                        </DialogFooter>
                    </form>
                </DialogContent>
            </Dialog>

            {/* Quick Add Item Type Modal */}
            <Dialog open={isQuickTypeOpen} onOpenChange={setIsQuickTypeOpen}>
                <DialogContent className="sm:max-w-md">
                    <DialogHeader>
                        <DialogTitle className="flex items-center gap-2">
                            <Layers className="size-5 text-[#0057C6]" />
                            Quick Add Item Type
                        </DialogTitle>
                        <DialogDescription>Define a new classification type on the fly.</DialogDescription>
                    </DialogHeader>

                    <form onSubmit={handleQuickAddType} className="space-y-3 py-2">
                        <div className="space-y-1">
                            <label className="text-xs font-semibold text-foreground">Type Name</label>
                            <input
                                type="text"
                                required
                                placeholder="e.g. Consumables"
                                value={quickTypeName}
                                onChange={(e) => setQuickTypeName(e.target.value)}
                                className="w-full rounded-md border border-input bg-background px-3 py-1.5 text-sm focus:border-primary focus:outline-none"
                            />
                        </div>
                        <div className="space-y-1">
                            <label className="text-xs font-semibold text-foreground">Type Code</label>
                            <input
                                type="text"
                                required
                                placeholder="e.g. CON"
                                value={quickTypeCode}
                                onChange={(e) => setQuickTypeCode(e.target.value.toUpperCase())}
                                className="w-full rounded-md border border-input bg-background px-3 py-1.5 text-sm font-mono focus:border-primary focus:outline-none uppercase"
                            />
                        </div>
                        <DialogFooter className="pt-2 border-t">
                            <Button
                                type="button"
                                variant="outline"
                                onClick={() => setIsQuickTypeOpen(false)}
                            >
                                Cancel
                            </Button>
                            <Button
                                type="submit"
                                disabled={isSavingQuickType}
                                className="bg-[#0057C6] hover:bg-[#0046A0] text-white"
                            >
                                {isSavingQuickType ? 'Saving...' : 'Add Type'}
                            </Button>
                        </DialogFooter>
                    </form>
                </DialogContent>
            </Dialog>
        </AccessShell>
    );
}
