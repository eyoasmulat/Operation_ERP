import { FormEvent, useMemo, useState, type ReactNode } from 'react';
import { useForm, usePage } from '@inertiajs/react';
import { Calendar, Check, CheckSquare, Clock, FileCheck, FolderKanban, Repeat, Shield, UserCheck, Users } from 'lucide-react';
import AccessShell from '../../components/access/access-shell';
import FormPage, { FormSection } from '../../components/common/form-page';
import { SearchableMultiSelect, SearchableSelect } from '../../components/common/searchable-select';
import { Field, inputClass, selectClass, textareaClass } from '../../components/access/ui';
import { humanize } from '../../lib/projects';

type TaskData = {
    id: number;
    task_number: string;
    title: string;
    description: string | null;
    project_label: string | null;
    project_start_date?: string | null;
    project_planned_end_date?: string | null;
    parent_task_id: number | null;
    milestone_id: number | null;
    deliverable_id: number | null;
    task_category_id?: number | null;
    owner_user_id: number;
    assignee_user_id: number | null;
    reviewer_user_id: number | null;
    collaborator_ids: number[];
    estimated_hours: string | null;
    progress_weight: number;
    weight_source?: 'category' | 'manual' | 'default' | null;
    has_subtasks?: boolean;
    leaf_weight_rollup?: { done: number; total: number; leaf_count: number; is_parent: boolean } | null;
    expected_output: string | null;
    priority: string;
    start_date: string | null;
    due_date: string | null;
    is_recurring?: boolean;
    recurrence_pattern?: string | null;
    recurrence_interval?: number;
    recurrence_ends_at?: string | null;
};

type ProjectOption = {
    id: number;
    label: string;
    start_date?: string | null;
    planned_end_date?: string | null;
    people: number[];
    reviewers?: number[];
    milestones: { id: number; title: string }[];
    deliverables: { id: number; title: string }[];
    tasks: { id: number; label: string }[];
};

type CategoryOption = {
    id: number;
    name: string;
    weight: number;
    is_active: boolean;
};

type TaskFormProps = {
    task: TaskData | null;
    projects: ProjectOption[];
    units: { id: number; name: string }[];
    unit_reviewers?: Record<number, number[]>;
    users: { id: number; label: string }[];
    reviewer_users?: { id: number; label: string }[];
    editable_people: number[] | null;
    editable_reviewers?: number[] | null;
    categories?: CategoryOption[];
    milestones: { id: number; title: string }[];
    deliverables: { id: number; title: string }[];
    parent_tasks: { id: number; label: string }[];
    priorities: string[];
    can: { assign: boolean; assignReviewer?: boolean; estimate?: boolean };
    defaults: {
        owner_user_id: number;
        assignee_user_id?: number | null;
        organizational_unit_id?: number | null;
        project_id: number | null;
        parent_task_id: number | null;
    };
};

type FormData = {
    title: string;
    description: string;
    project_id: string;
    parent_task_id: string;
    organizational_unit_id: string;
    milestone_id: string;
    deliverable_id: string;
    task_category_id: string;
    owner_user_id: string;
    assignee_user_id: string;
    reviewer_user_id: string;
    collaborator_ids: string[];
    estimated_hours: string;
    progress_weight: string;
    expected_output: string;
    priority: string;
    start_date: string;
    due_date: string;
    is_recurring: boolean;
    recurrence_pattern: string;
    recurrence_interval: string;
    recurrence_ends_at: string;
};

/* ------------------------------------------------------------------ */
/* Presentational helpers (colours come from the app tokens only)      */
/* ------------------------------------------------------------------ */

// Priority follows the status tone map: neutral → info → warn → danger.
const dangerTone = {
    selected: 'border-(--status-danger-ink)/40 bg-(--status-danger-bg) text-(--status-danger-ink) ring-2 ring-(--status-danger-border)',
    dot: 'bg-(--status-danger-ink)',
};
const priorityTones: Record<string, { label: string; selected: string; dot: string }> = {
    low: {
        label: 'Low',
        selected: 'border-(--status-neutral-ink)/40 bg-(--status-neutral-bg) text-(--status-neutral-ink) ring-2 ring-(--status-neutral-border)',
        dot: 'bg-(--status-neutral-ink)',
    },
    medium: {
        label: 'Medium',
        selected: 'border-(--status-info-ink)/40 bg-(--status-info-bg) text-(--status-info-ink) ring-2 ring-(--status-info-border)',
        dot: 'bg-(--status-info-ink)',
    },
    high: {
        label: 'High',
        selected: 'border-(--status-warn-ink)/40 bg-(--status-warn-bg) text-(--status-warn-ink) ring-2 ring-(--status-warn-border)',
        dot: 'bg-(--status-warn-ink)',
    },
    critical: { label: 'Critical', ...dangerTone },
    urgent: { label: 'Urgent', ...dangerTone },
};

const recurrenceLabels: Record<string, string> = {
    daily: 'day',
    weekly: 'week',
    biweekly: '2 weeks',
    monthly: 'month',
    quarterly: 'quarter',
    yearly: 'year',
};

function Panel({ icon, title, aside, children }: { icon: ReactNode; title: string; aside?: ReactNode; children: ReactNode }) {
    return (
        <div className="space-y-4 rounded-xl border border-(--ait-card-header-border) bg-(--ait-tint-well) p-5">
            <div className="flex flex-wrap items-center justify-between gap-2">
                <div className="flex items-center gap-2 text-sm font-semibold text-foreground">
                    <span className="text-primary">{icon}</span>
                    <span>{title}</span>
                </div>
                {aside}
            </div>
            {children}
        </div>
    );
}

function GroupLabel({ title, hint, required }: { title: string; hint?: string; required?: boolean }) {
    return (
        <div>
            <p className="text-sm font-semibold text-foreground">
                {title}
                {required && (
                    <span className="ml-0.5 text-destructive" aria-hidden>
                        *
                    </span>
                )}
            </p>
            {hint && <p className="mt-0.5 text-xs text-muted-foreground">{hint}</p>}
        </div>
    );
}

function FieldError({ message }: { message?: string }) {
    if (!message) {
        return null;
    }
    return (
        <p role="alert" className="text-sm font-medium text-destructive">
            {message}
        </p>
    );
}

function Badge({ tone, children }: { tone: 'info' | 'neutral'; children: ReactNode }) {
    const cls =
        tone === 'info'
            ? 'border-(--status-info-border) bg-(--status-info-bg) text-(--status-info-ink)'
            : 'border-(--status-neutral-border) bg-(--status-neutral-bg) text-(--status-neutral-ink)';
    return <span className={`rounded-md border px-2 py-0.5 text-xs font-medium ${cls}`}>{children}</span>;
}

function StepMarker({ number, complete }: { number: string; complete: boolean }) {
    return complete ? (
        <Check className="size-4 stroke-[2.5]" aria-label="Section complete" />
    ) : (
        <span className="text-xs font-semibold tabular-nums">{number}</span>
    );
}

/* ------------------------------------------------------------------ */

export default function TaskForm() {
    const {
        task,
        projects,
        units,
        unit_reviewers = {},
        users,
        reviewer_users = [],
        editable_people,
        editable_reviewers = null,
        categories = [],
        milestones,
        deliverables,
        parent_tasks,
        priorities,
        can,
        defaults,
    } = usePage<TaskFormProps>().props;
    const creating = task === null;
    const canAssignReviewer = can.assignReviewer ?? true;
    const canEstimate = can.estimate ?? false;
    const hasSubtasks = Boolean(task?.has_subtasks);
    const [collaboratorsPickerOpen, setCollaboratorsPickerOpen] = useState(false);

    const form = useForm<FormData>({
        title: task?.title ?? '',
        description: task?.description ?? '',
        project_id: defaults.project_id ? String(defaults.project_id) : '',
        parent_task_id: task?.parent_task_id ? String(task.parent_task_id) : defaults.parent_task_id ? String(defaults.parent_task_id) : '',
        organizational_unit_id: defaults.organizational_unit_id ? String(defaults.organizational_unit_id) : '',
        milestone_id: task?.milestone_id ? String(task.milestone_id) : '',
        deliverable_id: task?.deliverable_id ? String(task.deliverable_id) : '',
        task_category_id: task?.task_category_id ? String(task.task_category_id) : '',
        owner_user_id: String(task?.owner_user_id ?? defaults.owner_user_id),
        assignee_user_id: task?.assignee_user_id ? String(task.assignee_user_id) : defaults.assignee_user_id ? String(defaults.assignee_user_id) : '',
        reviewer_user_id: task?.reviewer_user_id ? String(task.reviewer_user_id) : '',
        collaborator_ids: (task?.collaborator_ids ?? []).map(String),
        estimated_hours: task?.estimated_hours ?? '',
        progress_weight: task?.weight_source ? String(task.progress_weight) : '',
        expected_output: task?.expected_output ?? '',
        priority: task?.priority ?? 'medium',
        start_date: task?.start_date ?? '',
        due_date: task?.due_date ?? '',
        is_recurring: task?.is_recurring ?? false,
        recurrence_pattern: task?.recurrence_pattern ?? 'weekly',
        recurrence_interval: String(task?.recurrence_interval ?? 1),
        recurrence_ends_at: task?.recurrence_ends_at ?? '',
    });

    const selected = creating ? projects.find((p) => String(p.id) === form.data.project_id) : undefined;
    const projectStartDate = selected?.start_date ?? task?.project_start_date ?? null;
    const projectEndDate = selected?.planned_end_date ?? task?.project_planned_end_date ?? null;

    const projectDateErrors = useMemo(() => {
        const errors: { start_date?: string; due_date?: string } = {};
        if (projectStartDate) {
            if (form.data.start_date && form.data.start_date < projectStartDate) {
                errors.start_date = `Start date cannot be before the project's start date (${projectStartDate}).`;
            }
            if (form.data.due_date && form.data.due_date < projectStartDate) {
                errors.due_date = `Completion deadline cannot be before the project's start date (${projectStartDate}).`;
            }
        }
        if (projectEndDate) {
            if (form.data.start_date && form.data.start_date > projectEndDate) {
                errors.start_date = `Start date cannot be after the project's planned end date (${projectEndDate}).`;
            }
            if (form.data.due_date && form.data.due_date > projectEndDate) {
                errors.due_date = `Completion deadline cannot be after the project's planned end date (${projectEndDate}).`;
            }
        }
        return errors;
    }, [form.data.start_date, form.data.due_date, projectStartDate, projectEndDate]);

    const milestoneOptions = creating ? (selected?.milestones ?? []) : milestones;
    const parentOptions = creating ? (selected?.tasks ?? []) : parent_tasks;
    const deliverableOptions = creating ? (selected?.deliverables ?? []) : deliverables;
    // Project tasks can go to the project's owner, lead, members and people of participating organizations.
    const peopleIds = creating ? selected?.people : (editable_people ?? undefined);
    const assignees = peopleIds ? users.filter((u) => peopleIds.includes(u.id)) : users;
    const assigneeOptions = assignees.map((u) => ({ value: String(u.id), label: u.label }));

    const selectedUnitId = creating && !selected && form.data.organizational_unit_id ? Number(form.data.organizational_unit_id) : null;
    const reviewerPoolIds = creating
        ? (selected?.reviewers ?? (selectedUnitId !== null ? unit_reviewers[selectedUnitId] : undefined))
        : (editable_reviewers ?? undefined);
    const filteredReviewers = (reviewerPoolIds ? reviewer_users.filter((u) => reviewerPoolIds.includes(u.id)) : reviewer_users).filter(
        (u) => String(u.id) !== String(form.data.assignee_user_id) || (!canAssignReviewer && String(u.id) === String(form.data.reviewer_user_id)),
    );
    const reviewerOptions = filteredReviewers.map((u) => ({ value: String(u.id), label: u.label }));

    function handleCategoryChange(nextId: string) {
        form.setData('task_category_id', nextId);
        if (nextId !== '') {
            const cat = categories.find((c) => String(c.id) === nextId);
            if (cat) {
                form.setData('progress_weight', String(cat.weight));
            }
        }
    }

    function submit(event: FormEvent<HTMLFormElement>) {
        event.preventDefault();

        if (projectDateErrors.start_date || projectDateErrors.due_date) {
            if (projectDateErrors.start_date) {
                form.setError('start_date', projectDateErrors.start_date);
            }
            if (projectDateErrors.due_date) {
                form.setError('due_date', projectDateErrors.due_date);
            }
            return;
        }

        form.transform((data) => {
            const {
                project_id,
                organizational_unit_id,
                owner_user_id,
                assignee_user_id,
                reviewer_user_id,
                task_category_id,
                progress_weight,
                estimated_hours,
                due_date,
                is_recurring,
                recurrence_pattern,
                recurrence_interval,
                recurrence_ends_at,
                ...rest
            } = data;

            return {
                ...rest,
                is_recurring,
                recurrence_pattern: is_recurring ? recurrence_pattern : null,
                recurrence_interval: is_recurring ? Number(recurrence_interval || 1) : 1,
                recurrence_ends_at: is_recurring && recurrence_ends_at ? recurrence_ends_at : null,
                ...(creating ? { project_id, organizational_unit_id, due_date } : {}),
                ...(can.assign ? { owner_user_id, assignee_user_id } : {}),
                ...(canAssignReviewer ? { reviewer_user_id } : {}),
                ...(canEstimate ? { estimated_hours } : {}),
                ...(canEstimate && !hasSubtasks ? { task_category_id, progress_weight } : {}),
            };
        });

        if (task === null) {
            form.post('/tasks');
        } else {
            form.put(`/tasks/${task.id}`);
        }
    }

    // Live duration, shown beside the dates
    const duration = useMemo(() => {
        if (!form.data.start_date || !form.data.due_date) {
            return null;
        }
        const start = new Date(form.data.start_date);
        const end = new Date(form.data.due_date);
        const diffTime = end.getTime() - start.getTime();
        if (diffTime < 0) {
            return { invalid: true, text: 'Deadline is before the start date' };
        }
        const diffDays = Math.ceil(diffTime / (1000 * 60 * 60 * 24)) + 1;
        const diffWeeks = Math.floor(diffDays / 7);
        const remainderDays = diffDays % 7;
        if (diffWeeks > 0) {
            return { invalid: false, text: `${diffDays} days (${diffWeeks} wk${diffWeeks > 1 ? 's' : ''}${remainderDays > 0 ? ` ${remainderDays}d` : ''})` };
        }
        return { invalid: false, text: `${diffDays} day${diffDays > 1 ? 's' : ''}` };
    }, [form.data.start_date, form.data.due_date]);

    /* ---------------- Completion guidance ---------------- */

    const showUnit = creating && form.data.project_id === '';
    const needsUnit = showUnit && can.assign;

    const scopeMissing = [
        !form.data.title.trim() && 'Task title',
        creating && !form.data.expected_output.trim() && 'Expected output',
        needsUnit && !form.data.organizational_unit_id && 'Unit',
    ].filter(Boolean) as string[];

    const scheduleMissing = [creating && !form.data.due_date && 'Completion deadline'].filter(Boolean) as string[];

    const requiredTotal = 1 + (creating ? 2 : 0) + (needsUnit ? 1 : 0);
    const missingAll = [...scopeMissing, ...scheduleMissing];
    const requiredDone = requiredTotal - missingAll.length;
    const progress = Math.round((requiredDone / requiredTotal) * 100);

    const scopeComplete = scopeMissing.length === 0;
    const scheduleComplete = scheduleMissing.length === 0 && !duration?.invalid && !projectDateErrors.start_date && !projectDateErrors.due_date;

    const sameAssigneeAndReviewer =
        form.data.reviewer_user_id !== '' && form.data.assignee_user_id !== '' && form.data.reviewer_user_id === form.data.assignee_user_id;

    const recurrenceSummary = (() => {
        const every = Number(form.data.recurrence_interval || 1);
        const unit = recurrenceLabels[form.data.recurrence_pattern];
        if (!unit) {
            return null;
        }
        const cadence = form.data.recurrence_pattern === 'biweekly' ? 'every 2 weeks' : every === 1 ? `every ${unit}` : `every ${every} ${unit}s`;
        return `A new task will be created ${cadence}${form.data.recurrence_ends_at ? `, until ${form.data.recurrence_ends_at}` : ', with no end date'}.`;
    })();

    const title = creating ? 'New task' : `Edit: ${task.title}`;

    return (
        <AccessShell title={title} hideHeader>
            <FormPage
                breadcrumbs={[{ label: 'Operations' }, { label: 'Tasks', href: '/tasks' }, { label: title }]}
                title={title}
                description="Describe the work and its expected output, set the schedule, and name who owns, performs and reviews it."
                onSubmit={submit}
                errors={form.errors}
                cancelHref={creating ? '/tasks' : `/tasks/${task.id}`}
                submitLabel={form.processing ? 'Saving...' : creating ? 'Create task' : 'Save changes'}
                processing={form.processing}
            >
                {/* Quiet progress summary: tells people what is left, nothing more. */}
                <div className="card-elevated px-5 py-4" aria-live="polite">
                    <div className="flex flex-wrap items-center justify-between gap-x-6 gap-y-1">
                        <p className="text-sm font-semibold text-foreground">
                            {missingAll.length === 0 ? 'All required details are filled in' : `${requiredDone} of ${requiredTotal} required details completed`}
                        </p>
                        <p className="text-xs text-muted-foreground">
                            {missingAll.length === 0 ? 'Review the optional sections, then save.' : `Still needed: ${missingAll.join(', ')}`}
                        </p>
                    </div>
                    <div
                        className="mt-3 h-1.5 overflow-hidden rounded-full bg-(--ait-30-track)"
                        role="progressbar"
                        aria-valuemin={0}
                        aria-valuemax={100}
                        aria-valuenow={progress}
                        aria-label="Required details completed"
                    >
                        <div className="grad-bar h-full rounded-full transition-all duration-300" style={{ width: `${progress}%` }} />
                    </div>
                </div>

                {/* ───────────── 01 · Scope & context ───────────── */}
                <FormSection
                    title="Task scope and context"
                    description="Start here. Say what needs to be done, what counts as finished, and where the task belongs."
                    icon={<StepMarker number="01" complete={scopeComplete} />}
                >
                    <div className="space-y-6">
                        <Panel icon={<CheckSquare className="size-4" />} title="Task definition">
                            <Field label="Task title" htmlFor="title" error={form.errors.title} required>
                                <input
                                    id="title"
                                    type="text"
                                    className={inputClass}
                                    placeholder="e.g. Reconcile supplier invoice discrepancies for October"
                                    value={form.data.title}
                                    onChange={(event) => form.setData('title', event.target.value)}
                                />
                            </Field>

                            <Field
                                label="Expected output"
                                htmlFor="expected_output"
                                error={form.errors.expected_output}
                                hint="The exact deliverable that makes this task complete, such as a signed report, an updated spreadsheet or a deployed change."
                                required={creating}
                            >
                                <textarea
                                    id="expected_output"
                                    rows={2}
                                    className={textareaClass}
                                    placeholder="e.g. Reconciliation report signed by the Department Manager and uploaded to Documents…"
                                    value={form.data.expected_output}
                                    onChange={(event) => form.setData('expected_output', event.target.value)}
                                />
                            </Field>

                            <Field
                                label="Description (optional)"
                                htmlFor="description"
                                error={form.errors.description}
                                hint="Background, required inputs and reference files the assignee will need."
                            >
                                <textarea
                                    id="description"
                                    rows={3}
                                    className={textareaClass}
                                    placeholder="Outline the steps, reference files and any requirements…"
                                    value={form.data.description}
                                    onChange={(event) => form.setData('description', event.target.value)}
                                />
                            </Field>
                        </Panel>

                        <Panel icon={<FolderKanban className="size-4" />} title="Project and unit">
                            <div className="grid gap-4 sm:grid-cols-2">
                                {creating ? (
                                    <Field
                                        label="Project"
                                        htmlFor="project_id"
                                        error={form.errors.project_id}
                                        hint={
                                            selected && (selected.start_date || selected.planned_end_date)
                                                ? `Project timeframe: ${selected.start_date ?? 'No start'} to ${selected.planned_end_date ?? 'No deadline'}.`
                                                : 'A task in a project uses its team and counts toward its progress.'
                                        }
                                    >
                                        <select
                                            id="project_id"
                                            className={selectClass}
                                            value={form.data.project_id}
                                            onChange={(e) => form.setData('project_id', e.target.value)}
                                        >
                                            <option value="">No project (standalone task)</option>
                                            {projects.map((p) => (
                                                <option key={p.id} value={p.id}>
                                                    {p.label}
                                                </option>
                                            ))}
                                        </select>
                                    </Field>
                                ) : (
                                    <Field
                                        label="Project"
                                        htmlFor="project_label"
                                        hint={
                                            projectStartDate || projectEndDate
                                                ? `Project timeframe: ${projectStartDate ?? 'No start'} to ${projectEndDate ?? 'No deadline'}.`
                                                : undefined
                                        }
                                    >
                                        <div className="flex h-10 items-center rounded-xl border border-border bg-muted/40 px-3.5 text-sm font-medium text-foreground">
                                            {task.project_label ?? 'No project (standalone task)'}
                                        </div>
                                    </Field>
                                )}

                                {showUnit && (
                                    <Field
                                        label="Unit"
                                        htmlFor="organizational_unit_id"
                                        error={form.errors.organizational_unit_id}
                                        hint={can.assign ? 'A standalone task must belong to a unit so access can be controlled.' : 'Automatically set to your unit.'}
                                        required={can.assign}
                                    >
                                        <select
                                            id="organizational_unit_id"
                                            className={`${selectClass} disabled:cursor-not-allowed disabled:opacity-60`}
                                            value={form.data.organizational_unit_id}
                                            disabled={!can.assign}
                                            onChange={(e) => form.setData('organizational_unit_id', e.target.value)}
                                        >
                                            {can.assign && <option value="">Choose a unit…</option>}
                                            {units.map((u) => (
                                                <option key={u.id} value={u.id}>
                                                    {u.name}
                                                </option>
                                            ))}
                                        </select>
                                    </Field>
                                )}

                                {milestoneOptions.length > 0 && (
                                    <Field
                                        label="Milestone (optional)"
                                        htmlFor="milestone_id"
                                        error={form.errors.milestone_id}
                                        hint="A milestone completes automatically when all its tasks are done."
                                    >
                                        <select
                                            id="milestone_id"
                                            className={selectClass}
                                            value={form.data.milestone_id}
                                            onChange={(e) => form.setData('milestone_id', e.target.value)}
                                        >
                                            <option value="">Not tied to a milestone</option>
                                            {milestoneOptions.map((m) => (
                                                <option key={m.id} value={m.id}>
                                                    {m.title}
                                                </option>
                                            ))}
                                        </select>
                                    </Field>
                                )}

                                {deliverableOptions.length > 0 && (
                                    <Field label="Deliverable (optional)" htmlFor="deliverable_id" error={form.errors.deliverable_id}>
                                        <select
                                            id="deliverable_id"
                                            className={selectClass}
                                            value={form.data.deliverable_id}
                                            onChange={(e) => form.setData('deliverable_id', e.target.value)}
                                        >
                                            <option value="">No deliverable</option>
                                            {deliverableOptions.map((d) => (
                                                <option key={d.id} value={d.id}>
                                                    {d.title}
                                                </option>
                                            ))}
                                        </select>
                                    </Field>
                                )}

                                {parentOptions.length > 0 && (
                                    <Field
                                        label="Parent task (optional)"
                                        htmlFor="parent_task_id"
                                        error={form.errors.parent_task_id}
                                        hint="Makes this a subtask. It cannot be due after its parent."
                                    >
                                        <select
                                            id="parent_task_id"
                                            className={selectClass}
                                            value={form.data.parent_task_id}
                                            onChange={(e) => form.setData('parent_task_id', e.target.value)}
                                        >
                                            <option value="">Top-level task (no parent)</option>
                                            {parentOptions.map((t) => (
                                                <option key={t.id} value={t.id}>
                                                    {t.label}
                                                </option>
                                            ))}
                                        </select>
                                    </Field>
                                )}
                            </div>
                        </Panel>
                    </div>
                </FormSection>

                {/* ───────────── 02 · Schedule, priority & effort ───────────── */}
                <FormSection
                    title="Schedule, priority and effort"
                    description="Set the dates, how urgent the task is, and how much it counts toward progress."
                    icon={<StepMarker number="02" complete={scheduleComplete} />}
                >
                    <div className="space-y-6">
                        <Panel
                            icon={<Calendar className="size-4" />}
                            title="Schedule"
                            aside={
                                (projectDateErrors.start_date || projectDateErrors.due_date) ? (
                                    <span
                                        className="inline-flex items-center gap-1.5 rounded-full border border-(--status-danger-border) bg-(--status-danger-bg) px-3 py-1 text-xs font-medium text-(--status-danger-ink)"
                                        role="alert"
                                    >
                                        <Clock className="size-3.5" aria-hidden />
                                        Outside project schedule
                                    </span>
                                ) : duration ? (
                                    <span
                                        className={`inline-flex items-center gap-1.5 rounded-full border px-3 py-1 text-xs font-medium ${duration.invalid
                                                ? 'border-(--status-danger-border) bg-(--status-danger-bg) text-(--status-danger-ink)'
                                                : 'border-(--status-info-border) bg-(--status-info-bg) text-(--status-info-ink)'
                                            }`}
                                        role={duration.invalid ? 'alert' : undefined}
                                    >
                                        <Clock className="size-3.5" aria-hidden />
                                        {duration.invalid ? duration.text : `Duration: ${duration.text}`}
                                    </span>
                                ) : null
                            }
                        >
                            {(projectDateErrors.start_date || projectDateErrors.due_date) && (
                                <div className="mb-4 rounded-xl border border-(--status-danger-border) bg-(--status-danger-bg) p-3 text-xs text-(--status-danger-ink)" role="alert">
                                    <p className="font-semibold">Task dates must be within the project's schedule ({projectStartDate ?? '…'} to {projectEndDate ?? '…'}):</p>
                                    <ul className="mt-1 list-disc pl-4 space-y-0.5">
                                        {projectDateErrors.start_date && <li>{projectDateErrors.start_date}</li>}
                                        {projectDateErrors.due_date && <li>{projectDateErrors.due_date}</li>}
                                    </ul>
                                </div>
                            )}

                            <div className="grid gap-4 sm:grid-cols-2">
                                <Field
                                    label="Start date (optional)"
                                    htmlFor="start_date"
                                    error={form.errors.start_date || projectDateErrors.start_date}
                                    hint={projectStartDate || projectEndDate ? `Project timeframe: ${projectStartDate ?? '…'} to ${projectEndDate ?? '…'}` : undefined}
                                >
                                    <input
                                        id="start_date"
                                        type="date"
                                        min={projectStartDate || undefined}
                                        max={form.data.due_date || projectEndDate || undefined}
                                        className={inputClass}
                                        value={form.data.start_date}
                                        onChange={(event) => {
                                            form.setData('start_date', event.target.value);
                                            if (form.errors.start_date) form.clearErrors('start_date');
                                        }}
                                    />
                                </Field>

                                {creating ? (
                                    <Field
                                        label="Completion deadline"
                                        htmlFor="due_date"
                                        error={form.errors.due_date || projectDateErrors.due_date}
                                        hint={
                                            projectEndDate
                                                ? `The target finish date. Must be on or before project end date (${projectEndDate}).`
                                                : "The target finish date. It must be on or after the start date."
                                        }
                                        required
                                    >
                                        <input
                                            id="due_date"
                                            type="date"
                                            min={form.data.start_date || projectStartDate || undefined}
                                            max={projectEndDate || undefined}
                                            className={inputClass}
                                            value={form.data.due_date}
                                            onChange={(event) => {
                                                form.setData('due_date', event.target.value);
                                                if (form.errors.due_date) form.clearErrors('due_date');
                                            }}
                                        />
                                    </Field>
                                ) : (
                                    <Field
                                        label="Current deadline"
                                        htmlFor="due_date"
                                        hint="To change it, use the Deadlines tab on the task page."
                                    >
                                        <input
                                            id="due_date"
                                            type="date"
                                            className={inputClass + ' cursor-not-allowed bg-muted text-muted-foreground'}
                                            value={form.data.due_date}
                                            readOnly
                                        />
                                    </Field>
                                )}
                            </div>
                        </Panel>

                        <div className="space-y-2">
                            <GroupLabel title="Priority" hint="Sets how this task ranks against others." required />
                            <div role="radiogroup" aria-label="Priority" className="flex flex-wrap gap-2">
                                {priorities.map((item) => {
                                    const tone = priorityTones[item] ?? priorityTones.medium;
                                    const isSelected = form.data.priority === item;
                                    return (
                                        <button
                                            key={item}
                                            type="button"
                                            role="radio"
                                            aria-checked={isSelected}
                                            onClick={() => form.setData('priority', item)}
                                            className={`flex h-10 min-w-24 flex-1 items-center justify-center gap-2 rounded-lg border px-3 text-sm font-medium transition-colors focus-visible:ring-2 focus-visible:ring-ring focus-visible:outline-none ${isSelected ? tone.selected : 'border-input bg-card text-muted-foreground hover:bg-muted/50'
                                                }`}
                                        >
                                            <span className={`size-2 rounded-full ${tone.dot}`} aria-hidden />
                                            <span>{priorityTones[item]?.label ?? humanize(item)}</span>
                                        </button>
                                    );
                                })}
                            </div>
                            <FieldError message={form.errors.priority} />
                        </div>

                        {hasSubtasks ? (
                            <div className="space-y-3 rounded-xl border border-blue-200 bg-blue-50/70 p-4">
                                <p className="text-xs font-semibold text-blue-900">
                                    Subtask weight rollup: {task?.leaf_weight_rollup?.done ?? 0} / {task?.leaf_weight_rollup?.total ?? 0} across{' '}
                                    {task?.leaf_weight_rollup?.leaf_count ?? 0} leaf subtask(s)
                                </p>
                                <p className="text-xs text-blue-800">
                                    Because this task has subtasks, its weight is calculated automatically from its leaf subtasks rather than set directly.
                                </p>
                                {canEstimate && (
                                    <Field
                                        label="Estimated effort in hours (optional)"
                                        htmlFor="estimated_hours"
                                        error={form.errors.estimated_hours}
                                        hint="Planned hours needed to finish the task."
                                    >
                                        <input
                                            id="estimated_hours"
                                            type="number"
                                            min="0"
                                            step="0.5"
                                            placeholder="e.g. 8"
                                            className={inputClass}
                                            value={form.data.estimated_hours}
                                            onChange={(event) => form.setData('estimated_hours', event.target.value)}
                                        />
                                    </Field>
                                )}
                            </div>
                        ) : canEstimate ? (
                            <div className="grid gap-4 sm:grid-cols-3">
                                <Field
                                    label="Task category (optional)"
                                    htmlFor="task_category_id"
                                    error={form.errors.task_category_id}
                                    hint="Copies the category’s weight as a frozen snapshot."
                                >
                                    <select
                                        id="task_category_id"
                                        className={selectClass}
                                        value={form.data.task_category_id}
                                        onChange={(e) => handleCategoryChange(e.target.value)}
                                    >
                                        <option value="">— Custom / no category —</option>
                                        {categories.map((c) => (
                                            <option key={c.id} value={String(c.id)}>
                                                {c.name} (weight {c.weight})
                                            </option>
                                        ))}
                                    </select>
                                </Field>

                                <Field
                                    label="Progress weight (1–100)"
                                    htmlFor="progress_weight"
                                    error={form.errors.progress_weight}
                                    hint="1–100 scale. Leave blank to keep default (1)."
                                >
                                    <input
                                        id="progress_weight"
                                        type="number"
                                        step="1"
                                        min="1"
                                        max="100"
                                        placeholder="1 (default)"
                                        className={inputClass}
                                        value={form.data.progress_weight}
                                        onChange={(event) => form.setData('progress_weight', event.target.value)}
                                    />
                                </Field>

                                <Field
                                    label="Estimated effort in hours (optional)"
                                    htmlFor="estimated_hours"
                                    error={form.errors.estimated_hours}
                                    hint="Planned hours needed to finish the task."
                                >
                                    <input
                                        id="estimated_hours"
                                        type="number"
                                        min="0"
                                        step="0.5"
                                        placeholder="e.g. 8"
                                        className={inputClass}
                                        value={form.data.estimated_hours}
                                        onChange={(event) => form.setData('estimated_hours', event.target.value)}
                                    />
                                </Field>
                            </div>
                        ) : (
                            <p className="rounded-xl border border-border bg-muted/30 px-4 py-3 text-xs text-muted-foreground">
                                Task category, progress weight (1–100), and optional estimated hours will be set by the assigned Reviewer (default weight is 1 if left unestimated).
                            </p>
                        )}
                    </div>
                </FormSection>

                {/* ───────────── 03 · People ───────────── */}
                <FormSection
                    title="People"
                    description="Choose who is accountable, who does the work, and who signs it off."
                    icon={<StepMarker number="03" complete={false} />}
                >
                    <div className="space-y-6">
                        {creating && selected && (
                            <p className="text-xs text-muted-foreground">People shown are limited to this project’s owner, lead, members and participating units.</p>
                        )}

                        <div className="grid gap-4 sm:grid-cols-2">
                            <div className="space-y-3 rounded-xl border border-border bg-card p-4">
                                <div className="flex items-center justify-between gap-2">
                                    <div className="flex items-center gap-2">
                                        <Shield className="size-4 text-primary" aria-hidden />
                                        <span className="text-sm font-semibold text-foreground">Task owner</span>
                                    </div>
                                    <Badge tone={can.assign ? 'info' : 'neutral'}>{can.assign ? 'Required' : 'Read only'}</Badge>
                                </div>
                                <p className="text-xs leading-snug text-muted-foreground">Accountable for the outcome, resources and approvals.</p>
                                <Field label="Owner" htmlFor="owner_user_id" required={can.assign} error={form.errors.owner_user_id}>
                                    <SearchableSelect
                                        id="owner_user_id"
                                        options={users.map((u) => ({ value: String(u.id), label: u.label }))}
                                        value={String(form.data.owner_user_id)}
                                        onChange={(val) => form.setData('owner_user_id', val)}
                                        placeholder="Choose an owner…"
                                        searchPlaceholder="Search people…"
                                        disabled={!can.assign}
                                        hasError={Boolean(form.errors.owner_user_id)}
                                    />
                                </Field>
                            </div>

                            <div className="space-y-3 rounded-xl border border-border bg-card p-4">
                                <div className="flex items-center justify-between gap-2">
                                    <div className="flex items-center gap-2">
                                        <UserCheck className="size-4 text-primary" aria-hidden />
                                        <span className="text-sm font-semibold text-foreground">Assignee</span>
                                    </div>
                                    <Badge tone="neutral">{can.assign ? 'Optional' : 'Read only'}</Badge>
                                </div>
                                <p className="text-xs leading-snug text-muted-foreground">Does the work and submits the deliverable. Can be assigned later.</p>
                                <Field label="Assignee" htmlFor="assignee_user_id" error={form.errors.assignee_user_id}>
                                    <SearchableSelect
                                        id="assignee_user_id"
                                        options={can.assign ? assigneeOptions : users.map((u) => ({ value: String(u.id), label: u.label }))}
                                        value={String(form.data.assignee_user_id)}
                                        onChange={(val) => form.setData('assignee_user_id', val)}
                                        placeholder="Unassigned"
                                        searchPlaceholder="Search people…"
                                        clearable={can.assign}
                                        disabled={!can.assign}
                                        hasError={Boolean(form.errors.assignee_user_id)}
                                    />
                                </Field>
                            </div>
                        </div>

                        <div className="space-y-3 rounded-xl border border-border bg-card p-4">
                            <div className="flex items-center justify-between gap-2">
                                <div className="flex items-center gap-2">
                                    <FileCheck className="size-4 text-primary" aria-hidden />
                                    <span className="text-sm font-semibold text-foreground">Reviewer</span>
                                </div>
                                <Badge tone="neutral">{canAssignReviewer ? 'Optional' : 'Locked'}</Badge>
                            </div>
                            <p className="text-xs leading-snug text-muted-foreground">
                                {canAssignReviewer
                                    ? 'Only people authorized to size and review tasks in this scope appear here. The reviewer cannot be the assignee.'
                                    : 'Reviewer selection is locked once the task has been sized or submitted for review.'}
                            </p>
                            <Field label="Reviewer" htmlFor="reviewer_user_id" error={form.errors.reviewer_user_id}>
                                <SearchableSelect
                                    id="reviewer_user_id"
                                    options={reviewerOptions}
                                    value={String(form.data.reviewer_user_id)}
                                    onChange={(val) => form.setData('reviewer_user_id', val)}
                                    placeholder="No reviewer"
                                    searchPlaceholder="Search eligible reviewers…"
                                    clearable={canAssignReviewer}
                                    disabled={!canAssignReviewer}
                                    hasError={Boolean(form.errors.reviewer_user_id)}
                                />
                            </Field>
                            {sameAssigneeAndReviewer && (
                                <p
                                    role="alert"
                                    className="rounded-lg border border-(--status-warn-border) bg-(--status-warn-bg) px-3 py-2 text-xs font-medium text-(--status-warn-ink)"
                                >
                                    The reviewer and the assignee are the same person. Choose a different reviewer.
                                </p>
                            )}
                        </div>

                        <div
                            className={`space-y-4 rounded-xl border border-(--ait-card-header-border) bg-(--ait-tint-well) p-5 transition-all duration-200 ${collaboratorsPickerOpen ? 'border-primary/40 pb-72 ring-2 ring-primary/10' : ''
                                }`}
                        >
                            <div className="flex items-center gap-2 text-sm font-semibold text-foreground">
                                <Users className="size-4 text-primary" aria-hidden />
                                <span>Collaborators (optional)</span>
                            </div>

                            <Field
                                label="Supporting team members"
                                htmlFor="collaborators"
                                error={form.errors.collaborator_ids}
                                hint="People who help the assignee. They can view the task and contribute to it."
                            >
                                <SearchableMultiSelect
                                    id="collaborators"
                                    options={assigneeOptions}
                                    value={form.data.collaborator_ids}
                                    onChange={(next) => form.setData('collaborator_ids', next)}
                                    onOpenChange={setCollaboratorsPickerOpen}
                                    placeholder="Select collaborators…"
                                    searchPlaceholder="Search people by name or title…"
                                    hasError={Boolean(form.errors.collaborator_ids)}
                                />
                            </Field>
                        </div>
                    </div>
                </FormSection>

                {/* ───────────── 04 · Recurrence ───────────── */}
                <FormSection
                    title="Repeat schedule"
                    description="Only needed for work that happens on a regular cycle. Skip this if the task is one-off."
                    icon={<StepMarker number="04" complete={false} />}
                >
                    <div className="space-y-4">
                        <label className="flex cursor-pointer items-start gap-3 rounded-xl border border-border bg-card p-4 transition-colors hover:bg-muted/30">
                            <input
                                type="checkbox"
                                className="mt-0.5 size-4 accent-primary"
                                checked={form.data.is_recurring}
                                onChange={(e) => form.setData('is_recurring', e.target.checked)}
                            />
                            <span>
                                <span className="block text-sm font-semibold text-foreground">Repeat this task automatically</span>
                                <span className="block text-xs text-muted-foreground">New copies of the task are created on the schedule you set below.</span>
                            </span>
                        </label>

                        {form.data.is_recurring && (
                            <Panel icon={<Repeat className="size-4" />} title="Repeat settings">
                                <div className="grid gap-4 sm:grid-cols-3">
                                    <Field label="Frequency" htmlFor="recurrence_pattern" required error={form.errors.recurrence_pattern}>
                                        <select
                                            id="recurrence_pattern"
                                            className={selectClass}
                                            value={form.data.recurrence_pattern}
                                            onChange={(e) => form.setData('recurrence_pattern', e.target.value)}
                                        >
                                            <option value="daily">Daily</option>
                                            <option value="weekly">Weekly</option>
                                            <option value="biweekly">Every 2 weeks</option>
                                            <option value="monthly">Monthly</option>
                                            <option value="quarterly">Quarterly</option>
                                            <option value="yearly">Yearly</option>
                                        </select>
                                    </Field>

                                    <Field
                                        label="Repeat every"
                                        htmlFor="recurrence_interval"
                                        error={form.errors.recurrence_interval}
                                        required
                                        hint="1 means every period, 2 means every second period."
                                    >
                                        <input
                                            id="recurrence_interval"
                                            type="number"
                                            min="1"
                                            max="365"
                                            className={inputClass}
                                            value={form.data.recurrence_interval}
                                            onChange={(e) => form.setData('recurrence_interval', e.target.value)}
                                        />
                                    </Field>

                                    <Field
                                        label="End date (optional)"
                                        htmlFor="recurrence_ends_at"
                                        error={form.errors.recurrence_ends_at}
                                        hint="Leave empty to repeat with no end."
                                    >
                                        <input
                                            id="recurrence_ends_at"
                                            type="date"
                                            className={inputClass}
                                            value={form.data.recurrence_ends_at}
                                            onChange={(e) => form.setData('recurrence_ends_at', e.target.value)}
                                        />
                                    </Field>
                                </div>

                                {recurrenceSummary && <p className="text-xs font-medium text-muted-foreground">{recurrenceSummary}</p>}
                            </Panel>
                        )}
                    </div>
                </FormSection>
            </FormPage>
        </AccessShell>
    );
}