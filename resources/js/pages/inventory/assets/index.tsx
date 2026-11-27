import React, { useState, useMemo, useEffect } from 'react';
import { usePage, Head, Link } from '@inertiajs/react';
import {
    Plus,
    RefreshCw,
    X,
    Filter,
    CheckCircle2,
    AlertCircle,
    Eye,
    Edit3,
    Server,
    UserPlus,
    FileText,
    Download,
    Paperclip,
    Upload,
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

type InventoryItem = { id: number; sku: string; name: string };
type Warehouse = { id: number; code: string; name: string };
type Employee = { id: number; name: string };

type AssetDetail = {
    id: number;
    asset_tag: string;
    item_id: number;
    item?: { id: number; sku: string; name: string };
    brand?: string | null;
    model?: string | null;
    manufacturer?: string | null;
    serial_number?: string | null;
    purchase_date?: string | null;
    purchase_cost?: string | number | null;
    condition: string;
    status: string;
    warehouse_id?: number | null;
    warehouse?: Warehouse | null;
    location_id?: number | null;
    specifications?: string | null;
    notes?: string | null;
    image_path?: string | null;
    document_path?: string | null;
    document_name?: string | null;
    document_url?: string | null;
    current_assignment?: {
        id: number;
        employee?: Employee | null;
    } | null;
    allowed_next_states?: string[];
    assignments?: Array<{
        id: number;
        employee?: Employee;
        assigned_at: string;
        returned_at?: string | null;
    }>;
    status_history?: Array<{
        id: number;
        from_status?: string | null;
        to_status: string;
        changed_at: string;
        changer?: { id: number; name: string };
        notes?: string | null;
    }>;
};

type PageProps = {
    items: InventoryItem[];
    warehouses: Warehouse[];
    stats?: Stat[];
    can: {
        create: boolean;
        edit: boolean;
        assign: boolean;
    };
};

const columns: YajraColumn[] = [
    { data: 'asset_info', title: 'Asset Tag & Item' },
    { data: 'warehouse_name', title: 'Warehouse' },
    { data: 'holder', title: 'Current Holder' },
    { data: 'status_badge', title: 'Status' },
    { data: 'condition_badge', title: 'Condition' },
    { data: 'actions', title: 'Actions', orderable: false, searchable: false, className: 'text-right' },
];

export default function InventoryAssetsIndex() {
    const { items: initialItems = [], warehouses = [], stats, can } = usePage<PageProps>().props;

    const [reloadKey, setReloadKey] = useState(0);
    const [catalogItems, setCatalogItems] = useState<InventoryItem[]>(initialItems || []);
    const [warehouseItems, setWarehouseItems] = useState<InventoryItem[]>([]);
    const [isLoadingWarehouseItems, setIsLoadingWarehouseItems] = useState(false);
    
    // Tracking mode state
    const [itemTrackingType, setItemTrackingType] = useState<string>('');
    const [availableSerials, setAvailableSerials] = useState<Array<{ id: number; serial_no: string }>>([]);
    const [availableBatches, setAvailableBatches] = useState<Array<{ id: number; batch_no: string }>>([]);
    const [isLoadingItemDetails, setIsLoadingItemDetails] = useState(false);

    // Fetch available items for selected warehouse
    const fetchWarehouseItems = (warehouseId: string) => {
        if (!warehouseId) {
            setWarehouseItems([]);
            return;
        }
        
        setIsLoadingWarehouseItems(true);
        fetch(`/inventory/assets/available-items?warehouse_id=${warehouseId}`, {
            headers: {
                Accept: 'application/json',
                'X-Requested-With': 'XMLHttpRequest',
            },
        })
            .then(async (res) => {
                if (!res.ok) throw new Error('Failed to load warehouse items');
                return res.json();
            })
            .then((data) => {
                setWarehouseItems(data.items || []);
                // Reset item selection when warehouse changes
                setFormData((prev) => ({
                    ...prev,
                    item_id: '',
                }));
                setItemTrackingType('');
            })
            .catch(() => {
                setWarehouseItems([]);
            })
            .finally(() => {
                setIsLoadingWarehouseItems(false);
            });
    };

    // Ensure catalog items are loaded even if props are missing
    useEffect(() => {
        if (!catalogItems || catalogItems.length === 0) {
            fetch('/inventory/items/list', {
                headers: { credentials: 'same-origin', Accept: 'application/json' },
            })
                .then((res) => (res.ok ? res.json() : null))
                .then((data) => {
                    if (data?.items && Array.isArray(data.items)) {
                        setCatalogItems(data.items);
                        setFormData((prev) => ({
                            ...prev,
                            item_id: prev.item_id || (data.items[0]?.id ? String(data.items[0].id) : ''),
                        }));
                    }
                })
                .catch(() => {});
        }
    }, []);

    // Filters
    const [filterStatus, setFilterStatus] = useState<string>('');
    const [filterWarehouse, setFilterWarehouse] = useState<string>('');

    // Messages
    const [statusMessage, setStatusMessage] = useState<string | null>(null);
    const [errorMessage, setErrorMessage] = useState<string | null>(null);

    // Create Modal
    const [isCreateOpen, setIsCreateOpen] = useState(false);
    const [isSubmitting, setIsSubmitting] = useState(false);
    const [imageFile, setImageFile] = useState<File | null>(null);
    const [imagePreview, setImagePreview] = useState<string | null>(null);
    const [documentFile, setDocumentFile] = useState<File | null>(null);
    const [formData, setFormData] = useState({
        item_id: (initialItems && initialItems[0]?.id) ? String(initialItems[0].id) : '',
        brand: '',
        model: '',
        condition: 'new',
        warehouse_id: warehouses[0]?.id ? String(warehouses[0].id) : '',
        specifications: '',
        notes: '',
        // Tracking fields
        serial_no: '',
        serial_id: '',
        batch_id: '',
        quantity: '',
    });
    const [formErrors, setFormErrors] = useState<Record<string, string>>({});
    
    // Fetch item details when item changes
    const fetchItemDetails = (itemId: string) => {
        if (!itemId) {
            setItemTrackingType('');
            return;
        }
        
        setIsLoadingItemDetails(true);
        const warehouseParam = formData.warehouse_id ? `&warehouse_id=${formData.warehouse_id}` : '';
        fetch(`/inventory/assets/item-details?item_id=${itemId}${warehouseParam}`, {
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
                setItemTrackingType(data.tracking_type || 'none');
                setAvailableSerials(data.available_serials || []);
                setAvailableBatches(data.available_batches || []);
                // Reset tracking fields when item changes
                setFormData((prev) => ({
                    ...prev,
                    serial_no: '',
                    serial_id: '',
                    batch_id: '',
                    quantity: '',
                }));
            })
            .catch(() => {
                setItemTrackingType('');
                setAvailableSerials([]);
                setAvailableBatches([]);
            })
            .finally(() => {
                setIsLoadingItemDetails(false);
            });
    };
    
    // Trigger fetch when item_id changes
    useEffect(() => {
        if (formData.item_id) {
            fetchItemDetails(formData.item_id);
        }
    }, [formData.item_id]);

    // View Modal
    const [viewAsset, setViewAsset] = useState<AssetDetail | null>(null);
    const [isViewOpen, setIsViewOpen] = useState(false);
    const [isLoadingView, setIsLoadingView] = useState(false);
    const [activeTab, setActiveTab] = useState<'info' | 'assignments' | 'history'>('info');

    // Edit Modal
    const [isEditOpen, setIsEditOpen] = useState(false);
    const [editingAsset, setEditingAsset] = useState<AssetDetail | null>(null);
    const [editImageFile, setEditImageFile] = useState<File | null>(null);
    const [editImagePreview, setEditImagePreview] = useState<string | null>(null);
    const [editDocumentFile, setEditDocumentFile] = useState<File | null>(null);
    const [removeEditDocument, setRemoveEditDocument] = useState(false);
    const [editFormData, setEditFormData] = useState({
        brand: '',
        model: '',
        manufacturer: '',
        purchase_date: '',
        purchase_cost: '',
        condition: 'new',
        warehouse_id: '',
        specifications: '',
        notes: '',
    });
    const [editErrors, setEditErrors] = useState<Record<string, string>>({});
    const [isSavingEdit, setIsSavingEdit] = useState(false);

    // Dynamic ajaxUrl based on active dropdown filters
    const ajaxUrl = useMemo(() => {
        const params = new URLSearchParams();
        if (filterStatus) params.set('status', filterStatus);
        if (filterWarehouse) params.set('warehouse_id', filterWarehouse);
        const query = params.toString();
        return query ? `/inventory/assets/data?${query}` : '/inventory/assets/data';
    }, [filterStatus, filterWarehouse]);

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
        data.append('item_id', formData.item_id);
        if (formData.brand) data.append('brand', formData.brand);
        if (formData.model) data.append('model', formData.model);
        data.append('condition', formData.condition);
        if (formData.warehouse_id) data.append('warehouse_id', formData.warehouse_id);
        if (formData.specifications) data.append('specifications', formData.specifications);
        if (formData.notes) data.append('notes', formData.notes);
        
        // Add tracking-specific fields
        if (itemTrackingType === 'serial') {
            if (formData.serial_no) data.append('serial_no', formData.serial_no);
            if (formData.serial_id) data.append('serial_id', formData.serial_id);
        } else if (itemTrackingType === 'batch') {
            if (formData.batch_id) data.append('batch_id', formData.batch_id);
        } else {
            if (formData.quantity) data.append('quantity', formData.quantity);
        }
        
        if (imageFile) {
            data.append('image', imageFile);
        }
        if (documentFile) {
            data.append('document', documentFile);
        }

        fetch('/inventory/assets', {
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
                setStatusMessage(data.message || 'Asset created successfully.');
                setFormData({
                    item_id: catalogItems[0]?.id ? String(catalogItems[0].id) : '',
                    brand: '',
                    model: '',
                    condition: 'new',
                    warehouse_id: warehouses[0]?.id ? String(warehouses[0].id) : '',
                    specifications: '',
                    notes: '',
                    serial_no: '',
                    serial_id: '',
                    batch_id: '',
                    quantity: '',
                });
                setImageFile(null);
                setImagePreview(null);
                setDocumentFile(null);
                setItemTrackingType('');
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

    // Open View Asset Modal
    const openViewModal = (id: number) => {
        setIsLoadingView(true);
        setStatusMessage(null);
        setErrorMessage(null);
        setActiveTab('info');

        fetch(`/inventory/assets/${id}`, {
            headers: {
                Accept: 'application/json',
                'X-Requested-With': 'XMLHttpRequest',
            },
        })
            .then(async (res) => {
                if (!res.ok) throw new Error('Failed to load asset details');
                return res.json();
            })
            .then((data) => {
                setViewAsset(data.asset);
                setIsViewOpen(true);
            })
            .catch((err) => {
                setErrorMessage(err.message || 'Failed to fetch asset');
            })
            .finally(() => {
                setIsLoadingView(false);
            });
    };

    // Open Edit Asset Modal
    const openEditModal = (id: number) => {
        setStatusMessage(null);
        setErrorMessage(null);

        fetch(`/inventory/assets/${id}`, {
            headers: {
                Accept: 'application/json',
                'X-Requested-With': 'XMLHttpRequest',
            },
        })
            .then(async (res) => {
                if (!res.ok) throw new Error('Failed to load asset for editing');
                return res.json();
            })
            .then((data) => {
                const asset: AssetDetail = data.asset;
                setEditingAsset(asset);
                setEditFormData({
                    brand: asset.brand || '',
                    model: asset.model || '',
                    manufacturer: asset.manufacturer || '',
                    purchase_date: asset.purchase_date || '',
                    purchase_cost: String(asset.purchase_cost ?? ''),
                    condition: typeof asset.condition === 'object' && asset.condition !== null
                        ? (asset.condition as { value?: string }).value || 'new'
                        : String(asset.condition || 'new'),
                    warehouse_id: String(asset.warehouse_id || ''),
                    specifications: asset.specifications || '',
                    notes: asset.notes || '',
                });
                setEditImageFile(null);
                setEditImagePreview(asset.image_path ? `/storage/${asset.image_path}` : null);
                setEditDocumentFile(null);
                setRemoveEditDocument(false);
                setEditErrors({});
                setIsEditOpen(true);
            })
            .catch((err) => {
                setErrorMessage(err.message || 'Failed to load asset');
            });
    };

    // Handle Edit Save
    const handleEditSave = (e: React.FormEvent) => {
        e.preventDefault();
        if (!editingAsset) return;

        setIsSavingEdit(true);
        setEditErrors({});
        setStatusMessage(null);
        setErrorMessage(null);

        const csrfToken = document.querySelector('meta[name="csrf-token"]')?.getAttribute('content') || '';
        const data = new FormData();
        data.append('_method', 'PUT');
        if (editFormData.brand) data.append('brand', editFormData.brand);
        if (editFormData.model) data.append('model', editFormData.model);
        if (editFormData.manufacturer) data.append('manufacturer', editFormData.manufacturer);
        if (editFormData.purchase_date) data.append('purchase_date', editFormData.purchase_date);
        if (editFormData.purchase_cost) data.append('purchase_cost', editFormData.purchase_cost);
        data.append('condition', editFormData.condition);
        if (editFormData.warehouse_id) data.append('warehouse_id', editFormData.warehouse_id);
        if (editFormData.specifications) data.append('specifications', editFormData.specifications);
        if (editFormData.notes) data.append('notes', editFormData.notes);
        if (editImageFile) {
            data.append('image', editImageFile);
        }
        if (editDocumentFile) {
            data.append('document', editDocumentFile);
        } else if (removeEditDocument) {
            data.append('remove_document', '1');
        }

        fetch(`/inventory/assets/${editingAsset.id}`, {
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
                setStatusMessage(data.message || 'Asset updated successfully.');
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

    // Action Dispatcher for YajraTable
    const handleAction = (action: string, dataset: DOMStringMap) => {
        const id = Number(dataset.id);
        if (!id) return;

        if (action === 'view') {
            openViewModal(id);
        } else if (action === 'edit') {
            openEditModal(id);
        } else if (action === 'assign') {
            // Redirect to assignments page with this asset pre-selected
            window.location.href = `/inventory/asset-assignments?asset_id=${id}`;
        } else if (action === 'return') {
            // Handle asset return - redirect to assignments
            window.location.href = `/inventory/asset-assignments?asset_id=${id}`;
        }
    };

    return (
        <AccessShell
            title="IT Asset Registry"
            description="Manage IT assets, hardware inventory, and equipment lifecycle tracking."
            breadcrumbs={[
                { label: 'Inventory' },
                { label: 'Assets', href: '/inventory/assets' },
                { label: 'Registry' },
            ]}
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
                            asChild
                            className="gap-1.5 bg-[#0057C6] hover:bg-[#0046A0] text-white"
                        >
                            <Link href="/inventory/assets/create">
                                <Plus className="size-4" />
                                Add Asset
                            </Link>
                        </Button>
                    )}
                </div>
            }
        >
            <Head title="IT Asset Registry - Inventory" />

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
                        Filter Assets
                    </div>
                    <div className="grid grid-cols-2 md:grid-cols-2 gap-3">
                        {/* Status Dropdown */}
                        <div>
                            <label className="text-[11px] font-medium text-muted-foreground block mb-1">
                                Status
                            </label>
                            <select
                                value={filterStatus}
                                onChange={(e) => {
                                    setFilterStatus(e.target.value);
                                    setReloadKey((prev) => prev + 1);
                                }}
                                className="w-full rounded-md border border-input bg-background px-2.5 py-1.5 text-xs focus:border-primary focus:outline-none"
                            >
                                <option value="">All Statuses</option>
                                <option value="available">Available</option>
                                <option value="assigned">Assigned</option>
                                <option value="under_maintenance">Under Maintenance</option>
                                <option value="damaged">Damaged</option>
                                <option value="lost">Lost</option>
                                <option value="retired">Retired</option>
                                <option value="disposed">Disposed</option>
                            </select>
                        </div>

                        {/* Warehouse Dropdown */}
                        <div>
                            <label className="text-[11px] font-medium text-muted-foreground block mb-1">
                                Warehouse
                            </label>
                            <select
                                value={filterWarehouse}
                                onChange={(e) => {
                                    setFilterWarehouse(e.target.value);
                                    setReloadKey((prev) => prev + 1);
                                }}
                                className="w-full rounded-md border border-input bg-background px-2.5 py-1.5 text-xs focus:border-primary focus:outline-none"
                            >
                                <option value="">All Warehouses</option>
                                {warehouses.map((w) => (
                                    <option key={w.id} value={w.id}>
                                        {w.name} ({w.code})
                                    </option>
                                ))}
                            </select>
                        </div>
                    </div>
                </div>

                <YajraTable
                    ajaxUrl={ajaxUrl}
                    columns={columns}
                    order={[0, 'desc']}
                    pageLength={20}
                    reloadKey={reloadKey}
                    searchPlaceholder="Search assets by tag, brand, or model..."
                    onAction={handleAction}
                />
            </div>

            {/* Create Asset Modal */}
            <Dialog open={isCreateOpen} onOpenChange={setIsCreateOpen}>
                <DialogContent className="sm:max-w-2xl max-h-[90vh] overflow-y-auto">
                    <DialogHeader>
                        <DialogTitle className="flex items-center gap-2">
                            <Server className="size-5 text-[#0057C6]" />
                            Add New Asset
                        </DialogTitle>
                        <DialogDescription>
                            Register a new IT asset into the inventory system.
                        </DialogDescription>
                    </DialogHeader>

                    <form onSubmit={handleCreate} className="space-y-4">
                        <div className="grid grid-cols-2 gap-4">
                            {/* Warehouse - First Field */}
                            <div className="col-span-2">
                                <label className="text-xs font-semibold text-foreground block mb-1.5">
                                    Warehouse <span className="text-destructive">*</span>
                                </label>
                                <select
                                    value={formData.warehouse_id}
                                    onChange={(e) => {
                                        setFormData({ ...formData, warehouse_id: e.target.value });
                                        fetchWarehouseItems(e.target.value);
                                    }}
                                    className="w-full rounded-md border border-input bg-background px-3 py-2 text-sm focus:border-primary focus:outline-none"
                                    required
                                >
                                    <option value="">-- Select Warehouse First --</option>
                                    {warehouses.map((w) => (
                                        <option key={w.id} value={w.id}>
                                            {w.name} ({w.code})
                                        </option>
                                    ))}
                                </select>
                                <p className="text-[11px] text-muted-foreground mt-1">
                                    Select a warehouse to see available items
                                </p>
                                {formErrors.warehouse_id && (
                                    <span className="text-xs text-destructive">{formErrors.warehouse_id}</span>
                                )}
                            </div>

                            {/* Item - Filtered by Warehouse */}
                            <div className="col-span-2">
                                <label className="text-xs font-semibold text-foreground block mb-1.5">
                                    Item <span className="text-destructive">*</span>
                                </label>
                                {isLoadingWarehouseItems ? (
                                    <div className="w-full rounded-md border border-input bg-muted px-3 py-2 text-sm flex items-center gap-2">
                                        <RefreshCw className="size-4 animate-spin" />
                                        <span>Loading available items...</span>
                                    </div>
                                ) : (
                                    <>
                                        <select
                                            value={formData.item_id}
                                            onChange={(e) => setFormData({ ...formData, item_id: e.target.value })}
                                            className="w-full rounded-md border border-input bg-background px-3 py-2 text-sm focus:border-primary focus:outline-none"
                                            required
                                            disabled={!formData.warehouse_id || isLoadingWarehouseItems}
                                        >
                                            <option value="">
                                                {!formData.warehouse_id 
                                                    ? '-- Select Warehouse First --' 
                                                    : warehouseItems.length === 0 
                                                    ? '-- No items available in this warehouse --'
                                                    : '-- Select an Item --'}
                                            </option>
                                            {warehouseItems.map((item) => (
                                                <option key={item.id} value={item.id}>
                                                    {item.sku} - {item.name}
                                                </option>
                                            ))}
                                        </select>
                                        {formData.warehouse_id && warehouseItems.length === 0 && !isLoadingWarehouseItems && (
                                            <p className="mt-1.5 text-xs text-amber-600 dark:text-amber-400">
                                                No items available in this warehouse. Items must have available stock to be registered as assets.
                                            </p>
                                        )}
                                    </>
                                )}
                                {formErrors.item_id && (
                                    <span className="text-xs text-destructive">{formErrors.item_id}</span>
                                )}
                            </div>

                            <div>
                                <label className="text-xs font-semibold text-foreground block mb-1.5">Brand</label>
                                <input
                                    type="text"
                                    value={formData.brand}
                                    onChange={(e) => setFormData({ ...formData, brand: e.target.value })}
                                    className="w-full rounded-md border border-input bg-background px-3 py-2 text-sm focus:border-primary focus:outline-none"
                                    placeholder="e.g., Dell, HP, Lenovo"
                                />
                            </div>

                            <div>
                                <label className="text-xs font-semibold text-foreground block mb-1.5">Model</label>
                                <input
                                    type="text"
                                    value={formData.model}
                                    onChange={(e) => setFormData({ ...formData, model: e.target.value })}
                                    className="w-full rounded-md border border-input bg-background px-3 py-2 text-sm focus:border-primary focus:outline-none"
                                    placeholder="e.g., ThinkPad X1"
                                />
                            </div>

                            {/* Dynamic tracking fields based on item tracking type */}
                            {isLoadingItemDetails && (
                                <div className="col-span-2 text-center py-4">
                                    <div className="inline-flex items-center gap-2 text-sm text-muted-foreground">
                                        <RefreshCw className="size-4 animate-spin" />
                                        Loading item details...
                                    </div>
                                </div>
                            )}

                            {!isLoadingItemDetails && itemTrackingType === 'serial' && (
                                <>
                                    <div>
                                        <label className="text-xs font-semibold text-foreground block mb-1.5">
                                            Serial Number (New)
                                        </label>
                                        <input
                                            type="text"
                                            value={formData.serial_no}
                                            onChange={(e) => setFormData({ ...formData, serial_no: e.target.value, serial_id: '' })}
                                            className="w-full rounded-md border border-input bg-background px-3 py-2 text-sm focus:border-primary focus:outline-none"
                                            placeholder="Enter new serial number"
                                            disabled={!!formData.serial_id}
                                        />
                                        <p className="text-[11px] text-muted-foreground mt-1">
                                            Enter a new serial number or select an existing one below
                                        </p>
                                        {formErrors.serial_no && (
                                            <span className="text-xs text-destructive">{formErrors.serial_no}</span>
                                        )}
                                    </div>

                                    <div>
                                        <label className="text-xs font-semibold text-foreground block mb-1.5">
                                            Or Select Existing Serial
                                        </label>
                                        <select
                                            value={formData.serial_id}
                                            onChange={(e) => setFormData({ ...formData, serial_id: e.target.value, serial_no: '' })}
                                            className="w-full rounded-md border border-input bg-background px-3 py-2 text-sm focus:border-primary focus:outline-none"
                                            disabled={!!formData.serial_no}
                                        >
                                            <option value="">-- Select Existing Serial --</option>
                                            {availableSerials.map((serial) => (
                                                <option key={serial.id} value={serial.id}>
                                                    {serial.serial_no}
                                                </option>
                                            ))}
                                        </select>
                                        {formErrors.serial_id && (
                                            <span className="text-xs text-destructive">{formErrors.serial_id}</span>
                                        )}
                                    </div>
                                </>
                            )}

                            {!isLoadingItemDetails && itemTrackingType === 'batch' && (
                                <div>
                                    <label className="text-xs font-semibold text-foreground block mb-1.5">
                                        Batch <span className="text-destructive">*</span>
                                    </label>
                                    <select
                                        value={formData.batch_id}
                                        onChange={(e) => setFormData({ ...formData, batch_id: e.target.value })}
                                        className="w-full rounded-md border border-input bg-background px-3 py-2 text-sm focus:border-primary focus:outline-none"
                                        required
                                    >
                                        <option value="">-- Select Batch --</option>
                                        {availableBatches.map((batch) => (
                                            <option key={batch.id} value={batch.id}>
                                                {batch.batch_no}
                                            </option>
                                        ))}
                                    </select>
                                    {availableBatches.length === 0 && (
                                        <p className="mt-1.5 text-xs text-amber-600 dark:text-amber-400">
                                            No batches available for this item. Create a batch in Batch Management first.
                                        </p>
                                    )}
                                    {formErrors.batch_id && (
                                        <span className="text-xs text-destructive">{formErrors.batch_id}</span>
                                    )}
                                </div>
                            )}

                            {!isLoadingItemDetails && itemTrackingType !== 'serial' && itemTrackingType !== 'batch' && (
                                <div>
                                    <label className="text-xs font-semibold text-foreground block mb-1.5">
                                        Quantity
                                    </label>
                                    <input
                                        type="number"
                                        min="1"
                                        value={formData.quantity}
                                        onChange={(e) => setFormData({ ...formData, quantity: e.target.value })}
                                        className="w-full rounded-md border border-input bg-background px-3 py-2 text-sm focus:border-primary focus:outline-none"
                                        placeholder="Enter quantity"
                                    />
                                    {formErrors.quantity && (
                                        <span className="text-xs text-destructive">{formErrors.quantity}</span>
                                    )}
                                </div>
                            )}

                            <div>
                                <label className="text-xs font-semibold text-foreground block mb-1.5">
                                    Condition <span className="text-destructive">*</span>
                                </label>
                                <select
                                    value={formData.condition}
                                    onChange={(e) => setFormData({ ...formData, condition: e.target.value })}
                                    className="w-full rounded-md border border-input bg-background px-3 py-2 text-sm focus:border-primary focus:outline-none"
                                    required
                                >
                                    <option value="new">New</option>
                                    <option value="good">Good</option>
                                    <option value="fair">Fair</option>
                                    <option value="damaged">Damaged</option>
                                    <option value="unusable">Unusable</option>
                                </select>
                            </div>

                            <div className="col-span-2">
                                <label className="text-xs font-semibold text-foreground block mb-1.5">
                                    Specifications
                                </label>
                                <textarea
                                    value={formData.specifications}
                                    onChange={(e) => setFormData({ ...formData, specifications: e.target.value })}
                                    className="w-full rounded-md border border-input bg-background px-3 py-2 text-sm focus:border-primary focus:outline-none"
                                    rows={3}
                                    placeholder="Technical specifications, features, etc."
                                />
                            </div>

                            <div className="col-span-2">
                                <label className="text-xs font-semibold text-foreground block mb-1.5">Notes</label>
                                <textarea
                                    value={formData.notes}
                                    onChange={(e) => setFormData({ ...formData, notes: e.target.value })}
                                    className="w-full rounded-md border border-input bg-background px-3 py-2 text-sm focus:border-primary focus:outline-none"
                                    rows={2}
                                    placeholder="Additional notes..."
                                />
                            </div>

                            <div className="col-span-2">
                                <label className="text-xs font-semibold text-foreground block mb-1.5">
                                    Asset Image
                                </label>
                                <input
                                    type="file"
                                    accept="image/jpeg,image/png,image/jpg,image/webp,image/gif"
                                    onChange={handleImageChange}
                                    className="w-full text-sm"
                                />
                                {imagePreview && (
                                    <div className="mt-2 relative inline-block">
                                        <img
                                            src={imagePreview}
                                            alt="Preview"
                                            className="size-24 object-cover rounded border"
                                        />
                                        <button
                                            type="button"
                                            onClick={removeImage}
                                            className="absolute -top-2 -right-2 size-6 rounded-full bg-destructive text-white flex items-center justify-center"
                                        >
                                            <X className="size-4" />
                                        </button>
                                    </div>
                                )}
                            </div>

                            <div className="col-span-2">
                                <label className="text-xs font-semibold text-foreground block mb-1.5">
                                    Asset Document / Invoice / Warranty (Optional)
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
                                        <p className="font-medium text-foreground">Invoice, receipt, or warranty document</p>
                                        <p className="text-[11px]">PDF, DOCX, XLSX up to 10MB.</p>
                                    </div>
                                </div>
                                {formErrors.document && <p className="text-xs text-destructive mt-1">{formErrors.document}</p>}
                            </div>
                        </div>

                        <DialogFooter>
                            <Button
                                type="button"
                                variant="outline"
                                onClick={() => setIsCreateOpen(false)}
                                disabled={isSubmitting}
                            >
                                Cancel
                            </Button>
                            <Button
                                type="submit"
                                disabled={isSubmitting}
                                className="bg-[#0057C6] hover:bg-[#0046A0] text-white"
                            >
                                {isSubmitting ? 'Creating...' : 'Create Asset'}
                            </Button>
                        </DialogFooter>
                    </form>
                </DialogContent>
            </Dialog>

            {/* View Asset Details Modal */}
            <Dialog open={isViewOpen} onOpenChange={setIsViewOpen}>
                <DialogContent className="sm:max-w-4xl max-h-[90vh] overflow-y-auto">
                    <DialogHeader>
                        <DialogTitle className="flex items-center gap-2">
                            <Eye className="size-5 text-[#0057C6]" />
                            Asset Details
                        </DialogTitle>
                        <DialogDescription>
                            Complete asset information, assignment history, and status tracking.
                        </DialogDescription>
                    </DialogHeader>

                    {viewAsset && (
                        <div className="space-y-4">
                            {/* Tabs */}
                            <div className="flex gap-2 border-b border-border">
                                <button
                                    onClick={() => setActiveTab('info')}
                                    className={`px-4 py-2 text-sm font-medium transition-colors ${
                                        activeTab === 'info'
                                            ? 'text-[#0057C6] border-b-2 border-[#0057C6]'
                                            : 'text-muted-foreground hover:text-foreground'
                                    }`}
                                >
                                    Information
                                </button>
                                <button
                                    onClick={() => setActiveTab('assignments')}
                                    className={`px-4 py-2 text-sm font-medium transition-colors ${
                                        activeTab === 'assignments'
                                            ? 'text-[#0057C6] border-b-2 border-[#0057C6]'
                                            : 'text-muted-foreground hover:text-foreground'
                                    }`}
                                >
                                    Assignments ({viewAsset.assignments?.length || 0})
                                </button>
                                <button
                                    onClick={() => setActiveTab('history')}
                                    className={`px-4 py-2 text-sm font-medium transition-colors ${
                                        activeTab === 'history'
                                            ? 'text-[#0057C6] border-b-2 border-[#0057C6]'
                                            : 'text-muted-foreground hover:text-foreground'
                                    }`}
                                >
                                    Status History
                                </button>
                            </div>

                            {/* Tab Content */}
                            {activeTab === 'info' && (
                                <div className="space-y-4">
                                    <div className="flex items-start gap-4">
                                        {viewAsset.image_path ? (
                                            <img
                                                src={`/storage/${viewAsset.image_path}`}
                                                alt={viewAsset.asset_tag}
                                                className="size-24 rounded-lg object-cover border"
                                            />
                                        ) : (
                                            <div className="size-24 rounded-lg bg-muted flex items-center justify-center">
                                                <Server className="size-10 text-muted-foreground" />
                                            </div>
                                        )}
                                        <div className="flex-1">
                                            <h3 className="font-semibold text-lg font-mono">{viewAsset.asset_tag}</h3>
                                            <p className="text-sm text-muted-foreground">{viewAsset.item?.name}</p>
                                            <p className="text-xs text-muted-foreground">
                                                SKU: {viewAsset.item?.sku || '—'}
                                            </p>
                                        </div>
                                    </div>

                                    <div className="grid grid-cols-2 gap-4 pt-2">
                                        <div>
                                            <span className="text-xs font-medium text-muted-foreground block mb-1">
                                                Brand
                                            </span>
                                            <span className="text-sm">{viewAsset.brand || '—'}</span>
                                        </div>
                                        <div>
                                            <span className="text-xs font-medium text-muted-foreground block mb-1">
                                                Model
                                            </span>
                                            <span className="text-sm">{viewAsset.model || '—'}</span>
                                        </div>
                                        <div>
                                            <span className="text-xs font-medium text-muted-foreground block mb-1">
                                                Manufacturer
                                            </span>
                                            <span className="text-sm">{viewAsset.manufacturer || '—'}</span>
                                        </div>
                                        <div>
                                            <span className="text-xs font-medium text-muted-foreground block mb-1">
                                                Status
                                            </span>
                                            <span className="text-sm capitalize">
                                                {String(viewAsset.status).replace(/_/g, ' ')}
                                            </span>
                                        </div>
                                        <div>
                                            <span className="text-xs font-medium text-muted-foreground block mb-1">
                                                Condition
                                            </span>
                                            <span className="text-sm capitalize">{viewAsset.condition}</span>
                                        </div>
                                        <div>
                                            <span className="text-xs font-medium text-muted-foreground block mb-1">
                                                Warehouse
                                            </span>
                                            <span className="text-sm">{viewAsset.warehouse?.name || '—'}</span>
                                        </div>
                                        <div>
                                            <span className="text-xs font-medium text-muted-foreground block mb-1">
                                                Purchase Date
                                            </span>
                                            <span className="text-sm">{viewAsset.purchase_date || '—'}</span>
                                        </div>
                                        <div>
                                            <span className="text-xs font-medium text-muted-foreground block mb-1">
                                                Purchase Cost
                                            </span>
                                            <span className="text-sm font-mono">
                                                {viewAsset.purchase_cost ? `$${viewAsset.purchase_cost}` : '—'}
                                            </span>
                                        </div>
                                        {viewAsset.specifications && (
                                            <div className="col-span-2">
                                                <span className="text-xs font-medium text-muted-foreground block mb-1">
                                                    Specifications
                                                </span>
                                                <p className="text-sm whitespace-pre-wrap">
                                                    {viewAsset.specifications}
                                                </p>
                                            </div>
                                        )}
                                        {viewAsset.notes && (
                                            <div className="col-span-2">
                                                <span className="text-xs font-medium text-muted-foreground block mb-1">
                                                    Notes
                                                </span>
                                                <p className="text-sm whitespace-pre-wrap">{viewAsset.notes}</p>
                                            </div>
                                        )}
                                        {(viewAsset.document_url || viewAsset.document_path) && (
                                            <div className="col-span-2 p-3 rounded-lg border border-border bg-muted/20 text-xs flex items-center justify-between gap-3">
                                                <div className="flex items-center gap-2.5 min-w-0">
                                                    <div className="size-8 rounded bg-blue-50 dark:bg-blue-950/50 border border-blue-200 dark:border-blue-800 text-[#0057C6] flex items-center justify-center shrink-0">
                                                        <FileText className="size-4" />
                                                    </div>
                                                    <div className="min-w-0">
                                                        <span className="text-muted-foreground block text-[11px] font-semibold">Attached Document</span>
                                                        <span className="font-medium text-foreground truncate block">
                                                            {viewAsset.document_name || 'Asset Document / Invoice'}
                                                        </span>
                                                    </div>
                                                </div>
                                                <a
                                                    href={viewAsset.document_url || `/storage/${viewAsset.document_path}`}
                                                    target="_blank"
                                                    rel="noreferrer"
                                                    download={viewAsset.document_name || undefined}
                                                    className="inline-flex items-center gap-1.5 px-3 py-1.5 rounded-md text-xs font-semibold bg-[#0057C6] hover:bg-[#0046A0] text-white shrink-0 shadow-xs transition"
                                                >
                                                    <Download className="size-3.5" />
                                                    Download
                                                </a>
                                            </div>
                                        )}
                                    </div>
                                </div>
                            )}

                            {activeTab === 'assignments' && (
                                <div className="space-y-3">
                                    {viewAsset.assignments && viewAsset.assignments.length > 0 ? (
                                        viewAsset.assignments.map((assignment) => (
                                            <div
                                                key={assignment.id}
                                                className="p-3 rounded-lg border border-border bg-muted/20"
                                            >
                                                <div className="flex items-center justify-between">
                                                    <div>
                                                        <span className="text-sm font-medium">
                                                            {assignment.employee?.name || 'Unknown Employee'}
                                                        </span>
                                                        <p className="text-xs text-muted-foreground">
                                                            Assigned: {assignment.assigned_at}
                                                        </p>
                                                    </div>
                                                    <div>
                                                        {assignment.returned_at ? (
                                                            <span className="text-xs px-2 py-1 rounded bg-slate-100 dark:bg-slate-800 text-slate-700 dark:text-slate-300">
                                                                Returned: {assignment.returned_at}
                                                            </span>
                                                        ) : (
                                                            <span className="text-xs px-2 py-1 rounded bg-emerald-100 dark:bg-emerald-900/30 text-emerald-700 dark:text-emerald-400">
                                                                Active
                                                            </span>
                                                        )}
                                                    </div>
                                                </div>
                                            </div>
                                        ))
                                    ) : (
                                        <p className="text-sm text-muted-foreground text-center py-8">
                                            No assignment history available
                                        </p>
                                    )}
                                </div>
                            )}

                            {activeTab === 'history' && (
                                <div className="space-y-3">
                                    {viewAsset.status_history && viewAsset.status_history.length > 0 ? (
                                        viewAsset.status_history.map((history) => (
                                            <div
                                                key={history.id}
                                                className="p-3 rounded-lg border border-border bg-muted/20"
                                            >
                                                <div className="flex items-start justify-between">
                                                    <div className="flex-1">
                                                        <div className="text-sm">
                                                            {history.from_status && (
                                                                <span className="capitalize">
                                                                    {history.from_status.replace(/_/g, ' ')}
                                                                </span>
                                                            )}
                                                            {history.from_status && ' → '}
                                                            <span className="capitalize font-medium">
                                                                {history.to_status.replace(/_/g, ' ')}
                                                            </span>
                                                        </div>
                                                        <p className="text-xs text-muted-foreground mt-1">
                                                            {history.changed_at} by {history.changer?.name || 'System'}
                                                        </p>
                                                        {history.notes && (
                                                            <p className="text-xs text-muted-foreground mt-1">
                                                                {history.notes}
                                                            </p>
                                                        )}
                                                    </div>
                                                </div>
                                            </div>
                                        ))
                                    ) : (
                                        <p className="text-sm text-muted-foreground text-center py-8">
                                            No status history available
                                        </p>
                                    )}
                                </div>
                            )}
                        </div>
                    )}

                    <DialogFooter>
                        <Button variant="outline" onClick={() => setIsViewOpen(false)}>
                            Close
                        </Button>
                    </DialogFooter>
                </DialogContent>
            </Dialog>

            {/* Edit Asset Modal */}
            <Dialog open={isEditOpen} onOpenChange={setIsEditOpen}>
                <DialogContent className="sm:max-w-2xl max-h-[90vh] overflow-y-auto">
                    <DialogHeader>
                        <DialogTitle className="flex items-center gap-2">
                            <Edit3 className="size-5 text-[#0057C6]" />
                            Edit Asset
                        </DialogTitle>
                        <DialogDescription>Update asset information and specifications.</DialogDescription>
                    </DialogHeader>

                    {editingAsset && (
                        <form onSubmit={handleEditSave} className="space-y-4">
                            <div className="p-3 rounded-lg bg-muted/30 border border-border">
                                <span className="text-xs font-medium text-muted-foreground block">Asset Tag</span>
                                <span className="text-sm font-semibold font-mono">{editingAsset.asset_tag}</span>
                            </div>

                            <div className="grid grid-cols-2 gap-4">
                                <div>
                                    <label className="text-xs font-semibold text-foreground block mb-1.5">
                                        Brand
                                    </label>
                                    <input
                                        type="text"
                                        value={editFormData.brand}
                                        onChange={(e) =>
                                            setEditFormData({ ...editFormData, brand: e.target.value })
                                        }
                                        className="w-full rounded-md border border-input bg-background px-3 py-2 text-sm focus:border-primary focus:outline-none"
                                    />
                                </div>

                                <div>
                                    <label className="text-xs font-semibold text-foreground block mb-1.5">
                                        Model
                                    </label>
                                    <input
                                        type="text"
                                        value={editFormData.model}
                                        onChange={(e) =>
                                            setEditFormData({ ...editFormData, model: e.target.value })
                                        }
                                        className="w-full rounded-md border border-input bg-background px-3 py-2 text-sm focus:border-primary focus:outline-none"
                                    />
                                </div>

                                <div>
                                    <label className="text-xs font-semibold text-foreground block mb-1.5">
                                        Manufacturer
                                    </label>
                                    <input
                                        type="text"
                                        value={editFormData.manufacturer}
                                        onChange={(e) =>
                                            setEditFormData({ ...editFormData, manufacturer: e.target.value })
                                        }
                                        className="w-full rounded-md border border-input bg-background px-3 py-2 text-sm focus:border-primary focus:outline-none"
                                    />
                                </div>

                                <div>
                                    <label className="text-xs font-semibold text-foreground block mb-1.5">
                                        Purchase Date
                                    </label>
                                    <input
                                        type="date"
                                        value={editFormData.purchase_date}
                                        onChange={(e) =>
                                            setEditFormData({ ...editFormData, purchase_date: e.target.value })
                                        }
                                        className="w-full rounded-md border border-input bg-background px-3 py-2 text-sm focus:border-primary focus:outline-none"
                                    />
                                </div>

                                <div>
                                    <label className="text-xs font-semibold text-foreground block mb-1.5">
                                        Purchase Cost
                                    </label>
                                    <input
                                        type="number"
                                        step="0.01"
                                        value={editFormData.purchase_cost}
                                        onChange={(e) =>
                                            setEditFormData({ ...editFormData, purchase_cost: e.target.value })
                                        }
                                        className="w-full rounded-md border border-input bg-background px-3 py-2 text-sm focus:border-primary focus:outline-none"
                                    />
                                </div>

                                <div>
                                    <label className="text-xs font-semibold text-foreground block mb-1.5">
                                        Condition <span className="text-destructive">*</span>
                                    </label>
                                    <select
                                        value={editFormData.condition}
                                        onChange={(e) =>
                                            setEditFormData({ ...editFormData, condition: e.target.value })
                                        }
                                        className="w-full rounded-md border border-input bg-background px-3 py-2 text-sm focus:border-primary focus:outline-none"
                                        required
                                    >
                                        <option value="new">New</option>
                                        <option value="good">Good</option>
                                        <option value="fair">Fair</option>
                                        <option value="damaged">Damaged</option>
                                        <option value="unusable">Unusable</option>
                                    </select>
                                </div>

                                <div>
                                    <label className="text-xs font-semibold text-foreground block mb-1.5">
                                        Warehouse
                                    </label>
                                    <select
                                        value={editFormData.warehouse_id}
                                        onChange={(e) =>
                                            setEditFormData({ ...editFormData, warehouse_id: e.target.value })
                                        }
                                        className="w-full rounded-md border border-input bg-background px-3 py-2 text-sm focus:border-primary focus:outline-none"
                                    >
                                        <option value="">Select warehouse</option>
                                        {warehouses.map((w) => (
                                            <option key={w.id} value={w.id}>
                                                {w.name} ({w.code})
                                            </option>
                                        ))}
                                    </select>
                                </div>

                                <div className="col-span-2">
                                    <label className="text-xs font-semibold text-foreground block mb-1.5">
                                        Specifications
                                    </label>
                                    <textarea
                                        value={editFormData.specifications}
                                        onChange={(e) =>
                                            setEditFormData({ ...editFormData, specifications: e.target.value })
                                        }
                                        className="w-full rounded-md border border-input bg-background px-3 py-2 text-sm focus:border-primary focus:outline-none"
                                        rows={3}
                                    />
                                </div>

                                <div className="col-span-2">
                                    <label className="text-xs font-semibold text-foreground block mb-1.5">
                                        Notes
                                    </label>
                                    <textarea
                                        value={editFormData.notes}
                                        onChange={(e) =>
                                            setEditFormData({ ...editFormData, notes: e.target.value })
                                        }
                                        className="w-full rounded-md border border-input bg-background px-3 py-2 text-sm focus:border-primary focus:outline-none"
                                        rows={2}
                                    />
                                </div>

                                <div className="col-span-2">
                                    <label className="text-xs font-semibold text-foreground block mb-1.5">
                                        Asset Image
                                    </label>
                                    <input
                                        type="file"
                                        accept="image/jpeg,image/png,image/jpg,image/webp,image/gif"
                                        onChange={handleEditImageChange}
                                        className="w-full text-sm"
                                    />
                                    {editImagePreview && (
                                        <div className="mt-2 relative inline-block">
                                            <img
                                                src={editImagePreview}
                                                alt="Preview"
                                                className="size-24 object-cover rounded border"
                                            />
                                            <button
                                                type="button"
                                                onClick={removeEditImage}
                                                className="absolute -top-2 -right-2 size-6 rounded-full bg-destructive text-white flex items-center justify-center"
                                            >
                                                <X className="size-4" />
                                            </button>
                                        </div>
                                    )}
                                </div>

                                <div className="col-span-2">
                                    <label className="text-xs font-semibold text-foreground block mb-1.5">
                                        Asset Document / Invoice / Warranty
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
                                        ) : editingAsset.document_path && !removeEditDocument ? (
                                            <div className="flex items-center gap-2 p-2 rounded-lg border border-border bg-muted/40 text-xs">
                                                <FileText className="size-4 text-[#0057C6] shrink-0" />
                                                <span className="font-medium truncate max-w-[200px]">
                                                    {editingAsset.document_name || 'Attached Document'}
                                                </span>
                                                <a
                                                    href={editingAsset.document_url || `/storage/${editingAsset.document_path}`}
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
                                                <span className="text-xs">Upload Document</span>
                                                <input
                                                    type="file"
                                                    accept=".pdf,.doc,.docx,.xls,.xlsx,.txt,.csv,.zip"
                                                    className="hidden"
                                                    onChange={handleEditDocumentChange}
                                                />
                                            </label>
                                        )}
                                        <div className="text-xs text-muted-foreground leading-tight">
                                            <p className="text-[11px]">PDF, DOCX, XLSX up to 10MB.</p>
                                        </div>
                                    </div>
                                    {editErrors.document && <p className="text-xs text-destructive mt-1">{editErrors.document}</p>}
                                </div>
                            </div>

                            <DialogFooter>
                                <Button
                                    type="button"
                                    variant="outline"
                                    onClick={() => setIsEditOpen(false)}
                                    disabled={isSavingEdit}
                                >
                                    Cancel
                                </Button>
                                <Button
                                    type="submit"
                                    disabled={isSavingEdit}
                                    className="bg-[#0057C6] hover:bg-[#0046A0] text-white"
                                >
                                    {isSavingEdit ? 'Saving...' : 'Save Changes'}
                                </Button>
                            </DialogFooter>
                        </form>
                    )}
                </DialogContent>
            </Dialog>
        </AccessShell>
    );
}
