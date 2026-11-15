import { Head, Link, router } from '@inertiajs/react';
import {
    ArrowLeft,
    Building2,
    CheckCircle2,
    Clock,
    ExternalLink,
    History,
    Lock,
    MessageSquare,
    Paperclip,
    PauseCircle,
    Pencil,
    Trash2,
    User,
    Users,
} from 'lucide-react';
import { type FormEvent, type ReactNode, useEffect, useState } from 'react';
import FlashMessage from '../../../components/common/flash-message';
import PageHeader from '../../../components/common/page-header';
import { Badge } from '../../../components/shadcn/badge';
import { Button } from '../../../components/shadcn/button';
import {
    Dialog,
    DialogContent,
    DialogHeader,
    DialogTitle,
} from '../../../components/shadcn/dialog';
import { Input } from '../../../components/shadcn/input';
import TicketCommentForm from '../../../components/tickets/ticket-comment-form';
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
    first_responded_at?: string | null;
    first_response_due_at?: string | null;
    resolution_due_at?: string | null;
    sla_status?: string | null;
    sla_breached?: boolean;
    sla_paused_at?: string | null;
    sla_paused_seconds?: number;
    resolution?: string | null;
    likelihood?: string | null;
    impact?: string | null;
    type: { id: number; name: string; code: string; kind: string } | null;
    project?: { id: number; project_number: string; name: string } | null;
    task?: { id: number; task_number: string; title: string } | null;
    customer: {
        id: number;
        name: string;
        account_number: string;
        type: string;
        open_ticket_count?: number;
    } | null;
    owner: { id: number; name: string } | null;
    reporter: { id: number; name: string } | null;
    category?: { id: number; name: string; code: string; color: string | null } | null;
    assignees?: { id: number; name: string }[];
    field_values?: {
        id: number;
        definition_id: number;
        key: string | null;
        name: string | null;
        value: string | null;
    }[];
    attachments?: {
        id: number;
        original_name: string;
        mime_type?: string | null;
        size_bytes: number;
        kind: string;
        uploaded_by?: string | null;
        created_at?: string | null;
        download_url: string;
    }[];
    crm_meta: {
        id: number;
        channel: string | null;
        organization?: { id: number; name: string; open_ticket_count?: number } | null;
        contact: { id: number; name: string; email: string; phone: string | null } | null;
        lead: { id: number; lead_number: string; name: string } | null;
        opportunity: { id: number; opportunity_number: string; name: string } | null;
    } | null;
    comments: {
        id: number;
        body: string;
        visibility?: 'public' | 'internal';
        mentioned_user_ids?: number[];
        created_at: string;
        user: { id: number; name: string } | null;
    }[];
    history: {
        id: number;
        from_status: string | null;
        to_status: string;
        reason?: string | null;
        created_at: string;
        changer: { id: number; name: string } | null;
    }[];
};

type Props = {
    ticket: TicketData;
    channels: Record<string, string>;
    allowedTransitions: string[];
    statusLabels: Record<string, string>;
    can?: {
        update: boolean;
        changeStatus: boolean;
        comment: boolean;
        edit?: boolean;
    };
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
    waiting_customer: 'bg-amber-50 text-amber-800 border-amber-300',
    blocked: 'bg-rose-50 text-rose-700 border-rose-200',
    resolved: 'bg-emerald-50 text-emerald-700 border-emerald-200',
    closed: 'bg-slate-50 text-slate-600 border-slate-200',
    reopened: 'bg-purple-50 text-purple-700 border-purple-200',
};

function formatCountdown(targetIso: string | null | undefined): string | null {
    if (!targetIso) {
        return null;
    }
    const targetMs = new Date(targetIso).getTime();
    if (Number.isNaN(targetMs)) {
        return null;
    }
    const diffMinutes = Math.round((targetMs - Date.now()) / 60000);
    const absMinutes = Math.abs(diffMinutes);
    const hours = Math.floor(absMinutes / 60);
    const mins = absMinutes % 60;
    const formatted = hours > 0 ? `${hours}h ${mins}m` : `${mins}m`;
    return diffMinutes < 0 ? `Overdue by ${formatted}` : `Due in ${formatted}`;
}

export default function TicketShow({
    ticket,
    channels,
    allowedTransitions,
    statusLabels,
    can = { update: true, changeStatus: true, comment: true, edit: true },
}: Props) {
    const [statusModalOpen, setStatusModalOpen] = useState(false);
    const [targetStatus, setTargetStatus] = useState(allowedTransitions[0] || '');
    const [statusReason, setStatusReason] = useState('');
    const [statusError, setStatusError] = useState<string | null>(null);
    const [, setCountdownTick] = useState(0);

    const firstRespondedAt = ticket.first_responded_at ?? null;
    const firstResponseDueAt = ticket.first_response_due_at ?? null;
    const isSlaBreached = Boolean(ticket.sla_breached);
    const isSlaPaused = Boolean(ticket.sla_paused_at || ticket.status === 'waiting_customer');
    const requiresReason = ['blocked', 'cancelled', 'resolved'].includes(targetStatus);

    const activeSlaTarget = !firstRespondedAt ? firstResponseDueAt : ticket.resolution_due_at;
    const countdownLabel = isSlaPaused ? 'SLA Clock Paused' : formatCountdown(activeSlaTarget);
    const openTicketCount = ticket.customer?.open_ticket_count ?? 0;

    // Re-render every 30s so the SLA countdown stays live instead of freezing at page load.
    useEffect(() => {
        if (isSlaPaused || !activeSlaTarget) {
            return;
        }
        const intervalId = window.setInterval(() => setCountdownTick((tick) => tick + 1), 30000);

        return () => window.clearInterval(intervalId);
    }, [activeSlaTarget, isSlaPaused]);

    function handleFirstResponse() {
        router.post(`/crm/tickets/${ticket.id}/first-response`, {}, { preserveScroll: true });
    }

    function handleStatusChange(e: FormEvent) {
        e.preventDefault();
        setStatusError(null);
        router.patch(
            `/crm/tickets/${ticket.id}/status`,
            {
                status: targetStatus,
                reason: statusReason || undefined,
            },
            {
                preserveScroll: true,
                onSuccess: () => {
                    setStatusModalOpen(false);
                    setStatusReason('');
                },
                onError: (errors) => {
                    setStatusError(Object.values(errors)[0] ?? 'Unable to update status.');
                },
            },
        );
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

                            {can.edit && (
                                <Button asChild variant="outline">
                                    <Link href={`/tickets/${ticket.id}/edit`}>
                                        <Pencil className="mr-1.5 size-4" /> Edit
                                    </Link>
                                </Button>
                            )}

                            {can.changeStatus && allowedTransitions.length > 0 && (
                                <Button onClick={() => setStatusModalOpen(true)}>Change Status</Button>
                            )}
                        </div>
                    }
                />

                {/* Customer Context Bar */}
                <div className="flex flex-wrap items-center justify-between gap-3 rounded-2xl border border-border bg-card px-4 py-3 shadow-2xs">
                    <div className="flex flex-wrap items-center gap-4 text-sm">
                        <div className="flex items-center gap-2">
                            <Building2 className="size-4 text-primary" />
                            {ticket.customer ? (
                                <Link
                                    href={`/crm/customers/${ticket.customer.id}`}
                                    className="font-semibold text-foreground hover:text-primary"
                                >
                                    {ticket.customer.name}
                                </Link>
                            ) : ticket.crm_meta?.organization ? (
                                <span className="font-semibold text-foreground">{ticket.crm_meta.organization.name}</span>
                            ) : (
                                <span className="text-muted-foreground">Unlinked Account</span>
                            )}
                        </div>
                    </div>

                    <div className="flex flex-wrap items-center gap-2">
                        <Badge variant="outline" className="capitalize">
                            {channels[ticket.crm_meta?.channel ?? ''] || ticket.crm_meta?.channel || 'Portal'}
                        </Badge>

                        {ticket.customer && (
                            <Link
                                href={`/crm/tickets?customer_id=${ticket.customer.id}`}
                                className="inline-flex items-center rounded-md border border-border bg-muted/40 px-2.5 py-0.5 text-xs font-medium text-foreground hover:bg-muted"
                            >
                                {openTicketCount} open ticket{openTicketCount === 1 ? '' : 's'}
                            </Link>
                        )}

                        {countdownLabel && (
                            <span
                                className={`inline-flex items-center gap-1 rounded-md border px-2.5 py-0.5 text-xs font-semibold ${
                                    isSlaPaused
                                        ? 'border-amber-300 bg-amber-50 text-amber-800'
                                        : isSlaBreached
                                          ? 'border-red-200 bg-red-50 text-red-700'
                                          : 'border-emerald-200 bg-emerald-50 text-emerald-700'
                                }`}
                            >
                                {isSlaPaused ? <PauseCircle className="size-3.5" /> : <Clock className="size-3.5" />}
                                {countdownLabel}
                            </span>
                        )}
                    </div>
                </div>

                {/* Status Change Dialog */}
                <Dialog
                    open={statusModalOpen}
                    onOpenChange={(open) => {
                        if (!open) {
                            setStatusModalOpen(false);
                            setStatusReason('');
                            setStatusError(null);
                        }
                    }}
                >
                    <DialogContent className="max-w-md">
                        <DialogHeader>
                            <DialogTitle>Update Ticket Status</DialogTitle>
                        </DialogHeader>

                        <div className="space-y-4">
                            <div className="space-y-2">
                                <label className="text-xs font-semibold uppercase text-muted-foreground">Target Status</label>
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
                                <label className="text-xs font-semibold uppercase text-muted-foreground">
                                    {targetStatus === 'resolved'
                                        ? 'Resolution Summary (Required)'
                                        : requiresReason
                                          ? 'Reason (Required)'
                                          : 'Reason / Note (Optional)'}
                                </label>
                                <Input
                                    placeholder={
                                        targetStatus === 'resolved'
                                            ? 'Describe how the customer issue was resolved...'
                                            : 'Explanation for the status update...'
                                    }
                                    value={statusReason}
                                    onChange={(e) => setStatusReason(e.target.value)}
                                />
                                {statusError && <p className="text-xs text-destructive">{statusError}</p>}
                            </div>

                            <div className="flex justify-end gap-2">
                                <Button variant="outline" size="sm" onClick={() => setStatusModalOpen(false)}>
                                    Cancel
                                </Button>
                                <Button
                                    size="sm"
                                    onClick={handleStatusChange}
                                    disabled={requiresReason && !statusReason.trim()}
                                >
                                    Confirm Update
                                </Button>
                            </div>
                        </div>
                    </DialogContent>
                </Dialog>

                {/* Top SLA Alert Banner */}
                {!firstRespondedAt && (
                    <div
                        className={`flex flex-wrap items-center justify-between gap-3 rounded-xl border p-4 ${
                            isSlaBreached
                                ? 'border-red-200 bg-red-50 text-red-900'
                                : 'border-blue-200 bg-blue-50 text-blue-900'
                        }`}
                    >
                        <div className="flex items-center gap-3">
                            <Clock className={`size-5 ${isSlaBreached ? 'text-red-600' : 'text-blue-600'}`} />
                            <div>
                                <span className="text-sm font-bold">
                                    {isSlaBreached ? 'SLA First-Response Target Breached!' : 'Awaiting First Response'}
                                </span>
                                <p className="text-xs text-muted-foreground">
                                    {firstResponseDueAt
                                        ? `Response due by ${new Date(firstResponseDueAt).toLocaleString()}`
                                        : 'Please respond to the customer promptly.'}
                                </p>
                            </div>
                        </div>

                        {can.update && (
                            <Button size="sm" onClick={handleFirstResponse}>
                                <CheckCircle2 className="mr-1.5 size-4" /> Mark First Response
                            </Button>
                        )}
                    </div>
                )}

                <div className="grid grid-cols-1 gap-6 lg:grid-cols-3">
                    {/* Left 2 Cols: Details, Custom Fields, Attachments, Comments, Timeline */}
                    <div className="space-y-6 lg:col-span-2">
                        {/* Description Card */}
                        <div className="space-y-4 rounded-2xl border border-border bg-card p-6 shadow-2xs">
                            <div className="flex flex-wrap items-center justify-between gap-2">
                                <h2 className="text-base font-bold text-foreground">Issue Description</h2>
                                <div className="flex flex-wrap items-center gap-2">
                                    {ticket.type && (
                                        <span className="inline-flex items-center rounded-md border border-slate-200 bg-slate-50 px-2.5 py-0.5 text-xs font-semibold text-slate-700">
                                            {ticket.type.name}
                                        </span>
                                    )}
                                    {ticket.category && (
                                        <span className="inline-flex items-center rounded-md border border-slate-200 bg-slate-50 px-2.5 py-0.5 text-xs font-semibold text-slate-700">
                                            {ticket.category.name}
                                        </span>
                                    )}
                                    <span
                                        className={`inline-flex items-center rounded-md border px-2.5 py-0.5 text-xs font-semibold capitalize ${
                                            priorityStyles[ticket.priority] || 'bg-slate-50 text-slate-700'
                                        }`}
                                    >
                                        {ticket.priority} priority
                                    </span>
                                    <span
                                        className={`inline-flex items-center rounded-md border px-2.5 py-0.5 text-xs font-semibold capitalize ${
                                            priorityStyles[ticket.severity] || 'bg-slate-50 text-slate-700'
                                        }`}
                                    >
                                        {ticket.severity} severity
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

                            <p className="whitespace-pre-wrap text-sm leading-relaxed text-foreground/90">
                                {ticket.description || (
                                    <span className="italic text-muted-foreground">No detailed description provided.</span>
                                )}
                            </p>

                            {ticket.resolution && (
                                <div className="rounded-xl border border-emerald-200 bg-emerald-50/60 p-3 text-sm">
                                    <div className="text-xs font-bold uppercase tracking-wide text-emerald-800">Resolution</div>
                                    <p className="mt-1 whitespace-pre-wrap text-emerald-950">{ticket.resolution}</p>
                                </div>
                            )}

                            {ticket.type?.kind === 'risk' && (ticket.likelihood || ticket.impact) && (
                                <div className="rounded-xl border border-amber-200/80 bg-amber-50/40 p-3 text-sm">
                                    <div className="text-xs font-bold uppercase tracking-wide text-amber-900">Risk Assessment</div>
                                    <div className="mt-1 flex flex-wrap gap-x-6 gap-y-1 text-amber-950">
                                        <span>
                                            <span className="text-muted-foreground">Likelihood:</span>{' '}
                                            <strong className="capitalize">{ticket.likelihood || '—'}</strong>
                                        </span>
                                        <span>
                                            <span className="text-muted-foreground">Impact:</span>{' '}
                                            <strong className="capitalize">{ticket.impact || '—'}</strong>
                                        </span>
                                    </div>
                                </div>
                            )}
                        </div>

                        {/* Additional Details (Dynamic Fields) */}
                        {(ticket.field_values ?? []).length > 0 && (
                            <div className="space-y-4 rounded-2xl border border-border bg-card p-6 shadow-2xs">
                                <h2 className="text-base font-bold text-foreground">Additional Details</h2>
                                <dl className="grid gap-4 sm:grid-cols-3">
                                    {(ticket.field_values ?? []).map((fv) => (
                                        <div key={fv.id}>
                                            <dt className="text-xs font-medium uppercase tracking-wide text-muted-foreground">
                                                {fv.name ?? fv.key ?? 'Field'}
                                            </dt>
                                            <dd className="mt-1 text-sm font-medium text-foreground">
                                                {fv.value || <span className="text-muted-foreground">Not set</span>}
                                            </dd>
                                        </div>
                                    ))}
                                </dl>
                            </div>
                        )}

                        {/* Evidence & Attachments */}
                        <div className="space-y-4 rounded-2xl border border-border bg-card p-6 shadow-2xs">
                            <div className="flex items-center justify-between">
                                <h2 className="text-base font-bold text-foreground">Evidence & Attachments</h2>
                                {can.edit && (
                                    <label className="inline-flex cursor-pointer items-center gap-1.5 rounded-lg border border-dashed border-border bg-muted/30 px-3 py-1.5 text-xs font-semibold text-foreground hover:bg-muted/50">
                                        <Paperclip className="size-3.5" />
                                        <span>Upload File (max 5MB)</span>
                                        <input
                                            type="file"
                                            className="hidden"
                                            onChange={(e) => {
                                                const file = e.target.files?.[0];
                                                if (!file) {
                                                    return;
                                                }
                                                router.post(
                                                    `/tickets/${ticket.id}/attachments`,
                                                    { attachment: file, kind: 'evidence' },
                                                    { forceFormData: true, preserveScroll: true },
                                                );
                                                e.target.value = '';
                                            }}
                                        />
                                    </label>
                                )}
                            </div>

                            {(ticket.attachments ?? []).length === 0 ? (
                                <p className="text-xs text-muted-foreground">No attachments uploaded yet.</p>
                            ) : (
                                <ul className="divide-y divide-border rounded-xl border border-border">
                                    {(ticket.attachments ?? []).map((att) => (
                                        <li key={att.id} className="flex items-center justify-between gap-2 px-3 py-2 text-sm">
                                            <a
                                                href={att.download_url}
                                                className="inline-flex items-center gap-2 font-medium text-primary hover:underline"
                                            >
                                                <Paperclip className="size-3.5" />
                                                <span>{att.original_name}</span>
                                                <span className="text-xs text-muted-foreground">
                                                    ({Math.max(1, Math.round(att.size_bytes / 1024))} KB)
                                                </span>
                                            </a>
                                            {can.edit && (
                                                <button
                                                    type="button"
                                                    onClick={() =>
                                                        router.delete(`/tickets/${ticket.id}/attachments/${att.id}`, {
                                                            preserveScroll: true,
                                                        })
                                                    }
                                                    className="inline-flex items-center gap-1 rounded px-2 py-1 text-xs text-rose-600 hover:bg-rose-50"
                                                >
                                                    <Trash2 className="size-3.5" /> Remove
                                                </button>
                                            )}
                                        </li>
                                    ))}
                                </ul>
                            )}
                        </div>

                        {/* Comments & Activity Thread */}
                        <div className="space-y-5 rounded-2xl border border-border bg-card p-6 shadow-2xs">
                            <div className="flex items-center gap-2 text-base font-bold text-foreground">
                                <MessageSquare className="size-5 text-primary" /> Updates & Responses
                            </div>

                            {can.comment && <TicketCommentForm endpoint={`/crm/tickets/${ticket.id}/comments`} />}

                            {/* Thread */}
                            <div className="space-y-3 pt-2">
                                {ticket.comments.length === 0 ? (
                                    <div className="py-6 text-center text-xs text-muted-foreground">
                                        No comments yet. Post an update above.
                                    </div>
                                ) : (
                                    ticket.comments.map((c) => {
                                        const isInternal = c.visibility === 'internal';
                                        return (
                                            <div
                                                key={c.id}
                                                className={`space-y-1.5 rounded-xl border p-3.5 ${
                                                    isInternal
                                                        ? 'border-amber-200 bg-amber-50/70'
                                                        : 'border-border bg-background'
                                                }`}
                                            >
                                                <div className="flex items-center justify-between text-xs">
                                                    <span className="flex items-center gap-1.5 font-semibold text-foreground">
                                                        <User className="size-3.5 text-muted-foreground" />
                                                        {c.user?.name || 'Agent'}
                                                        {isInternal && (
                                                            <span className="inline-flex items-center gap-1 rounded bg-amber-200/80 px-1.5 py-0.5 text-[10px] font-bold uppercase text-amber-900">
                                                                <Lock className="size-2.5" /> Internal Note
                                                            </span>
                                                        )}
                                                    </span>
                                                    <span className="text-muted-foreground">
                                                        {new Date(c.created_at).toLocaleString()}
                                                    </span>
                                                </div>
                                                <p className="whitespace-pre-wrap text-sm text-foreground/90">{c.body}</p>
                                            </div>
                                        );
                                    })
                                )}
                            </div>
                        </div>

                        {/* Status History Timeline */}
                        <div className="space-y-4 rounded-2xl border border-border bg-card p-6 shadow-2xs">
                            <div className="flex items-center gap-2 text-base font-bold text-foreground">
                                <History className="size-5 text-primary" /> Audit & Status History
                            </div>

                            <ul className="divide-y divide-border text-xs">
                                {ticket.history.map((h) => (
                                    <li key={h.id} className="flex items-center justify-between py-2.5">
                                        <div>
                                            <span className="font-medium text-foreground">
                                                Status changed to{' '}
                                                <Badge variant="outline">{statusLabels[h.to_status] || h.to_status}</Badge>
                                            </span>
                                            {h.from_status && (
                                                <span className="ml-1 text-muted-foreground">
                                                    from {statusLabels[h.from_status] || h.from_status}
                                                </span>
                                            )}
                                            {h.changer && (
                                                <span className="ml-1.5 text-muted-foreground">by {h.changer.name}</span>
                                            )}
                                            {h.reason && (
                                                <p className="mt-0.5 text-muted-foreground italic">“{h.reason}”</p>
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
                        <div className="space-y-4 rounded-2xl border border-border bg-card p-5 shadow-2xs">
                            <div className="flex items-center justify-between border-b border-border pb-3">
                                <h3 className="flex items-center gap-1.5 text-xs font-bold uppercase tracking-wider text-muted-foreground">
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
                                            className="font-bold text-foreground transition-colors hover:text-primary"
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
                                            <Link
                                                href={`/crm/opportunities/${ticket.crm_meta.opportunity.id}`}
                                                className="text-primary hover:underline"
                                            >
                                                {ticket.crm_meta.opportunity.opportunity_number} ({ticket.crm_meta.opportunity.name})
                                            </Link>
                                        </div>
                                    )}
                                </div>
                            ) : (
                                <div className="text-xs italic text-muted-foreground">
                                    No customer account associated with this ticket.
                                </div>
                            )}
                        </div>

                        {/* SLA & Logistics Panel */}
                        <div className="space-y-4 rounded-2xl border border-border bg-card p-5 shadow-2xs">
                            <h3 className="flex items-center gap-1.5 border-b border-border pb-3 text-xs font-bold uppercase tracking-wider text-muted-foreground">
                                <Clock className="size-4 text-primary" /> SLA & Operational Info
                            </h3>

                            <div className="space-y-3 text-sm">
                                <div>
                                    <div className="text-xs text-muted-foreground">First Response Time</div>
                                    {firstRespondedAt ? (
                                        <div className="flex items-center gap-1.5 font-medium text-emerald-600">
                                            <CheckCircle2 className="size-4" />
                                            {new Date(firstRespondedAt).toLocaleString()}
                                        </div>
                                    ) : (
                                        <div className="flex items-center gap-1.5 font-medium text-amber-600">
                                            <Clock className="size-4" /> Pending Response
                                        </div>
                                    )}
                                </div>

                                <div>
                                    <div className="text-xs text-muted-foreground">Target Resolution Date</div>
                                    <div className="font-medium text-foreground">{ticket.target_resolution_on || 'Not set'}</div>
                                </div>

                                {ticket.resolved_at && (
                                    <div>
                                        <div className="text-xs text-muted-foreground">Resolved At</div>
                                        <div className="font-medium text-foreground">
                                            {new Date(ticket.resolved_at).toLocaleString()}
                                        </div>
                                    </div>
                                )}

                                {ticket.closed_at && (
                                    <div>
                                        <div className="text-xs text-muted-foreground">Closed At</div>
                                        <div className="font-medium text-foreground">
                                            {new Date(ticket.closed_at).toLocaleString()}
                                        </div>
                                    </div>
                                )}

                                {ticket.project && (
                                    <div>
                                        <div className="text-xs text-muted-foreground">Project</div>
                                        <Link
                                            href={`/projects/${ticket.project.id}`}
                                            className="font-medium text-primary hover:underline"
                                        >
                                            {ticket.project.name}
                                        </Link>
                                        <div className="font-mono text-xs text-muted-foreground">
                                            {ticket.project.project_number}
                                        </div>
                                    </div>
                                )}

                                {ticket.task && (
                                    <div>
                                        <div className="text-xs text-muted-foreground">Related Task</div>
                                        <Link
                                            href={`/tasks/${ticket.task.id}`}
                                            className="font-medium text-primary hover:underline"
                                        >
                                            {ticket.task.title}
                                        </Link>
                                        <div className="font-mono text-xs text-muted-foreground">
                                            {ticket.task.task_number}
                                        </div>
                                    </div>
                                )}

                                <div>
                                    <div className="text-xs text-muted-foreground">Primary Owner</div>
                                    <div className="font-medium text-foreground">
                                        {ticket.owner?.name || <span className="text-muted-foreground">Unassigned</span>}
                                    </div>
                                </div>

                                <div>
                                    <div className="flex items-center gap-1 text-xs text-muted-foreground">
                                        <Users className="size-3.5" /> Assignees
                                    </div>
                                    {(ticket.assignees ?? []).length > 0 ? (
                                        <div className="mt-1 flex flex-wrap gap-1">
                                            {(ticket.assignees ?? []).map((a) => (
                                                <Badge key={a.id} variant="secondary" className="text-xs">
                                                    {a.name}
                                                </Badge>
                                            ))}
                                        </div>
                                    ) : (
                                        <div className="text-xs text-muted-foreground">None assigned</div>
                                    )}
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
