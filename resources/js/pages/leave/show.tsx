import { FormEvent, useState } from 'react';
import { Link, router, usePage } from '@inertiajs/react';
import { FileText } from 'lucide-react';
import AccessShell from '@/components/access/access-shell';
import AuditHistory from '@/components/audit/audit-history';
import { initialsOf } from '@/components/common/detail-header';
import BalanceBar from '@/components/hr/balance-bar';
import {
    AlertDialog,
    AlertDialogCancel,
    AlertDialogContent,
    AlertDialogDescription,
    AlertDialogFooter,
    AlertDialogHeader,
    AlertDialogTitle,
} from '@/components/shadcn/alert-dialog';
import { Button } from '@/components/shadcn/button';
import { Input } from '@/components/shadcn/input';
import { Label } from '@/components/shadcn/label';
import { Textarea } from '@/components/shadcn/textarea';
import { cn } from '@/lib/utils';

type ShowProps = {
    leave: {
        id: number;
        employee: { id: number; name: string; number: string; unit: string | null; archived: boolean };
        type: string;
        day_counting: string;
        start_date: string;
        end_date: string;
        actual_return_date: string | null;
        days: number;
        is_half_day: boolean;
        reason: string | null;
        attachment_name: string | null;
        status: string;
        requested_by: string | null;
        reviewed_by: string | null;
        reviewed_at: string | null;
        review_comment: string | null;
        created_at: string | null;
        approver?: string | null;
    };
    balance: { entitlement: number | null; used: number; pending: number; remaining: number | null } | null;
    events: { id: number; action: string; from_status: string | null; to_status: string; actor: string | null; comment: string | null; at: string | null }[];
    can: { decide: boolean; cancel: boolean; record_return: boolean; download_attachment: boolean };
};

const dayText = (value: number) => (Number.isInteger(value) ? String(value) : value.toFixed(1));
const date = (value: string, options: Intl.DateTimeFormatOptions) => new Date(`${value}T00:00:00`).toLocaleDateString('en-GB', options);
const stamp = (value: string) => new Date(value).toLocaleString('en-GB', { day: 'numeric', month: 'short', year: 'numeric', hour: '2-digit', minute: '2-digit' });

const STATUS_STYLES: Record<string, string> = {
    pending: 'bg-brand-amber-soft text-brand-amber-ink',
    approved: 'bg-emerald-50 text-emerald-700',
    rejected: 'bg-red-50 text-red-700',
    cancelled: 'bg-muted text-muted-foreground',
};

const EVENT_TITLES: Record<string, string> = {
    submitted: 'Request submitted',
    auto_approved: 'Recorded and approved automatically',
    approved: 'Approved',
    rejected: 'Rejected',
    cancelled: 'Request cancelled',
    returned: 'Early return recorded',
};

const EVENT_DOTS: Record<string, string> = { rejected: 'bg-red-500', cancelled: 'bg-slate-400' };

const card = 'rounded-2xl border border-border bg-card p-6 shadow-xs';

export default function LeaveShow() {
    const { leave, balance, events, can } = usePage<ShowProps>().props;
    const [comment, setComment] = useState('');
    const [reason, setReason] = useState('');
    const [returnDate, setReturnDate] = useState(leave.end_date);
    const [returnNote, setReturnNote] = useState('');
    const [busy, setBusy] = useState(false);
    const [error, setError] = useState('');
    const [cancelling, setCancelling] = useState(false);

    const dayLabel = leave.day_counting === 'calendar_days' ? 'calendar' : 'working';
    const firstName = leave.employee.name.split(' ')[0];
    const requestedOn = leave.created_at ? date(leave.created_at.slice(0, 10), { day: 'numeric', month: 'short', year: 'numeric' }) : null;
    const sameDay = leave.start_date === leave.end_date;

    const dates = sameDay
        ? date(leave.start_date, { day: 'numeric', month: 'short', year: 'numeric' })
        : `${date(leave.start_date, { day: 'numeric' })} to ${date(leave.end_date, { day: 'numeric', month: 'short', year: 'numeric' })}`;

    const post = (path: string, data: Record<string, unknown>, onSuccess?: () => void) =>
        router.post(`/leave/${leave.id}/${path}`, data as never, { preserveScroll: true, onStart: () => setBusy(true), onFinish: () => setBusy(false), onSuccess });

    function decide(action: 'approve' | 'reject') {
        if (action === 'reject' && comment.trim() === '') {
            setError('Please give a reason for rejecting the request.');
            return;
        }

        setError('');
        post(action, { comment });
    }

    function recordReturn(event: FormEvent<HTMLFormElement>) {
        event.preventDefault();
        post('return', { return_date: returnDate, note: returnNote });
    }

    const typeName = leave.type.replace(/\s+leave$/i, '');

    return (
        <AccessShell
            title="Leave request"
            description={`Requested${requestedOn ? ` on ${requestedOn}` : ''} by ${leave.requested_by ?? leave.employee.name}.`}
            breadcrumbs={[{ label: 'HR' }, { label: 'Leave', href: '/leave' }, { label: leave.employee.name }]}
            actions={
                <Button variant="outline" asChild>
                    <Link href="/leave">Back to leave</Link>
                </Button>
            }
        >
            <div className="grid items-start gap-6 xl:grid-cols-[minmax(0,1fr)_320px]">
                <div className="space-y-5">
                    <section className={card} aria-label="Request details">
                        <div className="flex flex-wrap items-start justify-between gap-3">
                            <div className="flex items-center gap-4">
                                <span className="grid size-14 shrink-0 place-items-center rounded-full bg-secondary text-lg font-bold text-secondary-foreground">{initialsOf(leave.employee.name)}</span>
                                <div>
                                    <p className="text-2xl leading-tight font-bold tracking-tight">{leave.employee.name}</p>
                                    <p className="text-sm text-muted-foreground">
                                        {leave.employee.number}
                                        {leave.employee.unit !== null && ` · ${leave.employee.unit}`}
                                        {leave.employee.archived && ' · archived'}
                                    </p>
                                </div>
                            </div>
                            <span className={cn('inline-flex h-7 items-center gap-1.5 rounded-full px-3 text-sm font-semibold capitalize', STATUS_STYLES[leave.status] ?? STATUS_STYLES.cancelled)}>
                                <span aria-hidden className="size-1.5 rounded-full bg-current" />
                                {leave.status}
                            </span>
                        </div>

                        <dl className="mt-5 grid gap-x-6 gap-y-4 border-t border-border pt-5 sm:grid-cols-2 lg:grid-cols-4">
                            {[
                                ['Type', leave.type],
                                ['Dates', dates],
                                ['Duration', leave.is_half_day ? 'Half day' : `${dayText(leave.days)} ${dayLabel} ${leave.days === 1 ? 'day' : 'days'}`],
                                ['Half day', leave.is_half_day ? 'Yes' : 'No'],
                            ].map(([label, value]) => (
                                <div key={label}>
                                    <dt className="text-xs font-semibold tracking-wide text-muted-foreground uppercase">{label}</dt>
                                    <dd className="mt-1 text-[17px] font-bold">{value}</dd>
                                </div>
                            ))}
                        </dl>

                        {leave.actual_return_date !== null && <p className="mt-4 text-sm text-muted-foreground">Returned on {date(leave.actual_return_date, { weekday: 'short', day: 'numeric', month: 'short', year: 'numeric' })}.</p>}

                        <div className="mt-5 rounded-xl bg-background px-5 py-4">
                            <p className="text-xs font-semibold tracking-wide text-muted-foreground uppercase">Reason</p>
                            <p className="mt-1 text-[15px] whitespace-pre-line">{leave.reason ?? 'None given.'}</p>
                        </div>

                        {can.download_attachment && leave.attachment_name !== null && (
                            <a href={`/leave/${leave.id}/attachment`} className="mt-4 inline-flex items-center gap-2 text-sm font-semibold text-primary hover:underline">
                                <FileText className="size-4" /> {leave.attachment_name}
                            </a>
                        )}

                        {leave.reviewed_by !== null && (
                            <p className="mt-4 text-sm text-muted-foreground">
                                <span className="font-semibold text-foreground capitalize">{leave.status}</span> by {leave.reviewed_by}
                                {leave.reviewed_at !== null && ` on ${stamp(leave.reviewed_at)}`}
                                {leave.review_comment !== null && `: ${leave.review_comment}`}
                            </p>
                        )}
                    </section>

                    <section className={card} aria-label="History">
                        <h2 className="text-lg font-bold tracking-tight">History</h2>

                        <ol className="mt-4">
                            {events.map((event, index) => {
                                const last = index === events.length - 1 && leave.status !== 'pending';

                                return (
                                    <li key={event.id} className="relative pb-5 pl-7 last:pb-0">
                                        {!last && <span aria-hidden className="absolute top-4 bottom-0 left-[7px] w-0.5 bg-border" />}
                                        <span aria-hidden className={cn('absolute top-1 left-0 size-4 rounded-full', EVENT_DOTS[event.action] ?? 'bg-primary')} />
                                        <p className="font-bold">{EVENT_TITLES[event.action] ?? event.action.replace(/_/g, ' ')}</p>
                                        <p className="text-sm text-muted-foreground">
                                            {event.actor ?? 'Someone who has since been removed'}
                                            {event.at !== null && ` · ${stamp(event.at)}`}
                                        </p>
                                        {event.comment !== null && <p className="mt-1 text-sm">{event.comment}</p>}
                                    </li>
                                );
                            })}

                            {leave.status === 'pending' && (
                                <li className="relative pl-7">
                                    <span aria-hidden className="absolute top-1 left-0 size-4 rounded-full bg-brand-amber" />
                                    <p className="font-bold">Waiting for a decision</p>
                                    <p className="text-sm text-muted-foreground">Pending{leave.approver ? ` · ${leave.approver}` : ''}</p>
                                </li>
                            )}
                        </ol>
                    </section>

                    <AuditHistory type="leave_request" id={leave.id} />
                </div>

                <aside className="space-y-5">
                    {balance !== null && (
                        <section className={card} aria-label={`${typeName} balance`}>
                            <h2 className="text-lg font-bold tracking-tight">{typeName} balance</h2>
                            <div className="mt-3 flex items-baseline justify-between gap-2">
                                <p className="text-3xl font-bold tracking-tight">{balance.remaining === null ? 'No limit' : `${dayText(balance.remaining)} left`}</p>
                                {balance.entitlement !== null && <p className="text-sm text-muted-foreground">of {dayText(balance.entitlement)} days</p>}
                            </div>
                            {balance.entitlement !== null && <BalanceBar className="mt-3" total={balance.entitlement} used={balance.used} pending={balance.pending} label={`${typeName} balance`} />}
                            <dl className="mt-4 space-y-2 text-[15px]">
                                <div className="flex justify-between">
                                    <dt className="text-muted-foreground">Used</dt>
                                    <dd className="font-bold">{dayText(balance.used)}</dd>
                                </div>
                                <div className="flex justify-between">
                                    <dt className="text-muted-foreground">Pending</dt>
                                    <dd className="font-bold">{dayText(balance.pending)}</dd>
                                </div>
                            </dl>
                        </section>
                    )}

                    {can.decide && (
                        <section className={card} aria-label="Decision">
                            <h2 className="text-lg font-bold tracking-tight">Decision</h2>
                            <p className="mt-1 text-sm text-muted-foreground">Approving checks the balance again. Rejecting needs a reason.</p>

                            <Label htmlFor="comment" className="mt-4">
                                Comment
                            </Label>
                            <Textarea id="comment" rows={4} className="min-h-28" placeholder={`Add a note for ${firstName}`} value={comment} onChange={(event) => setComment(event.target.value)} />
                            {error !== '' && (
                                <p role="alert" className="mt-1.5 text-sm text-destructive">
                                    {error}
                                </p>
                            )}

                            <div className="mt-4 grid grid-cols-2 gap-3">
                                <Button type="button" size="lg" disabled={busy} onClick={() => decide('approve')}>
                                    Approve
                                </Button>
                                <Button type="button" size="lg" variant="outline" className="border-red-200 text-red-700 hover:bg-red-50 hover:text-red-700" disabled={busy} onClick={() => decide('reject')}>
                                    Reject
                                </Button>
                            </div>
                        </section>
                    )}

                    {can.record_return && (
                        <section className={card} aria-label="Record early return">
                            <h2 className="text-lg font-bold tracking-tight">Record early return</h2>
                            <p className="mt-1 text-sm text-muted-foreground">Shortens the leave to the last day taken. Unused days return to the balance.</p>

                            <form onSubmit={recordReturn} className="mt-4 space-y-3">
                                <div>
                                    <Label htmlFor="return_date">Last day of leave taken</Label>
                                    <Input id="return_date" type="date" min={leave.start_date} max={leave.end_date} value={returnDate} onChange={(event) => setReturnDate(event.target.value)} />
                                </div>
                                <div>
                                    <Label htmlFor="return_note">
                                        Note <span className="font-normal text-muted-foreground">(optional)</span>
                                    </Label>
                                    <Input id="return_note" value={returnNote} onChange={(event) => setReturnNote(event.target.value)} />
                                </div>
                                <Button type="submit" className="w-full" disabled={busy}>
                                    Save return date
                                </Button>
                            </form>
                        </section>
                    )}

                    {can.cancel && (
                        <section className="flex items-center justify-between gap-4 rounded-2xl border border-border bg-card px-6 py-5 shadow-xs" aria-label="Cancel this request">
                            <div>
                                <h2 className="font-bold">Cancel this request</h2>
                                <p className="text-sm text-muted-foreground">Returns pending days to the balance.</p>
                            </div>
                            <Button type="button" variant="outline" className="border-red-200 text-red-700 hover:bg-red-50 hover:text-red-700" disabled={busy} onClick={() => setCancelling(true)}>
                                Cancel
                            </Button>
                        </section>
                    )}
                </aside>
            </div>

            <AlertDialog open={cancelling} onOpenChange={setCancelling}>
                <AlertDialogContent>
                    <AlertDialogHeader>
                        <AlertDialogTitle>Cancel this request?</AlertDialogTitle>
                        <AlertDialogDescription>The days go back to the balance. You can add a reason if you like.</AlertDialogDescription>
                    </AlertDialogHeader>
                    <div>
                        <Label htmlFor="cancel_reason">
                            Reason <span className="font-normal text-muted-foreground">(optional)</span>
                        </Label>
                        <Input id="cancel_reason" value={reason} onChange={(event) => setReason(event.target.value)} />
                    </div>
                    <AlertDialogFooter>
                        <AlertDialogCancel>Keep request</AlertDialogCancel>
                        <Button
                            type="button"
                            variant="destructive"
                            disabled={busy}
                            onClick={() => {
                                setCancelling(false);
                                post('cancel', { reason });
                            }}
                        >
                            Cancel request
                        </Button>
                    </AlertDialogFooter>
                </AlertDialogContent>
            </AlertDialog>
        </AccessShell>
    );
}
