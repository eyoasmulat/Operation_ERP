import { FormEvent, ReactNode, useState } from 'react';
import { Link, router, useForm, usePage } from '@inertiajs/react';
import AccessShell from '../../components/access/access-shell';
import { Badge, Card, Field, Table, dangerButton, inputClass, linkButton, primaryButton } from '../../components/access/ui';
import { fileSize, humanize, itemStatusTone, priorityTone, projectStatusTone } from '../../lib/projects';
import { ticketStatusTone } from '../../lib/tickets';
import { meetingStatusTone } from '../../lib/meetings';
import { planStatusTone } from '../../lib/weekly-plans';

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

type Progress = {
    percent: number | null;
    milestones: { done: number; total: number };
    deliverables: { done: number; total: number };
    tasks: { done: number; total: number };
};

type Milestone = {
    id: number;
    title: string;
    description: string | null;
    due_date: string | null;
    status: string;
    completed_at: string | null;
    overdue: boolean;
};

type Deliverable = {
    id: number;
    title: string;
    description: string | null;
    due_date: string | null;
    status: string;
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

type ProjectRisk = {
    id: number;
    title: string;
    description: string | null;
    category: string | null;
    probability: number;
    impact: number;
    score: number;
    severity: string;
    status: string;
    owner: string | null;
    owner_user_id: number | null;
    mitigation_plan: string | null;
    contingency_plan: string | null;
    target_resolution_date: string | null;
};

type ProjectShowProps = {
    project: ProjectData;
    progress: Progress;
    next_statuses: { key: string; label: string }[];
    reason_required: string[];
    members: { id: number; user_id: number; name: string | null; role_label: string | null }[];
    milestones: Milestone[];
    deliverables: Deliverable[];
    dependencies: { depends_on: DependencyRow[]; required_by: DependencyRow[] };
    documents: { id: number; title: string; original_name: string; size: number; uploaded_by: string | null; uploaded_at: string | null }[] | null;
    document_rules: { max_kb: number; mimes: string[] };
    history: { id: number; from: string | null; to: string; reason: string | null; by: string | null; at: string | null }[];
    options: {
        milestone_statuses: string[];
        deliverable_statuses: string[];
        users: { id: number; label: string }[];
        projects: { id: number; label: string }[];
    };
    related_tickets: { id: number; ticket_number: string; title: string; status: string; status_label: string; type: string | null; kind: string | null }[];
    related_weekly_plans: { id: number; plan_number: string; title: string | null; period_start: string | null; period_end: string | null; status: string; status_label: string }[];
    related_meetings: { id: number; meeting_number: string; title: string; starts_at: string | null; status: string; status_label: string }[];
    participating_organizations: { id: number; organizational_unit_id: number; name: string | null; role: string }[];
    risks: ProjectRisk[];
    can: { update: boolean; manageMembers: boolean; changeStatus: boolean; archive: boolean; viewDocuments: boolean; manageDocuments: boolean; manageRisks: boolean; createTicket: boolean; createWeeklyPlan: boolean; createMeeting: boolean };
};

function Detail({ label, children }: { label: string; children: ReactNode }) {
    return (
        <div>
            <dt className="text-xs font-medium uppercase tracking-wide text-slate-500">{label}</dt>
            <dd className="mt-1 text-sm text-slate-900">{children || <span className="text-slate-400">Not set</span>}</dd>
        </div>
    );
}

const Th = ({ children }: { children?: ReactNode }) => <th className="px-4 py-2 text-left text-xs font-medium uppercase tracking-wide text-slate-500">{children}</th>;

const Empty = ({ cols, children }: { cols: number; children: ReactNode }) => (
    <tr>
        <td colSpan={cols} className="px-4 py-3 text-slate-500">
            {children}
        </td>
    </tr>
);

export default function ProjectShow() {
    const { project, progress, next_statuses, reason_required, members, milestones, deliverables, dependencies, documents, document_rules, history, options, related_tickets, related_weekly_plans, related_meetings, participating_organizations, risks, can } = usePage<ProjectShowProps>().props;
    const base = `/projects/${project.id}`;

    const [editingMilestone, setEditingMilestone] = useState<number | null>(null);
    const [editingDeliverable, setEditingDeliverable] = useState<number | null>(null);

    const statusForm = useForm({ status: '', reason: '' });
    const milestoneForm = useForm({ title: '', description: '', due_date: '', status: 'pending' });
    const deliverableForm = useForm({ title: '', description: '', due_date: '', status: 'pending', milestone_id: '' });
    const memberForm = useForm({ user_id: '', role_label: '' });
    const dependencyForm = useForm({ depends_on_project_id: '', note: '' });
    const documentForm = useForm<{ title: string; file: File | null }>({ title: '', file: null });
    const riskForm = useForm({
        title: '',
        description: '',
        category: '',
        probability: '3',
        impact: '3',
        status: 'open',
        owner_user_id: '',
        mitigation_plan: '',
        contingency_plan: '',
        target_resolution_date: '',
    });

    const milestoneName = (id: number | null) => milestones.find((m) => m.id === id)?.title ?? '—';

    function changeStatus(event: FormEvent<HTMLFormElement>) {
        event.preventDefault();
        statusForm.post(`${base}/status`, { preserveScroll: true, onSuccess: () => statusForm.reset() });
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
        milestoneForm.setData({ title: milestone.title, description: milestone.description ?? '', due_date: milestone.due_date ?? '', status: milestone.status });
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
        });
    }

    const reasonNeeded = reason_required.includes(statusForm.data.status);

    return (
        <AccessShell title={project.name}>
            <div className="flex flex-wrap items-center gap-3 text-sm">
                <Link href="/projects" className="font-medium text-indigo-600 hover:text-indigo-800">
                    Back to projects
                </Link>
                <span className="font-mono text-xs text-slate-500">{project.project_number}</span>
                <Badge tone={projectStatusTone(project.status)}>{project.status_label}</Badge>
                <Badge tone={priorityTone(project.priority)}>{humanize(project.priority)} priority</Badge>
                {project.overdue && <Badge tone="red">overdue</Badge>}
                {project.visibility === 'restricted' && <Badge tone="slate">restricted</Badge>}
                {project.archived && <Badge tone="amber">archived</Badge>}
                {can.update && (
                    <Link href={`${base}/edit`} className={linkButton}>
                        Edit
                    </Link>
                )}
                <Link href={`/tasks?project=${project.id}`} className={linkButton}>
                    Tasks
                </Link>
                <Link href={`/tasks/create?project=${project.id}`} className={linkButton}>
                    New task
                </Link>
                <Link href={`/tickets?project=${project.id}`} className={linkButton}>
                    Tickets
                </Link>
                <Link href={`/tickets/create?project=${project.id}`} className={linkButton}>
                    Report ticket
                </Link>
                <Link href={`/weekly-plans?project=${project.id}`} className={linkButton}>
                    Weekly plans
                </Link>
                <Link href={`/weekly-plans/create?project=${project.id}`} className={linkButton}>
                    New weekly plan
                </Link>
                <Link href={`/meetings?project=${project.id}`} className={linkButton}>
                    Meetings
                </Link>
                <Link href={`/meetings/create?project=${project.id}`} className={linkButton}>
                    New meeting
                </Link>
                {can.archive && project.closed && !project.archived && (
                    <button
                        type="button"
                        className={dangerButton}
                        onClick={() => {
                            if (window.confirm('Archive this project? Nothing is deleted and it can be restored.')) {
                                router.post(`${base}/archive`);
                            }
                        }}
                    >
                        Archive
                    </button>
                )}
                {can.archive && project.archived && (
                    <button type="button" className={linkButton} onClick={() => router.post(`${base}/restore`)}>
                        Restore
                    </button>
                )}
            </div>

            {project.closed && !project.archived && (
                <p className="rounded-lg bg-slate-50 px-3 py-2 text-sm text-slate-700 ring-1 ring-slate-200">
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

            <Card title="Progress" description="Calculated from the plan: completed milestones, accepted deliverables and completed tasks, each counting the same. It is never typed in.">
                {progress.percent === null ? (
                    <p className="text-sm text-slate-500">No milestones, deliverables or tasks yet, so there is no progress to show.</p>
                ) : (
                    <div className="space-y-2">
                        <div className="flex items-center gap-3">
                            <span className="h-2.5 flex-1 rounded-full bg-slate-200">
                                <span className="block h-2.5 rounded-full bg-brand-teal" style={{ width: `${progress.percent}%` }} />
                            </span>
                            <span className="text-sm font-semibold text-slate-900">{progress.percent}%</span>
                        </div>
                        <p className="text-sm text-slate-600">
                            Milestones {progress.milestones.done}/{progress.milestones.total} · Deliverables {progress.deliverables.done}/{progress.deliverables.total} · Tasks {progress.tasks.done}/{progress.tasks.total}
                        </p>
                    </div>
                )}
            </Card>

            {can.changeStatus && next_statuses.length > 0 && (
                <Card title="Change status" description="Only the moves allowed by the configured status rules are offered.">
                    <form onSubmit={changeStatus} className="grid gap-4 sm:grid-cols-3" noValidate>
                        <Field label="New status" htmlFor="status" error={statusForm.errors.status}>
                            <select id="status" className={inputClass} value={statusForm.data.status} onChange={(event) => statusForm.setData('status', event.target.value)}>
                                <option value="">Choose a status</option>
                                {next_statuses.map((item) => (
                                    <option key={item.key} value={item.key}>
                                        {item.label}
                                    </option>
                                ))}
                            </select>
                        </Field>
                        <div className="sm:col-span-2">
                            <Field label={reasonNeeded ? 'Reason (required)' : 'Reason (optional)'} htmlFor="reason" error={statusForm.errors.reason}>
                                <input id="reason" className={inputClass} value={statusForm.data.reason} onChange={(event) => statusForm.setData('reason', event.target.value)} />
                            </Field>
                        </div>
                        <div>
                            <button type="submit" className={primaryButton} disabled={statusForm.processing || statusForm.data.status === ''}>
                                Change status
                            </button>
                        </div>
                    </form>
                </Card>
            )}

            <Card title="Milestones">
                <Table>
                    <thead className="bg-slate-50">
                        <tr>
                            <Th>Milestone</Th>
                            <Th>Due</Th>
                            <Th>Status</Th>
                            <Th />
                        </tr>
                    </thead>
                    <tbody className="divide-y divide-slate-100">
                        {milestones.length === 0 && <Empty cols={4}>No milestones yet.</Empty>}
                        {milestones.map((milestone) => (
                            <tr key={milestone.id}>
                                <td className="px-4 py-2">
                                    <span className="font-medium text-slate-900">{milestone.title}</span>
                                    {milestone.description && <span className="block text-xs text-slate-500">{milestone.description}</span>}
                                </td>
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
                        <div className="sm:col-span-4">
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
                    <thead className="bg-slate-50">
                        <tr>
                            <Th>Deliverable</Th>
                            <Th>Milestone</Th>
                            <Th>Due</Th>
                            <Th>Status</Th>
                            <Th />
                        </tr>
                    </thead>
                    <tbody className="divide-y divide-slate-100">
                        {deliverables.length === 0 && <Empty cols={5}>No deliverables yet.</Empty>}
                        {deliverables.map((deliverable) => (
                            <tr key={deliverable.id}>
                                <td className="px-4 py-2">
                                    <span className="font-medium text-slate-900">{deliverable.title}</span>
                                    {deliverable.description && <span className="block text-xs text-slate-500">{deliverable.description}</span>}
                                </td>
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
                        <div className="sm:col-span-2">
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

            <Card title="People" description="The owner and lead are always part of the project. Members can see the project and its documents.">
                <Table>
                    <thead className="bg-slate-50">
                        <tr>
                            <Th>Name</Th>
                            <Th>Role</Th>
                            <Th />
                        </tr>
                    </thead>
                    <tbody className="divide-y divide-slate-100">
                        <tr>
                            <td className="px-4 py-2">{project.owner ?? '—'}</td>
                            <td className="px-4 py-2">
                                <Badge tone="indigo">Owner</Badge>
                            </td>
                            <td />
                        </tr>
                        <tr>
                            <td className="px-4 py-2">{project.lead ?? '—'}</td>
                            <td className="px-4 py-2">
                                <Badge tone="indigo">Lead</Badge>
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
                            <select id="member_user" className={inputClass} value={memberForm.data.user_id} onChange={(event) => memberForm.setData('user_id', event.target.value)}>
                                <option value="">Choose a person</option>
                                {options.users.map((user) => (
                                    <option key={user.id} value={user.id}>
                                        {user.label}
                                    </option>
                                ))}
                            </select>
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
                        <h3 className="mb-2 text-sm font-medium text-slate-700">Depends on</h3>
                        <ul className="space-y-2 text-sm">
                            {dependencies.depends_on.length === 0 && <li className="text-slate-500">None.</li>}
                            {dependencies.depends_on.map((row) => (
                                <li key={row.id} className="flex items-start justify-between gap-3">
                                    <span>
                                        {row.restricted ? (
                                            <span className="text-slate-500">A restricted project</span>
                                        ) : (
                                            <>
                                                <Link href={`/projects/${row.project_id}`} className={linkButton}>
                                                    {row.project_number} · {row.name}
                                                </Link>{' '}
                                                <Badge tone="slate">{row.status_label}</Badge>
                                            </>
                                        )}
                                        {row.note && <span className="block text-xs text-slate-500">{row.note}</span>}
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
                        <h3 className="mb-2 text-sm font-medium text-slate-700">Needed by</h3>
                        <ul className="space-y-2 text-sm">
                            {dependencies.required_by.length === 0 && <li className="text-slate-500">None.</li>}
                            {dependencies.required_by.map((row, index) => (
                                <li key={row.project_id ?? `restricted-${index}`}>
                                    {row.restricted ? (
                                        <span className="text-slate-500">A restricted project</span>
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

            {documents !== null && (
                <Card title="Supporting documents" description={`Private files. Allowed: ${document_rules.mimes.join(', ')}, up to ${Math.round(document_rules.max_kb / 1024)} MB.`}>
                    <Table>
                        <thead className="bg-slate-50">
                            <tr>
                                <Th>Title</Th>
                                <Th>File</Th>
                                <Th>Uploaded</Th>
                                <Th />
                            </tr>
                        </thead>
                        <tbody className="divide-y divide-slate-100">
                            {documents.length === 0 && <Empty cols={4}>No documents.</Empty>}
                            {documents.map((document) => (
                                <tr key={document.id}>
                                    <td className="px-4 py-2 font-medium text-slate-900">{document.title}</td>
                                    <td className="px-4 py-2">
                                        <a className={linkButton} href={`${base}/documents/${document.id}/download`}>
                                            {document.original_name}
                                        </a>{' '}
                                        <span className="text-xs text-slate-500">{fileSize(document.size)}</span>
                                    </td>
                                    <td className="px-4 py-2 text-slate-600">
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
            )}

            <Card title="Tickets" description="Issues, risks and blockers linked to this project.">
                <Table>
                    <thead className="bg-slate-50">
                        <tr>
                            <Th>Ticket</Th>
                            <Th>Type</Th>
                            <Th>Status</Th>
                        </tr>
                    </thead>
                    <tbody className="divide-y divide-slate-100">
                        {related_tickets.length === 0 && <Empty cols={3}>No tickets yet.</Empty>}
                        {related_tickets.map((ticket) => (
                            <tr key={ticket.id}>
                                <td className="px-4 py-2">
                                    <Link href={`/tickets/${ticket.id}`} className="font-medium text-indigo-600 hover:text-indigo-800">
                                        {ticket.ticket_number}
                                    </Link>
                                    <span className="mt-0.5 block text-sm text-slate-700">{ticket.title}</span>
                                </td>
                                <td className="px-4 py-2 text-sm text-slate-700">
                                    {ticket.type ?? '—'}
                                    {ticket.kind && <span className="block text-xs text-slate-500">{humanize(ticket.kind)}</span>}
                                </td>
                                <td className="px-4 py-2">
                                    <Badge tone={ticketStatusTone(ticket.status)}>{ticket.status_label}</Badge>
                                </td>
                            </tr>
                        ))}
                    </tbody>
                </Table>
                {can.createTicket && (
                    <div className="mt-3">
                        <Link href={`/tickets/create?project=${project.id}`} className={linkButton}>
                            Report ticket
                        </Link>
                    </div>
                )}
            </Card>

            <Card title="Weekly plans" description="Time-boxed commitments for this project.">
                <ul className="space-y-2 text-sm">
                    {related_weekly_plans.length === 0 && <li className="text-slate-500">No weekly plans yet.</li>}
                    {related_weekly_plans.map((wp) => (
                        <li key={wp.id} className="flex flex-wrap items-center gap-2">
                            <Link href={`/weekly-plans/${wp.id}`} className="font-medium text-indigo-600 hover:text-indigo-800">
                                {wp.plan_number}
                            </Link>
                            <span className="text-slate-700">{wp.title || `${wp.period_start} → ${wp.period_end}`}</span>
                            <Badge tone={planStatusTone(wp.status)}>{wp.status_label}</Badge>
                        </li>
                    ))}
                </ul>
                {can.createWeeklyPlan && (
                    <div className="mt-3">
                        <Link href={`/weekly-plans/create?project=${project.id}`} className={linkButton}>
                            New weekly plan
                        </Link>
                    </div>
                )}
            </Card>

            <Card title="Meetings" description="Scheduled meetings linked to this project.">
                <ul className="space-y-2 text-sm">
                    {related_meetings.length === 0 && <li className="text-slate-500">No meetings yet.</li>}
                    {related_meetings.map((m) => (
                        <li key={m.id} className="flex flex-wrap items-center gap-2">
                            <Link href={`/meetings/${m.id}`} className="font-medium text-indigo-600 hover:text-indigo-800">
                                {m.meeting_number}
                            </Link>
                            <span className="text-slate-700">{m.title}</span>
                            {m.starts_at && <span className="text-slate-500">· {m.starts_at}</span>}
                            <Badge tone={meetingStatusTone(m.status)}>{m.status_label}</Badge>
                        </li>
                    ))}
                </ul>
                {can.createMeeting && (
                    <div className="mt-3">
                        <Link href={`/meetings/create?project=${project.id}`} className={linkButton}>
                            New meeting
                        </Link>
                    </div>
                )}
            </Card>

            <Card title="Project risks" description="Risks are managed inside the project and are scored from probability multiplied by impact.">
                {participating_organizations.length > 0 && (
                    <div className="mb-4 text-sm text-slate-600">
                        Participating organizations: {participating_organizations.map((organization) => organization.name).filter(Boolean).join(', ')}
                    </div>
                )}
                <div className="overflow-x-auto">
                    <Table>
                        <thead>
                            <tr>
                                <Th>Risk</Th>
                                <Th>Score</Th>
                                <Th>Status</Th>
                                <Th>Owner</Th>
                                <Th>Resolution date</Th>
                                {can.manageRisks && <Th>Actions</Th>}
                            </tr>
                        </thead>
                        <tbody>
                            {risks.length === 0 && <Empty cols={can.manageRisks ? 6 : 5}>No risks recorded.</Empty>}
                            {risks.map((risk) => (
                                <tr key={risk.id} className="border-t border-slate-100">
                                    <td className="px-4 py-2">
                                        <div className="font-medium text-slate-900">{risk.title}</div>
                                        {risk.description && <div className="text-xs text-slate-500">{risk.description}</div>}
                                    </td>
                                    <td className="px-4 py-2">
                                        <Badge tone={risk.severity === 'critical' || risk.severity === 'high' ? 'red' : risk.severity === 'medium' ? 'amber' : 'slate'}>{risk.score} · {humanize(risk.severity)}</Badge>
                                    </td>
                                    <td className="px-4 py-2 text-sm text-slate-700">{humanize(risk.status)}</td>
                                    <td className="px-4 py-2 text-sm text-slate-700">{risk.owner ?? '—'}</td>
                                    <td className="px-4 py-2 text-sm text-slate-700">{risk.target_resolution_date ?? '—'}</td>
                                    {can.manageRisks && (
                                        <td className="px-4 py-2">
                                            <button type="button" className={dangerButton} onClick={() => router.delete(`${base}/risks/${risk.id}`, { preserveScroll: true })}>Archive</button>
                                        </td>
                                    )}
                                </tr>
                            ))}
                        </tbody>
                    </Table>
                </div>
                {can.manageRisks && (
                    <form className="mt-4 grid gap-3 sm:grid-cols-2" onSubmit={(event) => { event.preventDefault(); riskForm.post(`${base}/risks`, { preserveScroll: true, onSuccess: () => riskForm.reset() }); }}>
                        <Field label="Risk title" htmlFor="risk-title" error={riskForm.errors.title}>
                            <input id="risk-title" className={inputClass} value={riskForm.data.title} onChange={(event) => riskForm.setData('title', event.target.value)} />
                        </Field>
                        <Field label="Category" htmlFor="risk-category" error={riskForm.errors.category}>
                            <input id="risk-category" className={inputClass} value={riskForm.data.category} onChange={(event) => riskForm.setData('category', event.target.value)} />
                        </Field>
                        <Field label="Probability (1–5)" htmlFor="risk-probability" error={riskForm.errors.probability}>
                            <input id="risk-probability" type="number" min="1" max="5" className={inputClass} value={riskForm.data.probability} onChange={(event) => riskForm.setData('probability', event.target.value)} />
                        </Field>
                        <Field label="Impact (1–5)" htmlFor="risk-impact" error={riskForm.errors.impact}>
                            <input id="risk-impact" type="number" min="1" max="5" className={inputClass} value={riskForm.data.impact} onChange={(event) => riskForm.setData('impact', event.target.value)} />
                        </Field>
                        <Field label="Owner" htmlFor="risk-owner" error={riskForm.errors.owner_user_id}>
                            <select id="risk-owner" className={inputClass} value={riskForm.data.owner_user_id} onChange={(event) => riskForm.setData('owner_user_id', event.target.value)}>
                                <option value="">Unassigned</option>
                                {options.users.map((user) => <option key={user.id} value={user.id}>{user.label}</option>)}
                            </select>
                        </Field>
                        <Field label="Target resolution date" htmlFor="risk-date" error={riskForm.errors.target_resolution_date}>
                            <input id="risk-date" type="date" className={inputClass} value={riskForm.data.target_resolution_date} onChange={(event) => riskForm.setData('target_resolution_date', event.target.value)} />
                        </Field>
                        <div className="sm:col-span-2">
                            <Field label="Description" htmlFor="risk-description" error={riskForm.errors.description}>
                                <textarea id="risk-description" rows={2} className={inputClass} value={riskForm.data.description} onChange={(event) => riskForm.setData('description', event.target.value)} />
                            </Field>
                        </div>
                        <div className="sm:col-span-2">
                            <Field label="Mitigation plan" htmlFor="risk-mitigation" error={riskForm.errors.mitigation_plan}>
                                <textarea id="risk-mitigation" rows={2} className={inputClass} value={riskForm.data.mitigation_plan} onChange={(event) => riskForm.setData('mitigation_plan', event.target.value)} />
                            </Field>
                        </div>
                        <div className="sm:col-span-2">
                            <button type="submit" className={primaryButton} disabled={riskForm.processing}>Add risk</button>
                        </div>
                    </form>
                )}
            </Card>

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
