import { type ColumnDef } from '@tanstack/react-table';
import { Link, router, usePage } from '@inertiajs/react';
import { useMemo, useState } from 'react';
import AccessShell from '../../components/access/access-shell';
import { Badge } from '../../components/access/ui';
import DataTable from '../../components/common/data-table';
import IconButton from '../../components/ui/icon-button';
import { IconEye } from '../../components/ui/icons';

type Balance = {
    leave_type_id: number;
    name: string;
    code: string;
    entitlement: number | null;
    used: number;
    pending: number;
    remaining: number | null;
};

type LeaveRow = {
    id: number;
    employee: { id: number; name: string; number: string };
    type: string;
    start_date: string;
    end_date: string;
    days: number;
    is_half_day: boolean;
    status: string;
    can_decide: boolean;
};

type LeavePageProps = {
    requests: {
        data: LeaveRow[];
        links: { url: string | null; label: string; active: boolean }[];
        from?: number | null;
        to?: number | null;
        total?: number;
    };
    filters: { status: string; leave_type: number | null; employee: number | null; unit: number | null; year: number; mine: boolean };
    balances: { employee: { id: number; name: string } | null; year: number; items: Balance[] };
    awaiting_decision: number | null;
    options: {
        statuses: string[];
        types: { id: number; name: string }[];
        units: { id: number; name: string }[];
        employees: { id: number; label: string }[];
    };
    can: { request: boolean; manageTypes: boolean };
};

const leaveStatusTone = (status: string): 'green' | 'amber' | 'red' | 'slate' => {
    switch (status) {
        case 'approved':
            return 'green';
        case 'pending':
            return 'amber';
        case 'rejected':
            return 'red';
        default:
            return 'slate';
    }
};

const days = (value: number) => (Number.isInteger(value) ? String(value) : value.toFixed(1));

const filterClass =
    'rounded-xl border border-slate-200 bg-white px-3 py-2.5 text-sm text-slate-900 outline-none focus:border-brand-teal focus:ring-2 focus:ring-brand-teal/20';

export default function LeaveIndex() {
    const { requests, filters, balances, awaiting_decision, options, can } = usePage<LeavePageProps>().props;
    const [status, setStatus] = useState(filters.status);
    const [type, setType] = useState(filters.leave_type === null ? '' : String(filters.leave_type));
    const [employee, setEmployee] = useState(filters.employee === null ? '' : String(filters.employee));
    const [unit, setUnit] = useState(filters.unit === null ? '' : String(filters.unit));
    const [year, setYear] = useState(String(filters.year));
    const [mine, setMine] = useState(filters.mine);

    function applyFilters(next?: { status?: string; leave_type?: string; employee?: string; unit?: string; year?: string; mine?: boolean }) {
        router.get(
            '/leave',
            {
                status: next?.status ?? status,
                leave_type: next?.leave_type ?? type,
                employee: next?.employee ?? employee,
                unit: next?.unit ?? unit,
                year: next?.year ?? year,
                mine: (next?.mine ?? mine) ? 1 : '',
            },
            { preserveState: true, replace: true },
        );
    }

    const columns = useMemo<ColumnDef<LeaveRow>[]>(
        () => [
            {
                id: 'employee',
                accessorKey: 'employee.name',
                header: 'Employee',
                cell: ({ row }) => (
                    <span className="inline-flex flex-wrap items-center gap-2 font-medium text-slate-900">
                        {row.original.employee.name}
                        <span className="font-mono text-xs text-slate-500">{row.original.employee.number}</span>
                    </span>
                ),
            },
            {
                id: 'type',
                accessorKey: 'type',
                header: 'Type',
                cell: ({ row }) => <span className="text-slate-600">{row.original.type}</span>,
            },
            {
                id: 'start_date',
                accessorKey: 'start_date',
                header: 'From',
                cell: ({ row }) => <span className="text-slate-600">{row.original.start_date}</span>,
            },
            {
                id: 'end_date',
                accessorKey: 'end_date',
                header: 'To',
                cell: ({ row }) => <span className="text-slate-600">{row.original.end_date}</span>,
            },
            {
                id: 'days',
                accessorKey: 'days',
                header: 'Days',
                cell: ({ row }) => (
                    <span className="text-slate-600">{row.original.is_half_day ? '0.5 (half day)' : days(row.original.days)}</span>
                ),
            },
            {
                id: 'status',
                accessorKey: 'status',
                header: 'Status',
                cell: ({ row }) => (
                    <span className="inline-flex items-center gap-1.5">
                        <Badge tone={leaveStatusTone(row.original.status)}>{row.original.status}</Badge>
                        {row.original.can_decide && <Badge tone="indigo">needs your decision</Badge>}
                    </span>
                ),
            },
            {
                id: 'actions',
                header: 'Actions',
                enableSorting: false,
                cell: ({ row }) => (
                    <div className="inline-flex items-center justify-end gap-1">
                        <IconButton href={`/leave/${row.original.id}`} label="Open leave request" icon={<IconEye />} />
                    </div>
                ),
            },
        ],
        [],
    );

    return (
        <AccessShell title="Leave">
            <p className="max-w-3xl text-sm text-slate-600">You only see the leave requests of the people your role&apos;s data scope, shares and cross-department rules allow.</p>

            {balances.employee !== null && (
                <div className="rounded-2xl border border-slate-200 bg-white p-4 shadow-sm">
                    <h3 className="mb-1 text-sm font-semibold text-slate-900">Leave balance {balances.year}: {balances.employee.name}</h3>
                    <p className="mb-3 text-xs text-slate-500">Allowance minus approved and pending days. Counted in working days.</p>
                    {balances.items.length === 0 ? (
                        <p className="text-sm text-slate-500">No leave types are set up yet.</p>
                    ) : (
                        <div className="grid gap-3 sm:grid-cols-2 lg:grid-cols-3">
                            {balances.items.map((item) => (
                                <div key={item.leave_type_id} className="rounded-lg bg-slate-50 p-3 ring-1 ring-slate-200">
                                    <p className="text-sm font-medium text-slate-900">{item.name}</p>
                                    <p className="mt-1 text-2xl font-semibold text-slate-900">{item.remaining === null ? 'No limit' : `${days(item.remaining)} left`}</p>
                                    <p className="mt-1 text-xs text-slate-600">
                                        {item.entitlement !== null && `Allowance ${days(item.entitlement)} · `}Used {days(item.used)} · Pending {days(item.pending)}
                                    </p>
                                </div>
                            ))}
                        </div>
                    )}
                </div>
            )}

            <DataTable
                data={requests.data}
                columns={columns}
                getRowId={(row) => String(row.id)}
                emptyMessage="No leave requests to show."
                searchPlaceholder="Search by employee name or number"
                serverPagination={{
                    links: requests.links,
                    from: requests.from,
                    to: requests.to,
                    total: requests.total,
                }}
                csvFilename="leave-requests.csv"
                csvColumns={[
                    { header: 'Employee', value: (row) => row.employee.name },
                    { header: 'Number', value: (row) => row.employee.number },
                    { header: 'Type', value: (row) => row.type },
                    { header: 'From', value: (row) => row.start_date },
                    { header: 'To', value: (row) => row.end_date },
                    { header: 'Days', value: (row) => (row.is_half_day ? '0.5' : days(row.days)) },
                    { header: 'Status', value: (row) => row.status },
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
                            {options.statuses.map((item) => (
                                <option key={item} value={item}>
                                    {item}
                                </option>
                            ))}
                        </select>
                        <select
                            aria-label="Leave type"
                            className={filterClass}
                            value={type}
                            onChange={(event) => {
                                setType(event.target.value);
                                applyFilters({ leave_type: event.target.value });
                            }}
                        >
                            <option value="">Type: All</option>
                            {options.types.map((item) => (
                                <option key={item.id} value={item.id}>
                                    {item.name}
                                </option>
                            ))}
                        </select>
                        <select
                            aria-label="Employee"
                            className={filterClass}
                            value={employee}
                            onChange={(event) => {
                                setEmployee(event.target.value);
                                applyFilters({ employee: event.target.value });
                            }}
                        >
                            <option value="">Employee: All</option>
                            {options.employees.map((item) => (
                                <option key={item.id} value={item.id}>
                                    {item.label}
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
                            {options.units.map((item) => (
                                <option key={item.id} value={item.id}>
                                    {item.name}
                                </option>
                            ))}
                        </select>
                        <input
                            aria-label="Year"
                            type="number"
                            min={2000}
                            max={2100}
                            className={filterClass}
                            value={year}
                            onChange={(event) => {
                                setYear(event.target.value);
                                applyFilters({ year: event.target.value });
                            }}
                        />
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
                            Only my own requests
                        </label>
                    </>
                }
                primaryAction={
                    <div className="flex flex-wrap items-center gap-2">
                        {can.request && (
                            <Link
                                href="/leave/create"
                                className="inline-flex items-center gap-2 rounded-xl bg-brand-teal px-4 py-2.5 text-sm font-semibold text-white hover:bg-brand-teal-hover"
                            >
                                Request leave
                            </Link>
                        )}
                        {can.manageTypes && (
                            <>
                                <Link
                                    href="/leave/types"
                                    className="inline-flex items-center gap-2 rounded-xl border border-slate-200 bg-white px-4 py-2.5 text-sm font-medium text-slate-700 hover:bg-slate-50"
                                >
                                    Manage types
                                </Link>
                                <Link
                                    href="/leave/holidays"
                                    className="inline-flex items-center gap-2 rounded-xl border border-slate-200 bg-white px-4 py-2.5 text-sm font-medium text-slate-700 hover:bg-slate-50"
                                >
                                    Holidays
                                </Link>
                            </>
                        )}
                        {awaiting_decision !== null && awaiting_decision > 0 && (
                            <Link
                                href="/leave?status=pending"
                                className="text-sm font-medium text-amber-700 hover:text-amber-900"
                            >
                                {awaiting_decision} waiting for your decision
                            </Link>
                        )}
                    </div>
                }
            />
        </AccessShell>
    );
}
