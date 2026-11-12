import { FormEvent, useMemo, useEffect, useState, type ReactNode } from 'react';
import { useForm, usePage } from '@inertiajs/react';
import { Building2, Calendar, Check, Clock, FileText, Lock, Shield, UserCheck, Users } from 'lucide-react';
import AccessShell from '../../components/access/access-shell';
import FormPage, { FormSection } from '../../components/common/form-page';
import { Field, inputClass, selectClass, textareaClass } from '../../components/access/ui';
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

/* ------------------------------------------------------------------ */
/* Small presentational helpers (all colours come from the app tokens) */
/* ------------------------------------------------------------------ */

// Priority maps onto the existing status tone map: neutral → info → warn → danger.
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
    critical: {
        label: 'Critical',
        selected: 'border-(--status-danger-ink)/40 bg-(--status-danger-bg) text-(--status-danger-ink) ring-2 ring-(--status-danger-border)',
        dot: 'bg-(--status-danger-ink)',
    },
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

function StepMarker({ number, complete }: { number: string; complete: boolean }) {
    return complete ? (
        <Check className="size-4 stroke-[2.5]" aria-label="Section complete" />
    ) : (
        <span className="text-xs font-semibold tabular-nums">{number}</span>
    );
}

/* ------------------------------------------------------------------ */

export default function ProjectForm() {
    const { project, units, users, priorities, visibilities, frequencies, can, defaults, participating_units } = usePage<ProjectFormProps>().props;
    const creating = project === null;
    // When editing, owner / lead / visibility belong to people with projects.manage_access.
    const showAccess = creating || can.manageAccess;

    const [teamPickerOpen, setTeamPickerOpen] = useState(false);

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

    const participatingUnitOptions: Option[] = useMemo(
        () => participating_units.filter((unit) => String(unit.id) !== form.data.organizational_unit_id).map((unit) => ({ value: String(unit.id), label: unit.name })),
        [participating_units, form.data.organizational_unit_id]
    );

    // Eligible units: selected owning unit + selected participating units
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

    // Until a unit is selected, show all users. Once one is selected, restrict to eligible units.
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

    // Clean up selections that fall outside the eligible pool when units change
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
        // eslint-disable-next-line react-hooks/exhaustive-deps
    }, [eligibleUsers, eligibleUnitIds]);

    // Live duration, shown beside the dates
    const duration = useMemo(() => {
        if (!form.data.start_date || !form.data.planned_end_date) {
            return null;
        }
        const start = new Date(form.data.start_date);
        const end = new Date(form.data.planned_end_date);
        const diffTime = end.getTime() - start.getTime();
        if (diffTime < 0) {
            return { invalid: true, text: 'Completion date is before the start date' };
        }
        const diffDays = Math.ceil(diffTime / (1000 * 60 * 60 * 24)) + 1;
        const diffWeeks = Math.floor(diffDays / 7);
        const remainderDays = diffDays % 7;
        if (diffWeeks > 0) {
            return { invalid: false, text: `${diffDays} days (${diffWeeks} wk${diffWeeks > 1 ? 's' : ''}${remainderDays > 0 ? ` ${remainderDays}d` : ''})` };
        }
        return { invalid: false, text: `${diffDays} day${diffDays > 1 ? 's' : ''}` };
    }, [form.data.start_date, form.data.planned_end_date]);

    /* ---------------- Completion guidance ---------------- */

    const charterMissing = [
        !form.data.name.trim() && 'Project name',
        !form.data.organizational_unit_id && 'Owning unit',
        !form.data.start_date && 'Start date',
        !form.data.planned_end_date && 'Planned completion date',
    ].filter(Boolean) as string[];

    const accessMissing = showAccess ? ([!form.data.owner_user_id && 'Project owner'].filter(Boolean) as string[]) : [];

    const charterComplete = charterMissing.length === 0 && !duration?.invalid;
    const accessComplete = accessMissing.length === 0;
    const requiredTotal = 4 + (showAccess ? 1 : 0);
    const requiredDone = requiredTotal - charterMissing.length - accessMissing.length;
    const missingAll = [...charterMissing, ...accessMissing];
    const progress = Math.round((requiredDone / requiredTotal) * 100);

    const visibilityOptions = [
        {
            value: 'unit',
            title: 'Department-wide',
            tag: 'Standard',
            icon: Building2,
            description: 'People in the owning department or participating units, whose role reaches that unit, can find and work on this project.',
        },
        {
            value: 'restricted',
            title: 'Restricted',
            tag: 'Confidential',
            icon: Lock,
            description: 'Only the owner, the lead, assigned members and global administrators can see this project. It is hidden from everyone else.',
        },
    ].filter((option) => visibilities.length === 0 || visibilities.includes(option.value));

    const title = creating ? 'New project' : `Edit: ${project.name}`;
    const governanceNumber = showAccess ? '03' : '02';

    return (
        <AccessShell title={title} hideHeader>
            <FormPage
                breadcrumbs={[{ label: 'Operations' }, { label: 'Projects', href: '/projects' }, { label: title }]}
                title={title}
                description="Set up the project charter, name who is accountable, choose who can see it, and agree how progress will be reported."
                onSubmit={submit}
                errors={form.errors}
                cancelHref={creating ? '/projects' : `/projects/${project.id}`}
                submitLabel={form.processing ? 'Saving...' : creating ? 'Create project' : 'Save changes'}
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
                    <div className="mt-3 h-1.5 overflow-hidden rounded-full bg-(--ait-30-track)" role="progressbar" aria-valuemin={0} aria-valuemax={100} aria-valuenow={progress} aria-label="Required details completed">
                        <div className="grad-bar h-full rounded-full transition-all duration-300" style={{ width: `${progress}%` }} />
                    </div>
                </div>

                {/* ───────────── 01 · Charter & timeline ───────────── */}
                <FormSection
                    title="Project charter and timeline"
                    description="Start here. Name the project, say which unit owns it, and set its dates."
                    icon={<StepMarker number="01" complete={charterComplete} />}
                >
                    <div className="space-y-6">
                        <Panel icon={<FileText className="size-4" />} title="Identity and ownership">
                            <Field label="Project name" htmlFor="name" error={form.errors.name} required>
                                <input
                                    id="name"
                                    type="text"
                                    className={inputClass}
                                    placeholder="e.g. Q4 National School Curriculum Rollout"
                                    value={form.data.name}
                                    onChange={(event) => form.setData('name', event.target.value)}
                                />
                            </Field>

                            <div className="grid gap-4 sm:grid-cols-2">
                                <Field
                                    label="Owning unit"
                                    htmlFor="organizational_unit_id"
                                    error={form.errors.organizational_unit_id}
                                    hint="Owns the project record and controls its permissions."
                                    required
                                >
                                    <select
                                        id="organizational_unit_id"
                                        className={selectClass}
                                        value={form.data.organizational_unit_id}
                                        onChange={(event) => form.setData('organizational_unit_id', event.target.value)}
                                    >
                                        <option value="">Select a unit…</option>
                                        {units.map((unit) => (
                                            <option key={unit.id} value={unit.id}>
                                                {unit.name}
                                            </option>
                                        ))}
                                    </select>
                                </Field>

                                <div className="space-y-2">
                                    <GroupLabel title="Priority" hint="Sets how this project ranks against others." required />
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
                                                    className={`flex h-10 min-w-20 flex-1 items-center justify-center gap-2 rounded-lg border px-3 text-sm font-medium transition-colors focus-visible:ring-2 focus-visible:ring-ring focus-visible:outline-none ${isSelected ? tone.selected : 'border-input bg-card text-muted-foreground hover:bg-muted/50'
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
                            </div>
                        </Panel>

                        <Panel
                            icon={<Calendar className="size-4" />}
                            title="Schedule"
                            aside={
                                duration && (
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
                                )
                            }
                        >
                            <div className="grid gap-4 sm:grid-cols-2">
                                <Field label="Start date" htmlFor="start_date" error={form.errors.start_date} required>
                                    <input
                                        id="start_date"
                                        type="date"
                                        className={inputClass}
                                        value={form.data.start_date}
                                        onChange={(event) => form.setData('start_date', event.target.value)}
                                    />
                                </Field>

                                <Field
                                    label="Planned completion date"
                                    htmlFor="planned_end_date"
                                    error={form.errors.planned_end_date}
                                    hint="The baseline deadline. It must be on or after the start date."
                                    required
                                >
                                    <input
                                        id="planned_end_date"
                                        type="date"
                                        min={form.data.start_date || undefined}
                                        className={inputClass}
                                        value={form.data.planned_end_date}
                                        onChange={(event) => form.setData('planned_end_date', event.target.value)}
                                    />
                                </Field>
                            </div>
                        </Panel>

                        <div className="grid gap-4">
                            <Field
                                label="Scope (optional)"
                                htmlFor="description"
                                error={form.errors.description}
                                hint="What will be built, delivered or achieved, and what is out of scope."
                            >
                                <textarea
                                    id="description"
                                    rows={3}
                                    className={textareaClass}
                                    placeholder="Summarise the scope, main deliverables and boundaries…"
                                    value={form.data.description}
                                    onChange={(event) => form.setData('description', event.target.value)}
                                />
                            </Field>

                            <Field
                                label="Business objective (optional)"
                                htmlFor="business_objective"
                                error={form.errors.business_objective}
                                hint="Why the project is being done and how success will be measured."
                            >
                                <textarea
                                    id="business_objective"
                                    rows={3}
                                    className={textareaClass}
                                    placeholder="Describe the expected operational, commercial or customer outcome…"
                                    value={form.data.business_objective}
                                    onChange={(event) => form.setData('business_objective', event.target.value)}
                                />
                            </Field>
                        </div>
                    </div>
                </FormSection>

                {/* ───────────── 02 · Leadership & access ───────────── */}
                {showAccess && (
                    <FormSection
                        title="Leadership and access"
                        description="Choose who is accountable, who delivers, and who is allowed to see the project."
                        icon={<StepMarker number="02" complete={accessComplete} />}
                    >
                        <div className="space-y-6">
                            <div className="grid gap-4 sm:grid-cols-2">
                                <div className="space-y-3 rounded-xl border border-border bg-card p-4">
                                    <div className="flex items-center justify-between gap-2">
                                        <div className="flex items-center gap-2">
                                            <Shield className="size-4 text-primary" aria-hidden />
                                            <span className="text-sm font-semibold text-foreground">Project owner</span>
                                        </div>
                                        <span className="rounded-md border border-(--status-info-border) bg-(--status-info-bg) px-2 py-0.5 text-xs font-medium text-(--status-info-ink)">
                                            Required
                                        </span>
                                    </div>
                                    <p className="text-xs leading-snug text-muted-foreground">
                                        Accountable for results and budget. Approves scope changes and signs off milestones.
                                    </p>
                                    <Field label="Owner" htmlFor="owner_user_id" required error={form.errors.owner_user_id}>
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
                                </div>

                                <div className="space-y-3 rounded-xl border border-border bg-card p-4">
                                    <div className="flex items-center justify-between gap-2">
                                        <div className="flex items-center gap-2">
                                            <UserCheck className="size-4 text-primary" aria-hidden />
                                            <span className="text-sm font-semibold text-foreground">Project lead</span>
                                        </div>
                                        <span className="rounded-md border border-(--status-neutral-border) bg-(--status-neutral-bg) px-2 py-0.5 text-xs font-medium text-(--status-neutral-ink)">
                                            Optional
                                        </span>
                                    </div>
                                    <p className="text-xs leading-snug text-muted-foreground">
                                        Runs delivery day to day: milestones and task assignments. Leave empty if the owner will do this.
                                    </p>
                                    <Field label="Lead" htmlFor="lead_user_id" error={form.errors.lead_user_id}>
                                        <SearchableSelect
                                            id="lead_user_id"
                                            options={userOptions}
                                            value={form.data.lead_user_id}
                                            onChange={(val) => form.setData('lead_user_id', val)}
                                            placeholder="No lead (the owner runs the project)"
                                            searchPlaceholder="Search by name, title or email…"
                                            clearable
                                            hasError={Boolean(form.errors.lead_user_id)}
                                        />
                                    </Field>
                                </div>
                            </div>

                            {eligibleUnitIds.size === 0 && (
                                <p className="text-xs text-muted-foreground">Tip: select the owning unit first and these lists will narrow to people in that unit.</p>
                            )}

                            {/* Visibility */}
                            <div className="space-y-3">
                                <GroupLabel title="Who can see this project" hint="Pick the confidentiality level. You can change it later." required />

                                <div role="radiogroup" aria-label="Project visibility" className="grid gap-4 sm:grid-cols-2">
                                    {visibilityOptions.map((option) => {
                                        const selected = form.data.visibility === option.value;
                                        const OptionIcon = option.icon;
                                        return (
                                            <button
                                                key={option.value}
                                                type="button"
                                                role="radio"
                                                aria-checked={selected}
                                                onClick={() => form.setData('visibility', option.value)}
                                                className={`rounded-xl border-2 p-4 text-left transition-colors focus-visible:ring-2 focus-visible:ring-ring focus-visible:outline-none ${selected ? 'border-primary bg-primary/5' : 'border-border bg-card hover:bg-muted/40'
                                                    }`}
                                            >
                                                <div className="flex items-start justify-between gap-3">
                                                    <div className="flex items-center gap-2.5">
                                                        <span
                                                            className={`grid size-9 place-items-center rounded-lg ${selected ? 'bg-primary text-primary-foreground' : 'bg-muted text-muted-foreground'
                                                                }`}
                                                        >
                                                            <OptionIcon className="size-4.5" aria-hidden />
                                                        </span>
                                                        <span>
                                                            <span className="block text-sm font-semibold text-foreground">{option.title}</span>
                                                            <span className="block text-xs text-muted-foreground">{option.tag}</span>
                                                        </span>
                                                    </div>
                                                    <span
                                                        className={`grid size-5 shrink-0 place-items-center rounded-full border-2 ${selected ? 'border-primary bg-primary text-primary-foreground' : 'border-input'
                                                            }`}
                                                        aria-hidden
                                                    >
                                                        {selected && <Check className="size-3 stroke-[3]" />}
                                                    </span>
                                                </div>
                                                <p className="mt-3 text-xs leading-relaxed text-muted-foreground">{option.description}</p>
                                            </button>
                                        );
                                    })}
                                </div>
                                <FieldError message={form.errors.visibility} />
                            </div>

                            {/* Cross-unit collaboration */}
                            <div
                                className={`space-y-4 rounded-xl border border-(--ait-card-header-border) bg-(--ait-tint-well) p-5 transition-all duration-200 ${teamPickerOpen ? 'border-primary/40 pb-72 ring-2 ring-primary/10' : ''
                                    }`}
                            >
                                <div className="flex items-center gap-2 text-sm font-semibold text-foreground">
                                    <Users className="size-4 text-primary" aria-hidden />
                                    <span>Collaboration (optional)</span>
                                </div>

                                <Field
                                    label="Participating units"
                                    htmlFor="participating_unit_ids"
                                    error={form.errors.participating_unit_ids}
                                    hint="Other units that contribute to this project without owning it."
                                >
                                    <OptionChecklist
                                        id="participating_unit_ids"
                                        options={participatingUnitOptions}
                                        value={form.data.participating_unit_ids}
                                        onChange={(next) => form.setData('participating_unit_ids', next)}
                                        searchPlaceholder="Search units…"
                                    />
                                </Field>

                                {creating && (
                                    <Field
                                        label="Initial team members"
                                        htmlFor="member_ids"
                                        error={form.errors.member_ids}
                                        hint={
                                            eligibleUnitIds.size > 0
                                                ? `Employees from the owning and participating units (${eligibleUsers.length} available). You can also edit the team later.`
                                                : 'Add team members now, or manage the team later from the project page.'
                                        }
                                    >
                                        <SearchableMultiSelect
                                            id="member_ids"
                                            options={userOptions}
                                            value={form.data.member_ids}
                                            onChange={(next) => form.setData('member_ids', next)}
                                            onOpenChange={setTeamPickerOpen}
                                            placeholder="Select team members…"
                                            searchPlaceholder="Search by name, title or email…"
                                            hasError={Boolean(form.errors.member_ids)}
                                        />
                                    </Field>
                                )}
                            </div>
                        </div>
                    </FormSection>
                )}

                {/* ───────────── Governance & reporting ───────────── */}
                <FormSection
                    title="Reporting"
                    description="Agree how often progress is reported and what the reports must contain."
                    icon={<StepMarker number={governanceNumber} complete={Boolean(form.data.reporting_frequency)} />}
                >
                    <div className="space-y-6">
                        <div className="space-y-2">
                            <GroupLabel title="Reporting frequency" hint="How often progress reports and milestone reviews are due. Choose “None” if updates are ad hoc." required />
                            <div role="radiogroup" aria-label="Reporting frequency" className="flex flex-wrap gap-2">
                                {frequencies.map((item) => {
                                    const isSelected = form.data.reporting_frequency === item;
                                    return (
                                        <button
                                            key={item}
                                            type="button"
                                            role="radio"
                                            aria-checked={isSelected}
                                            onClick={() => form.setData('reporting_frequency', item)}
                                            className={`flex h-10 min-w-28 flex-1 items-center justify-center gap-1.5 rounded-lg border px-3 text-sm font-medium transition-colors focus-visible:ring-2 focus-visible:ring-ring focus-visible:outline-none ${isSelected
                                                ? 'border-primary bg-primary/10 text-primary ring-2 ring-primary/20'
                                                : 'border-input bg-card text-muted-foreground hover:bg-muted/50'
                                                }`}
                                        >
                                            {isSelected && <Check className="size-3.5 stroke-[2.5]" aria-hidden />}
                                            <span>{item === 'none' ? 'None' : humanize(item)}</span>
                                        </button>
                                    );
                                })}
                            </div>
                            <FieldError message={form.errors.reporting_frequency} />
                        </div>

                        <Field
                            label="Reporting requirements (optional)"
                            htmlFor="reporting_requirements"
                            error={form.errors.reporting_requirements}
                            hint={
                                form.data.reporting_frequency !== 'none'
                                    ? 'Recommended: say who receives the reports and which formats are required, such as a slide deck, KPI dashboard or budget variance report.'
                                    : 'Say which report formats are required, such as a slide deck, KPI dashboard or budget variance report.'
                            }
                        >
                            <textarea
                                id="reporting_requirements"
                                rows={3}
                                className={textareaClass}
                                placeholder="e.g. Bi-weekly progress deck to the Department Head, including milestone burn-down and the updated risk register…"
                                value={form.data.reporting_requirements}
                                onChange={(event) => form.setData('reporting_requirements', event.target.value)}
                            />
                        </Field>
                    </div>
                </FormSection>
            </FormPage>
        </AccessShell>
    );
}