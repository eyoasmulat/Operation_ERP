import { type ColumnDef } from '@tanstack/react-table';
import { Link, router, usePage } from '@inertiajs/react';
import { useMemo, useState } from 'react';
import AccessShell from '../../components/access/access-shell';
import { Badge } from '../../components/access/ui';
import DataTable from '../../components/common/data-table';
import IconButton from '../../components/ui/icon-button';
import { IconEye, IconPlus } from '../../components/ui/icons';
import { meetingStatusTone } from '../../lib/meetings';

type MeetingRow = {
    id: number;
    meeting_number: string;
    title: string;
    starts_at: string | null;
    ends_at: string | null;
    location: string | null;
    unit: string | null;
    project: { id: number; label: string } | null;
    organizer: string | null;
    status: string;
    status_label: string;
    participants_count: number;
    action_items_count: number;
};

type PageProps = {
    meetings: {
        data: MeetingRow[];
        links: { url: string | null; label: string; active: boolean }[];
        from?: number | null;
        to?: number | null;
        total?: number;
    };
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

export default function MeetingsIndex() {
    const { meetings, filters, statuses, units, projects, can } = usePage<PageProps>().props;
    const [search, setSearch] = useState(filters.search);
    const [status, setStatus] = useState(filters.status);
    const [project, setProject] = useState(filters.project === null ? '' : String(filters.project));
    const [unit, setUnit] = useState(filters.unit === null ? '' : String(filters.unit));
    const [mine, setMine] = useState(filters.mine);

    function applyFilters(next?: Partial<Record<string, string | boolean>>) {
        router.get(
            '/meetings',
            {
                search: (next?.search as string | undefined) ?? search,
                status: (next?.status as string | undefined) ?? status,
                project: (next?.project as string | undefined) ?? project,
                unit: (next?.unit as string | undefined) ?? unit,
                task: filters.task ?? undefined,
                mine: (next?.mine as boolean | undefined) ?? mine,
            },
            { preserveState: true, replace: true },
        );
    }

    const columns = useMemo<ColumnDef<MeetingRow>[]>(
        () => [
            {
                header: 'Meeting',
                accessorKey: 'meeting_number',
                cell: ({ row }) => (
                    <div>
                        <span className="font-mono text-xs text-slate-500">{row.original.meeting_number}</span>
                        <span className="mt-0.5 block font-medium text-slate-900">{row.original.title}</span>
                    </div>
                ),
            },
            {
                header: 'When',
                cell: ({ row }) => <span className="text-sm text-slate-700">{row.original.starts_at ?? '—'}</span>,
            },
            {
                header: 'Scope',
                cell: ({ row }) => <span className="text-sm text-slate-700">{row.original.project?.label ?? row.original.unit ?? '—'}</span>,
            },
            {
                header: 'Organizer',
                cell: ({ row }) => <span className="text-sm text-slate-700">{row.original.organizer ?? '—'}</span>,
            },
            {
                header: 'Status',
                cell: ({ row }) => <Badge tone={meetingStatusTone(row.original.status)}>{row.original.status_label}</Badge>,
            },
            {
                header: 'People / actions',
                cell: ({ row }) => (
                    <span className="text-sm text-slate-700">
                        {row.original.participants_count} / {row.original.action_items_count}
                    </span>
                ),
            },
            {
                id: 'actions',
                header: '',
                cell: ({ row }) => <IconButton href={`/meetings/${row.original.id}`} label="View meeting" icon={<IconEye />} />,
            },
        ],
        [],
    );

    return (
        <AccessShell title="Meetings" description="Schedule meetings, capture notes and decisions, and track follow-up action items.">
            <DataTable
                columns={columns}
                data={meetings.data}
                getRowId={(row) => String(row.id)}
                emptyMessage="No meetings to show."
                searchPlaceholder="Search by title or number"
                searchValue={search}
                onSearchChange={setSearch}
                onSearchSubmit={() => applyFilters()}
                serverPagination={{ links: meetings.links, from: meetings.from, to: meetings.to, total: meetings.total }}
                csvFilename="meetings.csv"
                primaryAction={
                    can.create ? (
                        <Link href="/meetings/create" className="inline-flex items-center gap-2 rounded-xl bg-brand-teal px-4 py-2.5 text-sm font-semibold text-white hover:bg-brand-teal-hover">
                            <IconPlus /> New meeting
                        </Link>
                    ) : undefined
                }
                filters={
                    <>
                        <select aria-label="Status" className={filterClass} value={status} onChange={(e) => { setStatus(e.target.value); applyFilters({ status: e.target.value }); }}>
                            <option value="">Status: All</option>
                            {Object.entries(statuses).map(([key, label]) => (
                                <option key={key} value={key}>{label}</option>
                            ))}
                        </select>
                        <select aria-label="Unit" className={filterClass} value={unit} onChange={(e) => { setUnit(e.target.value); applyFilters({ unit: e.target.value }); }}>
                            <option value="">Unit: All</option>
                            {units.map((u) => (
                                <option key={u.id} value={u.id}>{u.name}</option>
                            ))}
                        </select>
                        <select aria-label="Project" className={filterClass} value={project} onChange={(e) => { setProject(e.target.value); applyFilters({ project: e.target.value }); }}>
                            <option value="">Project: All</option>
                            {projects.map((p) => (
                                <option key={p.id} value={p.id}>{p.label}</option>
                            ))}
                        </select>
                        <label className="inline-flex items-center gap-2 text-sm text-slate-700">
                            <input type="checkbox" checked={mine} onChange={(e) => { setMine(e.target.checked); applyFilters({ mine: e.target.checked }); }} />
                            Mine
                        </label>
                    </>
                }
            />
        </AccessShell>
    );
}
