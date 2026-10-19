import { FormEvent, useState } from 'react';
import { Link, router, usePage } from '@inertiajs/react';
import AccessShell from '../../components/access/access-shell';
import { Badge, Card, dangerButton, inputClass, primaryButton } from '../../components/access/ui';

type ShowProps = {
    leave: {
        id: number;
        employee: { id: number; name: string; number: string; unit: string | null; archived: boolean };
        type: string;
        start_date: string;
        end_date: string;
        days: number;
        is_half_day: boolean;
        reason: string | null;
        status: string;
        requested_by: string | null;
        reviewed_by: string | null;
        reviewed_at: string | null;
        review_comment: string | null;
        created_at: string | null;
    };
    balance: { entitlement: number | null; used: number; pending: number; remaining: number | null } | null;
    events: { id: number; action: string; from_status: string | null; to_status: string; actor: string | null; comment: string | null; at: string | null }[];
    can: { decide: boolean; cancel: boolean };
};

const tone = (status: string): 'green' | 'amber' | 'red' | 'slate' => (status === 'approved' ? 'green' : status === 'pending' ? 'amber' : status === 'rejected' ? 'red' : 'slate');

export default function LeaveShow() {
    const { leave, balance, events, can } = usePage<ShowProps>().props;
    const [comment, setComment] = useState('');
    const [reason, setReason] = useState('');
    const [busy, setBusy] = useState(false);
    const [error, setError] = useState('');

    function decide(action: 'approve' | 'reject') {
        if (action === 'reject' && comment.trim() === '') {
            setError('Please give a reason for rejecting the request.');
            return;
        }

        setError('');
        router.post(`/leave/${leave.id}/${action}`, { comment }, { preserveScroll: true, onStart: () => setBusy(true), onFinish: () => setBusy(false) });
    }

    function cancel(event: FormEvent<HTMLFormElement>) {
        event.preventDefault();
        router.post(`/leave/${leave.id}/cancel`, { reason }, { preserveScroll: true, onStart: () => setBusy(true), onFinish: () => setBusy(false) });
    }

    return (
        <AccessShell title={`Leave: ${leave.employee.name}`}>
            <Link href="/leave" className="text-sm font-medium text-indigo-600 hover:text-indigo-800">
                Back to leave
            </Link>

            <Card>
                <dl className="grid gap-4 text-sm sm:grid-cols-2">
                    <div>
                        <dt className="text-slate-500">Employee</dt>
                        <dd className="text-slate-900">
                            {leave.employee.name} ({leave.employee.number}){leave.employee.unit !== null && ` · ${leave.employee.unit}`} {leave.employee.archived && <Badge tone="amber">archived</Badge>}
                        </dd>
                    </div>
                    <div>
                        <dt className="text-slate-500">Status</dt>
                        <dd>
                            <Badge tone={tone(leave.status)}>{leave.status}</Badge>
                        </dd>
                    </div>
                    <div>
                        <dt className="text-slate-500">Type</dt>
                        <dd className="text-slate-900">{leave.type}</dd>
                    </div>
                    <div>
                        <dt className="text-slate-500">Dates</dt>
                        <dd className="text-slate-900">
                            {leave.start_date}
                            {leave.start_date !== leave.end_date && ` to ${leave.end_date}`} · {leave.is_half_day ? 'half day' : `${leave.days} working day(s)`}
                        </dd>
                    </div>
                    <div className="sm:col-span-2">
                        <dt className="text-slate-500">Reason</dt>
                        <dd className="whitespace-pre-line text-slate-900">{leave.reason ?? 'None given.'}</dd>
                    </div>
                    {leave.reviewed_by !== null && (
                        <div className="sm:col-span-2">
                            <dt className="text-slate-500">Decision</dt>
                            <dd className="text-slate-900">
                                {leave.status} by {leave.reviewed_by}
                                {leave.reviewed_at !== null && ` on ${new Date(leave.reviewed_at).toLocaleString()}`}
                                {leave.review_comment !== null && `: ${leave.review_comment}`}
                            </dd>
                        </div>
                    )}
                    {balance !== null && (
                        <div className="sm:col-span-2">
                            <dt className="text-slate-500">Balance for this type ({leave.start_date.slice(0, 4)})</dt>
                            <dd className="text-slate-900">
                                {balance.remaining === null ? 'No limit' : `${balance.remaining} left`} · used {balance.used} · pending {balance.pending}
                            </dd>
                        </div>
                    )}
                </dl>
            </Card>

            {can.decide && (
                <Card title="Decision" description="Approving checks the balance again. Rejecting needs a reason.">
                    <label htmlFor="comment" className="mb-1 block text-sm font-medium text-slate-700">
                        Comment
                    </label>
                    <textarea id="comment" rows={3} className={inputClass} value={comment} onChange={(event) => setComment(event.target.value)} />
                    {error !== '' && (
                        <p role="alert" className="mt-1 text-sm text-red-600">
                            {error}
                        </p>
                    )}
                    <div className="mt-4 flex items-center gap-4">
                        <button type="button" className={primaryButton} disabled={busy} onClick={() => decide('approve')}>
                            Approve
                        </button>
                        <button type="button" className={dangerButton} disabled={busy} onClick={() => decide('reject')}>
                            Reject
                        </button>
                    </div>
                </Card>
            )}

            {can.cancel && (
                <Card title="Cancel this request">
                    <form onSubmit={cancel} className="space-y-3">
                        <label htmlFor="reason" className="block text-sm font-medium text-slate-700">
                            Reason (optional)
                        </label>
                        <input id="reason" className={inputClass} value={reason} onChange={(event) => setReason(event.target.value)} />
                        <button type="submit" className={dangerButton} disabled={busy}>
                            Cancel request
                        </button>
                    </form>
                </Card>
            )}

            <Card title="History">
                <ol className="space-y-3 text-sm">
                    {events.map((event) => (
                        <li key={event.id} className="border-l-2 border-slate-200 pl-3">
                            <p className="text-slate-900">
                                <span className="font-medium">{event.action.replace('_', ' ')}</span> by {event.actor ?? 'someone who has since been removed'}
                                {event.at !== null && <span className="text-slate-500"> · {new Date(event.at).toLocaleString()}</span>}
                            </p>
                            {event.comment !== null && <p className="text-slate-600">{event.comment}</p>}
                        </li>
                    ))}
                </ol>
            </Card>
        </AccessShell>
    );
}
