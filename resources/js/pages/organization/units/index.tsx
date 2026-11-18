
import { Link, router, usePage } from '@inertiajs/react';
import { useEffect, useState } from 'react';
import AccessShell from '@/components/access/access-shell';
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
    DropdownMenuTrigger,
} from '../../../components/shadcn/dropdown-menu';
import { IconDownload } from '../../../components/ui/icons';

type UnitsPageProps = {
    types: { key: string; label: string }[];
    can: {
        create: boolean;
        update: boolean;
        deactivate: boolean;
        manageTypes: boolean;
    };
};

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
    {
        data: 'actions',
        title: 'Actions',
        orderable: false,
        searchable: false,
        className: 'text-right',
    },
];

export default function UnitsIndex() {
    const { types, can } = usePage<UnitsPageProps>().props;

    const [type, setType] = useState('');
    const [status, setStatus] = useState('');
    const [reloadKey, setReloadKey] = useState(0);

    const [form, setForm] = useState<{
        mode: 'create' | 'edit';
        id: number | null;
    } | null>(null);

    const [deactivateTarget, setDeactivateTarget] = useState<{
        id: number;
        name: string;
    } | null>(null);

    // Change only the unit View icon.
    useEffect(() => {
        const container = document.querySelector(
            '.yajra-table-container',
        );

        if (!container) return;

        const updateViewIcons = () => {
            const buttons = container.querySelectorAll<HTMLButtonElement>(
                'button[data-action="unit-view"]',
            );

            buttons.forEach((button) => {
                const svg = button.querySelector('svg');

                if (!svg || svg.dataset.eyeUpdated === 'true') {
                    return;
                }

                svg.dataset.eyeUpdated = 'true';
                svg.setAttribute('viewBox', '0 0 24 24');
                svg.setAttribute('fill', 'none');
                svg.setAttribute('stroke', 'currentColor');
                svg.setAttribute('stroke-width', '2');
                svg.setAttribute('stroke-linecap', 'round');
                svg.setAttribute('stroke-linejoin', 'round');
                svg.setAttribute('aria-hidden', 'true');

                const path = document.createElementNS(
                    'http://www.w3.org/2000/svg',
                    'path',
                );

                path.setAttribute(
                    'd',
                    'M2.062 12.348a1 1 0 0 1 0-.696 10.75 10.75 0 0 1 19.876 0 1 1 0 0 1 0 .696 10.75 10.75 0 0 1-19.876 0',
                );

                const circle = document.createElementNS(
                    'http://www.w3.org/2000/svg',
                    'circle',
                );

                circle.setAttribute('cx', '12');
                circle.setAttribute('cy', '12');
                circle.setAttribute('r', '3');

                svg.replaceChildren(path, circle);
            });
        };

        updateViewIcons();

        const observer = new MutationObserver(() => {
            updateViewIcons();
        });

        observer.observe(container, {
            childList: true,
            subtree: true,
        });

        return () => observer.disconnect();
    }, []);

    const hasActiveFilters = Boolean(type || status);

    function handleClearFilters() {
        setType('');
        setStatus('');

        const searchInput = document.querySelector(
            '.yajra-table-container .dt-search input',
        ) as HTMLInputElement | null;

        if (searchInput && searchInput.value) {
            searchInput.value = '';
            searchInput.dispatchEvent(
                new Event('input', { bubbles: true }),
            );
        }
    }

    function handleExport(format: 'csv' | 'xlsx') {
        const searchInput = document.querySelector(
            '.yajra-table-container .dt-search input',
        ) as HTMLInputElement | null;

        const currentSearch = searchInput?.value || '';

        const params = new URLSearchParams({
            format,
            ...(type ? { type } : {}),
            ...(status ? { status } : {}),
            ...(currentSearch ? { search: currentSearch } : {}),
        });

        window.location.href = `/organization/units/export?${params.toString()}`;
    }

    function reload() {
        setReloadKey((key) => key + 1);
    }

    function onAction(action: string, data: DOMStringMap) {
        const id = Number(data.id);

        if (!id) return;

        const canEdit = data.canEdit ?? data.canedit;
        const canToggle = data.canToggle ?? data.cantoggle;
        const unitName = data.name || 'this unit';

        if (action === 'unit-view') {
            router.visit(`/organization/units/${id}/edit`);
            return;
        }

        if (action === 'unit-edit') {
            if (canEdit === '1') {
                setForm({ mode: 'edit', id });
            }
            return;
        }

        if (action === 'unit-deactivate') {
            if (canToggle === '1') {
                setDeactivateTarget({
                    id,
                    name: unitName,
                });
            }
            return;
        }

        if (action === 'unit-reactivate') {
            if (canToggle === '1') {
                router.post(
                    `/organization/units/${id}/activate`,
                    {},
                    {
                        preserveScroll: true,
                        onSuccess: reload,
                    },
                );
            }
        }
    }

    function confirmDeactivate() {
        if (!deactivateTarget) return;

        router.post(
            `/organization/units/${deactivateTarget.id}/deactivate`,
            {},
            {
                preserveScroll: true,
                onSuccess: reload,
            },
        );

        setDeactivateTarget(null);
    }

    const toolbar = (
        <div className="flex flex-wrap items-center gap-2">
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

            {hasActiveFilters && (
                <button
                    type="button"
                    onClick={handleClearFilters}
                    className="h-10 px-2 text-xs font-medium text-muted-foreground underline underline-offset-4 hover:text-foreground"
                >
                    Clear filters
                </button>
            )}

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
                    <DropdownMenuLabel className="text-xs font-semibold">
                        Direct Download
                    </DropdownMenuLabel>

                    <DropdownMenuItem
                        onClick={() => handleExport('csv')}
                        className="cursor-pointer text-xs"
                    >
                        Download CSV (.csv)
                    </DropdownMenuItem>

                    <DropdownMenuItem
                        onClick={() => handleExport('xlsx')}
                        className="cursor-pointer text-xs"
                    >
                        Download Excel (.xlsx)
                    </DropdownMenuItem>
                </DropdownMenuContent>
            </DropdownMenu>
        </div>
    );

    return (
        <AccessShell
            variant="hero"
            title="Organizational Units"
            description="Departments, teams, projects and temporary working groups, and how they fit together."
            actions={
                <>
                    <Button variant="outline" asChild>
                        <Link href="/organization/types">
                            Unit types
                        </Link>
                    </Button>

                    {can.create && (
                        <Button
                            onClick={() =>
                                setForm({ mode: 'create', id: null })
                            }
                        >
                            Add unit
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

            {form && (
                <UnitFormModal
                    mode={form.mode}
                    unitId={form.id}
                    open
                    onOpenChange={(open) => !open && setForm(null)}
                    onSaved={reload}
                />
            )}

            <AlertDialog
                open={deactivateTarget !== null}
                onOpenChange={(open) =>
                    !open && setDeactivateTarget(null)
                }
            >
                <AlertDialogContent>
                    <AlertDialogHeader>
                        <AlertDialogTitle>
                            Deactivate unit?
                        </AlertDialogTitle>
                        <AlertDialogDescription>
                            Are you sure you want to deactivate{' '}
                            {deactivateTarget?.name}? It will no longer be
                            available for new assignments.
                        </AlertDialogDescription>
                    </AlertDialogHeader>

                    <AlertDialogFooter>
                        <AlertDialogCancel>
                            Cancel
                        </AlertDialogCancel>
                        <AlertDialogAction
                            onClick={confirmDeactivate}
                            className="bg-destructive text-destructive-foreground hover:bg-destructive/90"
                        >
                            Deactivate
                        </AlertDialogAction>
                    </AlertDialogFooter>
                </AlertDialogContent>
            </AlertDialog>
        </AccessShell>
    );
}
