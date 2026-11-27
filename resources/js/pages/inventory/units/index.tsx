import React, { useState } from 'react';
import { Head } from '@inertiajs/react';
import { Button } from '@/components/shadcn/button';
import { Plus, Scale, RefreshCw, CheckCircle2, AlertCircle } from 'lucide-react';
import { Dialog, DialogContent, DialogHeader, DialogTitle, DialogFooter } from '@/components/shadcn/dialog';
import { Input } from '@/components/shadcn/input';
import { Label } from '@/components/shadcn/label';
import { Select, SelectContent, SelectItem, SelectTrigger, SelectValue } from '@/components/shadcn/select';
import { Switch } from '@/components/shadcn/switch';
import AccessShell from '@/components/access/access-shell';
import YajraTable, { type YajraColumn } from '@/components/common/yajra-table';
import type { PageProps } from '@/types';

interface Unit {
    id: number;
    name: string;
    symbol: string;
    base_unit_id: number | null;
    conversion_factor: string;
    is_active: boolean;
    base_unit?: {
        id: number;
        name: string;
        symbol: string;
    };
}

interface FormData {
    name: string;
    symbol: string;
    base_unit_id: string;
    conversion_factor: string;
    is_active: boolean;
}

const initialFormData: FormData = {
    name: '',
    symbol: '',
    base_unit_id: 'none',
    conversion_factor: '1.000000',
    is_active: true,
};

const columns: YajraColumn[] = [
    { data: 'name', title: 'Unit Name', searchable: true, orderable: true },
    { data: 'symbol', title: 'Symbol', searchable: true, orderable: true },
    { data: 'base_unit_name', title: 'Base Unit', searchable: true, orderable: false },
    { data: 'conversion_display', title: 'Conversion', searchable: false, orderable: false },
    { data: 'status_badge', title: 'Status', searchable: false, orderable: false },
    { data: 'actions', title: 'Actions', orderable: false, searchable: false, className: 'text-right' },
];

export default function UnitsIndex({ auth }: PageProps) {
    const [showDialog, setShowDialog] = useState(false);
    const [editingUnit, setEditingUnit] = useState<Unit | null>(null);
    const [formData, setFormData] = useState<FormData>(initialFormData);
    const [loading, setLoading] = useState(false);
    const [units, setUnits] = useState<Unit[]>([]);
    const [reloadKey, setReloadKey] = useState(0);
    const [statusMessage, setStatusMessage] = useState<string | null>(null);
    const [errorMessage, setErrorMessage] = useState<string | null>(null);

    // Fetch active units for base unit dropdown
    const fetchUnits = async () => {
        try {
            const response = await fetch('/inventory/units/list', {
                headers: { Accept: 'application/json' },
            });
            const data = await response.json();
            setUnits(data.units || []);
        } catch (error) {
            console.error('Failed to fetch units:', error);
        }
    };

    const handleCreate = () => {
        setEditingUnit(null);
        setFormData(initialFormData);
        setShowDialog(true);
        fetchUnits();
    };

    const handleAction = (action: string, dataset: DOMStringMap) => {
        if (action === 'edit') {
            const unitData: Unit = {
                id: Number(dataset.id),
                name: dataset.name ?? '',
                symbol: dataset.symbol ?? '',
                base_unit_id: dataset.baseUnitId ? Number(dataset.baseUnitId) : null,
                conversion_factor: dataset.conversionFactor ?? '1.000000',
                is_active: dataset.active === '1',
            };
            setEditingUnit(unitData);
            setFormData({
                name: dataset.name ?? '',
                symbol: dataset.symbol ?? '',
                base_unit_id: dataset.baseUnitId || 'none',
                conversion_factor: dataset.conversionFactor ?? '1.000000',
                is_active: dataset.active === '1',
            });
            setShowDialog(true);
            fetchUnits();
        } else if (action === 'delete') {
            const id = dataset.id;
            const name = dataset.name ?? 'this unit';
            if (!id || !confirm(`Are you sure you want to delete unit [${name}]?`)) {
                return;
            }
            handleDelete(Number(id));
        }
    };

    const handleSubmit = async (e: React.FormEvent) => {
        e.preventDefault();
        setLoading(true);
        setStatusMessage(null);
        setErrorMessage(null);

        try {
            const payload = {
                ...formData,
                base_unit_id:
                    formData.base_unit_id && formData.base_unit_id !== 'none'
                        ? parseInt(formData.base_unit_id, 10)
                        : null,
                conversion_factor: parseFloat(formData.conversion_factor) || 1,
            };

            const url = editingUnit ? `/inventory/units/${editingUnit.id}` : '/inventory/units';
            const method = editingUnit ? 'PUT' : 'POST';
            const csrfToken = document.querySelector('meta[name="csrf-token"]')?.getAttribute('content') || '';

            const response = await fetch(url, {
                method,
                headers: {
                    'Content-Type': 'application/json',
                    Accept: 'application/json',
                    'X-CSRF-TOKEN': csrfToken,
                },
                body: JSON.stringify(payload),
            });

            const data = await response.json();

            if (response.ok) {
                setStatusMessage(
                    data.message || (editingUnit ? 'Unit updated successfully.' : 'Unit created successfully.')
                );
                setShowDialog(false);
                setFormData(initialFormData);
                setEditingUnit(null);
                setReloadKey((prev) => prev + 1);
            } else {
                setErrorMessage(data.message || 'An error occurred while saving.');
            }
        } catch (error: any) {
            setErrorMessage(error?.message || 'Failed to save unit of measure.');
            console.error(error);
        } finally {
            setLoading(false);
        }
    };

    const handleDelete = async (id: number) => {
        setStatusMessage(null);
        setErrorMessage(null);

        try {
            const csrfToken = document.querySelector('meta[name="csrf-token"]')?.getAttribute('content') || '';
            const response = await fetch(`/inventory/units/${id}`, {
                method: 'DELETE',
                headers: {
                    Accept: 'application/json',
                    'X-CSRF-TOKEN': csrfToken,
                },
            });

            const data = await response.json();

            if (response.ok) {
                setStatusMessage(data.message || 'Unit deleted successfully.');
                setReloadKey((prev) => prev + 1);
            } else {
                setErrorMessage(data.message || 'Failed to delete unit.');
            }
        } catch (error: any) {
            setErrorMessage(error?.message || 'Failed to delete unit.');
            console.error(error);
        }
    };

    return (
        <AccessShell
            title="Units of Measure"
            description="Manage measurement units, symbols, base units, and conversion factors for inventory items."
            breadcrumbs={[
                { label: 'Inventory' },
                { label: 'Item & Catalog', href: '/inventory/items' },
                { label: 'Units of Measure' },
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
                    <Button
                        size="sm"
                        onClick={handleCreate}
                        className="gap-1.5 bg-[#0057C6] hover:bg-[#0046A0] text-white"
                    >
                        <Plus className="size-4" />
                        New Unit
                    </Button>
                </div>
            }
        >
            <Head title="Units of Measure - Inventory" />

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

                {/* Table */}
                <div className="bg-white dark:bg-card rounded-lg shadow-sm border border-border">
                    <YajraTable
                        ajaxUrl="/inventory/units/data"
                        columns={columns}
                        order={[0, 'asc']}
                        pageLength={15}
                        reloadKey={reloadKey}
                        searchPlaceholder="Search units by name, symbol..."
                        onAction={handleAction}
                    />
                </div>
            </div>

            {/* Create/Edit Dialog */}
            <Dialog open={showDialog} onOpenChange={setShowDialog}>
                <DialogContent className="max-w-md">
                    <DialogHeader>
                        <DialogTitle className="flex items-center gap-2">
                            <Scale className="size-5 text-[#0057C6]" />
                            {editingUnit ? 'Edit Unit of Measure' : 'New Unit of Measure'}
                        </DialogTitle>
                    </DialogHeader>

                    <form onSubmit={handleSubmit} className="space-y-4">
                        <div>
                            <Label htmlFor="name">Unit Name *</Label>
                            <Input
                                id="name"
                                value={formData.name}
                                onChange={(e) => setFormData({ ...formData, name: e.target.value })}
                                placeholder="e.g., Kilogram, Piece, Liter"
                                required
                            />
                        </div>

                        <div>
                            <Label htmlFor="symbol">Symbol *</Label>
                            <Input
                                id="symbol"
                                value={formData.symbol}
                                onChange={(e) => setFormData({ ...formData, symbol: e.target.value })}
                                placeholder="e.g., kg, pcs, L"
                                required
                            />
                        </div>

                        <div>
                            <Label htmlFor="base_unit_id">Base Unit (Optional)</Label>
                            <Select
                                value={formData.base_unit_id}
                                onValueChange={(value) => setFormData({ ...formData, base_unit_id: value })}
                            >
                                <SelectTrigger>
                                    <SelectValue placeholder="Select base unit" />
                                </SelectTrigger>
                                <SelectContent>
                                    <SelectItem value="none">None (Base Unit)</SelectItem>
                                    {units
                                        .filter((u) => !editingUnit || u.id !== editingUnit.id)
                                        .map((unit) => (
                                            <SelectItem key={unit.id} value={unit.id.toString()}>
                                                {unit.name} ({unit.symbol})
                                            </SelectItem>
                                        ))}
                                </SelectContent>
                            </Select>
                            <p className="text-xs text-muted-foreground mt-1">
                                Select if this unit is derived from another (e.g., gram from kilogram)
                            </p>
                        </div>

                        {formData.base_unit_id && formData.base_unit_id !== 'none' && (
                            <div>
                                <Label htmlFor="conversion_factor">Conversion Factor *</Label>
                                <Input
                                    id="conversion_factor"
                                    type="number"
                                    step="0.000001"
                                    value={formData.conversion_factor}
                                    onChange={(e) =>
                                        setFormData({ ...formData, conversion_factor: e.target.value })
                                    }
                                    placeholder="1.000000"
                                    required
                                />
                                <p className="text-xs text-muted-foreground mt-1">
                                    How many base units = 1 of this unit (e.g., 0.001 for gram to kilogram)
                                </p>
                            </div>
                        )}

                        <div className="flex items-center justify-between">
                            <Label htmlFor="is_active">Active</Label>
                            <Switch
                                id="is_active"
                                checked={formData.is_active}
                                onCheckedChange={(checked) => setFormData({ ...formData, is_active: checked })}
                            />
                        </div>

                        <DialogFooter className="pt-2 border-t">
                            <Button
                                type="button"
                                variant="outline"
                                onClick={() => setShowDialog(false)}
                                disabled={loading}
                            >
                                Cancel
                            </Button>
                            <Button
                                type="submit"
                                disabled={loading}
                                className="bg-[#0057C6] hover:bg-[#0046A0] text-white"
                            >
                                {loading ? 'Saving...' : editingUnit ? 'Update Unit' : 'Create Unit'}
                            </Button>
                        </DialogFooter>
                    </form>
                </DialogContent>
            </Dialog>
        </AccessShell>
    );
}
