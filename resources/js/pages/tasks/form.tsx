import { FormEvent } from 'react';
import { useForm, usePage } from '@inertiajs/react';
import AccessShell from '../../components/access/access-shell';
import FormPage, { FormSection } from '../../components/common/form-page';
import { SearchableMultiSelect, SearchableSelect } from '../../components/common/searchable-select';
import { Field, inputClass } from '../../components/access/ui';
import { humanize } from '../../lib/projects';

type TaskData = {
    id: number;
    task_number: string;
    title: string;
    description: string | null;
    project_label: string | null;
    parent_task_id: number | null;
    milestone_id: number | null;
    deliverable_id: number | null;
    owner_user_id: number;
    assignee_user_id: number | null;
    reviewer_user_id: number | null;
    collaborator_ids: number[];
    estimated_hours: string | null;
    progress_weight: number;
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
    people: number[];
    milestones: { id: number; title: string }[];
    deliverables: { id: number; title: string }[];
    tasks: { id: number; label: string }[];
};

type TaskFormProps = {
    task: TaskData | null;
    projects: ProjectOption[];
    units: { id: number; name: string }[];
    users: { id: number; label: string }[];
    editable_people: number[] | null;
    milestones: { id: number; title: string }[];
    deliverables: { id: number; title: string }[];
    parent_tasks: { id: number; label: string }[];
    priorities: string[];
    can: { assign: boolean };
    defaults: { owner_user_id: number; project_id: number | null; parent_task_id: number | null };
};

type FormData = {
    title: string;
    description: string;
    project_id: string;
    parent_task_id: string;
    organizational_unit_id: string;
    milestone_id: string;
    deliverable_id: string;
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

export default function TaskForm() {
    const { task, projects, units, users, editable_people, milestones, deliverables, parent_tasks, priorities, can, defaults } = usePage<TaskFormProps>().props;
    const creating = task === null;

    const form = useForm<FormData>({
        title: task?.title ?? '',
        description: task?.description ?? '',
        project_id: defaults.project_id ? String(defaults.project_id) : '',
        parent_task_id: task?.parent_task_id ? String(task.parent_task_id) : defaults.parent_task_id ? String(defaults.parent_task_id) : '',
        organizational_unit_id: '',
        milestone_id: task?.milestone_id ? String(task.milestone_id) : '',
        deliverable_id: task?.deliverable_id ? String(task.deliverable_id) : '',
        owner_user_id: String(task?.owner_user_id ?? defaults.owner_user_id),
        assignee_user_id: task?.assignee_user_id ? String(task.assignee_user_id) : '',
        reviewer_user_id: task?.reviewer_user_id ? String(task.reviewer_user_id) : '',
        collaborator_ids: (task?.collaborator_ids ?? []).map(String),
        estimated_hours: task?.estimated_hours ?? '',
        progress_weight: String(task?.progress_weight ?? 1),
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
    const milestoneOptions = creating ? (selected?.milestones ?? []) : milestones;
    const parentOptions = creating ? (selected?.tasks ?? []) : parent_tasks;
    const deliverableOptions = creating ? (selected?.deliverables ?? []) : deliverables;
    // Project tasks can go to the project's owner, lead, members and people of participating organizations.
    const peopleIds = creating ? selected?.people : (editable_people ?? undefined);
    const assignees = peopleIds ? users.filter((u) => peopleIds.includes(u.id)) : users;

    function submit(event: FormEvent<HTMLFormElement>) {
        event.preventDefault();

        form.transform((data) => {
            const { project_id, organizational_unit_id, owner_user_id, assignee_user_id, due_date, is_recurring, recurrence_pattern, recurrence_interval, recurrence_ends_at, ...rest } = data;

            return {
                ...rest,
                is_recurring,
                recurrence_pattern: is_recurring ? recurrence_pattern : null,
                recurrence_interval: is_recurring ? Number(recurrence_interval || 1) : 1,
                recurrence_ends_at: is_recurring && recurrence_ends_at ? recurrence_ends_at : null,
                ...(creating ? { project_id, organizational_unit_id, due_date } : {}),
                ...(can.assign ? { owner_user_id, assignee_user_id } : {}),
            };
        });

        if (task === null) {
            form.post('/tasks');
        } else {
            form.put(`/tasks/${task.id}`);
        }
    }

    const text = (key: 'title' | 'start_date' | 'due_date' | 'estimated_hours', label: string, type = 'text') => (
        <Field label={label} htmlFor={key} error={form.errors[key]}>
            <input id={key} type={type} className={inputClass} value={form.data[key]} onChange={(event) => form.setData(key, event.target.value)} />
        </Field>
    );

    const select = (key: keyof FormData, label: string, options: { value: string | number; label: string }[], empty: string, hint?: string) => (
        <Field label={label} htmlFor={key} error={form.errors[key]} hint={hint}>
            <select id={key} className={inputClass} value={String(form.data[key] ?? '')} onChange={(event) => form.setData(key as any, event.target.value)}>
                <option value="">{empty}</option>
                {options.map((option) => (
                    <option key={option.value} value={option.value}>
                        {option.label}
                    </option>
                ))}
            </select>
        </Field>
    );

    const userSelect = (key: 'reviewer_user_id' | 'owner_user_id' | 'assignee_user_id', label: string, options: { id: number; label: string }[], empty: string, hint?: string) => (
        <Field label={label} htmlFor={key} error={form.errors[key]} hint={hint}>
            <SearchableSelect
                id={key}
                options={options.map((option) => ({ value: String(option.id), label: option.label }))}
                value={String(form.data[key] ?? '')}
                onChange={(val) => form.setData(key, val)}
                placeholder={empty}
                searchPlaceholder="Search people…"
                clearable
                hasError={Boolean(form.errors[key])}
            />
        </Field>
    );

    return (
        <AccessShell title={creating ? 'New task' : `Edit: ${task.title}`} hideHeader>
            <FormPage
                breadcrumbs={[{ label: 'Operations' }, { label: 'Tasks', href: '/tasks' }, { label: creating ? 'New task' : `Edit: ${task.title}` }]}
                title={creating ? 'New task' : `Edit: ${task.title}`}
                onSubmit={submit}
                errors={form.errors}
                cancelHref={creating ? '/tasks' : `/tasks/${task.id}`}
                submitLabel={form.processing ? 'Saving...' : creating ? 'Create task' : 'Save changes'}
                processing={form.processing}
            >
                <FormSection title="Task">
                    <div className="grid gap-4 sm:grid-cols-2">
                        <div className="sm:col-span-2">{text('title', 'Title')}</div>
                        <div className="sm:col-span-2">
                            <Field label="Description" htmlFor="description" error={form.errors.description}>
                                <textarea id="description" rows={3} className={inputClass} value={form.data.description} onChange={(event) => form.setData('description', event.target.value)} />
                            </Field>
                        </div>

                        {creating ? (
                            select('project_id', 'Project', projects.map((p) => ({ value: p.id, label: p.label })), 'No project (standalone task)')
                        ) : (
                            <Field label="Project" htmlFor="project_label">
                                <p id="project_label" className="py-2 text-sm text-slate-700">{task.project_label ?? 'No project'}</p>
                            </Field>
                        )}

                        {creating && form.data.project_id === '' && select('organizational_unit_id', 'Unit', units.map((u) => ({ value: u.id, label: u.name })), 'Choose a unit', 'Standalone tasks belong to a unit.')}

                        {milestoneOptions.length > 0 && select('milestone_id', 'Milestone', milestoneOptions.map((m) => ({ value: m.id, label: m.title })), 'Not tied to a milestone')}
                        {deliverableOptions.length > 0 && select('deliverable_id', 'Contributes to deliverable', deliverableOptions.map((d) => ({ value: d.id, label: d.title })), 'No deliverable')}
                        {parentOptions.length > 0 && select('parent_task_id', 'Parent task', parentOptions.map((t) => ({ value: t.id, label: t.label })), 'Top-level task', 'Makes this a subtask. It must belong to the same project and cannot be due after its parent.')}

                        {select('priority', 'Priority', priorities.map((p) => ({ value: p, label: humanize(p) })), 'Choose priority')}
                        {text('start_date', 'Start date', 'date')}
                        {creating ? (
                            text('due_date', 'Deadline', 'date')
                        ) : (
                            <div className="sm:col-span-2">
                                <Field label="Current deadline" htmlFor="due_date">
                                    <input
                                        id="due_date"
                                        type="date"
                                        className={inputClass + ' bg-slate-50'}
                                        value={form.data.due_date}
                                        readOnly
                                    />
                                    <p className="mt-1 text-xs text-slate-500">Deadline changes are made through the Deadlines tab on the task detail page.</p>
                                </Field>
                            </div>
                        )}
                        {text('estimated_hours', 'Estimated effort (hours)', 'number')}
                        <Field label="Progress weight" htmlFor="progress_weight" error={form.errors.progress_weight} hint="How much this task counts in the project's progress. 1 = normal. Ignored when the task has subtasks.">
                            <input id="progress_weight" type="number" step="0.01" min="0.01" className={inputClass} value={form.data.progress_weight} onChange={(event) => form.setData('progress_weight', event.target.value)} />
                        </Field>
                        {userSelect('reviewer_user_id', 'Reviewer / approver', assignees, 'No reviewer', 'Needed to submit the task for review. Must differ from the assignee.')}
                        <div className="sm:col-span-2">
                            <Field label="Expected output" htmlFor="expected_output" error={form.errors.expected_output}>
                                <textarea id="expected_output" rows={2} className={inputClass} value={form.data.expected_output} onChange={(event) => form.setData('expected_output', event.target.value)} />
                            </Field>
                        </div>
                        <div className="sm:col-span-2">
                            <Field label="Collaborators" htmlFor="collaborators" error={form.errors.collaborator_ids}>
                                <SearchableMultiSelect
                                    id="collaborators"
                                    options={assignees.map((u) => ({ value: String(u.id), label: u.label }))}
                                    value={form.data.collaborator_ids}
                                    onChange={(next) => form.setData('collaborator_ids', next)}
                                    placeholder="Select collaborators…"
                                    searchPlaceholder="Search people…"
                                    hasError={Boolean(form.errors.collaborator_ids)}
                                />
                            </Field>
                        </div>
                    </div>
                </FormSection>

                <FormSection title="Recurrence" description="Set up this task to recur automatically on a regular schedule.">
                    <div className="space-y-4">
                        <label className="flex items-center gap-2 cursor-pointer">
                            <input
                                type="checkbox"
                                className="size-4 rounded border-slate-300 text-brand-teal focus:ring-brand-teal"
                                checked={form.data.is_recurring}
                                onChange={(e) => form.setData('is_recurring', e.target.checked)}
                            />
                            <span className="text-sm font-medium text-slate-800">Repeat this task automatically</span>
                        </label>

                        {form.data.is_recurring && (
                            <div className="grid gap-4 rounded-xl border border-teal-100 bg-teal-50/30 p-4 sm:grid-cols-3">
                                <div>
                                    <Field label="Frequency" htmlFor="recurrence_pattern" error={form.errors.recurrence_pattern}>
                                        <select
                                            id="recurrence_pattern"
                                            className={inputClass}
                                            value={form.data.recurrence_pattern}
                                            onChange={(e) => form.setData('recurrence_pattern', e.target.value)}
                                        >
                                            <option value="daily">Daily</option>
                                            <option value="weekly">Weekly</option>
                                            <option value="biweekly">Bi-weekly (Every 2 weeks)</option>
                                            <option value="monthly">Monthly</option>
                                            <option value="quarterly">Quarterly</option>
                                            <option value="yearly">Yearly</option>
                                        </select>
                                    </Field>
                                </div>
                                <div>
                                    <Field label="Repeat every" htmlFor="recurrence_interval" error={form.errors.recurrence_interval} hint="e.g. 1 = every period, 2 = every 2 periods">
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
                                </div>
                                <div>
                                    <Field label="End date (optional)" htmlFor="recurrence_ends_at" error={form.errors.recurrence_ends_at} hint="Leave empty to recur indefinitely">
                                        <input
                                            id="recurrence_ends_at"
                                            type="date"
                                            className={inputClass}
                                            value={form.data.recurrence_ends_at}
                                            onChange={(e) => form.setData('recurrence_ends_at', e.target.value)}
                                        />
                                    </Field>
                                </div>
                            </div>
                        )}
                    </div>
                </FormSection>

                {can.assign && (
                    <FormSection title="Ownership and assignment" description="The owner is accountable for the task; the assignee does the work. For a project task the assignee must be the project's owner, lead, a member or someone from a participating organization.">
                        <div className="grid gap-4 sm:grid-cols-2">
                            {userSelect('owner_user_id', 'Owner', users, 'Choose an owner')}
                            {userSelect('assignee_user_id', 'Assignee', assignees, 'Unassigned')}
                        </div>
                    </FormSection>
                )}
            </FormPage>
        </AccessShell>
    );
}
