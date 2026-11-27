import React, { useState, useMemo } from 'react';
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
    Key,
    UserPlus,
    Shield,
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

type Employee = { id: number; name: string };

type LicenseDetail = {
    id: number;
    license_no: string;
    name: string;
    vendor?: string | null;
    version?: string | null;
    license_type: string;
    purchased_seats: number;
    purchase_date?: string | null;
    purchase_cost?: string | number | null;
    expiry_date?: string | null;
    renewal_date?: string | null;
    renewal_cost?: string | number | null;
    status: string;
    license_key?: string | null;
    notes?: string | null;
    document_path?: string | null;
    active_assignments_count?: number;
    assignments?: Array<{
        id: number;
        employee?: Employee;
        asset?: { id: number; asset_tag: string };
        assigned_at: string;
        revoked_at?: string | null;
    }>;
};

type PageProps = {
    stats?: Stat[];
    can: {
        create: boolean;
        manage: boolean;
        view_keys: boolean;
    };
};

const columns: YajraColumn[] = [
    { data: 'license_info', title: 'License & Vendor' },
    { data: 'license_type', title: 'Type' },
    { data: 'seats_info', title: 'Seats' },
    { data: 'expiry_info', title: 'Expiry' },
    { data: 'status_badge', title: 'Status' },
    { data: 'actions', title: 'Actions', orderable: false, searchable: false, className: 'text-right' },
];

export default function SoftwareLicensesIndex() {
    const { stats, can } = usePage<PageProps>().props;

    const [reloadKey, setReloadKey] = useState(0);

    // Filters
    const [filterStatus, setFilterStatus] = useState<string>('');

    // Messages
    const [statusMessage, setStatusMessage] = useState<string | null>(null);
    const [errorMessage, setErrorMessage] = useState<string | null>(null);

    // Create Modal
    const [isCreateOpen, setIsCreateOpen] = useState(false);
    const [isSubmitting, setIsSubmitting] = useState(false);
    const [documentFile, setDocumentFile] = useState<File | null>(null);
    const [formData, setFormData] = useState({
        name: '',
        vendor: '',
        version: '',
        license_type: 'perpetual',
        purchased_seats: '1',
        purchase_date: '',
        purchase_cost: '',
        expiry_date: '',
        renewal_date: '',
        renewal_cost: '',
        license_key: '',
        notes: '',
    });
    const [formErrors, setFormErrors] = useState<Record<string, string>>({});

    // View Modal
    const [viewLicense, setViewLicense] = useState<LicenseDetail | null>(null);
    const [isViewOpen, setIsViewOpen] = useState(false);
    const [isLoadingView, setIsLoadingView] = useState(false);
    const [activeTab, setActiveTab] = useState<'info' | 'assignments'>('info');

    // Edit Modal
    const [isEditOpen, setIsEditOpen] = useState(false);
    const [editingLicense, setEditingLicense] = useState<LicenseDetail | null>(null);
    const [editDocumentFile, setEditDocumentFile] = useState<File | null>(null);
    const [editFormData, setEditFormData] = useState({
        name: '',
        vendor: '',
        version: '',
        purchased_seats: '1',
        purchase_date: '',
        purchase_cost: '',
        expiry_date: '',
        renewal_date: '',
        renewal_cost: '',
        status: 'active',
        license_key: '',
        notes: '',
    });
    const [editErrors, setEditErrors] = useState<Record<string, string>>({});
    const [isSavingEdit, setIsSavingEdit] = useState(false);

    // Assign Seat Modal
    const [isAssignOpen, setIsAssignOpen] = useState(false);
    const [assigningLicense, setAssigningLicense] = useState<LicenseDetail | null>(null);
    const [assignFormData, setAssignFormData] = useState({
        employee_id: '',
        asset_id: '',
        notes: '',
    });
    const [assignErrors, setAssignErrors] = useState<Record<string, string>>({});
    const [isSubmittingAssign, setIsSubmittingAssign] = useState(false);

    // Available employees/assets
    const [availableEmployees, setAvailableEmployees] = useState<Employee[]>([]);
    const [availableAssets, setAvailableAssets] = useState<
        Array<{ id: number; asset_tag: string; item?: { name: string } }>
    >([]);
    const [isLoadingDropdowns, setIsLoadingDropdowns] = useState(false);

    // Dynamic ajaxUrl based on active dropdown filters
    const ajaxUrl = useMemo(() => {
        const params = new URLSearchParams();
        if (filterStatus) params.set('status', filterStatus);
        const query = params.toString();
        return query ? `/inventory/software-licenses/data?${query}` : '/inventory/software-licenses/data';
    }, [filterStatus]);

    const handleDocumentChange = (e: React.ChangeEvent<HTMLInputElement>) => {
        const file = e.target.files?.[0];
        if (file) {
            setDocumentFile(file);
        }
    };

    const handleEditDocumentChange = (e: React.ChangeEvent<HTMLInputElement>) => {
        const file = e.target.files?.[0];
        if (file) {
            setEditDocumentFile(file);
        }
    };

    const handleCreate = (e: React.FormEvent) => {
        e.preventDefault();
        setIsSubmitting(true);
        setFormErrors({});
        setStatusMessage(null);
        setErrorMessage(null);

        const csrfToken = document.querySelector('meta[name="csrf-token"]')?.getAttribute('content') || '';
        const data = new FormData();
        data.append('name', formData.name);
        if (formData.vendor) data.append('vendor', formData.vendor);
        if (formData.version) data.append('version', formData.version);
        data.append('license_type', formData.license_type);
        data.append('purchased_seats', formData.purchased_seats);
        if (formData.purchase_date) data.append('purchase_date', formData.purchase_date);
        if (formData.purchase_cost) data.append('purchase_cost', formData.purchase_cost);
        if (formData.expiry_date) data.append('expiry_date', formData.expiry_date);
        if (formData.renewal_date) data.append('renewal_date', formData.renewal_date);
        if (formData.renewal_cost) data.append('renewal_cost', formData.renewal_cost);
        if (formData.license_key) data.append('license_key', formData.license_key);
        if (formData.notes) data.append('notes', formData.notes);
        if (documentFile) {
            data.append('document', documentFile);
        }

        fetch('/inventory/software-licenses', {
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
                setStatusMessage(data.message || 'License created successfully.');
                setFormData({
                    name: '',
                    vendor: '',
                    version: '',
                    license_type: 'perpetual',
                    purchased_seats: '1',
                    purchase_date: '',
                    purchase_cost: '',
                    expiry_date: '',
                    renewal_date: '',
                    renewal_cost: '',
                    license_key: '',
                    notes: '',
                });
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

    // Open View License Modal
    const openViewModal = (id: number) => {
        setIsLoadingView(true);
        setStatusMessage(null);
        setErrorMessage(null);
        setActiveTab('info');

        fetch(`/inventory/software-licenses/${id}`, {
            headers: {
                Accept: 'application/json',
                'X-Requested-With': 'XMLHttpRequest',
            },
        })
            .then(async (res) => {
                if (!res.ok) throw new Error('Failed to load license details');
                return res.json();
            })
            .then((data) => {
                setViewLicense(data.license);
                setIsViewOpen(true);
            })
            .catch((err) => {
                setErrorMessage(err.message || 'Failed to fetch license');
            })
            .finally(() => {
                setIsLoadingView(false);
            });
    };

    // Open Edit License Modal
    const openEditModal = (id: number) => {
        setStatusMessage(null);
        setErrorMessage(null);

        fetch(`/inventory/software-licenses/${id}`, {
            headers: {
                Accept: 'application/json',
                'X-Requested-With': 'XMLHttpRequest',
            },
        })
            .then(async (res) => {
                if (!res.ok) throw new Error('Failed to load license for editing');
                return res.json();
            })
            .then((data) => {
                const license: LicenseDetail = data.license;
                setEditingLicense(license);
                setEditFormData({
                    name: license.name || '',
                    vendor: license.vendor || '',
                    version: license.version || '',
                    purchased_seats: String(license.purchased_seats || 1),
                    purchase_date: license.purchase_date || '',
                    purchase_cost: String(license.purchase_cost ?? ''),
                    expiry_date: license.expiry_date || '',
                    renewal_date: license.renewal_date || '',
                    renewal_cost: String(license.renewal_cost ?? ''),
                    status: typeof license.status === 'object' && license.status !== null
                        ? (license.status as { value?: string }).value || 'active'
                        : String(license.status || 'active'),
                    license_key: license.license_key || '',
                    notes: license.notes || '',
                });
                setEditDocumentFile(null);
                setEditErrors({});
                setIsEditOpen(true);
            })
            .catch((err) => {
                setErrorMessage(err.message || 'Failed to load license');
            });
    };

    // Handle Edit Save
    const handleEditSave = (e: React.FormEvent) => {
        e.preventDefault();
        if (!editingLicense) return;

        setIsSavingEdit(true);
        setEditErrors({});
        setStatusMessage(null);
        setErrorMessage(null);

        const csrfToken = document.querySelector('meta[name="csrf-token"]')?.getAttribute('content') || '';
        const data = new FormData();
        data.append('_method', 'PUT');
        data.append('name', editFormData.name);
        if (editFormData.vendor) data.append('vendor', editFormData.vendor);
        if (editFormData.version) data.append('version', editFormData.version);
        data.append('purchased_seats', editFormData.purchased_seats);
        if (editFormData.purchase_date) data.append('purchase_date', editFormData.purchase_date);
        if (editFormData.purchase_cost) data.append('purchase_cost', editFormData.purchase_cost);
        if (editFormData.expiry_date) data.append('expiry_date', editFormData.expiry_date);
        if (editFormData.renewal_date) data.append('renewal_date', editFormData.renewal_date);
        if (editFormData.renewal_cost) data.append('renewal_cost', editFormData.renewal_cost);
        data.append('status', editFormData.status);
        if (editFormData.license_key) data.append('license_key', editFormData.license_key);
        if (editFormData.notes) data.append('notes', editFormData.notes);
        if (editDocumentFile) {
            data.append('document', editDocumentFile);
        }

        fetch(`/inventory/software-licenses/${editingLicense.id}`, {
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
                setStatusMessage(data.message || 'License updated successfully.');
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

    // Fetch employees and assets for assignment
    const fetchAssignmentDropdowns = () => {
        setIsLoadingDropdowns(true);
        Promise.all([
            fetch('/employees?status=active', {
                headers: { Accept: 'application/json', 'X-Requested-With': 'XMLHttpRequest' },
            }).then((r) => r.json()),
            fetch('/inventory/assets?status=assigned', {
                headers: { Accept: 'application/json', 'X-Requested-With': 'XMLHttpRequest' },
            }).then((r) => r.json()),
        ])
            .then(([empData, assetData]) => {
                setAvailableEmployees(empData.data || empData || []);
                setAvailableAssets(assetData.data || []);
            })
            .catch((err) => {
                setErrorMessage('Failed to load employees or assets');
            })
            .finally(() => {
                setIsLoadingDropdowns(false);
            });
    };

    // Open Assign Seat Modal
    const openAssignModal = (id: number) => {
        setStatusMessage(null);
        setErrorMessage(null);

        fetch(`/inventory/software-licenses/${id}`, {
            headers: {
                Accept: 'application/json',
                'X-Requested-With': 'XMLHttpRequest',
            },
        })
            .then(async (res) => {
                if (!res.ok) throw new Error('Failed to load license');
                return res.json();
            })
            .then((data) => {
                setAssigningLicense(data.license);
                setAssignFormData({
                    employee_id: '',
                    asset_id: '',
                    notes: '',
                });
                setAssignErrors({});
                setIsAssignOpen(true);
                fetchAssignmentDropdowns();
            })
            .catch((err) => {
                setErrorMessage(err.message || 'Failed to load license');
            });
    };

    // Handle Assign Seat
    const handleAssignSeat = (e: React.FormEvent) => {
        e.preventDefault();
        if (!assigningLicense) return;

        setIsSubmittingAssign(true);
        setAssignErrors({});
        setStatusMessage(null);
        setErrorMessage(null);

        const csrfToken = document.querySelector('meta[name="csrf-token"]')?.getAttribute('content') || '';

        fetch(`/inventory/software-licenses/${assigningLicense.id}/assign-seat`, {
            method: 'POST',
            headers: {
                'Content-Type': 'application/json',
                Accept: 'application/json',
                'X-Requested-With': 'XMLHttpRequest',
                'X-CSRF-TOKEN': csrfToken,
            },
            body: JSON.stringify({
                employee_id: assignFormData.employee_id ? Number(assignFormData.employee_id) : null,
                asset_id: assignFormData.asset_id ? Number(assignFormData.asset_id) : null,
                notes: assignFormData.notes || null,
            }),
        })
            .then(async (res) => {
                const resData = await res.json();
                if (!res.ok) {
                    throw resData;
                }
                return resData;
            })
            .then((data) => {
                setIsAssignOpen(false);
                setStatusMessage(data.message || 'License seat assigned successfully.');
                setReloadKey((prev) => prev + 1);
            })
            .catch((err) => {
                if (err.errors) {
                    setAssignErrors(
                        Object.fromEntries(
                            Object.entries(err.errors).map(([k, v]) => [k, Array.isArray(v) ? v[0] : String(v)])
                        )
                    );
                } else if (err.message) {
                    setErrorMessage(err.message);
                }
            })
            .finally(() => {
                setIsSubmittingAssign(false);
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
            openAssignModal(id);
        }
    };

    return (
        <AccessShell
            title="Software Licenses"
            description="Manage software licenses, seat assignments, and track expiration dates."
            breadcrumbs={[
                { label: 'Inventory' },
                { label: 'Assets', href: '/inventory/assets' },
                { label: 'Licenses' },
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
                            <Link href="/inventory/software-licenses/create">
                                <Plus className="size-4" />
                                Add License
                            </Link>
                        </Button>
                    )}
                </div>
            }
        >
            <Head title="Software Licenses - Inventory" />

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
                        Filter Licenses
                    </div>
                    <div className="grid grid-cols-1 gap-3">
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
                                <option value="active">Active</option>
                                <option value="expired">Expired</option>
                                <option value="cancelled">Cancelled</option>
                                <option value="suspended">Suspended</option>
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
                    searchPlaceholder="Search licenses by name, vendor, or license number..."
                    onAction={handleAction}
                />
            </div>

            {/* Create License Modal */}
            <Dialog open={isCreateOpen} onOpenChange={setIsCreateOpen}>
                <DialogContent className="sm:max-w-2xl max-h-[90vh] overflow-y-auto">
                    <DialogHeader>
                        <DialogTitle className="flex items-center gap-2">
                            <Key className="size-5 text-[#0057C6]" />
                            Add New Software License
                        </DialogTitle>
                        <DialogDescription>Register a new software license in the system.</DialogDescription>
                    </DialogHeader>

                    <form onSubmit={handleCreate} className="space-y-4">
                        <div className="grid grid-cols-2 gap-4">
                            <div className="col-span-2">
                                <label className="text-xs font-semibold text-foreground block mb-1.5">
                                    Software Name <span className="text-destructive">*</span>
                                </label>
                                <input
                                    type="text"
                                    value={formData.name}
                                    onChange={(e) => setFormData({ ...formData, name: e.target.value })}
                                    className="w-full rounded-md border border-input bg-background px-3 py-2 text-sm focus:border-primary focus:outline-none"
                                    placeholder="e.g., Microsoft Office 365"
                                    required
                                />
                                {formErrors.name && (
                                    <span className="text-xs text-destructive">{formErrors.name}</span>
                                )}
                            </div>

                            <div>
                                <label className="text-xs font-semibold text-foreground block mb-1.5">Vendor</label>
                                <input
                                    type="text"
                                    value={formData.vendor}
                                    onChange={(e) => setFormData({ ...formData, vendor: e.target.value })}
                                    className="w-full rounded-md border border-input bg-background px-3 py-2 text-sm focus:border-primary focus:outline-none"
                                    placeholder="e.g., Microsoft"
                                />
                            </div>

                            <div>
                                <label className="text-xs font-semibold text-foreground block mb-1.5">Version</label>
                                <input
                                    type="text"
                                    value={formData.version}
                                    onChange={(e) => setFormData({ ...formData, version: e.target.value })}
                                    className="w-full rounded-md border border-input bg-background px-3 py-2 text-sm focus:border-primary focus:outline-none"
                                    placeholder="e.g., 2024"
                                />
                            </div>

                            <div>
                                <label className="text-xs font-semibold text-foreground block mb-1.5">
                                    License Type <span className="text-destructive">*</span>
                                </label>
                                <select
                                    value={formData.license_type}
                                    onChange={(e) => setFormData({ ...formData, license_type: e.target.value })}
                                    className="w-full rounded-md border border-input bg-background px-3 py-2 text-sm focus:border-primary focus:outline-none"
                                    required
                                >
                                    <option value="perpetual">Perpetual</option>
                                    <option value="subscription">Subscription</option>
                                    <option value="concurrent">Concurrent</option>
                                    <option value="named_user">Named User</option>
                                    <option value="device">Device</option>
                                </select>
                            </div>

                            <div>
                                <label className="text-xs font-semibold text-foreground block mb-1.5">
                                    Purchased Seats <span className="text-destructive">*</span>
                                </label>
                                <input
                                    type="number"
                                    min="1"
                                    value={formData.purchased_seats}
                                    onChange={(e) => setFormData({ ...formData, purchased_seats: e.target.value })}
                                    className="w-full rounded-md border border-input bg-background px-3 py-2 text-sm focus:border-primary focus:outline-none"
                                    required
                                />
                            </div>

                            <div>
                                <label className="text-xs font-semibold text-foreground block mb-1.5">
                                    Purchase Date
                                </label>
                                <input
                                    type="date"
                                    value={formData.purchase_date}
                                    onChange={(e) => setFormData({ ...formData, purchase_date: e.target.value })}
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
                                    value={formData.purchase_cost}
                                    onChange={(e) => setFormData({ ...formData, purchase_cost: e.target.value })}
                                    className="w-full rounded-md border border-input bg-background px-3 py-2 text-sm focus:border-primary focus:outline-none"
                                    placeholder="0.00"
                                />
                            </div>

                            <div>
                                <label className="text-xs font-semibold text-foreground block mb-1.5">
                                    Expiry Date
                                </label>
                                <input
                                    type="date"
                                    value={formData.expiry_date}
                                    onChange={(e) => setFormData({ ...formData, expiry_date: e.target.value })}
                                    className="w-full rounded-md border border-input bg-background px-3 py-2 text-sm focus:border-primary focus:outline-none"
                                />
                            </div>

                            <div>
                                <label className="text-xs font-semibold text-foreground block mb-1.5">
                                    Renewal Date
                                </label>
                                <input
                                    type="date"
                                    value={formData.renewal_date}
                                    onChange={(e) => setFormData({ ...formData, renewal_date: e.target.value })}
                                    className="w-full rounded-md border border-input bg-background px-3 py-2 text-sm focus:border-primary focus:outline-none"
                                />
                            </div>

                            <div>
                                <label className="text-xs font-semibold text-foreground block mb-1.5">
                                    Renewal Cost
                                </label>
                                <input
                                    type="number"
                                    step="0.01"
                                    value={formData.renewal_cost}
                                    onChange={(e) => setFormData({ ...formData, renewal_cost: e.target.value })}
                                    className="w-full rounded-md border border-input bg-background px-3 py-2 text-sm focus:border-primary focus:outline-none"
                                    placeholder="0.00"
                                />
                            </div>

                            <div className="col-span-2">
                                <label className="text-xs font-semibold text-foreground block mb-1.5 flex items-center gap-1.5">
                                    <Shield className="size-3.5" />
                                    License Key (Encrypted)
                                </label>
                                <input
                                    type="text"
                                    value={formData.license_key}
                                    onChange={(e) => setFormData({ ...formData, license_key: e.target.value })}
                                    className="w-full rounded-md border border-input bg-background px-3 py-2 text-sm focus:border-primary focus:outline-none font-mono"
                                    placeholder="License key will be encrypted"
                                />
                                <span className="text-xs text-muted-foreground">
                                    Will be encrypted in the database
                                </span>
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
                                    License Document
                                </label>
                                <input
                                    type="file"
                                    accept=".pdf,.doc,.docx"
                                    onChange={handleDocumentChange}
                                    className="w-full text-sm"
                                />
                                <span className="text-xs text-muted-foreground">PDF or Word documents only</span>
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
                                {isSubmitting ? 'Creating...' : 'Create License'}
                            </Button>
                        </DialogFooter>
                    </form>
                </DialogContent>
            </Dialog>

            {/* View License Details Modal */}
            <Dialog open={isViewOpen} onOpenChange={setIsViewOpen}>
                <DialogContent className="sm:max-w-3xl max-h-[90vh] overflow-y-auto">
                    <DialogHeader>
                        <DialogTitle className="flex items-center gap-2">
                            <Eye className="size-5 text-[#0057C6]" />
                            License Details
                        </DialogTitle>
                        <DialogDescription>Complete license information and seat assignments.</DialogDescription>
                    </DialogHeader>

                    {viewLicense && (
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
                                    Seat Assignments (
                                    {viewLicense.active_assignments_count || viewLicense.assignments?.length || 0})
                                </button>
                            </div>

                            {/* Tab Content */}
                            {activeTab === 'info' && (
                                <div className="space-y-4">
                                    <div>
                                        <h3 className="font-semibold text-lg">{viewLicense.name}</h3>
                                        <p className="text-sm text-muted-foreground font-mono">
                                            {viewLicense.license_no}
                                        </p>
                                    </div>

                                    <div className="grid grid-cols-2 gap-4">
                                        <div>
                                            <span className="text-xs font-medium text-muted-foreground block mb-1">
                                                Vendor
                                            </span>
                                            <span className="text-sm">{viewLicense.vendor || '—'}</span>
                                        </div>
                                        <div>
                                            <span className="text-xs font-medium text-muted-foreground block mb-1">
                                                Version
                                            </span>
                                            <span className="text-sm">{viewLicense.version || '—'}</span>
                                        </div>
                                        <div>
                                            <span className="text-xs font-medium text-muted-foreground block mb-1">
                                                License Type
                                            </span>
                                            <span className="text-sm capitalize">
                                                {viewLicense.license_type.replace(/_/g, ' ')}
                                            </span>
                                        </div>
                                        <div>
                                            <span className="text-xs font-medium text-muted-foreground block mb-1">
                                                Status
                                            </span>
                                            <span className="text-sm capitalize">{viewLicense.status}</span>
                                        </div>
                                        <div>
                                            <span className="text-xs font-medium text-muted-foreground block mb-1">
                                                Purchased Seats
                                            </span>
                                            <span className="text-sm font-mono">{viewLicense.purchased_seats}</span>
                                        </div>
                                        <div>
                                            <span className="text-xs font-medium text-muted-foreground block mb-1">
                                                Available Seats
                                            </span>
                                            <span className="text-sm font-mono">
                                                {viewLicense.purchased_seats -
                                                    (viewLicense.active_assignments_count || 0)}
                                            </span>
                                        </div>
                                        <div>
                                            <span className="text-xs font-medium text-muted-foreground block mb-1">
                                                Purchase Date
                                            </span>
                                            <span className="text-sm">{viewLicense.purchase_date || '—'}</span>
                                        </div>
                                        <div>
                                            <span className="text-xs font-medium text-muted-foreground block mb-1">
                                                Purchase Cost
                                            </span>
                                            <span className="text-sm font-mono">
                                                {viewLicense.purchase_cost ? `$${viewLicense.purchase_cost}` : '—'}
                                            </span>
                                        </div>
                                        <div>
                                            <span className="text-xs font-medium text-muted-foreground block mb-1">
                                                Expiry Date
                                            </span>
                                            <span className="text-sm">{viewLicense.expiry_date || 'Perpetual'}</span>
                                        </div>
                                        <div>
                                            <span className="text-xs font-medium text-muted-foreground block mb-1">
                                                Renewal Date
                                            </span>
                                            <span className="text-sm">{viewLicense.renewal_date || '—'}</span>
                                        </div>
                                        {can.view_keys && viewLicense.license_key && (
                                            <div className="col-span-2">
                                                <span className="text-xs font-medium text-muted-foreground block mb-1 flex items-center gap-1.5">
                                                    <Shield className="size-3.5" />
                                                    License Key
                                                </span>
                                                <code className="text-xs bg-muted px-2 py-1 rounded font-mono block break-all">
                                                    {viewLicense.license_key}
                                                </code>
                                            </div>
                                        )}
                                        {viewLicense.notes && (
                                            <div className="col-span-2">
                                                <span className="text-xs font-medium text-muted-foreground block mb-1">
                                                    Notes
                                                </span>
                                                <p className="text-sm whitespace-pre-wrap">{viewLicense.notes}</p>
                                            </div>
                                        )}
                                    </div>
                                </div>
                            )}

                            {activeTab === 'assignments' && (
                                <div className="space-y-3">
                                    {viewLicense.assignments && viewLicense.assignments.length > 0 ? (
                                        viewLicense.assignments.map((assignment) => (
                                            <div
                                                key={assignment.id}
                                                className="p-3 rounded-lg border border-border bg-muted/20"
                                            >
                                                <div className="flex items-center justify-between">
                                                    <div>
                                                        <span className="text-sm font-medium">
                                                            {assignment.employee?.name ||
                                                                assignment.asset?.asset_tag ||
                                                                'Unknown'}
                                                        </span>
                                                        <p className="text-xs text-muted-foreground">
                                                            Assigned: {assignment.assigned_at}
                                                        </p>
                                                    </div>
                                                    <div>
                                                        {assignment.revoked_at ? (
                                                            <span className="text-xs px-2 py-1 rounded bg-slate-100 dark:bg-slate-800 text-slate-700 dark:text-slate-300">
                                                                Revoked: {assignment.revoked_at}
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
                                            No seat assignments yet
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

            {/* Edit License Modal - Similar structure to Create, omitted for brevity */}
            {/* Assign Seat Modal */}
            <Dialog open={isAssignOpen} onOpenChange={setIsAssignOpen}>
                <DialogContent className="sm:max-w-lg">
                    <DialogHeader>
                        <DialogTitle className="flex items-center gap-2">
                            <UserPlus className="size-5 text-[#0057C6]" />
                            Assign License Seat
                        </DialogTitle>
                        <DialogDescription>Assign a license seat to an employee or device.</DialogDescription>
                    </DialogHeader>

                    {assigningLicense && (
                        <form onSubmit={handleAssignSeat} className="space-y-4">
                            <div className="p-3 rounded-lg border border-border bg-muted/20">
                                <span className="text-xs font-medium text-muted-foreground block mb-1">License</span>
                                <span className="text-sm font-semibold">{assigningLicense.name}</span>
                                <p className="text-xs text-muted-foreground mt-1">
                                    Available Seats:{' '}
                                    {assigningLicense.purchased_seats -
                                        (assigningLicense.active_assignments_count || 0)}
                                    /{assigningLicense.purchased_seats}
                                </p>
                            </div>

                            <div>
                                <label className="text-xs font-semibold text-foreground block mb-1.5">
                                    Assign to Employee
                                </label>
                                <select
                                    value={assignFormData.employee_id}
                                    onChange={(e) =>
                                        setAssignFormData({ ...assignFormData, employee_id: e.target.value })
                                    }
                                    className="w-full rounded-md border border-input bg-background px-3 py-2 text-sm focus:border-primary focus:outline-none"
                                    disabled={isLoadingDropdowns}
                                >
                                    <option value="">Select an employee</option>
                                    {availableEmployees.map((emp) => (
                                        <option key={emp.id} value={emp.id}>
                                            {emp.name}
                                        </option>
                                    ))}
                                </select>
                                <span className="text-xs text-muted-foreground">Or assign to a device below</span>
                            </div>

                            <div>
                                <label className="text-xs font-semibold text-foreground block mb-1.5">
                                    Assign to Device/Asset
                                </label>
                                <select
                                    value={assignFormData.asset_id}
                                    onChange={(e) =>
                                        setAssignFormData({ ...assignFormData, asset_id: e.target.value })
                                    }
                                    className="w-full rounded-md border border-input bg-background px-3 py-2 text-sm focus:border-primary focus:outline-none"
                                    disabled={isLoadingDropdowns}
                                >
                                    <option value="">Select an asset</option>
                                    {availableAssets.map((asset) => (
                                        <option key={asset.id} value={asset.id}>
                                            {asset.asset_tag} - {asset.item?.name || 'Unknown'}
                                        </option>
                                    ))}
                                </select>
                            </div>

                            <div>
                                <label className="text-xs font-semibold text-foreground block mb-1.5">Notes</label>
                                <textarea
                                    value={assignFormData.notes}
                                    onChange={(e) =>
                                        setAssignFormData({ ...assignFormData, notes: e.target.value })
                                    }
                                    className="w-full rounded-md border border-input bg-background px-3 py-2 text-sm focus:border-primary focus:outline-none"
                                    rows={2}
                                />
                            </div>

                            <DialogFooter>
                                <Button
                                    type="button"
                                    variant="outline"
                                    onClick={() => setIsAssignOpen(false)}
                                    disabled={isSubmittingAssign}
                                >
                                    Cancel
                                </Button>
                                <Button
                                    type="submit"
                                    disabled={
                                        isSubmittingAssign ||
                                        (!assignFormData.employee_id && !assignFormData.asset_id)
                                    }
                                    className="bg-[#0057C6] hover:bg-[#0046A0] text-white"
                                >
                                    {isSubmittingAssign ? 'Assigning...' : 'Assign Seat'}
                                </Button>
                            </DialogFooter>
                        </form>
                    )}
                </DialogContent>
            </Dialog>
        </AccessShell>
    );
}
