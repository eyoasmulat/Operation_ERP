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
    { data: 'actions', title: '', orderable: false, searchable: false, className: 'text-right' },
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

    const subnavItems: SubnavItem[] = [
        { label: 'All Tasks', href: '/tasks', exact: true },
        { label: 'Priorities', href: '/tasks/priorities' },
        ...(can.workflow ? [{ label: 'Workflow Rules', href: '/workflow/task' }] : []),
    ];

    return (
        <AccessShell
            variant="hero"
            title="Tasks & deadlines"
            description="You only see the tasks your role's data scope allows, plus tasks you own, are assigned, or that belong to your projects."
            actions={
                can.create ? (
                    <Button asChild>
                        <Link href="/tasks/create">
                            <Plus /> New task
                        </Link>
                    </Button>
                ) : undefined
            }
        >
            <ModuleSubnav items={subnavItems} />

            {filters.open && <DashboardFilterNote label="all open tasks (not completed or cancelled)" clearHref="/tasks" />}
            <div className="flex flex-wrap items-center gap-3">
                <FilterSelect label="Status" value={status} onChange={setStatus} options={recordOptions(statuses)} />
                <FilterSelect label="Priority" value={priority} onChange={setPriority} options={priorities.map((item) => ({ value: item, label: humanize(item) }))} />
                <FilterSelect label="Project" value={project} onChange={setProject} className="w-auto min-w-48" options={projects.map((item) => ({ value: String(item.id), label: item.label }))} />
                <FilterSelect
                    label="Deadline"
                    value={deadline}
                    onChange={setDeadline}
                    options={[
                        { value: 'overdue', label: 'Overdue' },
                        { value: 'soon', label: 'Due soon' },
                    ]}
                />
                <FilterSelect label="Department" value={unit} onChange={setUnit} options={units.map((item) => ({ value: String(item.id), label: item.name }))} />
                <FilterCheck id="tasks-mine" label="Assigned to me" checked={mine} onChange={setMine} />
                <FilterCheck id="tasks-awaiting" label="Awaiting my review" checked={awaiting} onChange={setAwaiting} />
            </div>

            {/* A real Yajra DataTable (search, sort, paging, filters), drawn as cards. order={null}: soonest deadline first until the user sorts. */}
            <YajraTable
                ajaxUrl="/tasks/data"
                columns={columns}
                order={null}
                variant="cards"
                params={{ status, priority, project, mine: mine ? '1' : '', deadline, unit, awaiting: awaiting ? '1' : '', open: filters.open ? '1' : '' }}
                emptyMessage="No tasks to show."
                searchPlaceholder="Search by title or number"
            />
        </AccessShell>
    );
}
