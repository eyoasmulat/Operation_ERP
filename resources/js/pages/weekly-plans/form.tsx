import { FormEvent, useState, useMemo } from 'react';
import { useForm, usePage } from '@inertiajs/react';
import AccessShell from '../../components/access/access-shell';
import FormPage, { FormSection } from '../../components/common/form-page';
import { Field, dangerButton, inputClass, linkButton } from '../../components/access/ui';
import { humanize } from '../../lib/projects';
import { OptionChecklist, type Option } from '../../components/common/option-checklist';

type CommitmentDraft = {
    title: string;
    description: string;
    expected_output: string;
    responsible_employee_ids: string[];
    assignee_user_id: string;
    priority: string;
    due_date: string;
    estimated_hours: string;
    task_id: string;
    project_deliverable_id: string;
    meeting_id: string;
    requires_evidence: boolean;
    carried_from_commitment_id?: string;
};

type FormProps = {
    plan: {
        id: number;
        title: string | null;
        notes: string | null;
        period_start: string | null;
        period_end: string | null;
        organizational_unit_id: number | null;
        project_id: number | null;
        owner_user_id: number | null;
        reviewer_user_id: number | null;
        capacity_hours_per_assignee: string | number | null;
        commitments: {
            id: number;
            title: string;
            description: string | null;
            expected_output: string | null;
            assignee_user_id: number | null;
            responsible_employee_ids?: number[];
            priority: string;
            due_date: string | null;
            estimated_hours: string | number | null;
            task_id: number | null;
            project_deliverable_id: number | null;
            meeting_id: number | null;
            requires_evidence: boolean;
        }[];
    } | null;
    defaults: {
        project_id: number | null;
        organizational_unit_id: number | null;
        period_start: string;
        period_end: string;
        owner_user_id: number;
        reviewer_user_id: number;
        capacity_hours_per_assignee: string;
    };
    seed_from_previous: {
        title: string;
        description: string | null;
        expected_output: string | null;
        assignee_user_id: number | null;
        responsible_employee_ids?: number[];
        priority: string;
        due_date: string | null;
        estimated_hours: string | number | null;
        task_id: number | null;
        project_deliverable_id: number | null;
        meeting_id: number | null;
        requires_evidence: boolean;
        carried_from_commitment_id: number;
    }[];
    units: { id: number; name: string }[];
    projects: { id: number; label: string; organizational_unit_id: number | null }[];
    users: { id: number; label: string }[];
    tasks: { id: number; label: string; project_id: number | null; organizational_unit_id: number | null; estimated_hours: string | number | null }[];
    deliverables: { id: number; label: string; project_id: number }[];
    meetings: { id: number; label: string; project_id: number | null; organizational_unit_id: number | null }[];
    priorities: string[];
};

const emptyCommitment = (due: string, priority = 'medium'): CommitmentDraft => ({
    title: '',
    description: '',
    expected_output: '',
    responsible_employee_ids: [],
    assignee_user_id: '',
    priority,
    due_date: due,
    estimated_hours: '',
    task_id: '',
    project_deliverable_id: '',
    meeting_id: '',
    requires_evidence: false,
});

export default function WeeklyPlanForm() {
    const { plan, defaults, seed_from_previous, units, projects, users, tasks, deliverables, meetings, priorities } = usePage<FormProps>().props;
    const creating = plan === null;

    const seeded =
        creating && seed_from_previous.length > 0
            ? seed_from_previous.map((c) => ({
                  title: c.title,
                  description: c.description ?? '',
                  expected_output: c.expected_output ?? '',
                  responsible_employee_ids: c.responsible_employee_ids?.map(String) ?? [],
                  assignee_user_id: c.assignee_user_id ? String(c.assignee_user_id) : '',
                  priority: c.priority,
                  due_date: defaults.period_end,
                  estimated_hours: c.estimated_hours === null || c.estimated_hours === undefined ? '' : String(c.estimated_hours),
                  task_id: c.task_id ? String(c.task_id) : '',
                  project_deliverable_id: c.project_deliverable_id ? String(c.project_deliverable_id) : '',
                  meeting_id: c.meeting_id ? String(c.meeting_id) : '',
                  requires_evidence: c.requires_evidence,
                  carried_from_commitment_id: String(c.carried_from_commitment_id),
              }))
            : [emptyCommitment(defaults.period_end)];

    const form = useForm({
        title: plan?.title ?? '',
        notes: plan?.notes ?? '',
        period_start: plan?.period_start ?? defaults.period_start,
        period_end: plan?.period_end ?? defaults.period_end,
        organizational_unit_id: plan?.organizational_unit_id
            ? String(plan.organizational_unit_id)
            : defaults.organizational_unit_id && !defaults.project_id
              ? String(defaults.organizational_unit_id)
              : '',
        project_id: plan?.project_id ? String(plan.project_id) : defaults.project_id ? String(defaults.project_id) : '',
        owner_user_id: plan?.owner_user_id ? String(plan.owner_user_id) : String(defaults.owner_user_id),
        reviewer_user_id: plan?.reviewer_user_id ? String(plan.reviewer_user_id) : String(defaults.reviewer_user_id),
        capacity_hours_per_assignee:
            plan?.capacity_hours_per_assignee !== null && plan?.capacity_hours_per_assignee !== undefined
                ? String(plan.capacity_hours_per_assignee)
                : defaults.capacity_hours_per_assignee ?? '',
        commitments: creating
            ? seeded
            : plan.commitments.map((c) => ({
                  title: c.title,
                  description: c.description ?? '',
                  expected_output: c.expected_output ?? '',
                  responsible_employee_ids: c.responsible_employee_ids?.map(String) ?? [],
                  assignee_user_id: c.assignee_user_id ? String(c.assignee_user_id) : '',
                  priority: c.priority,
                  due_date: c.due_date ?? '',
                  estimated_hours: c.estimated_hours === null || c.estimated_hours === undefined ? '' : String(c.estimated_hours),
                  task_id: c.task_id ? String(c.task_id) : '',
                  project_deliverable_id: c.project_deliverable_id ? String(c.project_deliverable_id) : '',
                  meeting_id: c.meeting_id ? String(c.meeting_id) : '',
                  requires_evidence: c.requires_evidence,
              })),
    });

    const [scope, setScope] = useState<'unit' | 'project'>(form.data.project_id ? 'project' : 'unit');

    const taskOptions = form.data.project_id
        ? tasks.filter((t) => t.project_id === null || String(t.project_id) === form.data.project_id)
        : form.data.organizational_unit_id
          ? tasks.filter((t) => t.organizational_unit_id === null || String(t.organizational_unit_id) === form.data.organizational_unit_id)
          : tasks;

    const deliverableOptions = form.data.project_id
        ? deliverables.filter((d) => String(d.project_id) === form.data.project_id)
        : [];

    const userOptions = useMemo(() => users.map((u) => ({ value: String(u.id), label: u.label })), [users]);

    function setScopeMode(next: 'unit' | 'project') {
        setScope(next);
        if (next === 'unit') {
            form.setData('project_id', '');
        } else {
            form.setData('organizational_unit_id', '');
        }
    }

    function updateCommitment(index: number, patch: Partial<CommitmentDraft>) {
        form.setData(
            'commitments',
            form.data.commitments.map((c, i) => (i === index ? { ...c, ...patch } : c)),
        );
    }

    function submit(event: FormEvent<HTMLFormElement>) {
        event.preventDefault();
        const payload = {
            ...form.data,
            organizational_unit_id: scope === 'unit' ? form.data.organizational_unit_id : '',
            project_id: scope === 'project' ? form.data.project_id : '',
            commitments: creating ? form.data.commitments.filter((c) => c.title.trim() !== '') : undefined,
        };

        if (creating) {
            form.transform(() => payload);
            form.post('/weekly-plans');
        } else {
            form.transform(() => ({
                title: payload.title,
                notes: payload.notes,
                period_start: payload.period_start,
                period_end: payload.period_end,
                organizational_unit_id: payload.organizational_unit_id,
                project_id: payload.project_id,
                owner_user_id: payload.owner_user_id,
                reviewer_user_id: payload.reviewer_user_id,
                capacity_hours_per_assignee: payload.capacity_hours_per_assignee,
            }));
            form.put(`/weekly-plans/${plan.id}`);
        }
    }

    return (
        <AccessShell title={creating ? 'New weekly plan' : `Edit plan`} hideHeader>
            <FormPage
                breadcrumbs={[{ label: 'Operations' }, { label: 'Weekly Planning', href: '/weekly-plans' }, { label: creating ? 'New weekly plan' : `Edit plan` }]}
                title={creating ? 'New weekly plan' : `Edit plan`}
                onSubmit={submit}
                errors={form.errors}
                cancelHref={creating ? '/weekly-plans' : `/weekly-plans/${plan.id}`}
                submitLabel={creating ? 'Create plan' : 'Save plan'}
                processing={form.processing}
            >
                <FormSection title="Plan">
                    <div className="grid gap-4 sm:grid-cols-2">
                        <Field label="Title (optional)" htmlFor="title" error={form.errors.title}>
                            <input id="title" className={inputClass} value={form.data.title} onChange={(e) => form.setData('title', e.target.value)} />
                        </Field>
                        <div className="sm:col-span-2">
                            <Field label="Notes" htmlFor="notes" error={form.errors.notes}>
                                <textarea id="notes" rows={2} className={inputClass} value={form.data.notes} onChange={(e) => form.setData('notes', e.target.value)} />
                            </Field>
                        </div>
                        <Field label="Period start" htmlFor="period_start" error={form.errors.period_start}>
                            <input id="period_start" type="date" className={inputClass} value={form.data.period_start} onChange={(e) => form.setData('period_start', e.target.value)} />
                        </Field>
                        <Field label="Period end" htmlFor="period_end" error={form.errors.period_end}>
                            <input id="period_end" type="date" className={inputClass} value={form.data.period_end} onChange={(e) => form.setData('period_end', e.target.value)} />
                        </Field>
                        <div className="sm:col-span-2 flex flex-wrap gap-4 text-sm">
                            <label className="inline-flex items-center gap-2">
                                <input type="radio" checked={scope === 'unit'} onChange={() => setScopeMode('unit')} />
                                Organizational unit
                            </label>
                            <label className="inline-flex items-center gap-2">
                                <input type="radio" checked={scope === 'project'} onChange={() => setScopeMode('project')} />
                                Project
                            </label>
                        </div>
                        {scope === 'unit' ? (
                            <Field label="Unit" htmlFor="organizational_unit_id" error={form.errors.organizational_unit_id}>
                                <select id="organizational_unit_id" className={inputClass} value={form.data.organizational_unit_id} onChange={(e) => form.setData('organizational_unit_id', e.target.value)}>
                                    <option value="">Choose</option>
                                    {units.map((u) => (
                                        <option key={u.id} value={u.id}>{u.name}</option>
                                    ))}
                                </select>
                            </Field>
                        ) : (
                            <Field label="Project" htmlFor="project_id" error={form.errors.project_id}>
                                <select id="project_id" className={inputClass} value={form.data.project_id} onChange={(e) => form.setData('project_id', e.target.value)}>
                                    <option value="">Choose</option>
                                    {projects.map((p) => (
                                        <option key={p.id} value={p.id}>{p.label}</option>
                                    ))}
                                </select>
                            </Field>
                        )}
                        <Field label="Owner" htmlFor="owner_user_id" error={form.errors.owner_user_id}>
                            <select id="owner_user_id" className={inputClass} value={form.data.owner_user_id} onChange={(e) => form.setData('owner_user_id', e.target.value)}>
                                {users.map((u) => (
                                    <option key={u.id} value={u.id}>{u.label}</option>
                                ))}
                            </select>
                        </Field>
                        <Field label="Reviewer" htmlFor="reviewer_user_id" error={form.errors.reviewer_user_id}>
                            <select id="reviewer_user_id" className={inputClass} value={form.data.reviewer_user_id} onChange={(e) => form.setData('reviewer_user_id', e.target.value)}>
                                {users.map((u) => (
                                    <option key={u.id} value={u.id}>{u.label}</option>
                                ))}
                            </select>
                        </Field>
                        <Field
                            label="Capacity hours per assignee (optional)"
                            htmlFor="capacity_hours_per_assignee"
                            error={form.errors.capacity_hours_per_assignee}
                            hint="Leave blank to skip capacity checks. Set the hours this week for each person when you want overload warnings."
                        >
                            <input
                                id="capacity_hours_per_assignee"
                                type="number"
                                min="0"
                                step="0.5"
                                className={inputClass}
                                value={form.data.capacity_hours_per_assignee}
                                onChange={(e) => form.setData('capacity_hours_per_assignee', e.target.value)}
                            />
                        </Field>
                    </div>
                </FormSection>

                {creating && seed_from_previous.length > 0 && (
                    <p className="rounded-lg bg-slate-50 px-3 py-2 text-sm text-slate-700 ring-1 ring-slate-200">
                        Seeded from last closed week for this scope ({seed_from_previous.length} unfinished/missed). Adjust before creating.
                    </p>
                )}

                {creating && (
                    <FormSection title="Commitments" description="What the team commits to deliver this week. Estimated hours are optional and only compared to capacity when capacity is set on the plan.">
                        <div className="space-y-6">
                            {form.data.commitments.map((c, index) => (
                                <div key={index} className="rounded-lg border border-slate-200 p-4">
                                    <div className="mb-3 flex items-center justify-between">
                                        <span className="text-sm font-medium text-slate-700">Commitment {index + 1}</span>
                                        {form.data.commitments.length > 1 && (
                                            <button type="button" className={dangerButton} onClick={() => form.setData('commitments', form.data.commitments.filter((_, i) => i !== index))}>
                                                Remove
                                            </button>
                                        )}
                                    </div>
                                    <div className="grid gap-4 sm:grid-cols-2">
                                        <div className="sm:col-span-2">
                                            <Field label="Title" htmlFor={`c_title_${index}`} error={(form.errors as Record<string, string>)[`commitments.${index}.title`]}>
                                                <input id={`c_title_${index}`} className={inputClass} value={c.title} onChange={(e) => updateCommitment(index, { title: e.target.value })} />
                                            </Field>
                                        </div>
                                        <Field label="Assignee" htmlFor={`c_assignee_${index}`}>
                                            <select id={`c_assignee_${index}`} className={inputClass} value={c.assignee_user_id} onChange={(e) => updateCommitment(index, { assignee_user_id: e.target.value })}>
                                                <option value="">Unassigned</option>
                                                {users.map((u) => (
                                                    <option key={u.id} value={u.id}>{u.label}</option>
                                                ))}
                                            </select>
                                        </Field>
                                        <Field label="Priority" htmlFor={`c_priority_${index}`}>
                                            <select id={`c_priority_${index}`} className={inputClass} value={c.priority} onChange={(e) => updateCommitment(index, { priority: e.target.value })}>
                                                {priorities.map((p) => (
                                                    <option key={p} value={p}>{humanize(p)}</option>
                                                ))}
                                            </select>
                                        </Field>
                                        <Field label="Responsible employees" htmlFor={`c_responsible_${index}`}>
                                            <OptionChecklist
                                                id={`c_responsible_${index}`}
                                                options={userOptions}
                                                value={c.responsible_employee_ids}
                                                onChange={(next) => updateCommitment(index, { responsible_employee_ids: next })}
                                                searchPlaceholder="Search employees..."
                                            />
                                        </Field>
                                        <Field label="Due date" htmlFor={`c_due_${index}`}>
                                            <input id={`c_due_${index}`} type="date" className={inputClass} value={c.due_date} onChange={(e) => updateCommitment(index, { due_date: e.target.value })} />
                                        </Field>
                                        <Field label="Estimated hours" htmlFor={`c_hours_${index}`}>
                                            <input
                                                id={`c_hours_${index}`}
                                                type="number"
                                                min="0"
                                                step="0.5"
                                                className={inputClass}
                                                value={c.estimated_hours}
                                                onChange={(e) => updateCommitment(index, { estimated_hours: e.target.value })}
                                            />
                                        </Field>
                                        <Field label="Related task" htmlFor={`c_task_${index}`}>
                                            <select
                                                id={`c_task_${index}`}
                                                className={inputClass}
                                                value={c.task_id}
                                                onChange={(e) => {
                                                    const task = taskOptions.find((t) => String(t.id) === e.target.value);
                                                    updateCommitment(index, {
                                                        task_id: e.target.value,
                                                        estimated_hours: task?.estimated_hours != null && c.estimated_hours === '' ? String(task.estimated_hours) : c.estimated_hours,
                                                    });
                                                }}
                                            >
                                                <option value="">None</option>
                                                {taskOptions.map((t) => (
                                                    <option key={t.id} value={t.id}>{t.label}</option>
                                                ))}
                                            </select>
                                        </Field>
                                        {scope === 'project' && (
                                            <Field label="Project deliverable" htmlFor={`c_del_${index}`}>
                                                <select id={`c_del_${index}`} className={inputClass} value={c.project_deliverable_id} onChange={(e) => updateCommitment(index, { project_deliverable_id: e.target.value })}>
                                                    <option value="">None</option>
                                                    {deliverableOptions.map((d) => (
                                                        <option key={d.id} value={d.id}>{d.label}</option>
                                                    ))}
                                                </select>
                                            </Field>
                                        )}
                                        <Field label="Related meeting" htmlFor={`c_meeting_${index}`}>
                                            <select id={`c_meeting_${index}`} className={inputClass} value={c.meeting_id} onChange={(e) => updateCommitment(index, { meeting_id: e.target.value })}>
                                                <option value="">None</option>
                                                {meetings.map((m) => (
                                                    <option key={m.id} value={m.id}>{m.label}</option>
                                                ))}
                                            </select>
                                        </Field>
                                        <div className="sm:col-span-2">
                                            <Field label="Expected output" htmlFor={`c_out_${index}`}>
                                                <input id={`c_out_${index}`} className={inputClass} value={c.expected_output} onChange={(e) => updateCommitment(index, { expected_output: e.target.value })} />
                                            </Field>
                                        </div>
                                        <label className="inline-flex items-center gap-2 text-sm text-slate-700">
                                            <input type="checkbox" checked={c.requires_evidence} onChange={(e) => updateCommitment(index, { requires_evidence: e.target.checked })} />
                                            Requires evidence on submit
                                        </label>
                                    </div>
                                </div>
                            ))}
                            <button type="button" className={linkButton} onClick={() => form.setData('commitments', [...form.data.commitments, emptyCommitment(form.data.period_end)])}>
                                Add commitment
                            </button>
                        </div>
                    </FormSection>
                )}

                {!creating && (
                    <p className="text-sm text-slate-600">Commitment lines are managed on the plan page while the plan is still a draft.</p>
                )}
            </FormPage>
        </AccessShell>
    );
}
