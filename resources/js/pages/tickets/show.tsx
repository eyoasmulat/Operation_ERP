import { FormEvent, ReactNode, useState } from 'react';
import { Link, router, useForm, usePage } from '@inertiajs/react';
import AccessShell from '../../components/access/access-shell';
import { Badge, Card, Field, formatDateTime, inputClass, linkButton, primaryButton } from '../../components/access/ui';
import { humanize, priorityTone } from '../../lib/projects';
import { ticketStatusTone } from '../../lib/tickets';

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

    function changeStatus(event: FormEvent) {
        event.preventDefault();
        router.post(`${base}/status`, { status, reason }, { preserveScroll: true, onSuccess: () => setReason('') });
    }

    function addComment(event: FormEvent) {
        event.preventDefault();
        comment.post(`${base}/comments`, { preserveScroll: true, onSuccess: () => comment.reset() });
    }

    return (
        <AccessShell title={ticket.title}>
            <div className="flex flex-wrap items-center gap-3 text-sm">
                <Link href="/tickets" className="font-medium text-indigo-600 hover:text-indigo-800">
                    Back to tickets
                </Link>
                <span className="font-mono text-xs text-slate-500">{ticket.ticket_number}</span>
                <Badge tone={ticketStatusTone(ticket.status)}>{ticket.status_label}</Badge>
                <Badge tone={priorityTone(ticket.priority)}>{humanize(ticket.priority)} priority</Badge>
                {ticket.overdue && <Badge tone="red">overdue</Badge>}
                {ticket.type && <Badge tone="slate">{ticket.type.name}</Badge>}
                {can.update && (
                    <Link href={`${base}/edit`} className={linkButton}>
                        Edit
                    </Link>
                )}
            </div>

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
        </AccessShell>
    );
}
