import { Link, usePage } from '@inertiajs/react';
import { Plus, Tags } from 'lucide-react';
import { useState } from 'react';
import DashboardFilterNote from '@/components/common/dashboard-filter-note';
import AccessShell from '@/components/access/access-shell';
import { FilterCheck, FilterSelect, recordOptions } from '@/components/common/filter-select';
import YajraTable, { type YajraColumn } from '@/components/common/yajra-table';
import { Button } from '@/components/shadcn/button';
import { humanize } from '@/lib/projects';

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
    { data: 'actions', title: '', orderable: false, searchable: false, className: 'text-right' },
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
            actions={
                <>
                    {can.manageTypes && (
                        <Button variant="outline" asChild>
                            <Link href="/tickets/types">
                                <Tags /> Ticket types
                            </Link>
                        </Button>
                    )}
                    {can.create && (
                        <Button asChild>
                            <Link href="/tickets/create">
                                <Plus /> New ticket
                            </Link>
                        </Button>
                    )}
                </>
            }
        >
            {filters.open && <DashboardFilterNote label="open tickets (not closed or cancelled)" clearHref="/tickets" />}
            <div className="flex flex-wrap items-center gap-3">
                <FilterSelect label="Kind" value={kind} onChange={setKind} options={kinds.map((item) => ({ value: item, label: humanize(item) }))} />
                <FilterSelect label="Type" value={type} onChange={setType} options={types.map((item) => ({ value: String(item.id), label: item.name }))} />
                <FilterSelect label="Status" value={status} onChange={setStatus} options={recordOptions(statuses)} />
                <FilterSelect label="Priority" value={priority} onChange={setPriority} options={priorities.map((item) => ({ value: item, label: humanize(item) }))} />
                <FilterSelect label="Severity" value={severity} onChange={setSeverity} options={severities.map((item) => ({ value: item, label: humanize(item) }))} />
                <FilterSelect label="Project" value={project} onChange={setProject} className="w-auto min-w-48" options={projects.map((item) => ({ value: String(item.id), label: item.label }))} />
                <FilterSelect label="Unit" value={unit} onChange={setUnit} options={units.map((item) => ({ value: String(item.id), label: item.name }))} />
                <FilterSelect label="Target" value={deadline} onChange={setDeadline} options={[{ value: 'overdue', label: 'Overdue' }]} />
                <FilterCheck id="tickets-mine" label="Mine" checked={mine} onChange={setMine} />
            </div>

            {/* A real Yajra DataTable (search, sort, paging, filters), drawn as cards. order={null}: newest first until the user sorts. */}
            <YajraTable
                ajaxUrl="/tickets/data"
                columns={columns}
                order={null}
                variant="cards"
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
                    open: filters.open ? '1' : '',
                    task: filters.task === null ? '' : String(filters.task),
                }}
                emptyMessage="No tickets to show."
                searchPlaceholder="Search by title or number"
            />
        </AccessShell>
    );
}
