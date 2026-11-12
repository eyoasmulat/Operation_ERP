import { FormEvent, ReactNode, useState } from 'react';
import { Link, router, useForm, usePage } from '@inertiajs/react';
import { Pencil } from 'lucide-react';
import AccessShell from '../../components/access/access-shell';
import DetailHeader, { Avatar } from '../../components/common/detail-header';
import { Button } from '../../components/shadcn/button';
import { useTab } from '../../hooks/use-tab';
import { Badge, Card, Field, formatDateTime, inputClass, linkButton, primaryButton } from '../../components/access/ui';
import { humanize, priorityTone } from '../../lib/projects';
import { ticketStatusTone } from '../../lib/tickets';
import AuditHistory from '../../components/audit/audit-history';
import LinkedDocuments from '../../components/documents/linked-documents';

type TicketShowProps = {
    ticket: {
        id: number;
        ticket_number: string;
        title: string;
        description: string | null;
        status: string;
        status_label: string;
        severity: string;
        priority: string;
        type: { id: number; name: string; code: string; kind: string } | null;
        unit: string | null;
        project: { id: number; label: string } | null;
        task: { id: number; label: string } | null;
        reporter: string | null;
        owner: string | null;
        reviewer: string | null;
        reported_on: string | null;
        target_resolution_on: string | null;
        likelihood: string | null;
        impact: string | null;
        investigation_notes: string | null;
        root_cause: string | null;
        resolution: string | null;
        closure_notes: string | null;
        overdue: boolean;
        closed: boolean;
        first_response_due_at?: string | null;
        first_responded_at?: string | null;
        resolution_due_at?: string | null;
        sla_status?: string | null;
        sla_breached?: boolean;
        sla_breached_at?: string | null;
        is_response_breached?: boolean;
        is_resolution_breached?: boolean;
        history: { id: number; from: string | null; to: string; reason: string | null; by: string | null; at: string | null }[];
        comments: { id: number; body: string; by: string | null; at: string | null }[];
    };
    next_statuses: { key: string; label: string }[];
    can: { update: boolean; changeStatus: boolean; comment: boolean };
};

function Detail({ label, children }: { label: string; children: ReactNode }) {
    return (
        <div>
            <dt className="text-xs font-medium uppercase tracking-wide text-slate-500">{label}</dt>
            <dd className="mt-1 text-sm text-slate-900">{children || <span className="text-slate-400">Not set</span>}</dd>
        </div>
    );
}

export default function TicketShow() {
    const { ticket, next_statuses, can } = usePage<TicketShowProps>().props;
    const [status, setStatus] = useState(next_statuses[0]?.key ?? '');
    const [reason, setReason] = useState('');
    const comment = useForm({ body: '' });
    const base = `/tickets/${ticket.id}`;
    const [tab, setTab] = useTab(['overview', 'discussion', 'activity']);

    function changeStatus(event: FormEvent) {
        event.preventDefault();
        router.post(`${base}/status`, { status, reason }, { preserveScroll: true, onSuccess: () => setReason('') });
    }

    function addComment(event: FormEvent) {
        event.preventDefault();
        comment.post(`${base}/comments`, { preserveScroll: true, onSuccess: () => comment.reset() });
    }

    return (
        <AccessShell title={ticket.title} hideHeader>
            <DetailHeader
                breadcrumbs={[
                    { label: 'Operations' },
                    { label: 'Tickets, Issues & Risks', href: '/tickets' },
                    ...(ticket.project ? [{ label: ticket.project.label, href: `/projects/${ticket.project.id}` }] : []),
                    { label: ticket.ticket_number },
                ]}
                avatar={ticket.type?.name ?? ticket.title}
                title={ticket.title}
                badges={
                    <>
                        <Badge tone={ticketStatusTone(ticket.status)}>{ticket.status_label}</Badge>
                        <Badge tone={priorityTone(ticket.priority)}>{humanize(ticket.priority)} priority</Badge>
                        {ticket.overdue && <Badge tone="red">overdue</Badge>}
                        {ticket.sla_breached && <Badge tone="red">SLA Breached</Badge>}
                        {!ticket.sla_breached && ticket.sla_status === 'near_breach' && <Badge tone="amber">SLA Due Soon</Badge>}
                        {!ticket.sla_breached && ticket.sla_status === 'within_sla' && <Badge tone="teal">SLA On Track</Badge>}
                        {ticket.type && <Badge tone="slate">{ticket.type.name}</Badge>}
                    </>
                }
                meta={
                    <>
                        <span className="font-mono text-xs">{ticket.ticket_number}</span>
                        {ticket.reported_on && <> · Reported {ticket.reported_on}</>}
                        {ticket.target_resolution_on && <> · Target {ticket.target_resolution_on}</>}
                    </>
                }
                actions={
                    <>
                        {ticket.owner && (
                            <span className="inline-flex items-center gap-2 text-sm text-muted-foreground">
                                <Avatar name={ticket.owner} /> {ticket.owner}
                            </span>
                        )}
                        {can.update && (
                            <Button variant="outline" asChild>
                                <Link href={`${base}/edit`}>
                                    <Pencil /> Edit
                                </Link>
                            </Button>
                        )}
                    </>
                }
                tabs={[
                    { key: 'overview', label: 'Overview' },
                    { key: 'discussion', label: 'Discussion', count: ticket.comments.length },
                    { key: 'activity', label: 'Activity', count: ticket.history.length },
                ]}
                activeTab={tab}
                onTabChange={setTab}
            />

            {tab === 'overview' && (
                <>
                    <Card title="Details">
                        <dl className="grid gap-4 sm:grid-cols-3">
                            <Detail label="Severity">{humanize(ticket.severity)}</Detail>
                            <Detail label="Reporter">{ticket.reporter}</Detail>
                            <Detail label="Owner">{ticket.owner}</Detail>
                            <Detail label="Reviewer">{ticket.reviewer}</Detail>
                            <Detail label="Unit">{ticket.unit}</Detail>
                            <Detail label="Reported on">{ticket.reported_on}</Detail>
                            <Detail label="Target resolution">{ticket.target_resolution_on}</Detail>
                            <Detail label="Project">
                                {ticket.project && (
                                    <Link href={`/projects/${ticket.project.id}`} className={linkButton}>
                                        {ticket.project.label}
                                    </Link>
                                )}
                            </Detail>
                            <Detail label="Task">
                                {ticket.task && (
                                    <Link href={`/tasks/${ticket.task.id}`} className={linkButton}>
                                        {ticket.task.label}
                                    </Link>
                                )}
                            </Detail>
                            {ticket.type?.kind === 'risk' && (
                                <>
                                    <Detail label="Likelihood">{ticket.likelihood ? humanize(ticket.likelihood) : null}</Detail>
                                    <Detail label="Impact">{ticket.impact ? humanize(ticket.impact) : null}</Detail>
                                </>
                            )}
                            <div className="sm:col-span-3">
                                <Detail label="Description">{ticket.description}</Detail>
                            </div>
                        </dl>
                    </Card>
                    <Card title="SLA Targets & Performance" description="Service level agreement milestones for response and resolution.">
                        <dl className="grid gap-4 sm:grid-cols-4">
                            <Detail label="First Response Target">
                                {ticket.first_response_due_at ? formatDateTime(ticket.first_response_due_at) : 'Not specified'}
                            </Detail>
                            <Detail label="First Responded At">
                                {ticket.first_responded_at ? (
                                    <span className={ticket.is_response_breached ? "font-semibold text-rose-600" : "text-emerald-700"}>
                                        {formatDateTime(ticket.first_responded_at)} {ticket.is_response_breached ? '(Breached)' : '(Met)'}
                                    </span>
                                ) : ticket.is_response_breached ? (
                                    <span className="font-semibold text-rose-600">Pending response (Breached)</span>
                                ) : (
                                    <span className="text-slate-600">Pending response</span>
                                )}
                            </Detail>
                            <Detail label="Resolution Target">
                                {ticket.resolution_due_at ? formatDateTime(ticket.resolution_due_at) : (ticket.target_resolution_on ?? 'Not specified')}
                            </Detail>
                            <Detail label="Overall SLA Status">
                                {ticket.sla_breached ? (
                                    <Badge tone="red">Breached</Badge>
                                ) : ticket.sla_status === 'near_breach' ? (
                                    <Badge tone="amber">Near Breach</Badge>
                                ) : (
                                    <Badge tone="teal">Within SLA</Badge>
                                )}
                            </Detail>
                        </dl>
                    </Card>
                    {(ticket.investigation_notes || ticket.root_cause || ticket.resolution || ticket.closure_notes) && (
                        <Card title="Investigation and resolution">
                            <dl className="grid gap-4 sm:grid-cols-2">
                                <div className="sm:col-span-2">
                                    <Detail label="Investigation notes">{ticket.investigation_notes}</Detail>
                                </div>
                                <Detail label="Root cause">{ticket.root_cause}</Detail>
                                <Detail label="Resolution">{ticket.resolution}</Detail>
                                <div className="sm:col-span-2">
                                    <Detail label="Closure notes">{ticket.closure_notes}</Detail>
                                </div>
                            </dl>
                        </Card>
                    )}
                    {can.changeStatus && next_statuses.length > 0 && (
                        <Card title="Change status">
                            <form onSubmit={changeStatus} className="grid gap-4 sm:grid-cols-2" noValidate>
                                <Field label="Next status" htmlFor="status">
                                    <select id="status" className={inputClass} value={status} onChange={(e) => setStatus(e.target.value)}>
                                        {next_statuses.map((s) => (
                                            <option key={s.key} value={s.key}>
                                                {s.label}
                                            </option>
                                        ))}
                                    </select>
                                </Field>
                                <Field label="Reason (when required)" htmlFor="reason">
                                    <input id="reason" className={inputClass} value={reason} onChange={(e) => setReason(e.target.value)} />
                                </Field>
                                <div className="sm:col-span-2">
                                    <button type="submit" className={primaryButton}>
                                        Update status
                                    </button>
                                </div>
                            </form>
                        </Card>
                    )}
                </>
            )}

            {tab === 'discussion' && (
                <>
                    <Card title="Comments">
                        <ul className="space-y-3 text-sm">
                            {ticket.comments.length === 0 && <li className="text-slate-500">No comments yet.</li>}
                            {ticket.comments.map((c) => (
                                <li key={c.id} className="rounded-lg border border-slate-200 p-3">
                                    <p className="text-slate-900">{c.body}</p>
                                    <p className="mt-1 text-xs text-slate-500">
                                        {c.by} · {formatDateTime(c.at)}
                                    </p>
                                </li>
                            ))}
                        </ul>
                        {can.comment && (
                            <form onSubmit={addComment} className="mt-4" noValidate>
                                <Field label="Add a comment" htmlFor="body" error={comment.errors.body}>
                                    <textarea id="body" rows={3} className={inputClass} value={comment.data.body} onChange={(e) => comment.setData('body', e.target.value)} />
                                </Field>
                                <button type="submit" className={`${primaryButton} mt-3`} disabled={comment.processing}>
                                    Post comment
                                </button>
                            </form>
                        )}
                    </Card>
                </>
            )}

            {tab === 'activity' && (
                <>
                    {ticket.history.length === 0 && <Card>No status changes yet.</Card>}
                    {ticket.history.length > 0 && (
                        <Card title="Status history">
                            <ul className="space-y-1 text-sm text-slate-700">
                                {ticket.history.map((h) => (
                                    <li key={h.id}>
                                        <span className="font-mono text-xs text-slate-500">{formatDateTime(h.at)}</span>{' '}
                                        {h.from ? `${h.from} → ${h.to}` : h.to}
                                        {h.by ? ` by ${h.by}` : ''}
                                        {h.reason ? ` — ${h.reason}` : ''}
                                    </li>
                                ))}
                            </ul>
                        </Card>
                    )}
                </>
            )}
            <LinkedDocuments type="ticket" id={ticket.id} />
            <AuditHistory type="ticket" id={ticket.id} />
        </AccessShell>
    );
}
