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

type TasksPageProps = {
    filters: { search: string; status: string; priority: string; project: number | null; mine: boolean; deadline: string; unit: number | null; awaiting: boolean; open: boolean };
    units: { id: number; name: string }[];
    projects: { id: number; label: string }[];
    statuses: Record<string, string>;
    priorities: string[];
    can: { create: boolean; workflow?: boolean };
};

const columns: YajraColumn[] = [
    { data: 'title', title: 'Task' },
    { data: 'project', title: 'Project', searchable: false },
    { data: 'assignee', title: 'Assignee', searchable: false },
    { data: 'status', title: 'Status', searchable: false },
    { data: 'priority', title: 'Priority', searchable: false },
    { data: 'due_date', title: 'Due', searchable: false },
    { data: 'progress', title: 'Progress', orderable: false, searchable: false },
    { data: 'actions', title: 'Actions', orderable: false, searchable: false, className: 'text-right' },
];

export default function TasksIndex() {
    const { filters, units, projects, statuses, priorities, can } = usePage<TasksPageProps>().props;
    const [status, setStatus] = useState(filters.status);
    const [priority, setPriority] = useState(filters.priority);
    const [project, setProject] = useState(filters.project === null ? '' : String(filters.project));
    const [mine, setMine] = useState(filters.mine);
    const [deadline, setDeadline] = useState(filters.deadline);
    const [unit, setUnit] = useState(filters.unit === null ? '' : String(filters.unit));
    const [awaiting, setAwaiting] = useState(filters.awaiting);

    const hasActiveFilters = Boolean(
        status ||
        priority ||
        project ||
        mine ||
        deadline ||
        unit ||
        awaiting
    );

    function handleClearFilters() {
        setStatus('');
        setPriority('');
        setProject('');
        setMine(false);
        setDeadline('');
        setUnit('');
        setAwaiting(false);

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
            ...(project ? { project } : {}),
            ...(mine ? { mine: '1' } : {}),
            ...(deadline ? { deadline } : {}),
            ...(unit ? { unit } : {}),
            ...(awaiting ? { awaiting: '1' } : {}),
            ...(filters.open ? { open: '1' } : {}),
            ...(currentSearch ? { search: currentSearch } : {}),
            ...(queue ? { queue: '1' } : {}),
        });

        const exportUrl = `/tasks/export?${params.toString()}`;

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

            {/* Project Filter */}
            <select
                aria-label="Filter by Project"
                value={project}
                onChange={(e) => setProject(e.target.value)}
                className="h-10 max-w-48 rounded-[10px] border border-input bg-(--ait-card-header-well) px-3 text-xs font-semibold text-foreground focus:border-ring focus:ring-3 focus:ring-ring/15 focus:outline-none"
            >
                <option value="">Project: All</option>
                {projects.map((p) => (
                    <option key={p.id} value={String(p.id)}>
                        {p.label}
                    </option>
                ))}
            </select>

            {/* Deadline Filter */}
            <select
                aria-label="Filter by Deadline"
                value={deadline}
                onChange={(e) => setDeadline(e.target.value)}
                className="h-10 rounded-[10px] border border-input bg-(--ait-card-header-well) px-3 text-xs font-semibold text-foreground focus:border-ring focus:ring-3 focus:ring-ring/15 focus:outline-none"
            >
                <option value="">Deadline: All</option>
                <option value="overdue">Overdue</option>
                <option value="soon">Due soon</option>
            </select>

            {/* Unit / Department Filter */}
            <select
                aria-label="Filter by Department"
                value={unit}
                onChange={(e) => setUnit(e.target.value)}
                className="h-10 rounded-[10px] border border-input bg-(--ait-card-header-well) px-3 text-xs font-semibold text-foreground focus:border-ring focus:ring-3 focus:ring-ring/15 focus:outline-none"
            >
                <option value="">Department: All</option>
                {units.map((u) => (
                    <option key={u.id} value={String(u.id)}>
                        {u.name}
                    </option>
                ))}
            </select>

            {/* Assigned to me toggle */}
            <button
                type="button"
                onClick={() => setMine(!mine)}
                className={`h-10 rounded-[10px] border px-3 text-xs font-semibold transition-colors ${
                    mine
                        ? 'border-primary bg-primary/10 text-primary'
                        : 'border-border bg-card text-muted-foreground hover:bg-muted hover:text-foreground'
                }`}
            >
                Assigned to me
            </button>

            {/* Awaiting review toggle */}
            <button
                type="button"
                onClick={() => setAwaiting(!awaiting)}
                className={`h-10 rounded-[10px] border px-3 text-xs font-semibold transition-colors ${
                    awaiting
                        ? 'border-indigo-500 bg-indigo-50 text-indigo-800'
                        : 'border-border bg-card text-muted-foreground hover:bg-muted hover:text-foreground'
                }`}
            >
                Awaiting review
            </button>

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
                        Export Tasks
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
            title="Tasks & deadlines"
            description="You only see the tasks your role's data scope allows, plus tasks you own, are assigned, or that belong to your projects."
            actions={
                can.create ? (
                    <Button asChild>
                        <Link href="/tasks/create">
                            <Plus className="size-4" /> New task
                        </Link>
                    </Button>
                ) : undefined
            }
        >
            <ModuleSubnav module="tasks" />

            {filters.open && <DashboardFilterNote label="all open tasks (not completed or cancelled)" clearHref="/tasks" />}

            <YajraTable
                ajaxUrl="/tasks/data"
                columns={columns}
                order={null}
                variant="table"
                toolbar={toolbar}
                params={{
                    status,
                    priority,
                    project,
                    mine: mine ? '1' : '',
                    deadline,
                    unit,
                    awaiting: awaiting ? '1' : '',
                    open: filters.open ? '1' : '',
                }}
                emptyMessage="No tasks to show."
                searchPlaceholder="Search by title or number"
            />
        </AccessShell>
    );
}
