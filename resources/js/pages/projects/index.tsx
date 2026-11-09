import { Link, router, usePage } from '@inertiajs/react';
import { Plus } from 'lucide-react';
import { useState } from 'react';
import AccessShell from '@/components/access/access-shell';
import DashboardFilterNote from '@/components/common/dashboard-filter-note';
import ModuleSubnav from '@/components/common/module-subnav';
import YajraTable, { type YajraColumn } from '@/components/common/yajra-table';
import { Button } from '@/components/shadcn/button';
import {
    DropdownMenu,
    DropdownMenuContent,
    DropdownMenuItem,
    DropdownMenuLabel,
    DropdownMenuSeparator,
    DropdownMenuTrigger,
} from '@/components/shadcn/dropdown-menu';
import { IconDownload } from '@/components/ui/icons';
import { humanize } from '@/lib/projects';

type ProjectsPageProps = {
    filters: { search: string; status: string; priority: string; unit: number | null; mine: boolean; archived: boolean; open: boolean; risk: boolean };
    units: { id: number; name: string }[];
    statuses: Record<string, string>;
    priorities: string[];
    can: { create: boolean; viewArchived: boolean; workflow?: boolean };
};

const columns: YajraColumn[] = [
    { data: 'name', title: 'Project' },
    { data: 'unit', title: 'Unit', searchable: false },
    { data: 'owner', title: 'Owner', searchable: false },
    { data: 'status', title: 'Status', searchable: false },
    { data: 'priority', title: 'Priority', searchable: false },
    { data: 'progress', title: 'Progress', orderable: false, searchable: false },
    { data: 'planned_end_date', title: 'Planned end', searchable: false },
    { data: 'actions', title: 'Actions', orderable: false, searchable: false, className: 'text-right' },
];

export default function ProjectsIndex() {
    const { filters, units, statuses, priorities, can } = usePage<ProjectsPageProps>().props;
    const [status, setStatus] = useState(filters.status);
    const [priority, setPriority] = useState(filters.priority);
    const [unit, setUnit] = useState(filters.unit === null ? '' : String(filters.unit));
    const [mine, setMine] = useState(filters.mine);
    const [archived, setArchived] = useState(filters.archived);

    const hasActiveFilters = Boolean(
        status ||
        priority ||
        unit ||
        mine ||
        archived
    );

    function handleClearFilters() {
        setStatus('');
        setPriority('');
        setUnit('');
        setMine(false);
        setArchived(false);

        const searchInput = document.querySelector('.yajra-table-container .dt-search input') as HTMLInputElement | null;
        if (searchInput && searchInput.value) {
            searchInput.value = '';
            searchInput.dispatchEvent(new Event('input', { bubbles: true }));
        }
    }

    function handleExport(format: 'csv' | 'xlsx', queue: boolean = false) {
        const searchInput = document.querySelector('.yajra-table-container .dt-search input') as HTMLInputElement | null;
        const currentSearch = searchInput?.value || '';

        const params = new URLSearchParams({
            format,
            ...(status ? { status } : {}),
            ...(priority ? { priority } : {}),
            ...(unit ? { unit } : {}),
            ...(mine ? { mine: '1' } : {}),
            ...(archived ? { archived: '1' } : {}),
            ...(filters.open ? { open: '1' } : {}),
            ...(filters.risk ? { risk: '1' } : {}),
            ...(currentSearch ? { search: currentSearch } : {}),
            ...(queue ? { queue: '1' } : {}),
        });

        const exportUrl = `/projects/export?${params.toString()}`;

        if (queue) {
            router.get(exportUrl, {}, { preserveScroll: true });
        } else {
            window.location.href = exportUrl;
        }
    }

    const toolbar = (
        <div className="flex flex-wrap items-center gap-2">
            {/* Status Filter */}
            <select
                aria-label="Filter by Status"
                value={status}
                onChange={(e) => setStatus(e.target.value)}
                className="h-10 rounded-[10px] border border-input bg-(--ait-card-header-well) px-3 text-xs font-semibold text-foreground focus:border-ring focus:ring-3 focus:ring-ring/15 focus:outline-none"
            >
                <option value="">Status: All</option>
                {Object.entries(statuses).map(([val, label]) => (
                    <option key={val} value={val}>
                        Status: {label}
                    </option>
                ))}
            </select>

            {/* Priority Filter */}
            <select
                aria-label="Filter by Priority"
                value={priority}
                onChange={(e) => setPriority(e.target.value)}
                className="h-10 rounded-[10px] border border-input bg-(--ait-card-header-well) px-3 text-xs font-semibold text-foreground focus:border-ring focus:ring-3 focus:ring-ring/15 focus:outline-none"
            >
                <option value="">Priority: All</option>
                {priorities.map((item) => (
                    <option key={item} value={item}>
                        Priority: {humanize(item)}
                    </option>
                ))}
            </select>

            {/* Unit Filter */}
            <select
                aria-label="Filter by Organizational Unit"
                value={unit}
                onChange={(e) => setUnit(e.target.value)}
                className="h-10 rounded-[10px] border border-input bg-(--ait-card-header-well) px-3 text-xs font-semibold text-foreground focus:border-ring focus:ring-3 focus:ring-ring/15 focus:outline-none"
            >
                <option value="">Unit: All</option>
                {units.map((u) => (
                    <option key={u.id} value={String(u.id)}>
                        Unit: {u.name}
                    </option>
                ))}
            </select>

            {/* My projects toggle */}
            <button
                type="button"
                onClick={() => setMine(!mine)}
                className={`h-10 rounded-[10px] border px-3 text-xs font-semibold transition-colors ${
                    mine
                        ? 'border-primary bg-primary/10 text-primary'
                        : 'border-border bg-card text-muted-foreground hover:bg-muted hover:text-foreground'
                }`}
            >
                My projects
            </button>

            {/* Archived toggle */}
            {can.viewArchived && (
                <button
                    type="button"
                    onClick={() => setArchived(!archived)}
                    className={`h-10 rounded-[10px] border px-3 text-xs font-semibold transition-colors ${
                        archived
                            ? 'border-amber-500 bg-amber-50 text-amber-800'
                            : 'border-border bg-card text-muted-foreground hover:bg-muted hover:text-foreground'
                    }`}
                >
                    Archived
                </button>
            )}

            {/* Clear Filters Button */}
            {hasActiveFilters && (
                <button
                    type="button"
                    onClick={handleClearFilters}
                    className="h-10 rounded-[10px] border border-border bg-card px-3 text-xs font-semibold text-muted-foreground transition-colors hover:bg-muted hover:text-foreground"
                >
                    Clear filters
                </button>
            )}

            {/* Export Dropdown */}
            <DropdownMenu>
                <DropdownMenuTrigger asChild>
                    <button
                        type="button"
                        className="inline-flex h-10 items-center gap-1.5 rounded-[10px] border border-border bg-card px-3 text-xs font-semibold text-foreground shadow-2xs transition-colors hover:bg-muted"
                    >
                        <IconDownload className="size-3.5" />
                        <span>Export</span>
                    </button>
                </DropdownMenuTrigger>
                <DropdownMenuContent align="end" className="w-56">
                    <DropdownMenuLabel className="text-xs text-muted-foreground font-semibold">
                        Export Projects
                    </DropdownMenuLabel>
                    <DropdownMenuItem onSelect={() => handleExport('csv', false)}>
                        <span>Export as CSV (.csv)</span>
                    </DropdownMenuItem>
                    <DropdownMenuItem onSelect={() => handleExport('xlsx', false)}>
                        <span>Export as Excel (.xlsx)</span>
                    </DropdownMenuItem>
                    <DropdownMenuSeparator />
                    <DropdownMenuItem onSelect={() => handleExport('xlsx', true)}>
                        <div className="flex flex-col">
                            <span>Queue in Background</span>
                            <span className="text-[10px] text-muted-foreground">
                                Recommended for large datasets
                            </span>
                        </div>
                    </DropdownMenuItem>
                </DropdownMenuContent>
            </DropdownMenu>
        </div>
    );

    return (
        <AccessShell
            variant="hero"
            title="Projects"
            description="You only see the projects your role's data scope allows, plus every project you own, lead or belong to."
            actions={
                can.create ? (
                    <Button asChild>
                        <Link href="/projects/create">
                            <Plus className="size-4" /> New project
                        </Link>
                    </Button>
                ) : undefined
            }
        >
            <ModuleSubnav module="projects" />

            {filters.risk && <DashboardFilterNote label="projects at risk (marked at risk, or open past the planned end date)" clearHref="/projects" />}
            {filters.open && !filters.risk && <DashboardFilterNote label="active projects (not completed or cancelled)" clearHref="/projects" />}

            <YajraTable
                ajaxUrl="/projects/data"
                columns={columns}
                order={null}
                variant="table"
                toolbar={toolbar}
                params={{
                    status,
                    priority,
                    unit,
                    mine: mine ? '1' : '',
                    archived: archived ? '1' : '',
                    open: filters.open ? '1' : '',
                    risk: filters.risk ? '1' : '',
                }}
                emptyMessage="No projects to show."
                searchPlaceholder="Search by name or number"
            />
        </AccessShell>
    );
}
