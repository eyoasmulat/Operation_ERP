import { Link, usePage } from '@inertiajs/react';
import { useState } from 'react';
import AccessShell from '../../../components/access/access-shell';
import YajraTable, { type YajraColumn } from '../../../components/common/yajra-table';
import { IconPlus } from '../../../components/ui/icons';

type UnitsPageProps = {
    types: { key: string; label: string }[];
    can: { create: boolean; update: boolean; deactivate: boolean; manageTypes: boolean };
};

const filterClass =
    'rounded-xl border border-slate-200 bg-white px-3 py-2.5 text-sm text-slate-900 outline-none focus:border-brand-teal focus:ring-2 focus:ring-brand-teal/20';

// Stable module-level constant: the table reads these once when it is created.
const columns: YajraColumn[] = [
    { data: 'name', title: 'Unit' },
    { data: 'code', title: 'Code' },
    { data: 'type_label', title: 'Type', searchable: false },
    { data: 'lead', title: 'Lead', searchable: false },
    { data: 'runs', title: 'Runs', orderable: false, searchable: false },
    { data: 'parent', title: 'Parent' },
    { data: 'members_count', title: 'Employees', searchable: false },
    { data: 'status', title: 'Status', searchable: false },
    { data: 'actions', title: 'Actions', orderable: false, searchable: false, className: 'text-right' },
];

export default function UnitsIndex() {
    const { types, can } = usePage<UnitsPageProps>().props;
    const [type, setType] = useState('');
    const [status, setStatus] = useState('');

    return (
        <AccessShell title="Organizational Units" description="Departments, teams, projects and temporary working groups, and their hierarchy.">
            <div className="flex flex-wrap items-center justify-between gap-3">
                <div className="flex flex-wrap items-center gap-2">
                    <select aria-label="Type" className={filterClass} value={type} onChange={(event) => setType(event.target.value)}>
                        <option value="">Type: All</option>
                        {types.map((option) => (
                            <option key={option.key} value={option.key}>
                                {option.label}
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
                </div>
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
            </div>

            {/* order={null}: keep the server's hierarchy order until the user picks a column to sort by. */}
            <YajraTable
                ajaxUrl="/organization/units/data"
                columns={columns}
                order={null}
                pageLength={25}
                params={{ type, status }}
                emptyMessage="No units yet."
                searchPlaceholder="Search by unit name, code or parent"
            />
        </AccessShell>
    );
}
