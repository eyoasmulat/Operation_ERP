import React, { useState, useMemo } from 'react';
import { usePage, Head, router, Link } from '@inertiajs/react';
import { Plus, Eye, Edit3, Trash2, Wrench, RefreshCw, AlertCircle, CheckCircle2 } from 'lucide-react';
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
import { Label } from '@/components/shadcn/label';
import { Input } from '@/components/shadcn/input';
import { Textarea } from '@/components/shadcn/textarea';
import {
    Select,
    SelectContent,
    SelectItem,
    SelectTrigger,
    SelectValue,
} from '@/components/shadcn/select';

type Asset = { id: number; asset_tag: string };
type Technician = { id: number; name: string };

type Maintenance = {
    id: number;
    maintenance_no: string;
    asset_id: number;
    asset?: Asset;
    type: string;
    problem_description: string;
    reported_at: string;
    reported_by: number;
    reporter?: { id: number; name: string };
    technician_id?: number | null;
    technician?: Technician | null;
    external_provider?: string | null;
    cost?: number | null;
    status: string;
    started_at?: string | null;
    completed_at?: string | null;
    work_performed?: string | null;
    notes?: string | null;
};

type PageProps = {
    assets: Asset[];
    technicians: Technician[];
    stats?: Stat[];
    can: {
        create: boolean;
        manage: boolean;
    };
};

const columns: YajraColumn[] = [
    { data: 'maintenance_info', title: 'Maintenance No. & Asset' },
    { data: 'reporter_name', title: 'Reported By' },
    { data: 'technician_name', title: 'Technician' },
    { data: 'status_badge', title: 'Status' },
    { data: 'cost_formatted', title: 'Cost' },
    { data: 'dates', title: 'Dates' },
    { data: 'actions', title: 'Actions', orderable: false, searchable: false, className: 'text-right' },
];

export default function AssetMaintenanceIndex() {
    const { assets = [], technicians = [], stats, can } = usePage<PageProps>().props;

    const [reloadKey, setReloadKey] = useState(0);
    const [filterStatus, setFilterStatus] = useState<string>('all');
    const [filterType, setFilterType] = useState<string>('all');
    const [filterAsset, setFilterAsset] = useState<string>('all');

    const [statusMessage, setStatusMessage] = useState<string | null>(null);
    const [errorMessage, setErrorMessage] = useState<string | null>(null);

    // Create Modal
    const [isCreateOpen, setIsCreateOpen] = useState(false);
    const [isSubmitting, setIsSubmitting] = useState(false);
    const [formData, setFormData] = useState({
        asset_id: assets[0]?.id ? String(assets[0].id) : '',
        type: 'corrective',
        problem_description: '',
        technician_id: '',
        external_provider: '',
        cost: '',
        notes: '',
    });
    const [formErrors, setFormErrors] = useState<Record<string, string>>({});

    // View Modal
    const [viewMaintenance, setViewMaintenance] = useState<Maintenance | null>(null);
    const [isViewOpen, setIsViewOpen] = useState(false);
    const [isLoadingView, setIsLoadingView] = useState(false);

    // Edit Modal
    const [isEditOpen, setIsEditOpen] = useState(false);
    const [editingMaintenance, setEditingMaintenance] = useState<Maintenance | null>(null);
    const [editFormData, setEditFormData] = useState({
        type: 'corrective',
        problem_description: '',
        technician_id: '',
        external_provider: '',
        cost: '',
        status: 'pending',
        work_performed: '',
        notes: '',
    });
    const [editErrors, setEditErrors] = useState<Record<string, string>>({});
    const [isSavingEdit, setIsSavingEdit] = useState(false);

    const ajaxUrl = useMemo(() => {
        const params = new URLSearchParams();
        if (filterStatus && filterStatus !== 'all') params.append('status', filterStatus);
        if (filterType && filterType !== 'all') params.append('type', filterType);
        if (filterAsset && filterAsset !== 'all') params.append('asset_id', filterAsset);
        return `/inventory/maintenance/data?${params.toString()}`;
    }, [filterStatus, filterType, filterAsset]);

    const handleCreate = async (e: React.FormEvent) => {
        e.preventDefault();
        setIsSubmitting(true);
        setFormErrors({});

        try {
            const response = await fetch('/inventory/maintenance', {
                method: 'POST',
                headers: {
                    'Content-Type': 'application/json',
                    'X-CSRF-TOKEN': document.querySelector<HTMLMetaElement>('meta[name="csrf-token"]')?.content || '',
                },
                body: JSON.stringify({
                    asset_id: formData.asset_id,
                    type: formData.type,
                    problem_description: formData.problem_description,
                    technician_id: formData.technician_id || null,
                    external_provider: formData.external_provider || null,
                    cost: formData.cost ? parseFloat(formData.cost) : null,
                    notes: formData.notes || null,
                }),
            });

            const data = await response.json();

            if (!response.ok) {
                if (data.errors) {
                    setFormErrors(data.errors);
                } else {
                    setErrorMessage(data.message || 'Failed to create maintenance record');
                }
            } else {
                setStatusMessage(data.message || 'Maintenance record created successfully');
                setIsCreateOpen(false);
                setFormData({
                    asset_id: assets[0]?.id ? String(assets[0].id) : '',
                    type: 'corrective',
                    problem_description: '',
                    technician_id: '',
                    external_provider: '',
                    cost: '',
                    notes: '',
                });
                setReloadKey(prev => prev + 1);
                setTimeout(() => setStatusMessage(null), 3000);
            }
        } catch (error) {
            setErrorMessage('Network error. Please try again.');
        } finally {
            setIsSubmitting(false);
        }
    };

    const handleView = async (id: number) => {
        setIsLoadingView(true);
        setIsViewOpen(true);

        try {
            const response = await fetch(`/inventory/maintenance/${id}`);
            const data = await response.json();
            setViewMaintenance(data.maintenance);
        } catch (error) {
            setErrorMessage('Failed to load maintenance details');
            setIsViewOpen(false);
        } finally {
            setIsLoadingView(false);
        }
    };

    const handleEdit = async (id: number) => {
        setIsLoadingView(true);

        try {
            const response = await fetch(`/inventory/maintenance/${id}`);
            const data = await response.json();
            const maintenance = data.maintenance;

            setEditingMaintenance(maintenance);
            setEditFormData({
                type: maintenance.type,
                problem_description: maintenance.problem_description,
                technician_id: maintenance.technician_id ? String(maintenance.technician_id) : '',
                external_provider: maintenance.external_provider || '',
                cost: maintenance.cost ? String(maintenance.cost) : '',
                status: maintenance.status,
                work_performed: maintenance.work_performed || '',
                notes: maintenance.notes || '',
            });
            setIsEditOpen(true);
        } catch (error) {
            setErrorMessage('Failed to load maintenance details');
        } finally {
            setIsLoadingView(false);
        }
    };

    const handleUpdate = async (e: React.FormEvent) => {
        e.preventDefault();
        if (!editingMaintenance) return;

        setIsSavingEdit(true);
        setEditErrors({});

        try {
            const response = await fetch(`/inventory/maintenance/${editingMaintenance.id}`, {
                method: 'PUT',
                headers: {
                    'Content-Type': 'application/json',
                    'X-CSRF-TOKEN': document.querySelector<HTMLMetaElement>('meta[name="csrf-token"]')?.content || '',
                },
                body: JSON.stringify({
                    type: editFormData.type,
                    problem_description: editFormData.problem_description,
                    technician_id: editFormData.technician_id || null,
                    external_provider: editFormData.external_provider || null,
                    cost: editFormData.cost ? parseFloat(editFormData.cost) : null,
                    status: editFormData.status,
                    work_performed: editFormData.work_performed || null,
                    notes: editFormData.notes || null,
                }),
            });

            const data = await response.json();

            if (!response.ok) {
                if (data.errors) {
                    setEditErrors(data.errors);
                } else {
                    setErrorMessage(data.message || 'Failed to update maintenance record');
                }
            } else {
                setStatusMessage(data.message || 'Maintenance record updated successfully');
                setIsEditOpen(false);
                setEditingMaintenance(null);
                setReloadKey(prev => prev + 1);
                setTimeout(() => setStatusMessage(null), 3000);
            }
        } catch (error) {
            setErrorMessage('Network error. Please try again.');
        } finally {
            setIsSavingEdit(false);
        }
    };

    const handleDelete = async (id: number) => {
        if (!confirm('Are you sure you want to delete this maintenance record?')) return;

        try {
            const response = await fetch(`/inventory/maintenance/${id}`, {
                method: 'DELETE',
                headers: {
                    'X-CSRF-TOKEN': document.querySelector<HTMLMetaElement>('meta[name="csrf-token"]')?.content || '',
                },
            });

            const data = await response.json();

            if (response.ok) {
                setStatusMessage(data.message || 'Maintenance record deleted successfully');
                setReloadKey(prev => prev + 1);
                setTimeout(() => setStatusMessage(null), 3000);
            } else {
                setErrorMessage(data.message || 'Failed to delete maintenance record');
            }
        } catch (error) {
            setErrorMessage('Network error. Please try again.');
        }
    };

    const handleAction = (action: string, id: number | string) => {
        const numId = Number(id);
        if (action === 'view') handleView(numId);
        else if (action === 'edit') handleEdit(numId);
        else if (action === 'delete') handleDelete(numId);
    };

    return (
        <AccessShell
            title="Asset Maintenance & Repair"
            description="Track and manage asset maintenance, repairs, and service history."
            breadcrumbs={[
                { label: 'Inventory' },
                { label: 'IT Assets', href: '/inventory/assets' },
                { label: 'Maintenance & Repair' },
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
                            <Link href="/inventory/maintenance/create">
                                <Plus className="size-4" />
                                New Maintenance
                            </Link>
                        </Button>
                    )}
                </div>
            }
        >
            <Head title="Asset Maintenance & Repair" />

            <div className="space-y-4">
                {stats && <StatCards stats={stats} />}

                {/* Status/Error Messages */}
                {statusMessage && (
                    <div className="p-3 text-xs rounded-md bg-emerald-500/10 border border-emerald-500/20 text-emerald-700 dark:text-emerald-400 flex items-center gap-2">
                        <CheckCircle2 className="size-4 shrink-0" />
                        <span>{statusMessage}</span>
                    </div>
                )}
                {errorMessage && (
                    <div className="p-3 text-xs rounded-md bg-destructive/10 border border-destructive/20 text-destructive flex items-center justify-between">
                        <div className="flex items-center gap-2">
                            <AlertCircle className="size-4 shrink-0" />
                            <span>{errorMessage}</span>
                        </div>
                        <button onClick={() => setErrorMessage(null)} className="font-semibold text-xs ml-4">✕</button>
                    </div>
                )}

                {/* Filters */}
                <div className="rounded-xl border border-border bg-card p-3 shadow-xs">
                    <div className="flex items-center gap-2 mb-2 text-xs font-semibold text-muted-foreground uppercase tracking-wider">
                        <span>Filter Records</span>
                    </div>
                    <div className="flex flex-wrap gap-3">
                        <div className="w-48">
                            <Select value={filterStatus} onValueChange={(v) => { setFilterStatus(v); setReloadKey((p) => p + 1); }}>
                                <SelectTrigger className="h-8 text-xs">
                                    <SelectValue placeholder="All Statuses" />
                                </SelectTrigger>
                                <SelectContent>
                                    <SelectItem value="all">All Statuses</SelectItem>
                                    <SelectItem value="pending">Pending</SelectItem>
                                    <SelectItem value="in_progress">In Progress</SelectItem>
                                    <SelectItem value="completed">Completed</SelectItem>
                                    <SelectItem value="cancelled">Cancelled</SelectItem>
                                </SelectContent>
                            </Select>
                        </div>

                        <div className="w-48">
                            <Select value={filterType} onValueChange={(v) => { setFilterType(v); setReloadKey((p) => p + 1); }}>
                                <SelectTrigger className="h-8 text-xs">
                                    <SelectValue placeholder="All Types" />
                                </SelectTrigger>
                                <SelectContent>
                                    <SelectItem value="all">All Types</SelectItem>
                                    <SelectItem value="preventive">Preventive</SelectItem>
                                    <SelectItem value="corrective">Corrective</SelectItem>
                                    <SelectItem value="repair">Repair</SelectItem>
                                    <SelectItem value="inspection">Inspection</SelectItem>
                                </SelectContent>
                            </Select>
                        </div>

                        <div className="w-56">
                            <Select value={filterAsset} onValueChange={(v) => { setFilterAsset(v); setReloadKey((p) => p + 1); }}>
                                <SelectTrigger className="h-8 text-xs">
                                    <SelectValue placeholder="All Assets" />
                                </SelectTrigger>
                                <SelectContent>
                                    <SelectItem value="all">All Assets</SelectItem>
                                    {assets.map((asset) => (
                                        <SelectItem key={asset.id} value={String(asset.id)}>
                                            {asset.asset_tag}
                                        </SelectItem>
                                    ))}
                                </SelectContent>
                            </Select>
                        </div>
                    </div>
                </div>

                {/* Data Table */}
                <YajraTable
                    ajaxUrl={ajaxUrl}
                    columns={columns}
                    order={[0, 'desc']}
                    pageLength={20}
                    reloadKey={reloadKey}
                    searchPlaceholder="Search maintenance by number, problem, or asset..."
                    onAction={handleAction}
                />
            </div>

            {/* Create Modal */}
            <Dialog open={isCreateOpen} onOpenChange={setIsCreateOpen}>
                <DialogContent className="max-w-2xl max-h-[90vh] overflow-y-auto">
                    <DialogHeader>
                        <DialogTitle>New Maintenance Record</DialogTitle>
                        <DialogDescription>Create a new maintenance or repair record for an asset</DialogDescription>
                    </DialogHeader>
                    <form onSubmit={handleCreate}>
                        <div className="grid gap-4 py-4">
                            <div className="grid gap-2">
                                <Label htmlFor="asset_id">Asset *</Label>
                                <Select value={formData.asset_id} onValueChange={v => setFormData({ ...formData, asset_id: v })}>
                                    <SelectTrigger>
                                        <SelectValue placeholder="Select asset" />
                                    </SelectTrigger>
                                    <SelectContent>
                                        {assets.map(asset => (
                                            <SelectItem key={asset.id} value={String(asset.id)}>
                                                {asset.asset_tag}
                                            </SelectItem>
                                        ))}
                                    </SelectContent>
                                </Select>
                                {formErrors.asset_id && <p className="text-sm text-red-600">{formErrors.asset_id[0]}</p>}
                            </div>

                            <div className="grid gap-2">
                                <Label htmlFor="type">Type *</Label>
                                <Select value={formData.type} onValueChange={v => setFormData({ ...formData, type: v })}>
                                    <SelectTrigger>
                                        <SelectValue />
                                    </SelectTrigger>
                                    <SelectContent>
                                        <SelectItem value="preventive">Preventive</SelectItem>
                                        <SelectItem value="corrective">Corrective</SelectItem>
                                        <SelectItem value="repair">Repair</SelectItem>
                                        <SelectItem value="inspection">Inspection</SelectItem>
                                    </SelectContent>
                                </Select>
                                {formErrors.type && <p className="text-sm text-red-600">{formErrors.type[0]}</p>}
                            </div>

                            <div className="grid gap-2">
                                <Label htmlFor="problem_description">Problem Description *</Label>
                                <Textarea
                                    id="problem_description"
                                    value={formData.problem_description}
                                    onChange={e => setFormData({ ...formData, problem_description: e.target.value })}
                                    rows={3}
                                />
                                {formErrors.problem_description && <p className="text-sm text-red-600">{formErrors.problem_description[0]}</p>}
                            </div>

                            <div className="grid gap-2">
                                <Label htmlFor="technician_id">Assigned Technician</Label>
                                <Select
                                    value={formData.technician_id || 'none'}
                                    onValueChange={v => setFormData({ ...formData, technician_id: v === 'none' ? '' : v })}
                                >
                                    <SelectTrigger>
                                        <SelectValue placeholder="Select technician" />
                                    </SelectTrigger>
                                    <SelectContent>
                                        <SelectItem value="none">None</SelectItem>
                                        {technicians.map(tech => (
                                            <SelectItem key={tech.id} value={String(tech.id)}>
                                                {tech.name}
                                            </SelectItem>
                                        ))}
                                    </SelectContent>
                                </Select>
                            </div>

                            <div className="grid gap-2">
                                <Label htmlFor="external_provider">External Provider</Label>
                                <Input
                                    id="external_provider"
                                    value={formData.external_provider}
                                    onChange={e => setFormData({ ...formData, external_provider: e.target.value })}
                                    placeholder="External service provider name"
                                />
                            </div>

                            <div className="grid gap-2">
                                <Label htmlFor="cost">Estimated Cost</Label>
                                <Input
                                    id="cost"
                                    type="number"
                                    step="0.01"
                                    value={formData.cost}
                                    onChange={e => setFormData({ ...formData, cost: e.target.value })}
                                    placeholder="0.00"
                                />
                                {formErrors.cost && <p className="text-sm text-red-600">{formErrors.cost[0]}</p>}
                            </div>

                            <div className="grid gap-2">
                                <Label htmlFor="notes">Notes</Label>
                                <Textarea
                                    id="notes"
                                    value={formData.notes}
                                    onChange={e => setFormData({ ...formData, notes: e.target.value })}
                                    rows={2}
                                />
                            </div>
                        </div>

                        <DialogFooter>
                            <Button type="button" variant="outline" onClick={() => setIsCreateOpen(false)} disabled={isSubmitting}>
                                Cancel
                            </Button>
                            <Button type="submit" disabled={isSubmitting}>
                                {isSubmitting ? 'Creating...' : 'Create Maintenance'}
                            </Button>
                        </DialogFooter>
                    </form>
                </DialogContent>
            </Dialog>

            {/* View Modal */}
            <Dialog open={isViewOpen} onOpenChange={setIsViewOpen}>
                <DialogContent className="max-w-3xl max-h-[90vh] overflow-y-auto">
                    <DialogHeader>
                        <DialogTitle>Maintenance Details</DialogTitle>
                    </DialogHeader>
                    {isLoadingView ? (
                        <div className="p-8 text-center">Loading...</div>
                    ) : viewMaintenance ? (
                        <div className="grid gap-4 py-4">
                            <div className="grid grid-cols-2 gap-4">
                                <div>
                                    <Label className="text-muted-foreground">Maintenance No.</Label>
                                    <p className="font-medium">{viewMaintenance.maintenance_no}</p>
                                </div>
                                <div>
                                    <Label className="text-muted-foreground">Asset</Label>
                                    <p className="font-medium">{viewMaintenance.asset?.asset_tag}</p>
                                </div>
                                <div>
                                    <Label className="text-muted-foreground">Type</Label>
                                    <p className="font-medium capitalize">{viewMaintenance.type}</p>
                                </div>
                                <div>
                                    <Label className="text-muted-foreground">Status</Label>
                                    <p className="font-medium capitalize">{viewMaintenance.status.replace('_', ' ')}</p>
                                </div>
                            </div>

                            <div>
                                <Label className="text-muted-foreground">Problem Description</Label>
                                <p className="mt-1">{viewMaintenance.problem_description}</p>
                            </div>

                            {viewMaintenance.work_performed && (
                                <div>
                                    <Label className="text-muted-foreground">Work Performed</Label>
                                    <p className="mt-1">{viewMaintenance.work_performed}</p>
                                </div>
                            )}

                            <div className="grid grid-cols-2 gap-4">
                                <div>
                                    <Label className="text-muted-foreground">Reported By</Label>
                                    <p className="font-medium">{viewMaintenance.reporter?.name}</p>
                                </div>
                                <div>
                                    <Label className="text-muted-foreground">Reported At</Label>
                                    <p className="font-medium">{viewMaintenance.reported_at}</p>
                                </div>
                                <div>
                                    <Label className="text-muted-foreground">Technician</Label>
                                    <p className="font-medium">{viewMaintenance.technician?.name || 'Unassigned'}</p>
                                </div>
                                <div>
                                    <Label className="text-muted-foreground">External Provider</Label>
                                    <p className="font-medium">{viewMaintenance.external_provider || 'N/A'}</p>
                                </div>
                            </div>

                            <div className="grid grid-cols-3 gap-4">
                                <div>
                                    <Label className="text-muted-foreground">Started At</Label>
                                    <p className="font-medium">{viewMaintenance.started_at || 'N/A'}</p>
                                </div>
                                <div>
                                    <Label className="text-muted-foreground">Completed At</Label>
                                    <p className="font-medium">{viewMaintenance.completed_at || 'N/A'}</p>
                                </div>
                                <div>
                                    <Label className="text-muted-foreground">Cost</Label>
                                    <p className="font-medium">{viewMaintenance.cost ? `$${Number(viewMaintenance.cost).toFixed(2)}` : 'N/A'}</p>
                                </div>
                            </div>

                            {viewMaintenance.notes && (
                                <div>
                                    <Label className="text-muted-foreground">Notes</Label>
                                    <p className="mt-1">{viewMaintenance.notes}</p>
                                </div>
                            )}
                        </div>
                    ) : null}
                    <DialogFooter>
                        <Button variant="outline" onClick={() => setIsViewOpen(false)}>Close</Button>
                    </DialogFooter>
                </DialogContent>
            </Dialog>

            {/* Edit Modal */}
            <Dialog open={isEditOpen} onOpenChange={setIsEditOpen}>
                <DialogContent className="max-w-2xl max-h-[90vh] overflow-y-auto">
                    <DialogHeader>
                        <DialogTitle>Edit Maintenance Record</DialogTitle>
                    </DialogHeader>
                    <form onSubmit={handleUpdate}>
                        <div className="grid gap-4 py-4">
                            <div className="grid gap-2">
                                <Label>Type *</Label>
                                <Select value={editFormData.type} onValueChange={v => setEditFormData({ ...editFormData, type: v })}>
                                    <SelectTrigger>
                                        <SelectValue />
                                    </SelectTrigger>
                                    <SelectContent>
                                        <SelectItem value="preventive">Preventive</SelectItem>
                                        <SelectItem value="corrective">Corrective</SelectItem>
                                        <SelectItem value="repair">Repair</SelectItem>
                                        <SelectItem value="inspection">Inspection</SelectItem>
                                    </SelectContent>
                                </Select>
                                {editErrors.type && <p className="text-sm text-red-600">{editErrors.type[0]}</p>}
                            </div>

                            <div className="grid gap-2">
                                <Label>Problem Description *</Label>
                                <Textarea
                                    value={editFormData.problem_description}
                                    onChange={e => setEditFormData({ ...editFormData, problem_description: e.target.value })}
                                    rows={3}
                                />
                                {editErrors.problem_description && <p className="text-sm text-red-600">{editErrors.problem_description[0]}</p>}
                            </div>

                            <div className="grid gap-2">
                                <Label>Status *</Label>
                                <Select value={editFormData.status} onValueChange={v => setEditFormData({ ...editFormData, status: v })}>
                                    <SelectTrigger>
                                        <SelectValue />
                                    </SelectTrigger>
                                    <SelectContent>
                                        <SelectItem value="pending">Pending</SelectItem>
                                        <SelectItem value="in_progress">In Progress</SelectItem>
                                        <SelectItem value="completed">Completed</SelectItem>
                                        <SelectItem value="cancelled">Cancelled</SelectItem>
                                    </SelectContent>
                                </Select>
                                {editErrors.status && <p className="text-sm text-red-600">{editErrors.status[0]}</p>}
                            </div>

                            <div className="grid gap-2">
                                <Label>Assigned Technician</Label>
                                <Select
                                    value={editFormData.technician_id || 'none'}
                                    onValueChange={v => setEditFormData({ ...editFormData, technician_id: v === 'none' ? '' : v })}
                                >
                                    <SelectTrigger>
                                        <SelectValue placeholder="Select technician" />
                                    </SelectTrigger>
                                    <SelectContent>
                                        <SelectItem value="none">None</SelectItem>
                                        {technicians.map(tech => (
                                            <SelectItem key={tech.id} value={String(tech.id)}>
                                                {tech.name}
                                            </SelectItem>
                                        ))}
                                    </SelectContent>
                                </Select>
                            </div>

                            <div className="grid gap-2">
                                <Label>External Provider</Label>
                                <Input
                                    value={editFormData.external_provider}
                                    onChange={e => setEditFormData({ ...editFormData, external_provider: e.target.value })}
                                />
                            </div>

                            <div className="grid gap-2">
                                <Label>Cost</Label>
                                <Input
                                    type="number"
                                    step="0.01"
                                    value={editFormData.cost}
                                    onChange={e => setEditFormData({ ...editFormData, cost: e.target.value })}
                                />
                                {editErrors.cost && <p className="text-sm text-red-600">{editErrors.cost[0]}</p>}
                            </div>

                            <div className="grid gap-2">
                                <Label>Work Performed</Label>
                                <Textarea
                                    value={editFormData.work_performed}
                                    onChange={e => setEditFormData({ ...editFormData, work_performed: e.target.value })}
                                    rows={3}
                                />
                            </div>

                            <div className="grid gap-2">
                                <Label>Notes</Label>
                                <Textarea
                                    value={editFormData.notes}
                                    onChange={e => setEditFormData({ ...editFormData, notes: e.target.value })}
                                    rows={2}
                                />
                            </div>
                        </div>

                        <DialogFooter>
                            <Button type="button" variant="outline" onClick={() => setIsEditOpen(false)} disabled={isSavingEdit}>
                                Cancel
                            </Button>
                            <Button type="submit" disabled={isSavingEdit}>
                                {isSavingEdit ? 'Saving...' : 'Save Changes'}
                            </Button>
                        </DialogFooter>
                    </form>
                </DialogContent>
            </Dialog>
        </AccessShell>
    );
}
