import { Link, usePage } from '@inertiajs/react';
import { useState } from 'react';
import AccessShell from '../../components/access/access-shell';
import YajraTable, { type YajraColumn } from '../../components/common/yajra-table';
import { IconPlus } from '../../components/ui/icons';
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

const filterClass =
    'rounded-xl border border-slate-200 bg-white px-3 py-2.5 text-sm text-slate-900 outline-none focus:border-brand-teal focus:ring-2 focus:ring-brand-teal/20';

// Stable module-level constant: the table reads these once when it is created.
const columns: YajraColumn[] = [
    { data: 'ticket_number', title: 'Number' },
    { data: 'title', title: 'Title' },
    { data: 'type', title: 'Type', searchable: false },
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

    return (
        <AccessShell
            title="Tickets, issues & risks"
            description="Operational issues, risks and blockers in one place. Linked to projects and tasks when relevant."
        >
            {can.manageTypes && (
                <div className="flex flex-wrap gap-4 text-sm">
                    <Link href="/tickets/types" className="font-medium text-indigo-600 hover:text-indigo-800">
                        Manage ticket types
                    </Link>
                </div>
            )}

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
                    <select aria-label="Kind" className={filterClass} value={kind} onChange={(e) => setKind(e.target.value)}>
                        <option value="">Kind: All</option>
                        {kinds.map((item) => (
                            <option key={item} value={item}>
                                {humanize(item)}
                            </option>
                        ))}
                    </select>
                    <select aria-label="Type" className={filterClass} value={type} onChange={(e) => setType(e.target.value)}>
                        <option value="">Type: All</option>
                        {types.map((item) => (
                            <option key={item.id} value={item.id}>
                                {item.name}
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
                    <select aria-label="Severity" className={filterClass} value={severity} onChange={(e) => setSeverity(e.target.value)}>
                        <option value="">Severity: All</option>
                        {severities.map((item) => (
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
                    <select aria-label="Unit" className={filterClass} value={unit} onChange={(e) => setUnit(e.target.value)}>
                        <option value="">Unit: All</option>
                        {units.map((item) => (
                            <option key={item.id} value={item.id}>
                                {item.name}
                            </option>
                        ))}
                    </select>
                    <select aria-label="Deadline" className={filterClass} value={deadline} onChange={(e) => setDeadline(e.target.value)}>
                        <option value="">Target: Any</option>
                        <option value="overdue">Overdue</option>
                    </select>
                    <label className="flex items-center gap-2 text-sm text-slate-700">
                        <input
                            type="checkbox"
                            className="rounded border-slate-300 text-brand-teal focus:ring-brand-teal"
                            checked={mine}
                            onChange={(e) => setMine(e.target.checked)}
                        />
                        Mine
                    </label>
                </div>
                {can.create && (
                    <Link
                        href="/tickets/create"
                        className="inline-flex items-center gap-2 rounded-xl bg-brand-teal px-4 py-2.5 text-sm font-semibold text-white hover:bg-brand-teal-hover"
                    >
                        <IconPlus className="size-4" />
                        New ticket
                    </Link>
                )}
            </div>

            {/* order={null}: newest tickets first (server default) until the user sorts by a column. */}
            <YajraTable
                ajaxUrl="/tickets/data"
                columns={columns}
                order={null}
                // task comes from the URL (?task=) when arriving from a task page.
                params={{
                    status,
                    priority,
                    severity,
                    type,
                    kind,
                    project,
                    unit,
                    deadline,
                    mine: mine ? '1' : '',
                    task: filters.task === null ? '' : String(filters.task),
                }}
                emptyMessage="No tickets to show."
                searchPlaceholder="Search by title or number"
            />
        </AccessShell>
    );
}
