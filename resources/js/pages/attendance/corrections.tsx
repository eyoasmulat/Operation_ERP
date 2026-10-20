import { router, usePage } from '@inertiajs/react';
import { useState } from 'react';
import AccessShell from '../../components/access/access-shell';
import { Badge, Card, dangerButton, inputClass, linkButton, primaryButton } from '../../components/access/ui';
import AttendanceNav from '../../components/attendance/attendance-nav';
import Pagination from '../../components/common/pagination';
import { dateTime, statusTone } from '../../lib/attendance';

type Snapshot = {
    status: string;
    check_in_at: string | null;
    check_out_at: string | null;
    note: string | null;
    breaks?: { started_at: string; ended_at: string | null }[];
};

type Proposed = { status: string; check_in_at: string | null; check_out_at: string | null; open_break_ended_at: string | null; note: string | null };

type Row = {
    id: number;
    status: string;
    work_date: string;
    employee: { id: number; name: string; number: string };
    reason: string;
    proposed: Proposed;
    current: Snapshot;
    requested_by: string | null;
    requested_at: string | null;
    reviewed_by: string | null;
    reviewed_at: string | null;
    review_note: string | null;
    can_review: boolean;
    can_cancel: boolean;
};

type Props = {
    requests: { data: Row[]; links: { url: string | null; label: string; active: boolean }[] };
    filters: { status: string };
    statuses: string[];
};

const tone = (status: string): 'green' | 'amber' | 'red' | 'slate' => (status === 'approved' ? 'green' : status === 'pending' ? 'amber' : status === 'rejected' ? 'red' : 'slate');

export default function Corrections() {
    const { requests, filters, statuses } = usePage<Props>().props;
    const [notes, setNotes] = useState<Record<number, string>>({});
    const [busy, setBusy] = useState(false);

    function decide(row: Row, action: 'approve' | 'reject' | 'cancel') {
        router.post(`/attendance/corrections/${row.id}/${action}`, { review_note: notes[row.id] ?? '' }, { preserveScroll: true, onStart: () => setBusy(true), onFinish: () => setBusy(false) });
    }

    return (
        <AccessShell title="Attendance correction requests" description="An approved request is applied through the normal correction path: the original punches stay in the record's history with who approved the change and why.">
            <AttendanceNav current="corrections" />

            <div className="flex flex-wrap items-center gap-2">
                {statuses.map((status) => (
                    <button
                        key={status}
                        type="button"
                        onClick={() => router.get('/attendance/corrections', { status }, { preserveState: true, replace: true })}
                        className={`rounded-full px-3 py-1 text-sm font-medium ${filters.status === status ? 'bg-brand-teal text-white' : 'bg-slate-100 text-slate-700 hover:bg-slate-200'}`}
                    >
                        {status}
                    </button>
                ))}
            </div>

            {requests.data.length === 0 && <p className="text-sm text-slate-500">No {filters.status} requests.</p>}

            {requests.data.map((row) => (
                <Card key={row.id} title={`${row.employee.name} (${row.employee.number}) · ${row.work_date}`}>
                    <div className="space-y-3 text-sm">
                        <p className="flex flex-wrap items-center gap-2">
                            <Badge tone={tone(row.status)}>{row.status}</Badge>
                            <span className="text-slate-500">
                                Requested by {row.requested_by ?? 'someone who has since been removed'} · {dateTime(row.requested_at)}
                            </span>
                        </p>
                        <p className="text-slate-700">Reason: {row.reason}</p>

                        <div className="grid gap-3 sm:grid-cols-2">
                            <div className="rounded-lg bg-slate-50 p-3">
                                <p className="mb-1 font-medium text-slate-900">Recorded now</p>
                                <p className="text-slate-600">
                                    <Badge tone={statusTone(row.current.status)}>{row.current.status.replace('_', ' ')}</Badge>
                                </p>
                                <p className="text-slate-600">In: {dateTime(row.current.check_in_at)}</p>
                                <p className="text-slate-600">Out: {dateTime(row.current.check_out_at)}</p>
                                {(row.current.breaks ?? []).map((item, index) => (
                                    <p key={index} className="text-slate-600">
                                        Break: {dateTime(item.started_at)} to {item.ended_at === null ? 'still open' : dateTime(item.ended_at)}
                                    </p>
                                ))}
                            </div>
                            <div className="rounded-lg bg-indigo-50 p-3">
                                <p className="mb-1 font-medium text-slate-900">Requested</p>
                                <p className="text-slate-600">
                                    <Badge tone={statusTone(row.proposed.status)}>{row.proposed.status.replace('_', ' ')}</Badge>
                                </p>
                                <p className="text-slate-600">In: {dateTime(row.proposed.check_in_at)}</p>
                                <p className="text-slate-600">Out: {dateTime(row.proposed.check_out_at)}</p>
                                {row.proposed.open_break_ended_at !== null && <p className="text-slate-600">Close the open break at: {dateTime(row.proposed.open_break_ended_at)}</p>}
                                {row.proposed.note !== null && <p className="text-slate-600">Note: {row.proposed.note}</p>}
                            </div>
                        </div>

                        {row.reviewed_at !== null && (
                            <p className="text-slate-600">
                                Decided by {row.reviewed_by ?? 'someone who has since been removed'} · {dateTime(row.reviewed_at)}
                                {row.review_note !== null && <> · {row.review_note}</>}
                            </p>
                        )}

                        {row.can_review && (
                            <div className="space-y-2">
                                <input
                                    aria-label={`Note for request ${row.id}`}
                                    className={inputClass}
                                    placeholder="Note for the employee (required when rejecting)"
                                    value={notes[row.id] ?? ''}
                                    onChange={(event) => setNotes({ ...notes, [row.id]: event.target.value })}
                                />
                                <div className="flex items-center gap-4">
                                    <button type="button" className={primaryButton} disabled={busy} onClick={() => decide(row, 'approve')}>
                                        Approve and apply
                                    </button>
                                    <button type="button" className={dangerButton} disabled={busy} onClick={() => decide(row, 'reject')}>
                                        Reject
                                    </button>
                                </div>
                            </div>
                        )}

                        {row.can_cancel && (
                            <button type="button" className={linkButton} disabled={busy} onClick={() => decide(row, 'cancel')}>
                                Withdraw my request
                            </button>
                        )}
                    </div>
                </Card>
            ))}

            <Pagination links={requests.links} />
        </AccessShell>
    );
}
