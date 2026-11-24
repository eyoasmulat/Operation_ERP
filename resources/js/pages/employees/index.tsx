
import { router, usePage } from '@inertiajs/react';
import { ChevronDown, Plus, X } from 'lucide-react';
import { useState } from 'react';
import AccessShell from '@/components/access/access-shell';
import YajraTable, { type YajraColumn } from '@/components/common/yajra-table';
import EmployeeFormModal from '@/components/hr/employee-form-modal';
import {
    AlertDialog,
    AlertDialogAction,
    AlertDialogCancel,
    AlertDialogContent,
    AlertDialogDescription,
    AlertDialogFooter,
    AlertDialogHeader,
    AlertDialogTitle,
} from '@/components/shadcn/alert-dialog';
import { Button } from '@/components/shadcn/button';
import { Checkbox } from '@/components/shadcn/checkbox';
import {
    DropdownMenu,
    DropdownMenuContent,
    DropdownMenuItem,
    DropdownMenuLabel,
    DropdownMenuSeparator,
    DropdownMenuTrigger,
} from '@/components/shadcn/dropdown-menu';
import { Label } from '@/components/shadcn/label';
import {
    Select,
    SelectContent,
    SelectItem,
    SelectTrigger,
    SelectValue,
} from '@/components/shadcn/select';
import { IconDownload } from '@/components/ui/icons';

type EmployeesPageProps = {
    filters: {
        search: string;
        status: string;
        unit: number | null;
        archived: boolean;
    };
    units: { id: number; name: string }[];
    statuses: string[];
    can: {
        create: boolean;
        viewArchived: boolean;
        manageLifecycleTemplates: boolean;
    };
};

const ALL = '__all__';

const columns: YajraColumn[] = [
    { data: 'full_name', title: 'Name' },
    { data: 'employee_number', title: 'Number' },
    { data: 'job_title', title: 'Title', searchable: false },
    { data: 'unit', title: 'Unit', searchable: false },
    { data: 'manager', title: 'Manager', searchable: false },
    { data: 'status', title: 'Status', searchable: false },
    {
        data: 'actions',
        title: 'Actions',
        orderable: false,
        searchable: false,
        className: 'text-right',
    },
];

export default function EmployeesIndex() {
    const { filters, units, statuses, can } =
        usePage<EmployeesPageProps>().props;

    const [status, setStatus] = useState(filters.status);
    const [unit, setUnit] = useState(
        filters.unit === null ? '' : String(filters.unit)
    );
    const [archived, setArchived] = useState(filters.archived);
    const [reloadKey, setReloadKey] = useState(0);

    const [form, setForm] = useState<{
        mode: 'create' | 'edit';
        id: number | null;
    } | null>(null);

    const [archiveTarget, setArchiveTarget] = useState<{
        id: number;
        name: string;
    } | null>(null);

    // Handle Employee-specific icon actions.
    // The shared YajraTable click handler remains unchanged.
    function onAction(action: string, data: DOMStringMap) {
        const id = Number(data.id);

        if (!id) {
            return;
        }

        switch (action) {
            case 'employee-view':
                router.visit(`/employees/${id}`);
                break;

            case 'employee-edit':
                if (data.canEdit === '1') {
                    setForm({
                        mode: 'edit',
                        id,
                    });
                }
                break;

            case 'employee-archive':
                if (data.canArchive === '1') {
                    setArchiveTarget({
                        id,
                        name: data.name ?? 'this employee',
                    });
                }
                break;

            case 'employee-restore':
                if (data.canRestore === '1') {
                    router.post(
                        `/employees/${id}/restore`,
                        {},
                        {
                            preserveScroll: true,
                            onSuccess: () =>
                                setReloadKey((key) => key + 1),
                        }
                    );
                }
                break;
        }
    }

    function confirmArchive() {
        if (!archiveTarget) {
            return;
        }

        router.delete(`/employees/${archiveTarget.id}`, {
            preserveScroll: true,
            onSuccess: () =>
                setReloadKey((key) => key + 1),
        });

        setArchiveTarget(null);
    }

    function handleExport(
        format: 'csv' | 'xlsx',
        queue: boolean = false
    ) {
        const searchInput = document.querySelector(
            '.yajra-table-container .dt-search input'
        ) as HTMLInputElement | null;

        const currentSearch = searchInput?.value || '';

        const params = new URLSearchParams({
            format,
            ...(status ? { status } : {}),
            ...(unit ? { unit } : {}),
            ...(archived ? { archived: '1' } : {}),
            ...(currentSearch ? { search: currentSearch } : {}),
            ...(queue ? { queue: '1' } : {}),
        });

        const exportUrl = `/employees/export?${params.toString()}`;

        if (queue) {
            router.get(
                exportUrl,
                {},
                { preserveScroll: true }
            );
        } else {
            window.location.href = exportUrl;
        }
    }

    const hasActiveFilters = Boolean(status || unit || archived);

    function clearFilters() {
        setStatus('');
        setUnit('');
        setArchived(false);
    }

    const employeeToolbar = (
        <div className="flex flex-wrap items-center gap-2">
            <Select
                value={status || ALL}
                onValueChange={(value) =>
                    setStatus(value === ALL ? '' : value)
                }
            >
                <SelectTrigger
                    size="sm"
                    aria-label="Status"
                    className="h-9 w-auto min-w-36 rounded-lg text-xs font-semibold bg-(--ait-card-header-well)"
                >
                    <SelectValue />
                </SelectTrigger>

                <SelectContent>
                    <SelectItem value={ALL}>
                        Status: All
                    </SelectItem>

                    {statuses.map((item) => (
                        <SelectItem key={item} value={item}>
                            {item}
                        </SelectItem>
                    ))}
                </SelectContent>
            </Select>

            <Select
                value={unit || ALL}
                onValueChange={(value) =>
                    setUnit(value === ALL ? '' : value)
                }
            >
                <SelectTrigger
                    size="sm"
                    aria-label="Unit"
                    className="h-9 w-auto min-w-36 rounded-lg text-xs font-semibold bg-(--ait-card-header-well)"
                >
                    <SelectValue />
                </SelectTrigger>

                <SelectContent>
                    <SelectItem value={ALL}>
                        Unit: All
                    </SelectItem>

                    {units.map((item) => (
                        <SelectItem
                            key={item.id}
                            value={String(item.id)}
                        >
                            {item.name}
                        </SelectItem>
                    ))}
                </SelectContent>
            </Select>

            {can.viewArchived && (
                <div className="flex items-center gap-1.5 px-1">
                    <Checkbox
                        id="archived-only"
                        checked={archived}
                        onCheckedChange={(checked) =>
                            setArchived(checked === true)
                        }
                    />

                    <Label
                        htmlFor="archived-only"
                        className="mb-0 cursor-pointer text-xs font-medium"
                    >
                        Archived only
                    </Label>
                </div>
            )}

            {hasActiveFilters && (
                <Button
                    variant="ghost"
                    size="sm"
                    onClick={clearFilters}
                    className="h-9 rounded-lg text-xs text-muted-foreground hover:text-foreground"
                >
                    <X className="mr-1 size-3.5" />
                    Clear
                </Button>
            )}

            <DropdownMenu>
                <DropdownMenuTrigger asChild>
                    <Button
                        variant="outline"
                        size="sm"
                        className="h-9 rounded-lg text-xs font-semibold"
                    >
                        <IconDownload className="mr-1 size-3.5" />
                        Export
                        <ChevronDown className="ml-1 size-3 opacity-60" />
                    </Button>
                </DropdownMenuTrigger>

                <DropdownMenuContent align="end" className="w-56">
                    <DropdownMenuLabel>
                        Direct Download
                    </DropdownMenuLabel>

                    <DropdownMenuItem
                        onClick={() => handleExport('csv', false)}
                    >
                        Export CSV (direct)
                    </DropdownMenuItem>

                    <DropdownMenuItem
                        onClick={() => handleExport('xlsx', false)}
                    >
                        Export Excel (direct)
                    </DropdownMenuItem>

                    <DropdownMenuSeparator />

                    <DropdownMenuLabel>
                        Background Queue (&gt; 500 rows)
                    </DropdownMenuLabel>

                    <DropdownMenuItem
                        onClick={() => handleExport('csv', true)}
                    >
                        Queue CSV export
                    </DropdownMenuItem>

                    <DropdownMenuItem
                        onClick={() => handleExport('xlsx', true)}
                    >
                        Queue Excel export
                    </DropdownMenuItem>
                </DropdownMenuContent>
            </DropdownMenu>
        </div>
    );

    return (
        <AccessShell
            variant="hero"
            title="Employees"
            description="Showing the records your role and sharing rules allow."
            actions={
                can.create && (
                    <Button
                        onClick={() =>
                            setForm({
                                mode: 'create',
                                id: null,
                            })
                        }
                    >
                        <Plus />
                        Add employee
                    </Button>
                )
            }
        >
            <YajraTable
                variant="table"
                ajaxUrl="/employees/data"
                columns={columns}
                order={[0, 'asc']}
                params={{
                    status,
                    unit,
                    archived: archived ? '1' : '',
                }}
                toolbar={employeeToolbar}
                pageLength={20}
                reloadKey={reloadKey}
                onAction={onAction}
                emptyMessage="No employee records to show."
                searchPlaceholder="Search by name, number or email"
            />

            <EmployeeFormModal
                open={form !== null}
                onOpenChange={(open) =>
                    !open && setForm(null)
                }
                mode={form?.mode ?? 'create'}
                employeeId={form?.id}
            />

            <AlertDialog
                open={archiveTarget !== null}
                onOpenChange={(open) =>
                    !open && setArchiveTarget(null)
                }
            >
                <AlertDialogContent>
                    <AlertDialogHeader>
                        <AlertDialogTitle>
                            Archive {archiveTarget?.name}?
                        </AlertDialogTitle>

                        <AlertDialogDescription>
                            The record is hidden from the list but
                            nothing is deleted, and any login account
                            is unchanged. You can restore it at any time.
                        </AlertDialogDescription>
                    </AlertDialogHeader>

                    <AlertDialogFooter>
                        <AlertDialogCancel>
                            Cancel
                        </AlertDialogCancel>

                        <AlertDialogAction onClick={confirmArchive}>
                            Archive
                        </AlertDialogAction>
                    </AlertDialogFooter>
                </AlertDialogContent>
            </AlertDialog>
        </AccessShell>
    );
}
