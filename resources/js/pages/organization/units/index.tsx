import { Link, router, usePage } from '@inertiajs/react';
import { Archive, ArchiveRestore, ExternalLink, Pencil, Plus, Tags } from 'lucide-react';
import { useState } from 'react';
import AccessShell from '@/components/access/access-shell';
import RowActionMenu from '@/components/common/row-action-menu';
import YajraTable, { type YajraColumn } from '@/components/common/yajra-table';
import UnitFormModal from '@/components/organization/unit-form-modal';
import {
    AlertDialog,
    AlertDialogAction,
    AlertDialogCancel,
    AlertDialogContent,
    AlertDialogDescription,
    AlertDialogFooter,
    AlertDialogHeader,
    AlertDialogTitle,
} from '../../../components/shadcn/alert-dialog';
import { Button } from '../../../components/shadcn/button';
import {
    DropdownMenu,
    DropdownMenuContent,
    DropdownMenuItem,
    DropdownMenuLabel,
    DropdownMenuSeparator,
    DropdownMenuTrigger,
} from '../../../components/shadcn/dropdown-menu';
import { IconDownload } from '../../../components/ui/icons';

type UnitsPageProps = {
    types: { key: string; label: string }[];
    is_unit_lead: boolean;
    can: { create: boolean; createRole: boolean; update: boolean; deactivate: boolean; manageTypes: boolean };
};

type RowMenu = { id: number; name: string; canEdit: boolean; canToggle: boolean; isActive: boolean; rect: DOMRect };

const STATUSES = [
    { value: 'active', label: 'Active' },
    { value: 'scheduled', label: 'Scheduled' },
    { value: 'ended', label: 'Ended' },
    { value: 'inactive', label: 'Inactive' },
];

const columns: YajraColumn[] = [
    { data: 'name', title: 'Unit' },
    { data: 'code', title: 'Code' },
    { data: 'type_label', title: 'Type', searchable: false },
    { data: 'lead', title: 'Lead', searchable: false },
    { data: 'runs', title: 'Runs', orderable: false, searchable: false },
    { data: 'parent', title: 'Parent' },
    { data: 'members_count', title: 'People', searchable: false },
    { data: 'status', title: 'Status', searchable: false },
    { data: 'actions', title: 'Actions', orderable: false, searchable: false, className: 'text-right' },
];

export default function UnitsIndex() {
    const { types, can, is_unit_lead } = usePage<UnitsPageProps>().props;
    const [type, setType] = useState('');
    const [status, setStatus] = useState('');
    const [reloadKey, setReloadKey] = useState(0);

    const [menu, setMenu] = useState<RowMenu | null>(null);
    const [form, setForm] = useState<{ mode: 'create' | 'edit'; id: number | null } | null>(null);
    const [deactivateTarget, setDeactivateTarget] = useState<{ id: number; name: string } | null>(null);

    const hasActiveFilters = Boolean(type || status);

    function handleClearFilters() {
        setType('');
        setStatus('');
        const searchInput = document.querySelector('.yajra-table-container .dt-search input') as HTMLInputElement | null;
        if (searchInput && searchInput.value) {
            searchInput.value = '';
            searchInput.dispatchEvent(new Event('input', { bubbles: true }));
        }
    }

    function handleExport(format: 'csv' | 'xlsx') {
        const searchInput = document.querySelector('.yajra-table-container .dt-search input') as HTMLInputElement | null;
        const currentSearch = searchInput?.value || '';

        const params = new URLSearchParams({
            format,
            ...(type ? { type } : {}),
            ...(status ? { status } : {}),
            ...(currentSearch ? { search: currentSearch } : {}),
        });

        window.location.href = `/organization/units/export?${params.toString()}`;
    }

    function onAction(action: string, data: DOMStringMap, element: HTMLElement) {
        if (action === 'edit') {
            setForm({ mode: 'edit', id: Number(data.id) });
            return;
        }

        if (action === 'deactivate') {
            setDeactivateTarget({ id: Number(data.id), name: data.name ?? '' });
            return;
        }

        if (action === 'activate') {
            router.post(`/organization/units/${data.id}/activate`, {}, { preserveScroll: true, onSuccess: reload });
            return;
        }

        if (action !== 'row-menu') {
            return;
        }

        setMenu({
            id: Number(data.id),
            name: data.name ?? '',
            canEdit: data.canEdit === '1',
            canToggle: data.canToggle === '1',
            isActive: data.isActive === '1',
            rect: element.getBoundingClientRect(),
        });
    }

    function reload() {
        setReloadKey((key) => key + 1);
    }

    function confirmDeactivate() {
        if (!deactivateTarget) {
            return;
        }

        router.post(`/organization/units/${deactivateTarget.id}/deactivate`, {}, { preserveScroll: true, onSuccess: reload });
        setDeactivateTarget(null);
    }

    const toolbar = (
        <div className="flex flex-wrap items-center gap-2">
            {/* Type Filter */}
            <select
                aria-label="Filter by Type"
                value={type}
                onChange={(e) => setType(e.target.value)}
                className="h-10 rounded-[10px] border border-input bg-(--ait-card-header-well) px-3 text-xs font-semibold text-foreground focus:border-ring focus:ring-3 focus:ring-ring/15 focus:outline-none"
            >
                <option value="">Type: All</option>
                {types.map((option) => (
                    <option key={option.key} value={option.key}>
                        {option.label}
                    </option>
                ))}
            </select>

            {/* Status Filter */}
            <select
                aria-label="Filter by Status"
                value={status}
                onChange={(e) => setStatus(e.target.value)}
                className="h-10 rounded-[10px] border border-input bg-(--ait-card-header-well) px-3 text-xs font-semibold text-foreground focus:border-ring focus:ring-3 focus:ring-ring/15 focus:outline-none"
            >
                <option value="">Status: All</option>
                {STATUSES.map((option) => (
                    <option key={option.value} value={option.value}>
                        {option.label}
                    </option>
                ))}
            </select>

            {/* Clear Filters */}
            {hasActiveFilters && (
                <button
                    type="button"
                    onClick={handleClearFilters}
                    className="h-10 px-2 text-xs font-medium text-muted-foreground hover:text-foreground underline underline-offset-4"
                >
                    Clear filters
                </button>
            )}

            {/* Export Dropdown */}
            <DropdownMenu>
                <DropdownMenuTrigger asChild>
                    <Button
                        variant="outline"
                        size="sm"
                        className="h-10 gap-2 rounded-[10px] border-input bg-(--ait-card-header-well) px-3 text-xs font-semibold text-foreground hover:bg-accent focus-visible:ring-3 focus-visible:ring-ring/15"
                    >
                        <IconDownload className="size-3.5 text-muted-foreground" />
                        <span>Export</span>
                    </Button>
                </DropdownMenuTrigger>
                <DropdownMenuContent align="end" className="w-48">
                    <DropdownMenuLabel className="text-xs font-semibold">Direct Download</DropdownMenuLabel>
                    <DropdownMenuItem onClick={() => handleExport('csv')} className="cursor-pointer text-xs">
                        Download CSV (.csv)
                    </DropdownMenuItem>
                    <DropdownMenuItem onClick={() => handleExport('xlsx')} className="cursor-pointer text-xs">
                        Download Excel (.xlsx)
                    </DropdownMenuItem>
                </DropdownMenuContent>
            </DropdownMenu>
        </div>
    );

    return (
        <AccessShell
            variant="hero"
            title={is_unit_lead ? 'Unit Management' : 'Organizational Units'}
            description={is_unit_lead
                ? 'Create child units, move parent members into teams, and manage delegated roles.'
                : 'Departments, teams, projects and temporary working groups, and how they fit together.'}
            actions={
                <>
                    {can.createRole && (
                        <Button variant="outline" asChild>
                            <Link href="/access/roles/create">
                                <Plus /> Create role
                            </Link>
                        </Button>
                    )}
                    <Button variant="outline" asChild>
                        <Link href="/organization/types">
                            <Tags /> Unit types
                        </Link>
                    </Button>
                    {can.create && (
                        <Button onClick={() => setForm({ mode: 'create', id: null })}>
                            <Plus /> Add unit
                        </Button>
                    )}
                </>
            }
        >
            <YajraTable
                ajaxUrl="/organization/units/data"
                columns={columns}
                order={null}
                pageLength={25}
                variant="table"
                toolbar={toolbar}
                params={{ type, status }}
                reloadKey={reloadKey}
                onAction={onAction}
                emptyMessage="No units yet."
                searchPlaceholder="Search by unit name, code or parent"
            />

            {menu && (
                <RowActionMenu rect={menu.rect} onClose={() => setMenu(null)}>
                    <DropdownMenuItem asChild>
                        <Link href={`/organization/units/${menu.id}/edit`}>
                            <ExternalLink /> View detail page
                        </Link>
                    </DropdownMenuItem>
                    {menu.canEdit && (
                        <DropdownMenuItem onSelect={() => setForm({ mode: 'edit', id: menu.id })}>
                            <Pencil /> Quick edit
                        </DropdownMenuItem>
                    )}
                    {menu.canToggle && (
                        <>
                            <DropdownMenuSeparator />
                            {menu.isActive ? (
                                <DropdownMenuItem onSelect={() => setDeactivateTarget({ id: menu.id, name: menu.name })} className="text-destructive focus:text-destructive">
                                    <Archive /> Deactivate
                                </DropdownMenuItem>
                            ) : (
                                <DropdownMenuItem onSelect={() => router.post(`/organization/units/${menu.id}/activate`, {}, { preserveScroll: true, onSuccess: reload })}>
                                    <ArchiveRestore /> Reactivate
                                </DropdownMenuItem>
                            )}
                        </>
                    )}
                </RowActionMenu>
            )}

            {form && (
                <UnitFormModal
                    mode={form.mode}
                    unitId={form.id}
                    open
                    onOpenChange={(open) => !open && setForm(null)}
                    onSaved={reload}
                />
            )}

            <AlertDialog open={deactivateTarget !== null} onOpenChange={(open) => !open && setDeactivateTarget(null)}>
                <AlertDialogContent>
                    <AlertDialogHeader>
                        <AlertDialogTitle>Deactivate unit?</AlertDialogTitle>
                        <AlertDialogDescription>
                            Are you sure you want to deactivate {deactivateTarget?.name}? It will no longer be available for new assignments.
                        </AlertDialogDescription>
                    </AlertDialogHeader>
                    <AlertDialogFooter>
                        <AlertDialogCancel>Cancel</AlertDialogCancel>
                        <AlertDialogAction onClick={confirmDeactivate} className="bg-destructive text-destructive-foreground hover:bg-destructive/90">
                            Deactivate
                        </AlertDialogAction>
                    </AlertDialogFooter>
                </AlertDialogContent>
            </AlertDialog>
        </AccessShell>
    );
}
