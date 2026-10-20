import { type ColumnDef } from '@tanstack/react-table';
import { Link, router, usePage } from '@inertiajs/react';
import { useMemo, useState } from 'react';
import AccessShell from '../../components/access/access-shell';
import { Badge } from '../../components/access/ui';
import DataTable from '../../components/common/data-table';
import IconButton from '../../components/ui/icon-button';
import { IconEye, IconPlus } from '../../components/ui/icons';

type EmployeeRow = {
    id: number;
    employee_number: string;
    full_name: string;
    job_title: string | null;
    employment_status: string;
    unit: string | null;
    manager: string | null;
    has_login: boolean;
    archived: boolean;
};

type EmployeesPageProps = {
    employees: {
        data: EmployeeRow[];
        links: { url: string | null; label: string; active: boolean }[];
        from?: number | null;
        to?: number | null;
        total?: number;
    };
    filters: { search: string; status: string; unit: number | null; archived: boolean };
    units: { id: number; name: string }[];
    statuses: string[];
    can: { create: boolean; viewArchived: boolean; manageLifecycleTemplates: boolean };
};

const filterClass =
    'rounded-xl border border-slate-200 bg-white px-3 py-2.5 text-sm text-slate-900 outline-none focus:border-brand-teal focus:ring-2 focus:ring-brand-teal/20';

export default function EmployeesIndex() {
    const { employees, filters, units, statuses, can } = usePage<EmployeesPageProps>().props;
    const [search, setSearch] = useState(filters.search);
    const [status, setStatus] = useState(filters.status);
    const [unit, setUnit] = useState(filters.unit === null ? '' : String(filters.unit));
    const [archived, setArchived] = useState(filters.archived);

    function applyFilters(next?: { search?: string; status?: string; unit?: string; archived?: boolean }) {
        router.get(
            '/employees',
            {
                search: next?.search ?? search,
                status: next?.status ?? status,
                unit: next?.unit ?? unit,
                archived: (next?.archived ?? archived) ? 1 : '',
            },
            { preserveState: true, replace: true },
        );
    }

    const columns = useMemo<ColumnDef<EmployeeRow>[]>(
        () => [
            {
                id: 'employee_number',
                accessorKey: 'employee_number',
                header: 'Number',
                cell: ({ row }) => <span className="font-mono text-xs text-slate-600">{row.original.employee_number}</span>,
            },
            {
                id: 'full_name',
                accessorKey: 'full_name',
                header: 'Name',
                cell: ({ row }) => (
                    <span className="inline-flex flex-wrap items-center gap-2 font-medium text-slate-900">
                        {row.original.full_name}
                        {!row.original.has_login && <Badge tone="slate">no login</Badge>}
                    </span>
                ),
            },
            {
                id: 'job_title',
                accessorKey: 'job_title',
                header: 'Title',
                cell: ({ row }) => row.original.job_title ?? '—',
            },
            {
                id: 'unit',
                accessorKey: 'unit',
                header: 'Unit',
                cell: ({ row }) => row.original.unit ?? '—',
            },
            {
                id: 'manager',
                accessorKey: 'manager',
                header: 'Manager',
                cell: ({ row }) => row.original.manager ?? '—',
            },
            {
                id: 'status',
                accessorFn: (row) => (row.archived ? 'archived' : row.employment_status),
                header: 'Status',
                cell: ({ row }) => (
                    <Badge tone={row.original.archived ? 'amber' : 'green'}>
                        {row.original.archived ? 'archived' : row.original.employment_status}
                    </Badge>
                ),
            },
            {
                id: 'actions',
                header: 'Actions',
                enableSorting: false,
                cell: ({ row }) => (
                    <div className="inline-flex items-center justify-end gap-1">
                        <IconButton href={`/employees/${row.original.id}`} label="View employee" icon={<IconEye />} />
                    </div>
                ),
            },
        ],
        [],
    );

    return (
        <AccessShell
            title="Employees"
            description="You only see the employee records your role's data scope, and any shares or cross-department rules, allow."
        >
            {can.manageLifecycleTemplates && (
                <div className="flex flex-wrap gap-4 text-sm">
                    <Link href="/employees/lifecycle-templates" className="font-medium text-indigo-600 hover:text-indigo-800">
                        Onboarding and offboarding checklists
                    </Link>
                </div>
            )}
            <DataTable
                data={employees.data}
                columns={columns}
                getRowId={(row) => String(row.id)}
                emptyMessage="No employee records to show."
                searchPlaceholder="Search by name, number or email"
                searchValue={search}
                onSearchChange={setSearch}
                onSearchSubmit={() => applyFilters()}
                serverPagination={{
                    links: employees.links,
                    from: employees.from,
                    to: employees.to,
                    total: employees.total,
                }}
                csvFilename="employees.csv"
                csvColumns={[
                    { header: 'Number', value: (row) => row.employee_number },
                    { header: 'Name', value: (row) => row.full_name },
                    { header: 'Title', value: (row) => row.job_title },
                    { header: 'Unit', value: (row) => row.unit },
                    { header: 'Manager', value: (row) => row.manager },
                    { header: 'Status', value: (row) => (row.archived ? 'archived' : row.employment_status) },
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
                            {statuses.map((item) => (
                                <option key={item} value={item}>
                                    {item}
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
                            href="/employees/create"
                            className="inline-flex items-center gap-2 rounded-xl bg-brand-teal px-4 py-2.5 text-sm font-semibold text-white hover:bg-brand-teal-hover"
                        >
                            <IconPlus className="size-4" />
                            Add employee
                        </Link>
                    ) : undefined
                }
            />
        </AccessShell>
    );
}
