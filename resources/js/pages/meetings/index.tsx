import { router, usePage } from '@inertiajs/react';
import { Plus } from 'lucide-react';
import { useState } from 'react';
import AccessShell from '../../components/access/access-shell';
import YajraTable, { type YajraColumn } from '../../components/common/yajra-table';
import MeetingCalendar from '../../components/meetings/meeting-calendar';
import MeetingScheduleModal from '../../components/meetings/meeting-schedule-modal';
import { Button } from '../../components/shadcn/button';
import {
    DropdownMenu,
    DropdownMenuContent,
    DropdownMenuItem,
    DropdownMenuLabel,
    DropdownMenuSeparator,
    DropdownMenuTrigger,
} from '../../components/shadcn/dropdown-menu';
import { Tabs, TabsContent, TabsList, TabsTrigger } from '../../components/shadcn/tabs';
import { IconDownload } from '../../components/ui/icons';

type PageProps = {
    filters: {
        search: string;
        status: string;
        project: number | null;
        unit: number | null;
        task: number | null;
        mine: boolean;
    };
    statuses: Record<string, string>;
    units: { id: number; name: string }[];
    projects: { id: number; label: string }[];
    can: { create: boolean };
};

const columns: YajraColumn[] = [
    { data: 'meeting_number', title: 'Meeting' },
    { data: 'starts_at', title: 'When', searchable: false },
    { data: 'scope', title: 'Scope', orderable: false, searchable: false },
    { data: 'organizer', title: 'Organizer', orderable: false, searchable: false },
    { data: 'status', title: 'Status', searchable: false },
    { data: 'people', title: 'People / actions', searchable: false },
    { data: 'actions', title: 'Actions', orderable: false, searchable: false, className: 'text-right' },
];

export default function MeetingsIndex() {
    const { filters, statuses, units, projects, can } = usePage<PageProps>().props;
    const [status, setStatus] = useState(filters.status || '');
    const [project, setProject] = useState(filters.project === null ? '' : String(filters.project));
    const [unit, setUnit] = useState(filters.unit === null ? '' : String(filters.unit));
    const [mine, setMine] = useState(filters.mine);
    const [view, setView] = useState('list');
    const [schedule, setSchedule] = useState<{ date: string | null } | null>(null);

    const hasActiveFilters = Boolean(
        status ||
        project ||
        unit ||
        mine ||
        filters.task
    );

    function handleClearFilters() {
        setStatus('');
        setProject('');
        setUnit('');
        setMine(false);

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
            ...(project ? { project } : {}),
            ...(unit ? { unit } : {}),
            ...(filters.task ? { task: String(filters.task) } : {}),
            ...(mine ? { mine: '1' } : {}),
            ...(currentSearch ? { search: currentSearch } : {}),
            ...(queue ? { queue: '1' } : {}),
        });

        const exportUrl = `/meetings/export?${params.toString()}`;

        if (queue) {
            router.get(exportUrl, {}, { preserveScroll: true });
        } else {
            window.location.href = exportUrl;
        }
    }

    // task comes from the URL (?task=) when arriving from a task; the server derives its project.
    const params = {
        status,
        unit,
        project,
        task: filters.task === null ? '' : String(filters.task),
        mine: mine ? '1' : '',
    };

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
                My meetings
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
            title="Meetings"
            description="Schedule meetings, capture notes and decisions, and track follow-up action items."
            actions={
                can.create && (
                    <Button onClick={() => setSchedule({ date: null })}>
                        <Plus /> Schedule meeting
                    </Button>
                )
            }
        >
            <Tabs value={view} onValueChange={setView}>
                <div className="border-b border-border mb-4">
                    <TabsList aria-label="Meeting views">
                        <TabsTrigger value="list">List</TabsTrigger>
                        <TabsTrigger value="calendar">Calendar</TabsTrigger>
                    </TabsList>
                </div>

                <TabsContent value="list">
                    <YajraTable
                        ajaxUrl="/meetings/data"
                        columns={columns}
                        order={null}
                        variant="table"
                        toolbar={toolbar}
                        params={params}
                        emptyMessage="No meetings to show."
                        searchPlaceholder="Search by title or number"
                    />
                </TabsContent>
                <TabsContent value="calendar">
                    <div className="filter-panel mb-4 flex flex-wrap items-center gap-2">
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
                            My meetings
                        </button>
                    </div>
                    <MeetingCalendar params={params} onSchedule={can.create ? (date) => setSchedule({ date }) : undefined} />
                </TabsContent>
            </Tabs>

            {can.create && (
                <MeetingScheduleModal
                    open={schedule !== null}
                    onOpenChange={(open) => !open && setSchedule(null)}
                    initialDate={schedule?.date}
                />
            )}
        </AccessShell>
    );
}
