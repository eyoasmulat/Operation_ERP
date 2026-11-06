import { Link, usePage } from '@inertiajs/react';
import { Plus } from 'lucide-react';
import { useState } from 'react';
import DashboardFilterNote from '@/components/common/dashboard-filter-note';
import AccessShell from '@/components/access/access-shell';
import ModuleSubnav, { type SubnavItem } from '@/components/common/module-subnav';
import { FilterCheck, FilterSelect, recordOptions } from '@/components/common/filter-select';
import YajraTable, { type YajraColumn } from '@/components/common/yajra-table';
import { Button } from '@/components/shadcn/button';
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
    { data: 'actions', title: '', orderable: false, searchable: false, className: 'text-right' },
];

export default function ProjectsIndex() {
    const { filters, units, statuses, priorities, can } = usePage<ProjectsPageProps>().props;
    const [status, setStatus] = useState(filters.status);
    const [priority, setPriority] = useState(filters.priority);
    const [unit, setUnit] = useState(filters.unit === null ? '' : String(filters.unit));
    const [mine, setMine] = useState(filters.mine);
    const [archived, setArchived] = useState(filters.archived);

    const subnavItems: SubnavItem[] = [
        { label: 'All Projects', href: '/projects', exact: true },
        { label: 'Risk Categories', href: '/projects/risk-categories' },
        ...(can.workflow ? [{ label: 'Workflow Rules', href: '/workflow/project' }] : []),
    ];

    return (
        <AccessShell
            variant="hero"
            title="Projects"
            description="You only see the projects your role's data scope allows, plus every project you own, lead or belong to."
            actions={
                can.create ? (
                    <Button asChild>
                        <Link href="/projects/create">
                            <Plus /> New project
                        </Link>
                    </Button>
                ) : undefined
            }
        >
            <ModuleSubnav items={subnavItems} />

            {filters.risk && <DashboardFilterNote label="projects at risk (marked at risk, or open past the planned end date)" clearHref="/projects" />}
            {filters.open && !filters.risk && <DashboardFilterNote label="active projects (not completed or cancelled)" clearHref="/projects" />}
            <div className="flex flex-wrap items-center gap-3">
                <FilterSelect label="Status" value={status} onChange={setStatus} options={recordOptions(statuses)} />
                <FilterSelect label="Priority" value={priority} onChange={setPriority} options={priorities.map((item) => ({ value: item, label: humanize(item) }))} />
                <FilterSelect label="Unit" value={unit} onChange={setUnit} options={units.map((item) => ({ value: String(item.id), label: item.name }))} />
                <FilterCheck id="projects-mine" label="My projects" checked={mine} onChange={setMine} />
                {can.viewArchived && <FilterCheck id="projects-archived" label="Archived only" checked={archived} onChange={setArchived} />}
            </div>

            {/* A real Yajra DataTable (search, sort, paging, filters), drawn as cards. order={null}: newest first until the user sorts. */}
            <YajraTable
                ajaxUrl="/projects/data"
                columns={columns}
                order={null}
                variant="cards"
                params={{ status, priority, unit, mine: mine ? '1' : '', archived: archived ? '1' : '', open: filters.open ? '1' : '', risk: filters.risk ? '1' : '' }}
                emptyMessage="No projects to show."
                searchPlaceholder="Search by name or number"
            />
        </AccessShell>
    );
}
