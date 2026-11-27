import React, { useState } from 'react';
import { Head, usePage } from '@inertiajs/react';
import { Layers, Plus, RefreshCw, CheckCircle2, AlertCircle } from 'lucide-react';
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

type PageProps = {
    stats?: Stat[];
    can: {
        manage: boolean;
    };
};

const columns: YajraColumn[] = [
    { data: 'type_info', title: 'Item Type & Code' },
    { data: 'items_count_badge', title: 'Items Linked', orderable: false, searchable: false },
    { data: 'description_col', title: 'Description', orderable: false, searchable: false },
    { data: 'is_active', title: 'Status', orderable: false, searchable: false },
    { data: 'actions', title: 'Actions', orderable: false, searchable: false, className: 'text-right' },
];

export default function InventoryItemTypesIndex() {
    const { stats, can } = usePage<PageProps>().props;

    const [reloadKey, setReloadKey] = useState(0);
    const [statusMessage, setStatusMessage] = useState<string | null>(null);
    const [errorMessage, setErrorMessage] = useState<string | null>(null);

    // Modal state
    const [isModalOpen, setIsModalOpen] = useState(false);
    const [editingId, setEditingId] = useState<number | null>(null);
    const [formData, setFormData] = useState({
        name: '',
        code: '',
        description: '',
        is_active: true,
    });
    const [formErrors, setFormErrors] = useState<Record<string, string>>({});
    const [isSaving, setIsSaving] = useState(false);

    const openCreateModal = () => {
        setEditingId(null);
        setFormData({
            name: '',
            code: '',
            description: '',
            is_active: true,
        });
        setFormErrors({});
        setIsModalOpen(true);
    };

    const handleAction = (action: string, dataset: DOMStringMap) => {
        if (action === 'edit') {
            setEditingId(Number(dataset.id));
            setFormData({
                name: dataset.name ?? '',
                code: dataset.code ?? '',
                description: dataset.description ?? '',
                is_active: dataset.active === '1',
            });
            setFormErrors({});
            setIsModalOpen(true);
        } else if (action === 'delete') {
            const id = dataset.id;
            const name = dataset.name ?? 'this item type';
            if (!id || !confirm(`Are you sure you want to delete item type [${name}]?`)) {
                return;
            }

            const csrfToken = document.querySelector('meta[name="csrf-token"]')?.getAttribute('content') || '';
            setStatusMessage(null);
            setErrorMessage(null);

            fetch(`/inventory/item-types/${id}`, {
                method: 'DELETE',
                headers: {
                    Accept: 'application/json',
                    'X-CSRF-TOKEN': csrfToken,
                },
            })
                .then(async (res) => {
                    const data = await res.json();
                    if (!res.ok) {
                        throw new Error(data.message || 'Failed to delete item type');
                    }
                    return data;
                })
                .then((data) => {
                    setStatusMessage(data.message || `Item type [${name}] deleted.`);
                    setReloadKey((prev) => prev + 1);
                })
                .catch((err) => {
                    setErrorMessage(err.message || 'Failed to delete item type');
                });
        }
    };

    const handleSubmit = (e: React.FormEvent) => {
        e.preventDefault();
        setIsSaving(true);
        setFormErrors({});
        setStatusMessage(null);
        setErrorMessage(null);

        const csrfToken = document.querySelector('meta[name="csrf-token"]')?.getAttribute('content') || '';
        const url = editingId ? `/inventory/item-types/${editingId}` : '/inventory/item-types';
        const method = editingId ? 'PUT' : 'POST';

        fetch(url, {
            method,
            headers: {
                'Content-Type': 'application/json',
                Accept: 'application/json',
                'X-CSRF-TOKEN': csrfToken,
            },
            body: JSON.stringify(formData),
        })
            .then(async (res) => {
                const data = await res.json();
                if (!res.ok) {
                    if (data.errors) {
                        setFormErrors(
                            Object.fromEntries(
                                Object.entries(data.errors).map(([k, v]) => [k, Array.isArray(v) ? v[0] : String(v)])
                            )
                        );
                    }
                    throw new Error(data.message || 'Validation failed');
                }
                return data;
            })
            .then((data) => {
                setIsModalOpen(false);
                setStatusMessage(data.message || (editingId ? 'Item type updated.' : 'Item type created.'));
                setReloadKey((prev) => prev + 1);
            })
            .catch((err) => {
                if (!formErrors || Object.keys(formErrors).length === 0) {
                    setErrorMessage(err.message);
                }
            })
            .finally(() => {
                setIsSaving(false);
            });
    };

    return (
        <AccessShell
            title="Item Types"
            description="Manage classifications and categories for inventory catalog items."
            breadcrumbs={[{ label: 'Inventory' }, { label: 'Item & Catalog', href: '/inventory/items' }, { label: 'Item Types' }]}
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
                            onClick={openCreateModal}
                            className="gap-1.5 bg-[#0057C6] hover:bg-[#0046A0] text-white"
                        >
                            <Plus className="size-4" />
                            Add Item Type
                        </Button>
                    )}
                </div>
            }
        >
            <Head title="Item Types - Inventory" />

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

                <YajraTable
                    ajaxUrl="/inventory/item-types/data"
                    columns={columns}
                    order={[0, 'asc']}
                    pageLength={15}
                    reloadKey={reloadKey}
                    searchPlaceholder="Search item types by name, code..."
                    onAction={handleAction}
                />
            </div>

            {/* Create / Edit Item Type Modal */}
            <Dialog open={isModalOpen} onOpenChange={setIsModalOpen}>
                <DialogContent className="sm:max-w-md">
                    <DialogHeader>
                        <DialogTitle className="flex items-center gap-2">
                            <Layers className="size-5 text-[#0057C6]" />
                            {editingId ? 'Edit Item Type' : 'Create Item Type'}
                        </DialogTitle>
                        <DialogDescription>
                            {editingId
                                ? 'Update classification rules, display name, and active status.'
                                : 'Define a new item classification type (e.g. Raw Material, Spare Part, Consumable).'}
                        </DialogDescription>
                    </DialogHeader>

                    <form onSubmit={handleSubmit} className="space-y-3.5 py-1">
                        <div className="space-y-1">
                            <label className="text-xs font-semibold text-foreground">
                                Type Name <span className="text-destructive">*</span>
                            </label>
                            <input
                                type="text"
                                required
                                placeholder="e.g. Spare Parts"
                                value={formData.name}
                                onChange={(e) => setFormData({ ...formData, name: e.target.value })}
                                className="w-full rounded-md border border-input bg-background px-3 py-1.5 text-sm focus:border-primary focus:outline-none"
                            />
                            {formErrors.name && <p className="text-xs text-destructive">{formErrors.name}</p>}
                        </div>

                        <div className="space-y-1">
                            <label className="text-xs font-semibold text-foreground">
                                Type Code <span className="text-destructive">*</span>
                            </label>
                            <input
                                type="text"
                                required
                                placeholder="e.g. SPR"
                                value={formData.code}
                                onChange={(e) => setFormData({ ...formData, code: e.target.value.toUpperCase() })}
                                className="w-full rounded-md border border-input bg-background px-3 py-1.5 text-sm font-mono focus:border-primary focus:outline-none uppercase"
                            />
                            {formErrors.code && <p className="text-xs text-destructive">{formErrors.code}</p>}
                        </div>

                        <div className="space-y-1">
                            <label className="text-xs font-semibold text-foreground">Description (Optional)</label>
                            <textarea
                                rows={2}
                                placeholder="Purpose or scope of this item type..."
                                value={formData.description}
                                onChange={(e) => setFormData({ ...formData, description: e.target.value })}
                                className="w-full rounded-md border border-input bg-background px-3 py-1.5 text-sm focus:border-primary focus:outline-none resize-none"
                            />
                            {formErrors.description && <p className="text-xs text-destructive">{formErrors.description}</p>}
                        </div>

                        <div className="flex items-center gap-2 pt-1">
                            <input
                                type="checkbox"
                                id="is_active_checkbox"
                                checked={formData.is_active}
                                onChange={(e) => setFormData({ ...formData, is_active: e.target.checked })}
                                className="size-4 rounded border-input text-[#0057C6] focus:ring-primary"
                            />
                            <label htmlFor="is_active_checkbox" className="text-xs font-medium text-foreground cursor-pointer">
                                Active (available for selection in items)
                            </label>
                        </div>

                        <DialogFooter className="pt-2 border-t">
                            <Button type="button" variant="outline" onClick={() => setIsModalOpen(false)}>
                                Cancel
                            </Button>
                            <Button
                                type="submit"
                                disabled={isSaving}
                                className="bg-[#0057C6] hover:bg-[#0046A0] text-white"
                            >
                                {isSaving ? 'Saving...' : editingId ? 'Update Type' : 'Create Type'}
                            </Button>
                        </DialogFooter>
                    </form>
                </DialogContent>
            </Dialog>
        </AccessShell>
    );
}
