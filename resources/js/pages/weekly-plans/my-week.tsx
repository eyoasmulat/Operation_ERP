import { useState, useMemo } from 'react';
import { Link, router, usePage } from '@inertiajs/react';
import { CalendarClock, Clock, CheckCircle2, Target, Check, X } from 'lucide-react';
import AccessShell from '../../components/access/access-shell';
import { Badge, primaryButton, linkButton, inputClass } from '../../components/access/ui';
import WeeklyPlanNav from '../../components/projects/weekly-plan-nav';
import { Card } from '../../components/shadcn/card';
import { Progress } from '../../components/shadcn/progress';
import { humanize, priorityTone } from '../../lib/projects';
import { commitmentStatusTone } from '../../lib/weekly-plans';
import type { TaskNode } from '../../components/weekly-plans/pull-from-tasks-dialog';
import PlannedFromTasksSection from '../../components/weekly-plans/planned-from-tasks-section';

type Commitment = {
    id: number;
    title: string;
    status: string;
    priority: string;
    source?: string | null;
    planned_start_date?: string | null;
    planned_end_date?: string | null;
    part_number?: number | null;
    part_label?: string | null;
    due_date: string | null;
    expected_output?: string | null;
    actual_output?: string | null;
    overdue: boolean;
    progress_percent: number | null;
    check_in_notes?: string | null;
    reviewed_by?: string | null;
    reviewed_at?: string | null;
    review_notes?: string | null;
    estimated_hours: string | number | null;
    requires_evidence: boolean;
    terminal: boolean;
    task_closed: boolean;
    task?: {
        id: number;
        task_number?: string | null;
        title?: string | null;
        status?: string | null;
    } | null;
    plan: {
        id: number;
        plan_number: string | null;
        title: string | null;
        period_start: string | null;
        period_end: string | null;
        scope: string | null;
    };
    can_submit: boolean;
};

type PageProps = {
    commitments: Commitment[];
    active_plan?: {
        id: number;
        plan_number: string | null;
        period_start: string | null;
        period_end: string | null;
    } | null;
    pull_options?: {
        tasks_tree: {
            assigned: TaskNode[];
            owned: TaskNode[];
            reviewing: TaskNode[];
        };
    };
};

const DAYS_CONFIG = [
    { key: 'all', label: 'All Days' },
    { key: '1', label: 'Monday', short: 'Mon', dayIndex: 1 },
    { key: '2', label: 'Tuesday', short: 'Tue', dayIndex: 2 },
    { key: '3', label: 'Wednesday', short: 'Wed', dayIndex: 3 },
    { key: '4', label: 'Thursday', short: 'Thu', dayIndex: 4 },
    { key: '5', label: 'Friday', short: 'Fri', dayIndex: 5 },
    { key: '6', label: 'Saturday', short: 'Sat', dayIndex: 6 },
    { key: 'other', label: 'Other', short: 'Other', dayIndex: -1 },
] as const;

function Stat({ label, value, hot = false }: { label: string; value: number; hot?: boolean }) {
    return (
        <div className="rounded-2xl border border-border bg-card px-5 py-4">
            <p className={`text-2xl font-bold tracking-tight ${hot ? 'text-brand-amber-ink' : ''}`}>{value}</p>
            <p className="mt-0.5 text-sm text-muted-foreground">{label}</p>
        </div>
    );
}

function getCommitmentDayKey(dueDate: string | null): string {
    if (!dueDate) return 'other';
    const date = new Date(dueDate + 'T00:00:00');
    if (isNaN(date.getTime())) return 'other';
    const day = date.getDay();
    if (day >= 1 && day <= 6) {
        return String(day);
    }
    return 'other';
}

function toIsoDate(d: Date): string {
    return d.toISOString().split('T')[0];
}

function addDaysIso(d: Date, days: number): string {
    const next = new Date(d);
    next.setDate(d.getDate() + days);
    return toIsoDate(next);
}

export default function WeeklyPlanMyWeek() {
    const { commitments, active_plan } = usePage<PageProps>().props;
    const [selectedDay, setSelectedDay] = useState<string>('all');

    // Modals state for check-in & deliverable submission
    const [checkInItem, setCheckInItem] = useState<Commitment | null>(null);
    const [checkPercent, setCheckPercent] = useState('');
    const [checkNotes, setCheckNotes] = useState('');
    const [checkBusy, setCheckBusy] = useState(false);

    const [submittingItem, setSubmittingItem] = useState<Commitment | null>(null);
    const [deliverableResult, setDeliverableResult] = useState('');
    const [submissionNotes, setSubmissionNotes] = useState('');
    const [submitBusy, setSubmitBusy] = useState(false);

    const pulledCommitments = useMemo(() => commitments.filter((c) => c.source === 'task_pull'), [commitments]);
    const manualCommitments = useMemo(() => commitments.filter((c) => c.source !== 'task_pull'), [commitments]);

    const overdue = commitments.filter((c) => c.overdue).length;
    const ready = commitments.filter((c) => c.can_submit || (c.task_closed && !c.terminal && c.status !== 'submitted')).length;
    const open = commitments.filter((c) => !c.terminal).length;

    const grouped = useMemo(() => {
        const map: Record<string, Commitment[]> = {
            '1': [],
            '2': [],
            '3': [],
            '4': [],
            '5': [],
            '6': [],
            other: [],
        };
        for (const c of commitments) {
            if (c.source === 'task_pull') continue;
            const key = getCommitmentDayKey(c.due_date);
            if (!map[key]) {
                map[key] = [];
            }
            map[key].push(c);
        }
        return map;
    }, [commitments]);

    const activeDays = DAYS_CONFIG.filter((d) => d.key !== 'all');

    const weekDays = useMemo(() => {
        const startStr = active_plan?.period_start;
        const baseDate = startStr ? new Date(startStr + 'T00:00:00') : new Date();
        const dayOfWeek = baseDate.getDay();
        const monOffset = dayOfWeek === 0 ? -6 : 1 - dayOfWeek;
        const monday = new Date(baseDate);
        monday.setDate(baseDate.getDate() + monOffset);

        return [
            { key: '1', label: 'Monday', short: 'Mon', date: toIsoDate(monday), dayIndex: 1 },
            { key: '2', label: 'Tuesday', short: 'Tue', date: addDaysIso(monday, 1), dayIndex: 2 },
            { key: '3', label: 'Wednesday', short: 'Wed', date: addDaysIso(monday, 2), dayIndex: 3 },
            { key: '4', label: 'Thursday', short: 'Thu', date: addDaysIso(monday, 3), dayIndex: 4 },
            { key: '5', label: 'Friday', short: 'Fri', date: addDaysIso(monday, 4), dayIndex: 5 },
            { key: '6', label: 'Saturday', short: 'Sat', date: addDaysIso(monday, 5), dayIndex: 6 },
        ];
    }, [active_plan]);

    function handleStartCommitment(commitmentId: number, planId: number) {
        router.post(`/weekly-plans/${planId}/commitments/${commitmentId}/start`, {}, { preserveScroll: true });
    }

    function handleProgressCheckIn() {
        if (!checkInItem) return;
        setCheckBusy(true);
        router.post(
            `/weekly-plans/${checkInItem.plan.id}/commitments/${checkInItem.id}/check-in`,
            {
                progress_percent: checkPercent === '' ? null : Number(checkPercent),
                notes: checkNotes.trim(),
            } as never,
            {
                preserveScroll: true,
                onSuccess: () => {
                    setCheckInItem(null);
                    setCheckPercent('');
                    setCheckNotes('');
                },
                onFinish: () => setCheckBusy(false),
            },
        );
    }

    function handleSubmitDeliverable() {
        if (!submittingItem) return;
        setSubmitBusy(true);

        router.post(
            `/weekly-plans/${submittingItem.plan.id}/commitments/${submittingItem.id}/actual`,
            {
                actual_output: deliverableResult.trim() || submittingItem.expected_output || submittingItem.title,
                actual_completed_date: toIsoDate(new Date()),
            } as never,
            {
                preserveScroll: true,
                onSuccess: () => {
                    router.post(
                        `/weekly-plans/${submittingItem.plan.id}/commitments/${submittingItem.id}/submit`,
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
                            },
                        },
                    );
                },
                onError: () => setSubmitBusy(false),
            },
        );
    }

    return (
        <AccessShell title="My week" description="Commitments assigned to you on active weekly plans.">
            <WeeklyPlanNav current="my-week" />

            <div className="grid gap-4 sm:grid-cols-3">
                <Stat label="Open commitments" value={open} />
                <Stat label="Overdue" value={overdue} hot={overdue > 0} />
                <Stat label="Ready to submit" value={ready} />
            </div>

            {/* Planned from tasks section */}
            {pulledCommitments.length > 0 && (
                <PlannedFromTasksSection
                    commitments={pulledCommitments}
                    days={weekDays}
                    canSubmit={true}
                    onStart={(id) => {
                        const c = commitments.find((item) => item.id === id);
                        if (c) handleStartCommitment(id, c.plan.id);
                    }}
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
                        setSubmissionNotes('');
                    }}
                />
            )}

            {/* Daily View: Mon - Sat (Leaves out source = task_pull entries) */}
            <div className="space-y-4 pt-2">
                <div className="flex items-center justify-between border-b border-border pb-2">
                    <h3 className="text-sm font-bold tracking-tight text-foreground">
                        Daily Commitments
                    </h3>
                </div>

                {/* Day Selector Pills */}
                <div className="flex flex-wrap items-center gap-1.5 border-b border-border pb-3">
                    <button
                        type="button"
                        onClick={() => setSelectedDay('all')}
                        className={`rounded-lg px-3 py-1.5 text-xs font-semibold transition-colors ${
                            selectedDay === 'all'
                                ? 'bg-primary text-primary-foreground'
                                : 'bg-card text-muted-foreground hover:bg-muted hover:text-foreground'
                        }`}
                    >
                        All Week ({manualCommitments.length})
                    </button>
                    {activeDays.map((day) => {
                        const count = grouped[day.key]?.length || 0;
                        if (day.key === 'other' && count === 0) return null;
                        return (
                            <button
                                key={day.key}
                                type="button"
                                onClick={() => setSelectedDay(day.key)}
                                className={`inline-flex items-center gap-1.5 rounded-lg px-3 py-1.5 text-xs font-semibold transition-colors ${
                                    selectedDay === day.key
                                        ? 'bg-primary text-primary-foreground'
                                        : 'bg-card text-muted-foreground hover:bg-muted hover:text-foreground'
                                }`}
                            >
                                <span>{day.label}</span>
                                <span
                                    className={`rounded-full px-1.5 py-0.2 text-[10px] ${
                                        selectedDay === day.key
                                            ? 'bg-primary-foreground/20 text-primary-foreground'
                                            : 'bg-muted text-muted-foreground'
                                    }`}
                                >
                                    {count}
                                </span>
                            </button>
                        );
                    })}
                </div>

                {manualCommitments.length === 0 ? (
                    <Card className="px-6 py-10 text-center text-sm text-muted-foreground">
                        No manual daily commitments for this week.
                    </Card>
                ) : selectedDay === 'all' ? (
                    <div className="space-y-6">
                        {activeDays.map((day) => {
                            const dayCommitments = grouped[day.key] || [];
                            if (dayCommitments.length === 0 && day.key === 'other') return null;
                            return (
                                <section key={day.key} className="space-y-3">
                                    <div className="flex items-center justify-between border-b border-border pb-1.5">
                                        <h3 className="text-sm font-bold tracking-tight text-foreground flex items-center gap-2">
                                            <span>{day.label}</span>
                                            <span className="text-xs font-normal text-muted-foreground">
                                                ({dayCommitments.length}{' '}
                                                {dayCommitments.length === 1 ? 'item' : 'items'})
                                            </span>
                                        </h3>
                                    </div>
                                    {dayCommitments.length === 0 ? (
                                        <p className="text-xs text-muted-foreground italic py-2">
                                            No commitments scheduled for {day.label}.
                                        </p>
                                    ) : (
                                        <ul className="grid gap-4 lg:grid-cols-2">
                                            {dayCommitments.map((c) => (
                                                <CommitmentCard key={c.id} c={c} />
                                            ))}
                                        </ul>
                                    )}
                                </section>
                            );
                        })}
                    </div>
                ) : (
                    <div>
                        {(grouped[selectedDay] || []).length === 0 ? (
                            <Card className="px-6 py-10 text-center text-sm text-muted-foreground">
                                No commitments scheduled for this day.
                            </Card>
                        ) : (
                            <ul className="grid gap-4 lg:grid-cols-2">
                                {(grouped[selectedDay] || []).map((c) => (
                                    <CommitmentCard key={c.id} c={c} />
                                ))}
                            </ul>
                        )}
                    </div>
                )}
            </div>

            {/* Deliverable Completion Modal */}
            {submittingItem && (
                <div className="fixed inset-0 z-50 flex items-center justify-center bg-black/50 p-4">
                    <div className="w-full max-w-lg rounded-2xl border border-border bg-card p-6 shadow-xl space-y-4 animate-in fade-in zoom-in-95">
                        <div className="flex items-center justify-between border-b border-border pb-3">
                            <div className="flex items-center gap-2">
                                <CheckCircle2 className="size-5 text-emerald-600" />
                                <h3 className="font-bold text-base text-foreground">Complete Deliverable & Submit</h3>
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
                            <p className="text-xs font-semibold text-muted-foreground uppercase">Commitment</p>
                            <p className="text-sm font-bold text-foreground mt-0.5">{submittingItem.title}</p>
                        </div>
                        <div className="space-y-3">
                            <div>
                                <label className="block text-xs font-bold text-foreground mb-1">
                                    Actual Deliverable Output <span className="text-primary">*</span>
                                </label>
                                <textarea
                                    rows={2}
                                    className="w-full rounded-lg border border-border bg-background p-2.5 text-xs text-foreground focus:ring-1 focus:ring-primary"
                                    value={deliverableResult}
                                    onChange={(e) => setDeliverableResult(e.target.value)}
                                    placeholder="Describe tangible deliverable completed..."
                                />
                            </div>
                            <div>
                                <label className="block text-xs font-medium text-foreground mb-1">Submission Notes</label>
                                <textarea
                                    rows={2}
                                    className="w-full rounded-lg border border-border bg-background p-2.5 text-xs text-foreground focus:ring-1 focus:ring-primary"
                                    value={submissionNotes}
                                    onChange={(e) => setSubmissionNotes(e.target.value)}
                                    placeholder="Optional note..."
                                />
                            </div>
                        </div>
                        <div className="flex items-center justify-end gap-2 border-t border-border pt-4">
                            <button type="button" onClick={() => setSubmittingItem(null)} className={linkButton}>
                                Cancel
                            </button>
                            <button
                                type="button"
                                onClick={handleSubmitDeliverable}
                                disabled={!deliverableResult.trim() || submitBusy}
                                className={primaryButton}
                            >
                                <Check className="size-3.5 mr-1" />
                                {submitBusy ? 'Submitting...' : 'Submit to Manager'}
                            </button>
                        </div>
                    </div>
                </div>
            )}

            {/* Check-in Modal */}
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
                            <p className="text-xs font-semibold text-muted-foreground uppercase">Commitment</p>
                            <p className="text-sm font-bold text-foreground mt-0.5">{checkInItem.title}</p>
                        </div>
                        <div className="space-y-3">
                            <div>
                                <label className="block text-xs font-medium text-foreground mb-1">Progress Percentage (0–100)</label>
                                <input
                                    type="number"
                                    min="0"
                                    max="100"
                                    className="w-full rounded-lg border border-border bg-background p-2.5 text-xs text-foreground"
                                    value={checkPercent}
                                    onChange={(e) => setCheckPercent(e.target.value)}
                                    placeholder="e.g. 50"
                                />
                            </div>
                            <div>
                                <label className="block text-xs font-medium text-foreground mb-1">Notes</label>
                                <textarea
                                    rows={2}
                                    className="w-full rounded-lg border border-border bg-background p-2.5 text-xs text-foreground"
                                    value={checkNotes}
                                    onChange={(e) => setCheckNotes(e.target.value)}
                                    placeholder="Optional note on status..."
                                />
                            </div>
                        </div>
                        <div className="flex items-center justify-end gap-2 border-t border-border pt-4">
                            <button type="button" onClick={() => setCheckInItem(null)} className={linkButton}>
                                Cancel
                            </button>
                            <button
                                type="button"
                                onClick={handleProgressCheckIn}
                                disabled={checkPercent === '' || checkBusy}
                                className={primaryButton}
                            >
                                {checkBusy ? 'Saving...' : 'Save Check-In'}
                            </button>
                        </div>
                    </div>
                </div>
            )}
        </AccessShell>
    );
}

function CommitmentCard({ c }: { c: Commitment }) {
    return (
        <li>
            <Card className="h-full p-5 transition-colors hover:border-[#c9daf4] hover:bg-[#f8fbff]">
                <div className="flex flex-wrap items-center gap-2">
                    <Badge tone={commitmentStatusTone(c.status)}>{humanize(c.status)}</Badge>
                    <Badge tone={priorityTone(c.priority)}>{humanize(c.priority)}</Badge>
                    {c.overdue && <Badge tone="red">overdue</Badge>}
                    {c.task_closed && !c.terminal && c.status !== 'submitted' && (
                        <Badge tone="green">task closed, ready to submit</Badge>
                    )}
                </div>

                <Link href={`/weekly-plans/${c.plan.id}`} className="mt-3 block text-base font-semibold hover:text-primary">
                    {c.title}
                </Link>
                <p className="mt-1 text-sm text-muted-foreground">
                    <span className="font-mono text-xs">{c.plan.plan_number}</span>
                    {c.plan.scope ? ` · ${c.plan.scope}` : ''}
                </p>

                {c.expected_output && (
                    <div className="mt-3 flex items-start gap-1.5 text-xs text-foreground bg-muted/50 p-2 rounded-md">
                        <Target className="size-3.5 text-primary shrink-0 mt-0.5" />
                        <div>
                            <span className="font-semibold text-muted-foreground">Expected deliverable:</span> {c.expected_output}
                        </div>
                    </div>
                )}

                {c.actual_output && (
                    <div className="mt-1.5 flex items-start gap-1.5 text-xs text-emerald-900 bg-emerald-50 dark:bg-emerald-950/30 p-2 rounded-md">
                        <CheckCircle2 className="size-3.5 text-emerald-600 shrink-0 mt-0.5" />
                        <div>
                            <span className="font-semibold text-emerald-700">Actual deliverable:</span> {c.actual_output}
                        </div>
                    </div>
                )}

                {c.progress_percent !== null && (
                    <div className="mt-4 flex items-center gap-3">
                        <Progress value={c.progress_percent} aria-label={`${c.title} progress`} />
                        <span className="text-xs font-semibold text-muted-foreground">{c.progress_percent}%</span>
                    </div>
                )}

                {(c.reviewed_by || c.reviewed_at || c.review_notes) &&
                    (c.status === 'approved' || c.status === 'returned' || Boolean(c.review_notes)) && (
                        <div
                            className={
                                c.status === 'approved'
                                    ? 'mt-3 rounded-lg border border-emerald-200 bg-emerald-50/70 px-3 py-2 text-xs text-emerald-700'
                                    : 'mt-3 rounded-lg border border-amber-200 bg-amber-50/70 px-3 py-2 text-xs text-amber-800'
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
                                <p className={c.reviewed_by || c.reviewed_at ? 'mt-0.5' : 'font-medium'}>
                                    Manager Feedback: {c.review_notes}
                                </p>
                            )}
                        </div>
                    )}

                <div className="mt-4 flex flex-wrap items-center gap-x-5 gap-y-1 text-xs text-muted-foreground">
                    {c.due_date && (
                        <span className="inline-flex items-center gap-1.5">
                            <CalendarClock className="size-3.5" aria-hidden /> Due {c.due_date}
                        </span>
                    )}
                    {c.estimated_hours !== null && (
                        <span className="inline-flex items-center gap-1.5">
                            <Clock className="size-3.5" aria-hidden /> {c.estimated_hours}h
                        </span>
                    )}
                    {c.requires_evidence && <span>Evidence required</span>}
                </div>
            </Card>
        </li>
    );
}
