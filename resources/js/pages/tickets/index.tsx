import { Link, router, usePage } from '@inertiajs/react';
import { Plus } from 'lucide-react';
import { useState } from 'react';
import AccessShell from '../../components/access/access-shell';
import DashboardFilterNote from '../../components/common/dashboard-filter-note';
import ModuleSubnav from '../../components/common/module-subnav';
import YajraTable, { type YajraColumn } from '../../components/common/yajra-table';
import { Button } from '../../components/shadcn/button';
import {
    DropdownMenu,
    DropdownMenuContent,
    DropdownMenuItem,
    DropdownMenuLabel,
    DropdownMenuSeparator,
    DropdownMenuTrigger,
} from '../../components/shadcn/dropdown-menu';
import { IconDownload } from '../../components/ui/icons';
import { humanize } from '../../lib/projects';

type PageProps = {
    filters: {
        search: string;
        status: string;
        priority: string;
        severity: string;
        type: number | null;
        kind: string;
        project: number | null;
        task: number | null;
        mine: boolean;
        unit: number | null;
        deadline: string;
        open: boolean;
    };
    types: { id: number; name: string; kind: string; is_active: boolean }[];
    kinds: string[];
    statuses: Record<string, string>;
    priorities: string[];
    severities: string[];
    units: { id: number; name: string }[];
    projects: { id: number; label: string }[];
    can: { create: boolean; manageTypes: boolean };
};

const columns: YajraColumn[] = [
    { data: 'title', title: 'Ticket' },
    { data: 'project', title: 'Project', searchable: false },
    { data: 'owner', title: 'Owner', searchable: false },
    { data: 'status', title: 'Status', searchable: false },
    { data: 'priority', title: 'Priority', searchable: false },
    { data: 'actions', title: 'Actions', orderable: false, searchable: false, className: 'text-right' },
];

export default function TicketsIndex() {
    const { filters, types, kinds, statuses, priorities, severities, units, projects, can } = usePage<PageProps>().props;
    const [status, setStatus] = useState(filters.status);
    const [priority, setPriority] = useState(filters.priority);
    const [severity, setSeverity] = useState(filters.severity);
    const [type, setType] = useState(filters.type === null ? '' : String(filters.type));
    const [kind, setKind] = useState(filters.kind);
    const [project, setProject] = useState(filters.project === null ? '' : String(filters.project));
    const [mine, setMine] = useState(filters.mine);
    const [unit, setUnit] = useState(filters.unit === null ? '' : String(filters.unit));
    const [deadline, setDeadline] = useState(filters.deadline);

    const hasActiveFilters = Boolean(
        status ||
        priority ||
        severity ||
        type ||
        kind ||
        project ||
        mine ||
        unit ||
        deadline
    );

    function handleClearFilters() {
        setStatus('');
        setPriority('');
        setSeverity('');
        setType('');
        setKind('');
        setProject('');
        setMine(false);
        setUnit('');
        setDeadline('');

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
            ...(severity ? { severity } : {}),
            ...(type ? { type } : {}),
            ...(kind ? { kind } : {}),
            ...(project ? { project } : {}),
            ...(mine ? { mine: '1' } : {}),
            ...(unit ? { unit } : {}),
            ...(deadline ? { deadline } : {}),
            ...(filters.open ? { open: '1' } : {}),
            ...(filters.task ? { task: String(filters.task) } : {}),
            ...(currentSearch ? { search: currentSearch } : {}),
            ...(queue ? { queue: '1' } : {}),
        });

        const exportUrl = `/tickets/export?${params.toString()}`;

        if (queue) {
            router.get(exportUrl, {}, { preserveScroll: true });
        } else {
            window.location.href = exportUrl;
        }
    }

    const toolbar = (
        <div className="flex flex-wrap items-center gap-2">
            {/* Kind Filter */}
            <select
                aria-label="Filter by Kind"
                value={kind}
                onChange={(e) => setKind(e.target.value)}
                className="h-10 rounded-[10px] border border-input bg-(--ait-card-header-well) px-3 text-xs font-semibold text-foreground focus:border-ring focus:ring-3 focus:ring-ring/15 focus:outline-none"
            >
                <option value="">Kind: All</option>
                {kinds.map((item) => (
                    <option key={item} value={item}>
                        Kind: {humanize(item)}
                    </option>
                ))}
            </select>

            {/* Type Filter */}
            <select
                aria-label="Filter by Type"
                value={type}
                onChange={(e) => setType(e.target.value)}
                className="h-10 rounded-[10px] border border-input bg-(--ait-card-header-well) px-3 text-xs font-semibold text-foreground focus:border-ring focus:ring-3 focus:ring-ring/15 focus:outline-none"
            >
                <option value="">Type: All</option>
                {types.map((item) => (
                    <option key={item.id} value={String(item.id)}>
                        Type: {item.name}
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

            {/* Severity Filter */}
            <select
                aria-label="Filter by Severity"
                value={severity}
                onChange={(e) => setSeverity(e.target.value)}
                className="h-10 rounded-[10px] border border-input bg-(--ait-card-header-well) px-3 text-xs font-semibold text-foreground focus:border-ring focus:ring-3 focus:ring-ring/15 focus:outline-none"
            >
                <option value="">Severity: All</option>
                {severities.map((item) => (
                    <option key={item} value={item}>
                        Severity: {humanize(item)}
                    </option>
                ))}
            </select>

            {/* Project Filter */}
            <select
                aria-label="Filter by Project"
                value={project}
                onChange={(e) => setProject(e.target.value)}
                className="h-10 max-w-44 rounded-[10px] border border-input bg-(--ait-card-header-well) px-3 text-xs font-semibold text-foreground focus:border-ring focus:ring-3 focus:ring-ring/15 focus:outline-none"
            >
                <option value="">Project: All</option>
                {projects.map((p) => (
                    <option key={p.id} value={String(p.id)}>
                        {p.label}
                    </option>
                ))}
            </select>

            {/* Department Filter */}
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

            {/* Deadline select */}
            <select
                aria-label="Filter by Target Deadline"
                value={deadline}
                onChange={(e) => setDeadline(e.target.value)}
                className="h-10 rounded-[10px] border border-input bg-(--ait-card-header-well) px-3 text-xs font-semibold text-foreground focus:border-ring focus:ring-3 focus:ring-ring/15 focus:outline-none"
            >
                <option value="">Target: All</option>
                <option value="overdue">Overdue</option>
            </select>

            {/* Mine toggle */}
            <button
                type="button"
                onClick={() => setMine(!mine)}
                className={`h-10 rounded-[10px] border px-3 text-xs font-semibold transition-colors ${
                    mine
                        ? 'border-primary bg-primary/10 text-primary'
                        : 'border-border bg-card text-muted-foreground hover:bg-muted hover:text-foreground'
                }`}
            >
                Mine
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
                        Export Tickets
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
            title="Tickets, issues & risks"
            description="Operational issues, risks and blockers in one place. Linked to projects and tasks when relevant."
            actions={
                can.create && (
                    <Button asChild className="bg-[#0057C6] hover:bg-[#004AAD] text-white rounded-[10px]">
                        <Link href="/tickets/create">
                            <Plus className="size-4 mr-1.5" /> New ticket
                        </Link>
                    </Button>
                )
            }
        >
            <ModuleSubnav module="tickets" />
            {filters.open && <DashboardFilterNote label="open tickets (not closed or cancelled)" clearHref="/tickets" />}

            <YajraTable
                ajaxUrl="/tickets/data"
                columns={columns}
                order={null}
                variant="table"
                toolbar={toolbar}
                params={{
                    status,
                    priority,
                    severity,
                    type,
                    kind,
                    project,
                    mine: mine ? '1' : '',
                    unit,
                    deadline,
                    task: filters.task ? String(filters.task) : '',
                    open: filters.open ? '1' : '',
                }}
                emptyMessage="No tickets to show."
                searchPlaceholder="Search by title or number"
            />
        </AccessShell>
    );
}
