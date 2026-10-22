import { Link, usePage } from '@inertiajs/react';
import { useState } from 'react';
import AccessShell from '../../components/access/access-shell';
import YajraTable, { type YajraColumn } from '../../components/common/yajra-table';
import { IconPlus } from '../../components/ui/icons';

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

const filterClass =
    'rounded-xl border border-slate-200 bg-white px-3 py-2.5 text-sm text-slate-900 outline-none focus:border-brand-teal focus:ring-2 focus:ring-brand-teal/20';

// Stable module-level constant: the table reads these once when it is created.
const columns: YajraColumn[] = [
    { data: 'meeting_number', title: 'Meeting' },
    { data: 'starts_at', title: 'When', searchable: false },
    { data: 'scope', title: 'Scope', orderable: false, searchable: false },
    { data: 'organizer', title: 'Organizer', orderable: false, searchable: false },
    { data: 'status', title: 'Status', searchable: false },
    { data: 'people', title: 'People / actions', searchable: false },
    { data: 'actions', title: '', orderable: false, searchable: false, className: 'text-right' },
];

export default function MeetingsIndex() {
    const { filters, statuses, units, projects, can } = usePage<PageProps>().props;
    const [status, setStatus] = useState(filters.status);
    const [project, setProject] = useState(filters.project === null ? '' : String(filters.project));
    const [unit, setUnit] = useState(filters.unit === null ? '' : String(filters.unit));
    const [mine, setMine] = useState(filters.mine);

    return (
        <AccessShell title="Meetings" description="Schedule meetings, capture notes and decisions, and track follow-up action items.">
            <div className="flex flex-wrap items-center justify-between gap-3">
                <div className="flex flex-wrap items-center gap-2">
                    <select aria-label="Status" className={filterClass} value={status} onChange={(event) => setStatus(event.target.value)}>
                        <option value="">Status: All</option>
                        {Object.entries(statuses).map(([key, label]) => (
                            <option key={key} value={key}>
                                {label}
                            </option>
                        ))}
                    </select>
                    <select aria-label="Unit" className={filterClass} value={unit} onChange={(event) => setUnit(event.target.value)}>
                        <option value="">Unit: All</option>
                        {units.map((item) => (
                            <option key={item.id} value={item.id}>
                                {item.name}
                            </option>
                        ))}
                    </select>
                    <select aria-label="Project" className={filterClass} value={project} onChange={(event) => setProject(event.target.value)}>
                        <option value="">Project: All</option>
                        {projects.map((item) => (
                            <option key={item.id} value={item.id}>
                                {item.label}
                            </option>
                        ))}
                    </select>
                    <label className="inline-flex items-center gap-2 text-sm text-slate-700">
                        <input type="checkbox" checked={mine} onChange={(event) => setMine(event.target.checked)} />
                        Mine
                    </label>
                </div>
                {can.create && (
                    <Link
                        href="/meetings/create"
                        className="inline-flex items-center gap-2 rounded-xl bg-brand-teal px-4 py-2.5 text-sm font-semibold text-white hover:bg-brand-teal-hover"
                    >
                        <IconPlus className="size-4" />
                        New meeting
                    </Link>
                )}
            </div>

            {/* order={null}: newest meetings first (server default) until the user sorts by a column. */}
            <YajraTable
                ajaxUrl="/meetings/data"
                columns={columns}
                order={null}
                // task comes from the URL (?task=) when arriving from a task; the server derives its project.
                params={{ status, unit, project, task: filters.task === null ? '' : String(filters.task), mine: mine ? '1' : '' }}
                emptyMessage="No meetings to show."
                searchPlaceholder="Search by title or number"
            />
        </AccessShell>
    );
}
