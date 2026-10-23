import { FormEvent } from 'react';
import { useForm, usePage } from '@inertiajs/react';
import AccessShell from '../../components/access/access-shell';
import FormPage, { FormSection } from '../../components/common/form-page';
import { Field, inputClass } from '../../components/access/ui';
import { humanize } from '../../lib/projects';

type ProjectData = {
    id: number;
    project_number: string;
    name: string;
    description: string | null;
    business_objective: string | null;
    organizational_unit_id: number;
    owner_user_id: number;
    lead_user_id: number | null;
    start_date: string | null;
    planned_end_date: string | null;
    priority: string;
    visibility: string;
    reporting_frequency: string;
    reporting_requirements: string | null;
    participating_unit_ids: number[];
};

type ProjectFormProps = {
    project: ProjectData | null;
    units: { id: number; name: string }[];
    users: { id: number; label: string }[];
    priorities: string[];
    visibilities: string[];
    frequencies: string[];
    can: { manageAccess: boolean };
    defaults: { owner_user_id: number };
    participating_units: { id: number; name: string }[];
};

type FormData = {
    name: string;
    description: string;
    business_objective: string;
    organizational_unit_id: string;
    owner_user_id: string;
    lead_user_id: string;
    start_date: string;
    planned_end_date: string;
    priority: string;
    visibility: string;
    reporting_frequency: string;
    reporting_requirements: string;
    member_ids: string[];
    participating_unit_ids: string[];
};

const visibilityText: Record<string, string> = {
    unit: 'Unit: anyone whose role reaches the project\'s unit can see it',
    restricted: 'Restricted: only the owner, lead, members and people with all-records access',
};

export default function ProjectForm() {
    const { project, units, users, priorities, visibilities, frequencies, can, defaults, participating_units } = usePage<ProjectFormProps>().props;
    const creating = project === null;
    // When editing, owner / lead / visibility belong to people with projects.manage_access.
    const showAccess = creating || can.manageAccess;

    const form = useForm<FormData>({
        name: project?.name ?? '',
        description: project?.description ?? '',
        business_objective: project?.business_objective ?? '',
        organizational_unit_id: project ? String(project.organizational_unit_id) : '',
        owner_user_id: String(project?.owner_user_id ?? defaults.owner_user_id),
        lead_user_id: project?.lead_user_id ? String(project.lead_user_id) : '',
        start_date: project?.start_date ?? '',
        planned_end_date: project?.planned_end_date ?? '',
        priority: project?.priority ?? 'medium',
        visibility: project?.visibility ?? 'unit',
        reporting_frequency: project?.reporting_frequency ?? 'none',
        reporting_requirements: project?.reporting_requirements ?? '',
        member_ids: [],
        participating_unit_ids: project?.participating_unit_ids.map(String) ?? [],
    });

    function submit(event: FormEvent<HTMLFormElement>) {
        event.preventDefault();

        form.transform((data) => {
            const { member_ids, owner_user_id, lead_user_id, visibility, participating_unit_ids, ...rest } = data;

            return {
                ...rest,
                ...(showAccess ? { owner_user_id, lead_user_id, visibility, participating_unit_ids } : {}),
                ...(creating ? { member_ids } : {}),
            };
        });

        if (project === null) {
            form.post('/projects');
        } else {
            form.put(`/projects/${project.id}`);
        }
    }

    const text = (key: keyof Omit<FormData, 'member_ids'>, label: string, props: { type?: string; hint?: string } = {}) => (
        <Field label={label} htmlFor={key} error={form.errors[key]} hint={props.hint}>
            <input id={key} type={props.type ?? 'text'} className={inputClass} value={form.data[key]} onChange={(event) => form.setData(key, event.target.value)} />
        </Field>
    );

    const area = (key: 'description' | 'business_objective' | 'reporting_requirements', label: string, hint?: string) => (
        <Field label={label} htmlFor={key} error={form.errors[key]} hint={hint}>
            <textarea id={key} rows={3} className={inputClass} value={form.data[key]} onChange={(event) => form.setData(key, event.target.value)} />
        </Field>
    );

    return (
        <AccessShell title={creating ? 'New project' : `Edit: ${project.name}`} hideHeader>
            <FormPage
                breadcrumbs={[{ label: 'Operations' }, { label: 'Projects', href: '/projects' }, { label: creating ? 'New project' : `Edit: ${project.name}` }]}
                title={creating ? 'New project' : `Edit: ${project.name}`}
                onSubmit={submit}
                errors={form.errors}
                cancelHref={creating ? '/projects' : `/projects/${project.id}`}
                submitLabel={form.processing ? 'Saving...' : creating ? 'Create project' : 'Save changes'}
                processing={form.processing}
            >
                <FormSection title="Project">
                    <div className="grid gap-4 sm:grid-cols-2">
                        <Field label="Participating organizations" htmlFor="participating_unit_ids" error={form.errors.participating_unit_ids} hint="These organizations collaborate on the project without becoming its owning organization.">
                            <select id="participating_unit_ids" multiple className={`${inputClass} min-h-32`} value={form.data.participating_unit_ids} onChange={(event) => form.setData('participating_unit_ids', Array.from(event.target.selectedOptions).map((option) => option.value))}>
                                {participating_units.filter((unit) => String(unit.id) !== form.data.organizational_unit_id).map((unit) => (
                                    <option key={unit.id} value={unit.id}>
                                        {unit.name}
                                    </option>
                                ))}
                            </select>
                        </Field>
                        <div className="sm:col-span-2">{text('name', 'Project name')}</div>
                        <div className="sm:col-span-2">{area('description', 'Description')}</div>
                        <div className="sm:col-span-2">{area('business_objective', 'Business objective', 'Why the company is doing this project.')}</div>

                        <Field label="Department / organizational unit" htmlFor="organizational_unit_id" error={form.errors.organizational_unit_id} hint="Record-level access is based on this unit.">
                            <select id="organizational_unit_id" className={inputClass} value={form.data.organizational_unit_id} onChange={(event) => form.setData('organizational_unit_id', event.target.value)}>
                                <option value="">Choose a unit</option>
                                {units.map((unit) => (
                                    <option key={unit.id} value={unit.id}>
                                        {unit.name}
                                    </option>
                                ))}
                            </select>
                        </Field>

                        <Field label="Priority" htmlFor="priority" error={form.errors.priority}>
                            <select id="priority" className={inputClass} value={form.data.priority} onChange={(event) => form.setData('priority', event.target.value)}>
                                {priorities.map((item) => (
                                    <option key={item} value={item}>
                                        {humanize(item)}
                                    </option>
                                ))}
                            </select>
                        </Field>

                        {text('start_date', 'Start date', { type: 'date' })}
                        {text('planned_end_date', 'Planned completion date', { type: 'date' })}
                    </div>
                </FormSection>

                {showAccess && (
                    <FormSection title="People and access" description="The owner is accountable for the project; the lead runs it day to day. Both can manage the project without any other permission.">
                        <div className="grid gap-4 sm:grid-cols-2">
                            <Field label="Project owner" htmlFor="owner_user_id" error={form.errors.owner_user_id}>
                                <select id="owner_user_id" className={inputClass} value={form.data.owner_user_id} onChange={(event) => form.setData('owner_user_id', event.target.value)}>
                                    {users.map((user) => (
                                        <option key={user.id} value={user.id}>
                                            {user.label}
                                        </option>
                                    ))}
                                </select>
                            </Field>

                            <Field label="Project lead" htmlFor="lead_user_id" error={form.errors.lead_user_id}>
                                <select id="lead_user_id" className={inputClass} value={form.data.lead_user_id} onChange={(event) => form.setData('lead_user_id', event.target.value)}>
                                    <option value="">No lead yet</option>
                                    {users.map((user) => (
                                        <option key={user.id} value={user.id}>
                                            {user.label}
                                        </option>
                                    ))}
                                </select>
                            </Field>

                            <div className="sm:col-span-2">
                                <Field label="Who can see this project" htmlFor="visibility" error={form.errors.visibility}>
                                    <select id="visibility" className={inputClass} value={form.data.visibility} onChange={(event) => form.setData('visibility', event.target.value)}>
                                        {visibilities.map((item) => (
                                            <option key={item} value={item}>
                                                {visibilityText[item] ?? humanize(item)}
                                            </option>
                                        ))}
                                    </select>
                                </Field>
                            </div>

                            {creating && (
                                <div className="sm:col-span-2">
                                    <Field label="Members" htmlFor="member_ids" error={form.errors.member_ids} hint="Hold Ctrl (or Cmd) to pick several. Members can be changed later on the project page.">
                                        <select
                                            id="member_ids"
                                            multiple
                                            size={6}
                                            className={inputClass}
                                            value={form.data.member_ids}
                                            onChange={(event) => form.setData('member_ids', Array.from(event.target.selectedOptions, (option) => option.value))}
                                        >
                                            {users.map((user) => (
                                                <option key={user.id} value={user.id}>
                                                    {user.label}
                                                </option>
                                            ))}
                                        </select>
                                    </Field>
                                </div>
                            )}
                        </div>
                    </FormSection>
                )}

                <FormSection title="Reporting">
                    <div className="grid gap-4 sm:grid-cols-2">
                        <Field label="Reporting frequency" htmlFor="reporting_frequency" error={form.errors.reporting_frequency}>
                            <select id="reporting_frequency" className={inputClass} value={form.data.reporting_frequency} onChange={(event) => form.setData('reporting_frequency', event.target.value)}>
                                {frequencies.map((item) => (
                                    <option key={item} value={item}>
                                        {item === 'none' ? 'No regular reporting' : humanize(item)}
                                    </option>
                                ))}
                            </select>
                        </Field>
                        <div className="sm:col-span-2">{area('reporting_requirements', 'Reporting requirements', 'What must be reported, to whom, and in what form.')}</div>
                    </div>
                </FormSection>
            </FormPage>
        </AccessShell>
    );
}
