import { usePage } from '@inertiajs/react';
import { Plus } from 'lucide-react';
import { useState } from 'react';
import YajraTable, { type YajraColumn } from '@/components/common/yajra-table';
import { declineRequest, GiveFeedbackDialog, RespondDialog, type FeedbackRequestRow } from '@/components/performance/feedback-dialogs';
import PerformancePage from '@/components/performance/performance-page';
import { Button } from '@/components/shadcn/button';
import type { Option } from '@/types/performance';

type Props = {
    requests: { id: number; employee: string; due_date: string | null }[];
    employees: Option[];
    can: { give: boolean };
};

const feedbackColumns: YajraColumn[] = [{ data: 'feedback', title: 'Feedback', searchable: false, orderable: false }];

const shortDate = (value: string | null) => (value ? new Date(value).toLocaleDateString('en-GB', { day: 'numeric', month: 'short' }) : '');

export default function Feedback() {
    const { requests, employees, can } = usePage<Props>().props;
    const [responding, setResponding] = useState<FeedbackRequestRow | null>(null);
    const [giving, setGiving] = useState(false);
    const [reload, setReload] = useState(0);

    return (
        <PerformancePage
            section="feedback"
            title="Feedback"
            description="Praise and constructive feedback. Feedback never carries a rating."
            actions={
                can.give && (
                    <Button onClick={() => setGiving(true)}>
                        <Plus aria-hidden /> Give feedback
                    </Button>
                )
            }
        >
            <div className="grid items-start gap-5 lg:grid-cols-[minmax(0,5fr)_minmax(0,7fr)]">
                <section className="rounded-2xl border border-border bg-card p-6" aria-labelledby="asked-title">
                    <h2 id="asked-title" className="text-lg font-bold text-foreground">
                        Feedback you were asked for
                    </h2>
                    {requests.length === 0 ? (
                        <p className="mt-3 text-sm text-muted-foreground">Nobody has asked you for feedback.</p>
                    ) : (
                        <ul className="mt-4 space-y-3">
                            {requests.map((r) => (
                                <li key={r.id} className="flex flex-wrap items-center justify-between gap-3 rounded-xl bg-muted/60 px-4 py-3 text-sm">
                                    <span>
                                        Feedback about <strong className="font-bold">{r.employee}</strong>
                                        {r.due_date && <span className="text-muted-foreground"> · due {shortDate(r.due_date)}</span>}
                                    </span>
                                    <span className="flex items-center gap-2">
                                        <Button size="sm" onClick={() => setResponding({ id: r.id, employee: r.employee, due_date: r.due_date })}>
                                            Respond
                                        </Button>
                                        <Button size="sm" variant="outline" onClick={() => declineRequest(r.id)}>
                                            Decline
                                        </Button>
                                    </span>
                                </li>
                            ))}
                        </ul>
                    )}
                </section>

                <section className="rounded-2xl border border-border bg-card p-6" aria-labelledby="seen-title">
                    <h2 id="seen-title" className="mb-4 text-lg font-bold text-foreground">
                        Feedback you can see
                    </h2>
                    <YajraTable
                        ajaxUrl="/performance/feedback/data"
                        columns={feedbackColumns}
                        order={null}
                        reloadKey={reload}
                        variant="cards"
                        controls="paging"
                        itemsLabel="entries"
                        emptyMessage="No feedback yet."
                    />
                </section>
            </div>

            <RespondDialog request={responding} onClose={() => setResponding(null)} />
            <GiveFeedbackDialog
                open={giving}
                onClose={() => setGiving(false)}
                aboutOptions={employees}
                onDone={() => setReload((n) => n + 1)}
            />
        </PerformancePage>
    );
}
