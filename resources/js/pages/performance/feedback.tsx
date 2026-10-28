import { Link, usePage } from '@inertiajs/react';
import { Plus } from 'lucide-react';
import { useState } from 'react';
import { Badge } from '@/components/access/ui';
import { declineRequest, GiveFeedbackDialog, RespondDialog, visibilityLabel, type FeedbackRequestRow } from '@/components/performance/feedback-dialogs';
import PerformancePage from '@/components/performance/performance-page';
import { Button } from '@/components/shadcn/button';
import type { Option } from '@/types/performance';

type Props = {
    feedback: { data: { id: number; employee: { id: number | null; name: string | null }; giver: string | null; kind: string; visibility: string; body: string; at: string | null }[]; next_page_url: string | null; prev_page_url: string | null };
    requests: { id: number; employee: string; due_date: string | null }[];
    employees: Option[];
    can: { give: boolean };
};

const kindTone = (kind: string) => (kind === 'praise' ? 'green' : kind === 'constructive' ? 'amber' : 'slate');
const kindLabel = (kind: string) => kind.charAt(0).toUpperCase() + kind.slice(1);
const shortDate = (value: string | null) => (value ? new Date(value).toLocaleDateString('en-GB', { day: 'numeric', month: 'short' }) : '');

export default function Feedback() {
    const { feedback, requests, employees, can } = usePage<Props>().props;
    const [responding, setResponding] = useState<FeedbackRequestRow | null>(null);
    const [giving, setGiving] = useState(false);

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
                    <h2 id="seen-title" className="text-lg font-bold text-foreground">
                        Feedback you can see
                    </h2>
                    {feedback.data.length === 0 ? (
                        <p className="mt-3 text-sm text-muted-foreground">No feedback yet.</p>
                    ) : (
                        <ul className="mt-4 space-y-3">
                            {feedback.data.map((f) => (
                                <li key={f.id} className="rounded-xl border border-border p-4">
                                    <div className="flex items-start justify-between gap-3">
                                        <p className="font-bold text-foreground">{f.giver ?? 'A colleague'}</p>
                                        <Badge tone={kindTone(f.kind)}>{kindLabel(f.kind)}</Badge>
                                    </div>
                                    <p className="mt-1 text-sm whitespace-pre-wrap text-foreground">{f.body}</p>
                                    <p className="mt-2 text-xs text-muted-foreground">
                                        About {f.employee.name} · {visibilityLabel(f.visibility)}
                                        {f.at && ` · ${shortDate(f.at)}`}
                                    </p>
                                </li>
                            ))}
                        </ul>
                    )}
                    {(feedback.prev_page_url || feedback.next_page_url) && (
                        <div className="mt-4 flex gap-2">
                            {feedback.prev_page_url && (
                                <Button asChild variant="outline" size="sm">
                                    <Link href={feedback.prev_page_url}>Newer</Link>
                                </Button>
                            )}
                            {feedback.next_page_url && (
                                <Button asChild variant="outline" size="sm">
                                    <Link href={feedback.next_page_url}>Older</Link>
                                </Button>
                            )}
                        </div>
                    )}
                </section>
            </div>

            <RespondDialog request={responding} onClose={() => setResponding(null)} />
            <GiveFeedbackDialog open={giving} onClose={() => setGiving(false)} aboutOptions={employees} />
        </PerformancePage>
    );
}
