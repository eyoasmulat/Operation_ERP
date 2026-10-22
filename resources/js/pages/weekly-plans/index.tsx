import { Link, usePage } from '@inertiajs/react';
import { useState } from 'react';
import AccessShell from '../../components/access/access-shell';
import YajraTable, { type YajraColumn } from '../../components/common/yajra-table';
import { IconPlus } from '../../components/ui/icons';

type PageProps = {
    filters: {
        search: string;
        status: string;
        project: number | null;
        unit: number | null;
        mine: boolean;
        past_due: boolean;
    };
    statuses: Record<string, string>;
    units: { id: number; name: string }[];
    projects: { id: number; label: string }[];
    can: { create: boolean };
};

const filterClass =
    'rounded-xl border border-slate-200 bg-white px-3 py-2.5 text-sm text-slate-900 outline-none focus:border-brand-teal focus:ring-2 focus:ring-brand-teal/20';

const columns: YajraColumn[] = [
    { data: 'plan_number', title: 'Plan' },
    { data: 'period', title: 'Period', searchable: false },
    { data: 'scope', title: 'Scope', orderable: false, searchable: false },
    { data: 'owner', title: 'Owner', searchable: false },
    { data: 'status', title: 'Status', searchable: false },
    { data: 'commitments_count', title: 'Commitments', searchable: false },
    { data: 'actions', title: '', orderable: false, searchable: false, className: 'text-right' },
];

export default function WeeklyPlansIndex() {
    const { filters, statuses, units, projects, can } = usePage<PageProps>().props;
    const [status, setStatus] = useState(filters.status);
    const [project, setProject] = useState(filters.project === null ? '' : String(filters.project));
    const [unit, setUnit] = useState(filters.unit === null ? '' : String(filters.unit));
    const [mine, setMine] = useState(filters.mine);
    const [pastDue, setPastDue] = useState(filters.past_due);

    return (
        <AccessShell title="Weekly planning" description="Time-boxed commitments for a department or project: plan, approve, submit evidence, review, and close the week.">
            <div className="flex flex-wrap items-center gap-3 text-sm">
                <Link href="/weekly-plans/my-week" className="font-medium text-indigo-600 hover:text-indigo-800">
                    My week
                </Link>
                <Link href="/weekly-plans/review" className="font-medium text-indigo-600 hover:text-indigo-800">
                    Awaiting review
                </Link>
                <Link href="/weekly-plans/rollup" className="font-medium text-indigo-600 hover:text-indigo-800">
                    Week rollup
                </Link>
                <Link href="/weekly-plans/reports" className="font-medium text-indigo-600 hover:text-indigo-800">
                    Management reports
                </Link>
            </div>

            <div className="flex flex-wrap items-center justify-between gap-3">
                <div className="flex flex-wrap items-center gap-2">
                    <select aria-label="Status" className={filterClass} value={status} onChange={(e) => setStatus(e.target.value)}>
                        <option value="">Status: All</option>
                        {Object.entries(statuses).map(([key, label]) => (
                            <option key={key} value={key}>
                                {label}
                            </option>
                        ))}
                    </select>
                    <select aria-label="Unit" className={filterClass} value={unit} onChange={(e) => setUnit(e.target.value)}>
                        <option value="">Unit: All</option>
                        {units.map((u) => (
                            <option key={u.id} value={u.id}>
                                {u.name}
                            </option>
                        ))}
                    </select>
                    <select aria-label="Project" className={filterClass} value={project} onChange={(e) => setProject(e.target.value)}>
                        <option value="">Project: All</option>
                        {projects.map((p) => (
                            <option key={p.id} value={p.id}>
                                {p.label}
                            </option>
                        ))}
                    </select>
                    <label className="inline-flex items-center gap-2 text-sm text-slate-700">
                        <input type="checkbox" checked={mine} onChange={(e) => setMine(e.target.checked)} />
                        Mine
                    </label>
                    <label className="inline-flex items-center gap-2 text-sm text-slate-700">
                        <input type="checkbox" checked={pastDue} onChange={(e) => setPastDue(e.target.checked)} />
                        Week ended (still active)
                    </label>
                </div>
                {can.create && (
                    <div className="flex flex-wrap gap-2">
                        <Link
                            href="/weekly-plans/create?from_previous=1"
                            className="inline-flex items-center gap-2 rounded-xl border border-slate-200 bg-white px-4 py-2.5 text-sm font-semibold text-slate-700 hover:bg-slate-50"
                        >
                            From last week
                        </Link>
                        <Link
                            href="/weekly-plans/create"
                            className="inline-flex items-center gap-2 rounded-xl bg-brand-teal px-4 py-2.5 text-sm font-semibold text-white hover:bg-brand-teal-hover"
                        >
                            <IconPlus className="size-4" />
                            New plan
                        </Link>
                    </div>
                )}
            </div>

            <YajraTable
                ajaxUrl="/weekly-plans/data"
                columns={columns}
                order={null}
                params={{ status, unit, project, mine: mine ? '1' : '', past_due: pastDue ? '1' : '' }}
                emptyMessage="No weekly plans to show."
                searchPlaceholder="Search by title or number"
            />
        </AccessShell>
    );
}
