import { FormEvent, ReactNode, useState } from 'react';
import { Link, router, useForm, usePage } from '@inertiajs/react';
import { MoreHorizontal, Pencil, Plus, AlertTriangle, CheckCircle2, Clock, ArrowRight } from 'lucide-react';
import AccessShell from '../../components/access/access-shell';
import DetailHeader, { Avatar } from '../../components/common/detail-header';
import YajraTable, { type YajraColumn } from '../../components/common/yajra-table';
import { Button } from '../../components/shadcn/button';
import { DropdownMenu, DropdownMenuContent, DropdownMenuItem, DropdownMenuTrigger } from '../../components/shadcn/dropdown-menu';
import { useTab } from '../../hooks/use-tab';
import { Badge, Card, Field, dangerButton, inputClass, linkButton, primaryButton, selectClass } from '../../components/access/ui';
import { humanize, priorityTone } from '../../lib/projects';
import { taskStatusTone } from '../../lib/tasks';
import { SearchableSelect } from '../../components/common/searchable-select';
import AuditHistory from '@/components/audit/audit-history';
import LinkedDocuments from '@/components/documents/linked-documents';

type DependencyRow = {
    id: number | null;
    task_id: number | null;
    task_number: string | null;
    title: string | null;
    status: string | null;
    status_label: string | null;
    is_completed?: boolean;
    due_date?: string | null;
    restricted: boolean;
};

type TaskShowProps = {
    task: {
        id: number;
        task_number: string;
        title: string;
        description: string | null;
        project: { id: number; label: string } | null;
        parent_task: { id: number; label: string } | null;
        subtasks: { id: number; task_number: string; title: string; status: string; status_label: string; due_date: string | null; progress_weight?: number }[];
        task_category_id?: number | null;
        category_name?: string | null;
        progress_weight: number;
        weight_source?: 'category' | 'manual' | 'default' | null;
        leaf_weight_rollup?: { done: number; total: number; leaf_count: number; is_parent: boolean };
        has_subtasks: boolean;
        milestone: string | null;
        deliverable: string | null;
        unit: string | null;
        owner: string | null;
        assignee: string | null;
        reviewer: string | null;
        collaborators: string[];
        estimated_hours: string | null;
        actual_duration_hours?: string | null;
        expected_output: string | null;
        original_due_date: string | null;
        delay_days: number | null;
        delay_days_original: number | null;
        delay_reason: string | null;
        priority: string;
        status: string;
        status_label: string;
        start_date: string | null;
        due_date: string | null;
        completed_at: string | null;
        overdue: boolean;
        due_soon: boolean;
        closed: boolean;
        locked: boolean;
        is_recurring?: boolean;
        recurrence_pattern?: string | null;
        recurrence_interval?: number;
        recurrence_days_of_week?: number[];
        recurrence_ends_at?: string | null;
        next_recurrence_date?: string | null;
        last_recurrence_at?: string | null;
        recurring_parent?: { id: number; task_number: string; title: string } | null;
        recurring_instances?: { id: number; task_number: string; title: string; status: string; status_label: string; due_date: string | null }[];
    };
    progress: { percent: number | null; done: number; total: number; subtasks_done: number; subtasks_total: number; basis: 'checklist' | 'subtasks' };
    next_statuses: { key: string; label: string; decision: 'review' | 'approval' | null; allowed: boolean; needs_reviewer: boolean }[];
    reason_required: string[];
    checklist: { id: number; title: string; is_done: boolean }[];
    attachments: { id: number; title: string; original_name: string; size: number; uploaded_by: string | null }[];
    attachment_rules: { max_kb: number; mimes: string[] };
    dependencies: { depends_on: DependencyRow[]; required_by: DependencyRow[] };
    dependency_options: { id: number; label: string }[];
    history: { id: number; from: string | null; to: string; reason: string | null; decision: string | null; by: string | null; at: string | null }[];
    activity_timeline?: {
        key: string;
        kind: 'status' | 'reviewer' | 'estimate';
        title: string;
        badge: string | null;
        badge_tone: 'green' | 'red' | 'indigo' | 'amber' | 'slate' | null;
        details: string | null;
        by: string | null;
        at: string | null;
    }[];
    delay_reason_status: string[];
    comments: { id: number; body: string; by: string | null; at: string | null }[];
    deadline_changes: {
        id: number;
        from: string;
        to: string;
        reason: string;
        status: 'pending' | 'approved' | 'rejected';
        requested_by: string | null;
        decided_by: string | null;
        decided_at: string | null;
        note: string | null;
        at: string | null;
    }[];
    related_tickets: { id: number; ticket_number: string; title: string; status: string; status_label: string; type: string | null; kind: string | null }[];
    categories?: { id: number; name: string; weight: number; is_active: boolean }[];
    can: { update: boolean; estimate?: boolean; changeStatus: boolean; tick: boolean; comment: boolean; requestDeadline: boolean; decideDeadline: boolean; createTicket: boolean; addSubtask: boolean };
};

function Detail({ label, children }: { label: string; children: ReactNode }) {
    return (
        <div>
            <dt className="text-xs font-medium uppercase tracking-wide text-slate-500">{label}</dt>
            <dd className="mt-1 text-sm text-slate-900">{children || <span className="text-slate-400">Not set</span>}</dd>
        </div>
    );
}

const ticketColumns: YajraColumn[] = [
    { data: 'title', title: 'Ticket' },
    { data: 'owner', title: 'Owner', searchable: false },
    { data: 'status', title: 'Status', searchable: false },
    { data: 'priority', title: 'Priority', searchable: false },
    { data: 'actions', title: '', orderable: false, searchable: false, className: 'text-right' },
];

export default function TaskShow() {
    const { task, progress, next_statuses, reason_required, delay_reason_status, checklist, attachments, attachment_rules, dependencies, dependency_options, history, activity_timeline, comments, deadline_changes, categories = [], can } = usePage<TaskShowProps>().props;
    const timelineEntries =
        activity_timeline ??
        history.map((entry) => ({
            key: `status-${entry.id}`,
            kind: 'status' as const,
            title: entry.from === null ? `Created as ${entry.to}` : `${entry.from} → ${entry.to}`,
            badge: entry.decision ? humanize(entry.decision) : null,
            badge_tone: entry.decision === 'approved' ? ('green' as const) : entry.decision === 'returned' || entry.decision === 'rejected' ? ('red' as const) : entry.decision ? ('indigo' as const) : null,
            details: entry.reason,
            by: entry.by,
            at: entry.at,
        }));
    const base = `/tasks/${task.id}`;
    const [tab, setTab] = useTab(['overview', 'work', 'deadlines', 'files', 'discussion', 'tickets', 'activity']);

    const statusForm = useForm({ status: '', reason: '' });
    const estimateForm = useForm({
        task_category_id: task.task_category_id ? String(task.task_category_id) : '',
        progress_weight: task.weight_source ? String(task.progress_weight) : '',
        estimated_hours: task.estimated_hours ?? '',
    });
    const checklistForm = useForm({ title: '' });
    const attachmentForm = useForm<{ title: string; file: File | null }>({ title: '', file: null });
    const dependencyForm = useForm({ depends_on_task_id: '' });
    const commentForm = useForm({ body: '' });
    const deadlineForm = useForm({ to_date: '', reason: '' });
    const [justUpdatedStatus, setJustUpdatedStatus] = useState<string | null>(null);

    function submitEstimate(event: FormEvent<HTMLFormElement>) {
        event.preventDefault();
        estimateForm.post(`${base}/estimate`, { preserveScroll: true });
    }

    function handleShowCategoryChange(nextId: string) {
        estimateForm.setData('task_category_id', nextId);
        if (nextId !== '') {
            const cat = categories.find((c) => String(c.id) === nextId);
            if (cat) {
                estimateForm.setData('progress_weight', String(cat.weight));
            }
        }
    }

    function changeStatus(event: FormEvent<HTMLFormElement>) {
        event.preventDefault();
        const selectedLabel = next_statuses.find((item) => item.key === statusForm.data.status)?.label ?? statusForm.data.status;
        statusForm.post(`${base}/status`, {
            preserveScroll: true,
            onSuccess: () => {
                statusForm.reset();
                setJustUpdatedStatus(selectedLabel);
                setTimeout(() => setJustUpdatedStatus(null), 6000);
            },
        });
    }

    const late = task.due_date !== null && task.due_date < new Date().toISOString().slice(0, 10) && !task.delay_reason;
    const chosen = next_statuses.find((item) => item.key === statusForm.data.status);
    const reasonNeeded = reason_required.includes(statusForm.data.status) || (late && delay_reason_status.includes(statusForm.data.status));

    return (
        <AccessShell title={task.title} hideHeader>
            <DetailHeader
                breadcrumbs={[
                    { label: 'Operations' },
                    { label: 'Tasks', href: '/tasks' },
                    ...(task.project ? [{ label: task.project.label, href: `/projects/${task.project.id}` }] : []),
                    { label: task.task_number },
                ]}
                avatar={task.title}
                title={task.title}
                badges={
                    <>
                        <Badge tone={taskStatusTone(task.status)}>{task.status_label}</Badge>
                        <Badge tone={priorityTone(task.priority)}>{humanize(task.priority)} priority</Badge>
                        {task.overdue && <Badge tone="red">overdue</Badge>}
                        {task.due_soon && <Badge tone="amber">due soon</Badge>}
                        {task.is_recurring && <Badge tone="teal">Repeats {task.recurrence_pattern}</Badge>}
                        {task.recurring_parent && (
                            <Link href={`/tasks/${task.recurring_parent.id}`}>
                                <Badge tone="teal">From {task.recurring_parent.task_number}</Badge>
                            </Link>
                        )}
                    </>
                }
                meta={
                    <>
                        <span className="font-mono text-xs">{task.task_number}</span>
                        {task.project && <> · {task.project.label}</>}
                        {task.due_date && <> · Due {task.due_date}</>}
                        {progress.percent !== null && <> · {progress.percent}% complete</>}
                    </>
                }
                actions={
                    <>
                        {task.assignee && (
                            <span className="inline-flex items-center gap-2 text-sm text-muted-foreground">
                                <Avatar name={task.assignee} /> {task.assignee}
                            </span>
                        )}
                        {can.update && (
                            <Button variant="outline" asChild>
                                <Link href={`${base}/edit`}>
                                    <Pencil /> Edit
                                </Link>
                            </Button>
                        )}
                        <DropdownMenu>
                            <DropdownMenuTrigger asChild>
                                <Button variant="outline" size="icon" aria-label="More actions">
                                    <MoreHorizontal />
                                </Button>
                            </DropdownMenuTrigger>
                            <DropdownMenuContent align="end">
                                {can.addSubtask && (
                                    <DropdownMenuItem onSelect={() => router.visit(`/tasks/create?${task.project ? `project=${task.project.id}&` : ''}parent=${task.id}`)}>
                                        <Plus /> Add subtask
                                    </DropdownMenuItem>
                                )}
                                {can.createTicket && <DropdownMenuItem onSelect={() => router.visit(`/tickets/create?task=${task.id}`)}>Report ticket</DropdownMenuItem>}
                                {task.project && <DropdownMenuItem onSelect={() => router.visit(`/projects/${task.project?.id}`)}>Open project</DropdownMenuItem>}
                            </DropdownMenuContent>
                        </DropdownMenu>
                    </>
                }
                tabs={[
                    { key: 'overview', label: 'Overview' },
                    { key: 'work', label: 'Work', count: task.subtasks.length + checklist.length },
                    { key: 'deadlines', label: 'Deadlines', count: deadline_changes.length },
                    { key: 'files', label: 'Files', count: attachments.length },
                    { key: 'discussion', label: 'Discussion', count: comments.length },
                    { key: 'tickets', label: 'Tickets' },
                    { key: 'activity', label: 'Activity', count: timelineEntries.length },
                ]}
                activeTab={tab}
                onTabChange={setTab}
            />

            {tab === 'overview' && (
                <>
                    {task.locked && (
                        <p className="rounded-lg bg-slate-50 px-3 py-2 text-sm text-slate-700 ring-1 ring-slate-200">The project of this task is closed or archived, so the task is read-only.</p>
                    )}
                    <Card title="Details">
                        <dl className="grid gap-4 sm:grid-cols-3">
                            <Detail label="Project">
                                {task.project && (
                                    <Link href={`/projects/${task.project.id}`} className={linkButton}>
                                        {task.project.label}
                                    </Link>
                                )}
                            </Detail>
                            <Detail label="Parent task">
                                {task.parent_task && <Link href={`/tasks/${task.parent_task.id}`} className="text-[#0057C6] hover:text-[#004AAD]">{task.parent_task.label}</Link>}
                            </Detail>
                            <Detail label="Milestone">{task.milestone}</Detail>
                            <Detail label="Deliverable">{task.deliverable}</Detail>
                            <Detail label="Owner">{task.owner}</Detail>
                            <Detail label="Assignee">{task.assignee}</Detail>
                            <Detail label="Reviewer / approver">{task.reviewer}</Detail>
                            <Detail label="Collaborators">{task.collaborators.join(', ')}</Detail>
                            <Detail label="Category">{task.category_name}</Detail>
                            <Detail label="Progress weight">
                                {task.has_subtasks ? (
                                    <span>
                                        {task.leaf_weight_rollup?.done ?? 0} / {task.leaf_weight_rollup?.total ?? 0}{' '}
                                        <span className="text-xs text-slate-500">
                                            (rolled up from {task.leaf_weight_rollup?.leaf_count ?? 0} leaf subtask
                                            {(task.leaf_weight_rollup?.leaf_count ?? 0) === 1 ? '' : 's'})
                                        </span>
                                    </span>
                                ) : (
                                    <span className="inline-flex flex-wrap items-center gap-1.5">
                                        <span className="font-semibold tabular-nums">{task.progress_weight} / 100</span>
                                        <span className="rounded-full bg-slate-100 px-2 py-0.5 text-[11px] font-medium text-slate-600">
                                            {task.weight_source === 'category'
                                                ? 'Category snapshot'
                                                : task.weight_source === 'manual'
                                                  ? 'Manual'
                                                  : task.weight_source === 'default'
                                                    ? 'Default (unestimated)'
                                                    : 'Default (not sized yet)'}
                                        </span>
                                    </span>
                                )}
                            </Detail>
                            <Detail label="Estimated effort">{task.estimated_hours === null ? null : `${task.estimated_hours} h`}</Detail>
                            <Detail label="Actual active duration">
                                {task.actual_duration_hours === null || task.actual_duration_hours === undefined
                                    ? null
                                    : `${task.actual_duration_hours} h`}
                            </Detail>
                            <Detail label="Unit">{task.unit}</Detail>
                            <Detail label="Start date">{task.start_date}</Detail>
                            <Detail label="Current deadline">{task.due_date}</Detail>
                            <Detail label="Original deadline">{task.original_due_date}</Detail>
                            <Detail label="Actual completion">{task.completed_at}</Detail>
                            <Detail label="Delay">
                                {task.delay_days === null
                                    ? null
                                    : task.delay_days === 0 && (task.delay_days_original ?? 0) === 0
                                        ? 'On time'
                                        : `${task.delay_days} day(s) late vs current deadline, ${task.delay_days_original ?? 0} vs original`}
                            </Detail>
                            <Detail label="Delay reason">{task.delay_reason}</Detail>
                            <div className="sm:col-span-3">
                                <Detail label="Expected output">{task.expected_output}</Detail>
                            </div>
                            <div className="sm:col-span-3">
                                <Detail label="Description">{task.description}</Detail>
                            </div>
                        </dl>
                    </Card>
                    {can.estimate && (
                        <Card
                            title="Reviewer sizing"
                            description={
                                task.has_subtasks
                                    ? 'This parent task derives its progress weight automatically from its leaf subtasks. You may still record optional planned effort.'
                                    : 'Set a task category (which freezes its weight snapshot) or enter a manual weight (1–100) and optional planned hours.'
                            }
                        >
                            <form onSubmit={submitEstimate} className="space-y-4">
                                {task.has_subtasks ? (
                                    <div className="grid gap-4 sm:grid-cols-2 sm:items-end">
                                        <div className="rounded-xl border border-blue-200 bg-blue-50/70 px-4 py-3 text-xs text-blue-900">
                                            <strong>Subtask rollup:</strong> {task.leaf_weight_rollup?.done ?? 0} / {task.leaf_weight_rollup?.total ?? 0}{' '}
                                            completed across {task.leaf_weight_rollup?.leaf_count ?? 0} leaf subtask(s).
                                        </div>
                                        <Field label="Estimated effort in hours (optional)" htmlFor="show_estimated_hours" error={estimateForm.errors.estimated_hours}>
                                            <input
                                                id="show_estimated_hours"
                                                type="number"
                                                min="0"
                                                step="0.5"
                                                placeholder="e.g. 8"
                                                className={inputClass}
                                                value={estimateForm.data.estimated_hours}
                                                onChange={(e) => estimateForm.setData('estimated_hours', e.target.value)}
                                            />
                                        </Field>
                                    </div>
                                ) : (
                                    <div className="grid gap-4 sm:grid-cols-3">
                                        <Field label="Task category (optional)" htmlFor="show_task_category_id" error={estimateForm.errors.task_category_id}>
                                            <select
                                                id="show_task_category_id"
                                                className={selectClass}
                                                value={estimateForm.data.task_category_id}
                                                onChange={(e) => handleShowCategoryChange(e.target.value)}
                                            >
                                                <option value="">— Custom / no category —</option>
                                                {categories.map((c) => (
                                                    <option key={c.id} value={String(c.id)}>
                                                        {c.name} (weight {c.weight})
                                                    </option>
                                                ))}
                                            </select>
                                        </Field>
                                        <Field label="Progress weight (1–100)" htmlFor="show_progress_weight" error={estimateForm.errors.progress_weight}>
                                            <input
                                                id="show_progress_weight"
                                                type="number"
                                                min="1"
                                                max="100"
                                                step="1"
                                                placeholder="1 (default)"
                                                className={inputClass}
                                                value={estimateForm.data.progress_weight}
                                                onChange={(e) => estimateForm.setData('progress_weight', e.target.value)}
                                            />
                                        </Field>
                                        <Field label="Estimated effort in hours (optional)" htmlFor="show_estimated_hours" error={estimateForm.errors.estimated_hours}>
                                            <input
                                                id="show_estimated_hours"
                                                type="number"
                                                min="0"
                                                step="0.5"
                                                placeholder="e.g. 8"
                                                className={inputClass}
                                                value={estimateForm.data.estimated_hours}
                                                onChange={(e) => estimateForm.setData('estimated_hours', e.target.value)}
                                            />
                                        </Field>
                                    </div>
                                )}
                                <div className="flex justify-end">
                                    <button type="submit" disabled={estimateForm.processing} className={primaryButton}>
                                        {estimateForm.processing ? 'Saving…' : 'Save sizing'}
                                    </button>
                                </div>
                            </form>
                        </Card>
                    )}
                    {(task.is_recurring || task.recurring_parent) && (
                        <Card title="Recurrence schedule" description={task.is_recurring ? "This task generates recurring occurrences automatically." : "This task is an instance spawned by a recurring parent."}>
                            {task.is_recurring && (
                                <div className="space-y-4">
                                    <dl className="grid gap-4 sm:grid-cols-4">
                                        <Detail label="Frequency">{humanize(task.recurrence_pattern ?? 'weekly')}</Detail>
                                        <Detail label="Interval">{`Every ${task.recurrence_interval ?? 1} cycle(s)`}</Detail>
                                        <Detail label="Next run date">{task.next_recurrence_date ?? 'Schedule complete'}</Detail>
                                        <Detail label="Recurrence ends">{task.recurrence_ends_at ?? 'Indefinite'}</Detail>
                                    </dl>

                                    {task.recurring_instances && task.recurring_instances.length > 0 && (
                                        <div className="mt-4 border-t border-slate-100 pt-3">
                                            <h4 className="text-xs font-semibold uppercase tracking-wider text-slate-500 mb-2">Generated Occurrences ({task.recurring_instances.length})</h4>
                                            <div className="divide-y divide-slate-100 rounded-lg border border-slate-200 overflow-hidden">
                                                {task.recurring_instances.map((inst) => (
                                                    <div key={inst.id} className="flex items-center justify-between p-3 bg-white hover:bg-slate-50">
                                                        <div className="flex items-center gap-3">
                                                            <Link href={`/tasks/${inst.id}`} className="font-mono text-sm font-semibold text-brand-teal hover:underline">
                                                                {inst.task_number}
                                                            </Link>
                                                            <span className="text-sm text-slate-800">{inst.title}</span>
                                                        </div>
                                                        <div className="flex items-center gap-3">
                                                            {inst.due_date && <span className="text-xs text-slate-500">Due {inst.due_date}</span>}
                                                            <Badge tone={taskStatusTone(inst.status)}>{inst.status_label}</Badge>
                                                        </div>
                                                    </div>
                                                ))}
                                            </div>
                                        </div>
                                    )}
                                </div>
                            )}
                            {task.recurring_parent && (
                                <div className="flex items-center gap-3 text-sm text-slate-700">
                                    <span>Spawned from recurring master:</span>
                                    <Link href={`/tasks/${task.recurring_parent.id}`} className="font-semibold text-brand-teal hover:underline">
                                        {task.recurring_parent.task_number} · {task.recurring_parent.title}
                                    </Link>
                                </div>
                            )}
                        </Card>
                    )}
                    <Card title="Progress" description="Completed tasks are 100 %. With subtasks it is the share of subtasks completed; otherwise the share of checklist items ticked. It is never typed in.">
                        {progress.percent === null ? (
                            <p className="text-sm text-slate-500">No subtasks or checklist yet, so there is no progress to show.</p>
                        ) : (
                            <div className="flex items-center gap-3">
                                <span className="h-2.5 flex-1 rounded-full bg-slate-200">
                                    <span className="block h-2.5 rounded-full bg-brand-teal" style={{ width: `${progress.percent}%` }} />
                                </span>
                                <span className="text-sm font-semibold text-slate-900">{progress.percent}%</span>
                                <span className="text-xs text-slate-500">
                                    {progress.basis === 'subtasks' ? `${progress.subtasks_done}/${progress.subtasks_total} subtasks` : `${progress.done}/${progress.total} checklist items`}
                                </span>
                            </div>
                        )}
                    </Card>
                    {can.changeStatus && next_statuses.length > 0 && (
                        <Card title="Change status" description="Only the moves allowed by the configured status rules are offered. A task cannot start or finish while a task it depends on is open.">
                            {justUpdatedStatus && (
                                <div className="mb-4 flex items-center gap-2.5 rounded-xl border border-emerald-600/25 bg-emerald-500/10 p-3 text-sm font-semibold text-emerald-800 dark:text-emerald-400 animate-in fade-in slide-in-from-top-1" role="status">
                                    <CheckCircle2 className="size-4.5 shrink-0 text-emerald-600" />
                                    <span>Status successfully updated to &ldquo;{justUpdatedStatus}&rdquo;!</span>
                                </div>
                            )}
                            <form onSubmit={changeStatus} className="grid gap-4 sm:grid-cols-3" noValidate>
                                <Field label="New status" htmlFor="status" error={statusForm.errors.status}>
                                    <select id="status" className={inputClass} value={statusForm.data.status} onChange={(event) => statusForm.setData('status', event.target.value)}>
                                        <option value="">Choose a status</option>
                                        {next_statuses.map((item) => (
                                            <option key={item.key} value={item.key} disabled={item.needs_reviewer}>
                                                {item.label}
                                                {item.decision === 'approval' ? ' (final approval)' : item.decision === 'review' ? ' (review decision)' : ''}
                                                {item.needs_reviewer ? ' — choose a reviewer first' : ''}
                                            </option>
                                        ))}
                                    </select>
                                </Field>
                                <div className="sm:col-span-2">
                                    <Field label={reasonNeeded ? 'Reason (required)' : 'Reason (optional)'} htmlFor="reason" error={statusForm.errors.reason}>
                                        <input id="reason" className={inputClass} value={statusForm.data.reason} onChange={(event) => statusForm.setData('reason', event.target.value)} />
                                    </Field>
                                </div>
                                {chosen?.decision && (
                                    <p className="text-sm text-slate-600 sm:col-span-3">
                                        {chosen.decision === 'approval' ? 'This is the final approval of the work. It is recorded in the approval history.' : 'This is a review decision. Rejecting or returning the work needs a reason.'}
                                    </p>
                                )}
                                <div>
                                    <button type="submit" className={primaryButton} disabled={statusForm.processing || statusForm.data.status === ''}>
                                        {statusForm.processing ? (
                                            <span className="inline-flex items-center gap-2">
                                                <span className="size-3.5 animate-spin rounded-full border-2 border-white border-t-transparent" />
                                                Updating status...
                                            </span>
                                        ) : (
                                            'Change status'
                                        )}
                                    </button>
                                </div>
                            </form>
                        </Card>
                    )}
                </>
            )}

            {tab === 'work' && (
                <>
                    <Card
                        title="Subtasks"
                        description={task.has_subtasks ? 'The parent task cannot be completed until every subtask is completed or cancelled, and its progress follows them.' : 'Split the work into smaller tasks with their own owner, assignee and deadline.'}
                    >
                        <ul className="space-y-2 text-sm">
                            {task.subtasks.length === 0 && <li className="text-slate-500">No subtasks.</li>}
                            {task.subtasks.map((subtask) => (
                                <li key={subtask.id} className="flex flex-wrap items-center gap-2">
                                    <Link href={`/tasks/${subtask.id}`} className="font-medium text-[#0057C6] hover:text-[#004AAD]">
                                        {subtask.task_number}
                                    </Link>
                                    <span>{subtask.title}</span>
                                    <Badge tone={taskStatusTone(subtask.status)}>{subtask.status_label}</Badge>
                                    {subtask.due_date && <span className="text-slate-500">Due {subtask.due_date}</span>}
                                </li>
                            ))}
                        </ul>
                        {can.addSubtask && (
                            <div className="mt-3">
                                <Link href={`/tasks/create?${task.project ? `project=${task.project.id}&` : ''}parent=${task.id}`} className={linkButton}>
                                    Add subtask
                                </Link>
                            </div>
                        )}
                    </Card>
                    <Card title="Checklist">
                        <ul className="space-y-2 text-sm">
                            {checklist.length === 0 && <li className="text-slate-500">No checklist items.</li>}
                            {checklist.map((item) => (
                                <li key={item.id} className="flex items-center justify-between gap-3">
                                    <label className="flex items-center gap-2">
                                        <input
                                            type="checkbox"
                                            className="rounded border-slate-300 text-brand-teal focus:ring-brand-teal"
                                            checked={item.is_done}
                                            disabled={!can.tick}
                                            onChange={() => router.post(`${base}/checklist/${item.id}/toggle`, {}, { preserveScroll: true })}
                                        />
                                        <span className={item.is_done ? 'text-slate-400 line-through' : 'text-slate-900'}>{item.title}</span>
                                    </label>
                                    {can.update && (
                                        <button type="button" className={dangerButton} onClick={() => router.delete(`${base}/checklist/${item.id}`, { preserveScroll: true })}>
                                            Remove
                                        </button>
                                    )}
                                </li>
                            ))}
                        </ul>
                        {can.update && (
                            <form
                                onSubmit={(event) => {
                                    event.preventDefault();
                                    checklistForm.post(`${base}/checklist`, { preserveScroll: true, onSuccess: () => checklistForm.reset() });
                                }}
                                className="mt-4 grid gap-4 sm:grid-cols-3"
                                noValidate
                            >
                                <div className="sm:col-span-2">
                                    <Field label="New checklist item" htmlFor="checklist_title" error={checklistForm.errors.title}>
                                        <input id="checklist_title" className={inputClass} value={checklistForm.data.title} onChange={(event) => checklistForm.setData('title', event.target.value)} />
                                    </Field>
                                </div>
                                <div className="flex items-end">
                                    <button type="submit" className={primaryButton} disabled={checklistForm.processing || checklistForm.data.title === ''}>
                                        Add item
                                    </button>
                                </div>
                            </form>
                        )}
                    </Card>
                    <Card title="Dependencies" description="Tasks that must be completed before this one can start or finish, and tasks waiting on this one.">
                        {/* Visual Predecessor Flow Banner */}
                        <div className="mb-4 rounded-xl border border-border bg-muted/20 p-3.5">
                            <div className="flex flex-wrap items-center justify-between gap-3">
                                <div className="flex items-center gap-2 text-xs font-semibold text-muted-foreground uppercase tracking-wider">
                                    <span>Workflow Dependency Chain</span>
                                </div>
                                {dependencies.depends_on.some((d) => !d.is_completed && !d.restricted) && (
                                    <div className="flex items-center gap-1.5 text-xs font-medium text-amber-500">
                                        <AlertTriangle className="h-4 w-4 shrink-0" />
                                        <span>Waiting on {dependencies.depends_on.filter((d) => !d.is_completed && !d.restricted).length} incomplete predecessor(s)</span>
                                    </div>
                                )}
                            </div>

                            <div className="mt-3 flex flex-wrap items-center gap-2">
                                {/* Predecessors pill */}
                                <div className="flex items-center gap-1.5 rounded-lg border border-border bg-card px-2.5 py-1.5 text-xs shadow-2xs">
                                    <span className="font-semibold text-muted-foreground">Predecessors:</span>
                                    {dependencies.depends_on.length === 0 ? (
                                        <span className="text-muted-foreground">None (Ready to start)</span>
                                    ) : (
                                        <span className="font-medium text-foreground">
                                            {dependencies.depends_on.filter((d) => d.is_completed).length} / {dependencies.depends_on.length} done
                                        </span>
                                    )}
                                </div>

                                <ArrowRight className="h-4 w-4 text-muted-foreground" />

                                {/* Current Task pill */}
                                <div className="flex items-center gap-1.5 rounded-lg border-2 border-primary bg-primary/10 px-3 py-1.5 text-xs font-semibold text-primary shadow-2xs">
                                    <span>Current: {task.task_number}</span>
                                    <Badge tone={taskStatusTone(task.status)}>{task.status}</Badge>
                                </div>

                                <ArrowRight className="h-4 w-4 text-muted-foreground" />

                                {/* Successors pill */}
                                <div className="flex items-center gap-1.5 rounded-lg border border-border bg-card px-2.5 py-1.5 text-xs shadow-2xs">
                                    <span className="font-semibold text-muted-foreground">Blocks:</span>
                                    <span className="font-medium text-foreground">{dependencies.required_by.length} subsequent task(s)</span>
                                </div>
                            </div>
                        </div>

                        <div className="grid gap-6 sm:grid-cols-2">
                            <div>
                                <h3 className="mb-2 text-sm font-medium text-foreground">Predecessors (Depends on)</h3>
                                <ul className="space-y-2 text-sm">
                                    {dependencies.depends_on.length === 0 && <li className="text-xs text-muted-foreground">None. No predecessor tasks required.</li>}
                                    {dependencies.depends_on.map((row) => (
                                        <li key={row.id} className="flex items-start justify-between gap-3 rounded-lg border border-border/80 bg-card p-2.5 shadow-2xs">
                                            <div className="flex flex-col truncate pr-2">
                                                {row.restricted ? (
                                                    <span className="text-xs text-muted-foreground">A restricted task</span>
                                                ) : (
                                                    <>
                                                        <div className="flex items-center gap-1.5">
                                                            {row.is_completed ? (
                                                                <span title="Completed">
                                                                    <CheckCircle2 className="h-4 w-4 shrink-0 text-emerald-500" />
                                                                </span>
                                                            ) : (
                                                                <span title="Incomplete / Blocking">
                                                                    <Clock className="h-4 w-4 shrink-0 text-amber-500" />
                                                                </span>
                                                            )}
                                                            <Link href={`/tasks/${row.task_id}`} className="truncate font-medium text-foreground hover:text-primary hover:underline">
                                                                {row.task_number} · {row.title}
                                                            </Link>
                                                        </div>
                                                        <div className="mt-1 flex items-center gap-2 pl-5.5 text-[11px] text-muted-foreground">
                                                            <Badge tone={row.is_completed ? 'emerald' : 'amber'}>{row.status_label}</Badge>
                                                            {row.due_date && <span>Due: {row.due_date}</span>}
                                                        </div>
                                                    </>
                                                )}
                                            </div>
                                            {can.update && row.id !== null && (
                                                <button type="button" className={dangerButton} onClick={() => router.delete(`${base}/dependencies/${row.id}`, { preserveScroll: true })}>
                                                    Remove
                                                </button>
                                            )}
                                        </li>
                                    ))}
                                </ul>
                            </div>
                            <div>
                                <h3 className="mb-2 text-sm font-medium text-foreground">Successors (Needed by)</h3>
                                <ul className="space-y-2 text-sm">
                                    {dependencies.required_by.length === 0 && <li className="text-xs text-muted-foreground">None. No tasks are waiting on this one.</li>}
                                    {dependencies.required_by.map((row, index) => (
                                        <li key={row.task_id ?? `restricted-${index}`} className="flex items-start justify-between gap-3 rounded-lg border border-border/80 bg-card p-2.5 shadow-2xs">
                                            <div className="flex flex-col truncate pr-2">
                                                {row.restricted ? (
                                                    <span className="text-xs text-muted-foreground">A restricted task</span>
                                                ) : (
                                                    <>
                                                        <Link href={`/tasks/${row.task_id}`} className="truncate font-medium text-foreground hover:text-primary hover:underline">
                                                            {row.task_number} · {row.title}
                                                        </Link>
                                                        <div className="mt-1 flex items-center gap-2 text-[11px] text-muted-foreground">
                                                            <Badge tone="slate">{row.status_label}</Badge>
                                                        </div>
                                                    </>
                                                )}
                                            </div>
                                        </li>
                                    ))}
                                </ul>
                            </div>
                        </div>
                        {can.update && (
                            <form
                                onSubmit={(event) => {
                                    event.preventDefault();
                                    dependencyForm.post(`${base}/dependencies`, { preserveScroll: true, onSuccess: () => dependencyForm.reset() });
                                }}
                                className="mt-4 grid gap-4 sm:grid-cols-3"
                                noValidate
                            >
                                <div className="sm:col-span-2">
                                    <Field label="Add predecessor task" htmlFor="dependency_task" error={dependencyForm.errors.depends_on_task_id}>
                                        <SearchableSelect
                                            id="dependency_task"
                                            options={dependency_options.map((item) => ({
                                                value: String(item.id),
                                                label: item.label,
                                            }))}
                                            value={dependencyForm.data.depends_on_task_id}
                                            onChange={(val) => dependencyForm.setData('depends_on_task_id', val)}
                                            placeholder="Choose predecessor task…"
                                            searchPlaceholder="Search task number or title…"
                                            hasError={Boolean(dependencyForm.errors.depends_on_task_id)}
                                        />
                                    </Field>
                                </div>
                                <div className="flex items-end">
                                    <button type="submit" className={primaryButton} disabled={dependencyForm.processing || dependencyForm.data.depends_on_task_id === ''}>
                                        Add dependency
                                    </button>
                                </div>
                            </form>
                        )}
                    </Card>
                </>
            )}

            {tab === 'deadlines' && (
                <>
                    <Card title="Deadline changes" description="A deadline is never overwritten silently: every change keeps who asked, why, who approved it and when.">
                        <ul className="space-y-3 text-sm">
                            {deadline_changes.length === 0 && <li className="text-slate-500">The deadline has not been changed.</li>}
                            {deadline_changes.map((change) => (
                                <li key={change.id} className="rounded-lg bg-slate-50 p-3 ring-1 ring-slate-200">
                                    <div className="flex flex-wrap items-center gap-2">
                                        <span className="font-medium text-slate-900">
                                            {change.from} → {change.to}
                                        </span>
                                        <Badge tone={change.status === 'approved' ? 'green' : change.status === 'rejected' ? 'red' : 'amber'}>{humanize(change.status)}</Badge>
                                        <span className="text-slate-500">
                                            requested by {change.requested_by ?? 'unknown'} · {change.at ?? ''}
                                        </span>
                                    </div>
                                    <p className="mt-1 text-slate-700">{change.reason}</p>
                                    {change.decided_by && (
                                        <p className="mt-1 text-slate-500">
                                            {change.status === 'approved' ? 'Approved' : 'Rejected'} by {change.decided_by} · {change.decided_at ?? ''}
                                            {change.note ? ` · ${change.note}` : ''}
                                        </p>
                                    )}
                                    {change.status === 'pending' && can.decideDeadline && (
                                        <div className="mt-2 flex gap-2">
                                            <button type="button" className={primaryButton} onClick={() => router.post(`${base}/deadline-changes/${change.id}/decision`, { decision: 'approve' }, { preserveScroll: true })}>
                                                Approve
                                            </button>
                                            <button type="button" className={dangerButton} onClick={() => router.post(`${base}/deadline-changes/${change.id}/decision`, { decision: 'reject' }, { preserveScroll: true })}>
                                                Reject
                                            </button>
                                        </div>
                                    )}
                                </li>
                            ))}
                        </ul>
                        {can.requestDeadline && (
                            <form
                                onSubmit={(event) => {
                                    event.preventDefault();
                                    deadlineForm.post(`${base}/deadline-changes`, { preserveScroll: true, onSuccess: () => deadlineForm.reset() });
                                }}
                                className="mt-4 grid gap-4 sm:grid-cols-3"
                                noValidate
                            >
                                <Field label="New deadline" htmlFor="to_date" error={deadlineForm.errors.to_date}>
                                    <input id="to_date" type="date" className={inputClass} value={deadlineForm.data.to_date} onChange={(event) => deadlineForm.setData('to_date', event.target.value)} />
                                </Field>
                                <Field label="Reason" htmlFor="deadline_reason" error={deadlineForm.errors.reason}>
                                    <input id="deadline_reason" className={inputClass} value={deadlineForm.data.reason} onChange={(event) => deadlineForm.setData('reason', event.target.value)} />
                                </Field>
                                <div className="flex items-end">
                                    <button type="submit" className={primaryButton} disabled={deadlineForm.processing || deadlineForm.data.to_date === '' || deadlineForm.data.reason === ''}>
                                        {can.update ? 'Change deadline' : 'Request change'}
                                    </button>
                                </div>
                            </form>
                        )}
                    </Card>
                </>
            )}

            {tab === 'files' && (
                <>
                    <Card title="Attachments" description={`Private evidence files. Allowed: ${attachment_rules.mimes.join(', ')}, up to ${Math.round(attachment_rules.max_kb / 1024)} MB.`}>
                        <ul className="space-y-2 text-sm">
                            {attachments.length === 0 && <li className="text-slate-500">No attachments.</li>}
                            {attachments.map((file) => (
                                <li key={file.id} className="flex flex-wrap items-center justify-between gap-3">
                                    <span>
                                        <a className="font-medium text-[#0057C6] hover:text-[#004AAD]" href={`${base}/attachments/${file.id}/download`}>
                                            {file.title}
                                        </a>{' '}
                                        <span className="text-slate-500">
                                            ({file.original_name}
                                            {file.uploaded_by ? ` · ${file.uploaded_by}` : ''})
                                        </span>
                                    </span>
                                    {can.update && (
                                        <button type="button" className={dangerButton} onClick={() => router.delete(`${base}/attachments/${file.id}`, { preserveScroll: true })}>
                                            Remove
                                        </button>
                                    )}
                                </li>
                            ))}
                        </ul>
                        {can.update && (
                            <form
                                onSubmit={(event) => {
                                    event.preventDefault();
                                    attachmentForm.post(`${base}/attachments`, {
                                        forceFormData: true,
                                        preserveScroll: true,
                                        onSuccess: () => attachmentForm.reset(),
                                    });
                                }}
                                className="mt-4 grid gap-4 sm:grid-cols-3"
                                noValidate
                            >
                                <Field label="Title" htmlFor="attachment_title" error={attachmentForm.errors.title}>
                                    <input id="attachment_title" className={inputClass} value={attachmentForm.data.title} onChange={(event) => attachmentForm.setData('title', event.target.value)} />
                                </Field>
                                <Field label="File" htmlFor="attachment_file" error={attachmentForm.errors.file}>
                                    <input
                                        id="attachment_file"
                                        type="file"
                                        className={inputClass}
                                        accept={attachment_rules.mimes.map((m) => `.${m}`).join(',')}
                                        onChange={(event) => attachmentForm.setData('file', event.target.files?.[0] ?? null)}
                                    />
                                </Field>
                                <div className="flex items-end">
                                    <button type="submit" className={primaryButton} disabled={attachmentForm.processing || attachmentForm.data.file === null}>
                                        Upload
                                    </button>
                                </div>
                            </form>
                        )}
                    </Card>
                </>
            )}

            {tab === 'discussion' && (
                <>
                    <Card title="Comments">
                        <ul className="space-y-3 text-sm">
                            {comments.length === 0 && <li className="text-slate-500">No comments yet.</li>}
                            {comments.map((comment) => (
                                <li key={comment.id}>
                                    <span className="font-medium text-slate-900">{comment.by ?? 'Former user'}</span>
                                    <span className="text-slate-500"> · {comment.at ?? ''}</span>
                                    <p className="whitespace-pre-line text-slate-700">{comment.body}</p>
                                </li>
                            ))}
                        </ul>
                        {can.comment && (
                            <form
                                onSubmit={(event) => {
                                    event.preventDefault();
                                    commentForm.post(`${base}/comments`, { preserveScroll: true, onSuccess: () => commentForm.reset() });
                                }}
                                className="mt-4 grid gap-4 sm:grid-cols-3"
                                noValidate
                            >
                                <div className="sm:col-span-2">
                                    <Field label="Add a comment" htmlFor="comment_body" error={commentForm.errors.body}>
                                        <textarea id="comment_body" rows={2} className={inputClass} value={commentForm.data.body} onChange={(event) => commentForm.setData('body', event.target.value)} />
                                    </Field>
                                </div>
                                <div className="flex items-end">
                                    <button type="submit" className={primaryButton} disabled={commentForm.processing || commentForm.data.body.trim() === ''}>
                                        Post comment
                                    </button>
                                </div>
                            </form>
                        )}
                    </Card>
                </>
            )}

            {tab === 'tickets' && (
                <>
                    {can.createTicket && (
                        <div className="flex justify-end">
                            <Button asChild>
                                <Link href={`/tickets/create?task=${task.id}`}>
                                    <Plus /> Report ticket
                                </Link>
                            </Button>
                        </div>
                    )}
                    <YajraTable ajaxUrl="/tickets/data" columns={ticketColumns} order={null} variant="cards" params={{ task: String(task.id) }} emptyMessage="No tickets linked to this task." searchPlaceholder="Search tickets" />
                </>
            )}

            {tab === 'activity' && (
                <>
                    <Card title="Task & review history" description="Status transitions, reviewer assignments, notifications, and task sizing changes.">
                        <ul className="divide-y divide-slate-100 text-sm">
                            {timelineEntries.length === 0 && <li className="py-2 text-slate-500">No history.</li>}
                            {timelineEntries.map((entry) => (
                                <li key={entry.key} className="py-2.5 first:pt-0 last:pb-0">
                                    <div className="flex flex-wrap items-center gap-2">
                                        <span className="font-medium text-slate-900">{entry.title}</span>
                                        {entry.badge && <Badge tone={entry.badge_tone ?? 'slate'}>{entry.badge}</Badge>}
                                        <span className="text-xs text-slate-500">
                                            {entry.at ?? ''}
                                            {entry.by ? ` · ${entry.by}` : ''}
                                        </span>
                                    </div>
                                    {entry.details && <p className="mt-1 text-slate-600">{entry.details}</p>}
                                </li>
                            ))}
                        </ul>
                    </Card>
                </>
            )}
            <LinkedDocuments type="task" id={task.id} />
            <AuditHistory type="task" id={task.id} />
        </AccessShell>
    );
}
