import { FormEvent, useState, useMemo } from 'react';
import { useForm, usePage } from '@inertiajs/react';
import {
    Calendar,
    CheckCircle2,
    CheckSquare,
    ChevronDown,
    ChevronUp,
    Clock,
    FolderKanban,
    ListPlus,
    Plus,
    Sparkles,
    Target,
    Trash2,
    User as UserIcon,
} from 'lucide-react';
import AccessShell from '../../components/access/access-shell';
import FormPage, { FormSection } from '../../components/common/form-page';
import { Field, dangerButton, inputClass, linkButton, primaryButton } from '../../components/access/ui';
import { humanize } from '../../lib/projects';
import { OptionChecklist } from '../../components/common/option-checklist';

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
        plan_scope?: 'employee' | 'project' | 'unit';
        expected_weekly_deliverables?: string | null;
        include_saturday?: boolean;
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
        plan_scope?: 'employee' | 'project' | 'unit';
        expected_weekly_deliverables?: string | null;
        include_saturday?: boolean;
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

const emptyCommitment = (due: string, title = '', output = '', priority = 'medium'): CommitmentDraft => ({
    title,
    description: '',
    expected_output: output || title,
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

function addDays(isoDate: string, days: number): string {
    const d = new Date(isoDate + 'T00:00:00');
    if (isNaN(d.getTime())) return isoDate;
    d.setDate(d.getDate() + days);
    return d.toISOString().split('T')[0];
}

function formatDayHeader(isoDate: string, dayName: string): string {
    const d = new Date(isoDate + 'T00:00:00');
    if (isNaN(d.getTime())) return dayName;
    const formatted = d.toLocaleDateString(undefined, { month: 'short', day: 'numeric' });
    return `${dayName}, ${formatted}`;
}

export default function WeeklyPlanForm() {
    const { plan, defaults, seed_from_previous, units, projects, users, tasks, deliverables, meetings, priorities } = usePage<FormProps>().props;
    const creating = plan === null;

    const initialScope: 'employee' | 'project' | 'unit' =
        plan?.plan_scope ??
        defaults.plan_scope ??
        (defaults.project_id ? 'project' : defaults.organizational_unit_id ? 'unit' : 'employee');

    const [scope, setScope] = useState<'employee' | 'project' | 'unit'>(initialScope);

    // Track active quick-add inputs per day date
    const [quickInputs, setQuickInputs] = useState<Record<string, { title: string; output: string }>>({});
    // Track bulk entry modal or expander per day
    const [bulkDay, setBulkDay] = useState<string | null>(null);
    const [bulkText, setBulkText] = useState<string>('');
    // Track which items have expanded details
    const [expandedItem, setExpandedItem] = useState<number | null>(null);

    const userOptions = useMemo(() => users.map((u) => ({ value: String(u.id), label: u.label })), [users]);

    const seeded =
        creating && seed_from_previous.length > 0
            ? seed_from_previous.map((c) => ({
                  title: c.title,
                  description: c.description ?? '',
                  expected_output: c.expected_output ?? c.title,
                  responsible_employee_ids: c.responsible_employee_ids?.map(String) ?? [],
                  assignee_user_id: c.assignee_user_id ? String(c.assignee_user_id) : '',
                  priority: c.priority || 'medium',
                  due_date: c.due_date ?? defaults.period_start,
                  estimated_hours: c.estimated_hours === null || c.estimated_hours === undefined ? '' : String(c.estimated_hours),
                  task_id: c.task_id ? String(c.task_id) : '',
                  project_deliverable_id: c.project_deliverable_id ? String(c.project_deliverable_id) : '',
                  meeting_id: c.meeting_id ? String(c.meeting_id) : '',
                  requires_evidence: c.requires_evidence,
                  carried_from_commitment_id: String(c.carried_from_commitment_id),
              }))
            : [];

    const form = useForm({
        plan_scope: initialScope,
        title: plan?.title ?? '',
        notes: plan?.notes ?? '',
        expected_weekly_deliverables: plan?.expected_weekly_deliverables ?? defaults.expected_weekly_deliverables ?? '',
        include_saturday: plan?.include_saturday ?? defaults.include_saturday ?? false,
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
                : defaults.capacity_hours_per_assignee ?? '40',
        commitments: creating
            ? seeded
            : plan.commitments.map((c) => ({
                  title: c.title,
                  description: c.description ?? '',
                  expected_output: c.expected_output ?? c.title,
                  responsible_employee_ids: c.responsible_employee_ids?.map(String) ?? [],
                  assignee_user_id: c.assignee_user_id ? String(c.assignee_user_id) : '',
                  priority: c.priority || 'medium',
                  due_date: c.due_date ?? '',
                  estimated_hours: c.estimated_hours === null || c.estimated_hours === undefined ? '' : String(c.estimated_hours),
                  task_id: c.task_id ? String(c.task_id) : '',
                  project_deliverable_id: c.project_deliverable_id ? String(c.project_deliverable_id) : '',
                  meeting_id: c.meeting_id ? String(c.meeting_id) : '',
                  requires_evidence: c.requires_evidence,
              })),
    });

    const taskOptions = form.data.project_id
        ? tasks.filter((t) => t.project_id === null || String(t.project_id) === form.data.project_id)
        : form.data.organizational_unit_id
          ? tasks.filter((t) => t.organizational_unit_id === null || String(t.organizational_unit_id) === form.data.organizational_unit_id)
          : tasks;

    const deliverableOptions = form.data.project_id
        ? deliverables.filter((d) => String(d.project_id) === form.data.project_id)
        : [];

    function handleScopeChange(next: 'employee' | 'project' | 'unit') {
        setScope(next);
        form.setData('plan_scope', next);
        if (next === 'employee') {
            form.setData('project_id', '');
            form.setData('period_end', addDays(form.data.period_start, form.data.include_saturday ? 5 : 4));
        } else if (next === 'unit') {
            form.setData('project_id', '');
        } else {
            form.setData('organizational_unit_id', '');
        }
    }

    function handleStartDateChange(newStart: string) {
        form.setData('period_start', newStart);
        if (newStart) {
            const daysToAdd = form.data.include_saturday ? 5 : 4;
            form.setData('period_end', addDays(newStart, daysToAdd));
        }
    }

    function handleSaturdayToggle(includeSat: boolean) {
        form.setData('include_saturday', includeSat);
        if (form.data.period_start) {
            const daysToAdd = includeSat ? 5 : 4;
            form.setData('period_end', addDays(form.data.period_start, daysToAdd));
        }
    }

    function updateCommitment(index: number, patch: Partial<CommitmentDraft>) {
        form.setData(
            'commitments',
            form.data.commitments.map((c, i) => (i === index ? { ...c, ...patch } : c)),
        );
    }

    function removeCommitment(index: number) {
        form.setData(
            'commitments',
            form.data.commitments.filter((_, i) => i !== index),
        );
    }

    // Quick add an item to a specific day
    function handleQuickAdd(date: string) {
        const input = quickInputs[date] || { title: '', output: '' };
        const title = input.title.trim();
        if (!title) return;

        const output = input.output.trim() || title;
        const newItem = emptyCommitment(date, title, output);

        form.setData('commitments', [...form.data.commitments, newItem]);
        setQuickInputs((prev) => ({ ...prev, [date]: { title: '', output: '' } }));
    }

    // Bulk parse lines: each line can be "Task - Deliverable" or just "Task"
    function handleBulkAdd(date: string) {
        if (!bulkText.trim()) {
            setBulkDay(null);
            return;
        }

        const lines = bulkText.split('\n').map((l) => l.trim()).filter((l) => l.length > 0);
        const newItems: CommitmentDraft[] = lines.map((line) => {
            const clean = line.replace(/^[-*•\d.]+\s*/, '');
            if (clean.includes(' - ')) {
                const [t, o] = clean.split(' - ');
                return emptyCommitment(date, t.trim(), o.trim());
            }
            if (clean.includes(' | ')) {
                const [t, o] = clean.split(' | ');
                return emptyCommitment(date, t.trim(), o.trim());
            }
            return emptyCommitment(date, clean, clean);
        });

        form.setData('commitments', [...form.data.commitments, ...newItems]);
        setBulkText('');
        setBulkDay(null);
    }

    // Days list for Day-by-Day planner
    const plannerDays = useMemo(() => {
        const start = form.data.period_start;
        const days = [
            { name: 'Monday', short: 'Mon', date: addDays(start, 0) },
            { name: 'Tuesday', short: 'Tue', date: addDays(start, 1) },
            { name: 'Wednesday', short: 'Wed', date: addDays(start, 2) },
            { name: 'Thursday', short: 'Thu', date: addDays(start, 3) },
            { name: 'Friday', short: 'Fri', date: addDays(start, 4) },
        ];
        if (form.data.include_saturday) {
            days.push({ name: 'Saturday', short: 'Sat', date: addDays(start, 5) });
        }
        return days;
    }, [form.data.period_start, form.data.include_saturday]);

    function submit(event: FormEvent<HTMLFormElement>) {
        event.preventDefault();

        // Flush any active quick inputs that haven't been added yet
        let allCommitments = [...form.data.commitments];
        Object.entries(quickInputs).forEach(([date, input]) => {
            if (input.title.trim()) {
                allCommitments.push(emptyCommitment(date, input.title.trim(), input.output.trim() || input.title.trim()));
            }
        });

        const validCommitments = allCommitments.filter((c) => c.title.trim() !== '');

        const payload = {
            ...form.data,
            plan_scope: scope,
            expected_weekly_deliverables: form.data.expected_weekly_deliverables || null,
            include_saturday: form.data.include_saturday,
            organizational_unit_id: scope === 'unit' ? form.data.organizational_unit_id : (scope === 'employee' ? form.data.organizational_unit_id : ''),
            project_id: scope === 'project' ? form.data.project_id : '',
            commitments: creating ? validCommitments : undefined,
        };

        if (creating) {
            form.transform(() => payload);
            form.post('/weekly-plans');
        } else {
            form.transform(() => ({
                plan_scope: payload.plan_scope,
                expected_weekly_deliverables: payload.expected_weekly_deliverables,
                include_saturday: payload.include_saturday,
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
        <AccessShell title={creating ? 'New weekly plan' : 'Edit plan'} hideHeader>
            <FormPage
                breadcrumbs={[
                    { label: 'Operations' },
                    { label: 'Weekly Planning', href: '/weekly-plans' },
                    { label: creating ? 'New weekly plan' : 'Edit plan' },
                ]}
                title={creating ? 'Create Weekly Plan' : 'Edit Plan'}
                description="Plan your week, set clear daily deliverables, and submit to your manager."
                onSubmit={submit}
                errors={form.errors}
                cancelHref={creating ? '/weekly-plans' : `/weekly-plans/${plan.id}`}
                submitLabel={creating ? 'Create & Review Plan' : 'Save Changes'}
                processing={form.processing}
            >
                {creating && seed_from_previous.length > 0 && (
                    <div className="rounded-xl border border-primary/20 bg-primary/5 p-4 text-xs text-foreground flex items-center justify-between">
                        <span>
                            Seeded <strong>{seed_from_previous.length} unfinished deliverables</strong> from the previous closed week. Review and adjust below.
                        </span>
                    </div>
                )}

                {/* 1. Plan Type & Scope */}
                <FormSection title="1. Plan Type & Reviewer" description="Choose whether this is your personal plan or a team plan.">
                    <div className="grid gap-3 sm:grid-cols-3">
                        <label
                            className={`flex cursor-pointer flex-col rounded-xl border p-4 transition-all ${
                                scope === 'employee'
                                    ? 'border-primary bg-primary/5 ring-2 ring-primary/20 shadow-xs'
                                    : 'border-border bg-card hover:bg-muted/40'
                            }`}
                        >
                            <input
                                type="radio"
                                name="plan_scope"
                                className="sr-only"
                                checked={scope === 'employee'}
                                onChange={() => handleScopeChange('employee')}
                            />
                            <div className="flex items-center gap-2">
                                <div className="rounded-lg bg-primary/10 p-2 text-primary">
                                    <UserIcon className="size-4" />
                                </div>
                                <span className="font-bold text-foreground text-sm">My Weekly Plan</span>
                            </div>
                            <span className="mt-2 text-xs text-muted-foreground leading-relaxed">
                                Your personal plan with day-by-day deliverables submitted to your direct manager.
                            </span>
                        </label>

                        <label
                            className={`flex cursor-pointer flex-col rounded-xl border p-4 transition-all ${
                                scope === 'project'
                                    ? 'border-primary bg-primary/5 ring-2 ring-primary/20 shadow-xs'
                                    : 'border-border bg-card hover:bg-muted/40'
                            }`}
                        >
                            <input
                                type="radio"
                                name="plan_scope"
                                className="sr-only"
                                checked={scope === 'project'}
                                onChange={() => handleScopeChange('project')}
                            />
                            <div className="flex items-center gap-2">
                                <div className="rounded-lg bg-emerald-500/10 p-2 text-emerald-600">
                                    <FolderKanban className="size-4" />
                                </div>
                                <span className="font-bold text-foreground text-sm">Project Plan</span>
                            </div>
                            <span className="mt-2 text-xs text-muted-foreground leading-relaxed">
                                Tied to a specific company project and its deliverable milestones.
                            </span>
                        </label>

                        <label
                            className={`flex cursor-pointer flex-col rounded-xl border p-4 transition-all ${
                                scope === 'unit'
                                    ? 'border-primary bg-primary/5 ring-2 ring-primary/20 shadow-xs'
                                    : 'border-border bg-card hover:bg-muted/40'
                            }`}
                        >
                            <input
                                type="radio"
                                name="plan_scope"
                                className="sr-only"
                                checked={scope === 'unit'}
                                onChange={() => handleScopeChange('unit')}
                            />
                            <div className="flex items-center gap-2">
                                <div className="rounded-lg bg-indigo-500/10 p-2 text-indigo-600">
                                    <CheckSquare className="size-4" />
                                </div>
                                <span className="font-bold text-foreground text-sm">Department Plan</span>
                            </div>
                            <span className="mt-2 text-xs text-muted-foreground leading-relaxed">
                                Department-wide commitments across multiple team members.
                            </span>
                        </label>
                    </div>

                    <div className="mt-4 grid gap-4 sm:grid-cols-2">
                        {scope === 'unit' && (
                            <Field label="Department / Unit" htmlFor="organizational_unit_id" error={form.errors.organizational_unit_id}>
                                <select
                                    id="organizational_unit_id"
                                    className={inputClass}
                                    value={form.data.organizational_unit_id}
                                    onChange={(e) => form.setData('organizational_unit_id', e.target.value)}
                                >
                                    <option value="">Select department</option>
                                    {units.map((u) => (
                                        <option key={u.id} value={u.id}>{u.name}</option>
                                    ))}
                                </select>
                            </Field>
                        )}

                        {scope === 'project' && (
                            <Field label="Project" htmlFor="project_id" error={form.errors.project_id}>
                                <select
                                    id="project_id"
                                    className={inputClass}
                                    value={form.data.project_id}
                                    onChange={(e) => form.setData('project_id', e.target.value)}
                                >
                                    <option value="">Select project</option>
                                    {projects.map((p) => (
                                        <option key={p.id} value={p.id}>{p.label}</option>
                                    ))}
                                </select>
                            </Field>
                        )}

                        <Field
                            label={scope === 'employee' ? 'Reviewer / Manager (Approver)' : 'Reviewer (Approver)'}
                            htmlFor="reviewer_user_id"
                            error={form.errors.reviewer_user_id}
                        >
                            <select
                                id="reviewer_user_id"
                                className={inputClass}
                                value={form.data.reviewer_user_id}
                                onChange={(e) => form.setData('reviewer_user_id', e.target.value)}
                            >
                                <option value="">Select manager / reviewer</option>
                                {users.map((u) => (
                                    <option key={u.id} value={u.id}>{u.label}</option>
                                ))}
                            </select>
                        </Field>

                        <Field label="Plan Title (Optional)" htmlFor="title" error={form.errors.title}>
                            <input
                                id="title"
                                className={inputClass}
                                placeholder="e.g. Sprint 42 Focus & Deliverables"
                                value={form.data.title}
                                onChange={(e) => form.setData('title', e.target.value)}
                            />
                        </Field>
                    </div>
                </FormSection>

                {/* 2. Schedule & Working Days */}
                <FormSection title="2. Week Schedule" description="Set your start date and decide if you are working Saturday.">
                    <div className="grid gap-4 sm:grid-cols-3">
                        <Field label="Week Start (Monday)" htmlFor="period_start" error={form.errors.period_start}>
                            <input
                                id="period_start"
                                type="date"
                                className={inputClass}
                                value={form.data.period_start}
                                onChange={(e) => handleStartDateChange(e.target.value)}
                            />
                        </Field>

                        <Field
                            label={`Week End (${form.data.include_saturday ? 'Saturday' : 'Friday'})`}
                            htmlFor="period_end"
                            error={form.errors.period_end}
                        >
                            <input
                                id="period_end"
                                type="date"
                                className={inputClass}
                                value={form.data.period_end}
                                onChange={(e) => form.setData('period_end', e.target.value)}
                            />
                        </Field>

                        <div className="flex flex-col justify-end">
                            <label className="flex h-10 cursor-pointer items-center gap-2.5 rounded-lg border border-border bg-card px-3.5 text-xs font-semibold text-foreground hover:bg-muted/40">
                                <input
                                    type="checkbox"
                                    checked={form.data.include_saturday}
                                    onChange={(e) => handleSaturdayToggle(e.target.checked)}
                                    className="rounded border-input text-primary focus:ring-primary/20"
                                />
                                <span>Include Saturday (<span className="text-primary font-bold">+ Sat</span>)</span>
                            </label>
                        </div>
                    </div>
                </FormSection>

                {/* 3. Overall Weekly Deliverables */}
                <FormSection
                    title="3. Overall Weekly Deliverables"
                    description="List the major tangible outcomes, reports, or results you commit to delivering to your manager by Friday/Saturday."
                >
                    <div className="rounded-xl border border-primary/20 bg-primary/5 p-4 space-y-2">
                        <div className="flex items-center gap-2 text-primary font-semibold text-xs uppercase tracking-wide">
                            <Target className="size-4" />
                            <span>Weekly Deliverables List</span>
                        </div>
                        <p className="text-xs text-muted-foreground">
                            Enter the key deliverables as bullet points or numbered items (e.g. 1. Client proposal approved, 2. Financial reconciliation completed).
                        </p>
                        <textarea
                            id="expected_weekly_deliverables"
                            rows={3}
                            className={`${inputClass} bg-card text-sm`}
                            placeholder="• Deliverable 1: Complete and send monthly payroll audit report&#10;• Deliverable 2: Finalize vendor contract negotiations&#10;• Deliverable 3: Deploy updated inventory count system"
                            value={form.data.expected_weekly_deliverables}
                            onChange={(e) => form.setData('expected_weekly_deliverables', e.target.value)}
                        />
                    </div>
                </FormSection>

                {/* 4. Day-by-Day Daily Planner as Lists */}
                {creating && (
                    <FormSection
                        title="4. Day-by-Day Daily Planner"
                        description="For each day, simply add what you will work on and the expected deliverable. Quick and easy to build."
                    >
                        <div className="space-y-6">
                            {plannerDays.map((day) => {
                                const dayDate = day.date;
                                const dayItemsWithIndex = form.data.commitments
                                    .map((c, originalIndex) => ({ c, originalIndex }))
                                    .filter(({ c }) => c.due_date === dayDate);

                                const quick = quickInputs[dayDate] || { title: '', output: '' };
                                const isBulk = bulkDay === dayDate;

                                return (
                                    <div key={dayDate} className="rounded-xl border border-border bg-card shadow-xs overflow-hidden">
                                        {/* Day Header */}
                                        <div className="flex flex-wrap items-center justify-between gap-3 border-b border-border bg-muted/30 px-4 py-3">
                                            <div className="flex items-center gap-2.5">
                                                <div className="flex size-7 items-center justify-center rounded-lg bg-primary/10 text-primary font-bold text-xs">
                                                    {day.short}
                                                </div>
                                                <div>
                                                    <h3 className="font-bold text-sm text-foreground">
                                                        {formatDayHeader(dayDate, day.name)}
                                                    </h3>
                                                    <span className="text-[11px] text-muted-foreground">
                                                        {dayItemsWithIndex.length} {dayItemsWithIndex.length === 1 ? 'deliverable item' : 'deliverable items'}
                                                    </span>
                                                </div>
                                            </div>

                                            <div className="flex items-center gap-2">
                                                <button
                                                    type="button"
                                                    onClick={() => {
                                                        setBulkDay(isBulk ? null : dayDate);
                                                        setBulkText('');
                                                    }}
                                                    className="inline-flex items-center gap-1 rounded-md border border-border bg-card px-2.5 py-1 text-xs font-medium text-muted-foreground hover:bg-muted hover:text-foreground"
                                                >
                                                    <ListPlus className="size-3.5" />
                                                    {isBulk ? 'Cancel Quick Paste' : 'Quick Paste List'}
                                                </button>
                                            </div>
                                        </div>

                                        {/* Bulk Paste Box (if opened for this day) */}
                                        {isBulk && (
                                            <div className="border-b border-border bg-primary/5 p-4 space-y-2">
                                                <div className="flex items-center justify-between">
                                                    <span className="text-xs font-semibold text-primary flex items-center gap-1">
                                                        <Sparkles className="size-3.5" /> Paste list for {day.name} (one per line)
                                                    </span>
                                                    <span className="text-[11px] text-muted-foreground">
                                                        Tip: Format as &quot;Task - Deliverable&quot; or just task name.
                                                    </span>
                                                </div>
                                                <textarea
                                                    rows={3}
                                                    className={`${inputClass} bg-card text-xs`}
                                                    placeholder="Review supplier invoices - Audit discrepancies resolved&#10;Organize team weekly standup - Action items distributed&#10;Submit Q3 tax report - Confirmation receipt filed"
                                                    value={bulkText}
                                                    onChange={(e) => setBulkText(e.target.value)}
                                                />
                                                <div className="flex justify-end gap-2">
                                                    <button
                                                        type="button"
                                                        onClick={() => setBulkDay(null)}
                                                        className={linkButton}
                                                    >
                                                        Cancel
                                                    </button>
                                                    <button
                                                        type="button"
                                                        onClick={() => handleBulkAdd(dayDate)}
                                                        className={primaryButton}
                                                        disabled={!bulkText.trim()}
                                                    >
                                                        Add Items to {day.short}
                                                    </button>
                                                </div>
                                            </div>
                                        )}

                                        {/* Day Items List */}
                                        <div className="p-4 space-y-3">
                                            {dayItemsWithIndex.length === 0 ? (
                                                <div className="rounded-lg border border-dashed border-border py-4 text-center text-xs text-muted-foreground">
                                                    No plan items scheduled for {day.name} yet. Use the quick box below to add your first item.
                                                </div>
                                            ) : (
                                                <ul className="divide-y divide-border rounded-lg border border-border bg-card">
                                                    {dayItemsWithIndex.map(({ c, originalIndex }, itemSeq) => {
                                                        const isExpanded = expandedItem === originalIndex;
                                                        return (
                                                            <li key={originalIndex} className="p-3 transition-colors hover:bg-muted/20">
                                                                <div className="flex items-start justify-between gap-3">
                                                                    <div className="flex items-start gap-2.5 min-w-0 flex-1">
                                                                        <span className="flex size-5 shrink-0 items-center justify-center rounded-full bg-muted text-[11px] font-semibold text-muted-foreground mt-0.5">
                                                                            {itemSeq + 1}
                                                                        </span>
                                                                        <div className="min-w-0 flex-1 space-y-1">
                                                                            <div className="flex flex-wrap items-center gap-2">
                                                                                <span className="font-semibold text-sm text-foreground">
                                                                                    {c.title}
                                                                                </span>
                                                                                {c.estimated_hours && (
                                                                                    <span className="inline-flex items-center gap-1 rounded bg-muted px-1.5 py-0.5 text-[11px] font-medium text-muted-foreground">
                                                                                        <Clock className="size-3" /> {c.estimated_hours}h
                                                                                    </span>
                                                                                )}
                                                                                {c.priority !== 'medium' && (
                                                                                    <span className="rounded bg-primary/10 px-1.5 py-0.5 text-[10px] font-bold uppercase text-primary">
                                                                                        {c.priority}
                                                                                    </span>
                                                                                )}
                                                                            </div>

                                                                            <div className="flex items-center gap-1.5 text-xs text-muted-foreground">
                                                                                <Target className="size-3.5 text-primary shrink-0" />
                                                                                <span className="font-medium text-foreground">Expected Deliverable:</span>
                                                                                <span className="truncate">{c.expected_output || c.title}</span>
                                                                            </div>
                                                                        </div>
                                                                    </div>

                                                                    <div className="flex items-center gap-1 shrink-0">
                                                                        <button
                                                                            type="button"
                                                                            onClick={() => setExpandedItem(isExpanded ? null : originalIndex)}
                                                                            className="rounded p-1 text-muted-foreground hover:bg-muted hover:text-foreground"
                                                                            title="Optional details"
                                                                        >
                                                                            {isExpanded ? <ChevronUp className="size-4" /> : <ChevronDown className="size-4" />}
                                                                        </button>
                                                                        <button
                                                                            type="button"
                                                                            onClick={() => removeCommitment(originalIndex)}
                                                                            className="rounded p-1 text-muted-foreground hover:bg-destructive/10 hover:text-destructive"
                                                                            title="Remove item"
                                                                        >
                                                                            <Trash2 className="size-4" />
                                                                        </button>
                                                                    </div>
                                                                </div>

                                                                {/* Expandable Optional Details for this Item */}
                                                                {isExpanded && (
                                                                    <div className="mt-3 grid gap-3 rounded-lg border border-border bg-muted/30 p-3 text-xs sm:grid-cols-3">
                                                                        <div>
                                                                            <label className="font-medium text-muted-foreground mb-1 block">Edit Title</label>
                                                                            <input
                                                                                className={inputClass}
                                                                                value={c.title}
                                                                                onChange={(e) => updateCommitment(originalIndex, { title: e.target.value })}
                                                                            />
                                                                        </div>
                                                                        <div>
                                                                            <label className="font-medium text-muted-foreground mb-1 block">Edit Deliverable</label>
                                                                            <input
                                                                                className={inputClass}
                                                                                value={c.expected_output}
                                                                                onChange={(e) => updateCommitment(originalIndex, { expected_output: e.target.value })}
                                                                            />
                                                                        </div>
                                                                        <div>
                                                                            <label className="font-medium text-muted-foreground mb-1 block">Estimated Hours</label>
                                                                            <input
                                                                                type="number"
                                                                                step="0.5"
                                                                                min="0"
                                                                                className={inputClass}
                                                                                value={c.estimated_hours}
                                                                                onChange={(e) => updateCommitment(originalIndex, { estimated_hours: e.target.value })}
                                                                                placeholder="e.g. 2.0"
                                                                            />
                                                                        </div>
                                                                        <div>
                                                                            <label className="font-medium text-muted-foreground mb-1 block">Priority</label>
                                                                            <select
                                                                                className={inputClass}
                                                                                value={c.priority}
                                                                                onChange={(e) => updateCommitment(originalIndex, { priority: e.target.value })}
                                                                            >
                                                                                {priorities.map((p) => (
                                                                                    <option key={p} value={p}>{humanize(p)}</option>
                                                                                ))}
                                                                            </select>
                                                                        </div>
                                                                        <div>
                                                                            <label className="font-medium text-muted-foreground mb-1 block">Linked Task (Optional)</label>
                                                                            <select
                                                                                className={inputClass}
                                                                                value={c.task_id}
                                                                                onChange={(e) => updateCommitment(originalIndex, { task_id: e.target.value })}
                                                                            >
                                                                                <option value="">None</option>
                                                                                {taskOptions.map((t) => (
                                                                                    <option key={t.id} value={t.id}>{t.label}</option>
                                                                                ))}
                                                                            </select>
                                                                        </div>
                                                                        {scope === 'project' && (
                                                                            <div>
                                                                                <label className="font-medium text-muted-foreground mb-1 block">Project Deliverable</label>
                                                                                <select
                                                                                    className={inputClass}
                                                                                    value={c.project_deliverable_id}
                                                                                    onChange={(e) => updateCommitment(originalIndex, { project_deliverable_id: e.target.value })}
                                                                                >
                                                                                    <option value="">None</option>
                                                                                    {deliverableOptions.map((d) => (
                                                                                        <option key={d.id} value={d.id}>{d.label}</option>
                                                                                    ))}
                                                                                </select>
                                                                            </div>
                                                                        )}
                                                                        <div>
                                                                            <label className="font-medium text-muted-foreground mb-1 block">Related Meeting</label>
                                                                            <select
                                                                                className={inputClass}
                                                                                value={c.meeting_id}
                                                                                onChange={(e) => updateCommitment(originalIndex, { meeting_id: e.target.value })}
                                                                            >
                                                                                <option value="">None</option>
                                                                                {meetings.map((m) => (
                                                                                    <option key={m.id} value={m.id}>{m.label}</option>
                                                                                ))}
                                                                            </select>
                                                                        </div>
                                                                        {scope !== 'employee' && (
                                                                            <div>
                                                                                <label className="font-medium text-muted-foreground mb-1 block">Assignee</label>
                                                                                <select
                                                                                    className={inputClass}
                                                                                    value={c.assignee_user_id}
                                                                                    onChange={(e) => updateCommitment(originalIndex, { assignee_user_id: e.target.value })}
                                                                                >
                                                                                    <option value="">Unassigned</option>
                                                                                    {users.map((u) => (
                                                                                        <option key={u.id} value={u.id}>{u.label}</option>
                                                                                    ))}
                                                                                </select>
                                                                            </div>
                                                                        )}
                                                                        {scope !== 'employee' && (
                                                                            <div className="sm:col-span-2">
                                                                                <label className="font-medium text-muted-foreground mb-1 block">Responsible Employees</label>
                                                                                <OptionChecklist
                                                                                    id={`c_resp_${originalIndex}`}
                                                                                    options={userOptions}
                                                                                    value={c.responsible_employee_ids}
                                                                                    onChange={(next) => updateCommitment(originalIndex, { responsible_employee_ids: next })}
                                                                                    searchPlaceholder="Search employees..."
                                                                                />
                                                                            </div>
                                                                        )}
                                                                        <div className="flex items-center pt-5">
                                                                            <label className="inline-flex items-center gap-2 cursor-pointer font-medium text-foreground">
                                                                                <input
                                                                                    type="checkbox"
                                                                                    checked={c.requires_evidence}
                                                                                    onChange={(e) => updateCommitment(originalIndex, { requires_evidence: e.target.checked })}
                                                                                    className="rounded border-input text-primary focus:ring-primary/20"
                                                                                />
                                                                                Requires document / evidence
                                                                            </label>
                                                                        </div>
                                                                    </div>
                                                                )}
                                                            </li>
                                                        );
                                                    })}
                                                </ul>
                                            )}

                                            {/* Fast, Friendly Quick-Add Row */}
                                            <div className="rounded-lg border border-border bg-muted/20 p-2.5">
                                                <div className="grid gap-2 sm:grid-cols-[1fr_1fr_auto]">
                                                    <input
                                                        type="text"
                                                        className={inputClass}
                                                        placeholder="What will you work on? (Task title)"
                                                        value={quick.title}
                                                        onChange={(e) =>
                                                            setQuickInputs((prev) => ({
                                                                ...prev,
                                                                [dayDate]: { ...quick, title: e.target.value },
                                                            }))
                                                        }
                                                        onKeyDown={(e) => {
                                                            if (e.key === 'Enter') {
                                                                e.preventDefault();
                                                                handleQuickAdd(dayDate);
                                                            }
                                                        }}
                                                    />

                                                    <input
                                                        type="text"
                                                        className={inputClass}
                                                        placeholder="Deliverable output (e.g. Approved invoice)"
                                                        value={quick.output}
                                                        onChange={(e) =>
                                                            setQuickInputs((prev) => ({
                                                                ...prev,
                                                                [dayDate]: { ...quick, output: e.target.value },
                                                            }))
                                                        }
                                                        onKeyDown={(e) => {
                                                            if (e.key === 'Enter') {
                                                                e.preventDefault();
                                                                handleQuickAdd(dayDate);
                                                            }
                                                        }}
                                                    />

                                                    <button
                                                        type="button"
                                                        onClick={() => handleQuickAdd(dayDate)}
                                                        className={primaryButton}
                                                        disabled={!quick.title.trim()}
                                                    >
                                                        <Plus className="size-4 mr-1" />
                                                        Add to {day.short}
                                                    </button>
                                                </div>
                                            </div>
                                        </div>
                                    </div>
                                );
                            })}
                        </div>
                    </FormSection>
                )}

                {!creating && (
                    <div className="rounded-lg border border-border bg-muted/20 p-4 text-xs text-muted-foreground">
                        Note: Commitments and daily deliverables for active plans can be edited and managed directly on the weekly plan view.
                    </div>
                )}
            </FormPage>
        </AccessShell>
    );
}
