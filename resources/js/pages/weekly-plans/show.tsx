import { FormEvent, ReactNode, useState } from 'react';
import { Link, router, useForm, usePage } from '@inertiajs/react';
import { Pencil } from 'lucide-react';
import AccessShell from '../../components/access/access-shell';
import DetailHeader, { Avatar } from '../../components/common/detail-header';
import { Button } from '../../components/shadcn/button';
import { useTab } from '../../hooks/use-tab';
import { Badge, Card, Field, dangerButton, inputClass, linkButton, primaryButton } from '../../components/access/ui';
import { humanize, priorityTone } from '../../lib/projects';
import { commitmentStatusTone, planStatusTone } from '../../lib/weekly-plans';
import AuditHistory from '@/components/audit/audit-history';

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

function Detail({ label, children }: { label: string; children: ReactNode }) {
    return (
        <div>
            <dt className="text-xs font-medium uppercase tracking-wide text-slate-500">{label}</dt>
            <dd className="mt-1 text-sm text-slate-900">{children || <span className="text-slate-400">Not set</span>}</dd>
        </div>
    );
}

export default function WeeklyPlanShow() {
    const { plan, metrics, commitments, pull_options, history, evidence_rules, features, can } = usePage<PageProps>().props;
    const base = `/weekly-plans/${plan.id}`;
    const [tab, setTab] = useTab(['overview', 'commitments', 'activity']);
    const unfinished = commitments.filter((c) => !c.terminal && c.status !== 'cancelled');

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

    const [returnReason, setReturnReason] = useState('');
    const [cancelReason, setCancelReason] = useState('');
    const [reviewNotes, setReviewNotes] = useState<Record<number, string>>({});
    const [submitNotes, setSubmitNotes] = useState<Record<number, string>>({});
    const [evidenceAck, setEvidenceAck] = useState<Record<number, boolean>>({});
    const [evidenceTitle, setEvidenceTitle] = useState<Record<number, string>>({});
    const [checkInPercent, setCheckInPercent] = useState<Record<number, string>>({});
    const [checkInNotes, setCheckInNotes] = useState<Record<number, string>>({});
    const [actualOutput, setActualOutput] = useState<Record<number, string>>({});
    const [actualDate, setActualDate] = useState<Record<number, string>>({});

    function addCommitment(event: FormEvent<HTMLFormElement>) {
        event.preventDefault();
        commitmentForm.post(`${base}/commitments`, {
            preserveScroll: true,
            onSuccess: () => commitmentForm.reset('title', 'description', 'expected_output', 'task_id', 'project_deliverable_id', 'meeting_id', 'estimated_hours', 'amendment_note'),
        });
    }

    function closePlan(event: FormEvent<HTMLFormElement>) {
        event.preventDefault();
        closeForm.post(`${base}/close`, { preserveScroll: true });
    }

    function pull(event: FormEvent<HTMLFormElement>) {
        event.preventDefault();
        pullForm.post(`${base}/pull`, { preserveScroll: true, onSuccess: () => pullForm.reset() });
    }

    function togglePull(field: 'task_ids' | 'deliverable_ids' | 'action_item_ids', id: number) {
        const current = pullForm.data[field];
        pullForm.setData(field, current.includes(id) ? current.filter((x) => x !== id) : [...current, id]);
    }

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
                        {plan.past_due && <Badge tone="red">week ended — close needed</Badge>}
                        {metrics.over_capacity && <Badge tone="amber">over capacity</Badge>}
                    </>
                }
                meta={
                    <>
                        <span className="font-mono text-xs">{plan.plan_number}</span>
                        {' · '}
                        {plan.period_start} to {plan.period_end}
                        {(plan.project?.label ?? plan.unit) && <> · {plan.project?.label ?? plan.unit}</>}
                        {metrics.total > 0 && (
                            <>
                                {' '}
                                · {metrics.approved} of {metrics.total} commitments approved
                            </>
                        )}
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
            <Card title="Details">
                <dl className="grid gap-4 sm:grid-cols-3">
                    <Detail label="Period">
                        {plan.period_start} → {plan.period_end}
                    </Detail>
                    <Detail label="Scope">{plan.project?.label ?? plan.unit}</Detail>
                    <Detail label="Owner">{plan.owner}</Detail>
                    <Detail label="Reviewer">{plan.reviewer}</Detail>
                    <Detail label="Capacity hours / assignee">{plan.capacity_hours_per_assignee ?? 'Not set (no capacity checks)'}</Detail>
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
                    <Detail label="Estimated hours">{metrics.estimated_hours ?? '—'}</Detail>
                </dl>
                {metrics.assignee_load.length > 0 && (
                    <ul className="mt-4 flex flex-wrap gap-2 text-xs text-slate-600">
                        {metrics.assignee_load.map((row) => (
                            <li key={`${row.assignee_user_id}-${row.name}`} className={row.over ? 'font-medium text-amber-800' : ''}>
                                {row.name}: {row.hours}h{row.over ? ' (over capacity)' : ''}
                            </li>
                        ))}
                    </ul>
                )}
            </Card>
            {(can.submitPlan || can.approvePlan || can.returnPlan || can.cancel) && (
                <Card title="Plan workflow">
                    <div className="flex flex-wrap gap-3">
                        {can.submitPlan && (
                            <button
                                type="button"
                                className={primaryButton}
                                onClick={() => {
                                    if (metrics.over_capacity && !window.confirm('One or more assignees are over this plan\'s capacity. Submit anyway?')) {
                                        return;
                                    }
                                    router.post(`${base}/submit`);
                                }}
                            >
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
            {can.close && (
                <Card title="Close week" description="Unfinished commitments need a variance reason. They stay marked missed on this week; carry-forward creates next week’s draft and links back here.">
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
                </>
            )}

            {tab === 'commitments' && (
                <>
            {can.amendCommitments && (pull_options.tasks.length > 0 || pull_options.deliverables.length > 0 || pull_options.action_items.length > 0) && (
                <Card title="Pull from work" description="Add commitments from open tasks, deliverables, or meeting action items in this scope.">
                    <form onSubmit={pull} className="space-y-4" noValidate>
                        {pull_options.tasks.length > 0 && (
                            <div>
                                <p className="mb-2 text-sm font-medium text-slate-700">Open tasks</p>
                                <ul className="space-y-1 text-sm">
                                    {pull_options.tasks.map((t) => (
                                        <li key={t.id}>
                                            <label className="inline-flex items-center gap-2">
                                                <input type="checkbox" checked={pullForm.data.task_ids.includes(t.id)} onChange={() => togglePull('task_ids', t.id)} />
                                                {t.label}
                                                {t.due_date ? ` · due ${t.due_date}` : ''}
                                            </label>
                                        </li>
                                    ))}
                                </ul>
                            </div>
                        )}
                        {pull_options.deliverables.length > 0 && (
                            <div>
                                <p className="mb-2 text-sm font-medium text-slate-700">Open deliverables</p>
                                <ul className="space-y-1 text-sm">
                                    {pull_options.deliverables.map((d) => (
                                        <li key={d.id}>
                                            <label className="inline-flex items-center gap-2">
                                                <input type="checkbox" checked={pullForm.data.deliverable_ids.includes(d.id)} onChange={() => togglePull('deliverable_ids', d.id)} />
                                                {d.label}
                                            </label>
                                        </li>
                                    ))}
                                </ul>
                            </div>
                        )}
                        {pull_options.action_items.length > 0 && (
                            <div>
                                <p className="mb-2 text-sm font-medium text-slate-700">Open meeting action items</p>
                                <ul className="space-y-1 text-sm">
                                    {pull_options.action_items.map((a) => (
                                        <li key={a.id}>
                                            <label className="inline-flex items-center gap-2">
                                                <input type="checkbox" checked={pullForm.data.action_item_ids.includes(a.id)} onChange={() => togglePull('action_item_ids', a.id)} />
                                                {a.label}
                                            </label>
                                        </li>
                                    ))}
                                </ul>
                            </div>
                        )}
                        <button
                            type="submit"
                            className={primaryButton}
                            disabled={
                                pullForm.processing ||
                                (pullForm.data.task_ids.length === 0 && pullForm.data.deliverable_ids.length === 0 && pullForm.data.action_item_ids.length === 0)
                            }
                        >
                            Pull selected
                        </button>
                    </form>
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
                                {c.carried_from_commitment_id && <Badge tone="slate">carried in</Badge>}
                                {c.task_ready_to_submit && <Badge tone="green">task closed — ready to submit</Badge>}
                                {c.task_blocks_approve && <Badge tone="amber">task still open</Badge>}
                            </div>
                            <p className="mt-1 text-sm text-slate-600">
                                {c.assignee ?? 'Unassigned'}
                                {c.due_date ? ` · due ${c.due_date}` : ''}
                                {c.estimated_hours !== null ? ` · ${c.estimated_hours}h` : ''}
                                {c.progress_percent !== null ? ` · ${c.progress_percent}%` : ''}
                                {c.task ? (
                                    <>
                                        {' · '}
                                        <Link href={`/tasks/${c.task.id}`} className={linkButton}>
                                            {c.task.label}
                                        </Link>
                                    </>
                                ) : null}
                                {c.deliverable ? ` · ${c.deliverable}` : ''}
                                {c.meeting ? (
                                    <>
                                        {' · '}
                                        <Link href={`/meetings/${c.meeting.id}`} className={linkButton}>
                                            {c.meeting.label}
                                        </Link>
                                    </>
                                ) : null}
                            </p>
                            {c.expected_output && <p className="mt-1 text-sm text-slate-700">Output: {c.expected_output}</p>}
                            <p className="mt-1 text-sm text-slate-700">Responsible: {c.responsible_employees.map((employee) => employee.name).join(', ') || c.assignee || 'Not assigned'}</p>
                            {c.actual_output && <p className="mt-1 text-sm text-emerald-800">Actual result: {c.actual_output}{c.actual_completed_date ? ` (${c.actual_completed_date})` : ''}</p>}
                            {c.dependencies.length > 0 && <p className="mt-1 text-sm text-amber-800">Depends on: {c.dependencies.map((dependency) => `${dependency.title ?? 'Commitment'} (${humanize(dependency.status ?? 'unknown')})`).join(', ')}</p>}
                            {can.manageDependencies && plan.status === 'draft' && commitments.length > 1 && (
                                <div className="mt-2 flex flex-wrap items-end gap-2">
                                    <select className={inputClass} defaultValue="" onChange={(event) => {
                                        const dependsOn = event.target.value;
                                        if (dependsOn) {
                                            router.post(`${base}/commitments/${c.id}/dependencies`, { depends_on_commitment_id: dependsOn }, { preserveScroll: true });
                                            event.target.value = '';
                                        }
                                    }}>
                                        <option value="">Add dependency...</option>
                                        {commitments.filter((candidate) => candidate.id !== c.id && !c.dependencies.some((dependency) => dependency.commitment_id === candidate.id)).map((candidate) => (
                                            <option key={candidate.id} value={candidate.id}>{candidate.title}</option>
                                        ))}
                                    </select>
                                    {c.dependencies.map((dependency) => (
                                        <button key={dependency.id} type="button" className={dangerButton} onClick={() => router.delete(`${base}/commitments/${c.id}/dependencies/${dependency.id}`, { preserveScroll: true })}>
                                            Remove {dependency.title ?? 'dependency'}
                                        </button>
                                    ))}
                                </div>
                            )}
                            {c.amendment_note && <p className="mt-1 text-sm text-slate-600">Amendment: {c.amendment_note}</p>}
                            {c.check_in_notes && <p className="mt-1 text-sm text-slate-600">Check-in: {c.check_in_notes}</p>}
                            {c.submission_notes && <p className="mt-1 text-sm text-slate-600">Submission: {c.submission_notes}</p>}
                            {c.review_notes && <p className="mt-1 text-sm text-slate-600">Review: {c.review_notes}</p>}
                            {c.variance_reason && (
                                <p className="mt-1 text-sm text-amber-800">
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
                                {can.submitCommitment && !c.terminal && (
                                    <div className="flex w-full flex-wrap items-end gap-2">
                                        <input className={inputClass} placeholder="Actual result" value={actualOutput[c.id] ?? c.actual_output ?? ''} onChange={(e) => setActualOutput((prev) => ({ ...prev, [c.id]: e.target.value }))} />
                                        <input className={inputClass} type="date" value={actualDate[c.id] ?? c.actual_completed_date ?? ''} onChange={(e) => setActualDate((prev) => ({ ...prev, [c.id]: e.target.value }))} />
                                        <button type="button" className={linkButton} onClick={() => router.post(`${base}/commitments/${c.id}/actual`, { actual_output: actualOutput[c.id] ?? c.actual_output ?? '', actual_completed_date: actualDate[c.id] ?? c.actual_completed_date ?? '' }, { preserveScroll: true })}>Save actual</button>
                                    </div>
                                )}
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
                                {features.check_in && can.submitCommitment && (c.status === 'planned' || c.status === 'in_progress' || c.status === 'returned') && (
                                    <div className="flex flex-wrap items-end gap-2">
                                        <input
                                            className={inputClass}
                                            type="number"
                                            min={0}
                                            max={100}
                                            placeholder="%"
                                            value={checkInPercent[c.id] ?? (c.progress_percent === null ? '' : String(c.progress_percent))}
                                            onChange={(e) => setCheckInPercent((prev) => ({ ...prev, [c.id]: e.target.value }))}
                                        />
                                        <input className={inputClass} placeholder="Check-in note" value={checkInNotes[c.id] ?? ''} onChange={(e) => setCheckInNotes((prev) => ({ ...prev, [c.id]: e.target.value }))} />
                                        <button
                                            type="button"
                                            className={linkButton}
                                            onClick={() =>
                                                router.post(
                                                    `${base}/commitments/${c.id}/check-in`,
                                                    { progress_percent: checkInPercent[c.id] ?? c.progress_percent ?? 0, notes: checkInNotes[c.id] ?? '' },
                                                    { preserveScroll: true },
                                                )
                                            }
                                        >
                                            Check in
                                        </button>
                                    </div>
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
                                        <input className={inputClass} placeholder={evidence_rules.require_submission_notes ? 'Submission notes (required)' : 'Submission notes'} value={submitNotes[c.id] ?? ''} onChange={(e) => setSubmitNotes((prev) => ({ ...prev, [c.id]: e.target.value }))} />
                                        <button type="button" className={primaryButton} onClick={() => router.post(`${base}/commitments/${c.id}/submit`, { notes: submitNotes[c.id] ?? '' }, { preserveScroll: true })}>
                                            Submit
                                        </button>
                                    </div>
                                )}
                                {can.reviewCommitment && c.status === 'submitted' && (
                                    <div className="flex flex-wrap items-end gap-2">
                                        <input className={inputClass} placeholder="Review notes" value={reviewNotes[c.id] ?? ''} onChange={(e) => setReviewNotes((prev) => ({ ...prev, [c.id]: e.target.value }))} />
                                        {(c.requires_evidence || c.evidence.length > 0) && evidence_rules.require_evidence_acknowledged_on_approve && (
                                            <label className="inline-flex items-center gap-2 text-sm text-slate-700">
                                                <input type="checkbox" checked={evidenceAck[c.id] ?? false} onChange={(e) => setEvidenceAck((prev) => ({ ...prev, [c.id]: e.target.checked }))} />
                                                Evidence reviewed
                                            </label>
                                        )}
                                        <button
                                            type="button"
                                            className={primaryButton}
                                            disabled={c.task_blocks_approve}
                                            title={c.task_blocks_approve ? 'Linked task is still open' : undefined}
                                            onClick={() =>
                                                router.post(
                                                    `${base}/commitments/${c.id}/approve`,
                                                    { notes: reviewNotes[c.id] ?? '', evidence_acknowledged: evidenceAck[c.id] ?? false },
                                                    { preserveScroll: true },
                                                )
                                            }
                                        >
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

                {can.amendCommitments && (
                    <form onSubmit={addCommitment} className="mt-6 grid gap-4 border-t border-slate-100 pt-4 sm:grid-cols-2" noValidate>
                        <div className="sm:col-span-2">
                            <Field label={plan.status === 'active' ? 'Mid-week commitment' : 'New commitment'} htmlFor="commitment_title" error={commitmentForm.errors.title}>
                                <input id="commitment_title" className={inputClass} value={commitmentForm.data.title} onChange={(e) => commitmentForm.setData('title', e.target.value)} />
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
                            <div className="sm:col-span-2">
                                <Field label="Amendment note" htmlFor="amendment_note" error={commitmentForm.errors.amendment_note} hint="Required when adding to an active plan.">
                                    <input id="amendment_note" className={inputClass} value={commitmentForm.data.amendment_note} onChange={(e) => commitmentForm.setData('amendment_note', e.target.value)} />
                                </Field>
                            </div>
                        )}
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
                </>
            )}

            {tab === 'activity' && (
                <>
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
                </>
            )}
        <AuditHistory type="weekly_plan" id={plan.id} />
        </AccessShell>
    );
}
