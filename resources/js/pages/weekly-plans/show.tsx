import { FormEvent, ReactNode, useState } from 'react';
import { Link, router, useForm, usePage } from '@inertiajs/react';
import { ChevronDown, Pencil, Plus } from 'lucide-react';
import AccessShell from '../../components/access/access-shell';
import DetailHeader, { Avatar } from '../../components/common/detail-header';
import { Button } from '../../components/shadcn/button';
import { useTab } from '../../hooks/use-tab';
import { Badge, Card, Field, dangerButton, inputClass, linkButton, primaryButton } from '../../components/access/ui';
import { cn } from '@/lib/utils';
import { humanize, priorityTone } from '../../lib/projects';
import { commitmentStatusTone, planStatusTone } from '../../lib/weekly-plans';
import AuditHistory from '@/components/audit/audit-history';
import ValidationSummary from '@/components/ui/validation-summary';

type Evidence = { id: number; title: string; original_name: string; size: number; uploaded_by: string | null };

type Commitment = {
    id: number;
    title: string;
    description: string | null;
    expected_output: string | null;
    actual_output: string | null;
    actual_completed_date: string | null;
    assignee: string | null;
    assignee_user_id: number | null;
    priority: string;
    due_date: string | null;
    estimated_hours: string | number | null;
    progress_percent: number | null;
    check_in_notes: string | null;
    checked_in_at: string | null;
    task: { id: number; label: string; closed: boolean } | null;
    deliverable: string | null;
    meeting: { id: number; label: string } | null;
    requires_evidence: boolean;
    status: string;
    submission_notes: string | null;
    submitted_at: string | null;
    review_notes: string | null;
    reviewed_at: string | null;
    variance_reason: string | null;
    amendment_note: string | null;
    carried_from_commitment_id: number | null;
    carried_to: { commitment_id: number; plan_id: number; plan_number: string | null } | null;
    task_blocks_approve: boolean;
    task_ready_to_submit: boolean;
    overdue: boolean;
    terminal: boolean;
    evidence: Evidence[];
    responsible_employees: { id: number; name: string }[];
    dependencies: { id: number; commitment_id: number | null; title: string | null; status: string | null }[];
};

export type PageProps = {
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
        capacity_hours_per_assignee: string | number | null;
        status: string;
        status_label: string;
        closed_at: string | null;
        past_due: boolean;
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
        estimated_hours: number | null;
        capacity_hours_per_assignee: number | null;
        over_capacity: boolean;
        assignee_load: { assignee_user_id: number | null; name: string; hours: number; over: boolean }[];
    };
    commitments: Commitment[];
    pull_options: {
        tasks: { id: number; label: string; due_date: string | null; estimated_hours: string | number | null }[];
        deliverables: { id: number; label: string; due_date: string | null }[];
        action_items: { id: number; label: string; due_date: string | null }[];
    };
    history: { id: number; from: string | null; to: string; reason: string | null; by: string | null; at: string | null }[];
    evidence_rules: {
        max_kb: number;
        mimes: string[];
        require_submission_notes: boolean;
        require_evidence_acknowledged_on_approve: boolean;
    };
    features: { check_in: boolean; mid_week_amendments: boolean };
    can: {
        update: boolean;
        amendCommitments: boolean;
        submitPlan: boolean;
        approvePlan: boolean;
        returnPlan: boolean;
        close: boolean;
        cancel: boolean;
        submitCommitment: boolean;
        reviewCommitment: boolean;
        manageEvidence: boolean;
        manageDependencies: boolean;
    };
};

const compactInput = `${inputClass} !h-9`;
const subtleButton =
    'inline-flex h-9 items-center justify-center gap-1.5 rounded-lg border border-border bg-card px-3 text-sm font-medium text-foreground transition-colors hover:bg-muted disabled:cursor-not-allowed disabled:opacity-60';

type Can = PageProps['can'];
type PlanInfo = PageProps['plan'];

function Detail({ label, children }: { label: string; children: ReactNode }) {
    return (
        <div>
            <dt className="text-xs font-medium uppercase tracking-wide text-muted-foreground">{label}</dt>
            <dd className="mt-1 text-sm text-foreground">{children || <span className="text-muted-foreground">Not set</span>}</dd>
        </div>
    );
}

function Stat({ label, value, tone }: { label: string; value: ReactNode; tone?: 'red' | 'amber' | 'green' }) {
    return (
        <div className="rounded-xl border border-border bg-card px-4 py-3">
            <div
                className={cn(
                    'text-2xl font-bold tabular-nums text-foreground',
                    tone === 'red' && 'text-red-700',
                    tone === 'amber' && 'text-brand-amber-ink',
                    tone === 'green' && 'text-emerald-700',
                )}
            >
                {value}
            </div>
            <div className="mt-0.5 text-xs font-medium text-muted-foreground">{label}</div>
        </div>
    );
}

function Panel({ title, children }: { title: string; children: ReactNode }) {
    return (
        <div>
            <p className="mb-2 text-xs font-semibold uppercase tracking-wide text-muted-foreground">{title}</p>
            {children}
        </div>
    );
}

function PullGroup({ title, items, selected, onToggle }: { title: string; items: { id: number; label: string; due_date?: string | null }[]; selected: number[]; onToggle: (id: number) => void }) {
    if (items.length === 0) {
        return null;
    }

    return (
        <Panel title={title}>
            <ul className="divide-y divide-border rounded-lg border border-border bg-card">
                {items.map((item) => (
                    <li key={item.id}>
                        <label className="flex cursor-pointer items-center gap-3 px-3 py-2.5 text-sm hover:bg-muted/50">
                            <input type="checkbox" checked={selected.includes(item.id)} onChange={() => onToggle(item.id)} />
                            <span className="min-w-0 flex-1 truncate text-foreground">{item.label}</span>
                            {item.due_date && <span className="shrink-0 text-xs text-muted-foreground">due {item.due_date}</span>}
                        </label>
                    </li>
                ))}
            </ul>
        </Panel>
    );
}

type RowProps = {
    c: Commitment;
    base: string;
    plan: PlanInfo;
    can: Can;
    features: PageProps['features'];
    evidenceRules: PageProps['evidence_rules'];
    siblings: Commitment[];
};

function CommitmentRow({ c, base, plan, can, features, evidenceRules, siblings }: RowProps) {
    const [open, setOpen] = useState(false);
    const [percent, setPercent] = useState(c.progress_percent === null ? '' : String(c.progress_percent));
    const [checkNote, setCheckNote] = useState('');
    const [actualOutput, setActualOutput] = useState(c.actual_output ?? '');
    const [actualDate, setActualDate] = useState(c.actual_completed_date ?? '');
    const [submitNotes, setSubmitNotes] = useState('');
    const [reviewNotes, setReviewNotes] = useState('');
    const [ack, setAck] = useState(false);
    const [missReason, setMissReason] = useState('');
    const [evidenceTitle, setEvidenceTitle] = useState('');
    const [file, setFile] = useState<File | null>(null);
    const [busy, setBusy] = useState(false);

    const post = (path: string, data: Record<string, unknown> = {}, after?: () => void) =>
        router.post(`${base}/commitments/${c.id}/${path}`, data as never, {
            preserveScroll: true,
            onStart: () => setBusy(true),
            onFinish: () => setBusy(false),
            onSuccess: after,
        });

    const active = plan.status === 'active';
    const open_states = c.status === 'planned' || c.status === 'in_progress' || c.status === 'returned';
    const canWork = can.submitCommitment && !c.terminal;
    const showProgress = features.check_in && can.submitCommitment && open_states;
    const showActual = canWork && active;
    const showEvidence = can.manageEvidence && active && !c.terminal && c.status !== 'submitted';
    const showSubmit = can.submitCommitment && (c.status === 'in_progress' || c.status === 'returned');
    const showReview = can.reviewCommitment && c.status === 'submitted';
    const showMiss = can.reviewCommitment && open_states;
    const showDeps = can.manageDependencies && plan.status === 'draft' && siblings.length > 1;
    const showRemove = can.update && plan.status === 'draft';
    const hasPanel = showProgress || showActual || showEvidence || showSubmit || showReview || showMiss || showDeps || showRemove;

    const responsible = c.responsible_employees.map((e) => e.name).join(', ') || c.assignee || 'Unassigned';
    const notes = [
        c.amendment_note && `Amendment: ${c.amendment_note}`,
        c.check_in_notes && `Check-in: ${c.check_in_notes}`,
        c.submission_notes && `Submission: ${c.submission_notes}`,
        c.review_notes && `Review: ${c.review_notes}`,
    ].filter(Boolean) as string[];

    return (
        <li className="rounded-xl border border-border bg-card">
            <div className="flex flex-wrap items-start gap-3 p-4">
                <div className="min-w-0 flex-1">
                    <div className="flex flex-wrap items-center gap-2">
                        <span className="font-semibold text-foreground">{c.title}</span>
                        <Badge tone={commitmentStatusTone(c.status)}>{humanize(c.status)}</Badge>
                        {c.priority !== 'medium' && <Badge tone={priorityTone(c.priority)}>{humanize(c.priority)}</Badge>}
                        {c.overdue && <Badge tone="red">Overdue</Badge>}
                        {c.carried_from_commitment_id && <Badge tone="slate">Carried in</Badge>}
                        {c.task_ready_to_submit && <Badge tone="green">Task closed</Badge>}
                        {c.task_blocks_approve && <Badge tone="amber">Task still open</Badge>}
                    </div>
                    <p className="mt-1 text-sm text-muted-foreground">
                        {responsible}
                        {c.due_date ? ` · due ${c.due_date}` : ''}
                        {c.estimated_hours !== null ? ` · ${c.estimated_hours}h` : ''}
                        {c.task && (
                            <>
                                {' · '}
                                <Link href={`/tasks/${c.task.id}`} className={linkButton}>
                                    {c.task.label}
                                </Link>
                            </>
                        )}
                        {c.deliverable ? ` · ${c.deliverable}` : ''}
                        {c.meeting && (
                            <>
                                {' · '}
                                <Link href={`/meetings/${c.meeting.id}`} className={linkButton}>
                                    {c.meeting.label}
                                </Link>
                            </>
                        )}
                    </p>
                    {c.progress_percent !== null && c.progress_percent > 0 && !c.terminal && (
                        <div className="mt-2 flex items-center gap-2">
                            <div className="h-1.5 w-40 overflow-hidden rounded-full bg-muted">
                                <div className="h-full rounded-full bg-primary" style={{ width: `${Math.min(100, c.progress_percent)}%` }} />
                            </div>
                            <span className="text-xs tabular-nums text-muted-foreground">{c.progress_percent}%</span>
                        </div>
                    )}
                </div>
                <div className="flex shrink-0 items-center gap-2">
                    {can.submitCommitment && c.status === 'planned' && (
                        <button type="button" className={subtleButton} disabled={busy} onClick={() => post('start')}>
                            Start
                        </button>
                    )}
                    {hasPanel && (
                        <button type="button" className={subtleButton} aria-expanded={open} onClick={() => setOpen((v) => !v)}>
                            Manage
                            <ChevronDown className={cn('size-4 transition-transform', open && 'rotate-180')} />
                        </button>
                    )}
                </div>
            </div>

            {(c.expected_output || c.actual_output || c.variance_reason || c.dependencies.length > 0 || notes.length > 0 || c.evidence.length > 0) && (
                <div className="space-y-1 border-t border-border px-4 py-3 text-sm">
                    {c.expected_output && (
                        <p className="text-foreground">
                            <span className="text-muted-foreground">Expected:</span> {c.expected_output}
                        </p>
                    )}
                    {c.actual_output && (
                        <p className="text-emerald-800">
                            <span className="text-muted-foreground">Actual:</span> {c.actual_output}
                            {c.actual_completed_date ? ` (${c.actual_completed_date})` : ''}
                        </p>
                    )}
                    {c.dependencies.length > 0 && (
                        <p className="text-brand-amber-ink">
                            Depends on: {c.dependencies.map((d) => `${d.title ?? 'Commitment'} (${humanize(d.status ?? 'unknown')})`).join(', ')}
                        </p>
                    )}
                    {notes.map((note) => (
                        <p key={note} className="text-muted-foreground">
                            {note}
                        </p>
                    ))}
                    {c.variance_reason && (
                        <p className="text-brand-amber-ink">
                            Variance: {c.variance_reason}
                            {c.carried_to && (
                                <>
                                    {' · continued as '}
                                    <Link href={`/weekly-plans/${c.carried_to.plan_id}`} className={linkButton}>
                                        {c.carried_to.plan_number ?? `plan #${c.carried_to.plan_id}`}
                                    </Link>
                                </>
                            )}
                        </p>
                    )}
                    {c.evidence.length > 0 && (
                        <ul className="flex flex-wrap gap-x-4 gap-y-1">
                            {c.evidence.map((e) => (
                                <li key={e.id} className="inline-flex items-center gap-2">
                                    <a className={linkButton} href={`${base}/commitments/${c.id}/evidence/${e.id}/download`}>
                                        {e.title}
                                    </a>
                                    {showEvidence && (
                                        <button type="button" className={dangerButton} onClick={() => router.delete(`${base}/commitments/${c.id}/evidence/${e.id}`, { preserveScroll: true })}>
                                            Remove
                                        </button>
                                    )}
                                </li>
                            ))}
                        </ul>
                    )}
                </div>
            )}

            {open && hasPanel && (
                <div className="space-y-5 border-t border-border bg-muted/30 p-4">
                    {showProgress && (
                        <Panel title="Progress check-in">
                            <div className="flex flex-wrap items-center gap-2">
                                <input className={`${compactInput} !w-24`} type="number" min={0} max={100} placeholder="%" value={percent} onChange={(e) => setPercent(e.target.value)} />
                                <input className={`${compactInput} min-w-48 flex-1`} placeholder="What changed? (optional)" value={checkNote} onChange={(e) => setCheckNote(e.target.value)} />
                                <button type="button" className={subtleButton} disabled={busy || percent === ''} onClick={() => post('check-in', { progress_percent: Number(percent), notes: checkNote }, () => setCheckNote(''))}>
                                    Save check-in
                                </button>
                            </div>
                        </Panel>
                    )}

                    {showActual && (
                        <Panel title="Actual result">
                            <div className="flex flex-wrap items-center gap-2">
                                <input className={`${compactInput} min-w-48 flex-1`} placeholder="What was actually delivered?" value={actualOutput} onChange={(e) => setActualOutput(e.target.value)} />
                                <input className={`${compactInput} !w-44`} type="date" value={actualDate} onChange={(e) => setActualDate(e.target.value)} />
                                <button type="button" className={subtleButton} disabled={busy} onClick={() => post('actual', { actual_output: actualOutput, actual_completed_date: actualDate })}>
                                    Save result
                                </button>
                            </div>
                        </Panel>
                    )}

                    {showEvidence && (
                        <Panel title="Evidence">
                            <div className="flex flex-wrap items-center gap-2">
                                <input className={`${compactInput} !w-56`} placeholder="Title (optional)" value={evidenceTitle} onChange={(e) => setEvidenceTitle(e.target.value)} />
                                <input type="file" className="text-sm" accept={evidenceRules.mimes.map((m) => `.${m}`).join(',')} onChange={(e) => setFile(e.target.files?.[0] ?? null)} />
                                <button
                                    type="button"
                                    className={subtleButton}
                                    disabled={busy || !file}
                                    onClick={() => {
                                        if (!file) {
                                            return;
                                        }
                                        router.post(
                                            `${base}/commitments/${c.id}/evidence`,
                                            { title: evidenceTitle || file.name, file },
                                            { forceFormData: true, preserveScroll: true, onSuccess: () => { setEvidenceTitle(''); setFile(null); } },
                                        );
                                    }}
                                >
                                    Upload
                                </button>
                            </div>
                            <p className="mt-1.5 text-xs text-muted-foreground">
                                {evidenceRules.mimes.join(', ')} · up to {Math.round(evidenceRules.max_kb / 1024)} MB
                            </p>
                        </Panel>
                    )}

                    {showSubmit && (
                        <Panel title="Submit for review">
                            <div className="flex flex-wrap items-center gap-2">
                                <input className={`${compactInput} min-w-48 flex-1`} placeholder={evidenceRules.require_submission_notes ? 'Submission notes (required)' : 'Submission notes (optional)'} value={submitNotes} onChange={(e) => setSubmitNotes(e.target.value)} />
                                <button type="button" className={primaryButton} disabled={busy || (evidenceRules.require_submission_notes && submitNotes.trim() === '')} onClick={() => post('submit', { notes: submitNotes })}>
                                    Submit
                                </button>
                            </div>
                        </Panel>
                    )}

                    {showReview && (
                        <Panel title="Review">
                            <div className="flex flex-wrap items-center gap-2">
                                <input className={`${compactInput} min-w-48 flex-1`} placeholder="Review notes (required to return)" value={reviewNotes} onChange={(e) => setReviewNotes(e.target.value)} />
                                {(c.requires_evidence || c.evidence.length > 0) && evidenceRules.require_evidence_acknowledged_on_approve && (
                                    <label className="inline-flex items-center gap-2 text-sm text-foreground">
                                        <input type="checkbox" checked={ack} onChange={(e) => setAck(e.target.checked)} />
                                        Evidence reviewed
                                    </label>
                                )}
                                <button type="button" className={primaryButton} disabled={busy || c.task_blocks_approve} title={c.task_blocks_approve ? 'Linked task is still open' : undefined} onClick={() => post('approve', { notes: reviewNotes, evidence_acknowledged: ack })}>
                                    Approve
                                </button>
                                <button type="button" className={subtleButton} disabled={busy || reviewNotes.trim() === ''} onClick={() => post('return', { notes: reviewNotes })}>
                                    Return
                                </button>
                            </div>
                        </Panel>
                    )}

                    {showDeps && (
                        <Panel title="Dependencies">
                            <div className="flex flex-wrap items-center gap-2">
                                <select
                                    className={`${compactInput} !w-64`}
                                    value=""
                                    onChange={(e) => {
                                        if (e.target.value) {
                                            router.post(`${base}/commitments/${c.id}/dependencies`, { depends_on_commitment_id: e.target.value }, { preserveScroll: true });
                                        }
                                    }}
                                >
                                    <option value="">Add dependency…</option>
                                    {siblings
                                        .filter((s) => s.id !== c.id && !c.dependencies.some((d) => d.commitment_id === s.id))
                                        .map((s) => (
                                            <option key={s.id} value={s.id}>
                                                {s.title}
                                            </option>
                                        ))}
                                </select>
                                {c.dependencies.map((d) => (
                                    <button key={d.id} type="button" className={dangerButton} onClick={() => router.delete(`${base}/commitments/${c.id}/dependencies/${d.id}`, { preserveScroll: true })}>
                                        Remove “{d.title ?? 'dependency'}”
                                    </button>
                                ))}
                            </div>
                        </Panel>
                    )}

                    {(showMiss || showRemove) && (
                        <div className="flex flex-wrap items-center justify-between gap-3 border-t border-border pt-4">
                            {showMiss ? (
                                <div className="flex flex-wrap items-center gap-2">
                                    <input className={`${compactInput} !w-72`} placeholder="Variance reason" value={missReason} onChange={(e) => setMissReason(e.target.value)} />
                                    <button type="button" className={cn(subtleButton, 'text-destructive')} disabled={busy || missReason.trim() === ''} onClick={() => post('miss', { reason: missReason })}>
                                        Mark missed
                                    </button>
                                </div>
                            ) : (
                                <span />
                            )}
                            {showRemove && (
                                <button
                                    type="button"
                                    className={dangerButton}
                                    onClick={() => {
                                        if (window.confirm('Remove this commitment?')) {
                                            router.delete(`${base}/commitments/${c.id}`, { preserveScroll: true });
                                        }
                                    }}
                                >
                                    Remove commitment
                                </button>
                            )}
                        </div>
                    )}
                </div>
            )}
        </li>
    );
}

export default function WeeklyPlanShow() {
    const { plan, metrics, commitments, pull_options, history, evidence_rules, features, can } = usePage<PageProps>().props;
    const base = `/weekly-plans/${plan.id}`;
    const [tab, setTab] = useTab(['overview', 'commitments', 'activity']);
    const unfinished = commitments.filter((c) => !c.terminal && c.status !== 'cancelled');

    const [showAdd, setShowAdd] = useState(false);
    const [showPull, setShowPull] = useState(false);
    const [reason, setReason] = useState('');
    const [workflowBusy, setWorkflowBusy] = useState(false);

    const commitmentForm = useForm({
        title: '',
        description: '',
        expected_output: '',
        assignee_user_id: '',
        priority: 'medium',
        due_date: plan.period_end ?? '',
        estimated_hours: '',
        task_id: '',
        project_deliverable_id: '',
        meeting_id: '',
        requires_evidence: false as boolean,
        amendment_note: '',
    });

    const closeForm = useForm<{ carry_forward: boolean; variance_reasons: Record<string, string> }>({
        carry_forward: true,
        variance_reasons: Object.fromEntries(unfinished.map((c) => [String(c.id), ''])),
    });

    const pullForm = useForm<{ task_ids: number[]; deliverable_ids: number[]; action_item_ids: number[] }>({
        task_ids: [],
        deliverable_ids: [],
        action_item_ids: [],
    });

    const pullTotal = pull_options.tasks.length + pull_options.deliverables.length + pull_options.action_items.length;
    const pullSelected = pullForm.data.task_ids.length + pullForm.data.deliverable_ids.length + pullForm.data.action_item_ids.length;

    function workflow(path: 'submit' | 'approve' | 'return' | 'cancel', data: Record<string, unknown> = {}) {
        router.post(`${base}/${path}`, data as never, {
            preserveScroll: true,
            onStart: () => setWorkflowBusy(true),
            onFinish: () => setWorkflowBusy(false),
            onSuccess: () => setReason(''),
        });
    }

    function addCommitment(event: FormEvent<HTMLFormElement>) {
        event.preventDefault();
        commitmentForm.transform((data) => ({
            ...data,
            expected_output: data.expected_output.trim() !== '' ? data.expected_output : data.title,
            assignee_user_id: data.assignee_user_id || null,
            estimated_hours: data.estimated_hours === '' ? null : data.estimated_hours,
            task_id: data.task_id || null,
            project_deliverable_id: data.project_deliverable_id || null,
            meeting_id: data.meeting_id || null,
        }));
        commitmentForm.post(`${base}/commitments`, {
            preserveScroll: true,
            onSuccess: () => {
                commitmentForm.reset('title', 'description', 'expected_output', 'task_id', 'project_deliverable_id', 'meeting_id', 'estimated_hours', 'amendment_note');
                setShowAdd(false);
            },
        });
    }

    function closePlan(event: FormEvent<HTMLFormElement>) {
        event.preventDefault();
        closeForm.post(`${base}/close`, { preserveScroll: true });
    }

    function pull(event: FormEvent<HTMLFormElement>) {
        event.preventDefault();
        pullForm.post(`${base}/pull`, {
            preserveScroll: true,
            onSuccess: () => {
                pullForm.reset();
                setShowPull(false);
            },
        });
    }

    function togglePull(field: 'task_ids' | 'deliverable_ids' | 'action_item_ids', id: number) {
        const current = pullForm.data[field];
        pullForm.setData(field, current.includes(id) ? current.filter((x) => x !== id) : [...current, id]);
    }

    const hasWorkflow = can.submitPlan || can.approvePlan || can.returnPlan || can.cancel;

    return (
        <AccessShell title={plan.title || plan.plan_number} hideHeader>
            <DetailHeader
                breadcrumbs={[
                    { label: 'Operations' },
                    { label: 'Weekly Planning', href: '/weekly-plans' },
                    ...(plan.project ? [{ label: plan.project.label, href: `/projects/${plan.project.id}` }] : []),
                    { label: plan.plan_number },
                ]}
                avatar={plan.title || plan.plan_number}
                title={plan.title || plan.plan_number}
                badges={
                    <>
                        <Badge tone={planStatusTone(plan.status)}>{plan.status_label}</Badge>
                        {plan.past_due && <Badge tone="red">Week ended — close needed</Badge>}
                        {metrics.over_capacity && <Badge tone="amber">Over capacity</Badge>}
                    </>
                }
                meta={
                    <>
                        <span className="font-mono text-xs">{plan.plan_number}</span>
                        {' · '}
                        {plan.period_start} to {plan.period_end}
                        {(plan.project?.label ?? plan.unit) && <> · {plan.project?.label ?? plan.unit}</>}
                        {metrics.total > 0 && <> · {metrics.approved} of {metrics.total} approved</>}
                    </>
                }
                actions={
                    <>
                        {plan.owner && (
                            <span className="inline-flex items-center gap-2 text-sm text-muted-foreground">
                                <Avatar name={plan.owner} /> {plan.owner}
                            </span>
                        )}
                        {can.update && (
                            <Button variant="outline" asChild>
                                <Link href={`${base}/edit`}>
                                    <Pencil /> Edit
                                </Link>
                            </Button>
                        )}
                    </>
                }
                tabs={[
                    { key: 'overview', label: 'Overview' },
                    { key: 'commitments', label: 'Commitments', count: commitments.length },
                    { key: 'activity', label: 'Activity' },
                ]}
                activeTab={tab}
                onTabChange={setTab}
            />

            {tab === 'overview' && (
                <>
                    <div className="grid grid-cols-2 gap-3 sm:grid-cols-4 lg:grid-cols-6">
                        <Stat label="Planned" value={metrics.planned} />
                        <Stat label="Submitted" value={metrics.submitted} />
                        <Stat label="Approved" value={metrics.approved} tone="green" />
                        <Stat label="Returned" value={metrics.returned} tone={metrics.returned > 0 ? 'amber' : undefined} />
                        <Stat label="Overdue" value={metrics.overdue} tone={metrics.overdue > 0 ? 'red' : undefined} />
                        <Stat label="Missed" value={metrics.missed} tone={metrics.missed > 0 ? 'red' : undefined} />
                    </div>

                    <Card title="Details">
                        <dl className="grid gap-4 sm:grid-cols-3">
                            <Detail label="Period">
                                {plan.period_start} → {plan.period_end}
                            </Detail>
                            <Detail label="Scope">{plan.project?.label ?? plan.unit}</Detail>
                            <Detail label="Owner">{plan.owner}</Detail>
                            <Detail label="Reviewer">{plan.reviewer}</Detail>
                            <Detail label="Estimated hours">{metrics.estimated_hours ?? '—'}</Detail>
                            <Detail label="Capacity / assignee">{plan.capacity_hours_per_assignee ?? 'No limit'}</Detail>
                            <div className="sm:col-span-3">
                                <Detail label="Notes">{plan.notes}</Detail>
                            </div>
                        </dl>
                        {metrics.assignee_load.length > 0 && (
                            <ul className="mt-5 flex flex-wrap gap-2 border-t border-border pt-4 text-xs">
                                {metrics.assignee_load.map((row) => (
                                    <li key={`${row.assignee_user_id}-${row.name}`} className={cn('rounded-full px-2.5 py-1', row.over ? 'bg-brand-amber-soft font-medium text-brand-amber-ink' : 'bg-muted text-muted-foreground')}>
                                        {row.name}: {row.hours}h{row.over ? ' · over capacity' : ''}
                                    </li>
                                ))}
                            </ul>
                        )}
                    </Card>

                    {hasWorkflow && (
                        <Card title="Plan workflow">
                            <div className="flex flex-wrap items-center gap-3">
                                {can.submitPlan && (
                                    <button
                                        type="button"
                                        className={primaryButton}
                                        disabled={workflowBusy}
                                        onClick={() => {
                                            if (metrics.over_capacity && !window.confirm("One or more assignees are over this plan's capacity. Submit anyway?")) {
                                                return;
                                            }
                                            workflow('submit');
                                        }}
                                    >
                                        Submit for approval
                                    </button>
                                )}
                                {can.approvePlan && (
                                    <button type="button" className={primaryButton} disabled={workflowBusy} onClick={() => workflow('approve')}>
                                        Approve plan
                                    </button>
                                )}
                                {(can.returnPlan || can.cancel) && (
                                    <>
                                        <input className={`${compactInput} !w-72`} placeholder="Reason" value={reason} onChange={(e) => setReason(e.target.value)} />
                                        {can.returnPlan && (
                                            <button type="button" className={subtleButton} disabled={workflowBusy} onClick={() => workflow('return', { reason })}>
                                                Return to draft
                                            </button>
                                        )}
                                        {can.cancel && (
                                            <button type="button" className={cn(subtleButton, 'text-destructive')} disabled={workflowBusy || reason.trim() === ''} title={reason.trim() === '' ? 'A reason is required to cancel' : undefined} onClick={() => workflow('cancel', { reason })}>
                                                Cancel plan
                                            </button>
                                        )}
                                    </>
                                )}
                            </div>
                        </Card>
                    )}

                    {can.close && (
                        <Card title="Close week" description="Unfinished commitments stay marked missed on this week. Each needs a variance reason; carrying forward drafts next week's plan and links back here.">
                            <form onSubmit={closePlan} className="space-y-4" noValidate>
                                {unfinished.length === 0 ? (
                                    <p className="text-sm text-muted-foreground">Everything is finished. Nothing to carry forward.</p>
                                ) : (
                                    <ul className="divide-y divide-border rounded-lg border border-border">
                                        {unfinished.map((c) => (
                                            <li key={c.id} className="grid gap-2 p-3 sm:grid-cols-[minmax(0,16rem)_1fr] sm:items-center">
                                                <label htmlFor={`var_${c.id}`} className="truncate text-sm font-medium text-foreground">
                                                    {c.title}
                                                </label>
                                                <div>
                                                    <input
                                                        id={`var_${c.id}`}
                                                        className={compactInput}
                                                        placeholder="Why wasn't this completed?"
                                                        value={closeForm.data.variance_reasons[String(c.id)] ?? ''}
                                                        onChange={(e) => closeForm.setData('variance_reasons', { ...closeForm.data.variance_reasons, [String(c.id)]: e.target.value })}
                                                    />
                                                    {closeForm.errors[`variance_reasons.${c.id}` as never] && (
                                                        <p role="alert" className="mt-1 text-sm text-destructive">
                                                            {closeForm.errors[`variance_reasons.${c.id}` as never]}
                                                        </p>
                                                    )}
                                                </div>
                                            </li>
                                        ))}
                                    </ul>
                                )}
                                <div className="flex flex-wrap items-center justify-between gap-3">
                                    {unfinished.length > 0 ? (
                                        <label className="inline-flex items-center gap-2 text-sm text-foreground">
                                            <input type="checkbox" checked={closeForm.data.carry_forward} onChange={(e) => closeForm.setData('carry_forward', e.target.checked)} />
                                            Carry unfinished into next week
                                        </label>
                                    ) : (
                                        <span />
                                    )}
                                    <button type="submit" className={primaryButton} disabled={closeForm.processing}>
                                        Close plan
                                    </button>
                                </div>
                            </form>
                        </Card>
                    )}
                </>
            )}

            {tab === 'commitments' && (
                <Card>
                    <div className="mb-4 flex flex-wrap items-center justify-between gap-3">
                        <h2 className="text-base font-bold tracking-tight text-foreground">Commitments</h2>
                        {can.amendCommitments && (
                            <div className="flex flex-wrap items-center gap-2">
                                {pullTotal > 0 && (
                                    <button type="button" className={subtleButton} aria-expanded={showPull} onClick={() => { setShowPull((v) => !v); setShowAdd(false); }}>
                                        Pull from work
                                        <span className="rounded-full bg-muted px-1.5 text-xs text-muted-foreground">{pullTotal}</span>
                                    </button>
                                )}
                                <button type="button" className={primaryButton} aria-expanded={showAdd} onClick={() => { setShowAdd((v) => !v); setShowPull(false); }}>
                                    <Plus className="mr-1 size-4" />
                                    {plan.status === 'active' ? 'Add mid-week' : 'Add commitment'}
                                </button>
                            </div>
                        )}
                    </div>

                    {can.amendCommitments && showPull && pullTotal > 0 && (
                        <form onSubmit={pull} className="mb-5 space-y-4 rounded-xl border border-border bg-muted/30 p-4" noValidate>
                            <p className="text-sm text-muted-foreground">Pick open work in this scope to turn into commitments.</p>
                            <PullGroup title="Open tasks" items={pull_options.tasks} selected={pullForm.data.task_ids} onToggle={(id) => togglePull('task_ids', id)} />
                            <PullGroup title="Open deliverables" items={pull_options.deliverables} selected={pullForm.data.deliverable_ids} onToggle={(id) => togglePull('deliverable_ids', id)} />
                            <PullGroup title="Meeting action items" items={pull_options.action_items} selected={pullForm.data.action_item_ids} onToggle={(id) => togglePull('action_item_ids', id)} />
                            <div className="flex items-center gap-3">
                                <button type="submit" className={primaryButton} disabled={pullForm.processing || pullSelected === 0}>
                                    Add {pullSelected > 0 ? pullSelected : ''} selected
                                </button>
                                <button type="button" className={linkButton} onClick={() => setShowPull(false)}>
                                    Cancel
                                </button>
                            </div>
                        </form>
                    )}

                    {can.amendCommitments && showAdd && (
                        <form onSubmit={addCommitment} className="mb-5 grid gap-4 rounded-xl border border-border bg-muted/30 p-4 sm:grid-cols-3" noValidate>
                            <div className="sm:col-span-3">
                                <ValidationSummary errors={commitmentForm.errors} />
                            </div>
                            <div className="sm:col-span-3">
                                <Field label="What will be delivered?" htmlFor="commitment_title" error={commitmentForm.errors.title}>
                                    <input id="commitment_title" autoFocus className={inputClass} value={commitmentForm.data.title} onChange={(e) => commitmentForm.setData('title', e.target.value)} />
                                </Field>
                            </div>
                            <Field label="Priority" htmlFor="commitment_priority">
                                <select id="commitment_priority" className={inputClass} value={commitmentForm.data.priority} onChange={(e) => commitmentForm.setData('priority', e.target.value)}>
                                    {['low', 'medium', 'high', 'critical'].map((p) => (
                                        <option key={p} value={p}>
                                            {humanize(p)}
                                        </option>
                                    ))}
                                </select>
                            </Field>
                            <Field label="Due date" htmlFor="commitment_due">
                                <input id="commitment_due" type="date" className={inputClass} value={commitmentForm.data.due_date} onChange={(e) => commitmentForm.setData('due_date', e.target.value)} />
                            </Field>
                            <Field label="Estimated hours" htmlFor="commitment_hours" error={commitmentForm.errors.estimated_hours}>
                                <input id="commitment_hours" type="number" min="0" step="0.5" className={inputClass} value={commitmentForm.data.estimated_hours} onChange={(e) => commitmentForm.setData('estimated_hours', e.target.value)} />
                            </Field>
                            {plan.status === 'active' && features.mid_week_amendments && (
                                <div className="sm:col-span-3">
                                    <Field label="Why is this being added mid-week?" htmlFor="amendment_note" error={commitmentForm.errors.amendment_note}>
                                        <input id="amendment_note" className={inputClass} value={commitmentForm.data.amendment_note} onChange={(e) => commitmentForm.setData('amendment_note', e.target.value)} />
                                    </Field>
                                </div>
                            )}
                            <div className="flex flex-wrap items-center justify-between gap-3 sm:col-span-3">
                                <label className="inline-flex items-center gap-2 text-sm text-foreground">
                                    <input type="checkbox" checked={commitmentForm.data.requires_evidence} onChange={(e) => commitmentForm.setData('requires_evidence', e.target.checked)} />
                                    Requires evidence
                                </label>
                                <div className="flex items-center gap-3">
                                    <button type="button" className={linkButton} onClick={() => setShowAdd(false)}>
                                        Cancel
                                    </button>
                                    <button type="submit" className={primaryButton} disabled={commitmentForm.processing || commitmentForm.data.title.trim() === ''}>
                                        Add commitment
                                    </button>
                                </div>
                            </div>
                        </form>
                    )}

                    {commitments.length === 0 ? (
                        <p className="rounded-xl border border-dashed border-border p-8 text-center text-sm text-muted-foreground">No commitments yet.</p>
                    ) : (
                        <ul className="space-y-3">
                            {commitments.map((c) => (
                                <CommitmentRow key={c.id} c={c} base={base} plan={plan} can={can} features={features} evidenceRules={evidence_rules} siblings={commitments} />
                            ))}
                        </ul>
                    )}
                </Card>
            )}

            {tab === 'activity' && (
                <>
                    <Card title="Status history">
                        {history.length === 0 ? (
                            <p className="text-sm text-muted-foreground">No history yet.</p>
                        ) : (
                            <ol className="space-y-3 border-l border-border pl-4">
                                {history.map((entry) => (
                                    <li key={entry.id} className="text-sm">
                                        <span className="font-medium text-foreground">{entry.from === null ? `Created as ${humanize(entry.to)}` : `${humanize(entry.from)} → ${humanize(entry.to)}`}</span>
                                        <span className="text-muted-foreground">
                                            {' '}
                                            · {entry.at ?? ''}
                                            {entry.by ? ` · ${entry.by}` : ''}
                                        </span>
                                        {entry.reason && <span className="block text-muted-foreground">{entry.reason}</span>}
                                    </li>
                                ))}
                            </ol>
                        )}
                    </Card>
                    <AuditHistory type="weekly_plan" id={plan.id} />
                </>
            )}
        </AccessShell>
    );
}
