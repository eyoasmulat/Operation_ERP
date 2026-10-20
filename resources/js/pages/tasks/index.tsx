import { type ColumnDef } from '@tanstack/react-table';
import { Link, router, usePage } from '@inertiajs/react';
import { useMemo, useState } from 'react';
import AccessShell from '../../components/access/access-shell';
import { Badge } from '../../components/access/ui';
import DataTable from '../../components/common/data-table';
import IconButton from '../../components/ui/icon-button';
import { IconEye, IconPlus } from '../../components/ui/icons';
import { humanize, priorityTone } from '../../lib/projects';
import { taskStatusTone } from '../../lib/tasks';

type TaskRow = {
    id: number;
    task_number: string;
    title: string;
    project: { id: number; label: string } | null;
    assignee: string | null;
    owner: string | null;
    status: string;
    status_label: string;
    priority: string;
    due_date: string | null;
    overdue: boolean;
    due_soon: boolean;
    progress: number | null;
};

type TasksPageProps = {
    tasks: {
        data: TaskRow[];
        links: { url: string | null; label: string; active: boolean }[];
        from?: number | null;
        to?: number | null;
        total?: number;
    };
    filters: { search: string; status: string; priority: string; project: number | null; mine: boolean; deadline: string; unit: number | null; awaiting: boolean };
    units: { id: number; name: string }[];
    projects: { id: number; label: string }[];
    statuses: Record<string, string>;
    priorities: string[];
    can: { create: boolean };
};

const filterClass =
    'rounded-xl border border-slate-200 bg-white px-3 py-2.5 text-sm text-slate-900 outline-none focus:border-brand-teal focus:ring-2 focus:ring-brand-teal/20';

export default function TasksIndex() {
    const { tasks, filters, units, projects, statuses, priorities, can } = usePage<TasksPageProps>().props;
    const [search, setSearch] = useState(filters.search);
    const [status, setStatus] = useState(filters.status);
    const [priority, setPriority] = useState(filters.priority);
    const [project, setProject] = useState(filters.project === null ? '' : String(filters.project));
    const [mine, setMine] = useState(filters.mine);
    const [deadline, setDeadline] = useState(filters.deadline);
    const [unit, setUnit] = useState(filters.unit === null ? '' : String(filters.unit));
    const [awaiting, setAwaiting] = useState(filters.awaiting);

    function applyFilters(next?: { search?: string; status?: string; priority?: string; project?: string; mine?: boolean; deadline?: string; unit?: string; awaiting?: boolean }) {
        router.get(
            '/tasks',
            {
                search: next?.search ?? search,
                status: next?.status ?? status,
                priority: next?.priority ?? priority,
                project: next?.project ?? project,
                mine: (next?.mine ?? mine) ? 1 : '',
                deadline: next?.deadline ?? deadline,
                unit: next?.unit ?? unit,
                awaiting: (next?.awaiting ?? awaiting) ? 1 : '',
            },
            { preserveState: true, replace: true },
        );
    }

    const columns = useMemo<ColumnDef<TaskRow>[]>(
        () => [
            {
                id: 'task_number',
                accessorKey: 'task_number',
                header: 'Number',
                cell: ({ row }) => <span className="font-mono text-xs text-slate-600">{row.original.task_number}</span>,
            },
            {
                id: 'title',
                accessorKey: 'title',
                header: 'Task',
                cell: ({ row }) => (
                    <Link href={`/tasks/${row.original.id}`} className="font-medium text-slate-900 hover:underline">
                        {row.original.title}
                    </Link>
                ),
            },
            {
                id: 'project',
                accessorFn: (row) => row.project?.label ?? '',
                header: 'Project',
                cell: ({ row }) =>
                    row.original.project ? (
                        <Link href={`/projects/${row.original.project.id}`} className="text-brand-teal hover:underline">
                            {row.original.project.label}
                        </Link>
                    ) : (
                        <span className="text-slate-400">No project</span>
                    ),
            },
            { id: 'assignee', accessorKey: 'assignee', header: 'Assignee', cell: ({ row }) => row.original.assignee ?? 'Unassigned' },
            {
                id: 'status',
                accessorKey: 'status_label',
                header: 'Status',
                cell: ({ row }) => <Badge tone={taskStatusTone(row.original.status)}>{row.original.status_label}</Badge>,
            },
            {
                id: 'priority',
                accessorKey: 'priority',
                header: 'Priority',
                cell: ({ row }) => <Badge tone={priorityTone(row.original.priority)}>{humanize(row.original.priority)}</Badge>,
            },
            {
                id: 'due_date',
                accessorKey: 'due_date',
                header: 'Due',
                cell: ({ row }) => (
                    <span className="inline-flex flex-wrap items-center gap-2">
                        {row.original.due_date ?? '—'}
                        {row.original.overdue && <Badge tone="red">overdue</Badge>}
                        {row.original.due_soon && <Badge tone="amber">due soon</Badge>}
                    </span>
                ),
            },
            {
                id: 'progress',
                accessorKey: 'progress',
                header: 'Progress',
                cell: ({ row }) => (row.original.progress === null ? <span className="text-slate-400">—</span> : `${row.original.progress}%`),
            },
            {
                id: 'actions',
                header: 'Actions',
                enableSorting: false,
                cell: ({ row }) => (
                    <div className="inline-flex items-center justify-end gap-1">
                        <IconButton href={`/tasks/${row.original.id}`} label="View task" icon={<IconEye />} />
                    </div>
                ),
            },
        ],
        [],
    );

    return (
        <AccessShell
            title="Tasks & deadlines"
            description="You only see the tasks your role's data scope allows, plus tasks you own, are assigned, or that belong to your projects."
        >
            <DataTable
                data={tasks.data}
                columns={columns}
                getRowId={(row) => String(row.id)}
                emptyMessage="No tasks to show."
                searchPlaceholder="Search by title or number"
                searchValue={search}
                onSearchChange={setSearch}
                onSearchSubmit={() => applyFilters()}
                serverPagination={{ links: tasks.links, from: tasks.from, to: tasks.to, total: tasks.total }}
                csvFilename="tasks.csv"
                csvColumns={[
                    { header: 'Number', value: (row) => row.task_number },
                    { header: 'Task', value: (row) => row.title },
                    { header: 'Project', value: (row) => row.project?.label ?? '' },
                    { header: 'Assignee', value: (row) => row.assignee },
                    { header: 'Status', value: (row) => row.status_label },
                    { header: 'Priority', value: (row) => row.priority },
                    { header: 'Due', value: (row) => row.due_date },
                ]}
                filters={
                    <>
                        <select aria-label="Status" className={filterClass} value={status} onChange={(e) => { setStatus(e.target.value); applyFilters({ status: e.target.value }); }}>
                            <option value="">Status: All</option>
                            {Object.entries(statuses).map(([key, label]) => (
                                <option key={key} value={key}>
                                    {label}
                                </option>
                            ))}
                        </select>
                        <select aria-label="Priority" className={filterClass} value={priority} onChange={(e) => { setPriority(e.target.value); applyFilters({ priority: e.target.value }); }}>
                            <option value="">Priority: All</option>
                            {priorities.map((item) => (
                                <option key={item} value={item}>
                                    {humanize(item)}
                                </option>
                            ))}
                        </select>
                        <select aria-label="Project" className={filterClass} value={project} onChange={(e) => { setProject(e.target.value); applyFilters({ project: e.target.value }); }}>
                            <option value="">Project: All</option>
                            {projects.map((item) => (
                                <option key={item.id} value={item.id}>
                                    {item.label}
                                </option>
                            ))}
                        </select>
                        <select aria-label="Deadline" className={filterClass} value={deadline} onChange={(e) => { setDeadline(e.target.value); applyFilters({ deadline: e.target.value }); }}>
                            <option value="">Deadline: Any</option>
                            <option value="overdue">Overdue</option>
                            <option value="soon">Due soon</option>
                        </select>
                        <select aria-label="Department" className={filterClass} value={unit} onChange={(e) => { setUnit(e.target.value); applyFilters({ unit: e.target.value }); }}>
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
                                onChange={(e) => { setAwaiting(e.target.checked); applyFilters({ awaiting: e.target.checked }); }}
                            />
                            Awaiting my review
                        </label>
                        <label className="flex items-center gap-2 text-sm text-slate-700">
                            <input
                                type="checkbox"
                                className="rounded border-slate-300 text-brand-teal focus:ring-brand-teal"
                                checked={mine}
                                onChange={(e) => { setMine(e.target.checked); applyFilters({ mine: e.target.checked }); }}
                            />
                            Assigned to me
                        </label>
                    </>
                }
                primaryAction={
                    can.create ? (
                        <Link href="/tasks/create" className="inline-flex items-center gap-2 rounded-xl bg-brand-teal px-4 py-2.5 text-sm font-semibold text-white hover:bg-brand-teal-hover">
                            <IconPlus className="size-4" />
                            New task
                        </Link>
                    ) : undefined
                }
            />
        </AccessShell>
    );
}
