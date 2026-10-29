import { Link, router, useForm, usePage } from '@inertiajs/react';
import type { InertiaFormProps } from '@inertiajs/react';
import { FormEvent, useState } from 'react';
import { Badge, Card, Field, inputClass, linkButton, primaryButton } from '@/components/access/ui';
import { Avatar } from '@/components/common/detail-header';
import FormDialog from '@/components/performance/form-dialog';
import { longDate, periodText } from '@/components/performance/format';
import GoalList from '@/components/performance/goal-list';
import PerformancePage from '@/components/performance/performance-page';
import { pillTab, pillTabsList } from '@/components/performance/performance-nav';
import RatingSelect from '@/components/performance/rating-select';
import ReviewStatusBadge, { reviewStatusLabel } from '@/components/performance/review-status';
import StageStepper from '@/components/performance/stage-stepper';
import { Button } from '@/components/shadcn/button';
import { Tabs, TabsContent, TabsList, TabsTrigger } from '@/components/shadcn/tabs';
import { Textarea } from '@/components/shadcn/textarea';
import type { Criterion, ReviewDetail } from '@/types/performance';

type Candidate = { source_type: string; source_id: number; source_label: string; title: string; completed_on: string | null; context: Record<string, unknown>; attached: boolean };
type RatingState = Record<string, { rating: string; comment: string }>;
type SelfForm = InertiaFormProps<{ summary: string; ratings: RatingState }>;
type ManagerForm = InertiaFormProps<{ overall_rating: string; manager_summary: string; considerations: Record<string, string>; ratings: RatingState }>;

const when = (iso: string | null) => (iso ? new Date(iso).toLocaleString() : '—');
const label = (key: string) => key.replace(/_/g, ' ').replace(/^./, (c) => c.toUpperCase());
const textarea = `${inputClass} h-auto min-h-24 py-2.5`;

const toState = (ratings: ReviewDetail['self']['ratings']): RatingState =>
    Object.fromEntries(Object.entries(ratings).map(([id, r]) => [id, { rating: r.rating === null ? '' : String(r.rating), comment: r.comment ?? '' }]));

export default function PerformanceShow() {
    const { review } = usePage<{ review: ReviewDetail }>().props;
    const [dialog, setDialog] = useState<null | 'return' | 'cancel' | 'amend' | 'acknowledge'>(null);
    const post = (path: string, data: Record<string, unknown> = {}) => router.post(`/performance/${review.id}/${path}`, data, { preserveScroll: true });
    const managerStage = review.status === 'manager_assessment' || review.status === 'returned';
    const managerEditable = managerStage && review.can.update;

    // Both forms live here so the "Decision" card next to the tabs can save and submit them.
    const selfForm = useForm({ summary: review.self.summary ?? '', ratings: toState(review.self.ratings) });
    const managerForm = useForm({
        overall_rating: review.manager?.overall_rating ? String(review.manager.overall_rating) : '',
        manager_summary: review.manager?.summary ?? '',
        considerations: (review.manager?.considerations ?? {}) as Record<string, string>,
        ratings: toState(review.manager?.ratings ?? {}),
    });
    const saveManager = (then?: () => void) => managerForm.put(`/performance/${review.id}`, { preserveScroll: true, onSuccess: then });

    const hasDecision =
        review.can.assess_self || managerEditable || review.can.start || review.can.approve || review.can.release || review.can.amend || (review.can.acknowledge && !review.acknowledged_at) || review.can.cancel;

    return (
        <PerformancePage
            crumb={review.employee.name}
            title={review.cycle?.name ?? review.title}
            description={`Review of ${review.employee.name}, ${periodText(review.period_start, review.period_end)}.`}
            actions={
                <Button asChild variant="outline">
                    <Link href="/performance">Back to performance</Link>
                </Button>
            }
        >
            {review.manager?.return_reason && (
                <p role="alert" className="rounded-xl border border-border bg-brand-amber-soft p-4 text-sm text-brand-amber-ink">
                    <strong>Returned by the approver:</strong> {review.manager.return_reason}
                </p>
            )}
            {review.viewer.is_employee && review.status !== 'released' && (
                <p className="rounded-xl border border-border bg-muted/50 p-4 text-sm text-muted-foreground">Your manager’s assessment is shared with you once the review has been approved and released.</p>
            )}

            <div className="grid items-start gap-5 xl:grid-cols-[minmax(0,1fr)_320px]">
                <Tabs defaultValue={review.can.assess_self ? 'self' : managerEditable ? 'manager' : 'overview'} className="min-w-0 gap-5">
                    <TabsList className={pillTabsList}>
                        {(
                            [
                                ['overview', 'Overview'],
                                ['goals', 'Goals'],
                                ['evidence', 'Evidence'],
                                ['self', 'Self-assessment'],
                                ['manager', 'Manager assessment'],
                                ['feedback', 'Feedback'],
                                ['development', 'Development'],
                                ['history', 'History'],
                            ] as const
                        ).map(([value, text]) => (
                            <TabsTrigger key={value} value={value} className={pillTab}>
                                {text}
                            </TabsTrigger>
                        ))}
                    </TabsList>

                    <TabsContent value="overview" className="space-y-4">
                        <Card title="Review">
                            <dl className="grid gap-3 text-sm sm:grid-cols-2">
                                <div><dt className="text-muted-foreground">Employee</dt><dd><Link className="text-primary hover:underline" href={`/performance/employees/${review.employee.id}`}>{review.employee.name}</Link> ({review.employee.number}){review.employee.job_title && ` · ${review.employee.job_title}`}</dd></div>
                                <div><dt className="text-muted-foreground">Unit</dt><dd>{review.employee.unit ?? '—'}</dd></div>
                                <div><dt className="text-muted-foreground">Reviewer</dt><dd>{review.reviewer?.name ?? 'Not assigned'}</dd></div>
                                <div><dt className="text-muted-foreground">Approver</dt><dd>{review.approver?.name ?? 'Chosen when submitted'}</dd></div>
                                <div><dt className="text-muted-foreground">Current stage</dt><dd>{reviewStatusLabel(review.status)}{review.stage_due && ` · due ${review.stage_due}`}</dd></div>
                                {review.acknowledged_at && <div><dt className="text-muted-foreground">Acknowledged by the employee</dt><dd>{when(review.acknowledged_at)}</dd></div>}
                            </dl>
                        </Card>
                        {review.can.reassign && <ReassignForm review={review} />}
                        {review.manager && review.status === 'released' && (
                            <Card title="Result">
                                <p className="text-sm">Overall rating: <strong>{review.manager.overall_rating} · {review.manager.overall_label}</strong></p>
                                {review.manager.summary && <p className="mt-2 text-sm whitespace-pre-wrap">{review.manager.summary}</p>}
                            </Card>
                        )}
                        {review.acknowledgement_comment && <Card title="Employee’s response"><p className="text-sm whitespace-pre-wrap">{review.acknowledgement_comment}</p></Card>}
                    </TabsContent>

                    <TabsContent value="goals" className="space-y-4">
                        <Card title="Agreed goals" description="Only agreed goals count in the review. Progress is calculated from the updates people record.">
                            <GoalList goals={review.goals} empty="No agreed goals for this review yet." />
                        </Card>
                        {review.pending_goals.length > 0 && <Card title="Waiting for agreement"><GoalList goals={review.pending_goals} empty="" /></Card>}
                        <Link href="/performance/goals" className="text-sm font-semibold text-primary hover:underline">Manage goals</Link>
                    </TabsContent>

                    <TabsContent value="evidence"><EvidencePanel review={review} /></TabsContent>
                    <TabsContent value="self"><SelfPanel review={review} form={selfForm} /></TabsContent>
                    <TabsContent value="manager"><ManagerPanel review={review} editable={managerEditable} form={managerForm} /></TabsContent>
                    <TabsContent value="feedback"><FeedbackPanel review={review} /></TabsContent>

                    <TabsContent value="development" className="space-y-4">
                        <Card title="Development plan">
                            {review.development.plan ? (
                                <>
                                    <p className="text-sm font-medium">{review.development.plan.title} <Badge tone="slate">{review.development.plan.status}</Badge></p>
                                    <ul className="mt-2 space-y-1 text-sm">{review.development.plan.items.map((item) => <li key={item.id}>{item.area}: {item.action} <span className="text-muted-foreground">({item.item_type}, {item.status}{item.target_date && `, by ${item.target_date}`})</span></li>)}</ul>
                                </>
                            ) : <p className="text-sm text-muted-foreground">No development plan yet.</p>}
                        </Card>
                        <Card title="Training recommendations">
                            {review.development.recommendations.length === 0 ? <p className="text-sm text-muted-foreground">None.</p> : (
                                <ul className="space-y-1 text-sm">{review.development.recommendations.map((r) => <li key={r.id}>{r.title}{r.provider && ` (${r.provider})`} · {r.priority} priority · {r.status}</li>)}</ul>
                            )}
                        </Card>
                        <Link href="/performance/development" className="text-sm font-semibold text-primary hover:underline">Open development plans</Link>
                    </TabsContent>

                    <TabsContent value="history" className="space-y-4">
                        <Card title="Status history">
                            <ol className="space-y-2 text-sm">
                                {review.history.map((h) => (
                                    <li key={h.id}>{when(h.at)} · {h.from ? `${reviewStatusLabel(h.from)} → ` : ''}<strong>{reviewStatusLabel(h.to)}</strong>{h.by && ` by ${h.by}`}{h.reason && <span className="block text-muted-foreground">Reason: {h.reason}</span>}</li>
                                ))}
                            </ol>
                        </Card>
                        {review.snapshots.length > 0 && (
                            <Card title="Saved versions" description="Every submission, approval, release and amendment is kept unchanged.">
                                <ul className="space-y-1 text-sm">{review.snapshots.map((s) => <li key={s.version}>Version {s.version} · {label(s.event)} · {when(s.at)}</li>)}</ul>
                            </Card>
                        )}
                    </TabsContent>
                </Tabs>

                <aside className="space-y-5" aria-label="Review summary and decision">
                    <section className="rounded-2xl border border-border bg-card p-5">
                        <div className="flex items-center gap-3">
                            <Avatar name={review.employee.name} />
                            <div className="min-w-0">
                                <p className="truncate font-bold text-foreground">{review.employee.name}</p>
                                <p className="truncate text-sm text-muted-foreground">
                                    {review.employee.number}
                                    {review.employee.unit && ` · ${review.employee.unit}`}
                                </p>
                            </div>
                        </div>
                        <div className="mt-3 flex flex-wrap items-center gap-2">
                            <ReviewStatusBadge status={review.status} overdue={review.overdue} />
                            {review.legacy && <Badge tone="slate">Imported from the first version</Badge>}
                        </div>
                        <div className="mt-3">
                            <StageStepper status={review.status} selfRequired={review.self.required} />
                        </div>
                        <dl className="mt-4 space-y-1 text-sm text-muted-foreground">
                            <div>Reviewer: {review.reviewer?.name ?? 'Not assigned'}</div>
                            <div>Approver: {review.approver?.name ?? 'Chosen when submitted'}</div>
                            <div>Stage due: {review.stage_due ? longDate(review.stage_due) : '—'}</div>
                        </dl>
                    </section>

                    {hasDecision && (
                        <section className="rounded-2xl border border-border bg-card p-5" aria-labelledby="decision-title">
                            <h2 id="decision-title" className="mb-3 text-lg font-bold text-foreground">Decision</h2>
                            <div className="flex flex-col gap-2">
                                {review.can.assess_self && (
                                    <>
                                        <Button disabled={selfForm.processing} onClick={() => selfForm.post(`/performance/${review.id}/self-assessment/submit`, { preserveScroll: true })}>Submit self-assessment</Button>
                                        <Button variant="outline" disabled={selfForm.processing} onClick={() => selfForm.put(`/performance/${review.id}/self-assessment`, { preserveScroll: true })}>Save draft</Button>
                                    </>
                                )}
                                {managerEditable && (
                                    <>
                                        {review.can.submit_manager && (
                                            <Button disabled={managerForm.processing} onClick={() => saveManager(() => router.post(`/performance/${review.id}/submit`, {}, { preserveScroll: true }))}>Submit for approval</Button>
                                        )}
                                        <Button variant="outline" disabled={managerForm.processing} onClick={() => saveManager()}>Save draft</Button>
                                    </>
                                )}
                                {review.can.start && <Button onClick={() => post('start')}>Start review</Button>}
                                {review.can.approve && <Button onClick={() => post('approve')}>Approve</Button>}
                                {review.can.approve && <Button variant="outline" onClick={() => setDialog('return')}>Return to reviewer</Button>}
                                {review.can.release && <Button onClick={() => post('release')}>Release to employee</Button>}
                                {review.can.amend && <Button variant="outline" onClick={() => setDialog('amend')}>Amend</Button>}
                                {review.can.acknowledge && !review.acknowledged_at && <Button onClick={() => setDialog('acknowledge')}>Acknowledge</Button>}
                                {review.can.cancel && <Button variant="outline" className="text-destructive" onClick={() => setDialog('cancel')}>Cancel review</Button>}
                            </div>
                        </section>
                    )}
                </aside>
            </div>

            <ReasonDialog open={dialog === 'return'} title="Return to reviewer" confirm="Return" onClose={() => setDialog(null)} onSubmit={(reason) => post('return', { reason })} />
            <ReasonDialog open={dialog === 'cancel'} title="Cancel this review" confirm="Cancel review" onClose={() => setDialog(null)} onSubmit={(reason) => post('cancel', { reason })} />
            <ReasonDialog open={dialog === 'acknowledge'} title="Acknowledge your review" confirm="Acknowledge" optional onClose={() => setDialog(null)} onSubmit={(comment) => post('acknowledge', { comment })} />
            <AmendDialog open={dialog === 'amend'} review={review} onClose={() => setDialog(null)} />
        </PerformancePage>
    );
}

function ReasonDialog({ open, title, confirm, optional, onClose, onSubmit }: { open: boolean; title: string; confirm: string; optional?: boolean; onClose: () => void; onSubmit: (text: string) => void }) {
    const [text, setText] = useState('');
    const ready = optional || text.trim().length >= 5;

    return (
        <FormDialog
            open={open}
            title={title}
            description={optional ? 'You can add a comment. It never blocks anything.' : 'A reason is required.'}
            confirmLabel={confirm}
            confirmDisabled={!ready}
            onCancel={onClose}
            onConfirm={() => {
                onSubmit(text);
                setText('');
                onClose();
            }}
        >
            <div className="pb-2">
                <label htmlFor="reason-text" className="mb-1.5 block text-sm font-semibold text-foreground">{optional ? 'Comment' : 'Reason'}</label>
                <Textarea id="reason-text" rows={4} value={text} onChange={(e) => setText(e.target.value)} />
            </div>
        </FormDialog>
    );
}

function AmendDialog({ open, review, onClose }: { open: boolean; review: ReviewDetail; onClose: () => void }) {
    const form = useForm({ reason: '', overall_rating: review.manager?.overall_rating ? String(review.manager.overall_rating) : '', manager_summary: review.manager?.summary ?? '' });

    return (
        <FormDialog open={open} title="Amend a released review" description="The released version is kept. Explain why it is being changed." confirmLabel="Record amendment" onCancel={onClose} onConfirm={() => form.post(`/performance/${review.id}/amend`, { preserveScroll: true, onSuccess: onClose })}>
            <div className="space-y-3">
                <Field label="Reason" htmlFor="amend-reason" error={form.errors.reason}><textarea id="amend-reason" value={form.data.reason} onChange={(e) => form.setData('reason', e.target.value)} className={textarea} /></Field>
                <Field label="Overall rating" htmlFor="amend-rating"><RatingSelect id="amend-rating" value={form.data.overall_rating} labels={review.config.rating_labels} onChange={(v) => form.setData('overall_rating', v)} /></Field>
                <Field label="Summary" htmlFor="amend-summary"><textarea id="amend-summary" value={form.data.manager_summary} onChange={(e) => form.setData('manager_summary', e.target.value)} className={textarea} /></Field>
            </div>
        </FormDialog>
    );
}

function ReassignForm({ review }: { review: ReviewDetail }) {
    const form = useForm({ reviewer_id: review.reviewer ? String(review.reviewer.id) : '', approver_id: review.approver ? String(review.approver.id) : '' });

    return (
        <Card title="Reviewer and approver" description="The employee, the reviewer and the approver must be three different people.">
            <form className="grid gap-3 sm:grid-cols-3 sm:items-end" onSubmit={(e: FormEvent) => { e.preventDefault(); form.transform((d) => ({ reviewer_id: d.reviewer_id || null, approver_id: d.approver_id || null })).put(`/performance/${review.id}/reviewers`, { preserveScroll: true }); }}>
                <Field label="Reviewer" htmlFor="reviewer" error={form.errors.reviewer_id}>
                    <select id="reviewer" className={inputClass} value={form.data.reviewer_id} onChange={(e) => form.setData('reviewer_id', e.target.value)}>
                        <option value="">Not assigned</option>
                        {review.colleagues.map((u) => <option key={u.value} value={u.value}>{u.label}</option>)}
                    </select>
                </Field>
                <Field label="Approver" htmlFor="approver" error={form.errors.approver_id}>
                    <select id="approver" className={inputClass} value={form.data.approver_id} onChange={(e) => form.setData('approver_id', e.target.value)}>
                        <option value="">Chosen when submitted</option>
                        {review.colleagues.map((u) => <option key={u.value} value={u.value}>{u.label}</option>)}
                    </select>
                </Field>
                <button className={primaryButton} disabled={form.processing}>Save</button>
            </form>
        </Card>
    );
}


function RatingsFields({ criteria, ratings, labels, prefix, disabled, onChange }: { criteria: Criterion[]; ratings: RatingState; labels: Record<string, string>; prefix: string; disabled?: boolean; onChange: (id: number, change: Partial<{ rating: string; comment: string }>) => void }) {
    return (
        <div className="divide-y divide-border">
            {criteria.map((c) => (
                <div key={c.id} className="space-y-2 py-3 first:pt-0 last:pb-0">
                    <div className="flex flex-wrap items-center justify-between gap-3">
                        <div className="min-w-0">
                            <p className="text-sm font-semibold text-foreground">{c.name}</p>
                            {c.description && <p className="text-xs text-muted-foreground">{c.description}</p>}
                        </div>
                        <RatingSelect id={`${prefix}-${c.id}`} value={ratings[c.id]?.rating ?? ''} labels={labels} disabled={disabled} onChange={(rating) => onChange(c.id, { rating })} />
                    </div>
                    <input aria-label={`Comment on ${c.name}`} className={inputClass} disabled={disabled} placeholder="Comment (optional)" value={ratings[c.id]?.comment ?? ''} onChange={(e) => onChange(c.id, { comment: e.target.value })} />
                </div>
            ))}
        </div>
    );
}

function SelfPanel({ review, form }: { review: ReviewDetail; form: SelfForm }) {
    const editable = review.can.assess_self;
    const set = (id: number, change: Partial<{ rating: string; comment: string }>) => form.setData('ratings', { ...form.data.ratings, [id]: { rating: '', comment: '', ...form.data.ratings[id], ...change } });

    if (!editable && !review.self.submitted_at && review.criteria.self.length === 0) {
        return <p className="text-sm text-muted-foreground">This review has no self-assessment.</p>;
    }

    return (
        <Card title="Self-assessment" description={review.self.submitted_at ? `Submitted ${when(review.self.submitted_at)}` : editable ? 'Rate yourself on each criterion and summarise your year. Submit when you are ready.' : 'The employee has not submitted yet.'}>
            <div className="space-y-5">
                <RatingsFields criteria={review.criteria.self} ratings={form.data.ratings} labels={review.config.rating_labels} prefix="self" disabled={!editable} onChange={set} />
                <Field label="Summary of my performance" htmlFor="self-summary" error={form.errors.self_summary ?? form.errors.summary}>
                    <textarea id="self-summary" className={textarea} disabled={!editable} value={form.data.summary} onChange={(e) => form.setData('summary', e.target.value)} />
                </Field>
                {(form.errors.ratings as string | undefined) && <p role="alert" className="text-sm text-destructive">{form.errors.ratings as string}</p>}
                {editable && <p className="text-xs text-muted-foreground">Use “Save draft” or “Submit self-assessment” in the Decision card.</p>}
            </div>
        </Card>
    );
}

function ManagerPanel({ review, editable, form }: { review: ReviewDetail; editable: boolean; form: ManagerForm }) {
    const manager = review.manager;
    const set = (id: number, change: Partial<{ rating: string; comment: string }>) => form.setData('ratings', { ...form.data.ratings, [id]: { rating: '', comment: '', ...form.data.ratings[id], ...change } });
    const errorFor = (key: string) => (form.errors as Record<string, string>)[key];

    if (manager === null) {
        return <p className="text-sm text-muted-foreground">The manager’s assessment is hidden from the employee until the review is released.</p>;
    }

    return (
        <div className="space-y-4">
            {editable && (
                <Card title="Before you rate" description="Task counts alone never decide a rating. Write down how you weighed each factor; the review cannot be submitted without it.">
                    <div className="space-y-4">
                        {Object.entries(review.config.consideration_factors).map(([key, text]) => (
                            <Field key={key} label={text} htmlFor={`cons-${key}`} error={errorFor(`considerations.${key}`)} hint={`At least ${review.config.min_consideration_chars} characters.`}>
                                <textarea id={`cons-${key}`} className={textarea} value={form.data.considerations[key] ?? ''} onChange={(e) => form.setData('considerations', { ...form.data.considerations, [key]: e.target.value })} />
                            </Field>
                        ))}
                    </div>
                </Card>
            )}
            <Card title="Ratings" description={manager.submitted_at ? `Submitted ${when(manager.submitted_at)}` : undefined}>
                <div className="space-y-5">
                    <RatingsFields criteria={review.criteria.manager} ratings={form.data.ratings} labels={review.config.rating_labels} prefix="mgr" disabled={!editable} onChange={set} />
                    {review.self.submitted_at && !editable && (
                        <p className="text-xs text-muted-foreground">Employee’s self-ratings: {review.criteria.self.map((c) => `${c.name} ${review.self.ratings[c.id]?.rating ?? '—'}`).join(' · ')}</p>
                    )}
                    <div className="border-t border-border pt-5">
                        <Field label="Overall rating" htmlFor="overall" error={form.errors.overall_rating} hint="Chosen by you. It is never calculated from counts or scores.">
                            <RatingSelect id="overall" value={form.data.overall_rating} labels={review.config.rating_labels} disabled={!editable} onChange={(v) => form.setData('overall_rating', v)} />
                        </Field>
                    </div>
                    <Field label="Summary that explains the rating" htmlFor="mgr-summary" error={form.errors.manager_summary}>
                        <textarea id="mgr-summary" className={textarea} disabled={!editable} value={form.data.manager_summary} onChange={(e) => form.setData('manager_summary', e.target.value)} />
                    </Field>
                    {(form.errors.ratings as string | undefined) && <p role="alert" className="text-sm text-destructive">{form.errors.ratings as string}</p>}
                    {editable && <p className="text-xs text-muted-foreground">Use “Save draft” or “Submit for approval” in the Decision card.</p>}
                </div>
            </Card>
        </div>
    );
}

function EvidencePanel({ review }: { review: ReviewDetail }) {
    const [candidates, setCandidates] = useState<Candidate[] | null>(null);
    const [error, setError] = useState<string | null>(null);

    async function load() {
        setError(null);
        const response = await fetch(`/performance/${review.id}/evidence/candidates`, { headers: { Accept: 'application/json' } });
        response.ok ? setCandidates(((await response.json()) as { candidates: Candidate[] }).candidates) : setError('Could not load approved work.');
    }

    return (
        <div className="space-y-4">
            <p className="rounded-xl border border-border bg-muted/50 p-4 text-sm text-muted-foreground">
                Evidence is approved work, shown with its context (agreed deadlines, rework, approved scope changes). Counts and dates inform your judgement; they never decide a rating.
            </p>
            <Card title="Attached evidence">
                {review.evidence.length === 0 ? <p className="text-sm text-muted-foreground">Nothing attached yet.</p> : (
                    <ul className="space-y-3">
                        {review.evidence.map((e) => (
                            <li key={e.id} className="rounded-xl border border-border p-3 text-sm">
                                <div className="flex justify-between gap-2"><span><Badge tone="slate">{e.source_label}</Badge> <strong>{e.snapshot.title}</strong></span>
                                    {review.can.manage_evidence && <button className="text-sm font-semibold text-destructive hover:underline" onClick={() => router.delete(`/performance/${review.id}/evidence/${e.id}`, { preserveScroll: true })}>Remove</button>}</div>
                                <ContextList context={e.snapshot.context} />
                                {e.note && <p className="mt-1 whitespace-pre-wrap">{e.note}</p>}
                            </li>
                        ))}
                    </ul>
                )}
            </Card>
            {review.can.manage_evidence && (
                <Card title="Approved work in this period" description="Only approved or completed work of this employee that you are allowed to see.">
                    <button type="button" className={primaryButton} onClick={load}>Find approved work</button>
                    {error && <p role="alert" className="mt-2 text-sm text-destructive">{error}</p>}
                    {candidates && candidates.length === 0 && <p className="mt-3 text-sm text-muted-foreground">No approved work found in the review period.</p>}
                    <ul className="mt-3 space-y-3">
                        {candidates?.map((c) => (
                            <li key={`${c.source_type}-${c.source_id}`} className="rounded-xl border border-border p-3 text-sm">
                                <div className="flex flex-wrap items-center justify-between gap-2">
                                    <span><Badge tone="slate">{c.source_label}</Badge> <strong>{c.title}</strong> <span className="text-muted-foreground">{c.completed_on}</span></span>
                                    {c.attached ? <Badge tone="green">Attached</Badge> : <button className={linkButton} onClick={() => router.post(`/performance/${review.id}/evidence`, { source_type: c.source_type, source_id: c.source_id }, { preserveScroll: true, onSuccess: load })}>Attach</button>}
                                </div>
                                <ContextList context={c.context} />
                            </li>
                        ))}
                    </ul>
                </Card>
            )}
        </div>
    );
}

function ContextList({ context }: { context: Record<string, unknown> }) {
    const entries = Object.entries(context).filter(([, v]) => v !== null && v !== '' && !(Array.isArray(v) && v.length === 0));

    return (
        <dl className="mt-2 grid gap-x-4 gap-y-1 text-xs text-muted-foreground sm:grid-cols-2">
            {entries.map(([key, value]) => (
                <div key={key}>
                    <dt className="inline font-medium">{label(key)}: </dt>
                    <dd className="inline">{Array.isArray(value) ? `${value.length} (${value.map((v) => (v as { title?: string }).title).filter(Boolean).join(', ')})` : typeof value === 'boolean' ? (value ? 'yes' : 'no') : String(value)}</dd>
                </div>
            ))}
        </dl>
    );
}

function FeedbackPanel({ review }: { review: ReviewDetail }) {
    const form = useForm({ user_ids: [] as string[], due_date: '' });

    return (
        <div className="space-y-4">
            <Card title="Feedback about this employee">
                {review.feedback.length === 0 ? <p className="text-sm text-muted-foreground">No feedback yet.</p> : (
                    <ul className="space-y-3">{review.feedback.map((f) => <li key={f.id} className="rounded-xl border border-border p-3 text-sm"><p className="text-xs text-muted-foreground">{label(f.kind)} · {f.giver ?? 'A colleague'} · {when(f.at)}</p><p className="mt-1 whitespace-pre-wrap">{f.body}</p></li>)}</ul>
                )}
            </Card>
            {review.can.manage_goals && (
                <Card title="Ask colleagues for feedback" description="Their comments carry no rating. The employee will not see who wrote them.">
                    <form className="space-y-3" onSubmit={(e: FormEvent) => { e.preventDefault(); form.post(`/performance/${review.id}/feedback-requests`, { preserveScroll: true, onSuccess: () => form.reset() }); }}>
                        <Field label="Colleagues" htmlFor="fb-users" error={form.errors.user_ids}>
                            <select id="fb-users" multiple className={`${inputClass} h-40`} value={form.data.user_ids} onChange={(e) => form.setData('user_ids', Array.from(e.target.selectedOptions).map((o) => o.value))}>
                                {review.colleagues.map((u) => <option key={u.value} value={u.value}>{u.label}</option>)}
                            </select>
                        </Field>
                        <Field label="Answer by" htmlFor="fb-due"><input id="fb-due" type="date" className={inputClass} value={form.data.due_date} onChange={(e) => form.setData('due_date', e.target.value)} /></Field>
                        <button className={primaryButton} disabled={form.processing || form.data.user_ids.length === 0}>Send requests</button>
                    </form>
                    {review.feedback_requests.length > 0 && <ul className="mt-4 space-y-1 text-sm">{review.feedback_requests.map((r) => <li key={r.id}>{r.from} · {r.status}{r.due_date && ` · by ${r.due_date}`}</li>)}</ul>}
                </Card>
            )}
        </div>
    );
}
