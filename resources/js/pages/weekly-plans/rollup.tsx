import { FormEvent } from 'react';
import { Link, router, usePage } from '@inertiajs/react';
import AccessShell from '../../components/access/access-shell';
import { Badge, Card, Field, inputClass, linkButton, primaryButton } from '../../components/access/ui';
import { humanize } from '../../lib/projects';
import { planStatusTone } from '../../lib/weekly-plans';

type PageProps = {
    week_start: string;
    week_end: string;
    filters: { week: string; unit: number | null; project: number | null };
    totals: {
        plans: number;
        commitments: number;
        submitted: number;
        approved: number;
        returned: number;
        overdue: number;
        missed: number;
        carried: number;
        variance_reasons: number;
        over_capacity_plans: number;
        past_due_plans: number;
    };
    plans: {
        id: number;
        plan_number: string;
        title: string | null;
        status: string;
        scope: string | null;
        owner: string | null;
        past_due: boolean;
        metrics: {
            total: number;
            approved: number;
            overdue: number;
            missed: number;
            estimated_hours: number | null;
            capacity_hours_per_assignee: number | null;
            over_capacity: boolean;
        };
        assignee_load: { assignee_user_id: number | null; name: string; hours: number; over: boolean }[];
    }[];
    units: { id: number; name: string }[];
    projects: { id: number; label: string }[];
};

export default function WeeklyPlanRollup() {
    const { week_start, week_end, filters, totals, plans, units, projects } = usePage<PageProps>().props;

    function applyFilters(event: FormEvent<HTMLFormElement>) {
        event.preventDefault();
        const form = new FormData(event.currentTarget);
        router.get('/weekly-plans/rollup', Object.fromEntries(form.entries()), { preserveState: true });
    }

    return (
        <AccessShell title="Week rollup" description={`Manager view for ${week_start} → ${week_end}. Capacity only applies when a plan sets hours per assignee.`}>
            <div className="flex flex-wrap gap-3 text-sm">
                <Link href="/weekly-plans" className="font-medium text-indigo-600 hover:text-indigo-800">
                    All plans
                </Link>
                <Link href="/weekly-plans/review" className={linkButton}>
                    Awaiting review
                </Link>
                <Link href="/weekly-plans/my-week" className={linkButton}>
                    My week
                </Link>
            </div>

            <Card title="Filters">
                <form onSubmit={applyFilters} className="grid gap-4 sm:grid-cols-4" noValidate>
                    <Field label="Week start" htmlFor="week">
                        <input id="week" name="week" type="date" className={inputClass} defaultValue={filters.week} />
                    </Field>
                    <Field label="Unit" htmlFor="unit">
                        <select id="unit" name="unit" className={inputClass} defaultValue={filters.unit ?? ''}>
                            <option value="">All</option>
                            {units.map((u) => (
                                <option key={u.id} value={u.id}>
                                    {u.name}
                                </option>
                            ))}
                        </select>
                    </Field>
                    <Field label="Project" htmlFor="project">
                        <select id="project" name="project" className={inputClass} defaultValue={filters.project ?? ''}>
                            <option value="">All</option>
                            {projects.map((p) => (
                                <option key={p.id} value={p.id}>
                                    {p.label}
                                </option>
                            ))}
                        </select>
                    </Field>
                    <div className="flex items-end">
                        <button type="submit" className={primaryButton}>
                            Apply
                        </button>
                    </div>
                </form>
            </Card>

            <Card title="Totals">
                <dl className="grid gap-4 sm:grid-cols-4 text-sm">
                    <div>
                        <dt className="text-xs uppercase text-slate-500">Plans</dt>
                        <dd className="mt-1 font-medium text-slate-900">{totals.plans}</dd>
                    </div>
                    <div>
                        <dt className="text-xs uppercase text-slate-500">Commitments</dt>
                        <dd className="mt-1 font-medium text-slate-900">{totals.commitments}</dd>
                    </div>
                    <div>
                        <dt className="text-xs uppercase text-slate-500">Submitted</dt>
                        <dd className="mt-1 font-medium text-slate-900">{totals.submitted}</dd>
                    </div>
                    <div>
                        <dt className="text-xs uppercase text-slate-500">Approved</dt>
                        <dd className="mt-1 font-medium text-slate-900">{totals.approved}</dd>
                    </div>
                    <div>
                        <dt className="text-xs uppercase text-slate-500">Returned</dt>
                        <dd className="mt-1 font-medium text-slate-900">{totals.returned}</dd>
                    </div>
                    <div>
                        <dt className="text-xs uppercase text-slate-500">Carried forward</dt>
                        <dd className="mt-1 font-medium text-slate-900">{totals.carried}</dd>
                    </div>
                    <div>
                        <dt className="text-xs uppercase text-slate-500">Variance reasons</dt>
                        <dd className="mt-1 font-medium text-slate-900">{totals.variance_reasons}</dd>
                    </div>
                    <div>
                        <dt className="text-xs uppercase text-slate-500">Overdue</dt>
                        <dd className="mt-1 font-medium text-slate-900">{totals.overdue}</dd>
                    </div>
                    <div>
                        <dt className="text-xs uppercase text-slate-500">Missed</dt>
                        <dd className="mt-1 font-medium text-slate-900">{totals.missed}</dd>
                    </div>
                    <div>
                        <dt className="text-xs uppercase text-slate-500">Over capacity</dt>
                        <dd className="mt-1 font-medium text-slate-900">{totals.over_capacity_plans}</dd>
                    </div>
                    <div>
                        <dt className="text-xs uppercase text-slate-500">Past due to close</dt>
                        <dd className="mt-1 font-medium text-slate-900">{totals.past_due_plans}</dd>
                    </div>
                </dl>
            </Card>

            <Card title="Plans this week">
                <ul className="space-y-4">
                    {plans.length === 0 && <li className="text-sm text-slate-500">No visible plans for this week.</li>}
                    {plans.map((p) => (
                        <li key={p.id} className="rounded-lg border border-slate-200 p-4">
                            <div className="flex flex-wrap items-center gap-2">
                                <Link href={`/weekly-plans/${p.id}`} className="font-medium text-indigo-600 hover:text-indigo-800">
                                    {p.plan_number}
                                    {p.title ? ` · ${p.title}` : ''}
                                </Link>
                                <Badge tone={planStatusTone(p.status)}>{humanize(p.status)}</Badge>
                                {p.past_due && <Badge tone="red">week ended</Badge>}
                                {p.metrics.over_capacity && <Badge tone="amber">over capacity</Badge>}
                            </div>
                            <p className="mt-1 text-sm text-slate-600">
                                {p.scope ?? '—'} · {p.owner ?? '—'} · {p.metrics.approved}/{p.metrics.total} approved
                                {p.metrics.estimated_hours !== null ? ` · ${p.metrics.estimated_hours}h planned` : ''}
                                {p.metrics.capacity_hours_per_assignee !== null ? ` · ${p.metrics.capacity_hours_per_assignee}h capacity/assignee` : ' · capacity not set'}
                            </p>
                            {p.assignee_load.length > 0 && (
                                <ul className="mt-2 flex flex-wrap gap-2 text-xs text-slate-600">
                                    {p.assignee_load.map((row) => (
                                        <li key={`${row.assignee_user_id}-${row.name}`} className={row.over ? 'font-medium text-amber-800' : ''}>
                                            {row.name}: {row.hours}h{row.over ? ' (over)' : ''}
                                        </li>
                                    ))}
                                </ul>
                            )}
                        </li>
                    ))}
                </ul>
            </Card>
        </AccessShell>
    );
}
