import { Link, router, useForm, usePage } from '@inertiajs/react';
import { FormEvent, useState } from 'react';
import AccessShell from '@/components/access/access-shell';
import { Badge, Card, Field, inputClass, linkButton, primaryButton } from '@/components/access/ui';
import GoalList from '@/components/performance/goal-list';
import ReviewStatusBadge from '@/components/performance/review-status';
import type { GoalRow } from '@/types/performance';

type Props = {
    has_profile: boolean;
    reviews: { id: number; title: string; status: string; stage_due: string | null; overdue: boolean; released: boolean; overall_rating: number | null; acknowledged: boolean; needs_self_assessment: boolean }[];
    goals: GoalRow[];
    pending_goals: GoalRow[];
    feedback: { id: number; kind: string; body: string; giver: string | null; at: string | null }[];
    requests: { id: number; employee: string; due_date: string | null }[];
    plans: { id: number; title: string; status: string; items: { id: number; area: string; action: string; status: string; target_date: string | null }[] }[];
    recommendations: { id: number; title: string; provider: string | null; priority: string; status: string; rationale: string | null }[];
    actions: { self_assessment_due?: number; goals_to_agree?: number; feedback_requests?: number };
};

function RespondForm({ id }: { id: number }) {
    const form = useForm({ body: '' });

    return (
        <form className="mt-2 space-y-2" onSubmit={(e: FormEvent) => { e.preventDefault(); form.post(`/performance/feedback-requests/${id}/respond`, { preserveScroll: true }); }}>
            <textarea aria-label="Your feedback" className={`${inputClass} h-auto min-h-20 py-2`} value={form.data.body} onChange={(e) => form.setData('body', e.target.value)} />
            {form.errors.body && <p role="alert" className="text-sm text-destructive">{form.errors.body}</p>}
            <div className="flex gap-3"><button className={primaryButton} disabled={form.processing}>Send feedback</button>
                <button type="button" className={linkButton} onClick={() => router.post(`/performance/feedback-requests/${id}/decline`, {}, { preserveScroll: true })}>Decline</button></div>
        </form>
    );
}

function CompleteForm({ id }: { id: number }) {
    const [date, setDate] = useState('');

    return (
        <span className="inline-flex items-center gap-2">
            <input aria-label="Completed on" type="date" className={`${inputClass} !h-9 !w-auto`} value={date} onChange={(e) => setDate(e.target.value)} />
            <button className={linkButton} disabled={!date} onClick={() => router.post(`/performance/development/recommendations/${id}/complete`, { completed_on: date }, { preserveScroll: true })}>Mark completed</button>
        </span>
    );
}

export default function MyPerformance() {
    const p = usePage<Props>().props;

    if (!p.has_profile) {
        return <AccessShell title="My performance"><p className="rounded-2xl border border-border bg-card p-6 text-sm text-muted-foreground">Your account is not linked to an employee record, so there is no performance data to show.</p></AccessShell>;
    }

    const todo = [
        p.actions.self_assessment_due ? `${p.actions.self_assessment_due} self-assessment(s) to write` : null,
        p.actions.goals_to_agree ? `${p.actions.goals_to_agree} goal(s) to agree` : null,
        p.actions.feedback_requests ? `${p.actions.feedback_requests} feedback request(s)` : null,
    ].filter(Boolean);

    return (
        <AccessShell title="My performance" description="Your reviews, goals, feedback and development. Only you can see this page.">
            <Link href="/performance" className="text-sm font-medium text-primary hover:underline">All performance</Link>
            {todo.length > 0 && <p role="status" className="rounded-xl border border-border bg-brand-amber-soft p-4 text-sm font-semibold text-brand-amber-ink">To do: {todo.join(' · ')}</p>}

            <Card title="My reviews">
                {p.reviews.length === 0 ? <p className="text-sm text-muted-foreground">No review has started for you yet.</p> : (
                    <ul className="divide-y divide-border">
                        {p.reviews.map((r) => (
                            <li key={r.id} className="flex flex-wrap items-center justify-between gap-2 py-3 text-sm">
                                <Link href={`/performance/${r.id}`} className="font-semibold text-primary hover:underline">{r.title}</Link>
                                <span className="flex items-center gap-2">
                                    <ReviewStatusBadge status={r.status} />
                                    {r.needs_self_assessment && <Badge tone="amber">Your self-assessment is due {r.stage_due}</Badge>}
                                    {r.released && r.overall_rating !== null && <span>Rating {r.overall_rating}</span>}
                                    {r.released && !r.acknowledged && <Badge tone="amber">Please acknowledge</Badge>}
                                </span>
                            </li>
                        ))}
                    </ul>
                )}
            </Card>

            <Card title="My goals" description="Only agreed goals count in your review."><GoalList goals={p.goals} empty="No agreed goals yet." /></Card>
            {p.pending_goals.length > 0 && <Card title="Waiting for agreement"><GoalList goals={p.pending_goals} empty="" /><Link className="mt-3 inline-block text-sm font-semibold text-primary hover:underline" href="/performance/goals">Open goals to agree or update them</Link></Card>}

            {p.requests.length > 0 && (
                <Card title="Feedback you were asked for">
                    <ul className="space-y-4">{p.requests.map((r) => <li key={r.id} className="text-sm"><strong>{r.employee}</strong>{r.due_date && ` · by ${r.due_date}`}<RespondForm id={r.id} /></li>)}</ul>
                </Card>
            )}

            <Card title="Feedback about me">
                {p.feedback.length === 0 ? <p className="text-sm text-muted-foreground">No feedback yet.</p> : (
                    <ul className="space-y-3">{p.feedback.map((f) => <li key={f.id} className="rounded-xl border border-border p-3 text-sm"><p className="text-xs text-muted-foreground">{f.kind} · {f.giver ?? 'A colleague'} · {f.at ? new Date(f.at).toLocaleDateString() : ''}</p><p className="mt-1 whitespace-pre-wrap">{f.body}</p></li>)}</ul>
                )}
            </Card>

            <Card title="My development" description="Agree your plan with your manager and keep it up to date.">
                {p.plans.length === 0 ? <p className="text-sm text-muted-foreground">No development plan yet.</p> : p.plans.map((plan) => (
                    <div key={plan.id} className="mb-3"><p className="text-sm font-semibold">{plan.title} <Badge tone="slate">{plan.status}</Badge></p>
                        <ul className="mt-1 list-disc pl-5 text-sm">{plan.items.map((i) => <li key={i.id}>{i.area}: {i.action} ({i.status}{i.target_date && `, by ${i.target_date}`})</li>)}</ul></div>
                ))}
                <Link href="/performance/development" className="text-sm font-semibold text-primary hover:underline">Open development plans</Link>
                {p.recommendations.length > 0 && (
                    <ul className="mt-4 space-y-2 border-t border-border pt-4 text-sm">
                        {p.recommendations.map((r) => (
                            <li key={r.id}><strong>{r.title}</strong>{r.provider && ` (${r.provider})`} · {r.priority} priority · {r.status}
                                {r.rationale && <span className="block text-muted-foreground">{r.rationale}</span>}
                                {r.status === 'recommended' && <span className="ml-2 inline-flex gap-3"><button className={linkButton} onClick={() => router.post(`/performance/development/recommendations/${r.id}/respond`, { accept: true }, { preserveScroll: true })}>Accept</button><button className={linkButton} onClick={() => router.post(`/performance/development/recommendations/${r.id}/respond`, { accept: false }, { preserveScroll: true })}>Decline</button></span>}
                                {r.status === 'accepted' && <span className="ml-2"><CompleteForm id={r.id} /></span>}
                            </li>
                        ))}
                    </ul>
                )}
            </Card>
        </AccessShell>
    );
}
