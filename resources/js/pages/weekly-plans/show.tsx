import { FormEvent, ReactNode, useState, useMemo } from 'react';
import { Link, router, useForm, usePage } from '@inertiajs/react';
import {
    Calendar,
    Check,
    CheckCircle2,
    Clock,
    FileText,
    Pencil,
    Play,
    Plus,
    Send,
    Sparkles,
    Target,
    Trash2,
    Upload,
    User as UserIcon,
    X,
    Sliders,
    Paperclip,
    AlertCircle,
} from 'lucide-react';
import AccessShell from '../../components/access/access-shell';
import DetailHeader, { Avatar } from '../../components/common/detail-header';
import { Button } from '../../components/shadcn/button';
import FormField from '../../components/ui/form-field';
import { useTab } from '../../hooks/use-tab';
import { Badge, Card, Field, dangerButton, inputClass, linkButton, primaryButton } from '../../components/access/ui';
import { cn } from '../../lib/utils';
import { humanize, priorityTone } from '../../lib/projects';
import { commitmentStatusTone, planStatusTone } from '../../lib/weekly-plans';
import AuditHistory from '../../components/audit/audit-history';
import type { TaskNode } from '../../components/weekly-plans/pull-from-tasks-dialog';
import PlannedFromTasksSection from '../../components/weekly-plans/planned-from-tasks-section';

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
    source?: string | null;
    planned_start_date?: string | null;
    planned_end_date?: string | null;
    part_number?: number | null;
    part_label?: string | null;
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
    reviewed_by?: string | null;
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
        plan_scope?: 'employee' | 'project' | 'unit';
        expected_weekly_deliverables?: string | null;
        include_saturday?: boolean;
        title: string | null;
        notes: string | null;
        period_start: string | null;
        period_end: string | null;
        unit: string | null;
        project: { id: number; label: string } | null;
        owner: string | null;
        reviewer: string | null;
        latest_decision?: {
            action: 'approved' | 'returned' | 'cancelled';
            by: string | null;
            at: string | null;
            reason: string | null;
        } | null;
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
        daily_breakdown?: {
            date: string;
            day_name: string;
            label?: string;
            is_weekend: boolean;
            counts: {
                planned: number;
                submitted: number;
                approved: number;
                returned: number;
                missed: number;
                overdue: number;
            };
            estimated_hours: number;
            total?: number;
        }[];
    };
    commitments: Commitment[];
    pull_options: {
        tasks: { id: number; label: string; due_date: string | null; estimated_hours: string | number | null }[];
        tasks_tree?: {
            assigned: TaskNode[];
            owned: TaskNode[];
            reviewing: TaskNode[];
        };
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
    'inline-flex h-9 items-center justify-center gap-1.5 rounded-lg border border-border bg-card px-3 text-xs font-semibold text-foreground transition-colors hover:bg-muted disabled:cursor-not-allowed disabled:opacity-60';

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

/**
 * Format a Date as YYYY-MM-DD using its LOCAL calendar fields.
 * Never use toISOString() for this: it converts to UTC, which shifts the
 * date one day back in timezones east of UTC (e.g. EAT +03:00).
 */
function toLocalIsoDate(d: Date): string {
    const month = String(d.getMonth() + 1).padStart(2, '0');
    const day = String(d.getDate()).padStart(2, '0');
    return `${d.getFullYear()}-${month}-${day}`;
}

function addDays(isoDate: string, days: number): string {
    const d = new Date(isoDate + 'T00:00:00');
    if (isNaN(d.getTime())) return isoDate;
    d.setDate(d.getDate() + days);
    return toLocalIsoDate(d);
}

function formatDayHeader(isoDate: string, dayName: string): string {
    const d = new Date(isoDate + 'T00:00:00');
    if (isNaN(d.getTime())) return dayName;
    const formatted = d.toLocaleDateString(undefined, { month: 'short', day: 'numeric' });
    return `${dayName}, ${formatted}`;
}

function PullGroup({
    title,
    items,
    selected,
    onToggle,
}: {
    title: string;
    items: { id: number; label: string; due_date?: string | null }[];
    selected: number[];
    onToggle: (id: number) => void;
}) {
    if (items.length === 0) return null;

    return (
        <div>
            <p className="mb-2 text-xs font-semibold uppercase tracking-wide text-muted-foreground">{title}</p>
            <ul className="divide-y divide-border rounded-lg border border-border bg-card">
                {items.map((item) => (
                    <li key={item.id}>
                        <label className="flex cursor-pointer items-center gap-3 px-3 py-2 text-xs hover:bg-muted/50">
                            <input
                                type="checkbox"
                                checked={selected.includes(item.id)}
                                onChange={() => onToggle(item.id)}
                                className="rounded border-input text-primary focus:ring-primary/20"
                            />
                            <span className="min-w-0 flex-1 truncate text-foreground">{item.label}</span>
                            {item.due_date && <span className="shrink-0 text-muted-foreground">due {item.due_date}</span>}
                        </label>
                    </li>
                ))}
            </ul>
        </div>
    );
}

export default function WeeklyPlanShow() {
    const { plan, metrics, commitments, pull_options, history, evidence_rules, features, can } = usePage<PageProps>().props;
    const base = `/weekly-plans/${plan.id}`;

    // Tabs: Planner (primary), Overview, All Items, Activity
    const [tab, setTab] = useTab(['planner', 'overview', 'all_items', 'activity']);
    const unfinished = commitments.filter((c) => !c.terminal && c.status !== 'cancelled');

    const [reason, setReason] = useState('');
    const [workflowBusy, setWorkflowBusy] = useState(false);

    // Pull from work drawer
    const [showPull, setShowPull] = useState(false);
    const pullForm = useForm<{ task_ids: number[]; deliverable_ids: number[]; action_item_ids: number[] }>({
        task_ids: [],
        deliverable_ids: [],
        action_item_ids: [],
    });
    const pullTotal = pull_options.tasks.length + pull_options.deliverables.length + pull_options.action_items.length;
    const pullSelected = pullForm.data.task_ids.length + pullForm.data.deliverable_ids.length + pullForm.data.action_item_ids.length;

    // Track active inline quick add inputs per day date
    const [quickAddDay, setQuickAddDay] = useState<string | null>(null);
    const [quickTitle, setQuickTitle] = useState('');
    const [quickOutput, setQuickOutput] = useState('');
    const [quickAmendment, setQuickAmendment] = useState('');
    const [quickBusy, setQuickBusy] = useState(false);

    // Track deliverable submission modal state
    const [submittingItem, setSubmittingItem] = useState<Commitment | null>(null);
    const [deliverableResult, setDeliverableResult] = useState('');
    const [completionDate, setCompletionDate] = useState(toLocalIsoDate(new Date()));
    const [submissionNotes, setSubmissionNotes] = useState('');
    const [evidenceFile, setEvidenceFile] = useState<File | null>(null);
    const [submitBusy, setSubmitBusy] = useState(false);

    // Track progress check-in modal state
    const [checkInItem, setCheckInItem] = useState<Commitment | null>(null);
    const [checkPercent, setCheckPercent] = useState('');
    const [checkNotes, setCheckNotes] = useState('');
    const [checkBusy, setCheckBusy] = useState(false);

    // Track review modal state (for managers)
    const [reviewingItem, setReviewingItem] = useState<Commitment | null>(null);
    const [reviewFeedback, setReviewFeedback] = useState('');
    const [reviewBusy, setReviewBusy] = useState(false);

    const dailyBreakdown = useMemo(() => {
        if (metrics.daily_breakdown && metrics.daily_breakdown.length > 0) {
            return metrics.daily_breakdown;
        }
        if (!plan.period_start) return [];
        const start = plan.period_start;
        const days = [
            { date: addDays(start, 0), day_name: 'Monday', is_weekend: false, counts: { planned: 0, submitted: 0, approved: 0, returned: 0, missed: 0, overdue: 0 }, estimated_hours: 0 },
            { date: addDays(start, 1), day_name: 'Tuesday', is_weekend: false, counts: { planned: 0, submitted: 0, approved: 0, returned: 0, missed: 0, overdue: 0 }, estimated_hours: 0 },
            { date: addDays(start, 2), day_name: 'Wednesday', is_weekend: false, counts: { planned: 0, submitted: 0, approved: 0, returned: 0, missed: 0, overdue: 0 }, estimated_hours: 0 },
            { date: addDays(start, 3), day_name: 'Thursday', is_weekend: false, counts: { planned: 0, submitted: 0, approved: 0, returned: 0, missed: 0, overdue: 0 }, estimated_hours: 0 },
            { date: addDays(start, 4), day_name: 'Friday', is_weekend: false, counts: { planned: 0, submitted: 0, approved: 0, returned: 0, missed: 0, overdue: 0 }, estimated_hours: 0 },
        ];
        if (plan.include_saturday) {
            days.push({ date: addDays(start, 5), day_name: 'Saturday', is_weekend: true, counts: { planned: 0, submitted: 0, approved: 0, returned: 0, missed: 0, overdue: 0 }, estimated_hours: 0 });
        }
        return days;
    }, [metrics.daily_breakdown, plan.period_start, plan.include_saturday]);

    const closeForm = useForm<{ carry_forward: boolean; variance_reasons: Record<string, string> }>({
        carry_forward: true,
        variance_reasons: Object.fromEntries(unfinished.map((c) => [String(c.id), ''])),
    });

    function workflow(path: 'submit' | 'approve' | 'return' | 'cancel', data: Record<string, unknown> = {}) {
        router.post(`${base}/${path}`, data as never, {
            preserveScroll: true,
            onStart: () => setWorkflowBusy(true),
            onFinish: () => setWorkflowBusy(false),
            onSuccess: () => setReason(''),
        });
    }

    function togglePull(key: 'task_ids' | 'deliverable_ids' | 'action_item_ids', id: number) {
        pullForm.setData(
            key,
            pullForm.data[key].includes(id) ? pullForm.data[key].filter((x) => x !== id) : [...pullForm.data[key], id],
        );
    }

    function handlePull(event: FormEvent<HTMLFormElement>) {
        event.preventDefault();
        pullForm.post(`${base}/pull`, {
            preserveScroll: true,
            onSuccess: () => setShowPull(false),
        });
    }

    function handleInlineQuickAdd(date: string) {
        if (!quickTitle.trim()) return;

        setQuickBusy(true);
        router.post(
            `${base}/commitments`,
            {
                title: quickTitle.trim(),
                expected_output: quickOutput.trim() || quickTitle.trim(),
                due_date: date,
                priority: 'medium',
                amendment_note: quickAmendment.trim() || undefined,
            } as never,
            {
                preserveScroll: true,
                onFinish: () => {
                    setQuickBusy(false);
                    setQuickTitle('');
                    setQuickOutput('');
                    setQuickAmendment('');
                    setQuickAddDay(null);
                },
            },
        );
    }

    function handleStartCommitment(commitmentId: number) {
        router.post(`${base}/commitments/${commitmentId}/start`, {}, { preserveScroll: true });
    }

    function handleSubmitDeliverable() {
        if (!submittingItem) return;

        setSubmitBusy(true);

        // Upload evidence file first if attached
        const uploadPromise = evidenceFile
            ? new Promise<void>((resolve, reject) => {
                const data = new FormData();
                data.append('file', evidenceFile);
                data.append('title', evidenceFile.name);
                router.post(`${base}/commitments/${submittingItem.id}/evidence`, data as never, {
                    preserveScroll: true,
                    onSuccess: () => resolve(),
                    onError: () => reject(),
                });
            })
            : Promise.resolve();

        uploadPromise
            .then(() => {
                // Record actual deliverable output
                router.post(
                    `${base}/commitments/${submittingItem.id}/actual`,
                    {
                        actual_output: deliverableResult.trim() || submittingItem.expected_output || submittingItem.title,
                        actual_completed_date: completionDate,
                    } as never,
                    {
                        preserveScroll: true,
                        onSuccess: () => {
                            // Submit to reviewer
                            router.post(
                                `${base}/commitments/${submittingItem.id}/submit`,
                                {
                                    notes: submissionNotes.trim() || 'Deliverable completed and ready for review.',
                                } as never,
                                {
                                    preserveScroll: true,
                                    onFinish: () => {
                                        setSubmitBusy(false);
                                        setSubmittingItem(null);
                                        setDeliverableResult('');
                                        setSubmissionNotes('');
                                        setEvidenceFile(null);
                                    },
                                },
                            );
                        },
                        onError: () => setSubmitBusy(false),
                    },
                );
            })
            .catch(() => setSubmitBusy(false));
    }

    function handleProgressCheckIn() {
        if (!checkInItem) return;
        setCheckBusy(true);
        router.post(
            `${base}/commitments/${checkInItem.id}/check-in`,
            {
                progress_percent: checkPercent === '' ? null : Number(checkPercent),
                notes: checkNotes.trim(),
            } as never,
            {
                preserveScroll: true,
                onFinish: () => {
                    setCheckBusy(false);
                    setCheckInItem(null);
                    setCheckPercent('');
                    setCheckNotes('');
                },
            },
        );
    }

    function handleApproveCommitment(commitmentId: number) {
        router.post(
            `${base}/commitments/${commitmentId}/approve`,
            {
                notes: 'Approved deliverable.',
                evidence_acknowledged: true,
            } as never,
            { preserveScroll: true },
        );
    }

    function handleReturnCommitment() {
        if (!reviewingItem) return;
        setReviewBusy(true);
        router.post(
            `${base}/commitments/${reviewingItem.id}/return`,
            {
                notes: reviewFeedback.trim() || 'Please revise this deliverable.',
            } as never,
            {
                preserveScroll: true,
                onFinish: () => {
                    setReviewBusy(false);
                    setReviewingItem(null);
                    setReviewFeedback('');
                },
            },
        );
    }

    function closePlan(event: FormEvent<HTMLFormElement>) {
        event.preventDefault();
        closeForm.post(`${base}/close`, { preserveScroll: true });
    }

    const hasWorkflow = can.submitPlan || can.approvePlan || can.returnPlan || can.cancel;

    return (
        <AccessShell title={plan.title || plan.plan_number} hideHeader>
            {/* Top Friendly Header */}
            <DetailHeader
                breadcrumbs={[
                    { label: 'Operations' },
                    { label: 'Weekly Planning', href: '/weekly-plans' },
                    { label: plan.plan_number },
                ]}
                avatar={plan.title || plan.plan_number}
                title={plan.title || `Weekly Plan (${plan.plan_number})`}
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
                        {plan.plan_scope === 'employee' ? (
                            <> · <span className="font-medium text-foreground">My Weekly Plan</span></>
                        ) : (
                            (plan.project?.label ?? plan.unit) && <> · {plan.project?.label ?? plan.unit}</>
                        )}
                        {metrics.total > 0 && <> · {metrics.approved} of {metrics.total} deliverables approved</>}
                    </>
                }
                actions={
                    <div className="flex flex-wrap items-center gap-2">
                        {plan.owner && (
                            <span className="inline-flex items-center gap-2 text-xs text-muted-foreground mr-2">
                                <Avatar name={plan.owner} />
                                <span><strong>Owner:</strong> {plan.owner}</span>
                            </span>
                        )}

                        {plan.reviewer && (
                            <span className="inline-flex items-center gap-2 text-xs text-muted-foreground mr-2">
                                <Avatar name={plan.reviewer} />
                                <span><strong>Reviewer:</strong> {plan.reviewer}</span>
                            </span>
                        )}

                        {can.update && (
                            <Button variant="outline" size="sm" asChild>
                                <Link href={`${base}/edit`}>
                                    <Pencil className="size-3.5 mr-1" /> Edit Plan
                                </Link>
                            </Button>
                        )}

                        {/* Top One-Click Workflow Actions */}
                        {can.submitPlan && plan.status === 'draft' && (
                            <button
                                type="button"
                                className={primaryButton}
                                disabled={workflowBusy}
                                onClick={() => workflow('submit')}
                            >
                                <Send className="size-3.5 mr-1" />
                                Submit to Manager
                            </button>
                        )}

                        {can.approvePlan && plan.status === 'pending_approval' && (
                            <button
                                type="button"
                                className="inline-flex h-9 items-center justify-center gap-1.5 rounded-lg bg-emerald-600 px-3.5 text-xs font-bold text-white hover:bg-emerald-700 shadow-xs"
                                disabled={workflowBusy}
                                onClick={() => workflow('approve')}
                            >
                                <Check className="size-4" />
                                Approve Plan
                            </button>
                        )}
                    </div>
                }
                tabs={[
                    { key: 'planner', label: 'Day-by-Day Planner', count: commitments.length },
                    { key: 'overview', label: 'Overview & Objectives' },
                    { key: 'all_items', label: 'All Items Table' },
                    { key: 'activity', label: 'History & Approvals' },
                ]}
                activeTab={tab}
                onTabChange={setTab}
            />

            {/* Plan Approval / Rejection Audit Banner directly on the UI */}
            {plan.latest_decision && (
                <div
                    className={cn(
                        'flex flex-wrap items-center justify-between gap-2 rounded-xl border px-4 py-3 text-xs shadow-2xs',
                        plan.latest_decision.action === 'approved'
                            ? 'border-emerald-200 bg-emerald-50 text-emerald-900'
                            : plan.latest_decision.action === 'returned'
                              ? 'border-amber-200 bg-amber-50 text-amber-950'
                              : 'border-rose-200 bg-rose-50 text-rose-900',
                    )}
                >
                    <div className="flex flex-wrap items-center gap-2">
                        {plan.latest_decision.action === 'approved' ? (
                            <CheckCircle2 className="size-4 shrink-0 text-emerald-600" />
                        ) : (
                            <AlertCircle className="size-4 shrink-0 text-amber-600" />
                        )}
                        <span>
                            <strong>
                                {plan.latest_decision.action === 'approved'
                                    ? 'Plan Approved'
                                    : plan.latest_decision.action === 'returned'
                                      ? 'Plan Returned / Rejected'
                                      : 'Plan Cancelled'}
                            </strong>
                            {plan.latest_decision.by && <> by <strong>{plan.latest_decision.by}</strong></>}
                            {plan.latest_decision.at && <> · <span className="opacity-80">{plan.latest_decision.at}</span></>}
                        </span>
                        {plan.latest_decision.reason && (
                            <span className="italic opacity-90">— “{plan.latest_decision.reason}”</span>
                        )}
                    </div>
                </div>
            )}

            {/* Overall Weekly Deliverables Banner (Shown at top for all users) */}
            {plan.expected_weekly_deliverables && (
                <div className="rounded-xl border border-primary/20 bg-primary/5 p-4 shadow-xs">
                    <div className="flex items-center gap-2 font-bold text-xs uppercase tracking-wide text-primary">
                        <Target className="size-4" />
                        <span>Weekly Expected Deliverables & Objectives</span>
                    </div>
                    <p className="mt-1 text-sm text-foreground whitespace-pre-line leading-relaxed">
                        {plan.expected_weekly_deliverables}
                    </p>
                </div>
            )}

            {/* TAB 1: DAY-BY-DAY PLANNER (PRIMARY INTUITIVE BOARD) */}
            {tab === 'planner' && (
                <div className="space-y-6">
                    {/* Planned from tasks section */}
                    <PlannedFromTasksSection
                        commitments={commitments}
                        planBaseUrl={base}
                        days={dailyBreakdown.map((d, idx) => ({
                            key: String(idx + 1),
                            label: d.day_name,
                            short: d.day_name.slice(0, 3),
                            date: d.date,
                            dayIndex: idx + 1,
                        }))}
                        canSubmit={can.submitCommitment}
                        canReview={can.reviewCommitment}
                        onStart={handleStartCommitment}
                        onCheckIn={(c) => {
                            setCheckInItem(c as Commitment);
                            setCheckPercent(
                                c.progress_percent !== null && c.progress_percent !== undefined
                                    ? String(c.progress_percent)
                                    : '',
                            );
                            setCheckNotes(c.check_in_notes || '');
                        }}
                        onSubmitDeliverable={(c) => {
                            setSubmittingItem(c as Commitment);
                            setDeliverableResult(c.actual_output || c.expected_output || c.title);
                            setCompletionDate(toLocalIsoDate(new Date()));
                            setSubmissionNotes('');
                            setEvidenceFile(null);
                        }}
                        onApprove={handleApproveCommitment}
                        onRequestRevisions={(c) => {
                            setReviewingItem(c as Commitment);
                            setReviewFeedback('');
                        }}
                    />

                    {/* Pull from work toggle */}
                    {can.amendCommitments && pullTotal > 0 && (
                        <div className="flex items-center justify-between rounded-xl border border-border bg-card p-3 shadow-xs">
                            <div className="flex items-center gap-2">
                                <Sparkles className="size-4 text-primary" />
                                <span className="text-xs font-semibold text-foreground">
                                    You have {pullTotal} open tasks / deliverables available to pull into this week.
                                </span>
                            </div>
                            <button
                                type="button"
                                onClick={() => setShowPull(!showPull)}
                                className={subtleButton}
                            >
                                {showPull ? 'Close' : 'Pull from Work'}
                                <span className="rounded-full bg-primary/10 px-1.5 py-0.2 text-[10px] text-primary font-bold">
                                    {pullTotal}
                                </span>
                            </button>
                        </div>
                    )}

                    {/* Pull Work Drawer */}
                    {can.amendCommitments && showPull && pullTotal > 0 && (
                        <form onSubmit={handlePull} className="space-y-4 rounded-xl border border-border bg-muted/30 p-4" noValidate>
                            <p className="text-xs text-muted-foreground">Select open tasks, deliverables, or action items to turn into commitments this week.</p>
                            <PullGroup title="Open Tasks" items={pull_options.tasks} selected={pullForm.data.task_ids} onToggle={(id) => togglePull('task_ids', id)} />
                            <PullGroup title="Open Deliverables" items={pull_options.deliverables} selected={pullForm.data.deliverable_ids} onToggle={(id) => togglePull('deliverable_ids', id)} />
                            <PullGroup title="Meeting Action Items" items={pull_options.action_items} selected={pullForm.data.action_item_ids} onToggle={(id) => togglePull('action_item_ids', id)} />
                            <div className="flex items-center gap-2">
                                <button type="submit" className={primaryButton} disabled={pullForm.processing || pullSelected === 0}>
                                    Pull {pullSelected > 0 ? pullSelected : ''} Selected
                                </button>
                                <button type="button" className={linkButton} onClick={() => setShowPull(false)}>
                                    Cancel
                                </button>
                            </div>
                        </form>
                    )}

                    {/* Day Cards (Monday through Friday/Saturday) */}
                    <div className="space-y-5">
                        {dailyBreakdown.map((day) => {
                            const dayDate = day.date;
                            const dayCommitments = commitments.filter((c) => c.due_date === dayDate && c.source !== 'task_pull');
                            const completedCount = dayCommitments.filter((c) => c.status === 'approved').length;
                            const isAdding = quickAddDay === dayDate;

                            return (
                                <div key={dayDate} className="rounded-xl border border-border bg-card shadow-xs overflow-hidden">
                                    {/* Day Header */}
                                    <div className="flex flex-wrap items-center justify-between gap-3 border-b border-border bg-muted/30 px-4 py-3">
                                        <div className="flex items-center gap-3">
                                            <div className="flex size-8 items-center justify-center rounded-lg bg-primary/10 text-primary font-bold text-xs">
                                                {day.day_name.slice(0, 3)}
                                            </div>
                                            <div>
                                                <h3 className="font-bold text-sm text-foreground">
                                                    {formatDayHeader(dayDate, day.day_name)}
                                                </h3>
                                                <div className="flex items-center gap-2 text-xs text-muted-foreground mt-0.5">
                                                    <span>
                                                        {dayCommitments.length} {dayCommitments.length === 1 ? 'deliverable' : 'deliverables'}
                                                    </span>
                                                    {completedCount > 0 && (
                                                        <span className="text-emerald-700 font-semibold">
                                                            · {completedCount} approved
                                                        </span>
                                                    )}
                                                </div>
                                            </div>
                                        </div>

                                        {can.amendCommitments && (
                                            <button
                                                type="button"
                                                onClick={() => {
                                                    setQuickAddDay(isAdding ? null : dayDate);
                                                    setQuickTitle('');
                                                    setQuickOutput('');
                                                    setQuickAmendment('');
                                                }}
                                                className="inline-flex items-center gap-1 rounded-md border border-border bg-card px-2.5 py-1 text-xs font-semibold text-primary hover:bg-muted"
                                            >
                                                <Plus className="size-3.5" />
                                                {isAdding ? 'Cancel' : `Add Item to ${day.day_name.slice(0, 3)}`}
                                            </button>
                                        )}
                                    </div>

                                    {/* Inline Add Form for this day */}
                                    {isAdding && (
                                        <div className="border-b border-border bg-primary/5 p-3.5 space-y-2">
                                            <div className="grid gap-2 sm:grid-cols-[1fr_1fr_auto]">
                                                <input
                                                    type="text"
                                                    autoFocus
                                                    className={inputClass}
                                                    placeholder="What will you work on? (Title)"
                                                    value={quickTitle}
                                                    onChange={(e) => setQuickTitle(e.target.value)}
                                                    onKeyDown={(e) => {
                                                        if (e.key === 'Enter') {
                                                            e.preventDefault();
                                                            handleInlineQuickAdd(dayDate);
                                                        }
                                                    }}
                                                />
                                                <input
                                                    type="text"
                                                    className={inputClass}
                                                    placeholder="Expected deliverable output..."
                                                    value={quickOutput}
                                                    onChange={(e) => setQuickOutput(e.target.value)}
                                                    onKeyDown={(e) => {
                                                        if (e.key === 'Enter') {
                                                            e.preventDefault();
                                                            handleInlineQuickAdd(dayDate);
                                                        }
                                                    }}
                                                />
                                                <button
                                                    type="button"
                                                    onClick={() => handleInlineQuickAdd(dayDate)}
                                                    disabled={!quickTitle.trim() || quickBusy}
                                                    className={primaryButton}
                                                >
                                                    <Plus className="size-4 mr-1" />
                                                    Add
                                                </button>
                                            </div>

                                            {plan.status === 'active' && features.mid_week_amendments && (
                                                <input
                                                    type="text"
                                                    className={`${inputClass} !h-8 text-xs`}
                                                    placeholder="Mid-week addition reason (Optional note for manager)..."
                                                    value={quickAmendment}
                                                    onChange={(e) => setQuickAmendment(e.target.value)}
                                                />
                                            )}
                                        </div>
                                    )}

                                    {/* Day Items List */}
                                    <div className="p-4">
                                        {dayCommitments.length === 0 ? (
                                            <p className="py-2 text-center text-xs text-muted-foreground italic">
                                                No deliverables scheduled for {day.day_name}. Click &quot;Add Item&quot; to schedule work.
                                            </p>
                                        ) : (
                                            <ul className="divide-y divide-border rounded-lg border border-border bg-card">
                                                {dayCommitments.map((c, idx) => (
                                                    <li key={c.id} className="p-3.5 transition-colors hover:bg-muted/20">
                                                        <div className="flex flex-wrap items-start justify-between gap-3">
                                                            {/* Item Info */}
                                                            <div className="flex items-start gap-3 min-w-0 flex-1">
                                                                <span className="flex size-6 shrink-0 items-center justify-center rounded-full bg-muted text-xs font-semibold text-muted-foreground mt-0.5">
                                                                    {idx + 1}
                                                                </span>

                                                                <div className="min-w-0 flex-1 space-y-1.5">
                                                                    <div className="flex flex-wrap items-center gap-2">
                                                                        <span className="font-bold text-sm text-foreground">
                                                                            {c.title}
                                                                        </span>
                                                                        <Badge tone={commitmentStatusTone(c.status)}>
                                                                            {humanize(c.status)}
                                                                        </Badge>
                                                                        {c.priority !== 'medium' && (
                                                                            <Badge tone={priorityTone(c.priority)}>
                                                                                {humanize(c.priority)}
                                                                            </Badge>
                                                                        )}
                                                                        {c.overdue && <Badge tone="red">Overdue</Badge>}
                                                                        {c.task_ready_to_submit && <Badge tone="green">Task closed</Badge>}
                                                                        {c.task_blocks_approve && <Badge tone="amber">Task still open</Badge>}
                                                                    </div>

                                                                    {/* Expected Deliverable */}
                                                                    <div className="flex items-start gap-1.5 text-xs text-foreground bg-muted/40 p-2 rounded-md">
                                                                        <Target className="size-3.5 text-primary shrink-0 mt-0.5" />
                                                                        <div>
                                                                            <span className="font-semibold text-muted-foreground">Expected Deliverable:</span>{' '}
                                                                            <span>{c.expected_output || c.title}</span>
                                                                        </div>
                                                                    </div>

                                                                    {/* Actual Deliverable (if delivered) */}
                                                                    {c.actual_output && (
                                                                        <div className="flex items-start gap-1.5 text-xs text-emerald-900 bg-emerald-50 dark:bg-emerald-950/30 p-2 rounded-md">
                                                                            <CheckCircle2 className="size-3.5 text-emerald-600 shrink-0 mt-0.5" />
                                                                            <div>
                                                                                <span className="font-semibold text-emerald-800">Delivered:</span>{' '}
                                                                                <span>{c.actual_output}</span>
                                                                                {c.actual_completed_date && (
                                                                                    <span className="text-muted-foreground ml-1">
                                                                                        (on {c.actual_completed_date})
                                                                                    </span>
                                                                                )}
                                                                            </div>
                                                                        </div>
                                                                    )}

                                                                    {/* Linked Task, Meeting, or Responsible */}
                                                                    <div className="flex flex-wrap items-center gap-3 text-xs text-muted-foreground">
                                                                        {c.task && (
                                                                            <span>
                                                                                Task:{' '}
                                                                                <Link href={`/tasks/${c.task.id}`} className={linkButton}>
                                                                                    {c.task.label}
                                                                                </Link>
                                                                            </span>
                                                                        )}
                                                                        {c.meeting && (
                                                                            <span>
                                                                                Meeting:{' '}
                                                                                <Link href={`/meetings/${c.meeting.id}`} className={linkButton}>
                                                                                    {c.meeting.label}
                                                                                </Link>
                                                                            </span>
                                                                        )}
                                                                        {c.responsible_employees.length > 0 && (
                                                                            <span>Team: {c.responsible_employees.map((e) => e.name).join(', ')}</span>
                                                                        )}
                                                                        {c.estimated_hours && <span>· {c.estimated_hours}h</span>}
                                                                    </div>

                                                                    {/* Evidence Attachments */}
                                                                    {c.evidence.length > 0 && (
                                                                        <div className="flex flex-wrap items-center gap-2 pt-1">
                                                                            {c.evidence.map((ev) => (
                                                                                <a
                                                                                    key={ev.id}
                                                                                    href={`${base}/commitments/${c.id}/evidence/${ev.id}/download`}
                                                                                    className="inline-flex items-center gap-1.5 rounded-md border border-border bg-card px-2 py-0.5 text-xs text-foreground hover:underline"
                                                                                >
                                                                                    <Paperclip className="size-3 text-muted-foreground" />
                                                                                    <span>{ev.title || ev.original_name}</span>
                                                                                </a>
                                                                            ))}
                                                                        </div>
                                                                    )}

                                                                    {/* Progress % Bar */}
                                                                    {c.progress_percent !== null && c.progress_percent > 0 && !c.terminal && (
                                                                        <div className="flex items-center gap-2 pt-1">
                                                                            <div className="h-1.5 w-32 overflow-hidden rounded-full bg-muted">
                                                                                <div className="h-full rounded-full bg-primary" style={{ width: `${Math.min(100, c.progress_percent)}%` }} />
                                                                            </div>
                                                                            <span className="text-[11px] tabular-nums text-muted-foreground">{c.progress_percent}%</span>
                                                                        </div>
                                                                    )}

                                                                    {/* Review Audit & Feedback */}
                                                                    {(c.reviewed_by || c.reviewed_at || c.review_notes) &&
                                                                        (c.status === 'approved' ||
                                                                            c.status === 'returned' ||
                                                                            Boolean(c.review_notes)) && (
                                                                            <div
                                                                                className={
                                                                                    c.status === 'approved'
                                                                                        ? 'rounded-lg border border-emerald-200 bg-emerald-50/70 px-2.5 py-1.5 text-xs text-emerald-700'
                                                                                        : 'rounded-lg border border-amber-200 bg-amber-50/70 px-2.5 py-1.5 text-xs text-amber-800'
                                                                                }
                                                                            >
                                                                                {(c.reviewed_by || c.reviewed_at) && (
                                                                                    <p className="font-medium">
                                                                                        {c.status === 'approved' ? 'Approved' : 'Returned'}
                                                                                        {c.reviewed_by ? ` by ${c.reviewed_by}` : ''}
                                                                                        {c.reviewed_at ? ` · ${c.reviewed_at}` : ''}
                                                                                    </p>
                                                                                )}
                                                                                {c.review_notes && (
                                                                                    <p
                                                                                        className={
                                                                                            c.reviewed_by || c.reviewed_at
                                                                                                ? 'mt-0.5'
                                                                                                : 'font-medium'
                                                                                        }
                                                                                    >
                                                                                        Manager Feedback: {c.review_notes}
                                                                                    </p>
                                                                                )}
                                                                            </div>
                                                                        )}
                                                                </div>
                                                            </div>

                                                            {/* Direct, Friendly Actions for this item */}
                                                            <div className="flex shrink-0 items-center gap-2">
                                                                {/* Progress Check-in button */}
                                                                {features.check_in && can.submitCommitment && !c.terminal && c.status !== 'planned' && (
                                                                    <button
                                                                        type="button"
                                                                        onClick={() => {
                                                                            setCheckInItem(c);
                                                                            setCheckPercent(c.progress_percent !== null ? String(c.progress_percent) : '');
                                                                            setCheckNotes(c.check_in_notes || '');
                                                                        }}
                                                                        className="rounded p-1 text-muted-foreground hover:bg-muted hover:text-foreground"
                                                                        title="Mid-week progress check-in"
                                                                    >
                                                                        <Sliders className="size-4" />
                                                                    </button>
                                                                )}

                                                                {/* Start button */}
                                                                {can.submitCommitment && c.status === 'planned' && (
                                                                    <button
                                                                        type="button"
                                                                        onClick={() => handleStartCommitment(c.id)}
                                                                        className="inline-flex items-center gap-1 rounded-lg border border-primary/20 bg-primary/10 px-3 py-1.5 text-xs font-bold text-primary hover:bg-primary/20"
                                                                    >
                                                                        <Play className="size-3.5" /> Start
                                                                    </button>
                                                                )}

                                                                {/* Record & Submit Deliverable button */}
                                                                {can.submitCommitment && (c.status === 'in_progress' || c.status === 'returned') && (
                                                                    <button
                                                                        type="button"
                                                                        onClick={() => {
                                                                            setSubmittingItem(c);
                                                                            setDeliverableResult(c.actual_output || c.expected_output || c.title);
                                                                            setCompletionDate(toLocalIsoDate(new Date()));
                                                                            setSubmissionNotes('');
                                                                            setEvidenceFile(null);
                                                                        }}
                                                                        className="inline-flex items-center gap-1 rounded-lg bg-primary px-3 py-1.5 text-xs font-bold text-primary-foreground hover:bg-primary/90 shadow-xs"
                                                                    >
                                                                        <Check className="size-3.5" />
                                                                        Record Deliverable & Submit
                                                                    </button>
                                                                )}

                                                                {/* Manager: Approve Deliverable */}
                                                                {can.reviewCommitment && c.status === 'submitted' && (
                                                                    <div className="flex items-center gap-1.5">
                                                                        <button
                                                                            type="button"
                                                                            onClick={() => handleApproveCommitment(c.id)}
                                                                            className="inline-flex items-center gap-1 rounded-lg bg-emerald-600 px-2.5 py-1.5 text-xs font-bold text-white hover:bg-emerald-700 shadow-xs"
                                                                        >
                                                                            <Check className="size-3.5" /> Approve
                                                                        </button>
                                                                        <button
                                                                            type="button"
                                                                            onClick={() => {
                                                                                setReviewingItem(c);
                                                                                setReviewFeedback('');
                                                                            }}
                                                                            className="inline-flex items-center gap-1 rounded-lg border border-border bg-card px-2.5 py-1.5 text-xs font-medium text-destructive hover:bg-destructive/10"
                                                                        >
                                                                            Request Revisions
                                                                        </button>
                                                                    </div>
                                                                )}
                                                            </div>
                                                        </div>
                                                    </li>
                                                ))}
                                            </ul>
                                        )}
                                    </div>
                                </div>
                            );
                        })}

                        {/* Other Dates / Unscheduled Commitments */}
                        {(() => {
                            const scheduledDates = new Set(dailyBreakdown.map((d) => d.date));
                            const others = commitments.filter((c) => !c.due_date || !scheduledDates.has(c.due_date));
                            if (others.length === 0) return null;

                            return (
                                <div className="rounded-xl border border-dashed border-border bg-muted/20 p-4">
                                    <h3 className="mb-3 text-xs font-bold uppercase tracking-wider text-muted-foreground border-b border-border pb-2">
                                        Other Dates / Unscheduled ({others.length})
                                    </h3>
                                    <ul className="divide-y divide-border rounded-lg border border-border bg-card">
                                        {others.map((c) => (
                                            <li key={c.id} className="p-3 text-sm flex items-center justify-between gap-3">
                                                <div>
                                                    <span className="font-bold text-foreground">{c.title}</span>
                                                    <p className="text-xs text-muted-foreground mt-0.5">
                                                        Due: {c.due_date || 'Unscheduled'} · Deliverable: {c.expected_output || c.title}
                                                    </p>
                                                </div>
                                                <Badge tone={commitmentStatusTone(c.status)}>{humanize(c.status)}</Badge>
                                            </li>
                                        ))}
                                    </ul>
                                </div>
                            );
                        })()}
                    </div>
                </div>
            )}

            {/* TAB 2: OVERVIEW & OBJECTIVES */}
            {tab === 'overview' && (
                <div className="space-y-6">
                    <div className="grid grid-cols-2 gap-3 sm:grid-cols-4 lg:grid-cols-6">
                        <Stat label="Planned" value={metrics.planned} />
                        <Stat label="Submitted" value={metrics.submitted} />
                        <Stat label="Approved" value={metrics.approved} tone="green" />
                        <Stat label="Returned" value={metrics.returned} tone={metrics.returned > 0 ? 'amber' : undefined} />
                        <Stat label="Overdue" value={metrics.overdue} tone={metrics.overdue > 0 ? 'red' : undefined} />
                        <Stat label="Missed" value={metrics.missed} tone={metrics.missed > 0 ? 'red' : undefined} />
                    </div>

                    <Card title="Plan Details">
                        <dl className="grid gap-4 sm:grid-cols-3">
                            <Detail label="Working Period">
                                {plan.period_start} → {plan.period_end}
                            </Detail>
                            <Detail label="Plan Scope">
                                {plan.plan_scope === 'employee' ? 'Individual Employee Plan' : (plan.project?.label ?? plan.unit ?? 'General')}
                            </Detail>
                            <Detail label="Plan Owner">{plan.owner}</Detail>
                            <Detail label="Manager / Reviewer">{plan.reviewer}</Detail>
                            <Detail label="Total Estimated Hours">{metrics.estimated_hours ? `${metrics.estimated_hours}h` : '—'}</Detail>
                            <Detail label="Capacity Limit">{plan.capacity_hours_per_assignee ? `${plan.capacity_hours_per_assignee}h` : 'No limit'}</Detail>
                            {plan.notes && (
                                <div className="sm:col-span-3">
                                    <Detail label="Notes & Context">{plan.notes}</Detail>
                                </div>
                            )}
                        </dl>
                    </Card>

                    {hasWorkflow && (
                        <Card title="Plan Status & Approvals">
                            <div className="flex flex-wrap items-center gap-3">
                                {can.submitPlan && plan.status === 'draft' && (
                                    <button
                                        type="button"
                                        className={primaryButton}
                                        disabled={workflowBusy}
                                        onClick={() => workflow('submit')}
                                    >
                                        Submit Plan to Manager
                                    </button>
                                )}
                                {can.approvePlan && plan.status === 'pending_approval' && (
                                    <button
                                        type="button"
                                        className="inline-flex h-9 items-center justify-center gap-1.5 rounded-lg bg-emerald-600 px-4 text-xs font-bold text-white hover:bg-emerald-700"
                                        disabled={workflowBusy}
                                        onClick={() => workflow('approve')}
                                    >
                                        Approve Weekly Plan
                                    </button>
                                )}
                                {(can.returnPlan || can.cancel) && (
                                    <>
                                        <input
                                            className={`${compactInput} !w-72`}
                                            placeholder="Reason for revision or cancellation"
                                            value={reason}
                                            onChange={(e) => setReason(e.target.value)}
                                        />
                                        {can.returnPlan && (
                                            <button
                                                type="button"
                                                className={subtleButton}
                                                disabled={workflowBusy}
                                                onClick={() => workflow('return', { reason })}
                                            >
                                                Return to Draft
                                            </button>
                                        )}
                                        {can.cancel && (
                                            <button
                                                type="button"
                                                className={cn(subtleButton, 'text-destructive')}
                                                disabled={workflowBusy || reason.trim() === ''}
                                                onClick={() => workflow('cancel', { reason })}
                                            >
                                                Cancel Plan
                                            </button>
                                        )}
                                    </>
                                )}
                            </div>
                        </Card>
                    )}

                    {can.close && (
                        <Card
                            title="End of Week Close"
                            description="When the week ends, close this plan. Any unfinished items require a quick variance reason and can be carried into next week."
                        >
                            <form onSubmit={closePlan} className="space-y-4" noValidate>
                                {unfinished.length === 0 ? (
                                    <p className="text-sm text-muted-foreground">All planned items for this week are completed.</p>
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
                                                        placeholder="Why wasn't this completed this week?"
                                                        value={closeForm.data.variance_reasons[String(c.id)] ?? ''}
                                                        onChange={(e) =>
                                                            closeForm.setData('variance_reasons', {
                                                                ...closeForm.data.variance_reasons,
                                                                [String(c.id)]: e.target.value,
                                                            })
                                                        }
                                                    />
                                                </div>
                                            </li>
                                        ))}
                                    </ul>
                                )}
                                <div className="flex flex-wrap items-center justify-between gap-3">
                                    {unfinished.length > 0 && (
                                        <label className="inline-flex items-center gap-2 text-sm text-foreground cursor-pointer">
                                            <input
                                                type="checkbox"
                                                checked={closeForm.data.carry_forward}
                                                onChange={(e) => closeForm.setData('carry_forward', e.target.checked)}
                                            />
                                            Carry unfinished items into next week&apos;s draft
                                        </label>
                                    )}
                                    <button type="submit" className={primaryButton} disabled={closeForm.processing}>
                                        Close Plan
                                    </button>
                                </div>
                            </form>
                        </Card>
                    )}
                </div>
            )}

            {/* TAB 3: ALL ITEMS TABLE (FLAT LIST VIEW) */}
            {tab === 'all_items' && (
                <Card title="All Weekly Commitments & Deliverables">
                    <ul className="divide-y divide-border rounded-lg border border-border">
                        {commitments.map((c) => (
                            <li key={c.id} className="p-4 flex flex-wrap items-center justify-between gap-3">
                                <div>
                                    <div className="flex items-center gap-2">
                                        <span className="font-bold text-sm text-foreground">{c.title}</span>
                                        <Badge tone={commitmentStatusTone(c.status)}>{humanize(c.status)}</Badge>
                                        {c.priority !== 'medium' && <Badge tone={priorityTone(c.priority)}>{humanize(c.priority)}</Badge>}
                                    </div>
                                    <p className="text-xs text-muted-foreground mt-1">
                                        Due {c.due_date || 'N/A'} · Deliverable: {c.expected_output || c.title}
                                    </p>
                                </div>
                                {c.actual_output && (
                                    <div className="text-xs text-emerald-800 bg-emerald-50 px-2 py-1 rounded">
                                        Delivered: {c.actual_output}
                                    </div>
                                )}
                            </li>
                        ))}
                    </ul>
                </Card>
            )}

            {/* TAB 4: ACTIVITY & AUDIT */}
            {tab === 'activity' && (
                <div className="space-y-6">
                    <Card title="Status History">
                        {history.length === 0 ? (
                            <p className="text-sm text-muted-foreground">No history yet.</p>
                        ) : (
                            <ol className="space-y-3 border-l border-border pl-4">
                                {history.map((entry) => (
                                    <li key={entry.id} className="text-sm">
                                        <span className="font-medium text-foreground">
                                            {entry.from === null ? `Created as ${humanize(entry.to)}` : `${humanize(entry.from)} → ${humanize(entry.to)}`}
                                        </span>
                                        <span className="text-muted-foreground">
                                            {' '}· {entry.at ?? ''} {entry.by ? `· ${entry.by}` : ''}
                                        </span>
                                        {entry.reason && <span className="block text-muted-foreground">{entry.reason}</span>}
                                    </li>
                                ))}
                            </ol>
                        )}
                    </Card>
                    <AuditHistory type="weekly_plan" id={plan.id} />
                </div>
            )}

            {/* DELIVERABLE COMPLETION & SUBMIT MODAL */}
            {submittingItem && (
                <div className="fixed inset-0 z-50 flex items-center justify-center bg-black/50 p-4">
                    <div className="w-full max-w-lg rounded-2xl border border-border bg-card p-6 shadow-xl space-y-4 animate-in fade-in zoom-in-95">
                        <div className="flex items-center justify-between border-b border-border pb-3">
                            <div className="flex items-center gap-2">
                                <CheckCircle2 className="size-5 text-emerald-600" />
                                <h3 className="font-bold text-base text-foreground">Record Deliverable & Submit</h3>
                            </div>
                            <button
                                type="button"
                                onClick={() => setSubmittingItem(null)}
                                className="rounded p-1 text-muted-foreground hover:bg-muted"
                            >
                                <X className="size-5" />
                            </button>
                        </div>

                        <div>
                            <p className="text-xs font-semibold text-muted-foreground uppercase">Task</p>
                            <p className="text-sm font-bold text-foreground mt-0.5">{submittingItem.title}</p>
                        </div>

                        <div className="space-y-4">
                            <FormField
                                label="What tangible deliverable did you complete?"
                                htmlFor="submit_deliverable_result"
                                required
                            >
                                <textarea
                                    id="submit_deliverable_result"
                                    rows={2}
                                    className={inputClass}
                                    placeholder="e.g. Completed customer reconciliation, drafted signed PDF"
                                    value={deliverableResult}
                                    onChange={(e) => setDeliverableResult(e.target.value)}
                                />
                            </FormField>

                            <div className="grid gap-3 sm:grid-cols-2">
                                <FormField label="Completion Date" htmlFor="submit_completion_date">
                                    <input
                                        id="submit_completion_date"
                                        type="date"
                                        className={inputClass}
                                        value={completionDate}
                                        onChange={(e) => setCompletionDate(e.target.value)}
                                    />
                                </FormField>
                                <FormField label="Notes for Manager (Optional)" htmlFor="submit_manager_notes">
                                    <input
                                        id="submit_manager_notes"
                                        type="text"
                                        className={inputClass}
                                        placeholder="e.g. Ready for sign-off"
                                        value={submissionNotes}
                                        onChange={(e) => setSubmissionNotes(e.target.value)}
                                    />
                                </FormField>
                            </div>

                            {/* Evidence File Upload (Optional or Required if marked) */}
                            {can.manageEvidence && (
                                <FormField
                                    label="Attach Document / Evidence"
                                    htmlFor="submit_evidence_file"
                                    required={submittingItem.requires_evidence}
                                    hint={
                                        submittingItem.requires_evidence && submittingItem.evidence.length === 0
                                            ? 'At least one evidence file is required before submitting.'
                                            : undefined
                                    }
                                >
                                    <input
                                        id="submit_evidence_file"
                                        type="file"
                                        className="block w-full text-xs text-muted-foreground file:mr-2 file:rounded-md file:border-0 file:bg-primary/10 file:px-2.5 file:py-1.5 file:text-xs file:font-semibold file:text-primary hover:file:bg-primary/20"
                                        onChange={(e) => setEvidenceFile(e.target.files?.[0] || null)}
                                    />
                                </FormField>
                            )}
                        </div>

                        <div className="flex items-center justify-end gap-2 border-t border-border pt-4">
                            <button
                                type="button"
                                onClick={() => setSubmittingItem(null)}
                                className={linkButton}
                            >
                                Cancel
                            </button>
                            <button
                                type="button"
                                onClick={handleSubmitDeliverable}
                                disabled={!deliverableResult.trim() || submitBusy || (submittingItem.requires_evidence && !evidenceFile && submittingItem.evidence.length === 0)}
                                className={primaryButton}
                            >
                                <Send className="size-3.5 mr-1" />
                                Submit to Manager
                            </button>
                        </div>
                    </div>
                </div>
            )}

            {/* PROGRESS CHECK-IN MODAL */}
            {checkInItem && (
                <div className="fixed inset-0 z-50 flex items-center justify-center bg-black/50 p-4">
                    <div className="w-full max-w-md rounded-2xl border border-border bg-card p-6 shadow-xl space-y-4 animate-in fade-in zoom-in-95">
                        <div className="flex items-center justify-between border-b border-border pb-3">
                            <h3 className="font-bold text-base text-foreground">Progress Check-In</h3>
                            <button
                                type="button"
                                onClick={() => setCheckInItem(null)}
                                className="rounded p-1 text-muted-foreground hover:bg-muted"
                            >
                                <X className="size-5" />
                            </button>
                        </div>

                        <div>
                            <p className="text-xs font-semibold text-muted-foreground uppercase">Task</p>
                            <p className="text-sm font-bold text-foreground mt-0.5">{checkInItem.title}</p>
                        </div>

                        <div className="space-y-3">
                            <div>
                                <label className="block text-xs font-medium text-foreground mb-1">
                                    Progress Percentage (0 - 100%)
                                </label>
                                <input
                                    type="number"
                                    min="0"
                                    max="100"
                                    step="5"
                                    className={inputClass}
                                    value={checkPercent}
                                    onChange={(e) => setCheckPercent(e.target.value)}
                                    placeholder="e.g. 50"
                                />
                            </div>

                            <div>
                                <label className="block text-xs font-medium text-foreground mb-1">
                                    Check-In Notes
                                </label>
                                <textarea
                                    rows={2}
                                    className={inputClass}
                                    placeholder="Brief progress update for this item..."
                                    value={checkNotes}
                                    onChange={(e) => setCheckNotes(e.target.value)}
                                />
                            </div>
                        </div>

                        <div className="flex items-center justify-end gap-2 border-t border-border pt-3">
                            <button
                                type="button"
                                onClick={() => setCheckInItem(null)}
                                className={linkButton}
                            >
                                Cancel
                            </button>
                            <button
                                type="button"
                                onClick={handleProgressCheckIn}
                                disabled={checkBusy}
                                className={primaryButton}
                            >
                                Save Check-In
                            </button>
                        </div>
                    </div>
                </div>
            )}

            {/* MANAGER RETURN / REVISION MODAL */}
            {reviewingItem && (
                <div className="fixed inset-0 z-50 flex items-center justify-center bg-black/50 p-4">
                    <div className="w-full max-w-md rounded-2xl border border-border bg-card p-6 shadow-xl space-y-4 animate-in fade-in zoom-in-95">
                        <div className="flex items-center justify-between border-b border-border pb-3">
                            <h3 className="font-bold text-base text-foreground">Request Revisions</h3>
                            <button
                                type="button"
                                onClick={() => setReviewingItem(null)}
                                className="rounded p-1 text-muted-foreground hover:bg-muted"
                            >
                                <X className="size-5" />
                            </button>
                        </div>

                        <div>
                            <label className="block text-xs font-bold text-foreground mb-1">
                                Feedback for the employee:
                            </label>
                            <textarea
                                rows={3}
                                className={inputClass}
                                placeholder="Explain what changes are needed before this deliverable can be approved..."
                                value={reviewFeedback}
                                onChange={(e) => setReviewFeedback(e.target.value)}
                            />
                        </div>

                        <div className="flex items-center justify-end gap-2 border-t border-border pt-3">
                            <button
                                type="button"
                                onClick={() => setReviewingItem(null)}
                                className={linkButton}
                            >
                                Cancel
                            </button>
                            <button
                                type="button"
                                onClick={handleReturnCommitment}
                                disabled={!reviewFeedback.trim() || reviewBusy}
                                className={dangerButton}
                            >
                                Return for Revisions
                            </button>
                        </div>
                    </div>
                </div>
            )}
        </AccessShell>
    );
}
