import { type ColumnDef } from '@tanstack/react-table';
import { Link, router, usePage } from '@inertiajs/react';
import { useMemo, useState } from 'react';
import AccessShell from '../../components/access/access-shell';
import { Badge } from '../../components/access/ui';
import DataTable from '../../components/common/data-table';
import IconButton from '../../components/ui/icon-button';
import { IconEye, IconPlus } from '../../components/ui/icons';
import { humanize, priorityTone } from '../../lib/projects';
import { ticketStatusTone } from '../../lib/tickets';

type TicketRow = {
    id: number;
    ticket_number: string;
    title: string;
    type: { name: string; kind: string } | null;
    project: { id: number; label: string } | null;
    owner: string | null;
    reporter: string | null;
    status: string;
    status_label: string;
    priority: string;
    severity: string;
    target_resolution_on: string | null;
    overdue: boolean;
};

type PageProps = {
    tickets: {
        data: TicketRow[];
        links: { url: string | null; label: string; active: boolean }[];
        from?: number | null;
        to?: number | null;
        total?: number;
    };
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

export default function TicketsIndex() {
    const { tickets, filters, types, kinds, statuses, priorities, severities, units, projects, can } = usePage<PageProps>().props;
    const [search, setSearch] = useState(filters.search);
    const [status, setStatus] = useState(filters.status);
    const [priority, setPriority] = useState(filters.priority);
    const [severity, setSeverity] = useState(filters.severity);
    const [type, setType] = useState(filters.type === null ? '' : String(filters.type));
    const [kind, setKind] = useState(filters.kind);
    const [project, setProject] = useState(filters.project === null ? '' : String(filters.project));
    const [mine, setMine] = useState(filters.mine);
    const [unit, setUnit] = useState(filters.unit === null ? '' : String(filters.unit));
    const [deadline, setDeadline] = useState(filters.deadline);

    function applyFilters(next?: Partial<Record<string, string | boolean>>) {
        router.get(
            '/tickets',
            {
                search: (next?.search as string | undefined) ?? search,
                status: (next?.status as string | undefined) ?? status,
                priority: (next?.priority as string | undefined) ?? priority,
                severity: (next?.severity as string | undefined) ?? severity,
                type: (next?.type as string | undefined) ?? type,
                kind: (next?.kind as string | undefined) ?? kind,
                project: (next?.project as string | undefined) ?? project,
                mine: ((next?.mine as boolean | undefined) ?? mine) ? 1 : '',
                unit: (next?.unit as string | undefined) ?? unit,
                deadline: (next?.deadline as string | undefined) ?? deadline,
                task: filters.task ?? '',
            },
            { preserveState: true, replace: true },
        );
    }

    const columns = useMemo<ColumnDef<TicketRow>[]>(
        () => [
            {
                id: 'ticket_number',
                accessorKey: 'ticket_number',
                header: 'Number',
                cell: ({ row }) => <span className="font-mono text-xs text-slate-600">{row.original.ticket_number}</span>,
            },
            {
                id: 'title',
                accessorKey: 'title',
                header: 'Title',
                cell: ({ row }) => (
                    <span className="inline-flex flex-wrap items-center gap-2 font-medium text-slate-900">
                        {row.original.title}
                        {row.original.overdue && <Badge tone="red">overdue</Badge>}
                    </span>
                ),
            },
            {
                id: 'type',
                header: 'Type',
                cell: ({ row }) =>
                    row.original.type ? (
                        <span className="text-sm text-slate-700">
                            {row.original.type.name} <span className="text-xs capitalize text-slate-400">({row.original.type.kind})</span>
                        </span>
                    ) : (
                        '—'
                    ),
            },
            {
                id: 'project',
                header: 'Project',
                cell: ({ row }) =>
                    row.original.project ? (
                        <Link href={`/projects/${row.original.project.id}`} className="text-indigo-600 hover:text-indigo-800">
                            {row.original.project.label}
                        </Link>
                    ) : (
                        <span className="text-slate-400">—</span>
                    ),
            },
            { id: 'owner', accessorKey: 'owner', header: 'Owner', cell: ({ row }) => row.original.owner ?? 'Unassigned' },
            {
                id: 'status',
                accessorKey: 'status_label',
                header: 'Status',
                cell: ({ row }) => <Badge tone={ticketStatusTone(row.original.status)}>{row.original.status_label}</Badge>,
            },
            {
                id: 'priority',
                accessorKey: 'priority',
                header: 'Priority',
                cell: ({ row }) => <Badge tone={priorityTone(row.original.priority)}>{humanize(row.original.priority)}</Badge>,
            },
            {
                id: 'actions',
                header: 'Actions',
                enableSorting: false,
                cell: ({ row }) => (
                    <div className="inline-flex items-center justify-end gap-1">
                        <IconButton href={`/tickets/${row.original.id}`} label="View ticket" icon={<IconEye />} />
                    </div>
                ),
            },
        ],
        [],
    );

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
            <DataTable
                data={tickets.data}
                columns={columns}
                getRowId={(row) => String(row.id)}
                emptyMessage="No tickets to show."
                searchPlaceholder="Search by title or number"
                searchValue={search}
                onSearchChange={setSearch}
                onSearchSubmit={() => applyFilters()}
                serverPagination={{ links: tickets.links, from: tickets.from, to: tickets.to, total: tickets.total }}
                csvFilename="tickets.csv"
                csvColumns={[
                    { header: 'Number', value: (row) => row.ticket_number },
                    { header: 'Title', value: (row) => row.title },
                    { header: 'Type', value: (row) => row.type?.name },
                    { header: 'Status', value: (row) => row.status_label },
                    { header: 'Priority', value: (row) => row.priority },
                    { header: 'Owner', value: (row) => row.owner },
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
                        <select aria-label="Kind" className={filterClass} value={kind} onChange={(e) => { setKind(e.target.value); applyFilters({ kind: e.target.value }); }}>
                            <option value="">Kind: All</option>
                            {kinds.map((item) => (
                                <option key={item} value={item}>
                                    {humanize(item)}
                                </option>
                            ))}
                        </select>
                        <select aria-label="Type" className={filterClass} value={type} onChange={(e) => { setType(e.target.value); applyFilters({ type: e.target.value }); }}>
                            <option value="">Type: All</option>
                            {types.map((item) => (
                                <option key={item.id} value={item.id}>
                                    {item.name}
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
                        <select aria-label="Severity" className={filterClass} value={severity} onChange={(e) => { setSeverity(e.target.value); applyFilters({ severity: e.target.value }); }}>
                            <option value="">Severity: All</option>
                            {severities.map((item) => (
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
                        <select aria-label="Unit" className={filterClass} value={unit} onChange={(e) => { setUnit(e.target.value); applyFilters({ unit: e.target.value }); }}>
                            <option value="">Unit: All</option>
                            {units.map((item) => (
                                <option key={item.id} value={item.id}>
                                    {item.name}
                                </option>
                            ))}
                        </select>
                        <select aria-label="Deadline" className={filterClass} value={deadline} onChange={(e) => { setDeadline(e.target.value); applyFilters({ deadline: e.target.value }); }}>
                            <option value="">Target: Any</option>
                            <option value="overdue">Overdue</option>
                        </select>
                        <label className="flex items-center gap-2 text-sm text-slate-700">
                            <input
                                type="checkbox"
                                className="rounded border-slate-300 text-brand-teal focus:ring-brand-teal"
                                checked={mine}
                                onChange={(e) => { setMine(e.target.checked); applyFilters({ mine: e.target.checked }); }}
                            />
                            Mine
                        </label>
                    </>
                }
                primaryAction={
                    can.create ? (
                        <Link href="/tickets/create" className="inline-flex items-center gap-2 rounded-xl bg-brand-teal px-4 py-2.5 text-sm font-semibold text-white hover:bg-brand-teal-hover">
                            <IconPlus className="size-4" />
                            New ticket
                        </Link>
                    ) : undefined
                }
            />
        </AccessShell>
    );
}
