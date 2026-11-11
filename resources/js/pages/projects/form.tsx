import { FormEvent, useMemo, useEffect } from 'react';
import { useForm, usePage } from '@inertiajs/react';
import AccessShell from '../../components/access/access-shell';
import FormPage, { FormSection } from '../../components/common/form-page';
import { Field, inputClass } from '../../components/access/ui';
import { OptionChecklist, type Option } from '../../components/common/option-checklist';
import { SearchableMultiSelect, SearchableSelect, type SearchableOption } from '../../components/common/searchable-select';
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
    users: { id: number; label: string; sublabel?: string | null; unit_ids?: number[] }[];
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
                ...(showAccess ? { owner_user_id, lead_user_id, visibility, participating_unit_ids: participating_unit_ids.map(Number) } : {}),
                ...(creating ? { member_ids: member_ids.map(Number) } : {}),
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

    const participatingUnitOptions: Option[] = useMemo(
        () => participating_units.filter((unit) => String(unit.id) !== form.data.organizational_unit_id).map((unit) => ({ value: String(unit.id), label: unit.name })),
        [participating_units, form.data.organizational_unit_id]
    );

    // Eligible units: Selected Owning Unit + Selected Participating Units
    const selectedOwningUnitId = form.data.organizational_unit_id ? Number(form.data.organizational_unit_id) : null;
    const selectedParticipatingUnitIds = useMemo(
        () => form.data.participating_unit_ids.map(Number).filter((id) => id > 0),
        [form.data.participating_unit_ids]
    );

    const eligibleUnitIds = useMemo(() => {
        const set = new Set<number>();
        if (selectedOwningUnitId) {
            set.add(selectedOwningUnitId);
        }
        selectedParticipatingUnitIds.forEach((id) => set.add(id));
        return set;
    }, [selectedOwningUnitId, selectedParticipatingUnitIds]);

    // As long as no unit is selected, show all users. Once a unit is selected, restrict to eligible units.
    const eligibleUsers = useMemo(() => {
        if (eligibleUnitIds.size === 0) {
            return users;
        }
        return users.filter((user) => {
            if (!user.unit_ids || user.unit_ids.length === 0) {
                return false;
            }
            return user.unit_ids.some((uid) => eligibleUnitIds.has(uid));
        });
    }, [users, eligibleUnitIds]);

    const userOptions: SearchableOption[] = useMemo(
        () =>
            eligibleUsers.map((user) => ({
                value: String(user.id),
                label: user.label,
                sublabel: user.sublabel,
                unit_ids: user.unit_ids,
            })),
        [eligibleUsers]
    );

    // Clean up selections if they fall outside the eligible pool when units change
    useEffect(() => {
        if (eligibleUnitIds.size > 0 && eligibleUsers.length > 0) {
            const validIds = new Set(eligibleUsers.map((u) => String(u.id)));

            if (form.data.owner_user_id && !validIds.has(form.data.owner_user_id)) {
                form.setData('owner_user_id', String(eligibleUsers[0].id));
            }
            if (form.data.lead_user_id && !validIds.has(form.data.lead_user_id)) {
                form.setData('lead_user_id', '');
            }
            if (form.data.member_ids.some((id) => !validIds.has(id))) {
                form.setData('member_ids', form.data.member_ids.filter((id) => validIds.has(id)));
            }
        }
    }, [eligibleUsers, eligibleUnitIds]);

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
                            <OptionChecklist
                                id="participating_unit_ids"
                                options={participatingUnitOptions}
                                value={form.data.participating_unit_ids}
                                onChange={(next) => form.setData('participating_unit_ids', next)}
                                searchPlaceholder="Search organizations…"
                            />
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
                            <Field
                                label="Project owner"
                                htmlFor="owner_user_id"
                                error={form.errors.owner_user_id}
                                hint={
                                    eligibleUnitIds.size > 0
                                        ? `Showing employees from selected units (${eligibleUsers.length} available)`
                                        : 'Select a department above to narrow to its employees'
                                }
                            >
                                <SearchableSelect
                                    id="owner_user_id"
                                    options={userOptions}
                                    value={form.data.owner_user_id}
                                    onChange={(val) => form.setData('owner_user_id', val)}
                                    placeholder="Choose an owner…"
                                    searchPlaceholder="Search by name, title or email…"
                                    hasError={Boolean(form.errors.owner_user_id)}
                                />
                            </Field>

                            <Field
                                label="Project lead"
                                htmlFor="lead_user_id"
                                error={form.errors.lead_user_id}
                                hint="Runs the project day to day"
                            >
                                <SearchableSelect
                                    id="lead_user_id"
                                    options={userOptions}
                                    value={form.data.lead_user_id}
                                    onChange={(val) => form.setData('lead_user_id', val)}
                                    placeholder="No lead yet"
                                    searchPlaceholder="Search by name, title or email…"
                                    clearable
                                    hasError={Boolean(form.errors.lead_user_id)}
                                />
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
                                    <Field
                                        label="Members"
                                        htmlFor="member_ids"
                                        error={form.errors.member_ids}
                                        hint={
                                            eligibleUnitIds.size > 0
                                                ? `Members from owning & participating units (${eligibleUsers.length} available)`
                                                : 'Members can be changed later on the project page.'
                                        }
                                    >
                                        <SearchableMultiSelect
                                            id="member_ids"
                                            options={userOptions}
                                            value={form.data.member_ids}
                                            onChange={(next) => form.setData('member_ids', next)}
                                            placeholder="Select members…"
                                            searchPlaceholder="Search by name, title or email…"
                                            hasError={Boolean(form.errors.member_ids)}
                                        />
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
