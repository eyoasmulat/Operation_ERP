import { Head, Link, useForm } from '@inertiajs/react';
import type { FormEvent, ReactNode } from 'react';
import FlashMessage from '../../../components/common/flash-message';
import PageHeader from '../../../components/common/page-header';
import StatusBadge from '../../../components/common/status-badge';
import ButtonLink from '../../../components/ui/button-link';
import Select from '../../../components/ui/select';
import AppLayout from '../../../layouts/app-layout';
import TicketEditForm from '../../../components/crm/ticket-edit-form';

type Comment = {
    id: number;
    body: string;
    created_at: string;
    user?: { name: string } | null;
};

type Ticket = {
    id: number;
    number: string;
    subject: string;
    body: string | null;
    status: string;
    priority: string;
    created_at: string;
    customer?: { id: number } | null;
    creator?: { name: string } | null;
    assigned_to?: { name: string } | null;
    assigned_to_id: number | null;
    comments: Comment[];
};

type Props = {
    ticket: Ticket;
    customerName?: string | null;
    users: { id: number; name: string }[];
    allowedStatuses: { value: string; label: string }[];
};

function Detail({ label, children }: { label: string; children: ReactNode }) {
    return (
        <div>
            <dt className="text-sm text-slate-500">{label}</dt>
            <dd className="mt-1 text-sm text-slate-900">{children || '—'}</dd>
        </div>
    );
}

const capitalize = (value: string) => value.charAt(0).toUpperCase() + value.slice(1);

export default function TicketsShow({ ticket, customerName, allowedStatuses, users }: Props) {
    const statusForm = useForm({ status: '' });
    const commentForm = useForm({ body: '' });

    function changeStatus(e: FormEvent) {
        e.preventDefault();
        statusForm.patch(`/crm/tickets/${ticket.id}/status`, {
            preserveScroll: true,
            onSuccess: () => statusForm.reset(),
        });
    }

    function addComment(e: FormEvent) {
        e.preventDefault();
        commentForm.post(`/crm/tickets/${ticket.id}/comments`, {
            preserveScroll: true,
            onSuccess: () => commentForm.reset(),
        });
    }

    return (
        <>
            <Head title={ticket.number} />
            <PageHeader
                title={ticket.subject}
                description={ticket.number}
                actions={
                    <ButtonLink href="/crm/tickets" variant="secondary">
                        Back to tickets
                    </ButtonLink>
                }
            />
            <FlashMessage />

            <div className=" space-y-6">
                <section className="rounded-xl bg-white p-6 shadow-sm ring-1 ring-slate-200">
                    <dl className="grid gap-4 md:grid-cols-2">
                        <Detail label="Status">
                            <StatusBadge status={ticket.status} label={ticket.status.replace('_', ' ')} />
                        </Detail>
                        <Detail label="Priority">{capitalize(ticket.priority)}</Detail>
                        <Detail label="Customer">
                            {ticket.customer ? (
                                <Link
                                    href={`/crm/customers/${ticket.customer.id}`}
                                    className="text-indigo-600 hover:text-indigo-800"
                                >
                                    {customerName ?? 'View customer'}
                                </Link>
                            ) : (
                                '—'
                            )}
                        </Detail>
                        <Detail label="Assigned to">{ticket.assigned_to?.name}</Detail>
                        <Detail label="Created by">{ticket.creator?.name}</Detail>
                        <Detail label="Created">{new Date(ticket.created_at).toLocaleString()}</Detail>
                    </dl>
                    {ticket.body && <p className="mt-4 whitespace-pre-line text-sm text-slate-700">{ticket.body}</p>}
                </section>

                <section className="rounded-xl bg-white p-6 shadow-sm ring-1 ring-slate-200">
                    <h2 className="text-sm font-semibold text-slate-900">Change status</h2>
                      <section className="rounded-xl bg-white p-6 shadow-sm ring-1 ring-slate-200">
       <h2 className="text-sm font-semibold text-slate-900">Priority and assignee</h2>
       <TicketEditForm ticket={ticket} users={users} />
   </section>
                    <form onSubmit={changeStatus} className="mt-3 flex flex-wrap items-start gap-3">
                        <div>
                            <Select
                                aria-label="New status"
                                value={statusForm.data.status}
                                onChange={(e) => statusForm.setData('status', e.target.value)}
                                className="min-w-48 rounded-xl"
                            >
                                <option value="">Move to…</option>
                                {allowedStatuses.map(({ value, label }) => (
                                    <option key={value} value={value}>
                                        {capitalize(label)}
                                    </option>
                                ))}
                            </Select>
                            {statusForm.errors.status && (
                                <p className="mt-1 text-sm text-red-600">{statusForm.errors.status}</p>
                            )}
                        </div>
                        <button
                            type="submit"
                            disabled={statusForm.processing || statusForm.data.status === ''}
                            className="rounded-xl bg-brand-teal px-4 py-2 text-sm font-medium text-white hover:bg-brand-teal-hover disabled:opacity-50"
                        >
                            Update status
                        </button>
                    </form>
                </section>

                <section className="rounded-xl bg-white p-6 shadow-sm ring-1 ring-slate-200">
                    <h2 className="text-sm font-semibold text-slate-900">Comments</h2>
                    <form onSubmit={addComment} className="mt-3 space-y-3">
                        <textarea
                            aria-label="Add a comment"
                            rows={3}
                            value={commentForm.data.body}
                            onChange={(e) => commentForm.setData('body', e.target.value)}
                            placeholder="Write a comment…"
                            className="w-full rounded-xl border border-slate-300 px-3 py-2 text-sm"
                        />
                        {commentForm.errors.body && <p className="text-sm text-red-600">{commentForm.errors.body}</p>}
                        <button
                            type="submit"
                            disabled={commentForm.processing || commentForm.data.body.trim() === ''}
                            className="rounded-xl bg-brand-teal px-4 py-2 text-sm font-medium text-white hover:bg-brand-teal-hover disabled:opacity-50"
                        >
                            Add comment
                        </button>
                    </form>

                    <ul className="mt-6 space-y-4">
                        {ticket.comments.length === 0 && <li className="text-sm text-slate-500">No comments yet.</li>}
                        {ticket.comments.map((comment) => (
                            <li key={comment.id} className="border-t border-slate-100 pt-4 first:border-t-0 first:pt-0">
                                <p className="text-xs text-slate-500">
                                    {comment.user?.name ?? 'Unknown'} · {new Date(comment.created_at).toLocaleString()}
                                </p>
                                <p className="mt-1 whitespace-pre-line text-sm text-slate-800">{comment.body}</p>
                            </li>
                        ))}
                    </ul>
                </section>
            </div>
        </>
    );
}

TicketsShow.layout = (page: ReactNode) => <AppLayout>{page}</AppLayout>;
