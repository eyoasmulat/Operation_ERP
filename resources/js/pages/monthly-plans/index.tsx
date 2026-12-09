import { Link, router, usePage } from '@inertiajs/react';
import { Plus } from 'lucide-react';
import { useState } from 'react';
import AccessShell from '../../components/access/access-shell';
import DashboardFilterNote from '../../components/common/dashboard-filter-note';
import YajraTable, { type YajraColumn } from '../../components/common/yajra-table';
import MonthlyPlanNav from '../../components/projects/monthly-plan-nav';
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

type PageProps = {
    filters: {
        search: string;
        status: string;
        project: number | null;
        unit: number | null;
        mine: boolean;
        past_due: boolean;
        month?: boolean;
        scope?: string;
    };
    statuses: Record<string, string>;
    units: { id: number; name: string }[];
    projects: { id: number; label: string }[];
    can: { create: boolean };
};

const columns: YajraColumn[] = [
    { data: 'plan_number', title: 'Plan' },
    { data: 'period', title: 'Period', searchable: false },
    { data: 'scope', title: 'Scope', orderable: false, searchable: false },
    { data: 'owner', title: 'Owner', searchable: false },
    { data: 'status', title: 'Status', searchable: false },
    { data: 'commitments_count', title: 'Commitments', searchable: false },
    { data: 'actions', title: 'Actions', orderable: false, searchable: false, className: 'text-right' },
];

export default function MonthlyPlansIndex() {
    const { filters, statuses, units, projects, can } = usePage<PageProps>().props;
    const [scope, setScope] = useState(filters.scope || '');
    const [status, setStatus] = useState(filters.status || '');
    const [project, setProject] = useState(filters.project === null ? '' : String(filters.project));
    const [unit, setUnit] = useState(filters.unit === null ? '' : String(filters.unit));
    const [mine, setMine] = useState(filters.mine);
    const [pastDue, setPastDue] = useState(filters.past_due);

    const hasActiveFilters = Boolean(
        scope ||
        status ||
        project ||
        unit ||
        mine ||
        pastDue
    );

    function handleClearFilters() {
        setScope('');
        setStatus('');
        setProject('');
        setUnit('');
        setMine(false);
        setPastDue(false);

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
            ...(scope ? { scope } : {}),
            ...(status ? { status } : {}),
            ...(project ? { project } : {}),
            ...(unit ? { unit } : {}),
            ...(mine ? { mine: '1' } : {}),
            ...(pastDue ? { past_due: '1' } : {}),
            ...(filters.month ? { month: 'current' } : {}),
            ...(currentSearch ? { search: currentSearch } : {}),
            ...(queue ? { queue: '1' } : {}),
        });

        const exportUrl = `/monthly-plans/export?${params.toString()}`;

        if (queue) {
            router.get(exportUrl, {}, { preserveScroll: true });
        } else {
            window.location.href = exportUrl;
        }
    }

    const toolbar = (
        <div className="flex flex-wrap items-center gap-2">
            {/* Scope Filter */}
            <select
                aria-label="Filter by Scope"
                value={scope}
                onChange={(e) => setScope(e.target.value)}
                className="h-10 rounded-[10px] border border-input bg-(--ait-card-header-well) px-3 text-xs font-semibold text-foreground focus:border-ring focus:ring-3 focus:ring-ring/15 focus:outline-none"
            >
                <option value="">Scope: All</option>
                <option value="employee">Employee Plan</option>
                <option value="project">Project Plan</option>
                <option value="unit">Unit Plan</option>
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

            {/* Unit Filter */}
            <select
                aria-label="Filter by Unit"
                value={unit}
                onChange={(e) => setUnit(e.target.value)}
                className="h-10 rounded-[10px] border border-input bg-(--ait-card-header-well) px-3 text-xs font-semibold text-foreground focus:border-ring focus:ring-3 focus:ring-ring/15 focus:outline-none"
            >
                <option value="">Unit: All</option>
                {units.map((item) => (
                    <option key={item.id} value={String(item.id)}>
                        {item.name}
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

            {/* Mine Filter */}
            <button
                type="button"
                onClick={() => setMine(!mine)}
                className={`h-10 rounded-[10px] border px-3 text-xs font-semibold transition-colors ${mine
                        ? 'border-primary bg-primary/10 text-primary'
                        : 'border-input bg-(--ait-card-header-well) text-muted-foreground hover:text-foreground'
                    }`}
            >
                Mine only
            </button>

            {/* Past Due Filter */}
            <button
                type="button"
                onClick={() => setPastDue(!pastDue)}
                className={`h-10 rounded-[10px] border px-3 text-xs font-semibold transition-colors ${pastDue
                        ? 'border-warning/50 bg-warning/10 text-warning-foreground dark:text-warning'
                        : 'border-input bg-(--ait-card-header-well) text-muted-foreground hover:text-foreground'
                    }`}
            >
                Month ended
            </button>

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
                <DropdownMenuContent align="end" className="w-56">
                    <DropdownMenuLabel className="text-xs font-semibold">Direct Download</DropdownMenuLabel>
                    <DropdownMenuItem onClick={() => handleExport('csv')} className="cursor-pointer text-xs">
                        Download CSV (.csv)
                    </DropdownMenuItem>
                    <DropdownMenuItem onClick={() => handleExport('xlsx')} className="cursor-pointer text-xs">
                        Download Excel (.xlsx)
                    </DropdownMenuItem>
                    <DropdownMenuSeparator />
                    <DropdownMenuLabel className="text-xs font-semibold">Background Export (&gt;500 rows)</DropdownMenuLabel>
                    <DropdownMenuItem onClick={() => handleExport('csv', true)} className="cursor-pointer text-xs">
                        Queue CSV in Background
                    </DropdownMenuItem>
                    <DropdownMenuItem onClick={() => handleExport('xlsx', true)} className="cursor-pointer text-xs">
                        Queue Excel in Background
                    </DropdownMenuItem>
                </DropdownMenuContent>
            </DropdownMenu>
        </div>
    );

    return (
        <AccessShell
            variant="hero"
            title="Monthly planning"
            description="Time-boxed commitments for a department or project: plan, approve, submit evidence, review, and close the month."
            actions={
                can.create && (
                    <Button asChild>
                        <Link href="/monthly-plans/create">
                            <Plus /> New plan
                        </Link>
                    </Button>
                )
            }
        >
            <MonthlyPlanNav current="plans" />

            {filters.month && <DashboardFilterNote label="plans running this month" clearHref="/monthly-plans" />}

            <YajraTable
                ajaxUrl="/monthly-plans/data"
                columns={columns}
                order={null}
                variant="table"
                toolbar={toolbar}
                params={{
                    scope,
                    status,
                    unit,
                    project,
                    mine: mine ? '1' : '',
                    past_due: pastDue ? '1' : '',
                    month: filters.month ? 'current' : '',
                }}
                emptyMessage="No monthly plans to show."
                searchPlaceholder="Search monthly plans..."
            />
        </AccessShell>
    );
}
