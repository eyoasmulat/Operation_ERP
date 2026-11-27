import { useState } from 'react';
import { usePage } from '@inertiajs/react';
import { Plus, Building2, RefreshCw, Eye, Edit3, MapPin, Layers, CheckCircle, AlertCircle } from 'lucide-react';
import AccessShell from '@/components/access/access-shell';
import YajraTable, { type YajraColumn } from '@/components/common/yajra-table';
import { Button } from '@/components/shadcn/button';
import {
    Dialog,
    DialogContent,
    DialogDescription,
    DialogFooter,
    DialogHeader,
    DialogTitle,
} from '@/components/shadcn/dialog';

type PageProps = {
    can: {
        manage: boolean;
    };
};

interface LocationItem {
    id: number;
    code: string;
    name: string;
    aisle?: string | null;
    rack?: string | null;
    shelf?: string | null;
    bin?: string | null;
}

interface WarehouseDetails {
    id: number;
    code: string;
    name: string;
    address?: string | null;
    allow_negative_stock: boolean;
    locations_count?: number;
    stock_levels_count?: number;
    locations?: LocationItem[];
}

const columns: YajraColumn[] = [
    { data: 'warehouse_info', title: 'Warehouse & Code' },
    { data: 'locations_count', title: 'Storage Bins / Locations' },
    { data: 'items_count', title: 'Active Stock Items' },
    { data: 'allow_negative_stock', title: 'Negative Stock Policy' },
    { data: 'actions', title: 'Actions', orderable: false, searchable: false, className: 'text-right' },
];

export default function WarehousesIndex() {
    const { can } = usePage<PageProps>().props;
    const [reloadKey, setReloadKey] = useState(0);

    // Create modal state
    const [isCreateOpen, setIsCreateOpen] = useState(false);
    const [isSubmitting, setIsSubmitting] = useState(false);
    const [formData, setFormData] = useState({
        code: '',
        name: '',
        address: '',
        allow_negative_stock: false,
    });
    const [formErrors, setFormErrors] = useState<Record<string, string>>({});

    // View modal state
    const [isViewOpen, setIsViewOpen] = useState(false);
    const [viewWarehouse, setViewWarehouse] = useState<WarehouseDetails | null>(null);
    const [isLoadingView, setIsLoadingView] = useState(false);

    // Edit modal state
    const [isEditOpen, setIsEditOpen] = useState(false);
    const [isEditing, setIsEditing] = useState(false);
    const [editFormData, setEditFormData] = useState({
        code: '',
        name: '',
        address: '',
        allow_negative_stock: false,
    });
    const [editFormErrors, setEditFormErrors] = useState<Record<string, string>>({});

    // Add Location state inside View modal
    const [isAddLocationOpen, setIsAddLocationOpen] = useState(false);
    const [isAddingLocation, setIsAddingLocation] = useState(false);
    const [locationForm, setLocationForm] = useState({
        code: '',
        name: '',
        aisle: '',
        rack: '',
        shelf: '',
        bin: '',
    });
    const [locationErrors, setLocationErrors] = useState<Record<string, string>>({});

    const handleCreateWarehouse = (e: React.FormEvent) => {
        e.preventDefault();
        setIsSubmitting(true);
        setFormErrors({});

        fetch('/inventory/warehouses', {
            method: 'POST',
            headers: {
                'Content-Type': 'application/json',
                Accept: 'application/json',
                'X-Requested-With': 'XMLHttpRequest',
            },
            body: JSON.stringify(formData),
        })
            .then(async (res) => {
                if (!res.ok) {
                    const err = await res.json();
                    throw err;
                }
                return res.json();
            })
            .then(() => {
                setIsCreateOpen(false);
                setFormData({ code: '', name: '', address: '', allow_negative_stock: false });
                setReloadKey((prev) => prev + 1);
            })
            .catch((err) => {
                if (err.errors) {
                    setFormErrors(
                        Object.fromEntries(
                            Object.entries(err.errors).map(([k, v]) => [k, Array.isArray(v) ? v[0] : String(v)])
                        )
                    );
                }
            })
            .finally(() => {
                setIsSubmitting(false);
            });
    };

    const handleAction = (action: string, dataset: DOMStringMap) => {
        const id = dataset.id;
        if (!id) return;

        if (action === 'view') {
            setIsLoadingView(true);
            setIsViewOpen(true);
            fetch(`/inventory/warehouses/${id}`, {
                headers: { Accept: 'application/json', 'X-Requested-With': 'XMLHttpRequest' },
            })
                .then((res) => res.json())
                .then((data) => {
                    setViewWarehouse(data.warehouse || data);
                })
                .catch(() => {
                    alert('Could not load warehouse details.');
                    setIsViewOpen(false);
                })
                .finally(() => {
                    setIsLoadingView(false);
                });
        } else if (action === 'edit') {
            fetch(`/inventory/warehouses/${id}`, {
                headers: { Accept: 'application/json', 'X-Requested-With': 'XMLHttpRequest' },
            })
                .then((res) => res.json())
                .then((data) => {
                    const wh = data.warehouse || data;
                    setViewWarehouse(wh);
                    setEditFormData({
                        code: wh.code || '',
                        name: wh.name || '',
                        address: wh.address || '',
                        allow_negative_stock: Boolean(wh.allow_negative_stock),
                    });
                    setEditFormErrors({});
                    setIsEditOpen(true);
                })
                .catch(() => {
                    alert('Could not load warehouse for editing.');
                });
        }
    };

    const handleUpdateWarehouse = (e: React.FormEvent) => {
        e.preventDefault();
        if (!viewWarehouse) return;

        setIsEditing(true);
        setEditFormErrors({});

        fetch(`/inventory/warehouses/${viewWarehouse.id}`, {
            method: 'PUT',
            headers: {
                'Content-Type': 'application/json',
                Accept: 'application/json',
                'X-Requested-With': 'XMLHttpRequest',
            },
            body: JSON.stringify(editFormData),
        })
            .then(async (res) => {
                if (!res.ok) {
                    const err = await res.json();
                    throw err;
                }
                return res.json();
            })
            .then(() => {
                setIsEditOpen(false);
                setReloadKey((prev) => prev + 1);
            })
            .catch((err) => {
                if (err.errors) {
                    setEditFormErrors(
                        Object.fromEntries(
                            Object.entries(err.errors).map(([k, v]) => [k, Array.isArray(v) ? v[0] : String(v)])
                        )
                    );
                }
            })
            .finally(() => {
                setIsEditing(false);
            });
    };

    const handleAddLocation = (e: React.FormEvent) => {
        e.preventDefault();
        if (!viewWarehouse) return;

        setIsAddingLocation(true);
        setLocationErrors({});

        fetch(`/inventory/warehouses/${viewWarehouse.id}/locations`, {
            method: 'POST',
            headers: {
                'Content-Type': 'application/json',
                Accept: 'application/json',
                'X-Requested-With': 'XMLHttpRequest',
            },
            body: JSON.stringify(locationForm),
        })
            .then(async (res) => {
                if (!res.ok) {
                    const err = await res.json();
                    throw err;
                }
                return res.json();
            })
            .then((data) => {
                if (data.location && viewWarehouse) {
                    setViewWarehouse({
                        ...viewWarehouse,
                        locations: [...(viewWarehouse.locations || []), data.location],
                        locations_count: (viewWarehouse.locations_count || 0) + 1,
                    });
                }
                setLocationForm({ code: '', name: '', aisle: '', rack: '', shelf: '', bin: '' });
                setIsAddLocationOpen(false);
                setReloadKey((prev) => prev + 1);
            })
            .catch((err) => {
                if (err.errors) {
                    setLocationErrors(
                        Object.fromEntries(
                            Object.entries(err.errors).map(([k, v]) => [k, Array.isArray(v) ? v[0] : String(v)])
                        )
                    );
                }
            })
            .finally(() => {
                setIsAddingLocation(false);
            });
    };

    return (
        <AccessShell
            title="Warehouses & Storage Locations"
            description="Manage physical warehouses, fulfillment branches, interior aisles, racks, shelves, and storage policies."
            breadcrumbs={[{ label: 'Inventory' }, { label: 'Warehouses' }]}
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
                            onClick={() => setIsCreateOpen(true)}
                            className="gap-1.5 bg-[#0057C6] hover:bg-[#0046A0] text-white"
                        >
                            <Plus className="size-4" />
                            Add Warehouse
                        </Button>
                    )}
                </div>
            }
        >
            <div className="space-y-4">
                <YajraTable
                    ajaxUrl="/inventory/warehouses/data"
                    columns={columns}
                    order={[0, 'asc']}
                    pageLength={20}
                    reloadKey={reloadKey}
                    onAction={handleAction}
                    searchPlaceholder="Search warehouses by name or code..."
                />
            </div>

            {/* View Warehouse Details Modal */}
            <Dialog open={isViewOpen} onOpenChange={setIsViewOpen}>
                <DialogContent className="sm:max-w-lg max-h-[90vh] overflow-y-auto">
                    <DialogHeader>
                        <DialogTitle className="flex items-center gap-2 text-base">
                            <Building2 className="size-5 text-[#0057C6]" />
                            Warehouse Details
                        </DialogTitle>
                        <DialogDescription>
                            Overview of storage facilities, policies, and internal bin locations.
                        </DialogDescription>
                    </DialogHeader>

                    {isLoadingView ? (
                        <div className="py-8 text-center text-sm text-muted-foreground">Loading details...</div>
                    ) : viewWarehouse ? (
                        <div className="space-y-4 py-2">
                            {/* Summary Card */}
                            <div className="rounded-lg border bg-muted/30 p-3 space-y-2">
                                <div className="flex items-start justify-between">
                                    <div>
                                        <h4 className="font-semibold text-foreground text-sm">{viewWarehouse.name}</h4>
                                        <span className="text-xs font-mono text-muted-foreground">{viewWarehouse.code}</span>
                                    </div>
                                    <span
                                        className={`inline-flex items-center px-2 py-0.5 rounded text-xs font-medium ${viewWarehouse.allow_negative_stock
                                            ? 'bg-amber-100 text-amber-800 dark:bg-amber-950 dark:text-amber-300'
                                            : 'bg-emerald-100 text-emerald-800 dark:bg-emerald-950 dark:text-emerald-300'
                                            }`}
                                    >
                                        {viewWarehouse.allow_negative_stock ? 'Negative Stock Allowed' : 'Negative Stock Disallowed'}
                                    </span>
                                </div>
                                {viewWarehouse.address && (
                                    <div className="flex items-center gap-1.5 text-xs text-muted-foreground pt-1">
                                        <MapPin className="size-3.5 shrink-0 text-muted-foreground" />
                                        <span>{viewWarehouse.address}</span>
                                    </div>
                                )}
                                <div className="grid grid-cols-2 gap-2 pt-2 border-t text-xs">
                                    <div>
                                        <span className="text-muted-foreground">Storage Bins: </span>
                                        <span className="font-semibold">{viewWarehouse.locations?.length ?? viewWarehouse.locations_count ?? 0}</span>
                                    </div>
                                    <div>
                                        <span className="text-muted-foreground">Stock Items: </span>
                                        <span className="font-semibold">{viewWarehouse.stock_levels_count ?? 0}</span>
                                    </div>
                                </div>
                            </div>

                            {/* Storage Locations / Bins Section */}
                            <div className="space-y-2">
                                <div className="flex items-center justify-between">
                                    <h5 className="text-xs font-bold uppercase tracking-wider text-muted-foreground flex items-center gap-1.5">
                                        <Layers className="size-3.5" />
                                        Storage Bins & Locations ({viewWarehouse.locations?.length || 0})
                                    </h5>
                                    {can.manage && (
                                        <Button
                                            type="button"
                                            size="sm"
                                            variant="outline"
                                            onClick={() => setIsAddLocationOpen(!isAddLocationOpen)}
                                            className="h-7 text-xs gap-1"
                                        >
                                            <Plus className="size-3" />
                                            {isAddLocationOpen ? 'Cancel' : 'Add Location'}
                                        </Button>
                                    )}
                                </div>

                                {/* Add Location Form (Inline) */}
                                {isAddLocationOpen && (
                                    <form onSubmit={handleAddLocation} className="rounded-md border p-3 bg-muted/20 space-y-3">
                                        <div className="grid grid-cols-2 gap-2">
                                            <div>
                                                <label className="text-[11px] font-semibold">Location Code *</label>
                                                <input
                                                    type="text"
                                                    required
                                                    placeholder="e.g. LOC-A1"
                                                    value={locationForm.code}
                                                    onChange={(e) => setLocationForm({ ...locationForm, code: e.target.value })}
                                                    className="w-full text-xs rounded border px-2 py-1 bg-background font-mono"
                                                />
                                                {locationErrors.code && <p className="text-[10px] text-destructive">{locationErrors.code}</p>}
                                            </div>
                                            <div>
                                                <label className="text-[11px] font-semibold">Location Name *</label>
                                                <input
                                                    type="text"
                                                    required
                                                    placeholder="e.g. Aisle 1 Rack B"
                                                    value={locationForm.name}
                                                    onChange={(e) => setLocationForm({ ...locationForm, name: e.target.value })}
                                                    className="w-full text-xs rounded border px-2 py-1 bg-background"
                                                />
                                                {locationErrors.name && <p className="text-[10px] text-destructive">{locationErrors.name}</p>}
                                            </div>
                                        </div>
                                        <div className="grid grid-cols-4 gap-1.5">
                                            <div>
                                                <label className="text-[10px] text-muted-foreground">Aisle</label>
                                                <input
                                                    type="text"
                                                    placeholder="A1"
                                                    value={locationForm.aisle}
                                                    onChange={(e) => setLocationForm({ ...locationForm, aisle: e.target.value })}
                                                    className="w-full text-xs rounded border px-1.5 py-1 bg-background"
                                                />
                                            </div>
                                            <div>
                                                <label className="text-[10px] text-muted-foreground">Rack</label>
                                                <input
                                                    type="text"
                                                    placeholder="R02"
                                                    value={locationForm.rack}
                                                    onChange={(e) => setLocationForm({ ...locationForm, rack: e.target.value })}
                                                    className="w-full text-xs rounded border px-1.5 py-1 bg-background"
                                                />
                                            </div>
                                            <div>
                                                <label className="text-[10px] text-muted-foreground">Shelf</label>
                                                <input
                                                    type="text"
                                                    placeholder="S03"
                                                    value={locationForm.shelf}
                                                    onChange={(e) => setLocationForm({ ...locationForm, shelf: e.target.value })}
                                                    className="w-full text-xs rounded border px-1.5 py-1 bg-background"
                                                />
                                            </div>
                                            <div>
                                                <label className="text-[10px] text-muted-foreground">Bin</label>
                                                <input
                                                    type="text"
                                                    placeholder="B04"
                                                    value={locationForm.bin}
                                                    onChange={(e) => setLocationForm({ ...locationForm, bin: e.target.value })}
                                                    className="w-full text-xs rounded border px-1.5 py-1 bg-background"
                                                />
                                            </div>
                                        </div>
                                        <div className="flex justify-end gap-2 pt-1">
                                            <Button
                                                type="submit"
                                                size="sm"
                                                disabled={isAddingLocation}
                                                className="h-7 text-xs bg-[#0057C6] hover:bg-[#0046A0] text-white"
                                            >
                                                {isAddingLocation ? 'Saving...' : 'Save Bin'}
                                            </Button>
                                        </div>
                                    </form>
                                )}

                                {/* Locations Table / List */}
                                {viewWarehouse.locations && viewWarehouse.locations.length > 0 ? (
                                    <div className="rounded border overflow-hidden max-h-48 overflow-y-auto">
                                        <table className="w-full text-left text-xs">
                                            <thead className="bg-muted text-muted-foreground uppercase text-[10px]">
                                                <tr>
                                                    <th className="px-2 py-1.5">Code</th>
                                                    <th className="px-2 py-1.5">Name</th>
                                                    <th className="px-2 py-1.5">Aisle / Rack / Shelf / Bin</th>
                                                </tr>
                                            </thead>
                                            <tbody className="divide-y">
                                                {viewWarehouse.locations.map((loc) => (
                                                    <tr key={loc.id} className="hover:bg-muted/40">
                                                        <td className="px-2 py-1.5 font-mono font-medium">{loc.code}</td>
                                                        <td className="px-2 py-1.5 text-foreground">{loc.name}</td>
                                                        <td className="px-2 py-1.5 text-muted-foreground">
                                                            {[loc.aisle, loc.rack, loc.shelf, loc.bin].filter(Boolean).join(' - ') || '—'}
                                                        </td>
                                                    </tr>
                                                ))}
                                            </tbody>
                                        </table>
                                    </div>
                                ) : (
                                    <p className="text-xs text-muted-foreground italic py-2">
                                        No specific interior bin locations configured yet.
                                    </p>
                                )}
                            </div>

                            <DialogFooter className="pt-2">
                                {can.manage && (
                                    <Button
                                        type="button"
                                        variant="outline"
                                        onClick={() => {
                                            setIsViewOpen(false);
                                            setEditFormData({
                                                code: viewWarehouse.code,
                                                name: viewWarehouse.name,
                                                address: viewWarehouse.address || '',
                                                allow_negative_stock: Boolean(viewWarehouse.allow_negative_stock),
                                            });
                                            setIsEditOpen(true);
                                        }}
                                        className="gap-1.5 text-xs"
                                    >
                                        <Edit3 className="size-3.5" />
                                        Edit Warehouse
                                    </Button>
                                )}
                                <Button type="button" onClick={() => setIsViewOpen(false)} className="text-xs">
                                    Close
                                </Button>
                            </DialogFooter>
                        </div>
                    ) : null}
                </DialogContent>
            </Dialog>

            {/* Edit Warehouse Modal */}
            <Dialog open={isEditOpen} onOpenChange={setIsEditOpen}>
                <DialogContent className="sm:max-w-md max-h-[90vh] overflow-y-auto">
                    <DialogHeader>
                        <DialogTitle className="flex items-center gap-2 text-base">
                            <Edit3 className="size-5 text-[#0057C6]" />
                            Edit Warehouse
                        </DialogTitle>
                        <DialogDescription>
                            Update warehouse facility code, name, and negative stock policy.
                        </DialogDescription>
                    </DialogHeader>

                    <form onSubmit={handleUpdateWarehouse} className="space-y-4 py-2">
                        <div className="grid grid-cols-2 gap-4">
                            <div className="space-y-1">
                                <label className="text-xs font-semibold text-foreground">
                                    Warehouse Code <span className="text-destructive">*</span>
                                </label>
                                <input
                                    type="text"
                                    required
                                    value={editFormData.code}
                                    onChange={(e) => setEditFormData({ ...editFormData, code: e.target.value })}
                                    className="w-full rounded-md border border-input bg-background px-3 py-1.5 text-sm font-mono focus:border-primary focus:outline-none"
                                />
                                {editFormErrors.code && <p className="text-xs text-destructive">{editFormErrors.code}</p>}
                            </div>

                            <div className="space-y-1">
                                <label className="text-xs font-semibold text-foreground">Negative Stock Policy</label>
                                <div className="flex items-center gap-2 pt-2">
                                    <input
                                        type="checkbox"
                                        id="edit_allow_negative"
                                        checked={editFormData.allow_negative_stock}
                                        onChange={(e) =>
                                            setEditFormData({ ...editFormData, allow_negative_stock: e.target.checked })
                                        }
                                        className="rounded border-input text-primary focus:ring-primary"
                                    />
                                    <label htmlFor="edit_allow_negative" className="text-xs text-foreground cursor-pointer">
                                        Allow Negative
                                    </label>
                                </div>
                            </div>
                        </div>

                        <div className="space-y-1">
                            <label className="text-xs font-semibold text-foreground">
                                Warehouse Name <span className="text-destructive">*</span>
                            </label>
                            <input
                                type="text"
                                required
                                value={editFormData.name}
                                onChange={(e) => setEditFormData({ ...editFormData, name: e.target.value })}
                                className="w-full rounded-md border border-input bg-background px-3 py-1.5 text-sm focus:border-primary focus:outline-none"
                            />
                            {editFormErrors.name && <p className="text-xs text-destructive">{editFormErrors.name}</p>}
                        </div>

                        <div className="space-y-1">
                            <label className="text-xs font-semibold text-foreground">Physical Address</label>
                            <input
                                type="text"
                                placeholder="e.g. Addis Ababa, Bole Sub-city"
                                value={editFormData.address}
                                onChange={(e) => setEditFormData({ ...editFormData, address: e.target.value })}
                                className="w-full rounded-md border border-input bg-background px-3 py-1.5 text-sm focus:border-primary focus:outline-none"
                            />
                            {editFormErrors.address && <p className="text-xs text-destructive">{editFormErrors.address}</p>}
                        </div>

                        <DialogFooter className="pt-2">
                            <Button type="button" variant="outline" onClick={() => setIsEditOpen(false)}>
                                Cancel
                            </Button>
                            <Button
                                type="submit"
                                disabled={isEditing}
                                className="bg-[#0057C6] hover:bg-[#0046A0] text-white"
                            >
                                {isEditing ? 'Saving...' : 'Update Warehouse'}
                            </Button>
                        </DialogFooter>
                    </form>
                </DialogContent>
            </Dialog>

            {/* Create Warehouse Modal */}
            <Dialog open={isCreateOpen} onOpenChange={setIsCreateOpen}>
                <DialogContent className="sm:max-w-md max-h-[90vh] overflow-y-auto">
                    <DialogHeader>
                        <DialogTitle className="flex items-center gap-2 text-base">
                            <Building2 className="size-5 text-[#0057C6]" />
                            Create Warehouse
                        </DialogTitle>
                        <DialogDescription>
                            Configure a physical storage facility with its negative stock and fulfillment rules.
                        </DialogDescription>
                    </DialogHeader>

                    <form onSubmit={handleCreateWarehouse} className="space-y-4 py-2">
                        <div className="grid grid-cols-2 gap-4">
                            <div className="space-y-1">
                                <label className="text-xs font-semibold text-foreground">
                                    Warehouse Code <span className="text-destructive">*</span>
                                </label>
                                <input
                                    type="text"
                                    required
                                    placeholder="e.g. WH-BOLE"
                                    value={formData.code}
                                    onChange={(e) => setFormData({ ...formData, code: e.target.value })}
                                    className="w-full rounded-md border border-input bg-background px-3 py-1.5 text-sm font-mono focus:border-primary focus:outline-none"
                                />
                                {formErrors.code && <p className="text-xs text-destructive">{formErrors.code}</p>}
                            </div>

                            <div className="space-y-1">
                                <label className="text-xs font-semibold text-foreground">Negative Stock Policy</label>
                                <div className="flex items-center gap-2 pt-2">
                                    <input
                                        type="checkbox"
                                        id="allow_negative"
                                        checked={formData.allow_negative_stock}
                                        onChange={(e) =>
                                            setFormData({ ...formData, allow_negative_stock: e.target.checked })
                                        }
                                        className="rounded border-input text-primary focus:ring-primary"
                                    />
                                    <label htmlFor="allow_negative" className="text-xs text-foreground cursor-pointer">
                                        Allow Negative
                                    </label>
                                </div>
                            </div>
                        </div>

                        <div className="space-y-1">
                            <label className="text-xs font-semibold text-foreground">
                                Warehouse Name <span className="text-destructive">*</span>
                            </label>
                            <input
                                type="text"
                                required
                                placeholder="e.g. Bole Regional Distribution Center"
                                value={formData.name}
                                onChange={(e) => setFormData({ ...formData, name: e.target.value })}
                                className="w-full rounded-md border border-input bg-background px-3 py-1.5 text-sm focus:border-primary focus:outline-none"
                            />
                            {formErrors.name && <p className="text-xs text-destructive">{formErrors.name}</p>}
                        </div>

                        <div className="space-y-1">
                            <label className="text-xs font-semibold text-foreground">Physical Address</label>
                            <input
                                type="text"
                                placeholder="e.g. Addis Ababa, Bole Sub-city, Woreda 03"
                                value={formData.address}
                                onChange={(e) => setFormData({ ...formData, address: e.target.value })}
                                className="w-full rounded-md border border-input bg-background px-3 py-1.5 text-sm focus:border-primary focus:outline-none"
                            />
                        </div>

                        <DialogFooter className="pt-2">
                            <Button type="button" variant="outline" onClick={() => setIsCreateOpen(false)}>
                                Cancel
                            </Button>
                            <Button
                                type="submit"
                                disabled={isSubmitting}
                                className="bg-[#0057C6] hover:bg-[#0046A0] text-white"
                            >
                                {isSubmitting ? 'Saving...' : 'Create Warehouse'}
                            </Button>
                        </DialogFooter>
                    </form>
                </DialogContent>
            </Dialog>
        </AccessShell>
    );
}
