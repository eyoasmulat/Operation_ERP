import { Head, Link, router, useForm } from '@inertiajs/react';
import {
    ArrowLeft,
    Clock,
    CheckCircle2,
    AlertCircle,
    User,
    Building2,
    Send,
    MessageSquare,
    History,
    ExternalLink,
} from 'lucide-react';
import { type FormEvent, type ReactNode, useState } from 'react';
import FlashMessage from '../../../components/common/flash-message';
import PageHeader from '../../../components/common/page-header';
import { Badge } from '../../../components/shadcn/badge';
import { Button } from '../../../components/shadcn/button';
import { Input } from '../../../components/shadcn/input';
import { Textarea } from '../../../components/shadcn/textarea';
import AppLayout from '../../../layouts/app-layout';

type TicketData = {
    id: number;
    ticket_number: string;
    title: string;
    description: string | null;
    status: string;
    priority: string;
    severity: string;
    reported_on: string | null;
    target_resolution_on: string | null;
    resolved_at: string | null;
    closed_at: string | null;
    type: { id: number; name: string; code: string; kind: string } | null;
    customer: { id: number; name: string; account_number: string; type: string } | null;
    owner: { id: number; name: string } | null;
    reporter: { id: number; name: string } | null;
    crm_meta: {
        id: number;
        channel: string | null;
        first_response_at: string | null;
        sla_response_due_at: string | null;
        is_sla_breached: boolean;
        sla_status: string;
        contact: { id: number; name: string; email: string; phone: string | null } | null;
        lead: { id: number; lead_number: string; name: string } | null;
        opportunity: { id: number; opportunity_number: string; name: string } | null;
    } | null;
    comments: {
        id: number;
        body: string;
        created_at: string;
        user: { id: number; name: string } | null;
    }[];
    history: {
        id: number;
        from_status: string | null;
        to_status: string;
        created_at: string;
        changer: { id: number; name: string } | null;
    }[];
};

type Props = {
    ticket: TicketData;
    channels: Record<string, string>;
    allowedTransitions: string[];
    statusLabels: Record<string, string>;
};

const priorityStyles: Record<string, string> = {
    critical: 'bg-red-50 text-red-700 border-red-200',
    high: 'bg-orange-50 text-orange-700 border-orange-200',
    medium: 'bg-blue-50 text-blue-700 border-blue-200',
    low: 'bg-slate-50 text-slate-700 border-slate-200',
};

const statusStyles: Record<string, string> = {
    new: 'bg-blue-50 text-blue-700 border-blue-200',
    triaged: 'bg-indigo-50 text-indigo-700 border-indigo-200',
    in_progress: 'bg-amber-50 text-amber-700 border-amber-200',
    blocked: 'bg-rose-50 text-rose-700 border-rose-200',
    resolved: 'bg-emerald-50 text-emerald-700 border-emerald-200',
    closed: 'bg-slate-50 text-slate-600 border-slate-200',
    reopened: 'bg-purple-50 text-purple-700 border-purple-200',
};

export default function TicketShow({ ticket, channels, allowedTransitions, statusLabels }: Props) {
    const [statusModalOpen, setStatusModalOpen] = useState(false);
    const [targetStatus, setTargetStatus] = useState(allowedTransitions[0] || '');
    const [statusReason, setStatusReason] = useState('');

    const commentForm = useForm({
        body: '',
    });

    function handleFirstResponse() {
        router.post(`/crm/tickets/${ticket.id}/first-response`, {}, { preserveScroll: true });
    }

    function handleStatusChange(e: FormEvent) {
        e.preventDefault();
        router.patch(
            `/crm/tickets/${ticket.id}/status`,
            {
                status: targetStatus,
                reason: statusReason || undefined,
            },
            {
                preserveScroll: true,
                onSuccess: () => setStatusModalOpen(false),
            },
        );
    }

    function handleAddComment(e: FormEvent) {
        e.preventDefault();
        commentForm.post(`/crm/tickets/${ticket.id}/comments`, {
            preserveScroll: true,
            onSuccess: () => commentForm.reset(),
        });
    }

    return (
        <>
            <Head title={`CRM · ${ticket.ticket_number} - ${ticket.title}`} />

            <div className="space-y-6">
                <FlashMessage />

                <PageHeader
                    title={`${ticket.ticket_number}: ${ticket.title}`}
                    description={`Opened on ${ticket.reported_on || 'recently'} by ${ticket.reporter?.name || 'Customer'}.`}
                    breadcrumbs={[
                        { label: 'CRM', href: '/crm/customers' },
                        { label: 'Tickets', href: '/crm/tickets' },
                        { label: ticket.ticket_number },
                    ]}
                    actions={
                        <div className="flex items-center gap-2">
                            <Button asChild variant="outline">
                                <Link href="/crm/tickets">
                                    <ArrowLeft className="mr-1.5 size-4" /> All Tickets
                                </Link>
                            </Button>

                            {allowedTransitions.length > 0 && (
                                <Button onClick={() => setStatusModalOpen(true)}>
                                    Change Status
                                </Button>
                            )}
                        </div>
                    }
                />

                {/* Status Change Dialog */}
                {statusModalOpen && (
                    <div className="fixed inset-0 z-50 flex items-center justify-center bg-black/40 p-4">
                        <div className="w-full max-w-md rounded-2xl border border-border bg-card p-6 shadow-xl space-y-4">
                            <h3 className="text-base font-bold text-foreground">Update Ticket Status</h3>

                            <div className="space-y-2">
                                <label className="text-xs font-semibold text-muted-foreground uppercase">Target Status</label>
                                <select
                                    value={targetStatus}
                                    onChange={(e) => setTargetStatus(e.target.value)}
                                    className="h-9 w-full rounded-md border border-input bg-transparent px-3 py-1 text-sm shadow-xs focus:outline-none focus:ring-1 focus:ring-ring"
                                >
                                    {allowedTransitions.map((st) => (
                                        <option key={st} value={st}>
                                            {statusLabels[st] || st}
                                        </option>
                                    ))}
                                </select>
                            </div>

                            <div className="space-y-2">
                                <label className="text-xs font-semibold text-muted-foreground uppercase">Reason / Note (Optional)</label>
                                <Input
                                    placeholder="Explanation for the status update..."
                                    value={statusReason}
                                    onChange={(e) => setStatusReason(e.target.value)}
                                />
                            </div>

                            <div className="flex justify-end gap-2 pt-2">
                                <Button variant="outline" size="sm" onClick={() => setStatusModalOpen(false)}>
                                    Cancel
                                </Button>
                                <Button size="sm" onClick={handleStatusChange}>
                                    Confirm Update
                                </Button>
                            </div>
                        </div>
                    </div>
                )}

                {/* Top SLA Alert Banner */}
                {ticket.crm_meta && !ticket.crm_meta.first_response_at && (
                    <div
                        className={`flex flex-wrap items-center justify-between gap-3 rounded-xl border p-4 ${
                            ticket.crm_meta.is_sla_breached
                                ? 'border-red-200 bg-red-50 text-red-900'
                                : 'border-blue-200 bg-blue-50 text-blue-900'
                        }`}
                    >
                        <div className="flex items-center gap-3">
                            <Clock className={`size-5 ${ticket.crm_meta.is_sla_breached ? 'text-red-600' : 'text-blue-600'}`} />
                            <div>
                                <span className="font-bold text-sm">
                                    {ticket.crm_meta.is_sla_breached
                                        ? 'SLA First-Response Target Breached!'
                                        : 'Awaiting First Response'}
                                </span>
                                <p className="text-xs text-muted-foreground">
                                    {ticket.crm_meta.sla_response_due_at
                                        ? `Response was due by ${new Date(ticket.crm_meta.sla_response_due_at).toLocaleString()}`
                                        : 'Please respond to the customer promptly.'}
                                </p>
                            </div>
                        </div>

                        <Button size="sm" onClick={handleFirstResponse}>
                            <CheckCircle2 className="mr-1.5 size-4" /> Mark First Response
                        </Button>
                    </div>
                )}

                <div className="grid grid-cols-1 gap-6 lg:grid-cols-3">
                    {/* Left 2 Cols: Details, Comments, Timeline */}
                    <div className="space-y-6 lg:col-span-2">
                        {/* Description Card */}
                        <div className="rounded-2xl border border-border bg-card p-6 shadow-2xs space-y-4">
                            <div className="flex items-center justify-between">
                                <h2 className="text-base font-bold text-foreground">Issue Description</h2>
                                <div className="flex items-center gap-2">
                                    <span
                                        className={`inline-flex items-center rounded-md border px-2.5 py-0.5 text-xs font-semibold capitalize ${
                                            priorityStyles[ticket.priority] || 'bg-slate-50 text-slate-700'
                                        }`}
                                    >
                                        {ticket.priority} priority
                                    </span>
                                    <span
                                        className={`inline-flex items-center rounded-md border px-2.5 py-0.5 text-xs font-semibold ${
                                            statusStyles[ticket.status] || 'bg-slate-50 text-slate-700'
                                        }`}
                                    >
                                        {statusLabels[ticket.status] || ticket.status}
                                    </span>
                                </div>
                            </div>

                            <p className="text-sm whitespace-pre-wrap text-foreground/90 leading-relaxed">
                                {ticket.description || <span className="text-muted-foreground italic">No detailed description provided.</span>}
                            </p>
                        </div>

                        {/* Comments & Activity Thread */}
                        <div className="rounded-2xl border border-border bg-card p-6 shadow-2xs space-y-5">
                            <div className="flex items-center gap-2 font-bold text-base text-foreground">
                                <MessageSquare className="size-5 text-primary" /> Updates & Responses
                            </div>

                            {/* Add comment box */}
                            <form onSubmit={handleAddComment} className="space-y-3">
                                <Textarea
                                    placeholder="Write a response or internal progress update..."
                                    rows={3}
                                    value={commentForm.data.body}
                                    onChange={(e) => commentForm.setData('body', e.target.value)}
                                    required
                                />
                                {commentForm.errors.body && (
                                    <p className="text-xs text-destructive">{commentForm.errors.body}</p>
                                )}
                                <div className="flex justify-end">
                                    <Button type="submit" size="sm" disabled={commentForm.processing}>
                                        <Send className="mr-1.5 size-3.5" /> Post Comment
                                    </Button>
                                </div>
                            </form>

                            {/* Thread */}
                            <div className="divide-y divide-border pt-2">
                                {ticket.comments.length === 0 ? (
                                    <div className="py-6 text-center text-xs text-muted-foreground">
                                        No comments yet. Post an update above.
                                    </div>
                                ) : (
                                    ticket.comments.map((c) => (
                                        <div key={c.id} className="py-4 space-y-1">
                                            <div className="flex items-center justify-between text-xs">
                                                <span className="font-semibold text-foreground flex items-center gap-1.5">
                                                    <User className="size-3.5 text-muted-foreground" />
                                                    {c.user?.name || 'Agent'}
                                                </span>
                                                <span className="text-muted-foreground">
                                                    {new Date(c.created_at).toLocaleString()}
                                                </span>
                                            </div>
                                            <p className="text-sm text-foreground/90 whitespace-pre-wrap">{c.body}</p>
                                        </div>
                                    ))
                                )}
                            </div>
                        </div>

                        {/* Status History Timeline */}
                        <div className="rounded-2xl border border-border bg-card p-6 shadow-2xs space-y-4">
                            <div className="flex items-center gap-2 font-bold text-base text-foreground">
                                <History className="size-5 text-primary" /> Audit & Status History
                            </div>

                            <ul className="divide-y divide-border text-xs">
                                {ticket.history.map((h) => (
                                    <li key={h.id} className="py-2.5 flex items-center justify-between">
                                        <div>
                                            <span className="font-medium text-foreground">
                                                Status changed to <Badge variant="outline">{statusLabels[h.to_status] || h.to_status}</Badge>
                                            </span>
                                            {h.from_status && (
                                                <span className="text-muted-foreground ml-1">
                                                    from {statusLabels[h.from_status] || h.from_status}
                                                </span>
                                            )}
                                            {h.changer && (
                                                <span className="text-muted-foreground ml-1.5">by {h.changer.name}</span>
                                            )}
                                        </div>
                                        <span className="text-muted-foreground">
                                            {new Date(h.created_at).toLocaleDateString()}
                                        </span>
                                    </li>
                                ))}
                            </ul>
                        </div>
                    </div>

                    {/* Right Col: Customer 360 & SLA metadata */}
                    <div className="space-y-6">
                        {/* Customer 360 Card */}
                        <div className="rounded-2xl border border-border bg-card p-5 shadow-2xs space-y-4">
                            <div className="flex items-center justify-between border-b border-border pb-3">
                                <h3 className="text-xs font-bold uppercase tracking-wider text-muted-foreground flex items-center gap-1.5">
                                    <Building2 className="size-4 text-primary" /> Customer 360
                                </h3>
                                {ticket.customer && (
                                    <Button asChild variant="ghost" size="sm">
                                        <Link href={`/crm/customers/${ticket.customer.id}/tickets`}>
                                            View 360 <ExternalLink className="ml-1 size-3" />
                                        </Link>
                                    </Button>
                                )}
                            </div>

                            {ticket.customer ? (
                                <div className="space-y-3 text-sm">
                                    <div>
                                        <div className="text-xs text-muted-foreground">Account</div>
                                        <Link
                                            href={`/crm/customers/${ticket.customer.id}`}
                                            className="font-bold text-foreground hover:text-primary transition-colors"
                                        >
                                            {ticket.customer.name}
                                        </Link>
                                        <div className="font-mono text-xs text-muted-foreground">
                                            #{ticket.customer.account_number}
                                        </div>
                                    </div>

                                    {ticket.crm_meta?.contact && (
                                        <div className="border-t border-border pt-2.5">
                                            <div className="text-xs text-muted-foreground">Contact Person</div>
                                            <div className="font-medium text-foreground">{ticket.crm_meta.contact.name}</div>
                                            <div className="text-xs text-muted-foreground">{ticket.crm_meta.contact.email}</div>
                                            {ticket.crm_meta.contact.phone && (
                                                <div className="text-xs text-muted-foreground">{ticket.crm_meta.contact.phone}</div>
                                            )}
                                        </div>
                                    )}

                                    {ticket.crm_meta?.lead && (
                                        <div className="border-t border-border pt-2.5">
                                            <div className="text-xs text-muted-foreground">Originating Lead</div>
                                            <Link href={`/crm/leads/${ticket.crm_meta.lead.id}`} className="text-primary hover:underline">
                                                {ticket.crm_meta.lead.lead_number} ({ticket.crm_meta.lead.name})
                                            </Link>
                                        </div>
                                    )}

                                    {ticket.crm_meta?.opportunity && (
                                        <div className="border-t border-border pt-2.5">
                                            <div className="text-xs text-muted-foreground">Related Opportunity</div>
                                            <Link href={`/crm/opportunities/${ticket.crm_meta.opportunity.id}`} className="text-primary hover:underline">
                                                {ticket.crm_meta.opportunity.opportunity_number} ({ticket.crm_meta.opportunity.name})
                                            </Link>
                                        </div>
                                    )}
                                </div>
                            ) : (
                                <div className="text-xs text-muted-foreground italic">
                                    No customer account associated with this ticket.
                                </div>
                            )}
                        </div>

                        {/* SLA & Logistics Panel */}
                        <div className="rounded-2xl border border-border bg-card p-5 shadow-2xs space-y-4">
                            <h3 className="text-xs font-bold uppercase tracking-wider text-muted-foreground border-b border-border pb-3 flex items-center gap-1.5">
                                <Clock className="size-4 text-primary" /> SLA & Operational Info
                            </h3>

                            <div className="space-y-3 text-sm">
                                <div>
                                    <div className="text-xs text-muted-foreground">Inbound Channel</div>
                                    <div className="font-semibold text-foreground capitalize">
                                        {channels[ticket.crm_meta?.channel ?? ''] || ticket.crm_meta?.channel || 'Portal'}
                                    </div>
                                </div>

                                <div>
                                    <div className="text-xs text-muted-foreground">First Response Time</div>
                                    {ticket.crm_meta?.first_response_at ? (
                                        <div className="flex items-center gap-1.5 font-medium text-emerald-600">
                                            <CheckCircle2 className="size-4" />
                                            {new Date(ticket.crm_meta.first_response_at).toLocaleString()}
                                        </div>
                                    ) : (
                                        <div className="flex items-center gap-1.5 font-medium text-amber-600">
                                            <Clock className="size-4" /> Pending Response
                                        </div>
                                    )}
                                </div>

                                <div>
                                    <div className="text-xs text-muted-foreground">SLA Response Due By</div>
                                    <div className="font-medium text-foreground">
                                        {ticket.crm_meta?.sla_response_due_at
                                            ? new Date(ticket.crm_meta.sla_response_due_at).toLocaleString()
                                            : 'No specific SLA target'}
                                    </div>
                                </div>

                                <div>
                                    <div className="text-xs text-muted-foreground">Target Resolution Date</div>
                                    <div className="font-medium text-foreground">
                                        {ticket.target_resolution_on || 'Not set'}
                                    </div>
                                </div>

                                <div>
                                    <div className="text-xs text-muted-foreground">Assigned Agent</div>
                                    <div className="font-medium text-foreground">
                                        {ticket.owner?.name || <span className="text-muted-foreground">Unassigned</span>}
                                    </div>
                                </div>
                            </div>
                        </div>
                    </div>
                </div>
            </div>
        </>
    );
}

TicketShow.layout = (page: ReactNode) => <AppLayout>{page}</AppLayout>;

