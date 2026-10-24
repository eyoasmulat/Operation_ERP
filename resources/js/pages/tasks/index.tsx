import { Link, usePage } from '@inertiajs/react';
import { useState } from 'react';
import AccessShell from '../../components/access/access-shell';
import YajraTable, { type YajraColumn } from '../../components/common/yajra-table';
import { IconPlus } from '../../components/ui/icons';
import { humanize } from '../../lib/projects';

type TasksPageProps = {
    filters: { search: string; status: string; priority: string; project: number | null; mine: boolean; deadline: string; unit: number | null; awaiting: boolean };
    units: { id: number; name: string }[];
    projects: { id: number; label: string }[];
    statuses: Record<string, string>;
    priorities: string[];
    can: { create: boolean; workflow?: boolean };
};

const filterClass =
    'rounded-xl border border-slate-200 bg-white px-3 py-2.5 text-sm text-slate-900 outline-none focus:border-brand-teal focus:ring-2 focus:ring-brand-teal/20';

const columns: YajraColumn[] = [
    { data: 'task_number', title: 'Number' },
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

    return (
        <AccessShell
            title="Tasks & deadlines"
            description="You only see the tasks your role's data scope allows, plus tasks you own, are assigned, or that belong to your projects."
        >
            <div className="flex flex-wrap items-center justify-between gap-3">
                <div className="flex flex-wrap items-center gap-2">
                    <select aria-label="Status" className={filterClass} value={status} onChange={(e) => setStatus(e.target.value)}>
                        <option value="">Status: All</option>
                        {Object.entries(statuses).map(([key, label]) => (
                            <option key={key} value={key}>
                                {label}
                            </option>
                        ))}
                    </select>
                    <select aria-label="Priority" className={filterClass} value={priority} onChange={(e) => setPriority(e.target.value)}>
                        <option value="">Priority: All</option>
                        {priorities.map((item) => (
                            <option key={item} value={item}>
                                {humanize(item)}
                            </option>
                        ))}
                    </select>
                    <select aria-label="Project" className={filterClass} value={project} onChange={(e) => setProject(e.target.value)}>
                        <option value="">Project: All</option>
                        {projects.map((item) => (
                            <option key={item.id} value={item.id}>
                                {item.label}
                            </option>
                        ))}
                    </select>
                    <select aria-label="Deadline" className={filterClass} value={deadline} onChange={(e) => setDeadline(e.target.value)}>
                        <option value="">Deadline: Any</option>
                        <option value="overdue">Overdue</option>
                        <option value="soon">Due soon</option>
                    </select>
                    <select aria-label="Department" className={filterClass} value={unit} onChange={(e) => setUnit(e.target.value)}>
                        <option value="">Department: All</option>
                        {units.map((item) => (
                            <option key={item.id} value={item.id}>
                                {item.name}
                            </option>
                        ))}
                    </select>
                    <label className="flex items-center gap-2 text-sm text-slate-700">
                        <input
                            type="checkbox"
                            className="rounded border-slate-300 text-brand-teal focus:ring-brand-teal"
                            checked={awaiting}
                            onChange={(e) => setAwaiting(e.target.checked)}
                        />
                        Awaiting my review
                    </label>
                    <label className="flex items-center gap-2 text-sm text-slate-700">
                        <input
                            type="checkbox"
                            className="rounded border-slate-300 text-brand-teal focus:ring-brand-teal"
                            checked={mine}
                            onChange={(e) => setMine(e.target.checked)}
                        />
                        Assigned to me
                    </label>
                </div>
                {can.workflow && (
                    <Link href="/workflow/task" className="text-sm font-semibold text-primary hover:underline">
                        Workflow rules
                    </Link>
                )}
                {can.create && (
                    <Link
                        href="/tasks/create"
                        className="inline-flex items-center gap-2 rounded-xl bg-brand-teal px-4 py-2.5 text-sm font-semibold text-white hover:bg-brand-teal-hover"
                    >
                        <IconPlus className="size-4" />
                        New task
                    </Link>
                )}
            </div>

            {/* order={null}: soonest deadline first (server default) until the user sorts by a column. */}
            <YajraTable
                ajaxUrl="/tasks/data"
                columns={columns}
                order={null}
                params={{ status, priority, project, mine: mine ? '1' : '', deadline, unit, awaiting: awaiting ? '1' : '' }}
                emptyMessage="No tasks to show."
                searchPlaceholder="Search by title or number"
            />
        </AccessShell>
    );
}
