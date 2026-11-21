import { FormEvent, ReactNode, useState } from 'react';
import { Link, router, useForm, usePage } from '@inertiajs/react';
import { CheckCircle2, Paperclip, Pencil, Trash2 } from 'lucide-react';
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
        category?: { id: number; name: string; code: string; color: string | null } | null;
        unit: string | null;
        project: { id: number; label: string } | null;
        task: { id: number; label: string } | null;
        customer?: { id: number; label: string } | null;
        reporter: string | null;
        owner: string | null;
        reviewer: string | null;
        assignees?: { id: number; name: string }[];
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
        field_values?: { id: number; definition_id: number; key: string | null; name: string | null; value: string | null }[];
        attachments?: {
            id: number;
            original_name: string;
            mime_type: string | null;
            size_bytes: number;
            kind: string;
            uploaded_by: string | null;
            created_at: string | null;
            download_url: string;
        }[];
        escalation_logs?: { id: number; rule_name: string | null; trigger_type: string | null; triggered_at: string | null }[];
        history: { id: number; from: string | null; to: string; reason: string | null; by: string | null; at: string | null }[];
        comments: {
            id: number;
            body: string;
            visibility?: 'public' | 'internal';
            mentioned_user_ids?: number[];
            by: string | null;
            at: string | null;
        }[];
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
    const [submittingStatus, setSubmittingStatus] = useState(false);
    const [justUpdatedStatus, setJustUpdatedStatus] = useState<string | null>(null);
    const comment = useForm<{ body: string; visibility: 'public' | 'internal' }>({
        body: '',
        visibility: 'public',
    });
    const base = `/tickets/${ticket.id}`;
    const [tab, setTab] = useTab(['overview', 'discussion', 'activity']);

    function changeStatus(event: FormEvent) {
        event.preventDefault();
        const selectedLabel = next_statuses.find((s) => s.key === status)?.label ?? status;
        setSubmittingStatus(true);
        router.post(
            `${base}/status`,
            { status, reason },
            {
                preserveScroll: true,
                onSuccess: () => {
                    setReason('');
                    setJustUpdatedStatus(selectedLabel);
                    setTimeout(() => setJustUpdatedStatus(null), 6000);
                },
                onFinish: () => setSubmittingStatus(false),
            },
        );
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
                        {ticket.category && <Badge tone="blue">{ticket.category.name}</Badge>}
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
                            <Detail label="Assignee">{ticket.owner}</Detail>
                            <Detail label="Reviewer">{ticket.reviewer}</Detail>
                            <Detail label="Assignees">
                                {ticket.assignees && ticket.assignees.length > 0
                                    ? ticket.assignees.map((a) => a.name).join(', ')
                                    : null}
                            </Detail>
                            <Detail label="Customer">{ticket.customer?.label}</Detail>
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
                    {(ticket.field_values ?? []).length > 0 && (
                        <Card title="Additional Details">
                            <dl className="grid gap-4 sm:grid-cols-3">
                                {(ticket.field_values ?? []).map((fv) => (
                                    <Detail key={fv.id} label={fv.name ?? fv.key ?? 'Field'}>
                                        {fv.value}
                                    </Detail>
                                ))}
                            </dl>
                        </Card>
                    )}
                    <Card title="Evidence & Attachments" description="Files up to 5MB attached to this ticket.">
                        <div className="space-y-3">
                            {(ticket.attachments ?? []).length === 0 ? (
                                <p className="text-sm text-muted-foreground">No attachments uploaded yet.</p>
                            ) : (
                                <ul className="divide-y divide-border rounded-lg border border-border">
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
                                            {can.update && (
                                                <button
                                                    type="button"
                                                    onClick={() =>
                                                        router.delete(`${base}/attachments/${att.id}`, {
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
                            {can.update && (
                                <label className="inline-flex cursor-pointer items-center gap-2 rounded-lg border border-dashed border-border bg-muted/30 px-3 py-2 text-xs font-semibold text-foreground hover:bg-muted/50">
                                    <Paperclip className="size-3.5" />
                                    <span>Upload Attachment (max 5MB)</span>
                                    <input
                                        type="file"
                                        className="hidden"
                                        onChange={(e) => {
                                            const file = e.target.files?.[0];
                                            if (!file) {
                                                return;
                                            }
                                            router.post(
                                                `${base}/attachments`,
                                                { attachment: file, kind: 'evidence' },
                                                { forceFormData: true, preserveScroll: true },
                                            );
                                            e.target.value = '';
                                        }}
                                    />
                                </label>
                            )}
                        </div>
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
                            {justUpdatedStatus && (
                                <div className="mb-4 flex items-center gap-2.5 rounded-xl border border-emerald-600/25 bg-emerald-500/10 p-3 text-sm font-semibold text-emerald-800 dark:text-emerald-400 animate-in fade-in slide-in-from-top-1" role="status">
                                    <CheckCircle2 className="size-4.5 shrink-0 text-emerald-600" />
                                    <span>Status successfully updated to &ldquo;{justUpdatedStatus}&rdquo;!</span>
                                </div>
                            )}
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
                                    <button type="submit" className={primaryButton} disabled={submittingStatus || !status}>
                                        {submittingStatus ? (
                                            <span className="inline-flex items-center gap-2">
                                                <span className="size-3.5 animate-spin rounded-full border-2 border-white border-t-transparent" />
                                                Updating status...
                                            </span>
                                        ) : (
                                            'Update status'
                                        )}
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
                            {ticket.comments.map((c) => {
                                const isInternal = c.visibility === 'internal';
                                return (
                                    <li
                                        key={c.id}
                                        className={`rounded-lg border p-3 ${
                                            isInternal ? 'border-amber-300 bg-amber-50/70' : 'border-slate-200'
                                        }`}
                                    >
                                        <div className="flex items-center justify-between gap-2">
                                            <p className="whitespace-pre-wrap text-slate-900">{c.body}</p>
                                            {isInternal && <Badge tone="amber">Internal Note</Badge>}
                                        </div>
                                        <p className="mt-1 text-xs text-slate-500">
                                            {c.by} · {formatDateTime(c.at)}
                                        </p>
                                    </li>
                                );
                            })}
                        </ul>
                        {can.comment && (
                            <form onSubmit={addComment} className="mt-4 space-y-3" noValidate>
                                <div className="inline-flex rounded-lg border border-slate-200 bg-slate-100 p-0.5 text-xs">
                                    <button
                                        type="button"
                                        onClick={() => comment.setData('visibility', 'public')}
                                        className={`rounded-md px-2.5 py-1 font-semibold ${
                                            comment.data.visibility === 'public'
                                                ? 'bg-white text-slate-900 shadow-2xs'
                                                : 'text-slate-600'
                                        }`}
                                    >
                                        Public Reply
                                    </button>
                                    <button
                                        type="button"
                                        onClick={() => comment.setData('visibility', 'internal')}
                                        className={`rounded-md px-2.5 py-1 font-semibold ${
                                            comment.data.visibility === 'internal'
                                                ? 'bg-amber-500 text-white shadow-2xs'
                                                : 'text-slate-600'
                                        }`}
                                    >
                                        Internal Note
                                    </button>
                                </div>
                                <Field
                                    label={comment.data.visibility === 'internal' ? 'Internal note (staff only · supports @Name mentions)' : 'Add a comment'}
                                    htmlFor="body"
                                    error={comment.errors.body}
                                >
                                    <textarea
                                        id="body"
                                        rows={3}
                                        className={inputClass}
                                        value={comment.data.body}
                                        onChange={(e) => comment.setData('body', e.target.value)}
                                    />
                                </Field>
                                <button type="submit" className={primaryButton} disabled={comment.processing}>
                                    {comment.data.visibility === 'internal' ? 'Save internal note' : 'Post comment'}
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
