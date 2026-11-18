import { FormEvent, useState, useMemo, type ReactNode } from 'react';
import { useForm, usePage } from '@inertiajs/react';
import {
    Building2,
    Calendar,
    CalendarRange,
    Check,
    CheckSquare,
    ChevronDown,
    ChevronUp,
    Clock,
    ExternalLink,
    FileText,
    FolderKanban,
    Layers,
    ListPlus,
    Plus,
    ShieldCheck,
    Sparkles,
    Split,
    Target,
    Trash2,
    User as UserIcon,
    Users,
} from 'lucide-react';
import AccessShell from '../../components/access/access-shell';
import FormPage, { FormSection } from '../../components/common/form-page';
import { Field, dangerButton, inputClass, linkButton, primaryButton, selectClass, textareaClass } from '../../components/access/ui';
import { humanize } from '../../lib/projects';
import { SearchableMultiSelect, SearchableSelect } from '../../components/common/searchable-select';
import PullFromTasksDialog, { TaskNode, TaskPartInput } from '../../components/weekly-plans/pull-from-tasks-dialog';

type CommitmentDraft = {
    id?: number;
    title: string;
    description: string;
    expected_output: string;
    responsible_employee_ids: string[];
    assignee_user_id: string;
    priority: string;
    due_date: string;
    source?: 'manual' | 'task_pull';
    planned_start_date?: string;
    planned_end_date?: string;
    part_number?: number | null;
    part_label?: string | null;
    task_number?: string;
    task_title?: string;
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
        status?: string;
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
            source?: 'manual' | 'task_pull';
            planned_start_date?: string | null;
            planned_end_date?: string | null;
            part_number?: number | null;
            part_label?: string | null;
            estimated_hours: string | number | null;
            task_id: number | null;
            task?: { id: number; task_number: string; title: string } | null;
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
    tasks_tree?: {
        assigned: TaskNode[];
        owned: TaskNode[];
        reviewing: TaskNode[];
    };
    deliverables: { id: number; label: string; project_id: number }[];
    meetings: { id: number; label: string; project_id: number | null; organizational_unit_id: number | null }[];
    priorities: string[];
    can?: {
        planProject?: boolean;
        planDepartment?: boolean;
    };
};

type WeeklyPlanFormData = {
    plan_scope: 'employee' | 'project' | 'unit';
    title: string;
    notes: string;
    expected_weekly_deliverables: string;
    include_saturday: boolean;
    period_start: string;
    period_end: string;
    organizational_unit_id: string;
    project_id: string;
    owner_user_id: string;
    reviewer_user_id: string;
    capacity_hours_per_assignee: string;
    commitments: CommitmentDraft[];
};

const emptyCommitment = (due: string, title = '', output = '', priority = 'medium'): CommitmentDraft => ({
    title,
    description: '',
    expected_output: output || title,
    responsible_employee_ids: [],
    assignee_user_id: '',
    priority,
    due_date: due,
    source: 'manual',
    planned_start_date: '',
    planned_end_date: '',
    part_number: null,
    part_label: '',
    estimated_hours: '',
    task_id: '',
    project_deliverable_id: '',
    meeting_id: '',
    requires_evidence: false,
});

/**
 * Format a Date as YYYY-MM-DD using its LOCAL calendar fields.
 * Never use toISOString() for this: it converts to UTC, which shifts the
 * date one day back in timezones east of UTC (e.g. EAT +03:00).
 */
function toLocalIsoDate(d: Date): string {
    const month = String(d.getMonth() + 1).padStart(2, '0');
    const day = String(d.getDate()).padStart(2, '0');
    return `${d.getFullYear()}-${month}-${day}`;
}

function addDays(isoDate: string, days: number): string {
    const d = new Date(isoDate + 'T00:00:00');
    if (isNaN(d.getTime())) return isoDate;
    d.setDate(d.getDate() + days);
    return toLocalIsoDate(d);
}

function formatDayHeader(isoDate: string, dayName: string): string {
    const d = new Date(isoDate + 'T00:00:00');
    if (isNaN(d.getTime())) return dayName;
    const formatted = d.toLocaleDateString(undefined, { month: 'short', day: 'numeric' });
    return `${dayName}, ${formatted}`;
}

const priorityThemes: Record<string, { label: string; active: string; idle: string; dot: string; badge: string }> = {
    low: {
        label: 'Low',
        active: 'border-emerald-500 bg-emerald-50/80 text-emerald-800 ring-2 ring-emerald-200',
        idle: 'border-border bg-card text-muted-foreground hover:border-emerald-300 hover:bg-emerald-50/30',
        dot: 'bg-emerald-500',
        badge: 'bg-emerald-50 text-emerald-700 border-emerald-200',
    },
    medium: {
        label: 'Medium',
        active: 'border-blue-500 bg-blue-50/80 text-blue-800 ring-2 ring-blue-200',
        idle: 'border-border bg-card text-muted-foreground hover:border-blue-300 hover:bg-blue-50/30',
        dot: 'bg-blue-500',
        badge: 'bg-blue-50 text-blue-700 border-blue-200',
    },
    high: {
        label: 'High',
        active: 'border-amber-500 bg-amber-50/80 text-amber-800 ring-2 ring-amber-200',
        idle: 'border-border bg-card text-muted-foreground hover:border-amber-300 hover:bg-amber-50/30',
        dot: 'bg-amber-500',
        badge: 'bg-amber-50 text-amber-700 border-amber-200',
    },
    critical: {
        label: 'Critical',
        active: 'border-rose-500 bg-rose-50/80 text-rose-800 ring-2 ring-rose-200',
        idle: 'border-border bg-card text-muted-foreground hover:border-rose-300 hover:bg-rose-50/30',
        dot: 'bg-rose-500',
        badge: 'bg-rose-50 text-rose-700 border-rose-200',
    },
};

export default function WeeklyPlanForm() {
    const { plan, defaults, seed_from_previous, units, projects, users, tasks, tasks_tree, deliverables, meetings, priorities, can } = usePage<FormProps>().props;
    const creating = plan === null;

    const canPlanProject = can?.planProject ?? (plan?.plan_scope === 'project' || false);
    const canPlanDepartment = can?.planDepartment ?? (plan?.plan_scope === 'unit' || false);

    let rawInitialScope: 'employee' | 'project' | 'unit' =
        plan?.plan_scope ??
        defaults.plan_scope ??
        (defaults.project_id && canPlanProject ? 'project' : defaults.organizational_unit_id && canPlanDepartment ? 'unit' : 'employee');

    if (rawInitialScope === 'project' && !canPlanProject) {
        rawInitialScope = 'employee';
    }
    if (rawInitialScope === 'unit' && !canPlanDepartment) {
        rawInitialScope = 'employee';
    }

    const initialScope = rawInitialScope;

    const [scope, setScope] = useState<'employee' | 'project' | 'unit'>(initialScope);

    // Track active quick-add inputs per day date
    const [quickInputs, setQuickInputs] = useState<Record<string, { title: string; output: string }>>({});
    // Track bulk entry modal or expander per day
    const [bulkDay, setBulkDay] = useState<string | null>(null);
    const [bulkText, setBulkText] = useState<string>('');
    // Track which items have expanded details
    const [expandedItem, setExpandedItem] = useState<number | null>(null);
    // Track multi-select open state for height stability
    const [multiPickerOpen, setMultiPickerOpen] = useState(false);
    // Track task-pull dialog open state
    const [pullDialogOpen, setPullDialogOpen] = useState(false);

    const userOptions = useMemo(() => users.map((u) => ({ value: String(u.id), label: u.label })), [users]);

    const seeded: CommitmentDraft[] =
        creating && seed_from_previous.length > 0
            ? seed_from_previous.map((c) => ({
                title: c.title,
                description: c.description ?? '',
                expected_output: c.expected_output ?? c.title,
                responsible_employee_ids: c.responsible_employee_ids?.map(String) ?? [],
                assignee_user_id: c.assignee_user_id ? String(c.assignee_user_id) : '',
                priority: c.priority || 'medium',
                due_date: c.due_date ?? defaults.period_start,
                source: 'manual' as const,
                planned_start_date: '',
                planned_end_date: '',
                part_number: null,
                part_label: '',
                estimated_hours: c.estimated_hours === null || c.estimated_hours === undefined ? '' : String(c.estimated_hours),
                task_id: c.task_id ? String(c.task_id) : '',
                project_deliverable_id: c.project_deliverable_id ? String(c.project_deliverable_id) : '',
                meeting_id: c.meeting_id ? String(c.meeting_id) : '',
                requires_evidence: c.requires_evidence,
                carried_from_commitment_id: String(c.carried_from_commitment_id),
            }))
            : [];

    const form = useForm<WeeklyPlanFormData>({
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
                id: c.id,
                title: c.title,
                description: c.description ?? '',
                expected_output: c.expected_output ?? c.title,
                responsible_employee_ids: c.responsible_employee_ids?.map(String) ?? [],
                assignee_user_id: c.assignee_user_id ? String(c.assignee_user_id) : '',
                priority: c.priority || 'medium',
                due_date: c.due_date ?? '',
                source: c.source ?? 'manual',
                planned_start_date: c.planned_start_date ?? '',
                planned_end_date: c.planned_end_date ?? '',
                part_number: c.part_number ?? null,
                part_label: c.part_label ?? '',
                task_number: c.task?.task_number ?? '',
                task_title: c.task?.title ?? '',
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
        if (next === 'project' && !canPlanProject) return;
        if (next === 'unit' && !canPlanDepartment) return;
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

    function handlePullTasksConfirm(selected: { task: TaskNode; parts: TaskPartInput[] }[]) {
        const newCommitments: CommitmentDraft[] = [];

        for (const { task, parts } of selected) {
            const existingForTask = form.data.commitments.filter(
                (c) => c.source === 'task_pull' && c.task_id === String(task.id),
            );
            let partSeq = existingForTask.length;

            for (const p of parts) {
                partSeq++;
                const start = p.start || form.data.period_start;
                const end = p.end || form.data.period_end;
                newCommitments.push({
                    title: task.title,
                    description: '',
                    expected_output: p.expected_output || task.expected_output || task.title,
                    responsible_employee_ids: [],
                    assignee_user_id: String(task.assignee_user_id || form.data.owner_user_id),
                    priority: task.priority || 'medium',
                    due_date: end,
                    planned_start_date: start,
                    planned_end_date: end,
                    part_number: partSeq,
                    part_label: p.label || `Part ${partSeq}`,
                    source: 'task_pull',
                    estimated_hours: p.hours ? String(p.hours) : (task.estimated_hours ? String(task.estimated_hours) : ''),
                    task_id: String(task.id),
                    task_number: task.task_number,
                    task_title: task.title,
                    project_deliverable_id: '',
                    meeting_id: '',
                    requires_evidence: false,
                });
            }
        }

        form.setData('commitments', [...form.data.commitments, ...newCommitments]);
    }

    function addPartToTask(taskId: string) {
        const existingForTask = form.data.commitments.filter(
            (c) => c.source === 'task_pull' && c.task_id === taskId,
        );
        const nextPartNumber = existingForTask.reduce((max, c) => Math.max(max, Number(c.part_number) || 0), 0) + 1;
        const base = existingForTask[0];
        const matchedTask = tasks.find((t) => String(t.id) === taskId);

        const newPart: CommitmentDraft = {
            title: base?.title || matchedTask?.label || 'Task',
            description: '',
            expected_output: base?.expected_output || 'Deliverable',
            responsible_employee_ids: [],
            assignee_user_id: base?.assignee_user_id || form.data.owner_user_id,
            priority: base?.priority || 'medium',
            due_date: form.data.period_end,
            planned_start_date: form.data.period_start,
            planned_end_date: form.data.period_end,
            part_number: nextPartNumber,
            part_label: `Part ${nextPartNumber}`,
            source: 'task_pull',
            estimated_hours: '',
            task_id: taskId,
            task_number: base?.task_number || '',
            task_title: base?.task_title || '',
            project_deliverable_id: '',
            meeting_id: '',
            requires_evidence: false,
        };

        form.setData('commitments', [...form.data.commitments, newPart]);
    }

    function removeEntireTask(taskId: string) {
        form.setData(
            'commitments',
            form.data.commitments.filter((c) => !(c.source === 'task_pull' && c.task_id === taskId)),
        );
    }

    const taskPulledCommitmentsWithIndex = useMemo(() => {
        return form.data.commitments
            .map((c, originalIndex) => ({ c, originalIndex }))
            .filter(({ c }) => c.source === 'task_pull');
    }, [form.data.commitments]);

    const groupedPulledTasks = useMemo(() => {
        const map = new Map<string, {
            taskId: string;
            taskNumber: string;
            taskTitle: string;
            priority: string;
            items: { c: CommitmentDraft; originalIndex: number }[];
        }>();

        for (const item of taskPulledCommitmentsWithIndex) {
            const taskId = item.c.task_id || 'unknown';
            if (!map.has(taskId)) {
                const matchedTask = tasks.find((t) => String(t.id) === taskId);
                const taskLabel = matchedTask?.label || item.c.title;
                const taskNumber = item.c.task_number || (taskLabel.includes(' · ') ? taskLabel.split(' · ')[0] : `TASK-${taskId}`);
                const taskTitle = item.c.task_title || (taskLabel.includes(' · ') ? taskLabel.split(' · ').slice(1).join(' · ') : taskLabel);

                map.set(taskId, {
                    taskId,
                    taskNumber,
                    taskTitle,
                    priority: item.c.priority || 'medium',
                    items: [],
                });
            }
            map.get(taskId)!.items.push(item);
        }

        for (const group of map.values()) {
            group.items.sort((a, b) => (Number(a.c.part_number) || 0) - (Number(b.c.part_number) || 0));
        }

        return Array.from(map.values());
    }, [taskPulledCommitmentsWithIndex, tasks]);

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

    const durationInfo = useMemo(() => {
        if (!form.data.period_start || !form.data.period_end) return null;
        const start = new Date(form.data.period_start);
        const end = new Date(form.data.period_end);
        const diff = Math.round((end.getTime() - start.getTime()) / (1000 * 60 * 60 * 24)) + 1;
        if (diff < 1) return { invalid: true, text: 'End date must be on or after start date' };
        return {
            invalid: false,
            text: `${diff} calendar days · ${form.data.include_saturday ? '6 working days (Mon–Sat)' : '5 working days (Mon–Fri)'}`,
        };
    }, [form.data.period_start, form.data.period_end, form.data.include_saturday]);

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
            commitments: (creating || plan?.status === 'draft') ? validCommitments : undefined,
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
                commitments: plan?.status === 'draft' ? validCommitments : undefined,
            }));
            form.put(`/weekly-plans/${plan.id}`);
        }
    }

    const title = creating ? 'Create Weekly Plan' : 'Edit Plan';

    return (
        <AccessShell title={creating ? 'New weekly plan' : 'Edit plan'} hideHeader>
            <FormPage
                breadcrumbs={[
                    { label: 'Operations' },
                    { label: 'Weekly Planning', href: '/weekly-plans' },
                    { label: creating ? 'New weekly plan' : 'Edit plan' },
                ]}
                title={title}
                description="Plan your week, set clear daily deliverables, and submit to your manager for review."
                onSubmit={submit}
                errors={form.errors}
                cancelHref={creating ? '/weekly-plans' : `/weekly-plans/${plan.id}`}
                submitLabel={form.processing ? 'Saving...' : creating ? 'Create & Review Plan' : 'Save Changes'}
                processing={form.processing}
            >
                {creating && seed_from_previous.length > 0 && (
                    <div className="rounded-2xl border border-primary/20 bg-primary/5 p-4 text-xs text-foreground flex items-center justify-between shadow-xs">
                        <span className="flex items-center gap-2">
                            <Sparkles className="size-4 text-primary shrink-0" />
                            <span>
                                Seeded <strong>{seed_from_previous.length} unfinished deliverables</strong> from the previous closed week. Review and adjust below.
                            </span>
                        </span>
                    </div>
                )}

                {/* ═════════════════════════════════════════════════════════════════════ */}
                {/* CHAPTER 01: SCOPE & GOVERNANCE                                        */}
                {/* ═════════════════════════════════════════════════════════════════════ */}
                <FormSection
                    title="01 · Plan Scope & Governance"
                    description="Choose whether this plan is personal or tied to a project/department, and name the reviewing manager."
                    icon={<span className="font-mono text-xs font-black">01</span>}
                >
                    <div className="space-y-6">
                        {/* Scope Selection Cards */}
                        <div className={`grid gap-3 ${!canPlanProject && !canPlanDepartment ? 'max-w-md' : !canPlanProject || !canPlanDepartment ? 'sm:grid-cols-2' : 'sm:grid-cols-3'}`}>
                            <label
                                className={`flex cursor-pointer flex-col rounded-2xl border p-4 transition-all ${scope === 'employee'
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
                                    <div className="rounded-xl bg-primary/10 p-2 text-primary">
                                        <UserIcon className="size-4" />
                                    </div>
                                    <span className="font-bold text-foreground text-sm">My Weekly Plan</span>
                                </div>
                                <span className="mt-2 text-xs text-muted-foreground leading-relaxed">
                                    Personal individual plan with daily deliverables submitted to your direct manager.
                                </span>
                            </label>

                            {canPlanProject && (
                                <label
                                    className={`flex cursor-pointer flex-col rounded-2xl border p-4 transition-all ${scope === 'project'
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
                                        <div className="rounded-xl bg-emerald-500/10 p-2 text-emerald-600">
                                            <FolderKanban className="size-4" />
                                        </div>
                                        <span className="font-bold text-foreground text-sm">Project Plan</span>
                                    </div>
                                    <span className="mt-2 text-xs text-muted-foreground leading-relaxed">
                                        Tied to a specific company project and deliverable milestones.
                                    </span>
                                </label>
                            )}

                            {canPlanDepartment && (
                                <label
                                    className={`flex cursor-pointer flex-col rounded-2xl border p-4 transition-all ${scope === 'unit'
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
                                        <div className="rounded-xl bg-indigo-500/10 p-2 text-indigo-600">
                                            <CheckSquare className="size-4" />
                                        </div>
                                        <span className="font-bold text-foreground text-sm">Department Plan</span>
                                    </div>
                                    <span className="mt-2 text-xs text-muted-foreground leading-relaxed">
                                        Department-wide operational commitments across multiple team members.
                                    </span>
                                </label>
                            )}
                        </div>
                        {form.errors.plan_scope && (
                            <p className="text-xs text-destructive font-medium">{form.errors.plan_scope}</p>
                        )}

                        {/* Organizational & Linkage Well */}
                        <div className="rounded-2xl border border-border/80 bg-slate-50/50 p-5 space-y-4">
                            <div className="flex items-center gap-2 text-xs font-bold uppercase tracking-wider text-primary">
                                <ShieldCheck className="size-3.5" />
                                <span>Approver & Organizational Linkage</span>
                            </div>

                            <div className="grid gap-4 sm:grid-cols-2">
                                {scope === 'unit' && (
                                    <Field
                                        label="Department / Unit"
                                        htmlFor="organizational_unit_id"
                                        error={form.errors.organizational_unit_id}
                                        hint="The department this plan belongs to."
                                        required
                                    >
                                        <select
                                            id="organizational_unit_id"
                                            className={selectClass}
                                            value={form.data.organizational_unit_id}
                                            onChange={(e) => form.setData('organizational_unit_id', e.target.value)}
                                        >
                                            <option value="">Select department…</option>
                                            {units.map((u) => (
                                                <option key={u.id} value={u.id}>
                                                    {u.name}
                                                </option>
                                            ))}
                                        </select>
                                    </Field>
                                )}

                                {scope === 'project' && (
                                    <Field
                                        label="Project Association"
                                        htmlFor="project_id"
                                        error={form.errors.project_id}
                                        hint="The project whose milestones this plan delivers against."
                                        required
                                    >
                                        <select
                                            id="project_id"
                                            className={selectClass}
                                            value={form.data.project_id}
                                            onChange={(e) => form.setData('project_id', e.target.value)}
                                        >
                                            <option value="">Select project…</option>
                                            {projects.map((p) => (
                                                <option key={p.id} value={p.id}>
                                                    {p.label}
                                                </option>
                                            ))}
                                        </select>
                                    </Field>
                                )}

                                <Field
                                    label={scope === 'employee' ? 'Reviewer / Manager (Approver)' : 'Reviewer (Approver)'}
                                    htmlFor="reviewer_user_id"
                                    error={form.errors.reviewer_user_id}
                                    hint="The designated authority who reviews and approves this plan."
                                    required
                                >
                                    <SearchableSelect
                                        id="reviewer_user_id"
                                        options={users.map((u) => ({ value: String(u.id), label: u.label }))}
                                        value={form.data.reviewer_user_id}
                                        onChange={(val) => form.setData('reviewer_user_id', val)}
                                        placeholder="Select manager / reviewer"
                                        searchPlaceholder="Search people…"
                                        clearable
                                        hasError={Boolean(form.errors.reviewer_user_id)}
                                    />
                                </Field>

                                <Field
                                    label="Plan Title (Optional)"
                                    htmlFor="title"
                                    error={form.errors.title}
                                    hint="A descriptive title for this week's focus (e.g. Q4 Closeout & Supplier Audit)."
                                >
                                    <input
                                        id="title"
                                        className={inputClass}
                                        placeholder="e.g. Sprint 42 Focus & Deliverables"
                                        value={form.data.title}
                                        onChange={(e) => form.setData('title', e.target.value)}
                                    />
                                </Field>

                                {scope !== 'employee' && (
                                    <Field
                                        label="Capacity Hours Per Assignee"
                                        htmlFor="capacity_hours_per_assignee"
                                        error={form.errors.capacity_hours_per_assignee}
                                        hint="Standard weekly work capacity limit (default: 40 hrs)."
                                    >
                                        <input
                                            id="capacity_hours_per_assignee"
                                            type="number"
                                            min="0"
                                            max="999"
                                            step="0.5"
                                            className={inputClass}
                                            value={form.data.capacity_hours_per_assignee}
                                            onChange={(e) => form.setData('capacity_hours_per_assignee', e.target.value)}
                                        />
                                    </Field>
                                )}
                            </div>
                        </div>
                    </div>
                </FormSection>

                {/* ═════════════════════════════════════════════════════════════════════ */}
                {/* CHAPTER 02: SCHEDULE & WORKING CADENCE                               */}
                {/* ═════════════════════════════════════════════════════════════════════ */}
                <FormSection
                    title="02 · Schedule & Working Cadence"
                    description="Set the calendar period and configure whether this weekly commitment includes Saturday."
                    icon={<span className="font-mono text-xs font-black">02</span>}
                >
                    <div className="rounded-2xl border border-blue-200/60 bg-blue-50/30 p-5 space-y-4">
                        <div className="flex flex-wrap items-center justify-between gap-2">
                            <div className="flex items-center gap-2 text-xs font-bold uppercase tracking-wider text-blue-900">
                                <Calendar className="size-3.5" />
                                <span>Weekly Cadence Window</span>
                            </div>
                            {durationInfo && (
                                <span
                                    className={`inline-flex items-center gap-1.5 rounded-full px-3 py-1 text-xs font-bold ${durationInfo.invalid ? 'bg-rose-100 text-rose-800' : 'bg-blue-100 text-blue-800'
                                        }`}
                                >
                                    <Clock className="size-3.5" />
                                    <span>{durationInfo.text}</span>
                                </span>
                            )}
                        </div>

                        <div className="grid gap-4 sm:grid-cols-3">
                            <Field
                                label="Week Start (Monday)"
                                htmlFor="period_start"
                                error={form.errors.period_start}
                                hint="First working day of the weekly plan."
                                required
                            >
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
                                hint="Target completion deadline for all deliverables."
                                required
                            >
                                <input
                                    id="period_end"
                                    type="date"
                                    min={form.data.period_start || undefined}
                                    className={inputClass}
                                    value={form.data.period_end}
                                    onChange={(e) => form.setData('period_end', e.target.value)}
                                />
                            </Field>

                            <div className="flex flex-col justify-end space-y-2">
                                <label className="flex h-10 cursor-pointer items-center gap-2.5 rounded-xl border border-border bg-card px-3.5 text-xs font-semibold text-foreground hover:bg-muted/40 transition-all">
                                    <input
                                        type="checkbox"
                                        checked={form.data.include_saturday}
                                        onChange={(e) => handleSaturdayToggle(e.target.checked)}
                                        className="size-4 rounded border-slate-300 text-primary focus:ring-primary"
                                    />
                                    <span>
                                        (<span className="text-primary font-bold">+ Sat</span>)
                                    </span>
                                </label>
                                <span className="text-xs text-muted-foreground">Include Saturday</span>
                            </div>
                        </div>
                    </div>
                </FormSection>

                {/* ═════════════════════════════════════════════════════════════════════ */}
                {/* CHAPTER 03: KEY WEEKLY DELIVERABLES                                  */}
                {/* ═════════════════════════════════════════════════════════════════════ */}
                <FormSection
                    title="03 · Key Weekly Deliverables"
                    description="List the major tangible outcomes or executive milestones you commit to delivering by the end of the week."
                    icon={<span className="font-mono text-xs font-black">03</span>}
                >
                    <div className="space-y-4">
                        <div className="rounded-2xl border border-primary/20 bg-primary/5 p-5 space-y-3">
                            <div className="flex items-center gap-2 text-primary font-bold text-xs uppercase tracking-wider">
                                <Target className="size-4" />
                                <span>High-Level Deliverables Commitment</span>
                            </div>
                            <Field
                                label="Summary of Tangible Weekly Deliverables"
                                htmlFor="expected_weekly_deliverables"
                                error={form.errors.expected_weekly_deliverables}
                                hint="Enter the key deliverables as bullet points or numbered items (e.g. 1. Approved audit report, 2. Signed supplier contract, 3. Released production patch)."
                            >
                                <textarea
                                    id="expected_weekly_deliverables"
                                    rows={4}
                                    className={textareaClass}
                                    placeholder="• Deliverable 1: Complete and send monthly payroll audit report&#10;• Deliverable 2: Finalize vendor contract negotiations&#10;• Deliverable 3: Deploy updated inventory count system"
                                    value={form.data.expected_weekly_deliverables}
                                    onChange={(e) => form.setData('expected_weekly_deliverables', e.target.value)}
                                />
                            </Field>
                        </div>

                        <div className="rounded-2xl border border-border/80 bg-card p-5 space-y-3">
                            <Field
                                label="Planning Notes & Strategy Context (Optional)"
                                htmlFor="notes"
                                error={form.errors.notes}
                                hint="Any extra context, team availability constraints, or dependencies for the reviewer."
                            >
                                <textarea
                                    id="notes"
                                    rows={3}
                                    className={textareaClass}
                                    placeholder="Add any notes on client availability, team leave, or external blockers…"
                                    value={form.data.notes}
                                    onChange={(e) => form.setData('notes', e.target.value)}
                                />
                            </Field>
                        </div>
                    </div>
                </FormSection>

                {/* ═════════════════════════════════════════════════════════════════════ */}
                {/* CHAPTER 04: PLANNED FROM TASKS                                        */}
                {/* ═════════════════════════════════════════════════════════════════════ */}
                {(creating || plan?.status === 'draft') && (
                    <FormSection
                        title="04 · Planned from Tasks"
                        description="Pull open tasks or subtasks assigned to, owned by, or reviewed by you. Each task can span days or be split into multiple parts."
                        icon={<span className="font-mono text-xs font-black">04</span>}
                    >
                        <div className="space-y-4">
                            <div className="flex flex-wrap items-center justify-between gap-3 rounded-2xl border border-border/80 bg-slate-50/70 p-4">
                                <div className="flex items-center gap-2.5">
                                    <div className="flex size-9 items-center justify-center rounded-xl bg-primary/10 text-primary">
                                        <Layers className="size-5" />
                                    </div>
                                    <div>
                                        <h4 className="text-sm font-bold text-foreground">Task Backlog Commitments</h4>
                                        <p className="text-xs text-muted-foreground">
                                            {groupedPulledTasks.length === 0
                                                ? 'No tasks pulled yet. Pull tasks to schedule them across the week.'
                                                : `${groupedPulledTasks.length} ${groupedPulledTasks.length === 1 ? 'task' : 'tasks'} (${taskPulledCommitmentsWithIndex.length} parts scheduled)`}
                                        </p>
                                    </div>
                                </div>
                                <button
                                    type="button"
                                    onClick={() => setPullDialogOpen(true)}
                                    className="inline-flex items-center gap-1.5 rounded-xl border border-primary bg-primary/10 px-4 py-2 text-xs font-bold text-primary hover:bg-primary hover:text-primary-foreground transition-all shadow-xs"
                                >
                                    <ListPlus className="size-4" />
                                    <span>Pull from My Tasks</span>
                                </button>
                            </div>

                            {groupedPulledTasks.length === 0 ? (
                                <div className="rounded-2xl border border-dashed border-border bg-card/60 p-8 text-center">
                                    <div className="mx-auto flex size-12 items-center justify-center rounded-2xl bg-primary/10 text-primary mb-3">
                                        <Layers className="size-6" />
                                    </div>
                                    <h4 className="text-sm font-bold text-foreground">No tasks pulled into this plan yet</h4>
                                    <p className="mt-1 text-xs text-muted-foreground max-w-md mx-auto">
                                        Pull open tasks and subtasks from your backlog. You can plan each task as a single entry across a start → finish range or split it into distinct parts across the week.
                                    </p>
                                    <div className="mt-4">
                                        <button
                                            type="button"
                                            onClick={() => setPullDialogOpen(true)}
                                            className={primaryButton}
                                        >
                                            <ListPlus className="size-4 mr-1.5" />
                                            Pull from My Tasks
                                        </button>
                                    </div>
                                </div>
                            ) : (
                                <div className="space-y-4">
                                    {groupedPulledTasks.map((group) => {
                                        const pTheme = priorityThemes[group.priority] ?? priorityThemes.medium;
                                        const totalHours = group.items.reduce((sum, item) => sum + (Number(item.c.estimated_hours) || 0), 0);

                                        return (
                                            <div
                                                key={group.taskId}
                                                className="rounded-2xl border border-border bg-card shadow-xs overflow-hidden transition-all"
                                            >
                                                {/* Task Header */}
                                                <div className="flex flex-wrap items-center justify-between gap-3 border-b border-border bg-slate-50/70 px-5 py-3.5">
                                                    <div className="flex items-center gap-2.5 min-w-0">
                                                        <span className="font-mono text-xs font-bold text-primary rounded-md bg-primary/10 px-2 py-0.5 shrink-0">
                                                            {group.taskNumber}
                                                        </span>
                                                        <h4 className="font-bold text-sm text-foreground truncate">
                                                            {group.taskTitle}
                                                        </h4>
                                                        <span className={`inline-flex items-center gap-1 rounded-md border px-2 py-0.5 text-[10px] font-bold uppercase ${pTheme.badge}`}>
                                                            <span className={`size-1.5 rounded-full ${pTheme.dot}`} />
                                                            {group.priority}
                                                        </span>
                                                        {totalHours > 0 && (
                                                            <span className="inline-flex items-center gap-1 rounded-md bg-muted px-2 py-0.5 text-[11px] font-semibold text-muted-foreground">
                                                                <Clock className="size-3" /> {totalHours}h total
                                                            </span>
                                                        )}
                                                    </div>

                                                    <div className="flex items-center gap-2">
                                                        <button
                                                            type="button"
                                                            onClick={() => addPartToTask(group.taskId)}
                                                            className="inline-flex items-center gap-1 rounded-xl border border-border bg-card px-3 py-1.5 text-xs font-semibold text-foreground hover:bg-muted transition-all"
                                                        >
                                                            <Plus className="size-3.5" />
                                                            <span>Add Part</span>
                                                        </button>
                                                        <button
                                                            type="button"
                                                            onClick={() => removeEntireTask(group.taskId)}
                                                            className="rounded-xl p-1.5 text-muted-foreground hover:bg-destructive/10 hover:text-destructive transition-all"
                                                            title="Remove task from plan"
                                                        >
                                                            <Trash2 className="size-4" />
                                                        </button>
                                                    </div>
                                                </div>

                                                {/* Parts List */}
                                                <div className="p-5 space-y-4">
                                                    {group.items.map(({ c, originalIndex }, pIdx) => {
                                                        const partNum = c.part_number || pIdx + 1;
                                                        return (
                                                            <div
                                                                key={originalIndex}
                                                                className="rounded-xl border border-border/80 bg-slate-50/40 p-4 space-y-3 transition-colors hover:bg-slate-50/70"
                                                            >
                                                                <div className="flex flex-wrap items-center justify-between gap-2">
                                                                    <div className="flex items-center gap-2">
                                                                        <span className="flex size-6 items-center justify-center rounded-lg bg-primary text-[11px] font-black text-primary-foreground">
                                                                            P{partNum}
                                                                        </span>
                                                                        <input
                                                                            type="text"
                                                                            className={`${inputClass} !h-8 text-xs font-semibold max-w-xs`}
                                                                            value={c.part_label || ''}
                                                                            placeholder={`Part ${partNum} Label`}
                                                                            onChange={(e) => updateCommitment(originalIndex, { part_label: e.target.value })}
                                                                        />
                                                                    </div>

                                                                    {group.items.length > 1 && (
                                                                        <button
                                                                            type="button"
                                                                            onClick={() => removeCommitment(originalIndex)}
                                                                            className="rounded-lg p-1 text-muted-foreground hover:bg-destructive/10 hover:text-destructive transition-all text-xs flex items-center gap-1"
                                                                            title="Delete this part"
                                                                        >
                                                                            <Trash2 className="size-3.5" />
                                                                            <span>Remove Part</span>
                                                                        </button>
                                                                    )}
                                                                </div>

                                                                {/* Visual Week Timeline Day-Bar */}
                                                                <div className="space-y-1.5">
                                                                    <div className="flex items-center justify-between text-[11px] text-muted-foreground font-medium">
                                                                        <span className="flex items-center gap-1">
                                                                            <CalendarRange className="size-3 text-primary" /> Active days for Part {partNum}
                                                                        </span>
                                                                        <span>
                                                                            {c.planned_start_date && c.planned_end_date ? (
                                                                                <span className="font-semibold text-foreground">
                                                                                    {c.planned_start_date} → {c.planned_end_date}
                                                                                </span>
                                                                            ) : (
                                                                                'Pick start and finish days'
                                                                            )}
                                                                        </span>
                                                                    </div>
                                                                    <div className="grid grid-cols-5 sm:grid-cols-6 gap-1">
                                                                        {plannerDays.map((d) => {
                                                                            const inRange = Boolean(
                                                                                c.planned_start_date &&
                                                                                c.planned_end_date &&
                                                                                d.date >= c.planned_start_date &&
                                                                                d.date <= c.planned_end_date,
                                                                            );
                                                                            return (
                                                                                <button
                                                                                    key={d.date}
                                                                                    type="button"
                                                                                    onClick={() => {
                                                                                        if (!c.planned_start_date || d.date < c.planned_start_date) {
                                                                                            updateCommitment(originalIndex, {
                                                                                                planned_start_date: d.date,
                                                                                                planned_end_date: c.planned_end_date && c.planned_end_date >= d.date ? c.planned_end_date : d.date,
                                                                                                due_date: c.planned_end_date && c.planned_end_date >= d.date ? c.planned_end_date : d.date,
                                                                                            });
                                                                                        } else {
                                                                                            updateCommitment(originalIndex, {
                                                                                                planned_end_date: d.date,
                                                                                                due_date: d.date,
                                                                                            });
                                                                                        }
                                                                                    }}
                                                                                    className={`py-1.5 px-2 rounded-lg text-xs font-semibold text-center transition-all ${
                                                                                        inRange
                                                                                            ? 'bg-primary text-primary-foreground font-bold shadow-xs'
                                                                                            : 'bg-card border border-border/70 text-muted-foreground hover:bg-muted hover:text-foreground'
                                                                                    }`}
                                                                                >
                                                                                    <div>{d.short}</div>
                                                                                    <div className="text-[10px] opacity-75">{d.date.slice(5)}</div>
                                                                                </button>
                                                                            );
                                                                        })}
                                                                    </div>
                                                                </div>

                                                                {/* Date Selectors & Inputs */}
                                                                <div className="grid gap-3 sm:grid-cols-[1fr_1fr_2fr_100px]">
                                                                    <div>
                                                                        <label className="text-[10px] font-bold uppercase tracking-wider text-muted-foreground mb-1 block">
                                                                            Start Day
                                                                        </label>
                                                                        <select
                                                                            className={selectClass}
                                                                            value={c.planned_start_date || ''}
                                                                            onChange={(e) => {
                                                                                const val = e.target.value;
                                                                                const patch: Partial<CommitmentDraft> = { planned_start_date: val };
                                                                                if (c.planned_end_date && val > c.planned_end_date) {
                                                                                    patch.planned_end_date = val;
                                                                                    patch.due_date = val;
                                                                                }
                                                                                updateCommitment(originalIndex, patch);
                                                                            }}
                                                                        >
                                                                            {plannerDays.map((d) => (
                                                                                <option key={d.date} value={d.date}>
                                                                                    {d.short} ({d.date})
                                                                                </option>
                                                                            ))}
                                                                        </select>
                                                                    </div>

                                                                    <div>
                                                                        <label className="text-[10px] font-bold uppercase tracking-wider text-muted-foreground mb-1 block">
                                                                            Finish Day
                                                                        </label>
                                                                        <select
                                                                            className={selectClass}
                                                                            value={c.planned_end_date || c.due_date || ''}
                                                                            onChange={(e) => {
                                                                                const val = e.target.value;
                                                                                const patch: Partial<CommitmentDraft> = {
                                                                                    planned_end_date: val,
                                                                                    due_date: val,
                                                                                };
                                                                                if (c.planned_start_date && val < c.planned_start_date) {
                                                                                    patch.planned_start_date = val;
                                                                                }
                                                                                updateCommitment(originalIndex, patch);
                                                                            }}
                                                                        >
                                                                            {plannerDays.map((d) => (
                                                                                <option key={d.date} value={d.date}>
                                                                                    {d.short} ({d.date})
                                                                                </option>
                                                                            ))}
                                                                        </select>
                                                                    </div>

                                                                    <div>
                                                                        <label className="text-[10px] font-bold uppercase tracking-wider text-muted-foreground mb-1 block">
                                                                            Expected Deliverable Output
                                                                        </label>
                                                                        <input
                                                                            type="text"
                                                                            className={inputClass}
                                                                            placeholder="Tangible output for this part"
                                                                            value={c.expected_output}
                                                                            onChange={(e) => updateCommitment(originalIndex, { expected_output: e.target.value })}
                                                                        />
                                                                    </div>

                                                                    <div>
                                                                        <label className="text-[10px] font-bold uppercase tracking-wider text-muted-foreground mb-1 block">
                                                                            Hours
                                                                        </label>
                                                                        <input
                                                                            type="number"
                                                                            step="0.5"
                                                                            min="0"
                                                                            className={inputClass}
                                                                            placeholder="hrs"
                                                                            value={c.estimated_hours}
                                                                            onChange={(e) => updateCommitment(originalIndex, { estimated_hours: e.target.value })}
                                                                        />
                                                                    </div>
                                                                </div>
                                                            </div>
                                                        );
                                                    })}
                                                </div>
                                            </div>
                                        );
                                    })}
                                </div>
                            )}
                        </div>
                    </FormSection>
                )}

                {/* ═════════════════════════════════════════════════════════════════════ */}
                {/* CHAPTER 05: DAY-BY-DAY DAILY PLANNER                                 */}
                {/* ═════════════════════════════════════════════════════════════════════ */}
                {creating && (
                    <FormSection
                        title="05 · Day-by-Day Daily Commitments"
                        description="For each working day, specify manual tasks you will work on and the expected deliverable output."
                        icon={<span className="font-mono text-xs font-black">05</span>}
                    >
                        <div className="space-y-6">
                            {plannerDays.map((day) => {
                                const dayDate = day.date;
                                const dayItemsWithIndex = form.data.commitments
                                    .map((c, originalIndex) => ({ c, originalIndex }))
                                    .filter(({ c }) => c.due_date === dayDate && c.source !== 'task_pull');

                                const quick = quickInputs[dayDate] || { title: '', output: '' };
                                const isBulk = bulkDay === dayDate;

                                return (
                                    <div key={dayDate} className="rounded-2xl border border-border bg-card shadow-xs overflow-hidden transition-all">
                                        {/* Day Header */}
                                        <div className="flex flex-wrap items-center justify-between gap-3 border-b border-border bg-slate-50/70 px-5 py-3.5">
                                            <div className="flex items-center gap-3">
                                                <div className="flex size-8 items-center justify-center rounded-xl bg-primary/10 text-primary font-black text-xs">
                                                    {day.short}
                                                </div>
                                                <div>
                                                    <h3 className="font-bold text-sm text-foreground">
                                                        {formatDayHeader(dayDate, day.name)}
                                                    </h3>
                                                    <span className="text-[11px] text-muted-foreground font-medium">
                                                        {dayItemsWithIndex.length} {dayItemsWithIndex.length === 1 ? 'deliverable scheduled' : 'deliverables scheduled'}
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
                                                    className="inline-flex items-center gap-1.5 rounded-xl border border-border bg-card px-3 py-1.5 text-xs font-semibold text-muted-foreground hover:bg-muted hover:text-foreground transition-all"
                                                >
                                                    <ListPlus className="size-3.5" />
                                                    <span>{isBulk ? 'Cancel Quick Paste' : 'Quick Paste List'}</span>
                                                </button>
                                            </div>
                                        </div>

                                        {/* Bulk Paste Box (if opened for this day) */}
                                        {isBulk && (
                                            <div className="border-b border-border bg-primary/5 p-5 space-y-3">
                                                <div className="flex items-center justify-between">
                                                    <span className="text-xs font-bold text-primary flex items-center gap-1.5">
                                                        <Sparkles className="size-3.5" /> Paste list for {day.name} (one per line)
                                                    </span>
                                                    <span className="text-[11px] text-muted-foreground">
                                                        Format: &quot;Task - Deliverable&quot; or just task title.
                                                    </span>
                                                </div>
                                                <textarea
                                                    rows={3}
                                                    className={textareaClass}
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
                                        <div className="p-5 space-y-3">
                                            {dayItemsWithIndex.length === 0 ? (
                                                <div className="rounded-xl border border-dashed border-border/80 py-5 text-center text-xs text-muted-foreground">
                                                    No deliverable items scheduled for {day.name} yet. Use the quick box below to add your first item.
                                                </div>
                                            ) : (
                                                <ul className="divide-y divide-border/60 rounded-xl border border-border bg-card">
                                                    {dayItemsWithIndex.map(({ c, originalIndex }, itemSeq) => {
                                                        const isExpanded = expandedItem === originalIndex;
                                                        const pTheme = priorityThemes[c.priority] ?? priorityThemes.medium;
                                                        return (
                                                            <li key={originalIndex} className="p-3.5 transition-colors hover:bg-muted/20">
                                                                <div className="flex items-start justify-between gap-3">
                                                                    <div className="flex items-start gap-3 min-w-0 flex-1">
                                                                        <span className="flex size-5 shrink-0 items-center justify-center rounded-full bg-muted text-[11px] font-bold text-muted-foreground mt-0.5">
                                                                            {itemSeq + 1}
                                                                        </span>
                                                                        <div className="min-w-0 flex-1 space-y-1">
                                                                            <div className="flex flex-wrap items-center gap-2">
                                                                                <span className="font-semibold text-sm text-foreground">
                                                                                    {c.title}
                                                                                </span>
                                                                                {c.estimated_hours && (
                                                                                    <span className="inline-flex items-center gap-1 rounded-md bg-muted px-2 py-0.5 text-[11px] font-semibold text-muted-foreground">
                                                                                        <Clock className="size-3" /> {c.estimated_hours}h
                                                                                    </span>
                                                                                )}
                                                                                <span className={`inline-flex items-center gap-1 rounded-md border px-2 py-0.5 text-[10px] font-bold uppercase ${pTheme.badge}`}>
                                                                                    <span className={`size-1.5 rounded-full ${pTheme.dot}`} />
                                                                                    {c.priority}
                                                                                </span>
                                                                            </div>

                                                                            <div className="flex items-center gap-1.5 text-xs text-muted-foreground">
                                                                                <Target className="size-3.5 text-primary shrink-0" />
                                                                                <span className="font-bold text-foreground">Expected Deliverable:</span>
                                                                                <span className="truncate">{c.expected_output || c.title}</span>
                                                                            </div>
                                                                        </div>
                                                                    </div>

                                                                    <div className="flex items-center gap-1 shrink-0">
                                                                        <button
                                                                            type="button"
                                                                            onClick={() => setExpandedItem(isExpanded ? null : originalIndex)}
                                                                            className="rounded-lg p-1.5 text-muted-foreground hover:bg-muted hover:text-foreground transition-all"
                                                                            title="Optional details"
                                                                        >
                                                                            {isExpanded ? <ChevronUp className="size-4" /> : <ChevronDown className="size-4" />}
                                                                        </button>
                                                                        <button
                                                                            type="button"
                                                                            onClick={() => removeCommitment(originalIndex)}
                                                                            className="rounded-lg p-1.5 text-muted-foreground hover:bg-destructive/10 hover:text-destructive transition-all"
                                                                            title="Remove item"
                                                                        >
                                                                            <Trash2 className="size-4" />
                                                                        </button>
                                                                    </div>
                                                                </div>

                                                                {/* Expandable Optional Details for this Item */}
                                                                {isExpanded && (
                                                                    <div className={`mt-3.5 grid gap-4 rounded-xl border border-border/80 bg-muted/30 p-4 text-xs sm:grid-cols-3 transition-all duration-300 ease-out ${multiPickerOpen ? 'pb-72' : ''
                                                                        }`}>
                                                                        <div>
                                                                            <label className="font-bold uppercase tracking-wider text-muted-foreground mb-1 block text-[10px]">Edit Title</label>
                                                                            <input
                                                                                className={inputClass}
                                                                                value={c.title}
                                                                                onChange={(e) => updateCommitment(originalIndex, { title: e.target.value })}
                                                                            />
                                                                        </div>
                                                                        <div>
                                                                            <label className="font-bold uppercase tracking-wider text-muted-foreground mb-1 block text-[10px]">Edit Deliverable</label>
                                                                            <input
                                                                                className={inputClass}
                                                                                value={c.expected_output}
                                                                                onChange={(e) => updateCommitment(originalIndex, { expected_output: e.target.value })}
                                                                            />
                                                                        </div>
                                                                        <div>
                                                                            <label className="font-bold uppercase tracking-wider text-muted-foreground mb-1 block text-[10px]">Estimated Hours</label>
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
                                                                            <label className="font-bold uppercase tracking-wider text-muted-foreground mb-1 block text-[10px]">Priority Level</label>
                                                                            <select
                                                                                className={selectClass}
                                                                                value={c.priority}
                                                                                onChange={(e) => updateCommitment(originalIndex, { priority: e.target.value })}
                                                                            >
                                                                                {priorities.map((p) => (
                                                                                    <option key={p} value={p}>{humanize(p)}</option>
                                                                                ))}
                                                                            </select>
                                                                        </div>
                                                                        <div>
                                                                            <label className="font-bold uppercase tracking-wider text-muted-foreground mb-1 block text-[10px]">Linked Task (Optional)</label>
                                                                            <select
                                                                                className={selectClass}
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
                                                                                <label className="font-bold uppercase tracking-wider text-muted-foreground mb-1 block text-[10px]">Project Deliverable</label>
                                                                                <select
                                                                                    className={selectClass}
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
                                                                            <label className="font-bold uppercase tracking-wider text-muted-foreground mb-1 block text-[10px]">Related Meeting</label>
                                                                            <select
                                                                                className={selectClass}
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
                                                                                <label className="font-bold uppercase tracking-wider text-muted-foreground mb-1 block text-[10px]">Assignee</label>
                                                                                <SearchableSelect
                                                                                    options={users.map((u) => ({ value: String(u.id), label: u.label }))}
                                                                                    value={c.assignee_user_id}
                                                                                    onChange={(val) => updateCommitment(originalIndex, { assignee_user_id: val })}
                                                                                    placeholder="Unassigned"
                                                                                    searchPlaceholder="Search people…"
                                                                                    clearable
                                                                                />
                                                                            </div>
                                                                        )}
                                                                        {scope !== 'employee' && (
                                                                            <div className="sm:col-span-2">
                                                                                <label className="font-bold uppercase tracking-wider text-muted-foreground mb-1 block text-[10px]">Responsible Employees</label>
                                                                                <SearchableMultiSelect
                                                                                    id={`c_resp_${originalIndex}`}
                                                                                    options={userOptions}
                                                                                    value={c.responsible_employee_ids}
                                                                                    onChange={(next) => updateCommitment(originalIndex, { responsible_employee_ids: next })}
                                                                                    onOpenChange={setMultiPickerOpen}
                                                                                    placeholder="Select employees…"
                                                                                    searchPlaceholder="Search employees..."
                                                                                />
                                                                            </div>
                                                                        )}
                                                                        <div className="flex items-center pt-5">
                                                                            <label className="inline-flex items-center gap-2 cursor-pointer font-semibold text-foreground">
                                                                                <input
                                                                                    type="checkbox"
                                                                                    checked={c.requires_evidence}
                                                                                    onChange={(e) => updateCommitment(originalIndex, { requires_evidence: e.target.checked })}
                                                                                    className="size-4 rounded border-slate-300 text-primary focus:ring-primary"
                                                                                />
                                                                                <span>Requires document / evidence</span>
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
                                            <div className="rounded-xl border border-border bg-slate-50/50 p-3">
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
                    <div className="rounded-2xl border border-border bg-muted/20 p-5 text-xs text-muted-foreground flex items-center gap-3">
                        <Calendar className="size-5 text-muted-foreground shrink-0" />
                        <span>
                            <strong>Note:</strong> Active daily commitments and deliverable progression for existing weekly plans are updated and marked complete directly on the weekly plan detail view.
                        </span>
                    </div>
                )}
            </FormPage>

            <PullFromTasksDialog
                open={pullDialogOpen}
                onClose={() => setPullDialogOpen(false)}
                periodStart={form.data.period_start}
                periodEnd={form.data.period_end}
                tasksTree={tasks_tree || { assigned: [], owned: [], reviewing: [] }}
                onConfirm={handlePullTasksConfirm}
            />
        </AccessShell>
    );
}
