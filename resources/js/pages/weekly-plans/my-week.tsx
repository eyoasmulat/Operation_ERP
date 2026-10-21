import { Link, usePage } from '@inertiajs/react';
import AccessShell from '../../components/access/access-shell';
import { Badge, Card, linkButton } from '../../components/access/ui';
import { humanize, priorityTone } from '../../lib/projects';
import { commitmentStatusTone } from '../../lib/weekly-plans';

type PageProps = {
    commitments: {
        id: number;
        title: string;
        status: string;
        priority: string;
        due_date: string | null;
        overdue: boolean;
        progress_percent: number | null;
        estimated_hours: string | number | null;
        requires_evidence: boolean;
        terminal: boolean;
        task_closed: boolean;
        plan: {
            id: number;
            plan_number: string | null;
            title: string | null;
            period_start: string | null;
            period_end: string | null;
            scope: string | null;
        };
        can_submit: boolean;
    }[];
};

export default function WeeklyPlanMyWeek() {
    const { commitments } = usePage<PageProps>().props;

    return (
        <AccessShell title="My week" description="Commitments assigned to you on active weekly plans.">
            <div className="flex flex-wrap gap-3 text-sm">
                <Link href="/weekly-plans" className="font-medium text-indigo-600 hover:text-indigo-800">
                    All plans
                </Link>
                <Link href="/weekly-plans/review" className={linkButton}>
                    Awaiting review
                </Link>
                <Link href="/weekly-plans/rollup" className={linkButton}>
                    Week rollup
                </Link>
            </div>

            <Card title="Assigned to me">
                <ul className="space-y-3">
                    {commitments.length === 0 && <li className="text-sm text-slate-500">Nothing assigned on an active plan this week.</li>}
                    {commitments.map((c) => (
                        <li key={c.id} className="rounded-lg border border-slate-200 p-4">
                            <div className="flex flex-wrap items-center gap-2">
                                <Link href={`/weekly-plans/${c.plan.id}`} className="font-medium text-indigo-600 hover:text-indigo-800">
                                    {c.title}
                                </Link>
                                <Badge tone={commitmentStatusTone(c.status)}>{humanize(c.status)}</Badge>
                                <Badge tone={priorityTone(c.priority)}>{humanize(c.priority)}</Badge>
                                {c.overdue && <Badge tone="red">overdue</Badge>}
                                {c.task_closed && !c.terminal && c.status !== 'submitted' && <Badge tone="green">task closed — ready to submit</Badge>}
                            </div>
                            <p className="mt-1 text-sm text-slate-600">
                                {c.plan.plan_number}
                                {c.plan.scope ? ` · ${c.plan.scope}` : ''}
                                {c.due_date ? ` · due ${c.due_date}` : ''}
                                {c.estimated_hours !== null ? ` · ${c.estimated_hours}h` : ''}
                                {c.progress_percent !== null ? ` · ${c.progress_percent}%` : ''}
                            </p>
                        </li>
                    ))}
                </ul>
            </Card>
        </AccessShell>
    );
}
