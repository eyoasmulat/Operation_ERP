import { Link, router } from '@inertiajs/react';
import { ExternalLink, Paperclip, Send } from 'lucide-react';
import { FormEvent, useCallback, useEffect, useState } from 'react';
import { humanize, priorityTone } from '../../lib/projects';
import { ticketStatusTone } from '../../lib/tickets';
import { Badge, formatDateTime, inputClass } from '../access/ui';
import { Button } from '../shadcn/button';
import {
    Dialog,
    DialogContent,
    DialogDescription,
    DialogHeader,
    DialogTitle,
} from '../shadcn/dialog';
import type { TicketQuickPayload } from './ticket-types';

type Props = {
    ticketId: number | null;
    onClose: () => void;
    onUpdated: () => void;
    /** Surface that opened the modal. 'crm' posts to the CRM endpoints and links to the CRM ticket page. */
    surface?: 'host' | 'crm';
};

const REASON_REQUIRED_STATUSES = new Set(['blocked', 'cancelled']);

export default function TicketQuickViewModal({ ticketId, onClose, onUpdated, surface = 'host' }: Props) {
    const [loading, setLoading] = useState(false);
    const [error, setError] = useState<string | null>(null);
    const [payload, setPayload] = useState<TicketQuickPayload | null>(null);
    const [commentBody, setCommentBody] = useState('');
    const [commentError, setCommentError] = useState<string | null>(null);
    const [submittingComment, setSubmittingComment] = useState(false);
    const [nextStatus, setNextStatus] = useState('');
    const [statusReason, setStatusReason] = useState('');
    const [statusError, setStatusError] = useState<string | null>(null);
    const [submittingStatus, setSubmittingStatus] = useState(false);

    const loadTicket = useCallback(async (id: number) => {
        setLoading(true);
        setError(null);
        try {
            const res = await fetch(`/tickets/${id}/quick`, {
                headers: { Accept: 'application/json' },
            });
            if (res.ok) {
                const json = (await res.json()) as TicketQuickPayload;
                setPayload(json);
                setNextStatus(json.next_statuses[0]?.key ?? '');
            } else {
                setError(`Unable to load ticket details (HTTP ${res.status}).`);
            }
        } catch {
            setError('Unable to load ticket details. Check your connection and try again.');
        } finally {
            setLoading(false);
        }
    }, []);

    useEffect(() => {
        setError(null);
        setPayload(null);
        setCommentBody('');
        setCommentError(null);
        setStatusReason('');
        setStatusError(null);
        if (ticketId !== null) {
            void loadTicket(ticketId);
        }
    }, [ticketId, loadTicket]);

    function handlePostComment(e: FormEvent) {
        e.preventDefault();
        if (!payload || !commentBody.trim()) {
            return;
        }
        setSubmittingComment(true);
        setCommentError(null);
        router.post(
            surface === 'crm' ? `/crm/tickets/${payload.ticket.id}/comments` : `/tickets/${payload.ticket.id}/comments`,
            { body: commentBody },
            {
                preserveScroll: true,
                onSuccess: () => {
                    setCommentBody('');
                    void loadTicket(payload.ticket.id);
                    onUpdated();
                },
                onError: (errors) => {
                    setCommentError(errors.body ?? 'Failed to post comment.');
                },
                onFinish: () => setSubmittingComment(false),
            },
        );
    }

    function handleStatusChange(e: FormEvent) {
        e.preventDefault();
        if (!payload || !nextStatus) {
            return;
        }
        const requiresReason = REASON_REQUIRED_STATUSES.has(nextStatus);
        if (requiresReason && !statusReason.trim()) {
            setStatusError('A reason is required for this status.');
            return;
        }
        setSubmittingStatus(true);
        setStatusError(null);
        const statusUrl =
            surface === 'crm' ? `/crm/tickets/${payload.ticket.id}/status` : `/tickets/${payload.ticket.id}/status`;
        const statusData = requiresReason
            ? { status: nextStatus, reason: statusReason.trim() }
            : { status: nextStatus };
        const options = {
            preserveScroll: true,
            onSuccess: () => {
                setStatusReason('');
                void loadTicket(payload.ticket.id);
                onUpdated();
            },
            onError: (errors: Record<string, string>) => {
                setStatusError(errors.status ?? errors.reason ?? 'Failed to update status.');
            },
            onFinish: () => setSubmittingStatus(false),
        };

        if (surface === 'crm') {
            router.patch(statusUrl, statusData, options);
        } else {
            router.post(statusUrl, statusData, options);
        }
    }

    const ticket = payload?.ticket;
    const requiresReason = REASON_REQUIRED_STATUSES.has(nextStatus);

    return (
        <Dialog open={ticketId !== null} onOpenChange={(open) => !open && onClose()}>
            <DialogContent className="max-h-[90vh] max-w-2xl overflow-y-auto">
                <DialogHeader>
                    <DialogTitle className="flex items-center justify-between gap-2 pr-6">
                        <span className="text-lg font-bold">
                            {ticket ? `Ticket Details - #${ticket.ticket_number}` : 'Ticket Details'}
                        </span>
                        {ticket && (
                            <Button variant="ghost" size="sm" asChild className="text-xs text-muted-foreground hover:text-foreground">
                                <Link href={surface === 'crm' ? `/crm/tickets/${ticket.id}` : `/tickets/${ticket.id}`}>
                                    Full Page <ExternalLink className="ml-1.5 size-3.5" />
                                </Link>
                            </Button>
                        )}
                    </DialogTitle>
                </DialogHeader>

                {loading && !ticket ? (
                    <div className="space-y-3 py-6">
                        <div className="h-5 w-2/3 animate-pulse rounded bg-muted" />
                        <div className="h-20 w-full animate-pulse rounded bg-muted" />
                        <div className="h-12 w-full animate-pulse rounded bg-muted" />
                    </div>
                ) : error && !ticket ? (
                    <div className="flex flex-col items-start gap-3 rounded-xl border border-red-200 bg-red-50/60 p-4 text-xs text-red-700">
                        <p>{error}</p>
                        {ticketId !== null && (
                            <Button
                                type="button"
                                size="sm"
                                variant="outline"
                                onClick={() => void loadTicket(ticketId)}
                            >
                                Retry
                            </Button>
                        )}
                    </div>
                ) : ticket ? (
                    <div className="space-y-4">
                        {/* Badges */}
                        <div className="flex flex-wrap items-center gap-1.5">
                            <Badge tone={ticketStatusTone(ticket.status)}>{ticket.status_label}</Badge>
                            <Badge tone={priorityTone(ticket.priority)}>
                                {humanize(ticket.priority)} priority
                            </Badge>
                            <Badge tone="slate">{humanize(ticket.severity)} severity</Badge>
                            {ticket.sla_breached && <Badge tone="red">SLA Breached</Badge>}
                            {!ticket.sla_breached && ticket.sla_status === 'near_breach' && (
                                <Badge tone="amber">SLA Due Soon</Badge>
                            )}
                            {ticket.category && <Badge tone="blue">{ticket.category.name}</Badge>}
                        </div>

                        {/* Metadata grid */}
                        <div className="grid grid-cols-2 gap-3 rounded-xl border border-border bg-muted/20 p-3 text-xs sm:grid-cols-3">
                            <div>
                                <div className="text-muted-foreground">Type</div>
                                <div className="font-semibold text-foreground">{ticket.type?.name ?? '—'}</div>
                            </div>
                            <div>
                                <div className="text-muted-foreground">Assignee</div>
                                <div className="font-semibold text-foreground">{ticket.owner ?? 'Unassigned'}</div>
                            </div>
                            <div>
                                <div className="text-muted-foreground">Reporter</div>
                                <div className="font-semibold text-foreground">{ticket.reporter ?? '—'}</div>
                            </div>
                            <div>
                                <div className="text-muted-foreground">Department</div>
                                <div className="font-semibold text-foreground">{ticket.unit ?? '—'}</div>
                            </div>
                            <div>
                                <div className="text-muted-foreground">Customer</div>
                                <div className="font-semibold text-foreground">{ticket.customer?.label ?? '—'}</div>
                            </div>
                            <div>
                                <div className="text-muted-foreground">Assignees</div>
                                <div className="font-semibold text-foreground">
                                    {ticket.assignees.length > 0
                                        ? ticket.assignees.map((a) => a.name).join(', ')
                                        : '—'}
                                </div>
                            </div>
                        </div>

                        {/* Description */}
                        <div className="rounded-xl border border-border bg-card p-4 space-y-2 shadow-2xs">
                            <div className="text-sm font-bold text-foreground">Description</div>
                            <div className="text-sm text-foreground/90 whitespace-pre-wrap leading-relaxed">
                                {ticket.description || 'No description provided.'}
                            </div>
                        </div>

                        {/* Dynamic Fields */}
                        {ticket.field_values.length > 0 && (
                            <div className="rounded-xl border border-border bg-card p-3">
                                <div className="mb-2 text-xs font-semibold uppercase tracking-wide text-muted-foreground">
                                    Additional Details
                                </div>
                                <div className="grid grid-cols-2 gap-2 text-xs">
                                    {ticket.field_values.map((fv) => (
                                        <div key={fv.id}>
                                            <span className="text-muted-foreground">{fv.name}: </span>
                                            <span className="font-semibold text-foreground">{fv.value ?? '—'}</span>
                                        </div>
                                    ))}
                                </div>
                            </div>
                        )}

                        {/* Attachments */}
                        {ticket.attachments.length > 0 && (
                            <div className="space-y-1.5">
                                <div className="text-xs font-semibold uppercase tracking-wide text-muted-foreground">
                                    Attachments ({ticket.attachments.length})
                                </div>
                                <div className="flex flex-wrap gap-2">
                                    {ticket.attachments.map((att) => (
                                        <a
                                            key={att.id}
                                            href={att.download_url}
                                            className="inline-flex items-center gap-1.5 rounded-lg border border-border bg-card px-2.5 py-1 text-xs font-medium text-foreground hover:bg-muted"
                                        >
                                            <Paperclip className="size-3" />
                                            <span>{att.original_name}</span>
                                        </a>
                                    ))}
                                </div>
                            </div>
                        )}

                        {/* Quick Status Change */}
                        {payload?.can.changeStatus && payload.next_statuses.length > 0 && (
                            <form onSubmit={handleStatusChange} className="space-y-2">
                                <div className="flex flex-wrap items-center gap-2">
                                    <select
                                        value={nextStatus}
                                        onChange={(e) => {
                                            setNextStatus(e.target.value);
                                            setStatusError(null);
                                        }}
                                        className={`${inputClass} max-w-xs`}
                                    >
                                        {payload.next_statuses.map((s) => (
                                            <option key={s.key} value={s.key}>
                                                Move to: {s.label}
                                            </option>
                                        ))}
                                    </select>
                                    {requiresReason && (
                                        <input
                                            type="text"
                                            value={statusReason}
                                            onChange={(e) => setStatusReason(e.target.value)}
                                            placeholder="Reason required..."
                                            className={`${inputClass} max-w-xs`}
                                        />
                                    )}
                                    <Button type="submit" size="sm" variant="outline" disabled={submittingStatus}>
                                        {submittingStatus ? 'Updating...' : 'Update Status'}
                                    </Button>
                                </div>
                                {statusError && <p className="text-xs text-red-600">{statusError}</p>}
                            </form>
                        )}

                        {/* Inline Comments */}
                        <div className="space-y-2 border-t border-border pt-3">
                            <div className="text-xs font-semibold uppercase tracking-wide text-muted-foreground">
                                Discussion ({ticket.comments.length})
                            </div>
                            <div className="max-h-48 space-y-2 overflow-y-auto">
                                {ticket.comments.length === 0 ? (
                                    <p className="text-xs text-muted-foreground">No messages yet.</p>
                                ) : (
                                    ticket.comments.map((c) => (
                                        <div key={c.id} className="rounded-lg bg-muted/40 p-2.5 text-xs">
                                            <div className="mb-1 flex items-center justify-between text-[11px] text-muted-foreground">
                                                <span className="font-semibold text-foreground">{c.by ?? 'User'}</span>
                                                <span>{formatDateTime(c.at)}</span>
                                            </div>
                                            <p className="text-foreground whitespace-pre-wrap">{c.body}</p>
                                        </div>
                                    ))
                                )}
                            </div>

                            {payload?.can.comment && (
                                <form onSubmit={handlePostComment} className="space-y-1.5 pt-1">
                                    <div className="flex items-center gap-2">
                                        <input
                                            type="text"
                                            value={commentBody}
                                            onChange={(e) => {
                                                setCommentBody(e.target.value);
                                                setCommentError(null);
                                            }}
                                            placeholder="Type your message..."
                                            className={`${inputClass} flex-1`}
                                        />
                                        <Button
                                            type="submit"
                                            size="sm"
                                            disabled={submittingComment || !commentBody.trim()}
                                            className="bg-blue-600 px-5 text-white hover:bg-blue-700"
                                        >
                                            Post
                                        </Button>
                                    </div>
                                    {commentError && <p className="text-xs text-red-600">{commentError}</p>}
                                </form>
                            )}
                        </div>
                    </div>
                ) : null}
            </DialogContent>
        </Dialog>
    );
}
