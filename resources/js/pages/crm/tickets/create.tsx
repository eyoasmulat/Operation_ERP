import { Head, Link, useForm } from '@inertiajs/react';
import { ArrowLeft, Save } from 'lucide-react';
import { type FormEvent, type ReactNode } from 'react';
import FlashMessage from '../../../components/common/flash-message';
import PageHeader from '../../../components/common/page-header';
import { Button } from '../../../components/shadcn/button';
import { Input } from '../../../components/shadcn/input';
import { Label } from '../../../components/shadcn/label';
import { Textarea } from '../../../components/shadcn/textarea';
import AppLayout from '../../../layouts/app-layout';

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
    contacts: ContactOption[];
    ticketTypes: TicketTypeOption[];
    users: UserOption[];
    channels: Record<string, string>;
    priorities: string[];
    severities: string[];
    preselected: {
        customer_id: number | null;
        contact_id: number | null;
        lead_id: number | null;
        opportunity_id: number | null;
        priority: string;
        channel: string;
    };
};

export default function TicketCreate({
    customers,
    contacts,
    ticketTypes,
    users,
    channels,
    priorities,
    severities,
    preselected,
}: Props) {
    const { data, setData, post, processing, errors } = useForm({
        title: '',
        description: '',
        customer_id: preselected.customer_id ? String(preselected.customer_id) : '',
        contact_id: preselected.contact_id ? String(preselected.contact_id) : '',
        lead_id: preselected.lead_id ? String(preselected.lead_id) : '',
        opportunity_id: preselected.opportunity_id ? String(preselected.opportunity_id) : '',
        ticket_type_id: ticketTypes[0]?.id ? String(ticketTypes[0].id) : '',
        priority: preselected.priority || 'medium',
        severity: 'medium',
        channel: preselected.channel || 'email',
        owner_user_id: '',
        target_resolution_on: '',
        redirect_to_customer: preselected.customer_id ? true : false,
    });

    function handleSubmit(e: FormEvent) {
        e.preventDefault();
        post('/crm/tickets');
    }

    return (
        <>
            <Head title="CRM · New Support Ticket" />

            <div className="mx-auto max-w-4xl space-y-6">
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
                                            {t.name} ({t.kind})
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
                    </div>

                    {/* Customer & Channel Attribution */}
                    <div className="rounded-2xl border border-border bg-card p-6 shadow-2xs space-y-5">
                        <h2 className="text-base font-bold text-foreground">Customer & Attribution</h2>

                        <div className="grid grid-cols-1 gap-4 sm:grid-cols-2">
                            <div className="space-y-2">
                                <Label htmlFor="customer_id">Customer Account</Label>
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
                                <select
                                    id="owner_user_id"
                                    value={data.owner_user_id}
                                    onChange={(e) => setData('owner_user_id', e.target.value)}
                                    className="h-9 w-full rounded-md border border-input bg-transparent px-3 py-1 text-sm shadow-xs focus:outline-none focus:ring-1 focus:ring-ring"
                                >
                                    <option value="">Leave unassigned (or self)</option>
                                    {users.map((u) => (
                                        <option key={u.id} value={u.id}>
                                            {u.name}
                                        </option>
                                    ))}
                                </select>
                                {errors.owner_user_id && <p className="text-xs text-destructive">{errors.owner_user_id}</p>}
                            </div>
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
            </div>
        </>
    );
}

TicketCreate.layout = (page: ReactNode) => <AppLayout>{page}</AppLayout>;

