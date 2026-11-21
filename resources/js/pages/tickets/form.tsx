import { FormEvent, useMemo, useState, type ReactNode } from 'react';
import { useForm, usePage } from '@inertiajs/react';
import { AlertTriangle, Calendar, Check, Clock, FileSearch, FileText, FolderKanban, Gauge, Paperclip, ShieldCheck, Tag, UserCheck, Users, X } from 'lucide-react';
import AccessShell from '../../components/access/access-shell';
import FormPage, { FormSection } from '../../components/common/form-page';
import { SearchableSelect } from '../../components/common/searchable-select';
import { Field, inputClass, selectClass, textareaClass } from '../../components/access/ui';
import { humanize } from '../../lib/projects';
import TicketDynamicFields from '../../components/tickets/ticket-dynamic-fields';
import type { TicketCategoryOption, TicketFieldDefinitionOption } from '../../components/tickets/ticket-types';

type TicketData = {
    id: number;
    ticket_type_id: number | null;
    title: string;
    description: string | null;
    severity: string;
    priority: string;
    organizational_unit_id: number | null;
    project_id: number | null;
    task_id: number | null;
    customer_id: number | null;
    owner_user_id: number | null;
    reviewer_user_id: number | null;
    reported_on: string | null;
    target_resolution_on: string | null;
    likelihood: string | null;
    impact: string | null;
    investigation_notes: string | null;
    root_cause: string | null;
    resolution: string | null;
    closure_notes: string | null;
    ticket_category_id?: number | null;
    assignee_ids?: number[];
    field_values?: Record<string, string>;
};

type TypeOption = { id: number; name: string; code: string; kind: string };

type FormProps = {
    ticket: (TicketData & { workflow_area?: 'bpo' | 'project' | 'department' }) | null;
    defaults: { project_id: number | null; task_id: number | null; customer_id?: number | null };
    canCreateBpo?: boolean;
    canCreateRegular?: boolean;
    types: TypeOption[];
    categories?: TicketCategoryOption[];
    fieldDefinitions?: TicketFieldDefinitionOption[];
    units: { id: number; name: string }[];
    projects: { id: number; label: string }[];
    tasks: { id: number; label: string; project_id: number | null }[];
    users: { id: number; label: string }[];
    bpoAssignees?: { id: number; label: string }[];
    regularAssignees?: { id: number; label: string }[];
    customers?: { id: number; label: string }[];
    priorities: string[];
    severities: string[];
    likelihoods: string[];
    impacts: string[];
};

type FormData = {
    ticket_type_id: string;
    /** Which workflow area the form is on; tells the server whether a ticket type is required. */
    workflow_area: 'bpo' | 'project' | 'department';
    title: string;
    description: string;
    severity: string;
    priority: string;
    organizational_unit_id: string;
    project_id: string;
    task_id: string;
    customer_id: string;
    owner_user_id: string;
    reviewer_user_id: string;
    reported_on: string;
    target_resolution_on: string;
    likelihood: string;
    impact: string;
    investigation_notes: string;
    root_cause: string;
    resolution: string;
    closure_notes: string;
    ticket_category_id: string;
    assignee_ids: number[];
    field_values: Record<string, string>;
    attachments: File[];
};

const MAX_ATTACHMENT_BYTES = 5 * 1024 * 1024;

type Tone = { active: string; idle: string; dot: string };

/** Low → critical colour scale shared by severity, priority, likelihood and impact tiles. */
const levelTones: Record<string, Tone> = {
    low: {
        active: 'border-emerald-500 bg-emerald-50/80 text-emerald-800 ring-2 ring-emerald-200',
        idle: 'border-border bg-card text-muted-foreground hover:border-emerald-300 hover:bg-emerald-50/30',
        dot: 'bg-emerald-500',
    },
    medium: {
        active: 'border-blue-500 bg-blue-50/80 text-blue-800 ring-2 ring-blue-200',
        idle: 'border-border bg-card text-muted-foreground hover:border-blue-300 hover:bg-blue-50/30',
        dot: 'bg-blue-500',
    },
    high: {
        active: 'border-amber-500 bg-amber-50/80 text-amber-800 ring-2 ring-amber-200',
        idle: 'border-border bg-card text-muted-foreground hover:border-amber-300 hover:bg-amber-50/30',
        dot: 'bg-amber-500',
    },
    critical: {
        active: 'border-rose-500 bg-rose-50/80 text-rose-800 ring-2 ring-rose-200',
        idle: 'border-border bg-card text-muted-foreground hover:border-rose-300 hover:bg-rose-50/30',
        dot: 'bg-rose-500',
    },
};

const kindTones: Record<string, string> = {
    issue: 'bg-blue-50 text-blue-700',
    risk: 'bg-amber-50 text-amber-700',
    blocker: 'bg-rose-50 text-rose-700',
    request: 'bg-emerald-50 text-emerald-700',
    other: 'bg-slate-100 text-slate-700',
};

const kindDescriptions: Record<string, string> = {
    issue: 'Something is wrong now and needs to be investigated and fixed.',
    risk: 'Something that may go wrong. Assess its likelihood and impact below.',
    blocker: 'Work is stopped. Link the blocked task in Context & Linkage below.',
    request: 'A request for help, a change or information.',
    other: 'Anything that does not fit the other kinds.',
};

function AreaHeader({ icon, children, tone = 'text-muted-foreground', aside }: { icon: ReactNode; children: ReactNode; tone?: string; aside?: ReactNode }) {
    return (
        <div className="flex flex-wrap items-center justify-between gap-2">
            <div className={`flex items-center gap-2 text-xs font-bold uppercase tracking-wider ${tone}`}>
                {icon}
                <span>{children}</span>
            </div>
            {aside}
        </div>
    );
}

function LevelTiles({
    label,
    name,
    options,
    value,
    onChange,
    error,
    required = false,
    hint,
}: {
    label: string;
    name: string;
    options: string[];
    value: string;
    onChange: (value: string) => void;
    error?: string;
    required?: boolean;
    hint?: string;
}) {
    return (
        <div className="space-y-2">
            <p id={`${name}-label`} className="block text-xs font-bold uppercase tracking-wider text-muted-foreground">
                {label} {required && <span className="font-bold text-destructive">*</span>}
            </p>
            <div role="radiogroup" aria-labelledby={`${name}-label`} className={`grid grid-cols-2 gap-2 ${options.length >= 4 ? 'sm:grid-cols-4' : 'sm:grid-cols-3'}`}>
                {options.map((option) => {
                    const tone = levelTones[option] ?? levelTones.medium;
                    const selected = value === option;

                    return (
                        <button
                            key={option}
                            type="button"
                            role="radio"
                            aria-checked={selected}
                            onClick={() => onChange(option)}
                            className={`flex h-10 items-center justify-center gap-1.5 rounded-xl border px-2 text-xs font-semibold transition-all ${selected ? tone.active : tone.idle}`}
                        >
                            <span className={`size-2 rounded-full ${tone.dot}`} />
                            <span>{humanize(option)}</span>
                            {selected && <Check className="size-3.5 stroke-[2.5]" />}
                        </button>
                    );
                })}
            </div>
            {hint && !error && <p className="text-xs text-muted-foreground">{hint}</p>}
            {error && (
                <p role="alert" className="text-sm font-medium text-destructive">
                    {error}
                </p>
            )}
        </div>
    );
}

export default function TicketForm() {
    const {
        ticket,
        defaults,
        canCreateBpo = true,
        canCreateRegular = true,
        types,
        categories = [],
        fieldDefinitions = [],
        units,
        projects,
        tasks,
        users,
        bpoAssignees,
        regularAssignees,
        priorities,
        severities,
        likelihoods,
        impacts,
    } = usePage<FormProps>().props;
    const creating = ticket === null;

    const initialContext: 'bpo' | 'project' | 'department' = ticket?.workflow_area
        ? ticket.workflow_area
        : !canCreateRegular && canCreateBpo
          ? 'bpo'
          : ticket?.project_id || defaults.project_id || ticket?.task_id || defaults.task_id
            ? 'project'
            : ticket?.organizational_unit_id
              ? 'department'
              : canCreateBpo
                ? 'bpo'
                : 'project';
    const [ticketContext, setTicketContext] = useState<'bpo' | 'project' | 'department'>(initialContext);
    const [showAllTypes, setShowAllTypes] = useState(!creating);

    const typesForContext = (ctx: 'bpo' | 'project' | 'department') => {
        if (ctx === 'project') {
            const list = types.filter((t) => ['PROJ_DEFECT', 'BLOCKER', 'RISK', 'CHG_REQ'].includes(t.code || '') || ['risk', 'blocker'].includes(t.kind));
            return list.length > 0 ? list : types;
        }
        if (ctx === 'department') {
            const list = types.filter((t) => ['OPS_ISSUE', 'TECH_PROBLEM', 'PROC_IMP', 'INCIDENT'].includes(t.code || '') || t.kind === 'other');
            return list.length > 0 ? list : types;
        }
        const list = types.filter((t) => ['customer_support', 'CLIENT_ISSUE', 'SVC_REQ', 'TECH_PROBLEM'].includes(t.code || '') || t.kind === 'request');
        return list.length > 0 ? list : types;
    };

    const form = useForm<FormData>({
        ticket_type_id: ticket
            ? String(ticket.ticket_type_id ?? '')
            : initialContext === 'bpo'
              ? ''
              : typesForContext(initialContext)[0]
                ? String(typesForContext(initialContext)[0].id)
                : '',
        workflow_area: initialContext,
        title: ticket?.title ?? '',
        description: ticket?.description ?? '',
        severity: ticket?.severity ?? 'medium',
        priority: ticket?.priority ?? 'medium',
        organizational_unit_id: ticket?.organizational_unit_id ? String(ticket.organizational_unit_id) : '',
        project_id: ticket?.project_id ? String(ticket.project_id) : defaults.project_id ? String(defaults.project_id) : '',
        task_id: ticket?.task_id ? String(ticket.task_id) : defaults.task_id ? String(defaults.task_id) : '',
        customer_id: '',
        owner_user_id: ticket?.owner_user_id ? String(ticket.owner_user_id) : '',
        reviewer_user_id: ticket?.reviewer_user_id ? String(ticket.reviewer_user_id) : '',
        reported_on: ticket?.reported_on ?? '',
        target_resolution_on: ticket?.target_resolution_on ?? '',
        likelihood: ticket?.likelihood ?? '',
        impact: ticket?.impact ?? '',
        investigation_notes: ticket?.investigation_notes ?? '',
        root_cause: ticket?.root_cause ?? '',
        resolution: ticket?.resolution ?? '',
        closure_notes: ticket?.closure_notes ?? '',
        ticket_category_id: ticket?.ticket_category_id ? String(ticket.ticket_category_id) : '',
        assignee_ids: ticket?.assignee_ids ?? [],
        field_values: ticket?.field_values ?? {},
        attachments: [],
    });

    const [fileError, setFileError] = useState<string | null>(null);
    const [assigneeSearch, setAssigneeSearch] = useState('');

    const contextTypes = useMemo(() => {
        if (showAllTypes) return types;
        return typesForContext(ticketContext);
    }, [types, ticketContext, showAllTypes]);

    const selectedType = types.find((t) => String(t.id) === form.data.ticket_type_id);
    const isRisk = selectedType?.kind === 'risk';
    const taskOptions = form.data.project_id
        ? tasks.filter((t) => t.project_id === null || String(t.project_id) === form.data.project_id)
        : tasks;
    const userOptions = users.map((u) => ({ value: String(u.id), label: u.label }));
    const activeAssignees = useMemo(
        () => (ticketContext === 'bpo' ? (bpoAssignees ?? users) : (regularAssignees ?? users)),
        [ticketContext, bpoAssignees, regularAssignees, users],
    );
    const assigneeOptions = useMemo(
        () => activeAssignees.map((u) => ({ value: String(u.id), label: u.label })),
        [activeAssignees],
    );

    const filteredAssignees = useMemo(() => {
        const q = assigneeSearch.trim().toLowerCase();

        return (q ? activeAssignees.filter((u) => u.label.toLowerCase().includes(q)) : activeAssignees).slice(0, 30);
    }, [activeAssignees, assigneeSearch]);

    function filterAssigneesForContext(ctx: 'bpo' | 'project' | 'department') {
        const allowed = new Set((ctx === 'bpo' ? (bpoAssignees ?? users) : (regularAssignees ?? users)).map((u) => u.id));
        const nextOwner = form.data.owner_user_id && allowed.has(Number(form.data.owner_user_id)) ? form.data.owner_user_id : '';
        const nextAssignees = form.data.assignee_ids.filter((id) => allowed.has(id));

        return { owner_user_id: nextOwner, assignee_ids: nextAssignees };
    }

    function toggleAssignee(id: number) {
        const current = form.data.assignee_ids;
        form.setData('assignee_ids', current.includes(id) ? current.filter((u) => u !== id) : [...current, id]);
    }

    function handleFiles(files: FileList | null) {
        if (!files) {
            return;
        }

        setFileError(null);
        const next: File[] = [...form.data.attachments];

        for (const file of Array.from(files)) {
            if (file.size > MAX_ATTACHMENT_BYTES) {
                setFileError(`"${file.name}" exceeds the 5MB maximum file size.`);
                continue;
            }

            next.push(file);
        }

        form.setData('attachments', next);
    }

    // Target resolution may not be before the reported date (create: the chosen date; edit: the stored one).
    const reportedOn = creating ? form.data.reported_on : (ticket.reported_on ?? '');

    const resolutionWindow = useMemo(() => {
        if (!form.data.target_resolution_on) {
            return null;
        }

        const start = reportedOn ? new Date(reportedOn) : new Date(new Date().toDateString());
        const end = new Date(form.data.target_resolution_on);
        const days = Math.round((end.getTime() - start.getTime()) / (1000 * 60 * 60 * 24));

        if (days < 0) {
            return { invalid: true, text: 'Target is before the reported date' };
        }

        return { invalid: false, text: days === 0 ? 'Resolve the same day' : `Resolve within ${days} day${days > 1 ? 's' : ''}` };
    }, [reportedOn, form.data.target_resolution_on]);

    function submit(event: FormEvent<HTMLFormElement>) {
        event.preventDefault();

        // reported_on is create-only; keep it out of update payloads (backend marks it prohibited).
        form.transform((data) => {
            if (creating) {
                return data;
            }

            // Attachments are added on the ticket page after creation.
            const { reported_on: _reportedOn, attachments: _attachments, ...rest } = data;

            return rest;
        });

        if (creating) {
            form.post('/tickets', { forceFormData: true });
        } else {
            form.put(`/tickets/${ticket.id}`);
        }
    }

    const title = creating ? 'New ticket' : `Edit: ${ticket.title}`;

    return (
        <AccessShell title={title} hideHeader>
            <FormPage
                breadcrumbs={[{ label: 'Operations' }, { label: 'Tickets, Issues & Risks', href: '/tickets' }, { label: title }]}
                title={title}
                description="Describe what happened, say how serious it is, link it to the affected work and name who will resolve it."
                onSubmit={submit}
                errors={form.errors}
                cancelHref={creating ? '/tickets' : `/tickets/${ticket.id}`}
                submitLabel={form.processing ? 'Saving...' : creating ? 'Create ticket' : 'Save changes'}
                processing={form.processing}
            >
                {/* 01 · What is it */}
                <FormSection
                    title="01 · Classify & Describe"
                    description="Choose the focus of this ticket, select its category and describe the problem clearly."
                    icon={<span className="font-mono text-xs font-black">01</span>}
                >
                    <div className="space-y-5 rounded-2xl border border-border/80 bg-slate-50/50 p-5">
                        <AreaHeader icon={<Tag className="size-3.5" />} tone="text-primary">
                            Ticket Focus & Classification
                        </AreaHeader>

                        {/* Focus switcher */}
                        {canCreateRegular && (
                        <div className="space-y-1.5">
                            <label className="block text-xs font-bold uppercase tracking-wider text-muted-foreground">
                                Workflow Area
                            </label>
                            <div className={`grid grid-cols-1 gap-2.5 ${canCreateBpo ? 'sm:grid-cols-3' : 'sm:grid-cols-2'}`}>
                                {canCreateBpo && (
                                <button
                                    type="button"
                                    onClick={() => {
                                        setTicketContext('bpo');
                                        form.setData({
                                            ...form.data,
                                            ...filterAssigneesForContext('bpo'),
                                            workflow_area: 'bpo',
                                            ticket_type_id: '',
                                            project_id: '',
                                            task_id: '',
                                            organizational_unit_id: '',
                                        });
                                    }}
                                    className={`flex flex-col items-start rounded-xl border p-3 text-left transition-all ${
                                        ticketContext === 'bpo'
                                            ? 'border-blue-600 bg-blue-50/80 text-blue-950 ring-2 ring-blue-500/20 shadow-xs'
                                            : 'border-border bg-card text-muted-foreground hover:bg-muted/30'
                                    }`}
                                >
                                    <span className="text-xs font-bold text-foreground">BPO & Service Desk</span>
                                    <span className="mt-1 text-[11px] text-muted-foreground leading-snug">
                                        Client program calls, field service dispatches, and maintenance.
                                    </span>
                                </button>
                                )}

                                <button
                                    type="button"
                                    onClick={() => {
                                        setTicketContext('project');
                                        const defaultProjectType = typesForContext('project')[0];
                                        form.setData({
                                            ...form.data,
                                            ...filterAssigneesForContext('project'),
                                            workflow_area: 'project',
                                            ticket_type_id: form.data.ticket_type_id || (defaultProjectType ? String(defaultProjectType.id) : ''),
                                            field_values: {},
                                            organizational_unit_id: '',
                                        });
                                    }}
                                    className={`flex flex-col items-start rounded-xl border p-3 text-left transition-all ${
                                        ticketContext === 'project'
                                            ? 'border-blue-600 bg-blue-50/80 text-blue-950 ring-2 ring-blue-500/20 shadow-xs'
                                            : 'border-border bg-card text-muted-foreground hover:bg-muted/30'
                                    }`}
                                >
                                    <span className="text-xs font-bold text-foreground">Project & Task Delivery</span>
                                    <span className="mt-1 text-[11px] text-muted-foreground leading-snug">
                                        Project blockers, risks, defects, and scope changes.
                                    </span>
                                </button>

                                <button
                                    type="button"
                                    onClick={() => {
                                        setTicketContext('department');
                                        const defaultDeptType = typesForContext('department')[0];
                                        form.setData({
                                            ...form.data,
                                            ...filterAssigneesForContext('department'),
                                            workflow_area: 'department',
                                            ticket_type_id: form.data.ticket_type_id || (defaultDeptType ? String(defaultDeptType.id) : ''),
                                            project_id: '',
                                            task_id: '',
                                            field_values: {},
                                        });
                                    }}
                                    className={`flex flex-col items-start rounded-xl border p-3 text-left transition-all ${
                                        ticketContext === 'department'
                                            ? 'border-blue-600 bg-blue-50/80 text-blue-950 ring-2 ring-blue-500/20 shadow-xs'
                                            : 'border-border bg-card text-muted-foreground hover:bg-muted/30'
                                    }`}
                                >
                                    <span className="text-xs font-bold text-foreground">Internal Operations</span>
                                    <span className="mt-1 text-[11px] text-muted-foreground leading-snug">
                                        Internal operations, IT/facilities, and organizational workflow.
                                    </span>
                                </button>
                            </div>
                        </div>
                        )}

                        {ticketContext !== 'bpo' && (
                            <div className="space-y-1">
                                <Field label="Ticket Type" htmlFor="ticket_type_id" error={form.errors.ticket_type_id} required>
                                    <select id="ticket_type_id" className={selectClass} value={form.data.ticket_type_id} onChange={(e) => form.setData('ticket_type_id', e.target.value)}>
                                        <option value="">Choose a type…</option>
                                        {contextTypes.map((t) => (
                                            <option key={t.id} value={t.id}>
                                                {t.name}
                                            </option>
                                        ))}
                                    </select>
                                </Field>
                                {contextTypes.length < types.length && (
                                    <button
                                        type="button"
                                        onClick={() => setShowAllTypes(true)}
                                        className="text-[11px] font-medium text-blue-600 hover:underline"
                                    >
                                        Show all {types.length} ticket types
                                    </button>
                                )}
                            </div>
                        )}

                        {selectedType && (
                            <div className="flex items-start gap-3 rounded-xl border border-border bg-card px-4 py-3">
                                <span className={`mt-0.5 shrink-0 rounded-md px-2 py-0.5 text-[10px] font-bold uppercase ${kindTones[selectedType.kind] ?? kindTones.other}`}>
                                    {humanize(selectedType.kind)}
                                </span>
                                <p className="text-xs leading-snug text-muted-foreground">{kindDescriptions[selectedType.kind] ?? kindDescriptions.other}</p>
                            </div>
                        )}

                        <Field label="Title" htmlFor="title" error={form.errors.title} required>
                            <input
                                id="title"
                                className={`${inputClass} font-medium`}
                                placeholder="e.g. Refrigerator not cooling or Supplier invoices sync failure"
                                value={form.data.title}
                                onChange={(e) => form.setData('title', e.target.value)}
                            />
                        </Field>

                        <Field label="Description" htmlFor="description" error={form.errors.description} hint="What happened, where, since when, and who is affected.">
                            <textarea
                                id="description"
                                rows={4}
                                className={textareaClass}
                                placeholder="Describe the symptoms, steps to reproduce and the effect on work…"
                                value={form.data.description}
                                onChange={(e) => form.setData('description', e.target.value)}
                            />
                        </Field>

                        <Field
                            label="Category"
                            htmlFor="ticket_category_id"
                            error={form.errors.ticket_category_id}
                            hint={
                                categories.length === 0
                                    ? 'No categories created yet. Add categories under Ticket Categories.'
                                    : 'Optional category defining what the ticket is about.'
                            }
                        >
                            <select
                                id="ticket_category_id"
                                className={selectClass}
                                value={form.data.ticket_category_id}
                                onChange={(e) => form.setData('ticket_category_id', e.target.value)}
                            >
                                <option value="">No category</option>
                                {categories.map((cat) => (
                                    <option key={cat.id} value={cat.id}>
                                        {cat.name}
                                    </option>
                                ))}
                            </select>
                        </Field>

                        {(ticketContext === 'bpo' || Object.keys(form.data.field_values).length > 0) && (
                            <TicketDynamicFields
                                definitions={fieldDefinitions}
                                values={form.data.field_values}
                                onChange={(defId, val) =>
                                    form.setData('field_values', {
                                        ...form.data.field_values,
                                        [String(defId)]: val,
                                    })
                                }
                                errors={form.errors as Record<string, string>}
                            />
                        )}

                        {creating && (
                            <div className="space-y-2">
                                <label className="block text-xs font-semibold text-foreground">Attachments (max 5MB per file)</label>
                                <label className="inline-flex cursor-pointer items-center gap-2 rounded-lg border border-dashed border-border bg-muted/30 px-3 py-2 text-xs font-medium text-foreground hover:bg-muted/50">
                                    <Paperclip className="size-3.5" />
                                    <span>Choose files</span>
                                    <input type="file" multiple className="hidden" onChange={(e) => handleFiles(e.target.files)} />
                                </label>
                                {fileError && <p className="text-xs text-red-600">{fileError}</p>}
                                {form.errors.attachments && <p className="text-xs text-red-600">{form.errors.attachments}</p>}
                                {form.data.attachments.length > 0 && (
                                    <ul className="space-y-1">
                                        {form.data.attachments.map((file, idx) => (
                                            <li key={`${file.name}-${idx}`} className="flex items-center justify-between rounded-md border border-border bg-card px-2.5 py-1 text-xs">
                                                <span className="truncate">{file.name}</span>
                                                <button
                                                    type="button"
                                                    onClick={() => form.setData('attachments', form.data.attachments.filter((_, i) => i !== idx))}
                                                    className="ml-2 text-muted-foreground hover:text-foreground"
                                                >
                                                    <X className="size-3.5" />
                                                </button>
                                            </li>
                                        ))}
                                    </ul>
                                )}
                            </div>
                        )}
                    </div>
                </FormSection>

                {/* 02 · How serious */}
                <FormSection
                    title="02 · Severity & Priority"
                    description="Severity is how bad the effect is; priority is how soon it must be handled and sets the response and resolution deadlines."
                    icon={<span className="font-mono text-xs font-black">02</span>}
                >
                    <div className="space-y-6">
                        <div className="space-y-5 rounded-2xl border border-border bg-card p-5">
                            <AreaHeader icon={<Gauge className="size-3.5" />}>Urgency Assessment</AreaHeader>
                            <LevelTiles
                                label="Severity"
                                name="severity"
                                options={severities}
                                value={form.data.severity}
                                onChange={(value) => form.setData('severity', value)}
                                error={form.errors.severity}
                                required
                                hint="How badly the problem affects people or work."
                            />
                            <LevelTiles
                                label="Priority"
                                name="priority"
                                options={priorities}
                                value={form.data.priority}
                                onChange={(value) => form.setData('priority', value)}
                                error={form.errors.priority}
                                required
                                hint="How soon it should be handled. Sets the response and resolution deadlines."
                            />
                        </div>

                        {isRisk && (
                            <div className="space-y-5 rounded-2xl border border-amber-200/80 bg-amber-50/40 p-5">
                                <AreaHeader icon={<AlertTriangle className="size-3.5" />} tone="text-amber-900">
                                    Risk Assessment
                                </AreaHeader>
                                <LevelTiles
                                    label="Likelihood"
                                    name="likelihood"
                                    options={likelihoods}
                                    value={form.data.likelihood}
                                    onChange={(value) => form.setData('likelihood', value)}
                                    error={form.errors.likelihood}
                                    required
                                    hint="How likely it is that this risk happens."
                                />
                                <LevelTiles
                                    label="Impact"
                                    name="impact"
                                    options={impacts}
                                    value={form.data.impact}
                                    onChange={(value) => form.setData('impact', value)}
                                    error={form.errors.impact}
                                    required
                                    hint="How much damage it would cause if it happens."
                                />
                            </div>
                        )}
                    </div>
                </FormSection>

                {/* 03 · Where does it belong (shown for Project or Department context) */}
                {ticketContext !== 'bpo' && (
                    <FormSection
                        title="03 · Context & Linkage"
                        description="Link the ticket to the affected project, task or internal department."
                        icon={<span className="font-mono text-xs font-black">03</span>}
                    >
                        <div className="space-y-4 rounded-2xl border border-border/80 bg-card p-5">
                            <AreaHeader icon={<FolderKanban className="size-3.5" />}>Affected Work</AreaHeader>
                            <div className="grid gap-4 sm:grid-cols-2">
                                {ticketContext === 'department' && (
                                    <Field label="Department / Unit" htmlFor="organizational_unit_id" error={form.errors.organizational_unit_id} hint="The unit responsible for or affected by this ticket.">
                                        <select id="organizational_unit_id" className={selectClass} value={form.data.organizational_unit_id} onChange={(e) => form.setData('organizational_unit_id', e.target.value)}>
                                            <option value="">No unit</option>
                                            {units.map((u) => (
                                                <option key={u.id} value={u.id}>
                                                    {u.name}
                                                </option>
                                            ))}
                                        </select>
                                    </Field>
                                )}

                                {ticketContext === 'project' && (
                                    <>
                                        <Field label="Project" htmlFor="project_id" error={form.errors.project_id} hint="Changing the project clears the related task.">
                                            <select
                                                id="project_id"
                                                className={selectClass}
                                                value={form.data.project_id}
                                                onChange={(e) => {
                                                    form.setData('project_id', e.target.value);
                                                    form.setData('task_id', '');
                                                }}
                                            >
                                                <option value="">No project</option>
                                                {projects.map((p) => (
                                                    <option key={p.id} value={p.id}>
                                                        {p.label}
                                                    </option>
                                                ))}
                                            </select>
                                        </Field>

                                        <Field
                                            label="Related Task"
                                            htmlFor="task_id"
                                            error={form.errors.task_id}
                                            hint={selectedType?.kind === 'blocker' ? 'The linked task is moved to Blocked while this ticket is open, when its workflow allows it.' : 'Only tasks of the selected project are listed.'}
                                        >
                                            <select id="task_id" className={selectClass} value={form.data.task_id} onChange={(e) => form.setData('task_id', e.target.value)}>
                                                <option value="">No task</option>
                                                {taskOptions.map((t) => (
                                                    <option key={t.id} value={t.id}>
                                                        {t.label}
                                                    </option>
                                                ))}
                                            </select>
                                        </Field>
                                    </>
                                )}
                            </div>
                        </div>
                    </FormSection>
                )}

                {/* 04 · Who and by when */}
                <FormSection
                    title="04 · Assignment & Timeline"
                    description="Name who resolves the ticket, who checks the fix, and when it should be resolved."
                    icon={<span className="font-mono text-xs font-black">04</span>}
                >
                    <div className="space-y-6">
                        <div className="grid gap-4 sm:grid-cols-2">
                            <div className="space-y-3 rounded-2xl border border-border bg-card p-4">
                                <div className="flex items-center justify-between">
                                    <div className="flex items-center gap-2">
                                        <UserCheck className="size-4 text-emerald-600" />
                                        <span className="text-sm font-bold text-foreground">Ticket Assignee</span>
                                    </div>
                                    <span className="rounded-md bg-emerald-50 px-2 py-0.5 text-[10px] font-bold uppercase text-emerald-700">Resolver</span>
                                </div>
                                <p className="text-xs leading-snug text-muted-foreground">Responsible for investigating and resolving the ticket.</p>
                                <Field label="Select Assignee" htmlFor="owner_user_id" error={form.errors.owner_user_id}>
                                    <SearchableSelect
                                        id="owner_user_id"
                                        options={assigneeOptions}
                                        value={form.data.owner_user_id}
                                        onChange={(val) => form.setData('owner_user_id', val)}
                                        placeholder="Unassigned (can be assigned later)"
                                        searchPlaceholder="Search people…"
                                        clearable
                                        hasError={Boolean(form.errors.owner_user_id)}
                                    />
                                </Field>
                            </div>

                            <div className="space-y-3 rounded-2xl border border-border bg-card p-4">
                                <div className="flex items-center justify-between">
                                    <div className="flex items-center gap-2">
                                        <ShieldCheck className="size-4 text-purple-600" />
                                        <span className="text-sm font-bold text-foreground">Reviewer</span>
                                    </div>
                                    <span className="rounded-md bg-purple-50 px-2 py-0.5 text-[10px] font-bold uppercase text-purple-700">Quality Gate</span>
                                </div>
                                <p className="text-xs leading-snug text-muted-foreground">Confirms the fix before the ticket is closed.</p>
                                <Field label="Select Reviewer" htmlFor="reviewer_user_id" error={form.errors.reviewer_user_id}>
                                    <SearchableSelect
                                        id="reviewer_user_id"
                                        options={userOptions}
                                        value={form.data.reviewer_user_id}
                                        onChange={(val) => form.setData('reviewer_user_id', val)}
                                        placeholder="No reviewer"
                                        searchPlaceholder="Search people…"
                                        clearable
                                        hasError={Boolean(form.errors.reviewer_user_id)}
                                    />
                                </Field>
                            </div>
                        </div>

                        <div className="space-y-3 rounded-2xl border border-border bg-card p-4">
                            <div className="flex flex-wrap items-center justify-between gap-2">
                                <div className="flex items-center gap-2">
                                    <Users className="size-4 text-sky-600" />
                                    <span className="text-sm font-bold text-foreground">Additional Assignees ({form.data.assignee_ids.length} selected)</span>
                                </div>
                                <input
                                    type="text"
                                    value={assigneeSearch}
                                    onChange={(e) => setAssigneeSearch(e.target.value)}
                                    placeholder="Filter people…"
                                    className="h-8 w-48 rounded-md border border-input bg-background px-2.5 text-xs"
                                />
                            </div>
                            <p className="text-xs leading-snug text-muted-foreground">Everyone selected can see and work on the ticket. The first one becomes the primary assignee when no ticket assignee is chosen.</p>
                            <div className="flex max-h-28 flex-wrap gap-1.5 overflow-y-auto">
                                {filteredAssignees.map((u) => {
                                    const selected = form.data.assignee_ids.includes(u.id);

                                    return (
                                        <button
                                            key={u.id}
                                            type="button"
                                            onClick={() => toggleAssignee(u.id)}
                                            className={`rounded-md border px-2 py-1 text-xs transition-colors ${
                                                selected ? 'border-primary bg-primary/10 font-semibold text-primary' : 'border-border bg-card text-muted-foreground hover:bg-muted'
                                            }`}
                                        >
                                            {u.label}
                                        </button>
                                    );
                                })}
                            </div>
                            {form.errors.assignee_ids && <p className="text-xs text-red-600">{form.errors.assignee_ids}</p>}
                        </div>

                        <div className="space-y-4 rounded-2xl border border-blue-200/60 bg-blue-50/30 p-5">
                            <AreaHeader
                                icon={<Calendar className="size-3.5" />}
                                tone="text-blue-900"
                                aside={
                                    resolutionWindow && (
                                        <span
                                            className={`inline-flex items-center gap-1.5 rounded-full px-3 py-1 text-xs font-bold ${resolutionWindow.invalid ? 'bg-rose-100 text-rose-800' : 'bg-blue-100 text-blue-800'
                                                }`}
                                        >
                                            <Clock className="size-3.5" />
                                            <span>{resolutionWindow.text}</span>
                                        </span>
                                    )
                                }
                            >
                                Timeline
                            </AreaHeader>
                            <div className="grid gap-4 sm:grid-cols-2">
                                {creating ? (
                                    <Field label="Reported On" htmlFor="reported_on" error={form.errors.reported_on} hint="Leave empty to use today.">
                                        <input id="reported_on" type="date" className={inputClass} value={form.data.reported_on} onChange={(e) => form.setData('reported_on', e.target.value)} />
                                    </Field>
                                ) : (
                                    <Field label="Reported On" htmlFor="reported_on" hint="Set when the ticket was created and cannot be changed.">
                                        <input id="reported_on" type="date" className={`${inputClass} cursor-not-allowed bg-muted text-muted-foreground`} value={ticket.reported_on ?? ''} readOnly />
                                    </Field>
                                )}
                                <Field label="Target Resolution" htmlFor="target_resolution_on" error={form.errors.target_resolution_on} hint="Must be on or after the reported date.">
                                    <input
                                        id="target_resolution_on"
                                        type="date"
                                        min={reportedOn || undefined}
                                        className={inputClass}
                                        value={form.data.target_resolution_on}
                                        onChange={(e) => form.setData('target_resolution_on', e.target.value)}
                                    />
                                </Field>
                            </div>
                        </div>
                    </div>
                </FormSection>

                {/* 05 · Investigation (edit only) */}
                {!creating && (
                    <FormSection
                        title="05 · Investigation & Resolution"
                        description="Record what was found, why it happened and how it was fixed. These notes stay on the ticket history."
                        icon={<span className="font-mono text-xs font-black">05</span>}
                    >
                        <div className="space-y-6">
                            <div className="space-y-4 rounded-2xl border border-border/80 bg-slate-50/50 p-5">
                                <AreaHeader icon={<FileSearch className="size-3.5" />}>Findings</AreaHeader>
                                <Field label="Investigation Notes" htmlFor="investigation_notes" error={form.errors.investigation_notes} hint="What was checked and what was found.">
                                    <textarea
                                        id="investigation_notes"
                                        rows={4}
                                        className={textareaClass}
                                        value={form.data.investigation_notes}
                                        onChange={(e) => form.setData('investigation_notes', e.target.value)}
                                    />
                                </Field>
                                <Field label="Root Cause" htmlFor="root_cause" error={form.errors.root_cause} hint="The underlying reason, not just the symptom.">
                                    <textarea id="root_cause" rows={3} className={textareaClass} value={form.data.root_cause} onChange={(e) => form.setData('root_cause', e.target.value)} />
                                </Field>
                            </div>

                            <div className="space-y-4 rounded-2xl border border-emerald-200/80 bg-emerald-50/30 p-5">
                                <AreaHeader icon={<FileText className="size-3.5" />} tone="text-emerald-900">
                                    Resolution & Closure
                                </AreaHeader>
                                <Field label="Resolution" htmlFor="resolution" error={form.errors.resolution} hint="What was done to fix the problem.">
                                    <textarea id="resolution" rows={3} className={textareaClass} value={form.data.resolution} onChange={(e) => form.setData('resolution', e.target.value)} />
                                </Field>
                                <Field label="Closure Notes" htmlFor="closure_notes" error={form.errors.closure_notes} hint="Anything the reviewer or future readers should know.">
                                    <textarea id="closure_notes" rows={3} className={textareaClass} value={form.data.closure_notes} onChange={(e) => form.setData('closure_notes', e.target.value)} />
                                </Field>
                            </div>
                        </div>
                    </FormSection>
                )}
            </FormPage>
        </AccessShell>
    );
}
