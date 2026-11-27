import React, { useState, useMemo, useEffect } from 'react';
import { usePage, Head } from '@inertiajs/react';
import {
    Plus,
    RefreshCw,
    Filter,
    CheckCircle2,
    AlertCircle,
    Eye,
    UserPlus,
    PackageCheck,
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

type AvailableAsset = {
    id: number;
    asset_tag: string;
    status?: string;
    item?: { id?: number; sku?: string; name: string };
};

type AssignmentDetail = {
    id: number;
    asset_id: number;
    employee_id: number;
    assigned_at: string;
    expected_return_at?: string | null;
    returned_at?: string | null;
    return_condition?: string | null;
    return_notes?: string | null;
    notes?: string | null;
    asset?: {
        id: number;
        asset_tag: string;
        item?: {
            id: number;
            sku: string;
            name: string;
        };
    };
    employee?: {
        id: number;
        name: string;
        email?: string;
    };
    issuer?: {
        id: number;
        name: string;
    };
    receiver?: {
        id: number;
        name: string;
    };
};

type PageProps = {
    employees: Employee[];
    available_assets?: AvailableAsset[];
    stats?: Stat[];
    can: {
        assign: boolean;
        return: boolean;
    };
};

const columns: YajraColumn[] = [
    { data: 'asset_info', title: 'Asset Tag & Item' },
    { data: 'employee_name', title: 'Employee' },
    { data: 'assigned_at', title: 'Assigned Date' },
    { data: 'return_info', title: 'Return Info' },
    { data: 'status_badge', title: 'Status' },
    { data: 'actions', title: 'Actions', orderable: false, searchable: false, className: 'text-right' },
];

export default function AssetAssignmentsIndex() {
    const { employees, available_assets = [], stats, can } = usePage<PageProps>().props;

    const [reloadKey, setReloadKey] = useState(0);

    // Filters
    const [filterEmployee, setFilterEmployee] = useState<string>('');
    const [filterStatus, setFilterStatus] = useState<string>('');

    // Messages
    const [statusMessage, setStatusMessage] = useState<string | null>(null);
    const [errorMessage, setErrorMessage] = useState<string | null>(null);

    // View Modal
    const [viewAssignment, setViewAssignment] = useState<AssignmentDetail | null>(null);
    const [isViewOpen, setIsViewOpen] = useState(false);

    // Assign Modal
    const [isAssignOpen, setIsAssignOpen] = useState(false);
    const [assignFormData, setAssignFormData] = useState({
        asset_id: '',
        employee_id: employees[0]?.id ? String(employees[0].id) : '',
        expected_return_at: '',
        notes: '',
    });
    const [assignErrors, setAssignErrors] = useState<Record<string, string>>({});
    const [isSubmittingAssign, setIsSubmittingAssign] = useState(false);

    // Return Modal
    const [isReturnOpen, setIsReturnOpen] = useState(false);
    const [returningAssignment, setReturningAssignment] = useState<AssignmentDetail | null>(null);
    const [returnFormData, setReturnFormData] = useState({
        return_condition: 'good',
        return_notes: '',
    });
    const [returnErrors, setReturnErrors] = useState<Record<string, string>>({});
    const [isSubmittingReturn, setIsSubmittingReturn] = useState(false);

    // Available assets for assignment
    const [availableAssets, setAvailableAssets] = useState<AvailableAsset[]>(available_assets || []);
    const [isLoadingAssets, setIsLoadingAssets] = useState(false);

    // Dynamic ajaxUrl based on active dropdown filters
    const ajaxUrl = useMemo(() => {
        const params = new URLSearchParams();
        if (filterEmployee) params.set('employee_id', filterEmployee);
        if (filterStatus) params.set('status', filterStatus);
        const query = params.toString();
        return query ? `/inventory/asset-assignments/data?${query}` : '/inventory/asset-assignments/data';
    }, [filterEmployee, filterStatus]);

    // Fetch available assets for assignment
    const fetchAvailableAssets = () => {
        setIsLoadingAssets(true);
        fetch('/inventory/asset-assignments/available-assets', {
            headers: {
                Accept: 'application/json',
                'X-Requested-With': 'XMLHttpRequest',
            },
        })
            .then(async (res) => {
                if (!res.ok) {
                    return fetch('/inventory/assets?status=available', {
                        headers: {
                            Accept: 'application/json',
                            'X-Requested-With': 'XMLHttpRequest',
                        },
                    }).then((r) => r.json());
                }
                return res.json();
            })
            .then((data) => {
                const list = Array.isArray(data) ? data : (data.assets || data.data || []);
                setAvailableAssets(list);
            })
            .catch((err) => {
                setErrorMessage(err.message || 'Failed to fetch available assets');
            })
            .finally(() => {
                setIsLoadingAssets(false);
            });
    };

    // Ensure assets are loaded if props were empty
    useEffect(() => {
        if (!availableAssets || availableAssets.length === 0) {
            fetchAvailableAssets();
        }
    }, []);

    // Open Assign Modal
    const openAssignModal = () => {
        setAssignFormData({
            asset_id: '',
            employee_id: employees[0]?.id ? String(employees[0].id) : '',
            expected_return_at: '',
            notes: '',
        });
        setAssignErrors({});
        setIsAssignOpen(true);
        fetchAvailableAssets();
    };

    // Handle Assign Asset
    const handleAssign = (e: React.FormEvent) => {
        e.preventDefault();
        setIsSubmittingAssign(true);
        setAssignErrors({});
        setStatusMessage(null);
        setErrorMessage(null);

        const csrfToken = document.querySelector('meta[name="csrf-token"]')?.getAttribute('content') || '';

        fetch('/inventory/asset-assignments', {
            method: 'POST',
            headers: {
                'Content-Type': 'application/json',
                Accept: 'application/json',
                'X-Requested-With': 'XMLHttpRequest',
                'X-CSRF-TOKEN': csrfToken,
            },
            body: JSON.stringify({
                asset_id: Number(assignFormData.asset_id),
                employee_id: Number(assignFormData.employee_id),
                expected_return_at: assignFormData.expected_return_at || null,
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
                setStatusMessage(data.message || 'Asset assigned successfully.');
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

    // Open View Assignment Modal
    const openViewModal = (id: number) => {
        setStatusMessage(null);
        setErrorMessage(null);

        fetch(`/inventory/asset-assignments/${id}`, {
            headers: {
                Accept: 'application/json',
                'X-Requested-With': 'XMLHttpRequest',
            },
        })
            .then(async (res) => {
                if (!res.ok) throw new Error('Failed to load assignment details');
                return res.json();
            })
            .then((data) => {
                setViewAssignment(data.assignment);
                setIsViewOpen(true);
            })
            .catch((err) => {
                setErrorMessage(err.message || 'Failed to fetch assignment');
            });
    };

    // Open Return Modal
    const openReturnModal = (id: number) => {
        setStatusMessage(null);
        setErrorMessage(null);

        fetch(`/inventory/asset-assignments/${id}`, {
            headers: {
                Accept: 'application/json',
                'X-Requested-With': 'XMLHttpRequest',
            },
        })
            .then(async (res) => {
                if (!res.ok) throw new Error('Failed to load assignment for return');
                return res.json();
            })
            .then((data) => {
                setReturningAssignment(data.assignment);
                setReturnFormData({
                    return_condition: 'good',
                    return_notes: '',
                });
                setReturnErrors({});
                setIsReturnOpen(true);
            })
            .catch((err) => {
                setErrorMessage(err.message || 'Failed to load assignment');
            });
    };

    // Handle Process Return
    const handleReturn = (e: React.FormEvent) => {
        e.preventDefault();
        if (!returningAssignment) return;

        setIsSubmittingReturn(true);
        setReturnErrors({});
        setStatusMessage(null);
        setErrorMessage(null);

        const csrfToken = document.querySelector('meta[name="csrf-token"]')?.getAttribute('content') || '';

        fetch(`/inventory/asset-assignments/${returningAssignment.id}/return`, {
            method: 'POST',
            headers: {
                'Content-Type': 'application/json',
                Accept: 'application/json',
                'X-Requested-With': 'XMLHttpRequest',
                'X-CSRF-TOKEN': csrfToken,
            },
            body: JSON.stringify({
                return_condition: returnFormData.return_condition,
                return_notes: returnFormData.return_notes || null,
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
                setIsReturnOpen(false);
                setStatusMessage(data.message || 'Asset returned successfully.');
                setReloadKey((prev) => prev + 1);
            })
            .catch((err) => {
                if (err.errors) {
                    setReturnErrors(
                        Object.fromEntries(
                            Object.entries(err.errors).map(([k, v]) => [k, Array.isArray(v) ? v[0] : String(v)])
                        )
                    );
                } else if (err.message) {
                    setErrorMessage(err.message);
                }
            })
            .finally(() => {
                setIsSubmittingReturn(false);
            });
    };

    // Action Dispatcher for YajraTable
    const handleAction = (action: string, dataset: DOMStringMap) => {
        const id = Number(dataset.id);
        if (!id) return;

        if (action === 'view') {
            openViewModal(id);
        } else if (action === 'return') {
            openReturnModal(id);
        }
    };

    return (
        <AccessShell
            title="Asset Assignments"
            description="Manage asset assignments to employees, track returns, and monitor overdue items."
            breadcrumbs={[
                { label: 'Inventory' },
                { label: 'Assets', href: '/inventory/assets' },
                { label: 'Assignments' },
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
                    {can.assign && (
                        <Button
                            size="sm"
                            onClick={openAssignModal}
                            className="gap-1.5 bg-[#0057C6] hover:bg-[#0046A0] text-white"
                        >
                            <UserPlus className="size-4" />
                            Assign Asset
                        </Button>
                    )}
                </div>
            }
        >
            <Head title="Asset Assignments - Inventory" />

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
                        Filter Assignments
                    </div>
                    <div className="grid grid-cols-2 md:grid-cols-2 gap-3">
                        {/* Employee Dropdown */}
                        <div>
                            <label className="text-[11px] font-medium text-muted-foreground block mb-1">
                                Employee
                            </label>
                            <select
                                value={filterEmployee}
                                onChange={(e) => {
                                    setFilterEmployee(e.target.value);
                                    setReloadKey((prev) => prev + 1);
                                }}
                                className="w-full rounded-md border border-input bg-background px-2.5 py-1.5 text-xs focus:border-primary focus:outline-none"
                            >
                                <option value="">All Employees</option>
                                {employees.map((emp) => (
                                    <option key={emp.id} value={emp.id}>
                                        {emp.name}
                                    </option>
                                ))}
                            </select>
                        </div>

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
                                <option value="returned">Returned</option>
                                <option value="overdue">Overdue</option>
                            </select>
                        </div>
                    </div>
                </div>

                <YajraTable
                    ajaxUrl={ajaxUrl}
                    columns={columns}
                    order={[2, 'desc']}
                    pageLength={20}
                    reloadKey={reloadKey}
                    searchPlaceholder="Search assignments by asset tag or employee..."
                    onAction={handleAction}
                />
            </div>

            {/* Assign Asset Modal */}
            <Dialog open={isAssignOpen} onOpenChange={setIsAssignOpen}>
                <DialogContent className="sm:max-w-lg">
                    <DialogHeader>
                        <DialogTitle className="flex items-center gap-2">
                            <UserPlus className="size-5 text-[#0057C6]" />
                            Assign Asset to Employee
                        </DialogTitle>
                        <DialogDescription>
                            Assign an available asset to an employee for use.
                        </DialogDescription>
                    </DialogHeader>

                    <form onSubmit={handleAssign} className="space-y-4">
                        <div>
                            <label className="text-xs font-semibold text-foreground block mb-1.5">
                                Asset <span className="text-destructive">*</span>
                            </label>
                            <select
                                value={assignFormData.asset_id}
                                onChange={(e) => setAssignFormData({ ...assignFormData, asset_id: e.target.value })}
                                className="w-full rounded-md border border-input bg-background px-3 py-2 text-sm focus:border-primary focus:outline-none"
                                required
                                disabled={isLoadingAssets}
                            >
                                <option value="">
                                    {isLoadingAssets ? 'Loading available assets...' : '-- Select an Available Asset --'}
                                </option>
                                {availableAssets.map((asset) => (
                                    <option key={asset.id} value={asset.id}>
                                        {asset.asset_tag} — {asset.item?.name || 'Hardware Asset'} ({asset.status || 'available'})
                                    </option>
                                ))}
                            </select>
                            {availableAssets.length === 0 && !isLoadingAssets && (
                                <p className="mt-1.5 text-xs text-amber-600 dark:text-amber-400">
                                    No available assets found. Registered assets must be in <em>Available</em> or <em>Received</em> status. You can register an asset in the <a href="/inventory/assets" className="underline font-semibold">Asset Registry</a>.
                                </p>
                            )}
                            {assignErrors.asset_id && (
                                <span className="text-xs text-destructive">{assignErrors.asset_id}</span>
                            )}
                        </div>

                        <div>
                            <label className="text-xs font-semibold text-foreground block mb-1.5">
                                Employee <span className="text-destructive">*</span>
                            </label>
                            <select
                                value={assignFormData.employee_id}
                                onChange={(e) =>
                                    setAssignFormData({ ...assignFormData, employee_id: e.target.value })
                                }
                                className="w-full rounded-md border border-input bg-background px-3 py-2 text-sm focus:border-primary focus:outline-none"
                                required
                            >
                                {employees.map((emp) => (
                                    <option key={emp.id} value={emp.id}>
                                        {emp.name}
                                    </option>
                                ))}
                            </select>
                            {assignErrors.employee_id && (
                                <span className="text-xs text-destructive">{assignErrors.employee_id}</span>
                            )}
                        </div>

                        <div>
                            <label className="text-xs font-semibold text-foreground block mb-1.5">
                                Expected Return Date
                            </label>
                            <input
                                type="date"
                                value={assignFormData.expected_return_at}
                                onChange={(e) =>
                                    setAssignFormData({ ...assignFormData, expected_return_at: e.target.value })
                                }
                                className="w-full rounded-md border border-input bg-background px-3 py-2 text-sm focus:border-primary focus:outline-none"
                            />
                            {assignErrors.expected_return_at && (
                                <span className="text-xs text-destructive">{assignErrors.expected_return_at}</span>
                            )}
                        </div>

                        <div>
                            <label className="text-xs font-semibold text-foreground block mb-1.5">Notes</label>
                            <textarea
                                value={assignFormData.notes}
                                onChange={(e) => setAssignFormData({ ...assignFormData, notes: e.target.value })}
                                className="w-full rounded-md border border-input bg-background px-3 py-2 text-sm focus:border-primary focus:outline-none"
                                rows={3}
                                placeholder="Additional notes about this assignment..."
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
                                disabled={isSubmittingAssign || !assignFormData.asset_id}
                                className="bg-[#0057C6] hover:bg-[#0046A0] text-white"
                            >
                                {isSubmittingAssign ? 'Assigning...' : 'Assign Asset'}
                            </Button>
                        </DialogFooter>
                    </form>
                </DialogContent>
            </Dialog>

            {/* View Assignment Modal */}
            <Dialog open={isViewOpen} onOpenChange={setIsViewOpen}>
                <DialogContent className="sm:max-w-lg">
                    <DialogHeader>
                        <DialogTitle className="flex items-center gap-2">
                            <Eye className="size-5 text-[#0057C6]" />
                            Assignment Details
                        </DialogTitle>
                        <DialogDescription>Complete information about this asset assignment.</DialogDescription>
                    </DialogHeader>

                    {viewAssignment && (
                        <div className="space-y-4">
                            <div className="p-3 rounded-lg border border-border bg-muted/20">
                                <span className="text-xs font-medium text-muted-foreground block mb-1">Asset</span>
                                <span className="text-sm font-semibold font-mono">
                                    {viewAssignment.asset?.asset_tag}
                                </span>
                                <p className="text-xs text-muted-foreground">
                                    {viewAssignment.asset?.item?.name || 'Unknown Item'}
                                </p>
                            </div>

                            <div className="grid grid-cols-2 gap-4">
                                <div>
                                    <span className="text-xs font-medium text-muted-foreground block mb-1">
                                        Employee
                                    </span>
                                    <span className="text-sm">{viewAssignment.employee?.name}</span>
                                </div>
                                <div>
                                    <span className="text-xs font-medium text-muted-foreground block mb-1">
                                        Assigned Date
                                    </span>
                                    <span className="text-sm">{viewAssignment.assigned_at}</span>
                                </div>
                                <div>
                                    <span className="text-xs font-medium text-muted-foreground block mb-1">
                                        Expected Return
                                    </span>
                                    <span className="text-sm">{viewAssignment.expected_return_at || 'Not set'}</span>
                                </div>
                                <div>
                                    <span className="text-xs font-medium text-muted-foreground block mb-1">
                                        Assigned By
                                    </span>
                                    <span className="text-sm">{viewAssignment.issuer?.name || '—'}</span>
                                </div>
                                {viewAssignment.returned_at && (
                                    <>
                                        <div>
                                            <span className="text-xs font-medium text-muted-foreground block mb-1">
                                                Returned Date
                                            </span>
                                            <span className="text-sm">{viewAssignment.returned_at}</span>
                                        </div>
                                        <div>
                                            <span className="text-xs font-medium text-muted-foreground block mb-1">
                                                Received By
                                            </span>
                                            <span className="text-sm">{viewAssignment.receiver?.name || '—'}</span>
                                        </div>
                                        <div>
                                            <span className="text-xs font-medium text-muted-foreground block mb-1">
                                                Return Condition
                                            </span>
                                            <span className="text-sm capitalize">
                                                {viewAssignment.return_condition || '—'}
                                            </span>
                                        </div>
                                    </>
                                )}
                            </div>

                            {viewAssignment.notes && (
                                <div>
                                    <span className="text-xs font-medium text-muted-foreground block mb-1">
                                        Assignment Notes
                                    </span>
                                    <p className="text-sm whitespace-pre-wrap">{viewAssignment.notes}</p>
                                </div>
                            )}

                            {viewAssignment.return_notes && (
                                <div>
                                    <span className="text-xs font-medium text-muted-foreground block mb-1">
                                        Return Notes
                                    </span>
                                    <p className="text-sm whitespace-pre-wrap">{viewAssignment.return_notes}</p>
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

            {/* Process Return Modal */}
            <Dialog open={isReturnOpen} onOpenChange={setIsReturnOpen}>
                <DialogContent className="sm:max-w-lg">
                    <DialogHeader>
                        <DialogTitle className="flex items-center gap-2">
                            <PackageCheck className="size-5 text-[#0057C6]" />
                            Process Asset Return
                        </DialogTitle>
                        <DialogDescription>Record the return of this asset and its condition.</DialogDescription>
                    </DialogHeader>

                    {returningAssignment && (
                        <form onSubmit={handleReturn} className="space-y-4">
                            <div className="p-3 rounded-lg border border-border bg-muted/20">
                                <span className="text-xs font-medium text-muted-foreground block mb-1">Asset</span>
                                <span className="text-sm font-semibold font-mono">
                                    {returningAssignment.asset?.asset_tag}
                                </span>
                                <p className="text-xs text-muted-foreground">
                                    {returningAssignment.asset?.item?.name || 'Unknown Item'}
                                </p>
                                <p className="text-xs text-muted-foreground mt-2">
                                    <span className="font-medium">Employee:</span> {returningAssignment.employee?.name}
                                </p>
                            </div>

                            <div>
                                <label className="text-xs font-semibold text-foreground block mb-1.5">
                                    Return Condition <span className="text-destructive">*</span>
                                </label>
                                <select
                                    value={returnFormData.return_condition}
                                    onChange={(e) =>
                                        setReturnFormData({ ...returnFormData, return_condition: e.target.value })
                                    }
                                    className="w-full rounded-md border border-input bg-background px-3 py-2 text-sm focus:border-primary focus:outline-none"
                                    required
                                >
                                    <option value="good">Good</option>
                                    <option value="fair">Fair</option>
                                    <option value="damaged">Damaged</option>
                                    <option value="unusable">Unusable</option>
                                </select>
                                {returnErrors.return_condition && (
                                    <span className="text-xs text-destructive">{returnErrors.return_condition}</span>
                                )}
                            </div>

                            <div>
                                <label className="text-xs font-semibold text-foreground block mb-1.5">
                                    Return Notes
                                </label>
                                <textarea
                                    value={returnFormData.return_notes}
                                    onChange={(e) =>
                                        setReturnFormData({ ...returnFormData, return_notes: e.target.value })
                                    }
                                    className="w-full rounded-md border border-input bg-background px-3 py-2 text-sm focus:border-primary focus:outline-none"
                                    rows={3}
                                    placeholder="Condition notes, issues found, etc..."
                                />
                            </div>

                            <DialogFooter>
                                <Button
                                    type="button"
                                    variant="outline"
                                    onClick={() => setIsReturnOpen(false)}
                                    disabled={isSubmittingReturn}
                                >
                                    Cancel
                                </Button>
                                <Button
                                    type="submit"
                                    disabled={isSubmittingReturn}
                                    className="bg-[#0057C6] hover:bg-[#0046A0] text-white"
                                >
                                    {isSubmittingReturn ? 'Processing...' : 'Process Return'}
                                </Button>
                            </DialogFooter>
                        </form>
                    )}
                </DialogContent>
            </Dialog>
        </AccessShell>
    );
}
