import { type ColumnDef } from '@tanstack/react-table';
import { Link, router, usePage } from '@inertiajs/react';
import { useMemo, useState } from 'react';
import AccessShell from '../../../components/access/access-shell';
import DataTable from '../../../components/common/data-table';
import IconButton from '../../../components/ui/icon-button';
import { IconBan, IconCheckCircle, IconPencil, IconPlus } from '../../../components/ui/icons';

type UnitRow = {
    id: number;
    name: string;
    code: string | null;
    type: string;
    type_label: string;
    parent: string | null;
    is_active: boolean;
    status: 'active' | 'inactive' | 'scheduled' | 'ended';
    starts_on: string | null;
    ends_on: string | null;
    lead: string | null;
    depth: number;
    members_count: number;
};

type UnitsPageProps = {
    units: UnitRow[];
    can: { create: boolean; update: boolean; deactivate: boolean; manageTypes: boolean };
};

const filterClass =
    'rounded-xl border border-slate-200 bg-white px-3 py-2.5 text-sm text-slate-900 outline-none focus:border-brand-teal focus:ring-2 focus:ring-brand-teal/20';

export default function UnitsIndex() {
    const { units, can } = usePage<UnitsPageProps>().props;
    const [type, setType] = useState('');
    const [status, setStatus] = useState('');

    const types = useMemo(
        () => [...new Map(units.map((unit) => [unit.type, unit.type_label] as const)).entries()].sort((a, b) => a[1].localeCompare(b[1])),
        [units],
    );

    const filtered = useMemo(() => {
        return units.filter((unit) => {
            if (type && unit.type !== type) {
                return false;
            }

            if (status && unit.status !== status) {
                return false;
            }

            return true;
        });
    }, [units, type, status]);

    const columns = useMemo<ColumnDef<UnitRow>[]>(
        () => [
            {
                id: 'name',
                accessorKey: 'name',
                header: 'Unit',
                cell: ({ row }) => (
                    <span className="font-medium text-slate-900" style={{ paddingLeft: `${row.original.depth * 1.25}rem` }}>
                        {row.original.depth > 0 && <span className="mr-1 text-slate-400">↳</span>}
                        {row.original.name}
                    </span>
                ),
            },
            {
                id: 'code',
                accessorKey: 'code',
                header: 'Code',
                cell: ({ row }) => <span className="font-mono text-xs text-slate-600">{row.original.code ?? '—'}</span>,
            },
            {
                id: 'type',
                accessorKey: 'type_label',
                header: 'Type',
            },
            {
                id: 'lead',
                accessorKey: 'lead',
                header: 'Lead',
                cell: ({ row }) => row.original.lead ?? '—',
            },
            {
                id: 'dates',
                accessorFn: (row) => row.ends_on ?? row.starts_on ?? '',
                header: 'Runs',
                cell: ({ row }) =>
                    row.original.starts_on || row.original.ends_on ? (
                        <span className="text-xs text-slate-600">
                            {row.original.starts_on ?? '…'} → {row.original.ends_on ?? '…'}
                        </span>
                    ) : (
                        '—'
                    ),
            },
            {
                id: 'parent',
                accessorKey: 'parent',
                header: 'Parent',
                cell: ({ row }) => row.original.parent ?? '—',
            },
            {
                id: 'members_count',
                accessorKey: 'members_count',
                header: 'Employees',
            },
            {
                id: 'status',
                accessorFn: (row) => row.status,
                header: 'Status',
                cell: ({ row }) => (
                    <span
                        className={
                            row.original.status === 'active'
                                ? 'font-medium text-emerald-700'
                                : row.original.status === 'scheduled'
                                  ? 'font-medium text-amber-700'
                                  : 'font-medium text-slate-500'
                        }
                    >
                        {row.original.status.charAt(0).toUpperCase() + row.original.status.slice(1)}
                    </span>
                ),
            },
            {
                id: 'actions',
                header: 'Actions',
                enableSorting: false,
                cell: ({ row }) => (
                    <div className="inline-flex items-center justify-end gap-1">
                        <IconButton href={`/organization/units/${row.original.id}/edit`} label="Edit unit" icon={<IconPencil />} />
                        {can.deactivate && row.original.is_active && (
                            <IconButton
                                label="Deactivate unit"
                                tone="danger"
                                icon={<IconBan />}
                                onClick={() => router.post(`/organization/units/${row.original.id}/deactivate`, {}, { preserveScroll: true })}
                            />
                        )}
                        {can.deactivate && !row.original.is_active && (
                            <IconButton
                                label="Activate unit"
                                tone="success"
                                icon={<IconCheckCircle />}
                                onClick={() => router.post(`/organization/units/${row.original.id}/activate`, {}, { preserveScroll: true })}
                            />
                        )}
                    </div>
                ),
            },
        ],
        [can.deactivate],
    );

    return (
        <AccessShell title="Organizational Units" description="Departments, teams, projects and temporary working groups, and their hierarchy.">
            <DataTable
                data={filtered}
                columns={columns}
                getRowId={(row) => String(row.id)}
                pageSize={10}
                emptyMessage="No units yet."
                searchPlaceholder="Search by unit name, code or parent"
                filters={
                    <>
                        <select aria-label="Type" className={filterClass} value={type} onChange={(event) => setType(event.target.value)}>
                            <option value="">Type: All</option>
                            {types.map(([key, label]) => (
                                <option key={key} value={key}>
                                    {label}
                                </option>
                            ))}
                        </select>
                        <select aria-label="Status" className={filterClass} value={status} onChange={(event) => setStatus(event.target.value)}>
                            <option value="">Status: All</option>
                            <option value="active">Active</option>
                            <option value="scheduled">Scheduled</option>
                            <option value="ended">Ended</option>
                            <option value="inactive">Inactive</option>
                        </select>
                    </>
                }
                csvFilename="organizational-units.csv"
                csvColumns={[
                    { header: 'Unit', value: (row) => row.name },
                    { header: 'Code', value: (row) => row.code },
                    { header: 'Type', value: (row) => row.type_label },
                    { header: 'Lead', value: (row) => row.lead },
                    { header: 'Starts on', value: (row) => row.starts_on },
                    { header: 'Ends on', value: (row) => row.ends_on },
                    { header: 'Parent', value: (row) => row.parent },
                    { header: 'Employees', value: (row) => row.members_count },
                    { header: 'Status', value: (row) => row.status },
                ]}
                primaryAction={
                    <div className="flex flex-wrap items-center gap-2">
                        <Link href="/organization/types" className="rounded-xl px-3 py-2.5 text-sm font-medium text-brand-teal hover:text-brand-teal-hover">
                            Unit types
                        </Link>
                        {can.create && (
                            <Link
                                href="/organization/units/create"
                                className="inline-flex items-center gap-2 rounded-xl bg-brand-teal px-4 py-2.5 text-sm font-semibold tracking-wide text-white uppercase hover:bg-brand-teal-hover"
                            >
                                <IconPlus className="size-4" />
                                Add unit
                            </Link>
                        )}
                    </div>
                }
            />
        </AccessShell>
    );
}
