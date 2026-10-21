import { Link, router, usePage } from '@inertiajs/react';
import { useState } from 'react';
import AccessShell from '../../components/access/access-shell';
import YajraTable, { type YajraColumn } from '../../components/common/yajra-table';

type Balance = {
    leave_type_id: number;
    name: string;
    code: string;
    entitlement: number | null;
    used: number;
    pending: number;
    remaining: number | null;
};

type LeavePageProps = {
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

const days = (value: number) => (Number.isInteger(value) ? String(value) : value.toFixed(1));

const filterClass =
    'rounded-xl border border-slate-200 bg-white px-3 py-2.5 text-sm text-slate-900 outline-none focus:border-brand-teal focus:ring-2 focus:ring-brand-teal/20';

const columns: YajraColumn[] = [
    { data: 'employee', title: 'Employee' },
    { data: 'type', title: 'Type', searchable: false },
    { data: 'start_date', title: 'From', searchable: false },
    { data: 'end_date', title: 'To', searchable: false },
    { data: 'days', title: 'Days', searchable: false },
    { data: 'status', title: 'Status', searchable: false },
    { data: 'actions', title: 'Actions', orderable: false, searchable: false, className: 'text-right' },
];

export default function LeaveIndex() {
    const { filters, balances, awaiting_decision, options, can } = usePage<LeavePageProps>().props;
    const [status, setStatus] = useState(filters.status);
    const [type, setType] = useState(filters.leave_type === null ? '' : String(filters.leave_type));
    const [employee, setEmployee] = useState(filters.employee === null ? '' : String(filters.employee));
    const [unit, setUnit] = useState(filters.unit === null ? '' : String(filters.unit));
    const [year, setYear] = useState(String(filters.year));
    const [mine, setMine] = useState(filters.mine);

    // The table reloads by itself when a filter changes. The balance card and the "waiting for your decision"
    // link are page data, so refresh just those (and the echoed filters) from the server as well.
    function refreshPageData(next: { status?: string; leave_type?: string; employee?: string; unit?: string; year?: string; mine?: boolean }) {
        router.get(
            '/leave',
            {
                status: next.status ?? status,
                leave_type: next.leave_type ?? type,
                employee: next.employee ?? employee,
                unit: next.unit ?? unit,
                year: next.year ?? year,
                mine: (next.mine ?? mine) ? 1 : '',
            },
            { preserveState: true, preserveScroll: true, replace: true, only: ['balances', 'awaiting_decision', 'filters'] },
        );
    }

    return (
        <AccessShell title="Leave">
            <p className="max-w-3xl text-sm text-slate-600">You only see the leave requests of the people your role&apos;s data scope, shares and cross-department rules allow.</p>

            {balances.employee !== null && (
                <div className="rounded-2xl border border-slate-200 bg-white p-4 shadow-sm">
                    <h3 className="mb-1 text-sm font-semibold text-slate-900">
                        Leave balance {balances.year}: {balances.employee.name}
                    </h3>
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

            <div className="flex flex-wrap items-center justify-between gap-3">
                <div className="flex flex-wrap items-center gap-2">
                    <select
                        aria-label="Status"
                        className={filterClass}
                        value={status}
                        onChange={(event) => {
                            setStatus(event.target.value);
                            refreshPageData({ status: event.target.value });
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
                            refreshPageData({ leave_type: event.target.value });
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
                            refreshPageData({ employee: event.target.value });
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
                            refreshPageData({ unit: event.target.value });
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
                            refreshPageData({ year: event.target.value });
                        }}
                    />
                    <label className="flex items-center gap-2 text-sm text-slate-700">
                        <input
                            type="checkbox"
                            className="rounded border-slate-300 text-brand-teal focus:ring-brand-teal"
                            checked={mine}
                            onChange={(event) => {
                                setMine(event.target.checked);
                                refreshPageData({ mine: event.target.checked });
                            }}
                        />
                        Only my own requests
                    </label>
                </div>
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
                        <button
                            type="button"
                            className="text-sm font-medium text-amber-700 hover:text-amber-900"
                            onClick={() => {
                                setStatus('pending');
                                refreshPageData({ status: 'pending' });
                            }}
                        >
                            {awaiting_decision} waiting for your decision
                        </button>
                    )}
                </div>
            </div>

            {/* order={null}: latest requests first (server default) until the user sorts by a column. */}
            <YajraTable
                ajaxUrl="/leave/data"
                columns={columns}
                order={null}
                pageLength={20}
                params={{ status, leave_type: type, employee, unit, year, mine: mine ? '1' : '' }}
                emptyMessage="No leave requests to show."
                searchPlaceholder="Search by employee name or number"
            />
        </AccessShell>
    );
}
