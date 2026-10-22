import { FormEvent, ReactNode, useState } from 'react';
import { Link, router, useForm, usePage } from '@inertiajs/react';
import AccessShell from '../../components/access/access-shell';
import { Badge, Card, Field, dangerButton, inputClass, linkButton, primaryButton } from '../../components/access/ui';
import { humanize, priorityTone } from '../../lib/projects';
import { commitmentStatusTone, planStatusTone } from '../../lib/weekly-plans';

type Evidence = { id: number; title: string; original_name: string; size: number; uploaded_by: string | null };

type Commitment = {
    id: number;
    title: string;
    description: string | null;
    expected_output: string | null;
    assignee: string | null;
    assignee_user_id: number | null;
    priority: string;
    due_date: string | null;
    task: { id: number; label: string } | null;
    deliverable: string | null;
    requires_evidence: boolean;
    status: string;
    submission_notes: string | null;
    submitted_at: string | null;
    review_notes: string | null;
    reviewed_at: string | null;
    variance_reason: string | null;
    carried_from_commitment_id: number | null;
    overdue: boolean;
    terminal: boolean;
    evidence: Evidence[];
};

type PageProps = {
    plan: {
        id: number;
        plan_number: string;
        title: string | null;
        notes: string | null;
        period_start: string | null;
        period_end: string | null;
        unit: string | null;
        project: { id: number; label: string } | null;
        owner: string | null;
        reviewer: string | null;
        status: string;
        status_label: string;
        closed_at: string | null;
    };
    metrics: {
        planned: number;
        submitted: number;
        approved: number;
        returned: number;
        overdue: number;
        missed: number;
        carried: number;
        total: number;
    };
    commitments: Commitment[];
    history: { id: number; from: string | null; to: string; reason: string | null; by: string | null; at: string | null }[];
    evidence_rules: { max_kb: number; mimes: string[] };
    can: {
        update: boolean;
        submitPlan: boolean;
        approvePlan: boolean;
        returnPlan: boolean;
        close: boolean;
        cancel: boolean;
        submitCommitment: boolean;
        reviewCommitment: boolean;
        manageEvidence: boolean;
    };
};

function Detail({ label, children }: { label: string; children: ReactNode }) {
    return (
        <div>
            <dt className="text-xs font-medium uppercase tracking-wide text-slate-500">{label}</dt>
            <dd className="mt-1 text-sm text-slate-900">{children || <span className="text-slate-400">Not set</span>}</dd>
        </div>
    );
}

export default function WeeklyPlanShow() {
    const { plan, metrics, commitments, history, evidence_rules, can } = usePage<PageProps>().props;
    const base = `/weekly-plans/${plan.id}`;
    const unfinished = commitments.filter((c) => !c.terminal && c.status !== 'cancelled');

    const commitmentForm = useForm({
        title: '',
        description: '',
        expected_output: '',
        assignee_user_id: '',
        priority: 'medium',
        due_date: plan.period_end ?? '',
        task_id: '',
        project_deliverable_id: '',
        requires_evidence: false as boolean,
    });

    const closeForm = useForm<{ carry_forward: boolean; variance_reasons: Record<string, string> }>({
        carry_forward: true,
        variance_reasons: Object.fromEntries(unfinished.map((c) => [String(c.id), ''])),
    });

    const [returnReason, setReturnReason] = useState('');
    const [cancelReason, setCancelReason] = useState('');
    const [reviewNotes, setReviewNotes] = useState<Record<number, string>>({});
    const [submitNotes, setSubmitNotes] = useState<Record<number, string>>({});
    const [evidenceTitle, setEvidenceTitle] = useState<Record<number, string>>({});

    function addCommitment(event: FormEvent<HTMLFormElement>) {
        event.preventDefault();
        commitmentForm.post(`${base}/commitments`, {
            preserveScroll: true,
            onSuccess: () => commitmentForm.reset('title', 'description', 'expected_output', 'task_id', 'project_deliverable_id'),
        });
    }

    function closePlan(event: FormEvent<HTMLFormElement>) {
        event.preventDefault();
        closeForm.post(`${base}/close`, { preserveScroll: true });
    }

    return (
        <AccessShell title={plan.title || plan.plan_number}>
            <div className="flex flex-wrap items-center gap-3 text-sm">
                <Link href="/weekly-plans" className="font-medium text-indigo-600 hover:text-indigo-800">
                    Back to weekly plans
                </Link>
                <span className="font-mono text-xs text-slate-500">{plan.plan_number}</span>
                <Badge tone={planStatusTone(plan.status)}>{plan.status_label}</Badge>
                {can.update && (
                    <Link href={`${base}/edit`} className={linkButton}>
                        Edit
                    </Link>
                )}
                {plan.project && (
                    <Link href={`/projects/${plan.project.id}`} className={linkButton}>
                        Project
                    </Link>
                )}
            </div>

            <Card title="Details">
                <dl className="grid gap-4 sm:grid-cols-3">
                    <Detail label="Period">
                        {plan.period_start} → {plan.period_end}
                    </Detail>
                    <Detail label="Scope">{plan.project?.label ?? plan.unit}</Detail>
                    <Detail label="Owner">{plan.owner}</Detail>
                    <Detail label="Reviewer">{plan.reviewer}</Detail>
                    <div className="sm:col-span-3">
                        <Detail label="Notes">{plan.notes}</Detail>
                    </div>
                </dl>
            </Card>

            <Card title="Planned versus actual">
                <dl className="grid gap-4 sm:grid-cols-4 text-sm">
                    <Detail label="Planned">{metrics.planned}</Detail>
                    <Detail label="Submitted">{metrics.submitted}</Detail>
                    <Detail label="Approved">{metrics.approved}</Detail>
                    <Detail label="Returned">{metrics.returned}</Detail>
                    <Detail label="Overdue">{metrics.overdue}</Detail>
                    <Detail label="Missed">{metrics.missed}</Detail>
                    <Detail label="Carried in">{metrics.carried}</Detail>
                </dl>
            </Card>

            {(can.submitPlan || can.approvePlan || can.returnPlan || can.cancel) && (
                <Card title="Plan workflow">
                    <div className="flex flex-wrap gap-3">
                        {can.submitPlan && (
                            <button type="button" className={primaryButton} onClick={() => router.post(`${base}/submit`)}>
                                Submit for approval
                            </button>
                        )}
                        {can.approvePlan && (
                            <button type="button" className={primaryButton} onClick={() => router.post(`${base}/approve`)}>
                                Approve plan
                            </button>
                        )}
                        {can.returnPlan && (
                            <div className="flex flex-wrap items-end gap-2">
                                <input className={inputClass} placeholder="Return reason (optional)" value={returnReason} onChange={(e) => setReturnReason(e.target.value)} />
                                <button type="button" className={linkButton} onClick={() => router.post(`${base}/return`, { reason: returnReason })}>
                                    Return to draft
                                </button>
                            </div>
                        )}
                        {can.cancel && (
                            <div className="flex flex-wrap items-end gap-2">
                                <input className={inputClass} placeholder="Cancel reason (required)" value={cancelReason} onChange={(e) => setCancelReason(e.target.value)} />
                                <button
                                    type="button"
                                    className={dangerButton}
                                    disabled={cancelReason.trim() === ''}
                                    onClick={() => router.post(`${base}/cancel`, { reason: cancelReason })}
                                >
                                    Cancel plan
                                </button>
                            </div>
                        )}
                    </div>
                </Card>
            )}

            <Card title="Commitments">
                <ul className="space-y-4">
                    {commitments.length === 0 && <li className="text-sm text-slate-500">No commitments yet.</li>}
                    {commitments.map((c) => (
                        <li key={c.id} className="rounded-lg border border-slate-200 p-4">
                            <div className="flex flex-wrap items-center gap-2">
                                <span className="font-medium text-slate-900">{c.title}</span>
                                <Badge tone={commitmentStatusTone(c.status)}>{humanize(c.status)}</Badge>
                                <Badge tone={priorityTone(c.priority)}>{humanize(c.priority)}</Badge>
                                {c.overdue && <Badge tone="red">overdue</Badge>}
                                {c.carried_from_commitment_id && <Badge tone="slate">carried forward</Badge>}
                            </div>
                            <p className="mt-1 text-sm text-slate-600">
                                {c.assignee ?? 'Unassigned'}
                                {c.due_date ? ` · due ${c.due_date}` : ''}
                                {c.task ? ` · ${c.task.label}` : ''}
                                {c.deliverable ? ` · ${c.deliverable}` : ''}
                            </p>
                            {c.expected_output && <p className="mt-1 text-sm text-slate-700">Output: {c.expected_output}</p>}
                            {c.submission_notes && <p className="mt-1 text-sm text-slate-600">Submission: {c.submission_notes}</p>}
                            {c.review_notes && <p className="mt-1 text-sm text-slate-600">Review: {c.review_notes}</p>}
                            {c.variance_reason && <p className="mt-1 text-sm text-amber-800">Variance: {c.variance_reason}</p>}

                            {c.evidence.length > 0 && (
                                <ul className="mt-2 space-y-1 text-sm">
                                    {c.evidence.map((e) => (
                                        <li key={e.id}>
                                            <a className="text-indigo-600 hover:text-indigo-800" href={`${base}/commitments/${c.id}/evidence/${e.id}/download`}>
                                                {e.title} ({e.original_name})
                                            </a>
                                            {can.manageEvidence && !c.terminal && c.status !== 'submitted' && (
                                                <button type="button" className={`ml-2 ${dangerButton}`} onClick={() => router.delete(`${base}/commitments/${c.id}/evidence/${e.id}`, { preserveScroll: true })}>
                                                    Remove
                                                </button>
                                            )}
                                        </li>
                                    ))}
                                </ul>
                            )}

                            <div className="mt-3 flex flex-wrap gap-2">
                                {can.update && plan.status === 'draft' && (
                                    <button
                                        type="button"
                                        className={dangerButton}
                                        onClick={() => {
                                            if (window.confirm('Remove this commitment?')) {
                                                router.delete(`${base}/commitments/${c.id}`, { preserveScroll: true });
                                            }
                                        }}
                                    >
                                        Remove
                                    </button>
                                )}
                                {can.submitCommitment && c.status === 'planned' && (
                                    <button type="button" className={linkButton} onClick={() => router.post(`${base}/commitments/${c.id}/start`, {}, { preserveScroll: true })}>
                                        Start
                                    </button>
                                )}
                                {can.manageEvidence && plan.status === 'active' && !c.terminal && c.status !== 'submitted' && (
                                    <form
                                        className="flex flex-wrap items-end gap-2"
                                        onSubmit={(event) => {
                                            event.preventDefault();
                                            const formEl = event.currentTarget;
                                            const fileInput = formEl.querySelector<HTMLInputElement>('input[type=file]');
                                            const file = fileInput?.files?.[0];
                                            if (!file) {
                                                return;
                                            }
                                            router.post(
                                                `${base}/commitments/${c.id}/evidence`,
                                                { title: evidenceTitle[c.id] || file.name, file },
                                                { forceFormData: true, preserveScroll: true, onSuccess: () => setEvidenceTitle((prev) => ({ ...prev, [c.id]: '' })) },
                                            );
                                        }}
                                    >
                                        <input className={inputClass} placeholder="Evidence title" value={evidenceTitle[c.id] ?? ''} onChange={(e) => setEvidenceTitle((prev) => ({ ...prev, [c.id]: e.target.value }))} />
                                        <input type="file" accept={evidence_rules.mimes.map((m) => `.${m}`).join(',')} />
                                        <button type="submit" className={linkButton}>
                                            Upload evidence
                                        </button>
                                    </form>
                                )}
                                {can.submitCommitment && (c.status === 'in_progress' || c.status === 'returned') && (
                                    <div className="flex flex-wrap items-end gap-2">
                                        <input className={inputClass} placeholder="Submission notes" value={submitNotes[c.id] ?? ''} onChange={(e) => setSubmitNotes((prev) => ({ ...prev, [c.id]: e.target.value }))} />
                                        <button type="button" className={primaryButton} onClick={() => router.post(`${base}/commitments/${c.id}/submit`, { notes: submitNotes[c.id] ?? '' }, { preserveScroll: true })}>
                                            Submit
                                        </button>
                                    </div>
                                )}
                                {can.reviewCommitment && c.status === 'submitted' && (
                                    <div className="flex flex-wrap items-end gap-2">
                                        <input className={inputClass} placeholder="Review notes" value={reviewNotes[c.id] ?? ''} onChange={(e) => setReviewNotes((prev) => ({ ...prev, [c.id]: e.target.value }))} />
                                        <button type="button" className={primaryButton} onClick={() => router.post(`${base}/commitments/${c.id}/approve`, { notes: reviewNotes[c.id] ?? '' }, { preserveScroll: true })}>
                                            Approve
                                        </button>
                                        <button type="button" className={linkButton} onClick={() => router.post(`${base}/commitments/${c.id}/return`, { notes: reviewNotes[c.id] ?? '' }, { preserveScroll: true })}>
                                            Return
                                        </button>
                                    </div>
                                )}
                                {can.reviewCommitment && (c.status === 'planned' || c.status === 'in_progress' || c.status === 'returned') && (
                                    <button
                                        type="button"
                                        className={dangerButton}
                                        onClick={() => {
                                            const reason = window.prompt('Variance reason (required)');
                                            if (reason) {
                                                router.post(`${base}/commitments/${c.id}/miss`, { reason }, { preserveScroll: true });
                                            }
                                        }}
                                    >
                                        Mark missed
                                    </button>
                                )}
                            </div>
                        </li>
                    ))}
                </ul>

                {can.update && plan.status === 'draft' && (
                    <form onSubmit={addCommitment} className="mt-6 grid gap-4 border-t border-slate-100 pt-4 sm:grid-cols-2" noValidate>
                        <div className="sm:col-span-2">
                            <Field label="New commitment" htmlFor="commitment_title" error={commitmentForm.errors.title}>
                                <input id="commitment_title" className={inputClass} value={commitmentForm.data.title} onChange={(e) => commitmentForm.setData('title', e.target.value)} />
                            </Field>
                        </div>
                        <Field label="Priority" htmlFor="commitment_priority">
                            <select id="commitment_priority" className={inputClass} value={commitmentForm.data.priority} onChange={(e) => commitmentForm.setData('priority', e.target.value)}>
                                {['low', 'medium', 'high', 'critical'].map((p) => (
                                    <option key={p} value={p}>{humanize(p)}</option>
                                ))}
                            </select>
                        </Field>
                        <Field label="Due date" htmlFor="commitment_due">
                            <input id="commitment_due" type="date" className={inputClass} value={commitmentForm.data.due_date} onChange={(e) => commitmentForm.setData('due_date', e.target.value)} />
                        </Field>
                        <label className="inline-flex items-center gap-2 text-sm text-slate-700 sm:col-span-2">
                            <input type="checkbox" checked={commitmentForm.data.requires_evidence} onChange={(e) => commitmentForm.setData('requires_evidence', e.target.checked)} />
                            Requires evidence
                        </label>
                        <div>
                            <button type="submit" className={primaryButton} disabled={commitmentForm.processing || commitmentForm.data.title.trim() === ''}>
                                Add commitment
                            </button>
                        </div>
                    </form>
                )}
            </Card>

            {can.close && (
                <Card title="Close week" description="Unfinished commitments need a variance reason. Optionally carry them into next week as a new draft.">
                    <form onSubmit={closePlan} className="space-y-4" noValidate>
                        <label className="inline-flex items-center gap-2 text-sm text-slate-700">
                            <input type="checkbox" checked={closeForm.data.carry_forward} onChange={(e) => closeForm.setData('carry_forward', e.target.checked)} />
                            Carry unfinished commitments into next week
                        </label>
                        {unfinished.map((c) => (
                            <Field key={c.id} label={`Variance for: ${c.title}`} htmlFor={`var_${c.id}`} error={closeForm.errors[`variance_reasons.${c.id}` as never]}>
                                <input
                                    id={`var_${c.id}`}
                                    className={inputClass}
                                    value={closeForm.data.variance_reasons[String(c.id)] ?? ''}
                                    onChange={(e) =>
                                        closeForm.setData('variance_reasons', {
                                            ...closeForm.data.variance_reasons,
                                            [String(c.id)]: e.target.value,
                                        })
                                    }
                                />
                            </Field>
                        ))}
                        <button type="submit" className={primaryButton} disabled={closeForm.processing}>
                            Close plan
                        </button>
                    </form>
                </Card>
            )}

            <Card title="Status history">
                <ul className="space-y-2 text-sm">
                    {history.length === 0 && <li className="text-slate-500">No history.</li>}
                    {history.map((entry) => (
                        <li key={entry.id}>
                            <span className="font-medium text-slate-900">{entry.from === null ? `Created as ${entry.to}` : `${entry.from} → ${entry.to}`}</span>
                            <span className="text-slate-500">
                                {' '}
                                · {entry.at ?? ''}
                                {entry.by ? ` · ${entry.by}` : ''}
                            </span>
                            {entry.reason && <span className="block text-slate-600">{entry.reason}</span>}
                        </li>
                    ))}
                </ul>
            </Card>
        </AccessShell>
    );
}
