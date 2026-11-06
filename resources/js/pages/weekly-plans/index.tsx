import { Link, usePage } from '@inertiajs/react';
import { CopyPlus, Plus } from 'lucide-react';
import { useState } from 'react';
import DashboardFilterNote from '@/components/common/dashboard-filter-note';
import AccessShell from '@/components/access/access-shell';
import { FilterCheck, FilterSelect, recordOptions } from '@/components/common/filter-select';
import YajraTable, { type YajraColumn } from '@/components/common/yajra-table';
import WeeklyPlanNav from '@/components/projects/weekly-plan-nav';
import { Button } from '@/components/shadcn/button';

type PageProps = {
    filters: {
        search: string;
        status: string;
        project: number | null;
        unit: number | null;
        mine: boolean;
        past_due: boolean;
        week?: boolean;
    };
    statuses: Record<string, string>;
    units: { id: number; name: string }[];
    projects: { id: number; label: string }[];
    can: { create: boolean };
};

// Stable module-level constant: the table reads these once when it is created.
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
        <AccessShell
            variant="hero"
            title="Weekly planning"
            description="Time-boxed commitments for a department or project: plan, approve, submit evidence, review, and close the week."
            actions={
                can.create && (
                    <>
                        <Button variant="outline" asChild>
                           
                        </Button>
                        <Button asChild>
                            <Link href="/weekly-plans/create">
                                <Plus /> New plan
                            </Link>
                        </Button>
                    </>
                )
            }
        >
            <WeeklyPlanNav current="plans" />

            {filters.week && <DashboardFilterNote label="plans running this week" clearHref="/weekly-plans" />}
            <div className="filter-panel flex flex-wrap items-center gap-3">
                <FilterSelect label="Status" value={status} onChange={setStatus} options={recordOptions(statuses)} />
                <FilterSelect label="Unit" value={unit} onChange={setUnit} options={units.map((item) => ({ value: String(item.id), label: item.name }))} />
                <FilterSelect label="Project" value={project} onChange={setProject} className="w-auto min-w-48" options={projects.map((item) => ({ value: String(item.id), label: item.label }))} />
                <FilterCheck id="plans-mine" label="Mine" checked={mine} onChange={setMine} />
                <FilterCheck id="plans-past-due" label="Week ended (still active)" checked={pastDue} onChange={setPastDue} />
            </div>

            {/* A real Yajra DataTable (search, sort, paging, filters), drawn as cards. order={null}: latest week first until the user sorts. */}
            <YajraTable
                ajaxUrl="/weekly-plans/data"
                columns={columns}
                order={null}
                variant="cards"
                params={{ status, unit, project, mine: mine ? '1' : '', past_due: pastDue ? '1' : '', week: filters.week ? 'current' : '' }}
                emptyMessage="No weekly plans to show."
                searchPlaceholder="Search by title or number"
            />
        </AccessShell>
    );
}
