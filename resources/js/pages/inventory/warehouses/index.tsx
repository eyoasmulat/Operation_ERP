import { useState } from 'react';
import { usePage } from '@inertiajs/react';
import { Plus, Building2, RefreshCw } from 'lucide-react';
import AccessShell from '@/components/access/access-shell';
import ModuleSubnav from '@/components/common/module-subnav';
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

const columns: YajraColumn[] = [
    { data: 'warehouse_info', title: 'Warehouse & Code' },
    { data: 'locations_count', title: 'Storage Bins / Locations' },
    { data: 'items_count', title: 'Active Stock Items' },
    { data: 'allow_negative_stock', title: 'Negative Stock Policy' },
];

export default function WarehousesIndex() {
    const { can } = usePage<PageProps>().props;
    const [reloadKey, setReloadKey] = useState(0);
    const [isCreateOpen, setIsCreateOpen] = useState(false);
    const [isSubmitting, setIsSubmitting] = useState(false);

    // Form state
    const [formData, setFormData] = useState({
        code: '',
        name: '',
        address: '',
        allow_negative_stock: false,
    });
    const [formErrors, setFormErrors] = useState<Record<string, string>>({});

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
            <ModuleSubnav module="inventory" />

            <div className="space-y-4">
                <YajraTable
                    ajaxUrl="/inventory/warehouses/data"
                    columns={columns}
                    order={[0, 'asc']}
                    pageLength={20}
                    reloadKey={reloadKey}
                    searchPlaceholder="Search warehouses by name or code..."
                />
            </div>

            {/* Create Warehouse Modal */}
            <Dialog open={isCreateOpen} onOpenChange={setIsCreateOpen}>
                <DialogContent className="sm:max-w-[500px]">
                    <DialogHeader>
                        <DialogTitle className="flex items-center gap-2">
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
                                        Allow Negative Stock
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
