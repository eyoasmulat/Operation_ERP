import { FormEvent, ReactNode, useState } from 'react';
import { Link, router, useForm, usePage } from '@inertiajs/react';
import { CheckCircle2, Eye, FileText, ListChecks, MoreHorizontal, Pencil, Plus, Send } from 'lucide-react';
import AccessShell from '../../components/access/access-shell';
import DetailHeader, { AvatarStack } from '../../components/common/detail-header';
import YajraTable, { type YajraColumn } from '../../components/common/yajra-table';
import { Button } from '../../components/shadcn/button';
import { DropdownMenu, DropdownMenuContent, DropdownMenuItem, DropdownMenuSeparator, DropdownMenuTrigger } from '../../components/shadcn/dropdown-menu';
import { useTab } from '../../hooks/use-tab';
import { Badge, Card, Field, Table, dangerButton, inputClass, linkButton, primaryButton } from '../../components/access/ui';
import { fileSize, humanize, itemStatusTone, priorityTone, projectStatusTone } from '../../lib/projects';
import RiskRegister, { type ProjectRisk, type RiskOptions } from '../../components/projects/risk-register';
import ScopeChanges, { type ScopeChange } from '../../components/projects/scope-changes';
import BulkShareTasksModal from '../../components/projects/bulk-share-tasks-modal';
import ShareWithOpsModal, { type ShareWithOpsTarget } from '../../components/projects/share-with-ops-modal';
import ProjectTaskEscalations, { type ProjectTaskEscalationRow } from '../../components/projects/task-escalations';
import WeeklySnapshotModal from '../../components/projects/weekly-snapshot-modal';
import { SearchableSelect } from '../../components/common/searchable-select';
import { ProjectTimeline, type TimelineTask } from '../../components/projects/project-timeline';
import AuditHistory from '@/components/audit/audit-history';
import LinkedDocuments from '@/components/documents/linked-documents';

type ProjectData = {
    id: number;
    project_number: string;
    name: string;
    description: string | null;
    business_objective: string | null;
    unit: string | null;
    owner: string | null;
    lead: string | null;
    start_date: string | null;
    planned_end_date: string | null;
    original_planned_end_date: string | null;
    actual_end_date: string | null;
    priority: string;
    status: string;
    status_label: string;
    visibility: string;
    reporting_frequency: string;
    reporting_requirements: string | null;
    overdue: boolean;
    closed: boolean;
    archived: boolean;
};

type ProgressPart = { done: number; total: number; weight_done: number; weight_total: number; share: number | null };

type Progress = {
    percent: number | null;
    mode: 'count' | 'weighted';
    milestones: ProgressPart;
    deliverables: ProgressPart;
    tasks: ProgressPart;
};

type Milestone = {
    id: number;
    title: string;
    description: string | null;
    due_date: string | null;
    status: string;
    progress_weight: number;
    completed_at: string | null;
    overdue: boolean;
};

type Deliverable = {
    id: number;
    title: string;
    description: string | null;
    due_date: string | null;
    status: string;
    progress_weight: number;
    milestone_id: number | null;
    overdue: boolean;
};

type DependencyRow = {
    id: number | null;
    project_id: number | null;
    project_number: string | null;
    name: string | null;
    status_label: string | null;
    note: string | null;
    restricted: boolean;
};

type ProjectShowProps = {
    project: ProjectData;
    progress: Progress;
    next_statuses: { key: string; label: string; requires_reason: boolean; allowed: boolean; needs: string | null }[];
    reason_required: string[];
    members: { id: number; user_id: number; name: string | null; role_label: string | null }[];
    milestones: Milestone[];
    deliverables: Deliverable[];
    timeline_tasks?: TimelineTask[];
    dependencies: { depends_on: DependencyRow[]; required_by: DependencyRow[] };
    documents: { id: number; title: string; original_name: string; size: number; uploaded_by: string | null; uploaded_at: string | null }[] | null;
    document_rules: { max_kb: number; mimes: string[] };
    history: { id: number; from: string | null; to: string; reason: string | null; by: string | null; at: string | null }[];
        options: {
            milestone_statuses: string[];
            deliverable_statuses: string[];
            users: { id: number; label: string; sublabel?: string | null; unit_ids?: number[] }[];
            projects: { id: number; label: string }[];
        };
    related_tickets: { id: number; ticket_number: string; title: string; status: string; status_label: string; type: string | null; kind: string | null }[];
    related_weekly_plans: { id: number; plan_number: string; title: string | null; period_start: string | null; period_end: string | null; status: string; status_label: string }[];
    related_monthly_plans: { id: number; plan_number: string; title: string | null; period_start: string | null; period_end: string | null; status: string; status_label: string }[];
    related_meetings: { id: number; meeting_number: string; title: string; starts_at: string | null; status: string; status_label: string }[];
    participating_organizations: { id: number; organizational_unit_id: number; name: string | null; role: string }[];
    risks: ProjectRisk[];
    risk_options: RiskOptions;
    scope_changes: ScopeChange[];
    task_escalations: ProjectTaskEscalationRow[];
    section?: string;
    can: { manageScope: boolean; approveScope: boolean; escalateTasks: boolean; reviewEscalations?: boolean; update: boolean; manageMembers: boolean; changeStatus: boolean; archive: boolean; viewDocuments: boolean; manageDocuments: boolean; manageRisks: boolean; createTicket: boolean; createWeeklyPlan: boolean; createMeeting: boolean };
};

function Detail({ label, children }: { label: string; children: ReactNode }) {
    return (
        <div>
            <dt className="text-xs font-medium uppercase tracking-wide text-muted-foreground">{label}</dt>
            <dd className="mt-1 text-sm text-foreground">{children || <span className="text-muted-foreground">Not set</span>}</dd>
        </div>
    );
}

const Th = ({ children }: { children?: ReactNode }) => <th className="px-4 py-2 text-left text-xs font-medium uppercase tracking-wide text-muted-foreground">{children}</th>;

const Empty = ({ cols, children }: { cols: number; children: ReactNode }) => (
    <tr>
        <td colSpan={cols} className="px-4 py-3 text-muted-foreground">
            {children}
        </td>
    </tr>
);


const taskColumns: YajraColumn[] = [
    { data: 'title', title: 'Task' },
    { data: 'assignee', title: 'Assignee', searchable: false },
    { data: 'priority', title: 'Priority', searchable: false },
    { data: 'due_date', title: 'Due', searchable: false },
    { data: 'progress', title: 'Subtasks', orderable: false, searchable: false },
    { data: 'status', title: 'Status', searchable: false },
    { data: 'actions', title: '', orderable: false, searchable: false, className: 'text-right' },
];

const ticketColumns: YajraColumn[] = [
    { data: 'title', title: 'Ticket' },
    { data: 'owner', title: 'Owner', searchable: false },
    { data: 'status', title: 'Status', searchable: false },
    { data: 'priority', title: 'Priority', searchable: false },
    { data: 'actions', title: '', orderable: false, searchable: false, className: 'text-right' },
];

const weeklyPlanColumns: YajraColumn[] = [
    { data: 'plan_number', title: 'Plan' },
    { data: 'period', title: 'Period', searchable: false },
    { data: 'owner', title: 'Owner', searchable: false },
    { data: 'status', title: 'Status', searchable: false },
    { data: 'commitments_count', title: 'Commitments', searchable: false },
    { data: 'actions', title: '', orderable: false, searchable: false, className: 'text-right' },
];

const meetingColumns: YajraColumn[] = [
    { data: 'meeting_number', title: 'Meeting' },
    { data: 'starts_at', title: 'When', searchable: false },
    { data: 'organizer', title: 'Organizer', orderable: false, searchable: false },
    { data: 'status', title: 'Status', searchable: false },
    { data: 'actions', title: '', orderable: false, searchable: false, className: 'text-right' },
];

export default function ProjectShow() {
    const { project, progress, next_statuses, reason_required, members, milestones, deliverables, timeline_tasks, dependencies, documents, document_rules, history, options, participating_organizations, risks, risk_options, scope_changes, task_escalations, section, can } = usePage<ProjectShowProps>().props;
    const base = `/projects/${project.id}`;
    const tabKeys = ['overview', 'tasks', 'plan', 'tickets', 'weekly-plans', 'meetings', 'risks', 'escalations', ...(documents !== null ? ['files'] : []), 'activity'];
    const [tab, setTab] = useTab(tabKeys);
    const activeTab = section || tab;

    const [planView, setPlanView] = useState<'timeline' | 'table'>('timeline');
    const [editingMilestone, setEditingMilestone] = useState<number | null>(null);
    const [editingDeliverable, setEditingDeliverable] = useState<number | null>(null);
    const [justUpdatedStatus, setJustUpdatedStatus] = useState<string | null>(null);
    const [shareOpsTarget, setShareOpsTarget] = useState<ShareWithOpsTarget | null>(null);
    const [bulkShareOpen, setBulkShareOpen] = useState(false);
    const [weeklySnapshotOpen, setWeeklySnapshotOpen] = useState(false);
    const [tasksReloadKey, setTasksReloadKey] = useState(0);

    const activeProjectMonitoring = task_escalations.find(
        (e) => e.item_type === 'project' && ['submitted', 'acknowledged', 'returned'].includes(e.status),
    );

    const alreadyMonitoredTaskIds = task_escalations
        .filter((e) => e.task_id !== null && ['submitted', 'acknowledged', 'returned'].includes(e.status))
        .map((e) => e.task_id as number);

    function openShareProjectModal() {
        setShareOpsTarget({
            type: 'project',
            projectId: project.id,
            projectNumber: project.project_number,
            title: project.name,
            statusLabel: project.status_label,
            unit: project.unit,
            leadOrOwner: project.lead ?? project.owner,
            dueDate: project.planned_end_date,
            progressPercent: progress.percent,
        });
    }

    function openShareTaskModal(taskId: number) {
        const picked = (timeline_tasks ?? []).find((t) => t.id === taskId);
        if (!picked) {
            return;
        }
        setShareOpsTarget({
            type: 'task',
            projectId: project.id,
            taskId: picked.id,
            taskNumber: picked.task_number,
            title: picked.title,
            statusLabel: humanize(picked.status),
            unit: project.unit,
            assignee: picked.assignee,
            dueDate: picked.due_date,
        });
    }

    const statusForm = useForm({ status: '', reason: '' });
    const milestoneForm = useForm({ title: '', description: '', due_date: '', status: 'pending', progress_weight: '1' });
    const deliverableForm = useForm({ title: '', description: '', due_date: '', status: 'pending', milestone_id: '', progress_weight: '1' });
    const memberForm = useForm({ user_id: '', role_label: '' });
    const dependencyForm = useForm({ depends_on_project_id: '', note: '' });
    const documentForm = useForm<{ title: string; file: File | null }>({ title: '', file: null });

    const milestoneName = (id: number | null) => milestones.find((m) => m.id === id)?.title ?? '—';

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

    function saveMilestone(event: FormEvent<HTMLFormElement>) {
        event.preventDefault();
        const visit = {
            preserveScroll: true,
            onSuccess: () => {
                milestoneForm.reset();
                setEditingMilestone(null);
            },
        };

        if (editingMilestone === null) {
            milestoneForm.post(`${base}/milestones`, visit);
        } else {
            milestoneForm.put(`${base}/milestones/${editingMilestone}`, visit);
        }
    }

    function editMilestone(milestone: Milestone) {
        setEditingMilestone(milestone.id);
        milestoneForm.setData({ title: milestone.title, description: milestone.description ?? '', due_date: milestone.due_date ?? '', status: milestone.status, progress_weight: String(milestone.progress_weight) });
    }

    function saveDeliverable(event: FormEvent<HTMLFormElement>) {
        event.preventDefault();
        const visit = {
            preserveScroll: true,
            onSuccess: () => {
                deliverableForm.reset();
                setEditingDeliverable(null);
            },
        };

        if (editingDeliverable === null) {
            deliverableForm.post(`${base}/deliverables`, visit);
        } else {
            deliverableForm.put(`${base}/deliverables/${editingDeliverable}`, visit);
        }
    }

    function editDeliverable(deliverable: Deliverable) {
        setEditingDeliverable(deliverable.id);
        deliverableForm.setData({
            title: deliverable.title,
            description: deliverable.description ?? '',
            due_date: deliverable.due_date ?? '',
            status: deliverable.status,
            milestone_id: deliverable.milestone_id === null ? '' : String(deliverable.milestone_id),
            progress_weight: String(deliverable.progress_weight),
        });
    }

    const reasonNeeded = reason_required.includes(statusForm.data.status) || next_statuses.find((item) => item.key === statusForm.data.status)?.requires_reason === true;
    const chosenStatus = next_statuses.find((item) => item.key === statusForm.data.status);

    return (
        <AccessShell title={project.name} hideHeader>
            <DetailHeader
                breadcrumbs={[{ label: 'Operations' }, { label: 'Projects', href: '/projects' }, { label: project.name }]}
                avatar={project.name}
                title={project.name}
                badges={
                    <>
                        <Badge tone={projectStatusTone(project.status)}>{project.status_label}</Badge>
                        <Badge tone={priorityTone(project.priority)}>{humanize(project.priority)} priority</Badge>
                        {project.overdue && <Badge tone="red">overdue</Badge>}
                        {project.visibility === 'restricted' && <Badge tone="slate">restricted</Badge>}
                        {project.archived && <Badge tone="amber">archived</Badge>}
                    </>
                }
                meta={
                    <>
                        <span className="font-mono text-xs">{project.project_number}</span>
                        {project.unit && <> · {project.unit}</>}
                        {(project.start_date || project.planned_end_date) && (
                            <>
                                {' '}
                                · {project.start_date ?? '?'} to {project.planned_end_date ?? '?'}
                            </>
                        )}
                        {progress.tasks.total > 0 && (
                            <>
                                {' '}
                                · {progress.tasks.done} of {progress.tasks.total} tasks done
                            </>
                        )}
                    </>
                }
                actions={
                    <>
                        <AvatarStack names={[project.owner, project.lead, ...members.map((member) => member.name)].filter((name, index, all) => name !== null && all.indexOf(name) === index)} />
                        <Button variant="outline" size="sm" type="button" onClick={() => setWeeklySnapshotOpen(true)}>
                            <FileText className="size-3.5" /> Weekly Snapshot
                        </Button>
                        {can.escalateTasks && (
                            activeProjectMonitoring ? (
                                <Button variant="secondary" size="sm" asChild>
                                    <Link href={`${base}/escalations`}>
                                        <Eye className="size-3.5" /> Ops: {activeProjectMonitoring.status_label}
                                    </Link>
                                </Button>
                            ) : (
                                <Button variant="outline" size="sm" type="button" onClick={openShareProjectModal}>
                                    <Send className="size-3.5" /> Share with Ops
                                </Button>
                            )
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
                                <DropdownMenuItem onSelect={() => router.visit(`/tasks/create?project=${project.id}`)}>
                                    <Plus /> New task
                                </DropdownMenuItem>
                                {can.createTicket && <DropdownMenuItem onSelect={() => router.visit(`/tickets/create?project=${project.id}`)}>Report ticket</DropdownMenuItem>}
                                {can.createWeeklyPlan && <DropdownMenuItem onSelect={() => router.visit(`/weekly-plans/create?project=${project.id}`)}>New weekly plan</DropdownMenuItem>}
                                {can.createMeeting && <DropdownMenuItem onSelect={() => router.visit(`/meetings/create?project=${project.id}`)}>New meeting</DropdownMenuItem>}
                                {can.archive && project.closed && !project.archived && (
                                    <>
                                        <DropdownMenuSeparator />
                                        <DropdownMenuItem
                                            className="text-destructive"
                                            onSelect={() => {
                                                if (window.confirm('Archive this project? Nothing is deleted and it can be restored.')) {
                                                    router.post(`${base}/archive`);
                                                }
                                            }}
                                        >
                                            Archive project
                                        </DropdownMenuItem>
                                    </>
                                )}
                                {can.archive && project.archived && (
                                    <>
                                        <DropdownMenuSeparator />
                                        <DropdownMenuItem onSelect={() => router.post(`${base}/restore`)}>Restore project</DropdownMenuItem>
                                    </>
                                )}
                            </DropdownMenuContent>
                        </DropdownMenu>
                    </>
                }
                tabs={[
                    { key: 'overview', label: 'Overview', href: base },
                    { key: 'tasks', label: 'Tasks', count: progress.tasks.total, href: `${base}/tasks` },
                    { key: 'plan', label: 'Plan', count: milestones.length + deliverables.length, href: `${base}/plan` },
                    { key: 'tickets', label: 'Tickets', href: `${base}/tickets` },
                    { key: 'weekly-plans', label: 'Weekly plans', href: `${base}/weekly-plans` },
                    { key: 'meetings', label: 'Meetings', href: `${base}/meetings` },
                    { key: 'risks', label: 'Risks & scope', href: `${base}/risks` },
                    { key: 'escalations', label: 'Ops Monitoring', href: `${base}/escalations`, count: task_escalations.filter((e) => ['submitted', 'acknowledged', 'returned'].includes(e.status)).length || undefined },
                    ...(documents !== null ? [{ key: 'files', label: 'Files', count: documents.length, href: `${base}/files` }] : []),
                    { key: 'activity', label: 'Activity', href: `${base}/activity` },
                ]}
                activeTab={activeTab}
                onTabChange={setTab}
            />

            {activeTab === 'overview' && (
                <>
            {project.closed && !project.archived && (
                <p className="rounded-lg bg-muted px-3 py-2 text-sm text-foreground ring-1 ring-border">
                    This project is {project.status_label.toLowerCase()}, so its plan is read-only. Change its status to reopen it.
                </p>
            )}
            <Card title="Details">
                <dl className="grid gap-4 sm:grid-cols-3">
                    <Detail label="Organizational unit">{project.unit}</Detail>
                    <Detail label="Owner">{project.owner}</Detail>
                    <Detail label="Lead">{project.lead}</Detail>
                    <Detail label="Start date">{project.start_date}</Detail>
                    <Detail label="Planned completion">{project.planned_end_date}</Detail>
                    <Detail label="Actual completion">{project.actual_end_date}</Detail>
                    <div className="sm:col-span-3">
                        <Detail label="Description">{project.description}</Detail>
                    </div>
                    <div className="sm:col-span-3">
                        <Detail label="Business objective">{project.business_objective}</Detail>
                    </div>
                    <Detail label="Reporting frequency">{project.reporting_frequency === 'none' ? 'No regular reporting' : humanize(project.reporting_frequency)}</Detail>
                    <div className="sm:col-span-2">
                        <Detail label="Reporting requirements">{project.reporting_requirements}</Detail>
                    </div>
                </dl>
            </Card>
            <Card
                title="Progress"
                description={
                    progress.mode === 'weighted'
                        ? 'Weighted: completed milestones, accepted deliverables and completed tasks count by their weight. It is never typed in.'
                        : 'Calculated from the plan: completed milestones, accepted deliverables and completed tasks, each counting the same. It is never typed in.'
                }
            >
                {progress.percent === null ? (
                    <p className="text-sm text-muted-foreground">No milestones, deliverables or tasks yet, so there is no progress to show.</p>
                ) : (
                    <div className="space-y-3">
                        <div className="flex items-center gap-3">
                            <span className="h-2.5 flex-1 rounded-full bg-[#D5DEEC]">
                                <span className="block h-2.5 rounded-full bg-brand-teal" style={{ width: `${progress.percent}%` }} />
                            </span>
                            <span className="text-sm font-semibold text-foreground">{progress.percent}%</span>
                            <Badge tone={progress.mode === 'weighted' ? 'cobalt' : 'slate'}>{progress.mode === 'weighted' ? 'weighted' : 'count-based'}</Badge>
                        </div>
                        <Table>
                            <thead className="bg-muted">
                                <tr>
                                    <Th>Part of the plan</Th>
                                    <Th>Done</Th>
                                    <Th>Weight done / total</Th>
                                    <Th>Share of the project</Th>
                                </tr>
                            </thead>
                            <tbody className="divide-y divide-border">
                                {(
                                    [
                                        ['Milestones', progress.milestones],
                                        ['Deliverables', progress.deliverables],
                                        ['Tasks (without subtasks)', progress.tasks],
                                    ] as [string, ProgressPart][]
                                ).map(([label, part]) => (
                                    <tr key={label}>
                                        <td className="px-4 py-2">{label}</td>
                                        <td className="px-4 py-2">
                                            {part.done}/{part.total}
                                        </td>
                                        <td className="px-4 py-2">
                                            {part.weight_done} / {part.weight_total}
                                        </td>
                                        <td className="px-4 py-2">{part.share === null ? '—' : `${part.share}%`}</td>
                                    </tr>
                                ))}
                            </tbody>
                        </Table>
                    </div>
                )}
            </Card>
            {can.changeStatus && next_statuses.length > 0 && (
                <Card title="Change status" description="Only the moves allowed by the configured status rules are offered.">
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
                                    <option key={item.key} value={item.key} disabled={!item.allowed}>
                                        {item.label}
                                        {item.needs ? (item.allowed ? ' (needs approval — you may)' : ' (needs approval you do not have)') : ''}
                                    </option>
                                ))}
                            </select>
                        </Field>
                        <div className="sm:col-span-2">
                            <Field label={reasonNeeded ? 'Reason (required)' : 'Reason (optional)'} htmlFor="reason" error={statusForm.errors.reason}>
                                <input id="reason" className={inputClass} value={statusForm.data.reason} onChange={(event) => statusForm.setData('reason', event.target.value)} />
                            </Field>
                        </div>
                        {chosenStatus?.needs && <p className="text-sm text-amber-800 sm:col-span-3">This move needs the “{chosenStatus.needs}” permission.</p>}
                        <div>
                            <button type="submit" className={primaryButton} disabled={statusForm.processing || statusForm.data.status === '' || chosenStatus?.allowed === false}>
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
            <Card title="People" description="The owner and lead are always part of the project. Members can see the project and its documents.">
                <Table>
                    <thead className="bg-muted">
                        <tr>
                            <Th>Name</Th>
                            <Th>Role</Th>
                            <Th />
                        </tr>
                    </thead>
                    <tbody className="divide-y divide-border">
                        <tr>
                            <td className="px-4 py-2">{project.owner ?? '—'}</td>
                            <td className="px-4 py-2">
                                <Badge tone="cobalt">Owner</Badge>
                            </td>
                            <td />
                        </tr>
                        <tr>
                            <td className="px-4 py-2">{project.lead ?? '—'}</td>
                            <td className="px-4 py-2">
                                <Badge tone="cobalt">Lead</Badge>
                            </td>
                            <td />
                        </tr>
                        {members.map((member) => (
                            <tr key={member.id}>
                                <td className="px-4 py-2">{member.name ?? '—'}</td>
                                <td className="px-4 py-2">{member.role_label ?? 'Member'}</td>
                                <td className="px-4 py-2 text-right">
                                    {can.manageMembers && (
                                        <button type="button" className={dangerButton} onClick={() => router.delete(`${base}/members/${member.id}`, { preserveScroll: true })}>
                                            Remove
                                        </button>
                                    )}
                                </td>
                            </tr>
                        ))}
                    </tbody>
                </Table>

                {can.manageMembers && (
                    <form
                        onSubmit={(event) => {
                            event.preventDefault();
                            memberForm.post(`${base}/members`, { preserveScroll: true, onSuccess: () => memberForm.reset() });
                        }}
                        className="mt-4 grid gap-4 sm:grid-cols-3"
                        noValidate
                    >
                        <Field label="Add member" htmlFor="member_user" error={memberForm.errors.user_id}>
                            <SearchableSelect
                                id="member_user"
                                options={options.users.map((user) => ({
                                    value: String(user.id),
                                    label: user.label,
                                    sublabel: user.sublabel,
                                }))}
                                value={memberForm.data.user_id}
                                onChange={(val) => memberForm.setData('user_id', val)}
                                placeholder="Choose a person…"
                                searchPlaceholder="Search eligible members…"
                                hasError={Boolean(memberForm.errors.user_id)}
                            />
                        </Field>
                        <Field label="Role on the project (optional)" htmlFor="member_role" error={memberForm.errors.role_label}>
                            <input id="member_role" className={inputClass} value={memberForm.data.role_label} onChange={(event) => memberForm.setData('role_label', event.target.value)} />
                        </Field>
                        <div className="flex items-end">
                            <button type="submit" className={primaryButton} disabled={memberForm.processing || memberForm.data.user_id === ''}>
                                Add member
                            </button>
                        </div>
                    </form>
                )}
            </Card>
            <Card title="Dependencies" description="Projects this one depends on, and projects that depend on it.">
                <div className="grid gap-6 sm:grid-cols-2">
                    <div>
                        <h3 className="mb-2 text-sm font-medium text-foreground">Depends on</h3>
                        <ul className="space-y-2 text-sm">
                            {dependencies.depends_on.length === 0 && <li className="text-muted-foreground">None.</li>}
                            {dependencies.depends_on.map((row) => (
                                <li key={row.id} className="flex items-start justify-between gap-3">
                                    <span>
                                        {row.restricted ? (
                                            <span className="text-muted-foreground">A restricted project</span>
                                        ) : (
                                            <>
                                                <Link href={`/projects/${row.project_id}`} className={linkButton}>
                                                    {row.project_number} · {row.name}
                                                </Link>{' '}
                                                <Badge tone="slate">{row.status_label}</Badge>
                                            </>
                                        )}
                                        {row.note && <span className="block text-xs text-muted-foreground">{row.note}</span>}
                                    </span>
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
                        <h3 className="mb-2 text-sm font-medium text-foreground">Needed by</h3>
                        <ul className="space-y-2 text-sm">
                            {dependencies.required_by.length === 0 && <li className="text-muted-foreground">None.</li>}
                            {dependencies.required_by.map((row, index) => (
                                <li key={row.project_id ?? `restricted-${index}`}>
                                    {row.restricted ? (
                                        <span className="text-muted-foreground">A restricted project</span>
                                    ) : (
                                        <>
                                            <Link href={`/projects/${row.project_id}`} className={linkButton}>
                                                {row.project_number} · {row.name}
                                            </Link>{' '}
                                            <Badge tone="slate">{row.status_label}</Badge>
                                        </>
                                    )}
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
                        <Field label="Add dependency" htmlFor="dependency_project" error={dependencyForm.errors.depends_on_project_id}>
                            <select id="dependency_project" className={inputClass} value={dependencyForm.data.depends_on_project_id} onChange={(event) => dependencyForm.setData('depends_on_project_id', event.target.value)}>
                                <option value="">Choose a project</option>
                                {options.projects.map((item) => (
                                    <option key={item.id} value={item.id}>
                                        {item.label}
                                    </option>
                                ))}
                            </select>
                        </Field>
                        <Field label="Note (optional)" htmlFor="dependency_note" error={dependencyForm.errors.note}>
                            <input id="dependency_note" className={inputClass} value={dependencyForm.data.note} onChange={(event) => dependencyForm.setData('note', event.target.value)} />
                        </Field>
                        <div className="flex items-end">
                            <button type="submit" className={primaryButton} disabled={dependencyForm.processing || dependencyForm.data.depends_on_project_id === ''}>
                                Add dependency
                            </button>
                        </div>
                    </form>
                )}
            </Card>
                </>
            )}

            {activeTab === 'tasks' && (
                <>
                    <div className="flex flex-wrap items-center justify-end gap-2">
                        {can.escalateTasks && (
                            <Button type="button" variant="outline" onClick={() => setBulkShareOpen(true)}>
                                <ListChecks className="size-4" /> Bulk Share to Ops
                            </Button>
                        )}
                        <Button asChild>
                            <Link href={`/tasks/create?project=${project.id}`}>
                                <Plus /> New task
                            </Link>
                        </Button>
                    </div>
                    <YajraTable
                        ajaxUrl="/tasks/data"
                        columns={taskColumns}
                        order={null}
                        variant="cards"
                        reloadKey={tasksReloadKey}
                        params={{ project: String(project.id) }}
                        emptyMessage="No tasks in this project yet."
                        searchPlaceholder="Search tasks"
                        onAction={(action, data) => {
                            if (action === 'share-with-ops' && data.id) {
                                openShareTaskModal(Number(data.id));
                            }
                        }}
                    />
                </>
            )}

            {activeTab === 'plan' && (
                <div className="space-y-4">
                    <div className="flex flex-wrap items-center justify-between gap-3">
                        <div className="flex items-center gap-2">
                            <h2 className="text-sm font-semibold text-foreground">Project Schedule & Work Breakdown</h2>
                        </div>
                        <div className="flex rounded-lg border border-border bg-muted/40 p-0.5">
                            <button
                                type="button"
                                onClick={() => setPlanView('timeline')}
                                className={`rounded-md px-3 py-1.5 text-xs font-medium transition-colors ${
                                    planView === 'timeline'
                                        ? 'bg-card text-foreground shadow-2xs'
                                        : 'text-muted-foreground hover:text-foreground'
                                }`}
                            >
                                Gantt & Timeline
                            </button>
                            <button
                                type="button"
                                onClick={() => setPlanView('table')}
                                className={`rounded-md px-3 py-1.5 text-xs font-medium transition-colors ${
                                    planView === 'table'
                                        ? 'bg-card text-foreground shadow-2xs'
                                        : 'text-muted-foreground hover:text-foreground'
                                }`}
                            >
                                Table List ({milestones.length} milestones)
                            </button>
                        </div>
                    </div>

                    {planView === 'timeline' ? (
                        <ProjectTimeline
                            project={project}
                            milestones={milestones}
                            deliverables={deliverables}
                            tasks={timeline_tasks ?? []}
                        />
                    ) : (
                        <>
            <Card title="Milestones">
                <Table>
                    <thead className="bg-muted">
                        <tr>
                            <Th>Milestone</Th>
                            <Th>Weight</Th>
                            <Th>Due</Th>
                            <Th>Status</Th>
                            <Th />
                        </tr>
                    </thead>
                    <tbody className="divide-y divide-border">
                        {milestones.length === 0 && <Empty cols={5}>No milestones yet.</Empty>}
                        {milestones.map((milestone) => (
                            <tr key={milestone.id}>
                                <td className="px-4 py-2">
                                    <span className="font-medium text-foreground">{milestone.title}</span>
                                    {milestone.description && <span className="block text-xs text-muted-foreground">{milestone.description}</span>}
                                </td>
                                <td className="px-4 py-2">{milestone.progress_weight}</td>
                                <td className="px-4 py-2">
                                    {milestone.due_date ?? '—'} {milestone.overdue && <Badge tone="red">overdue</Badge>}
                                </td>
                                <td className="px-4 py-2">
                                    <Badge tone={itemStatusTone(milestone.status)}>{humanize(milestone.status)}</Badge>
                                </td>
                                <td className="px-4 py-2 text-right">
                                    {can.update && (
                                        <span className="inline-flex gap-3">
                                            <button type="button" className={linkButton} onClick={() => editMilestone(milestone)}>
                                                Edit
                                            </button>
                                            <button
                                                type="button"
                                                className={dangerButton}
                                                onClick={() => {
                                                    if (window.confirm('Remove this milestone? Its deliverables stay on the project.')) {
                                                        router.delete(`${base}/milestones/${milestone.id}`, { preserveScroll: true });
                                                    }
                                                }}
                                            >
                                                Remove
                                            </button>
                                        </span>
                                    )}
                                </td>
                            </tr>
                        ))}
                    </tbody>
                </Table>

                {can.update && (
                    <form onSubmit={saveMilestone} className="mt-4 grid gap-4 sm:grid-cols-4" noValidate>
                        <div className="sm:col-span-2">
                            <Field label={editingMilestone === null ? 'New milestone' : 'Edit milestone'} htmlFor="milestone_title" error={milestoneForm.errors.title}>
                                <input id="milestone_title" className={inputClass} value={milestoneForm.data.title} onChange={(event) => milestoneForm.setData('title', event.target.value)} />
                            </Field>
                        </div>
                        <Field label="Due date" htmlFor="milestone_due" error={milestoneForm.errors.due_date}>
                            <input id="milestone_due" type="date" className={inputClass} value={milestoneForm.data.due_date} onChange={(event) => milestoneForm.setData('due_date', event.target.value)} />
                        </Field>
                        <Field label="Status" htmlFor="milestone_status" error={milestoneForm.errors.status}>
                            <select id="milestone_status" className={inputClass} value={milestoneForm.data.status} onChange={(event) => milestoneForm.setData('status', event.target.value)}>
                                {options.milestone_statuses.map((item) => (
                                    <option key={item} value={item}>
                                        {humanize(item)}
                                    </option>
                                ))}
                            </select>
                        </Field>
                        <Field label="Weight (1–100)" htmlFor="milestone_weight" error={milestoneForm.errors.progress_weight} hint="Share of progress (1–100); 1 = normal.">
                            <input id="milestone_weight" type="number" step="1" min="1" max="100" className={inputClass} value={milestoneForm.data.progress_weight} onChange={(event) => milestoneForm.setData('progress_weight', event.target.value)} />
                        </Field>
                        <div className="sm:col-span-3">
                            <Field label="Description" htmlFor="milestone_description" error={milestoneForm.errors.description}>
                                <input id="milestone_description" className={inputClass} value={milestoneForm.data.description} onChange={(event) => milestoneForm.setData('description', event.target.value)} />
                            </Field>
                        </div>
                        <div className="flex gap-3 sm:col-span-4">
                            <button type="submit" className={primaryButton} disabled={milestoneForm.processing}>
                                {editingMilestone === null ? 'Add milestone' : 'Save milestone'}
                            </button>
                            {editingMilestone !== null && (
                                <button
                                    type="button"
                                    className={linkButton}
                                    onClick={() => {
                                        setEditingMilestone(null);
                                        milestoneForm.reset();
                                        milestoneForm.clearErrors();
                                    }}
                                >
                                    Cancel
                                </button>
                            )}
                        </div>
                    </form>
                )}
            </Card>
            <Card title="Expected deliverables" description="What the project must hand over. Accepted deliverables count towards progress.">
                <Table>
                    <thead className="bg-muted">
                        <tr>
                            <Th>Deliverable</Th>
                            <Th>Weight</Th>
                            <Th>Milestone</Th>
                            <Th>Due</Th>
                            <Th>Status</Th>
                            <Th />
                        </tr>
                    </thead>
                    <tbody className="divide-y divide-border">
                        {deliverables.length === 0 && <Empty cols={6}>No deliverables yet.</Empty>}
                        {deliverables.map((deliverable) => (
                            <tr key={deliverable.id}>
                                <td className="px-4 py-2">
                                    <span className="font-medium text-foreground">{deliverable.title}</span>
                                    {deliverable.description && <span className="block text-xs text-muted-foreground">{deliverable.description}</span>}
                                </td>
                                <td className="px-4 py-2">{deliverable.progress_weight}</td>
                                <td className="px-4 py-2">{milestoneName(deliverable.milestone_id)}</td>
                                <td className="px-4 py-2">
                                    {deliverable.due_date ?? '—'} {deliverable.overdue && <Badge tone="red">overdue</Badge>}
                                </td>
                                <td className="px-4 py-2">
                                    <Badge tone={itemStatusTone(deliverable.status)}>{humanize(deliverable.status)}</Badge>
                                </td>
                                <td className="px-4 py-2 text-right">
                                    {can.update && (
                                        <span className="inline-flex gap-3">
                                            <button type="button" className={linkButton} onClick={() => editDeliverable(deliverable)}>
                                                Edit
                                            </button>
                                            <button
                                                type="button"
                                                className={dangerButton}
                                                onClick={() => {
                                                    if (window.confirm('Remove this deliverable?')) {
                                                        router.delete(`${base}/deliverables/${deliverable.id}`, { preserveScroll: true });
                                                    }
                                                }}
                                            >
                                                Remove
                                            </button>
                                        </span>
                                    )}
                                </td>
                            </tr>
                        ))}
                    </tbody>
                </Table>

                {can.update && (
                    <form onSubmit={saveDeliverable} className="mt-4 grid gap-4 sm:grid-cols-4" noValidate>
                        <div className="sm:col-span-2">
                            <Field label={editingDeliverable === null ? 'New deliverable' : 'Edit deliverable'} htmlFor="deliverable_title" error={deliverableForm.errors.title}>
                                <input id="deliverable_title" className={inputClass} value={deliverableForm.data.title} onChange={(event) => deliverableForm.setData('title', event.target.value)} />
                            </Field>
                        </div>
                        <Field label="Due date" htmlFor="deliverable_due" error={deliverableForm.errors.due_date}>
                            <input id="deliverable_due" type="date" className={inputClass} value={deliverableForm.data.due_date} onChange={(event) => deliverableForm.setData('due_date', event.target.value)} />
                        </Field>
                        <Field label="Status" htmlFor="deliverable_status" error={deliverableForm.errors.status}>
                            <select id="deliverable_status" className={inputClass} value={deliverableForm.data.status} onChange={(event) => deliverableForm.setData('status', event.target.value)}>
                                {options.deliverable_statuses.map((item) => (
                                    <option key={item} value={item}>
                                        {humanize(item)}
                                    </option>
                                ))}
                            </select>
                        </Field>
                        <div className="sm:col-span-2">
                            <Field label="Milestone" htmlFor="deliverable_milestone" error={deliverableForm.errors.milestone_id}>
                                <select id="deliverable_milestone" className={inputClass} value={deliverableForm.data.milestone_id} onChange={(event) => deliverableForm.setData('milestone_id', event.target.value)}>
                                    <option value="">Not tied to a milestone</option>
                                    {milestones.map((item) => (
                                        <option key={item.id} value={item.id}>
                                            {item.title}
                                        </option>
                                    ))}
                                </select>
                            </Field>
                        </div>
                        <Field label="Weight (1–100)" htmlFor="deliverable_weight" error={deliverableForm.errors.progress_weight} hint="Share of progress (1–100); 1 = normal.">
                            <input id="deliverable_weight" type="number" step="1" min="1" max="100" className={inputClass} value={deliverableForm.data.progress_weight} onChange={(event) => deliverableForm.setData('progress_weight', event.target.value)} />
                        </Field>
                        <div className="sm:col-span-4">
                            <Field label="Description" htmlFor="deliverable_description" error={deliverableForm.errors.description}>
                                <input id="deliverable_description" className={inputClass} value={deliverableForm.data.description} onChange={(event) => deliverableForm.setData('description', event.target.value)} />
                            </Field>
                        </div>
                        <div className="flex gap-3 sm:col-span-4">
                            <button type="submit" className={primaryButton} disabled={deliverableForm.processing}>
                                {editingDeliverable === null ? 'Add deliverable' : 'Save deliverable'}
                            </button>
                            {editingDeliverable !== null && (
                                <button
                                    type="button"
                                    className={linkButton}
                                    onClick={() => {
                                        setEditingDeliverable(null);
                                        deliverableForm.reset();
                                        deliverableForm.clearErrors();
                                    }}
                                >
                                    Cancel
                                </button>
                            )}
                        </div>
                    </form>
                )}
            </Card>
                        </>
                    )}
                </div>
            )}

            {activeTab === 'tickets' && (
                <>
                    {can.createTicket && (
                        <div className="flex justify-end">
                            <Button asChild>
                                <Link href={`/tickets/create?project=${project.id}`}>
                                    <Plus /> Report ticket
                                </Link>
                            </Button>
                        </div>
                    )}
                    <YajraTable ajaxUrl="/tickets/data" columns={ticketColumns} order={null} variant="cards" params={{ project: String(project.id) }} emptyMessage="No tickets linked to this project." searchPlaceholder="Search tickets" />
                </>
            )}

            {activeTab === 'weekly-plans' && (
                <>
                    {can.createWeeklyPlan && (
                        <div className="flex justify-end">
                            <Button asChild>
                                <Link href={`/weekly-plans/create?project=${project.id}`}>
                                    <Plus /> New weekly plan
                                </Link>
                            </Button>
                        </div>
                    )}
                    <YajraTable ajaxUrl="/weekly-plans/data" columns={weeklyPlanColumns} order={null} variant="cards" params={{ project: String(project.id) }} emptyMessage="No weekly plans for this project." searchPlaceholder="Search weekly plans" />
                </>
            )}

            {activeTab === 'meetings' && (
                <>
                    {can.createMeeting && (
                        <div className="flex justify-end">
                            <Button asChild>
                                <Link href={`/meetings/create?project=${project.id}`}>
                                    <Plus /> New meeting
                                </Link>
                            </Button>
                        </div>
                    )}
                    <YajraTable ajaxUrl="/meetings/data" columns={meetingColumns} order={null} variant="cards" params={{ project: String(project.id) }} emptyMessage="No meetings for this project." searchPlaceholder="Search meetings" />
                </>
            )}

            {activeTab === 'risks' && (
                <>
            <RiskRegister
                projectId={project.id}
                risks={risks}
                options={risk_options}
                canManage={can.manageRisks}
                participating={participating_organizations.map((organization) => organization.name).filter((name): name is string => Boolean(name))}
            />

            <ScopeChanges
                projectId={project.id}
                changes={scope_changes}
                plannedEnd={project.planned_end_date}
                originalPlannedEnd={project.original_planned_end_date}
                canRequest={can.manageScope}
                canApprove={can.approveScope}
            />
                </>
            )}

            {activeTab === 'escalations' && (
                <ProjectTaskEscalations
                    projectId={project.id}
                    projectName={project.name}
                    projectStatusLabel={project.status_label}
                    projectLeadOrOwner={project.lead ?? project.owner}
                    escalations={task_escalations}
                    canEscalate={can.escalateTasks}
                    canReview={Boolean(can.reviewEscalations)}
                    onShareProject={openShareProjectModal}
                />
            )}

            <ShareWithOpsModal
                target={shareOpsTarget}
                onClose={() => setShareOpsTarget(null)}
                onShared={() => setTasksReloadKey((k) => k + 1)}
            />

            <BulkShareTasksModal
                open={bulkShareOpen}
                onClose={() => setBulkShareOpen(false)}
                projectId={project.id}
                projectName={project.name}
                tasks={timeline_tasks ?? []}
                alreadyMonitoredTaskIds={alreadyMonitoredTaskIds}
                onSuccess={() => setTasksReloadKey((k) => k + 1)}
            />

            <WeeklySnapshotModal
                open={weeklySnapshotOpen}
                onClose={() => setWeeklySnapshotOpen(false)}
                projectId={project.id}
            />

            {activeTab === 'files' && documents !== null && (
                <>
                <Card title="Supporting documents" description={`Private files. Allowed: ${document_rules.mimes.join(', ')}, up to ${Math.round(document_rules.max_kb / 1024)} MB.`}>
                    <Table>
                        <thead className="bg-muted">
                            <tr>
                                <Th>Title</Th>
                                <Th>File</Th>
                                <Th>Uploaded</Th>
                                <Th />
                            </tr>
                        </thead>
                        <tbody className="divide-y divide-border">
                            {documents.length === 0 && <Empty cols={4}>No documents.</Empty>}
                            {documents.map((document) => (
                                <tr key={document.id}>
                                    <td className="px-4 py-2 font-medium text-foreground">{document.title}</td>
                                    <td className="px-4 py-2">
                                        <a className={linkButton} href={`${base}/documents/${document.id}/download`}>
                                            {document.original_name}
                                        </a>{' '}
                                        <span className="text-xs text-muted-foreground">{fileSize(document.size)}</span>
                                    </td>
                                    <td className="px-4 py-2 text-[#33466B]">
                                        {document.uploaded_at ?? '—'}
                                        {document.uploaded_by ? ` · ${document.uploaded_by}` : ''}
                                    </td>
                                    <td className="px-4 py-2 text-right">
                                        {can.manageDocuments && (
                                            <button type="button" className={dangerButton} onClick={() => router.delete(`${base}/documents/${document.id}`, { preserveScroll: true })}>
                                                Remove
                                            </button>
                                        )}
                                    </td>
                                </tr>
                            ))}
                        </tbody>
                    </Table>

                    {can.manageDocuments && (
                        <form
                            onSubmit={(event) => {
                                event.preventDefault();
                                documentForm.post(`${base}/documents`, { forceFormData: true, preserveScroll: true, onSuccess: () => documentForm.reset() });
                            }}
                            className="mt-4 grid gap-4 sm:grid-cols-3"
                            noValidate
                        >
                            <Field label="Title" htmlFor="document_title" error={documentForm.errors.title}>
                                <input id="document_title" className={inputClass} value={documentForm.data.title} onChange={(event) => documentForm.setData('title', event.target.value)} />
                            </Field>
                            <Field label="File" htmlFor="document_file" error={documentForm.errors.file}>
                                <input id="document_file" type="file" className={inputClass} onChange={(event) => documentForm.setData('file', event.target.files?.[0] ?? null)} />
                            </Field>
                            <div className="flex items-end">
                                <button type="submit" className={primaryButton} disabled={documentForm.processing}>
                                    Upload
                                </button>
                            </div>
                        </form>
                    )}
                </Card>
                </>
            )}

            {activeTab === 'activity' && (
                <>
            <Card title="Status history">
                <ul className="space-y-2 text-sm">
                    {history.length === 0 && <li className="text-muted-foreground">No history.</li>}
                    {history.map((entry) => (
                        <li key={entry.id}>
                            <span className="font-medium text-foreground">{entry.from === null ? `Created as ${entry.to}` : `${entry.from} → ${entry.to}`}</span>
                            <span className="text-muted-foreground">
                                {' '}
                                · {entry.at ?? ''}
                                {entry.by ? ` · ${entry.by}` : ''}
                            </span>
                            {entry.reason && <span className="block text-[#33466B]">{entry.reason}</span>}
                        </li>
                    ))}
                </ul>
            </Card>
                </>
            )}
        <LinkedDocuments type="project" id={project.id} />
        <AuditHistory type="project" id={project.id} />
        </AccessShell>
    );
}
