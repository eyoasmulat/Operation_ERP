import { useForm } from '@inertiajs/react';
import { ChevronDown, HelpCircle, Lock, MessageSquare, Send } from 'lucide-react';
import { useState, type FormEvent } from 'react';
import { Badge } from '@/components/shadcn/badge';
import { Button } from '@/components/shadcn/button';
import { Textarea } from '@/components/shadcn/textarea';

export type MonitoringQuestionItem = {
    id: number;
    question_type?: 'info_request' | 'support_suggestion';
    suggested_user?: string | null;
    question: string;
    asked_by: string | null;
    asked_at: string | null;
    answer: string | null;
    answered_by: string | null;
    answered_at: string | null;
    is_answered: boolean;
    is_overdue?: boolean;
};

function QuestionItemCard({
    escalationId,
    item,
    index,
    canAnswer,
}: {
    escalationId: number;
    item: MonitoringQuestionItem;
    index: number;
    canAnswer: boolean;
}) {
    const [open, setOpen] = useState(!item.is_answered);
    const form = useForm({
        answer: '',
    });

    function submitAnswer(e: FormEvent) {
        e.preventDefault();
        form.post(`/projects/escalations/${escalationId}/questions/${item.id}/answer`, {
            preserveScroll: true,
            onSuccess: () => form.reset(),
        });
    }

    return (
        <div className="overflow-hidden rounded-xl border border-border bg-background transition-colors">
            <button
                type="button"
                onClick={() => setOpen((v) => !v)}
                aria-expanded={open}
                className="flex w-full items-center justify-between gap-3 px-4 py-3 text-left transition hover:bg-muted/40"
            >
                <div className="flex min-w-0 items-center gap-2.5">
                    <span className="inline-flex size-6 shrink-0 items-center justify-center rounded-md bg-muted font-mono text-[11px] font-semibold text-foreground">
                        Q{index + 1}
                    </span>
                    <span className="truncate text-sm font-medium text-foreground">
                        {item.question}
                    </span>
                </div>

                <div className="flex shrink-0 items-center gap-2">
                    {item.question_type === 'support_suggestion' && (
                        <span className="inline-flex items-center rounded-full border border-indigo-300 bg-indigo-100 px-2.5 py-0.5 text-[11px] font-semibold text-indigo-900">
                            Support Suggestion
                        </span>
                    )}
                    {item.is_answered ? (
                        <span className="inline-flex items-center gap-1 rounded-full border border-emerald-300 bg-emerald-100 px-2.5 py-0.5 text-[11px] font-semibold text-emerald-900">
                            <Lock className="size-3" />
                            Answered
                        </span>
                    ) : item.is_overdue ? (
                        <span className="inline-flex items-center gap-1 rounded-full border border-rose-300 bg-rose-100 px-2.5 py-0.5 text-[11px] font-semibold text-rose-900">
                            <HelpCircle className="size-3" />
                            Overdue (24h+)
                        </span>
                    ) : (
                        <span className="inline-flex items-center gap-1 rounded-full border border-blue-300 bg-blue-100 px-2.5 py-0.5 text-[11px] font-semibold text-blue-900">
                            <HelpCircle className="size-3" />
                            Awaiting Answer
                        </span>
                    )}
                    <ChevronDown
                        className={`size-4 text-muted-foreground transition-transform duration-150 ${open ? 'rotate-180' : ''}`}
                    />
                </div>
            </button>

            {open && (
                <div className="space-y-4 border-t border-border/80 bg-card px-4 py-4">
                    {/* Question Block — Clean high-contrast neutral surface */}
                    <div className="space-y-1.5">
                        <div className="flex flex-wrap items-center justify-between gap-2 text-xs text-muted-foreground">
                            <span>
                                {item.question_type === 'support_suggestion' ? 'Suggested by' : 'Asked by'}{' '}
                                <strong className="font-semibold text-foreground">{item.asked_by ?? 'Operations Manager'}</strong>
                                {item.suggested_user && (
                                    <span className="ml-2 inline-flex items-center rounded-md border border-indigo-300 bg-indigo-100 px-2 py-0.5 text-[11px] font-semibold text-indigo-900">
                                        Suggested helper: {item.suggested_user}
                                    </span>
                                )}
                            </span>
                            {item.asked_at && <span>{item.asked_at}</span>}
                        </div>
                        <p className="whitespace-pre-line text-sm leading-relaxed text-foreground">
                            {item.question}
                        </p>
                    </div>

                    {/* Immutable Answer OR Answer Input */}
                    {item.is_answered ? (
                        <div className="rounded-lg border border-border bg-muted/40 p-3.5 space-y-1.5">
                            <div className="flex flex-wrap items-center justify-between gap-2 text-xs text-muted-foreground">
                                <span className="inline-flex items-center gap-1.5">
                                    <Lock className="size-3.5 text-emerald-700" />
                                    Answered by{' '}
                                    <strong className="font-semibold text-foreground">
                                        {item.answered_by ?? 'Project Lead'}
                                    </strong>
                                    <span className="text-[11px] text-muted-foreground">(Locked)</span>
                                </span>
                                {item.answered_at && <span>{item.answered_at}</span>}
                            </div>
                            <p className="whitespace-pre-line text-sm leading-relaxed text-foreground">
                                {item.answer}
                            </p>
                        </div>
                    ) : canAnswer ? (
                        <form onSubmit={submitAnswer} className="space-y-2.5 rounded-lg border border-border bg-muted/25 p-3.5">
                            <label
                                htmlFor={`answer-q-${item.id}`}
                                className="block text-xs font-semibold text-foreground"
                            >
                                Your Answer
                            </label>
                            <Textarea
                                id={`answer-q-${item.id}`}
                                rows={3}
                                value={form.data.answer}
                                onChange={(e) => form.setData('answer', e.target.value)}
                                placeholder="Write a clear update for Operations Management..."
                                required
                            />
                            {form.errors.answer && (
                                <p className="text-xs font-medium text-destructive">{form.errors.answer}</p>
                            )}
                            <div className="flex flex-wrap items-center justify-between gap-2 pt-0.5">
                                <span className="inline-flex items-center gap-1 text-[11px] text-muted-foreground">
                                    <Lock className="size-3" />
                                    Once submitted, answers are final and cannot be edited.
                                </span>
                                <Button type="submit" size="sm" disabled={form.processing}>
                                    <Send className="mr-1.5 size-3.5" />
                                    {form.processing ? 'Submitting...' : 'Submit Answer'}
                                </Button>
                            </div>
                        </form>
                    ) : (
                        <div className="rounded-lg border border-dashed border-border bg-muted/20 px-3.5 py-2.5 text-xs text-muted-foreground">
                            Waiting for the Project Lead to answer this question.
                        </div>
                    )}
                </div>
            )}
        </div>
    );
}

export default function MonitoringQuestions({
    escalationId,
    questions,
    canAnswer,
    defaultExpanded = true,
}: {
    escalationId: number;
    questions: MonitoringQuestionItem[];
    canAnswer: boolean;
    defaultExpanded?: boolean;
}) {
    const [containerOpen, setContainerOpen] = useState(defaultExpanded);

    const openCount = questions.filter((q) => !q.is_answered).length;
    const answeredCount = questions.length - openCount;

    return (
        <div className="overflow-hidden rounded-xl border border-border bg-card">
            <button
                type="button"
                onClick={() => setContainerOpen((v) => !v)}
                aria-expanded={containerOpen}
                className="flex w-full items-center justify-between gap-3 bg-muted/30 px-4 py-3 text-left transition hover:bg-muted/50"
            >
                <div className="flex flex-wrap items-center gap-2">
                    <MessageSquare className="size-4 text-primary" />
                    <span className="text-sm font-semibold text-foreground">
                        Questions & Answers
                    </span>
                    <Badge variant="secondary" className="text-[11px]">
                        {questions.length} total
                    </Badge>
                    {openCount > 0 && (
                        <span className="rounded-full border border-blue-300 bg-blue-100 px-2.5 py-0.5 text-[11px] font-semibold text-blue-900">
                            {openCount} awaiting answer
                        </span>
                    )}
                    {answeredCount > 0 && (
                        <span className="text-xs text-muted-foreground">
                            · {answeredCount} answered
                        </span>
                    )}
                </div>
                <ChevronDown
                    className={`size-4 text-muted-foreground transition-transform duration-150 ${containerOpen ? 'rotate-180' : ''}`}
                />
            </button>

            {containerOpen && (
                <div className="space-y-3 border-t border-border p-4">
                    {questions.length === 0 ? (
                        <p className="text-xs text-muted-foreground">
                            No questions have been asked on this item yet.
                        </p>
                    ) : (
                        questions.map((q, idx) => (
                            <QuestionItemCard
                                key={q.id}
                                escalationId={escalationId}
                                item={q}
                                index={idx}
                                canAnswer={canAnswer}
                            />
                        ))
                    )}
                </div>
            )}
        </div>
    );
}
