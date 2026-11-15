import { Head, Link, useForm } from '@inertiajs/react';
import { ArrowLeft, Paperclip, Save, Users, X } from 'lucide-react';
import { type FormEvent, type ReactNode, useMemo, useState } from 'react';
import FlashMessage from '../../../components/common/flash-message';
import PageHeader from '../../../components/common/page-header';
import { SearchableSelect } from '../../../components/common/searchable-select';
import { Button } from '../../../components/shadcn/button';
import { Input } from '../../../components/shadcn/input';
import { Label } from '../../../components/shadcn/label';
import { Textarea } from '../../../components/shadcn/textarea';
import AppLayout from '../../../layouts/app-layout';
import TicketDynamicFields from '../../../components/tickets/ticket-dynamic-fields';
import type { TicketCategoryOption, TicketFieldDefinitionOption } from '../../../components/tickets/ticket-types';

type CustomerOption = {
    id: number;
    name: string;
    account_number: string;
    contact_id: number | null;
};

type ContactOption = {
    id: number;
    name: string;
    email: string;
    organization?: string;
};

type TicketTypeOption = {
    id: number;
    name: string;
    code: string;
    kind: string;
};

type UserOption = {
    id: number;
    name: string;
};

type Props = {
    customers: CustomerOption[];
    organizations?: { id: number; name: string }[];
    contacts: ContactOption[];
    ticketTypes: TicketTypeOption[];
    categories?: TicketCategoryOption[];
    fieldDefinitions?: TicketFieldDefinitionOption[];
    users: UserOption[];
    channels: Record<string, string>;
    priorities: string[];
    severities: string[];
    likelihoods?: string[];
    impacts?: string[];
    preselected: {
        customer_id: number | null;
        organization_id?: number | null;
        contact_id: number | null;
        lead_id: number | null;
        opportunity_id: number | null;
        priority: string;
        channel: string;
    };
};

export default function TicketCreate({
    customers,
    organizations = [],
    contacts,
    ticketTypes,
    categories = [],
    fieldDefinitions = [],
    users,
    channels,
    priorities,
    severities,
    likelihoods = [],
    impacts = [],
    preselected,
}: Props) {
    const { data, setData, post, processing, errors } = useForm({
        title: '',
        description: '',
        customer_id: preselected.customer_id ? String(preselected.customer_id) : '',
        organization_id: preselected.organization_id ? String(preselected.organization_id) : '',
        contact_id: preselected.contact_id ? String(preselected.contact_id) : '',
        lead_id: preselected.lead_id ? String(preselected.lead_id) : '',
        opportunity_id: preselected.opportunity_id ? String(preselected.opportunity_id) : '',
        ticket_type_id: ticketTypes[0]?.id ? String(ticketTypes[0].id) : '',
        priority: preselected.priority || 'medium',
        severity: 'medium',
        likelihood: '',
        impact: '',
        channel: preselected.channel || 'email',
        owner_user_id: '',
        assignee_ids: [] as number[],
        target_resolution_on: '',
        ticket_category_id: '',
        field_values: {} as Record<string, string>,
        attachments: [] as File[],
        redirect_to_customer: preselected.customer_id ? true : false,
    });

    const [fileError, setFileError] = useState<string | null>(null);
    const [assigneeSearch, setAssigneeSearch] = useState('');

    const selectedType = ticketTypes.find((t) => String(t.id) === data.ticket_type_id);
    const isRisk = selectedType?.kind === 'risk';

    const filteredAssignees = useMemo(() => {
        const q = assigneeSearch.trim().toLowerCase();

        return (q ? users.filter((u) => u.name.toLowerCase().includes(q)) : users).slice(0, 30);
    }, [users, assigneeSearch]);

    function toggleAssignee(id: number) {
        const current = data.assignee_ids;
        setData('assignee_ids', current.includes(id) ? current.filter((u) => u !== id) : [...current, id]);
    }

    function handleFiles(files: FileList | null) {
        if (!files) {
            return;
        }

        setFileError(null);
        const next: File[] = [...data.attachments];
        const maxBytes = 5 * 1024 * 1024;

        for (let i = 0; i < files.length; i++) {
            const file = files[i];
            if (next.length >= 10) {
                setFileError('You can attach at most 10 files.');
                break;
            }
            if (file.size > maxBytes) {
                setFileError(`${file.name} is larger than the 5MB limit.`);
                continue;
            }
            next.push(file);
        }

        setData('attachments', next);
    }

    function handleSubmit(e: FormEvent) {
        e.preventDefault();
        post('/crm/tickets');
    }

    return (
        <>
            <Head title="CRM · New Support Ticket" />

            <FlashMessage />

            <PageHeader
                title="Log Support Ticket"
                description="Record a customer issue, support request, or inquiry with SLA tracking and channel attribution."
                breadcrumbs={[
                    { label: 'CRM', href: '/crm/customers' },
                    { label: 'Tickets', href: '/crm/tickets' },
                    { label: 'New Ticket' },
                ]}
                actions={
                    <Button asChild variant="outline">
                        <Link href="/crm/tickets">
                            <ArrowLeft className="mr-1.5 size-4" /> Back to Tickets
                        </Link>
                    </Button>
                }
            />

            <form onSubmit={handleSubmit} className="space-y-6">
                {/* Ticket Core Information */}
                <div className="rounded-2xl border border-border bg-card p-6 shadow-2xs space-y-5">
                    <h2 className="text-base font-bold text-foreground">Ticket Details</h2>

                    <div className="space-y-2">
                        <Label htmlFor="title">Subject / Title *</Label>
                        <Input
                            id="title"
                            placeholder="Brief summary of the issue or request..."
                            value={data.title}
                            onChange={(e) => setData('title', e.target.value)}
                            required
                        />
                        {errors.title && <p className="text-xs text-destructive">{errors.title}</p>}
                    </div>

                    <div className="space-y-2">
                        <Label htmlFor="description">Detailed Description</Label>
                        <Textarea
                            id="description"
                            placeholder="Describe the customer inquiry, symptoms, steps to reproduce, or requirements..."
                            rows={4}
                            value={data.description}
                            onChange={(e) => setData('description', e.target.value)}
                        />
                        {errors.description && <p className="text-xs text-destructive">{errors.description}</p>}
                    </div>

                    <div className="grid grid-cols-1 gap-4 sm:grid-cols-3">
                        <div className="space-y-2">
                            <Label htmlFor="ticket_type_id">Ticket Type</Label>
                            <select
                                id="ticket_type_id"
                                value={data.ticket_type_id}
                                onChange={(e) => setData('ticket_type_id', e.target.value)}
                                className="h-9 w-full rounded-md border border-input bg-transparent px-3 py-1 text-sm shadow-xs focus:outline-none focus:ring-1 focus:ring-ring"
                            >
                                {ticketTypes.map((t) => (
                                    <option key={t.id} value={t.id}>
                                        {t.name}
                                    </option>
                                ))}
                            </select>
                            {errors.ticket_type_id && <p className="text-xs text-destructive">{errors.ticket_type_id}</p>}
                        </div>

                        <div className="space-y-2">
                            <Label htmlFor="priority">Priority *</Label>
                            <select
                                id="priority"
                                value={data.priority}
                                onChange={(e) => setData('priority', e.target.value)}
                                className="h-9 w-full rounded-md border border-input bg-transparent px-3 py-1 text-sm shadow-xs focus:outline-none focus:ring-1 focus:ring-ring capitalize"
                            >
                                {priorities.map((p) => (
                                    <option key={p} value={p}>
                                        {p}
                                    </option>
                                ))}
                            </select>
                            {errors.priority && <p className="text-xs text-destructive">{errors.priority}</p>}
                        </div>

                        <div className="space-y-2">
                            <Label htmlFor="severity">Severity</Label>
                            <select
                                id="severity"
                                value={data.severity}
                                onChange={(e) => setData('severity', e.target.value)}
                                className="h-9 w-full rounded-md border border-input bg-transparent px-3 py-1 text-sm shadow-xs focus:outline-none focus:ring-1 focus:ring-ring capitalize"
                            >
                                {severities.map((s) => (
                                    <option key={s} value={s}>
                                        {s}
                                    </option>
                                ))}
                            </select>
                            {errors.severity && <p className="text-xs text-destructive">{errors.severity}</p>}
                        </div>
                    </div>

                    {isRisk && (
                        <div className="space-y-4 rounded-xl border border-amber-200/80 bg-amber-50/40 p-4">
                            <p className="text-sm font-semibold text-amber-900">Risk Assessment</p>
                            <div className="grid grid-cols-1 gap-4 sm:grid-cols-2">
                                <div className="space-y-2">
                                    <Label htmlFor="likelihood">Likelihood *</Label>
                                    <select
                                        id="likelihood"
                                        value={data.likelihood}
                                        onChange={(e) => setData('likelihood', e.target.value)}
                                        className="h-9 w-full rounded-md border border-input bg-transparent px-3 py-1 text-sm shadow-xs focus:outline-none focus:ring-1 focus:ring-ring capitalize"
                                    >
                                        <option value="">Select likelihood</option>
                                        {likelihoods.map((l) => (
                                            <option key={l} value={l}>
                                                {l}
                                            </option>
                                        ))}
                                    </select>
                                    {errors.likelihood && <p className="text-xs text-destructive">{errors.likelihood}</p>}
                                </div>

                                <div className="space-y-2">
                                    <Label htmlFor="impact">Impact *</Label>
                                    <select
                                        id="impact"
                                        value={data.impact}
                                        onChange={(e) => setData('impact', e.target.value)}
                                        className="h-9 w-full rounded-md border border-input bg-transparent px-3 py-1 text-sm shadow-xs focus:outline-none focus:ring-1 focus:ring-ring capitalize"
                                    >
                                        <option value="">Select impact</option>
                                        {impacts.map((i) => (
                                            <option key={i} value={i}>
                                                {i}
                                            </option>
                                        ))}
                                    </select>
                                    {errors.impact && <p className="text-xs text-destructive">{errors.impact}</p>}
                                </div>
                            </div>
                        </div>
                    )}

                    <div className="space-y-2">
                        <Label htmlFor="ticket_category_id">Category</Label>
                        <select
                            id="ticket_category_id"
                            value={data.ticket_category_id}
                            onChange={(e) => setData('ticket_category_id', e.target.value)}
                            className="h-9 w-full rounded-md border border-input bg-transparent px-3 py-1 text-sm shadow-xs focus:outline-none focus:ring-1 focus:ring-ring"
                        >
                            <option value="">No category</option>
                            {categories.map((cat) => (
                                <option key={cat.id} value={cat.id}>
                                    {cat.name}
                                </option>
                            ))}
                        </select>
                        {errors.ticket_category_id && <p className="text-xs text-destructive">{errors.ticket_category_id}</p>}
                        {categories.length === 0 && (
                            <p className="text-xs text-muted-foreground">No categories created yet. Add them under Ticket Categories.</p>
                        )}
                    </div>

                    <TicketDynamicFields
                        definitions={fieldDefinitions}
                        values={data.field_values}
                        onChange={(defId, val) =>
                            setData('field_values', {
                                ...data.field_values,
                                [String(defId)]: val,
                            })
                        }
                        errors={errors as Record<string, string>}
                    />

                    <div className="space-y-2 pt-2">
                        <Label>Attachments (max 10 files · up to 5MB each)</Label>
                        <label className="inline-flex cursor-pointer items-center gap-2 rounded-lg border border-dashed border-border bg-muted/30 px-3 py-2 text-xs font-medium text-foreground hover:bg-muted/50">
                            <Paperclip className="size-3.5" />
                            <span>Choose files</span>
                            <input type="file" multiple className="hidden" onChange={(e) => handleFiles(e.target.files)} />
                        </label>
                        {fileError && <p className="text-xs text-destructive">{fileError}</p>}
                        {errors.attachments && <p className="text-xs text-destructive">{errors.attachments}</p>}
                        {data.attachments.length > 0 && (
                            <ul className="space-y-1">
                                {data.attachments.map((file, idx) => (
                                    <li key={`${file.name}-${idx}`} className="flex items-center justify-between rounded-md border border-border bg-card px-2.5 py-1 text-xs">
                                        <span className="truncate">{file.name}</span>
                                        <button
                                            type="button"
                                            onClick={() => setData('attachments', data.attachments.filter((_, i) => i !== idx))}
                                            className="ml-2 text-muted-foreground hover:text-foreground"
                                        >
                                            <X className="size-3.5" />
                                        </button>
                                    </li>
                                ))}
                            </ul>
                        )}
                    </div>
                </div>

                {/* Customer & Channel Attribution */}
                <div className="rounded-2xl border border-border bg-card p-6 shadow-2xs space-y-5">
                    <h2 className="text-base font-bold text-foreground">Customer & Attribution</h2>

                    {(errors.lead_id || errors.opportunity_id) && (
                        <div className="space-y-1 rounded-md border border-destructive/30 bg-destructive/5 p-3 text-xs text-destructive">
                            {errors.lead_id && <p>{errors.lead_id}</p>}
                            {errors.opportunity_id && <p>{errors.opportunity_id}</p>}
                        </div>
                    )}

                    <div className="grid grid-cols-1 gap-4 sm:grid-cols-2">
                        <div className="space-y-2">
                            <Label htmlFor="customer_id">Customer Account</Label>
                            <p className="text-[11px] text-muted-foreground">Formal account record with account number and SLA obligations.</p>
                            <select
                                id="customer_id"
                                value={data.customer_id}
                                onChange={(e) => {
                                    const cId = e.target.value;
                                    setData('customer_id', cId);
                                    const found = customers.find((c) => String(c.id) === cId);
                                    if (found?.contact_id && !data.contact_id) {
                                        setData((prev) => ({ ...prev, customer_id: cId, contact_id: String(found.contact_id) }));
                                    }
                                }}
                                className="h-9 w-full rounded-md border border-input bg-transparent px-3 py-1 text-sm shadow-xs focus:outline-none focus:ring-1 focus:ring-ring"
                            >
                                <option value="">Select a Customer (Optional)</option>
                                {customers.map((c) => (
                                    <option key={c.id} value={c.id}>
                                        {c.name} ({c.account_number})
                                    </option>
                                ))}
                            </select>
                            {errors.customer_id && <p className="text-xs text-destructive">{errors.customer_id}</p>}
                        </div>

                        <div className="space-y-2">
                            <Label htmlFor="organization_id">Organization</Label>
                            <p className="text-[11px] text-muted-foreground">Company or institution (can be a prospect without a customer account).</p>
                            <select
                                id="organization_id"
                                value={data.organization_id}
                                onChange={(e) => setData('organization_id', e.target.value)}
                                className="h-9 w-full rounded-md border border-input bg-transparent px-3 py-1 text-sm shadow-xs focus:outline-none focus:ring-1 focus:ring-ring"
                            >
                                <option value="">Select an Organization (Optional)</option>
                                {organizations.map((o) => (
                                    <option key={o.id} value={o.id}>
                                        {o.name}
                                    </option>
                                ))}
                                {organizations.length === 0 && (
                                    <option value="" disabled>No organizations registered</option>
                                )}
                            </select>
                            {errors.organization_id && <p className="text-xs text-destructive">{errors.organization_id}</p>}
                        </div>

                        <div className="space-y-2">
                            <Label htmlFor="contact_id">Contact Person</Label>
                            <select
                                id="contact_id"
                                value={data.contact_id}
                                onChange={(e) => setData('contact_id', e.target.value)}
                                className="h-9 w-full rounded-md border border-input bg-transparent px-3 py-1 text-sm shadow-xs focus:outline-none focus:ring-1 focus:ring-ring"
                            >
                                <option value="">Select Contact (Optional)</option>
                                {contacts.map((ct) => (
                                    <option key={ct.id} value={ct.id}>
                                        {ct.name} {ct.email ? `(${ct.email})` : ''}
                                    </option>
                                ))}
                            </select>
                            {errors.contact_id && <p className="text-xs text-destructive">{errors.contact_id}</p>}
                        </div>
                    </div>

                    <div className="grid grid-cols-1 gap-4 sm:grid-cols-2">
                        <div className="space-y-2">
                            <Label htmlFor="channel">Inbound Channel *</Label>
                            <select
                                id="channel"
                                value={data.channel}
                                onChange={(e) => setData('channel', e.target.value)}
                                className="h-9 w-full rounded-md border border-input bg-transparent px-3 py-1 text-sm shadow-xs focus:outline-none focus:ring-1 focus:ring-ring"
                            >
                                {Object.entries(channels).map(([k, label]) => (
                                    <option key={k} value={k}>
                                        {label}
                                    </option>
                                ))}
                            </select>
                            {errors.channel && <p className="text-xs text-destructive">{errors.channel}</p>}
                        </div>

                        <div className="space-y-2">
                            <Label htmlFor="owner_user_id">Assign To Agent</Label>
                            <SearchableSelect
                                id="owner_user_id"
                                options={users.map((u) => ({ value: String(u.id), label: u.name }))}
                                value={data.owner_user_id}
                                onChange={(val) => setData('owner_user_id', val)}
                                placeholder="Leave unassigned (or self)"
                                searchPlaceholder="Search users…"
                                clearable
                                hasError={!!errors.owner_user_id}
                            />
                            {errors.owner_user_id && <p className="text-xs text-destructive">{errors.owner_user_id}</p>}
                        </div>
                    </div>

                    <div className="space-y-3 rounded-2xl border border-border bg-card p-4">
                        <div className="flex flex-wrap items-center justify-between gap-2">
                            <div className="flex items-center gap-2">
                                <Users className="size-4 text-sky-600" />
                                <span className="text-sm font-bold text-foreground">
                                    Additional Assignees ({data.assignee_ids.length} selected)
                                </span>
                            </div>
                            <input
                                type="text"
                                value={assigneeSearch}
                                onChange={(e) => setAssigneeSearch(e.target.value)}
                                placeholder="Filter people…"
                                className="h-8 w-48 rounded-md border border-input bg-background px-2.5 text-xs"
                            />
                        </div>
                        <p className="text-xs text-muted-foreground">
                            Collaborating staff members who can view and work on this ticket.
                        </p>
                        <div className="flex max-h-28 flex-wrap gap-1.5 overflow-y-auto">
                            {filteredAssignees.map((u) => {
                                const selected = data.assignee_ids.includes(u.id);

                                return (
                                    <button
                                        key={u.id}
                                        type="button"
                                        onClick={() => toggleAssignee(u.id)}
                                        className={`rounded-md border px-2 py-1 text-xs transition-colors ${
                                            selected
                                                ? 'border-primary bg-primary/10 font-semibold text-primary'
                                                : 'border-border bg-card text-muted-foreground hover:bg-muted'
                                        }`}
                                    >
                                        {u.name}
                                    </button>
                                );
                            })}
                        </div>
                        {errors.assignee_ids && <p className="text-xs text-destructive">{errors.assignee_ids}</p>}
                    </div>

                    <div className="space-y-2 sm:w-1/2">
                        <Label htmlFor="target_resolution_on">Target Resolution Date</Label>
                        <Input
                            id="target_resolution_on"
                            type="date"
                            value={data.target_resolution_on}
                            onChange={(e) => setData('target_resolution_on', e.target.value)}
                        />
                        {errors.target_resolution_on && <p className="text-xs text-destructive">{errors.target_resolution_on}</p>}
                    </div>
                </div>

                <div className="flex items-center justify-end gap-3">
                    <Button asChild variant="outline">
                        <Link href="/crm/tickets">Cancel</Link>
                    </Button>
                    <Button type="submit" disabled={processing}>
                        <Save className="mr-1.5 size-4" /> Save Ticket
                    </Button>
                </div>
            </form>
        </>
    );
}

TicketCreate.layout = (page: ReactNode) => <AppLayout>{page}</AppLayout>;

