import { Link, router, usePage } from '@inertiajs/react';
import { useState } from 'react';
import { Badge } from '@/components/access/ui';
import { declineRequest, RespondDialog, type FeedbackRequestRow } from '@/components/performance/feedback-dialogs';
import { periodText, longDate } from '@/components/performance/format';
import GoalList from '@/components/performance/goal-list';
import PerformancePage from '@/components/performance/performance-page';
import { Progress } from '@/components/shadcn/progress';
import ReviewStatusBadge, { reviewStatusLabel } from '@/components/performance/review-status';
import StageStepper from '@/components/performance/stage-stepper';
import { Button } from '@/components/shadcn/button';
import { Input } from '@/components/shadcn/input';
import type { GoalRow } from '@/types/performance';

type Props = {
    has_profile: boolean;
    reviews: {
        id: number;
        title: string;
        status: string;
        stage_due: string | null;
        overdue: boolean;
        released: boolean;
        overall_rating: number | null;
        acknowledged: boolean;
        needs_self_assessment: boolean;
        period_start?: string | null;
        period_end?: string | null;
        reviewer?: string | null;
    }[];
    goals: GoalRow[];
    pending_goals: GoalRow[];
    feedback: { id: number; kind: string; body: string; giver: string | null; at: string | null }[];
    requests: { id: number; employee: string; due_date: string | null }[];
    plans: { id: number; title: string; status: string; items: { id: number; area: string; action: string; status: string; target_date: string | null }[] }[];
    recommendations: { id: number; title: string; provider: string | null; priority: string; status: string; rationale: string | null }[];
    actions: { self_assessment_due?: number; goals_to_agree?: number; feedback_requests?: number };
};

const Panel = ({ title, description, children }: { title: string; description?: string; children: React.ReactNode }) => (
    <section className="rounded-2xl border border-border bg-card p-6">
        <h2 className="text-lg font-bold text-foreground">{title}</h2>
        {description && <p className="mt-0.5 mb-4 text-sm text-muted-foreground">{description}</p>}
        {!description && <div className="mb-3" />}
        {children}
    </section>
);

const priorityTone = (priority: string) => (priority === 'high' ? 'red' : priority === 'medium' ? 'amber' : 'slate');

function CompleteInline({ id }: { id: number }) {
    const [date, setDate] = useState('');

    return (
        <span className="inline-flex items-center gap-2">
            <Input aria-label="Completed on" type="date" className="h-9 w-auto" value={date} onChange={(e) => setDate(e.target.value)} />
            <Button size="sm" variant="outline" disabled={!date} onClick={() => router.post(`/performance/development/recommendations/${id}/complete`, { completed_on: date }, { preserveScroll: true })}>
                Mark completed
            </Button>
        </span>
    );
}

export default function MyPerformance() {
    const p = usePage<Props>().props;
    const [responding, setResponding] = useState<FeedbackRequestRow | null>(null);

    if (!p.has_profile) {
        return (
            <PerformancePage section="me" title="My performance" crumb="My performance">
                <p className="rounded-2xl border border-border bg-card p-6 text-sm text-muted-foreground">Your account is not linked to an employee record, so there is no performance data to show.</p>
            </PerformancePage>
        );
    }

    const plan = p.plans[0];
    const done = plan ? plan.items.filter((i) => i.status === 'done').length : 0;
    const total = plan ? plan.items.length : 0;
    const waiting = p.reviews.filter((r) => r.needs_self_assessment).length + p.pending_goals.length + p.requests.length;

    return (
        <PerformancePage section="me" crumb="My performance" title="My performance" description="Your reviews, goals, feedback and development. Only you can see this page.">
            <div className="grid items-start gap-5 lg:grid-cols-[minmax(0,7fr)_minmax(0,5fr)]">
                <div className="space-y-5">
                    {p.reviews.length === 0 ? (
                        <Panel title="My reviews">
                            <p className="text-sm text-muted-foreground">No review has started for you yet.</p>
                        </Panel>
                    ) : (
                        p.reviews.map((r) => (
                            <section key={r.id} className="rounded-2xl border border-border bg-card p-6">
                                <div className="flex flex-wrap items-start justify-between gap-3">
                                    <h2 className="text-lg font-bold text-foreground">
                                        <Link href={`/performance/${r.id}`} className="hover:text-primary">
                                            {r.title}
                                        </Link>
                                    </h2>
                                    <ReviewStatusBadge status={r.status} overdue={r.overdue} />
                                </div>
                                <div className="mt-3">
                                    <StageStepper status={r.status} />
                                </div>
                                <p className="mt-3 text-sm text-muted-foreground">
                                    {r.stage_due ? `${reviewStatusLabel(r.status)} due ${longDate(r.stage_due)}.` : periodText(r.period_start, r.period_end)}
                                    {r.reviewer ? ` Reviewer: ${r.reviewer}.` : ''}
                                    {r.released && r.overall_rating !== null && ` Overall rating ${r.overall_rating}.`}
                                </p>
                                {r.released && !r.acknowledged && (
                                    <p className="mt-2">
                                        <Badge tone="amber">Please acknowledge</Badge>
                                    </p>
                                )}
                                <Button asChild className="mt-4 w-full" variant={r.needs_self_assessment ? 'default' : 'outline'}>
                                    <Link href={`/performance/${r.id}`}>{r.needs_self_assessment ? 'Start self-assessment' : 'Open review'}</Link>
                                </Button>
                            </section>
                        ))
                    )}

                    <Panel title="My goals" description="Only agreed goals count in your review.">
                        <GoalList goals={p.goals} empty="No agreed goals yet." />
                    </Panel>

                    {p.pending_goals.length > 0 && (
                        <Panel title="Waiting for agreement">
                            <GoalList goals={p.pending_goals} empty="" />
                            <Link className="mt-3 inline-block text-sm font-semibold text-primary hover:underline" href="/performance/goals">
                                Open goals to agree or update them
                            </Link>
                        </Panel>
                    )}

                    <Panel title="Feedback about me">
                        {p.feedback.length === 0 ? (
                            <p className="text-sm text-muted-foreground">No feedback yet.</p>
                        ) : (
                            <ul className="space-y-3">
                                {p.feedback.map((f) => (
                                    <li key={f.id} className="rounded-xl border border-border p-4 text-sm">
                                        <p className="flex items-center justify-between gap-2">
                                            <strong>{f.giver ?? 'A colleague'}</strong>
                                            <Badge tone={f.kind === 'praise' ? 'green' : f.kind === 'constructive' ? 'amber' : 'slate'}>{f.kind.charAt(0).toUpperCase() + f.kind.slice(1)}</Badge>
                                        </p>
                                        <p className="mt-1 whitespace-pre-wrap">{f.body}</p>
                                        {f.at && <p className="mt-2 text-xs text-muted-foreground">{new Date(f.at).toLocaleDateString('en-GB', { day: 'numeric', month: 'short' })}</p>}
                                    </li>
                                ))}
                            </ul>
                        )}
                    </Panel>
                </div>

                <div className="space-y-5">
                    <Panel title="Waiting for me">
                        {waiting === 0 ? (
                            <p className="text-sm text-muted-foreground">Nothing is waiting for you.</p>
                        ) : (
                            <ul className="space-y-2 text-sm">
                                {p.reviews
                                    .filter((r) => r.needs_self_assessment)
                                    .map((r) => (
                                        <li key={`self-${r.id}`} className="rounded-xl bg-muted/60 px-4 py-3">
                                            <Link href={`/performance/${r.id}`} className="hover:text-primary">
                                                Write self-assessment: <strong className="font-bold">{r.title}</strong>
                                            </Link>
                                        </li>
                                    ))}
                                {p.pending_goals.map((g) => (
                                    <li key={`goal-${g.id}`} className="rounded-xl bg-muted/60 px-4 py-3">
                                        <Link href="/performance/goals" className="hover:text-primary">
                                            Agree goal: <strong className="font-bold">{g.title}</strong>
                                        </Link>
                                    </li>
                                ))}
                                {p.requests.map((r) => (
                                    <li key={`req-${r.id}`} className="flex flex-wrap items-center justify-between gap-2 rounded-xl bg-muted/60 px-4 py-3">
                                        <span>
                                            Feedback about <strong className="font-bold">{r.employee}</strong>
                                            {r.due_date && <span className="text-muted-foreground"> · due {longDate(r.due_date)}</span>}
                                        </span>
                                        <span className="flex gap-2">
                                            <Button size="sm" onClick={() => setResponding({ id: r.id, employee: r.employee, due_date: r.due_date })}>
                                                Respond
                                            </Button>
                                            <Button size="sm" variant="outline" onClick={() => declineRequest(r.id)}>
                                                Decline
                                            </Button>
                                        </span>
                                    </li>
                                ))}
                            </ul>
                        )}
                    </Panel>

                    <Panel title="My development" description={plan ? `${plan.title} · ${reviewStatusLabel(plan.status)}` : 'Agree your plan with your manager and keep it up to date.'}>
                        {plan ? (
                            <div className="space-y-2">
                                <Progress value={total > 0 ? Math.round((done / total) * 100) : 0} aria-label="Development plan progress" />
                                <p className="text-sm text-muted-foreground">
                                    {done} of {total} actions done
                                </p>
                            </div>
                        ) : (
                            <p className="text-sm text-muted-foreground">No development plan yet.</p>
                        )}
                        <Link href="/performance/development" className="mt-3 inline-block text-sm font-semibold text-primary hover:underline">
                            Open development plans
                        </Link>

                        {p.recommendations.length > 0 && (
                            <ul className="mt-4 space-y-2 border-t border-border pt-4 text-sm">
                                {p.recommendations.map((r) => (
                                    <li key={r.id} className="rounded-xl bg-muted/60 px-4 py-3">
                                        <div className="flex items-start justify-between gap-2">
                                            <div>
                                                <strong className="font-bold">{r.title}</strong>
                                                <span className="block text-xs text-muted-foreground">
                                                    {r.provider ? `Provider: ${r.provider} · ` : ''}
                                                    {r.status}
                                                </span>
                                            </div>
                                            <Badge tone={priorityTone(r.priority)}>{r.priority.charAt(0).toUpperCase() + r.priority.slice(1)}</Badge>
                                        </div>
                                        {r.rationale && <span className="mt-1 block text-xs text-muted-foreground">{r.rationale}</span>}
                                        {r.status === 'recommended' && (
                                            <span className="mt-2 flex gap-2">
                                                <Button size="sm" onClick={() => router.post(`/performance/development/recommendations/${r.id}/respond`, { accept: true }, { preserveScroll: true })}>
                                                    Accept
                                                </Button>
                                                <Button size="sm" variant="outline" onClick={() => router.post(`/performance/development/recommendations/${r.id}/respond`, { accept: false }, { preserveScroll: true })}>
                                                    Decline
                                                </Button>
                                            </span>
                                        )}
                                        {r.status === 'accepted' && (
                                            <span className="mt-2 block">
                                                <CompleteInline id={r.id} />
                                            </span>
                                        )}
                                    </li>
                                ))}
                            </ul>
                        )}
                    </Panel>
                </div>
            </div>

            <RespondDialog request={responding} onClose={() => setResponding(null)} />
        </PerformancePage>
    );
}
