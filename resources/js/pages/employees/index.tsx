import { Link, usePage } from '@inertiajs/react';
import { useState } from 'react';
import AccessShell from '../../components/access/access-shell';
import YajraTable, { type YajraColumn } from '../../components/common/yajra-table';
import { IconPlus } from '../../components/ui/icons';

type EmployeesPageProps = {
    filters: { search: string; status: string; unit: number | null; archived: boolean };
    units: { id: number; name: string }[];
    statuses: string[];
    can: { create: boolean; viewArchived: boolean; manageLifecycleTemplates: boolean };
};

const filterClass =
    'rounded-xl border border-slate-200 bg-white px-3 py-2.5 text-sm text-slate-900 outline-none focus:border-brand-teal focus:ring-2 focus:ring-brand-teal/20';

// Stable module-level constant: the table reads these once when it is created.
const columns: YajraColumn[] = [
    { data: 'employee_number', title: 'Number' },
    { data: 'full_name', title: 'Name' },
    { data: 'job_title', title: 'Title', searchable: false },
    { data: 'unit', title: 'Unit', searchable: false },
    { data: 'manager', title: 'Manager', searchable: false },
    { data: 'status', title: 'Status', searchable: false },
    { data: 'actions', title: 'Actions', orderable: false, searchable: false, className: 'text-right' },
];

export default function EmployeesIndex() {
    const { filters, units, statuses, can } = usePage<EmployeesPageProps>().props;
    const [status, setStatus] = useState(filters.status);
    const [unit, setUnit] = useState(filters.unit === null ? '' : String(filters.unit));
    const [archived, setArchived] = useState(filters.archived);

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

            <div className="flex flex-wrap items-center justify-between gap-3">
                <div className="flex flex-wrap items-center gap-2">
                    <select aria-label="Status" className={filterClass} value={status} onChange={(event) => setStatus(event.target.value)}>
                        <option value="">Status: All</option>
                        {statuses.map((item) => (
                            <option key={item} value={item}>
                                {item}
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
                    {can.viewArchived && (
                        <label className="flex items-center gap-2 text-sm text-slate-700">
                            <input
                                type="checkbox"
                                className="rounded border-slate-300 text-brand-teal focus:ring-brand-teal"
                                checked={archived}
                                onChange={(event) => setArchived(event.target.checked)}
                            />
                            Archived only
                        </label>
                    )}
                </div>
                {can.create && (
                    <Link
                        href="/employees/create"
                        className="inline-flex items-center gap-2 rounded-xl bg-brand-teal px-4 py-2.5 text-sm font-semibold text-white hover:bg-brand-teal-hover"
                    >
                        <IconPlus className="size-4" />
                        Add employee
                    </Link>
                )}
            </div>

            <YajraTable
                ajaxUrl="/employees/data"
                columns={columns}
                params={{ status, unit, archived: archived ? '1' : '' }}
                pageLength={20}
                emptyMessage="No employee records to show."
                searchPlaceholder="Search by name, number or email"
            />
        </AccessShell>
    );
}
