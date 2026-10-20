import { type ColumnDef } from '@tanstack/react-table';
import { Link, router, usePage } from '@inertiajs/react';
import { useMemo, useState } from 'react';
import AccessShell from '../../components/access/access-shell';
import { Badge } from '../../components/access/ui';
import AttendanceNav from '../../components/attendance/attendance-nav';
import DataTable from '../../components/common/data-table';
import { exceptionTone, statusTone, time } from '../../lib/attendance';

type Row = {
    id: number;
    work_date: string;
    employee: { id: number; name: string; number: string };
    status: string;
    check_in_at: string | null;
    check_out_at: string | null;
    late_minutes: number | null;
    early_departure_minutes: number | null;
    exceptions: string[];
    needs_review: boolean;
    can_edit: boolean;
    can_request_correction: boolean;
};

type Props = {
    records: {
        data: Row[];
        links: { url: string | null; label: string; active: boolean }[];
        from?: number | null;
        to?: number | null;
        total?: number;
    };
    counts: Record<string, number>;
    labels: Record<string, string>;
    filters: { month: string; employee: number | null; unit: number | null; exception: string; review_only: boolean };
    options: { units: { id: number; name: string }[]; employees: { id: number; label: string }[] };
};

const filterClass =
    'rounded-xl border border-slate-200 bg-white px-3 py-2.5 text-sm text-slate-900 outline-none focus:border-brand-teal focus:ring-2 focus:ring-brand-teal/20';

export default function AttendanceExceptions() {
    const { records, counts, labels, filters, options } = usePage<Props>().props;
    const [month, setMonth] = useState(filters.month);
    const [employee, setEmployee] = useState(filters.employee === null ? '' : String(filters.employee));
    const [unit, setUnit] = useState(filters.unit === null ? '' : String(filters.unit));
    const [exception, setExceptionCode] = useState(filters.exception);
    const [reviewOnly, setReviewOnly] = useState(filters.review_only);

    function apply(next: Partial<{ month: string; employee: string; unit: string; exception: string; review_only: boolean }>) {
        router.get(
            '/attendance/exceptions',
            {
                month: next.month ?? month,
                employee: next.employee ?? employee,
                unit: next.unit ?? unit,
                exception: next.exception ?? exception,
                review_only: (next.review_only ?? reviewOnly) ? 1 : '',
            },
            { preserveState: true, replace: true },
        );
    }

    const columns = useMemo<ColumnDef<Row>[]>(
        () => [
            { id: 'work_date', accessorKey: 'work_date', header: 'Date', cell: ({ row }) => <span className="font-medium text-slate-900">{row.original.work_date}</span> },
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
            { id: 'status', accessorKey: 'status', header: 'Status', cell: ({ row }) => <Badge tone={statusTone(row.original.status)}>{row.original.status.replace('_', ' ')}</Badge> },
            { id: 'in', header: 'In', cell: ({ row }) => <span className="text-slate-600">{time(row.original.check_in_at)}</span> },
            { id: 'out', header: 'Out', cell: ({ row }) => <span className="text-slate-600">{time(row.original.check_out_at)}</span> },
            {
                id: 'exceptions',
                header: 'What needs a look',
                enableSorting: false,
                cell: ({ row }) => (
                    <span className="inline-flex flex-wrap gap-1">
                        {row.original.exceptions.map((code) => (
                            <Badge key={code} tone={exceptionTone(code)}>
                                {labels[code] ?? code}
                            </Badge>
                        ))}
                    </span>
                ),
            },
            {
                id: 'actions',
                header: 'Actions',
                enableSorting: false,
                cell: ({ row }) => (
                    <div className="inline-flex items-center gap-3">
                        {row.original.can_edit && (
                            <Link href={`/attendance/records/${row.original.id}/edit`} className="text-sm font-medium text-brand-teal hover:text-brand-teal-hover">
                                Correct
                            </Link>
                        )}
                        {row.original.can_request_correction && (
                            <Link href={`/attendance/records/${row.original.id}/corrections/create`} className="text-sm font-medium text-brand-teal hover:text-brand-teal-hover">
                                Request correction
                            </Link>
                        )}
                    </div>
                ),
            },
        ],
        [labels],
    );

    return (
        <AccessShell title="Attendance exceptions" description="Records with something missing, invalid or worth a look. Nothing here changes the original punches; a correction keeps them in the record's history.">
            <AttendanceNav current="exceptions" />

            <div className="rounded-2xl border border-slate-200 bg-white p-4 shadow-sm">
                <h3 className="mb-2 text-sm font-semibold text-slate-900">Exceptions in {filters.month}</h3>
                <p className="flex flex-wrap items-center gap-3 text-sm text-slate-700">
                    {Object.keys(counts).length === 0 && <span className="text-slate-500">No exceptions found.</span>}
                    {Object.entries(counts).map(([code, total]) => (
                        <span key={code}>
                            <Badge tone={exceptionTone(code)}>{labels[code] ?? code}</Badge> {total}
                        </span>
                    ))}
                </p>
            </div>

            <DataTable
                data={records.data}
                columns={columns}
                getRowId={(row) => String(row.id)}
                emptyMessage="No attendance exceptions to show."
                searchPlaceholder="Search by employee name or number"
                serverPagination={{ links: records.links, from: records.from, to: records.to, total: records.total }}
                filters={
                    <>
                        <input
                            aria-label="Month"
                            type="month"
                            className={filterClass}
                            value={month}
                            onChange={(event) => {
                                setMonth(event.target.value);
                                apply({ month: event.target.value });
                            }}
                        />
                        <select
                            aria-label="Employee"
                            className={filterClass}
                            value={employee}
                            onChange={(event) => {
                                setEmployee(event.target.value);
                                apply({ employee: event.target.value });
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
                                apply({ unit: event.target.value });
                            }}
                        >
                            <option value="">Unit: All</option>
                            {options.units.map((item) => (
                                <option key={item.id} value={item.id}>
                                    {item.name}
                                </option>
                            ))}
                        </select>
                        <select
                            aria-label="Exception"
                            className={filterClass}
                            value={exception}
                            onChange={(event) => {
                                setExceptionCode(event.target.value);
                                apply({ exception: event.target.value });
                            }}
                        >
                            <option value="">Exception: All</option>
                            {Object.entries(labels).map(([code, label]) => (
                                <option key={code} value={code}>
                                    {label}
                                </option>
                            ))}
                        </select>
                        <label className="inline-flex items-center gap-2 text-sm text-slate-700">
                            <input
                                type="checkbox"
                                checked={reviewOnly}
                                onChange={(event) => {
                                    setReviewOnly(event.target.checked);
                                    apply({ review_only: event.target.checked });
                                }}
                            />
                            Needs review only
                        </label>
                    </>
                }
            />
        </AccessShell>
    );
}
