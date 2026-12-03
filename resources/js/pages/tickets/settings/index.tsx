import { router, useForm, usePage } from '@inertiajs/react';
import { FormEvent, useState } from 'react';
import AccessShell from '../../../components/access/access-shell';
import { Badge, Card, Field, inputClass, primaryButton } from '../../../components/access/ui';
import ModuleSubnav from '../../../components/common/module-subnav';
import { Tabs, TabsContent, TabsList, TabsTrigger } from '../../../components/shadcn/tabs';
import { humanize } from '../../../lib/projects';

type CategoryRow = {
    id: number;
    code: string;
    name: string;
    color: string | null;
    sort_order: number;
    is_active: boolean;
};

type FieldRow = {
    id: number;
    key: string;
    name: string;
    field_type: string;
    placeholder: string | null;
    options: string[];
    is_required: boolean;
    is_filterable: boolean;
    show_in_table: boolean;
    is_active: boolean;
    sort_order: number;
};

type SlaPolicyRow = {
    id: number;
    name: string;
    ticket_category_id: number | null;
    category_name: string | null;
    priority: string;
    response_hours: number;
    resolution_hours: number;
    is_24_7?: boolean;
    is_active: boolean;
};

type EscalationRuleRow = {
    id: number;
    name: string;
    trigger_type: string;
    delay_minutes: number;
    ticket_category_id: number | null;
    category_name: string | null;
    priority: string | null;
    severity: string | null;
    notify_target: string;
    notify_user_id: number | null;
    notify_user_name: string | null;
    is_active: boolean;
};

type PageProps = {
    categories: CategoryRow[];
    fields: FieldRow[];
    slaPolicies: SlaPolicyRow[];
    escalationRules: EscalationRuleRow[];
    priorities: string[];
    severities: string[];
    users: { id: number; label: string }[];
};

export default function TicketSettingsIndex() {
    const { categories, fields, slaPolicies, escalationRules, priorities, severities, users } =
        usePage<PageProps>().props;
    const [tab, setTab] = useState('categories');

    const catForm = useForm({
        code: '',
        name: '',
        color: 'blue',
        sort_order: '0',
    });

    const [fieldOptionsText, setFieldOptionsText] = useState('');

    const fieldForm = useForm<{
        key: string;
        name: string;
        field_type: string;
        placeholder: string;
        options: string[];
        is_required: boolean;
        is_filterable: boolean;
        show_in_table: boolean;
        sort_order: string;
    }>({
        key: '',
        name: '',
        field_type: 'text',
        placeholder: '',
        options: [],
        is_required: false,
        is_filterable: false,
        show_in_table: false,
        sort_order: '0',
    });

    const slaForm = useForm({
        name: '',
        ticket_category_id: '',
        priority: priorities[0] ?? 'medium',
        response_hours: '4',
        resolution_hours: '24',
        is_24_7: true,
    });

    const escForm = useForm({
        name: '',
        trigger_type: 'critical_created',
        delay_minutes: '0',
        ticket_category_id: '',
        priority: '',
        severity: '',
        notify_target: 'owner',
        notify_user_id: '',
    });

    function submitCategory(e: FormEvent) {
        e.preventDefault();
        catForm.post('/tickets/settings/categories', {
            preserveScroll: true,
            onSuccess: () => catForm.reset('code', 'name'),
        });
    }

    function submitField(e: FormEvent) {
        e.preventDefault();
        fieldForm.post('/tickets/settings/fields', {
            preserveScroll: true,
            onSuccess: () => {
                fieldForm.reset('key', 'name', 'placeholder', 'options', 'sort_order');
                setFieldOptionsText('');
            },
        });
    }

    function submitSla(e: FormEvent) {
        e.preventDefault();
        slaForm.post('/tickets/settings/sla-policies', {
            preserveScroll: true,
            onSuccess: () => slaForm.reset('name'),
        });
    }

    function submitEscalation(e: FormEvent) {
        e.preventDefault();
        escForm.post('/tickets/settings/escalation-rules', {
            preserveScroll: true,
            onSuccess: () => escForm.reset('name'),
        });
    }

    return (
        <AccessShell
            variant="hero"
            title="Ticket Engine Settings"
            description="Configure dynamic categories, category-driven fields, SLA policies, and escalation rules."
        >
            <ModuleSubnav module="tickets" />

            <Tabs value={tab} onValueChange={setTab} className="space-y-4">
                <TabsList>
                    <TabsTrigger value="categories">Categories ({categories.length})</TabsTrigger>
                    <TabsTrigger value="fields">Dynamic Fields ({fields.length})</TabsTrigger>
                    <TabsTrigger value="sla">SLA Policies ({slaPolicies.length})</TabsTrigger>
                    <TabsTrigger value="escalations">Escalation Rules ({escalationRules.length})</TabsTrigger>
                </TabsList>

                {/* Categories Tab */}
                <TabsContent value="categories" className="space-y-4">
                    <Card title="Add Category">
                        <form onSubmit={submitCategory} className="grid grid-cols-1 items-end gap-3 sm:grid-cols-4">
                            <Field label="Category Name" error={catForm.errors.name}>
                                <input
                                    type="text"
                                    required
                                    placeholder="Category Name"
                                    value={catForm.data.name}
                                    onChange={(e) => catForm.setData('name', e.target.value)}
                                    className={inputClass}
                                />
                            </Field>
                            <Field label="Code (optional)" error={catForm.errors.code}>
                                <input
                                    type="text"
                                    placeholder="Auto-generated if blank"
                                    value={catForm.data.code}
                                    onChange={(e) => catForm.setData('code', e.target.value)}
                                    className={inputClass}
                                />
                            </Field>
                            <Field label="Color" error={catForm.errors.color}>
                                <select
                                    value={catForm.data.color}
                                    onChange={(e) => catForm.setData('color', e.target.value)}
                                    className={inputClass}
                                >
                                    <option value="slate">Slate</option>
                                    <option value="blue">Blue</option>
                                    <option value="emerald">Emerald</option>
                                    <option value="amber">Amber</option>
                                    <option value="orange">Orange</option>
                                    <option value="red">Red</option>
                                    <option value="indigo">Indigo</option>
                                </select>
                            </Field>
                            <div className="flex items-end gap-2">
                                <Field label="Position" error={catForm.errors.sort_order}>
                                    <input
                                        type="number"
                                        min={0}
                                        value={catForm.data.sort_order}
                                        onChange={(e) => catForm.setData('sort_order', e.target.value)}
                                        className={inputClass}
                                    />
                                </Field>
                                <button type="submit" disabled={catForm.processing} className={primaryButton}>
                                    Add Category
                                </button>
                            </div>
                        </form>
                    </Card>

                    <Card title="Configured Categories">
                        <div className="divide-y divide-border">
                            {categories.map((c) => (
                                <div key={c.id} className="flex flex-wrap items-center justify-between gap-2 py-2.5 text-sm">
                                    <div className="flex items-center gap-2">
                                        <span className="font-mono text-xs text-muted-foreground">{c.code}</span>
                                        <span className="font-semibold text-foreground">{c.name}</span>
                                        {!c.is_active && <Badge tone="red">Inactive</Badge>}
                                    </div>
                                    <button
                                        type="button"
                                        onClick={() =>
                                            router.put(
                                                `/tickets/settings/categories/${c.id}`,
                                                {
                                                    name: c.name,
                                                    color: c.color ?? 'slate',
                                                    sort_order: c.sort_order,
                                                    is_active: !c.is_active,
                                                },
                                                { preserveScroll: true },
                                            )
                                        }
                                        className="rounded-md border border-border px-2.5 py-1 text-xs font-medium hover:bg-muted"
                                    >
                                        {c.is_active ? 'Deactivate' : 'Activate'}
                                    </button>
                                </div>
                            ))}
                        </div>
                    </Card>
                </TabsContent>

                {/* Dynamic Fields Tab */}
                <TabsContent value="fields" className="space-y-4">
                    <Card title="Add Dynamic Field">
                        <form onSubmit={submitField} className="space-y-3">
                            <div className="grid grid-cols-1 gap-3 sm:grid-cols-5">
                                <Field label="Field Key" error={fieldForm.errors.key}>
                                    <input
                                        type="text"
                                        required
                                        placeholder="key (snake_case)"
                                        value={fieldForm.data.key}
                                        onChange={(e) => fieldForm.setData('key', e.target.value)}
                                        className={inputClass}
                                    />
                                </Field>
                                <Field label="Field Label" error={fieldForm.errors.name}>
                                    <input
                                        type="text"
                                        required
                                        placeholder="Field Label"
                                        value={fieldForm.data.name}
                                        onChange={(e) => fieldForm.setData('name', e.target.value)}
                                        className={inputClass}
                                    />
                                </Field>
                                <Field label="Field Type" error={fieldForm.errors.field_type}>
                                    <select
                                        value={fieldForm.data.field_type}
                                        onChange={(e) => fieldForm.setData('field_type', e.target.value)}
                                        className={inputClass}
                                    >
                                        <option value="text">Text</option>
                                        <option value="textarea">Textarea</option>
                                        <option value="number">Number</option>
                                        <option value="date">Date</option>
                                        <option value="phone">Phone</option>
                                        <option value="email">Email</option>
                                        <option value="boolean">Checkbox</option>
                                        <option value="select">Select</option>
                                    </select>
                                </Field>
                                <Field label="Placeholder" error={fieldForm.errors.placeholder}>
                                    <input
                                        type="text"
                                        placeholder="Placeholder"
                                        value={fieldForm.data.placeholder}
                                        onChange={(e) => fieldForm.setData('placeholder', e.target.value)}
                                        className={inputClass}
                                    />
                                </Field>
                                <Field label="Sort Order" error={fieldForm.errors.sort_order}>
                                    <input
                                        type="number"
                                        min={0}
                                        value={fieldForm.data.sort_order}
                                        onChange={(e) => fieldForm.setData('sort_order', e.target.value)}
                                        className={inputClass}
                                    />
                                </Field>
                            </div>
                            {fieldForm.data.field_type === 'select' && (
                                <Field
                                    label="Select Options (comma-separated)"
                                    error={fieldForm.errors.options}
                                >
                                    <textarea
                                        rows={2}
                                        placeholder="Option A, Option B, Option C"
                                        value={fieldOptionsText}
                                        onChange={(e) => {
                                            const raw = e.target.value;
                                            setFieldOptionsText(raw);
                                            fieldForm.setData(
                                                'options',
                                                raw
                                                    .split(',')
                                                    .map((item) => item.trim())
                                                    .filter(Boolean),
                                            );
                                        }}
                                        className={inputClass}
                                    />
                                </Field>
                            )}
                            <div className="flex flex-wrap items-center gap-4 text-xs">
                                <label className="inline-flex items-center gap-1.5">
                                    <input
                                        type="checkbox"
                                        checked={fieldForm.data.is_required}
                                        onChange={(e) => fieldForm.setData('is_required', e.target.checked)}
                                    />
                                    Required
                                </label>
                                <label className="inline-flex items-center gap-1.5">
                                    <input
                                        type="checkbox"
                                        checked={fieldForm.data.is_filterable}
                                        onChange={(e) => fieldForm.setData('is_filterable', e.target.checked)}
                                    />
                                    Filterable in Table
                                </label>
                                <label className="inline-flex items-center gap-1.5">
                                    <input
                                        type="checkbox"
                                        checked={fieldForm.data.show_in_table}
                                        onChange={(e) => fieldForm.setData('show_in_table', e.target.checked)}
                                    />
                                    Show in Table
                                </label>
                            </div>
                            <button type="submit" disabled={fieldForm.processing} className={primaryButton}>
                                Add Dynamic Field
                            </button>
                        </form>
                    </Card>

                    <Card title="Configured Dynamic Fields">
                        <div className="divide-y divide-border">
                            {fields.map((f) => (
                                <div key={f.id} className="flex flex-wrap items-center justify-between gap-2 py-2.5 text-sm">
                                    <div>
                                        <span className="font-semibold text-foreground">{f.name}</span>{' '}
                                        <span className="font-mono text-xs text-muted-foreground">({f.key})</span>{' '}
                                        <Badge tone="slate">{f.field_type}</Badge>{' '}
                                        {f.is_filterable && <Badge tone="blue">Filterable</Badge>}{' '}
                                        {f.is_required && <Badge tone="amber">Required</Badge>}
                                    </div>
                                    <button
                                        type="button"
                                        onClick={() =>
                                            router.put(
                                                `/tickets/settings/fields/${f.id}`,
                                                {
                                                    name: f.name,
                                                    field_type: f.field_type,
                                                    placeholder: f.placeholder,
                                                    is_required: f.is_required,
                                                    is_filterable: f.is_filterable,
                                                    show_in_table: f.show_in_table,
                                                    is_active: !f.is_active,
                                                },
                                                { preserveScroll: true },
                                            )
                                        }
                                        className="rounded-md border border-border px-2.5 py-1 text-xs font-medium hover:bg-muted"
                                    >
                                        {f.is_active ? 'Deactivate' : 'Activate'}
                                    </button>
                                </div>
                            ))}
                        </div>
                    </Card>
                </TabsContent>

                {/* SLA Policies Tab */}
                <TabsContent value="sla" className="space-y-4">
                    <Card title="Add SLA Policy">
                        <form onSubmit={submitSla} className="grid grid-cols-1 items-end gap-3 sm:grid-cols-6">
                            <div className="sm:col-span-2">
                                <Field label="Policy Name" error={slaForm.errors.name}>
                                    <input
                                        type="text"
                                        required
                                        placeholder="Policy Name"
                                        value={slaForm.data.name}
                                        onChange={(e) => slaForm.setData('name', e.target.value)}
                                        className={inputClass}
                                    />
                                </Field>
                            </div>
                            <Field label="Category" error={slaForm.errors.ticket_category_id}>
                                <select
                                    value={slaForm.data.ticket_category_id}
                                    onChange={(e) => slaForm.setData('ticket_category_id', e.target.value)}
                                    className={inputClass}
                                >
                                    <option value="">All Categories (Default)</option>
                                    {categories.map((c) => (
                                        <option key={c.id} value={String(c.id)}>
                                            {c.name}
                                        </option>
                                    ))}
                                </select>
                            </Field>
                            <Field label="Priority" error={slaForm.errors.priority}>
                                <select
                                    value={slaForm.data.priority}
                                    onChange={(e) => slaForm.setData('priority', e.target.value)}
                                    className={inputClass}
                                >
                                    {priorities.map((p) => (
                                        <option key={p} value={p}>
                                            {humanize(p)}
                                        </option>
                                    ))}
                                </select>
                            </Field>
                            <Field label="Response (h)" error={slaForm.errors.response_hours}>
                                <input
                                    type="number"
                                    min={1}
                                    required
                                    placeholder="Response (h)"
                                    value={slaForm.data.response_hours}
                                    onChange={(e) => slaForm.setData('response_hours', e.target.value)}
                                    className={inputClass}
                                />
                            </Field>
                            <div className="flex items-end gap-2">
                                <Field label="Resolve (h)" error={slaForm.errors.resolution_hours}>
                                    <input
                                        type="number"
                                        min={1}
                                        required
                                        placeholder="Resolve (h)"
                                        value={slaForm.data.resolution_hours}
                                        onChange={(e) => slaForm.setData('resolution_hours', e.target.value)}
                                        className={inputClass}
                                    />
                                </Field>
                                <button type="submit" disabled={slaForm.processing} className={primaryButton}>
                                    Add
                                </button>
                            </div>
                            <label className="inline-flex items-center gap-2 text-xs font-medium text-foreground sm:col-span-6">
                                <input
                                    type="checkbox"
                                    checked={slaForm.data.is_24_7}
                                    onChange={(e) => slaForm.setData('is_24_7', e.target.checked)}
                                />
                                <span>24/7 Calendar (uncheck to calculate deadlines using configured business hours)</span>
                            </label>
                        </form>
                    </Card>

                    <Card title="Configured SLA Policies">
                        <div className="divide-y divide-border">
                            {slaPolicies.map((p) => (
                                <div key={p.id} className="flex flex-wrap items-center justify-between gap-2 py-2.5 text-sm">
                                    <div className="flex flex-wrap items-center gap-2">
                                        <span className="font-semibold text-foreground">{p.name}</span>
                                        <Badge tone="blue">{p.category_name ?? 'All Categories'}</Badge>
                                        <Badge tone="amber">{humanize(p.priority)}</Badge>
                                        <Badge tone={p.is_24_7 === false ? 'teal' : 'slate'}>
                                            {p.is_24_7 === false ? 'Business Hours' : '24/7'}
                                        </Badge>
                                        <span className="text-xs text-muted-foreground">
                                            Response: {p.response_hours}h · Resolution: {p.resolution_hours}h
                                        </span>
                                    </div>
                                    <button
                                        type="button"
                                        onClick={() =>
                                            router.put(
                                                `/tickets/settings/sla-policies/${p.id}`,
                                                {
                                                    name: p.name,
                                                    ticket_category_id: p.ticket_category_id,
                                                    priority: p.priority,
                                                    response_hours: p.response_hours,
                                                    resolution_hours: p.resolution_hours,
                                                    is_active: !p.is_active,
                                                },
                                                { preserveScroll: true },
                                            )
                                        }
                                        className="rounded-md border border-border px-2.5 py-1 text-xs font-medium hover:bg-muted"
                                    >
                                        {p.is_active ? 'Deactivate' : 'Activate'}
                                    </button>
                                </div>
                            ))}
                        </div>
                    </Card>
                </TabsContent>

                {/* Escalation Rules Tab */}
                <TabsContent value="escalations" className="space-y-4">
                    <Card title="Add Escalation Rule">
                        <form onSubmit={submitEscalation} className="grid grid-cols-1 items-end gap-3 sm:grid-cols-3">
                            <Field label="Rule Name" error={escForm.errors.name}>
                                <input
                                    type="text"
                                    required
                                    placeholder="Rule Name"
                                    value={escForm.data.name}
                                    onChange={(e) => escForm.setData('name', e.target.value)}
                                    className={inputClass}
                                />
                            </Field>
                            <Field label="Trigger" error={escForm.errors.trigger_type}>
                                <select
                                    value={escForm.data.trigger_type}
                                    onChange={(e) => escForm.setData('trigger_type', e.target.value)}
                                    className={inputClass}
                                >
                                    <option value="critical_created">Trigger: Critical Ticket Created</option>
                                    <option value="response_overdue">Trigger: Response Overdue</option>
                                    <option value="resolution_overdue">Trigger: Resolution Overdue</option>
                                </select>
                            </Field>
                            <Field label="Delay (minutes)" error={escForm.errors.delay_minutes}>
                                <input
                                    type="number"
                                    min={0}
                                    placeholder="Delay minutes (0 = immediate)"
                                    value={escForm.data.delay_minutes}
                                    onChange={(e) => escForm.setData('delay_minutes', e.target.value)}
                                    className={inputClass}
                                />
                            </Field>
                            <Field label="Category" error={escForm.errors.ticket_category_id}>
                                <select
                                    value={escForm.data.ticket_category_id}
                                    onChange={(e) => escForm.setData('ticket_category_id', e.target.value)}
                                    className={inputClass}
                                >
                                    <option value="">Category: Any</option>
                                    {categories.map((c) => (
                                        <option key={c.id} value={String(c.id)}>
                                            {c.name}
                                        </option>
                                    ))}
                                </select>
                            </Field>
                            <Field label="Priority" error={escForm.errors.priority}>
                                <select
                                    value={escForm.data.priority}
                                    onChange={(e) => escForm.setData('priority', e.target.value)}
                                    className={inputClass}
                                >
                                    <option value="">Priority: Any</option>
                                    {priorities.map((p) => (
                                        <option key={p} value={p}>
                                            {humanize(p)}
                                        </option>
                                    ))}
                                </select>
                            </Field>
                            <Field label="Severity" error={escForm.errors.severity}>
                                <select
                                    value={escForm.data.severity}
                                    onChange={(e) => escForm.setData('severity', e.target.value)}
                                    className={inputClass}
                                >
                                    <option value="">Severity: Any</option>
                                    {severities.map((s) => (
                                        <option key={s} value={s}>
                                            {humanize(s)}
                                        </option>
                                    ))}
                                </select>
                            </Field>
                            <Field label="Notify Target" error={escForm.errors.notify_target}>
                                <select
                                    value={escForm.data.notify_target}
                                    onChange={(e) => escForm.setData('notify_target', e.target.value)}
                                    className={inputClass}
                                >
                                    <option value="owner">Notify: Ticket Assignee</option>
                                    <option value="reviewer">Notify: Reviewer</option>
                                    <option value="assignees">Notify: All Assignees</option>
                                    <option value="unit_lead">Notify: Lead of the ticket's unit</option>
                                    <option value="specific_user">Notify: Specific User</option>
                                </select>
                            </Field>
                            {escForm.data.notify_target === 'specific_user' && (
                                <Field label="Specific User" error={escForm.errors.notify_user_id}>
                                    <select
                                        value={escForm.data.notify_user_id}
                                        onChange={(e) => escForm.setData('notify_user_id', e.target.value)}
                                        className={inputClass}
                                    >
                                        <option value="">Select user...</option>
                                        {users.map((u) => (
                                            <option key={u.id} value={String(u.id)}>
                                                {u.label}
                                            </option>
                                        ))}
                                    </select>
                                </Field>
                            )}
                            <div>
                                <button type="submit" disabled={escForm.processing} className={primaryButton}>
                                    Add Escalation Rule
                                </button>
                            </div>
                        </form>
                    </Card>

                    <Card title="Configured Escalation Rules">
                        <div className="divide-y divide-border">
                            {escalationRules.map((r) => (
                                <div key={r.id} className="flex flex-wrap items-center justify-between gap-2 py-2.5 text-sm">
                                    <div className="flex flex-wrap items-center gap-2">
                                        <span className="font-semibold text-foreground">{r.name}</span>
                                        <Badge tone="amber">{humanize(r.trigger_type)}</Badge>
                                        <Badge tone="blue">{humanize(r.notify_target)}</Badge>
                                        {r.notify_user_name && (
                                            <span className="text-xs text-muted-foreground">({r.notify_user_name})</span>
                                        )}
                                    </div>
                                    <button
                                        type="button"
                                        onClick={() =>
                                            router.put(
                                                `/tickets/settings/escalation-rules/${r.id}`,
                                                {
                                                    name: r.name,
                                                    trigger_type: r.trigger_type,
                                                    delay_minutes: r.delay_minutes,
                                                    ticket_category_id: r.ticket_category_id,
                                                    priority: r.priority,
                                                    severity: r.severity,
                                                    notify_target: r.notify_target,
                                                    notify_user_id: r.notify_user_id,
                                                    is_active: !r.is_active,
                                                },
                                                { preserveScroll: true },
                                            )
                                        }
                                        className="rounded-md border border-border px-2.5 py-1 text-xs font-medium hover:bg-muted"
                                    >
                                        {r.is_active ? 'Deactivate' : 'Activate'}
                                    </button>
                                </div>
                            ))}
                        </div>
                    </Card>
                </TabsContent>
            </Tabs>
        </AccessShell>
    );
}
