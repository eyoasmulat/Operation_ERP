import { Link, usePage } from '@inertiajs/react';
import { useState } from 'react';
import AccessShell from '../../components/access/access-shell';
import YajraTable, { type YajraColumn } from '../../components/common/yajra-table';
import { IconPlus } from '../../components/ui/icons';
import { humanize } from '../../lib/projects';

type ProjectsPageProps = {
    filters: { search: string; status: string; priority: string; unit: number | null; mine: boolean; archived: boolean };
    units: { id: number; name: string }[];
    statuses: Record<string, string>;
    priorities: string[];
    can: { create: boolean; viewArchived: boolean; workflow?: boolean };
};

const filterClass =
    'rounded-xl border border-slate-200 bg-white px-3 py-2.5 text-sm text-slate-900 outline-none focus:border-brand-teal focus:ring-2 focus:ring-brand-teal/20';

const columns: YajraColumn[] = [
    { data: 'project_number', title: 'Number' },
    { data: 'name', title: 'Project' },
    { data: 'unit', title: 'Unit', searchable: false },
    { data: 'owner', title: 'Owner', searchable: false },
    { data: 'lead', title: 'Lead', searchable: false },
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

    return (
        <AccessShell
            title="Projects"
            description="You only see the projects your role's data scope allows, plus every project you own, lead or belong to."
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
                    <select aria-label="Unit" className={filterClass} value={unit} onChange={(e) => setUnit(e.target.value)}>
                        <option value="">Unit: All</option>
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
                            checked={mine}
                            onChange={(e) => setMine(e.target.checked)}
                        />
                        My projects
                    </label>
                    {can.viewArchived && (
                        <label className="flex items-center gap-2 text-sm text-slate-700">
                            <input
                                type="checkbox"
                                className="rounded border-slate-300 text-brand-teal focus:ring-brand-teal"
                                checked={archived}
                                onChange={(e) => setArchived(e.target.checked)}
                            />
                            Archived only
                        </label>
                    )}
                </div>
                {can.workflow && (
                    <Link href="/workflow/project" className="text-sm font-semibold text-primary hover:underline">
                        Workflow rules
                    </Link>
                )}
                {can.create && (
                    <Link
                        href="/projects/create"
                        className="inline-flex items-center gap-2 rounded-xl bg-brand-teal px-4 py-2.5 text-sm font-semibold text-white hover:bg-brand-teal-hover"
                    >
                        <IconPlus className="size-4" />
                        New project
                    </Link>
                )}
            </div>

            {/* order={null}: newest projects first (server default) until the user sorts by a column. */}
            <YajraTable
                ajaxUrl="/projects/data"
                columns={columns}
                order={null}
                params={{ status, priority, unit, mine: mine ? '1' : '', archived: archived ? '1' : '' }}
                emptyMessage="No projects to show."
                searchPlaceholder="Search by name or number"
            />
        </AccessShell>
    );
}
