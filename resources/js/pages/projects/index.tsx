import { type ColumnDef } from '@tanstack/react-table';
import { Link, router, usePage } from '@inertiajs/react';
import { useMemo, useState } from 'react';
import AccessShell from '../../components/access/access-shell';
import { Badge } from '../../components/access/ui';
import DataTable from '../../components/common/data-table';
import IconButton from '../../components/ui/icon-button';
import { IconEye, IconPlus } from '../../components/ui/icons';
import { humanize, priorityTone, projectStatusTone } from '../../lib/projects';

type ProjectRow = {
    id: number;
    project_number: string;
    name: string;
    unit: string | null;
    owner: string | null;
    lead: string | null;
    status: string;
    status_label: string;
    priority: string;
    start_date: string | null;
    planned_end_date: string | null;
    progress: number | null;
    overdue: boolean;
    restricted: boolean;
    archived: boolean;
};

type ProjectsPageProps = {
    projects: {
        data: ProjectRow[];
        links: { url: string | null; label: string; active: boolean }[];
        from?: number | null;
        to?: number | null;
        total?: number;
    };
    filters: { search: string; status: string; priority: string; unit: number | null; mine: boolean; archived: boolean };
    units: { id: number; name: string }[];
    statuses: Record<string, string>;
    priorities: string[];
    can: { create: boolean; viewArchived: boolean };
};

const filterClass =
    'rounded-xl border border-slate-200 bg-white px-3 py-2.5 text-sm text-slate-900 outline-none focus:border-brand-teal focus:ring-2 focus:ring-brand-teal/20';

export default function ProjectsIndex() {
    const { projects, filters, units, statuses, priorities, can } = usePage<ProjectsPageProps>().props;
    const [search, setSearch] = useState(filters.search);
    const [status, setStatus] = useState(filters.status);
    const [priority, setPriority] = useState(filters.priority);
    const [unit, setUnit] = useState(filters.unit === null ? '' : String(filters.unit));
    const [mine, setMine] = useState(filters.mine);
    const [archived, setArchived] = useState(filters.archived);

    function applyFilters(next?: { search?: string; status?: string; priority?: string; unit?: string; mine?: boolean; archived?: boolean }) {
        router.get(
            '/projects',
            {
                search: next?.search ?? search,
                status: next?.status ?? status,
                priority: next?.priority ?? priority,
                unit: next?.unit ?? unit,
                mine: (next?.mine ?? mine) ? 1 : '',
                archived: (next?.archived ?? archived) ? 1 : '',
            },
            { preserveState: true, replace: true },
        );
    }

    const columns = useMemo<ColumnDef<ProjectRow>[]>(
        () => [
            {
                id: 'project_number',
                accessorKey: 'project_number',
                header: 'Number',
                cell: ({ row }) => <span className="font-mono text-xs text-slate-600">{row.original.project_number}</span>,
            },
            {
                id: 'name',
                accessorKey: 'name',
                header: 'Project',
                cell: ({ row }) => (
                    <span className="inline-flex flex-wrap items-center gap-2 font-medium text-slate-900">
                        <Link href={`/projects/${row.original.id}`} className="hover:underline">
                            {row.original.name}
                        </Link>
                        {row.original.restricted && <Badge tone="slate">restricted</Badge>}
                        {row.original.overdue && <Badge tone="red">overdue</Badge>}
                    </span>
                ),
            },
            { id: 'unit', accessorKey: 'unit', header: 'Unit', cell: ({ row }) => row.original.unit ?? '—' },
            { id: 'owner', accessorKey: 'owner', header: 'Owner', cell: ({ row }) => row.original.owner ?? '—' },
            { id: 'lead', accessorKey: 'lead', header: 'Lead', cell: ({ row }) => row.original.lead ?? '—' },
            {
                id: 'status',
                accessorKey: 'status_label',
                header: 'Status',
                cell: ({ row }) => (
                    <span className="inline-flex flex-wrap items-center gap-2">
                        <Badge tone={projectStatusTone(row.original.status)}>{row.original.status_label}</Badge>
                        {row.original.archived && <Badge tone="amber">archived</Badge>}
                    </span>
                ),
            },
            {
                id: 'priority',
                accessorKey: 'priority',
                header: 'Priority',
                cell: ({ row }) => <Badge tone={priorityTone(row.original.priority)}>{humanize(row.original.priority)}</Badge>,
            },
            {
                id: 'progress',
                accessorKey: 'progress',
                header: 'Progress',
                cell: ({ row }) =>
                    row.original.progress === null ? (
                        <span className="text-slate-400">—</span>
                    ) : (
                        <span className="inline-flex items-center gap-2">
                            <span className="h-1.5 w-20 rounded-full bg-slate-200">
                                <span className="block h-1.5 rounded-full bg-brand-teal" style={{ width: `${row.original.progress}%` }} />
                            </span>
                            <span className="text-xs text-slate-600">{row.original.progress}%</span>
                        </span>
                    ),
            },
            { id: 'planned_end_date', accessorKey: 'planned_end_date', header: 'Planned end', cell: ({ row }) => row.original.planned_end_date ?? '—' },
            {
                id: 'actions',
                header: 'Actions',
                enableSorting: false,
                cell: ({ row }) => (
                    <div className="inline-flex items-center justify-end gap-1">
                        <IconButton href={`/projects/${row.original.id}`} label="View project" icon={<IconEye />} />
                    </div>
                ),
            },
        ],
        [],
    );

    return (
        <AccessShell
            title="Projects"
            description="You only see the projects your role's data scope allows, plus every project you own, lead or belong to."
        >
            <DataTable
                data={projects.data}
                columns={columns}
                getRowId={(row) => String(row.id)}
                emptyMessage="No projects to show."
                searchPlaceholder="Search by name or number"
                searchValue={search}
                onSearchChange={setSearch}
                onSearchSubmit={() => applyFilters()}
                serverPagination={{ links: projects.links, from: projects.from, to: projects.to, total: projects.total }}
                csvFilename="projects.csv"
                csvColumns={[
                    { header: 'Number', value: (row) => row.project_number },
                    { header: 'Project', value: (row) => row.name },
                    { header: 'Unit', value: (row) => row.unit },
                    { header: 'Owner', value: (row) => row.owner },
                    { header: 'Lead', value: (row) => row.lead },
                    { header: 'Status', value: (row) => row.status_label },
                    { header: 'Priority', value: (row) => row.priority },
                    { header: 'Progress %', value: (row) => (row.progress === null ? '' : String(row.progress)) },
                    { header: 'Planned end', value: (row) => row.planned_end_date },
                ]}
                filters={
                    <>
                        <select
                            aria-label="Status"
                            className={filterClass}
                            value={status}
                            onChange={(event) => {
                                setStatus(event.target.value);
                                applyFilters({ status: event.target.value });
                            }}
                        >
                            <option value="">Status: All</option>
                            {Object.entries(statuses).map(([key, label]) => (
                                <option key={key} value={key}>
                                    {label}
                                </option>
                            ))}
                        </select>
                        <select
                            aria-label="Priority"
                            className={filterClass}
                            value={priority}
                            onChange={(event) => {
                                setPriority(event.target.value);
                                applyFilters({ priority: event.target.value });
                            }}
                        >
                            <option value="">Priority: All</option>
                            {priorities.map((item) => (
                                <option key={item} value={item}>
                                    {humanize(item)}
                                </option>
                            ))}
                        </select>
                        <select
                            aria-label="Unit"
                            className={filterClass}
                            value={unit}
                            onChange={(event) => {
                                setUnit(event.target.value);
                                applyFilters({ unit: event.target.value });
                            }}
                        >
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
                                onChange={(event) => {
                                    setMine(event.target.checked);
                                    applyFilters({ mine: event.target.checked });
                                }}
                            />
                            My projects
                        </label>
                        {can.viewArchived && (
                            <label className="flex items-center gap-2 text-sm text-slate-700">
                                <input
                                    type="checkbox"
                                    className="rounded border-slate-300 text-brand-teal focus:ring-brand-teal"
                                    checked={archived}
                                    onChange={(event) => {
                                        setArchived(event.target.checked);
                                        applyFilters({ archived: event.target.checked });
                                    }}
                                />
                                Archived only
                            </label>
                        )}
                    </>
                }
                primaryAction={
                    can.create ? (
                        <Link
                            href="/projects/create"
                            className="inline-flex items-center gap-2 rounded-xl bg-brand-teal px-4 py-2.5 text-sm font-semibold text-white hover:bg-brand-teal-hover"
                        >
                            <IconPlus className="size-4" />
                            New project
                        </Link>
                    ) : undefined
                }
            />
        </AccessShell>
    );
}
