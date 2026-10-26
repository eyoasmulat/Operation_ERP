import { Link, usePage } from '@inertiajs/react';
import AccessShell from '@/components/access/access-shell';
import { Badge, Card, Table } from '@/components/access/ui';
import ReviewStatusBadge from '@/components/performance/review-status';

type Props = {
    people: { id: number; name: string; job_title: string | null; review: { id: number; status: string; stage_due: string | null; overdue: boolean } | null; goals_active: number; goals_overdue: number }[];
    awaiting_my_approval: number;
    awaiting_my_review: number;
};

export default function TeamPerformance() {
    const { people, awaiting_my_approval, awaiting_my_review } = usePage<Props>().props;

    return (
        <AccessShell title="My team" description="Where each person is in the review process. No ranking and no score: only progress.">
            <Link href="/performance" className="text-sm font-medium text-primary hover:underline">All performance</Link>
            <div className="grid grid-cols-2 gap-3">
                <Card><p className="text-xs font-semibold text-muted-foreground uppercase">Reviews waiting for me</p><p className="text-2xl font-bold">{awaiting_my_review}</p></Card>
                <Card><p className="text-xs font-semibold text-muted-foreground uppercase">Approvals waiting for me</p><p className="text-2xl font-bold">{awaiting_my_approval}</p></Card>
            </div>
            {people.length === 0 ? <p className="rounded-2xl border border-border bg-card p-6 text-sm text-muted-foreground">No direct reports or unit members found.</p> : (
                <Table>
                    <thead className="bg-muted/50 text-left text-xs font-semibold tracking-wide text-muted-foreground uppercase"><tr><th className="px-4 py-3">Person</th><th className="px-4 py-3">Current review</th><th className="px-4 py-3">Goals</th></tr></thead>
                    <tbody className="divide-y divide-border">
                        {people.map((p) => (
                            <tr key={p.id}>
                                <td className="px-4 py-3"><Link className="font-semibold text-primary hover:underline" href={`/performance/employees/${p.id}`}>{p.name}</Link><div className="text-xs text-muted-foreground">{p.job_title}</div></td>
                                <td className="px-4 py-3">{p.review ? <span className="flex flex-wrap items-center gap-2"><Link href={`/performance/${p.review.id}`}><ReviewStatusBadge status={p.review.status} /></Link>{p.review.stage_due && <span className="text-xs text-muted-foreground">due {p.review.stage_due}</span>}{p.review.overdue && <Badge tone="red">overdue</Badge>}</span> : <span className="text-muted-foreground">No open review</span>}</td>
                                <td className="px-4 py-3">{p.goals_active} active{p.goals_overdue > 0 && <Badge tone="red">{p.goals_overdue} overdue</Badge>}</td>
                            </tr>
                        ))}
                    </tbody>
                </Table>
            )}
        </AccessShell>
    );
}
