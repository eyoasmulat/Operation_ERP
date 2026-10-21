import { Link, usePage } from '@inertiajs/react';
import AccessShell from '../../components/access/access-shell';
import { Badge, Card, linkButton } from '../../components/access/ui';

type PageProps = {
    plans_pending: {
        id: number;
        plan_number: string;
        title: string | null;
        period_start: string | null;
        period_end: string | null;
        scope: string | null;
        commitments_count: number;
    }[];
    commitments_pending: {
        id: number;
        title: string;
        plan_id: number;
        plan_number: string | null;
        assignee: string | null;
        submitted_at: string | null;
        task: { id: number; label: string; closed: boolean } | null;
        requires_evidence: boolean;
    }[];
};

export default function WeeklyPlanReview() {
    const { plans_pending, commitments_pending } = usePage<PageProps>().props;

    return (
        <AccessShell title="Awaiting my review" description="Plans pending approval and commitments waiting for your decision.">
            <div className="flex flex-wrap gap-3 text-sm">
                <Link href="/weekly-plans" className="font-medium text-indigo-600 hover:text-indigo-800">
                    All plans
                </Link>
                <Link href="/weekly-plans/my-week" className={linkButton}>
                    My week
                </Link>
                <Link href="/weekly-plans/rollup" className={linkButton}>
                    Week rollup
                </Link>
            </div>

            <Card title="Plans pending approval">
                <ul className="space-y-3 text-sm">
                    {plans_pending.length === 0 && <li className="text-slate-500">No plans waiting on you.</li>}
                    {plans_pending.map((p) => (
                        <li key={p.id} className="flex flex-wrap items-center justify-between gap-2 rounded-lg border border-slate-200 px-3 py-2">
                            <div>
                                <Link href={`/weekly-plans/${p.id}`} className="font-medium text-indigo-600 hover:text-indigo-800">
                                    {p.plan_number}
                                    {p.title ? ` · ${p.title}` : ''}
                                </Link>
                                <p className="text-slate-500">
                                    {p.period_start} → {p.period_end}
                                    {p.scope ? ` · ${p.scope}` : ''} · {p.commitments_count} commitments
                                </p>
                            </div>
                            <Badge tone="amber">pending approval</Badge>
                        </li>
                    ))}
                </ul>
            </Card>

            <Card title="Commitments submitted for review">
                <ul className="space-y-3 text-sm">
                    {commitments_pending.length === 0 && <li className="text-slate-500">No submitted commitments waiting.</li>}
                    {commitments_pending.map((c) => (
                        <li key={c.id} className="flex flex-wrap items-center justify-between gap-2 rounded-lg border border-slate-200 px-3 py-2">
                            <div>
                                <Link href={`/weekly-plans/${c.plan_id}`} className="font-medium text-indigo-600 hover:text-indigo-800">
                                    {c.title}
                                </Link>
                                <p className="text-slate-500">
                                    {c.plan_number}
                                    {c.assignee ? ` · ${c.assignee}` : ''}
                                    {c.submitted_at ? ` · ${c.submitted_at}` : ''}
                                    {c.task ? ` · ${c.task.label}` : ''}
                                </p>
                                {c.task && !c.task.closed && <p className="text-amber-700">Linked task still open — approve will be blocked until it closes.</p>}
                            </div>
                            <Badge tone="amber">submitted</Badge>
                        </li>
                    ))}
                </ul>
            </Card>
        </AccessShell>
    );
}
