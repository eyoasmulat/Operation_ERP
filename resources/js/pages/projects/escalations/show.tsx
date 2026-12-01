import { Head, Link, router, useForm } from '@inertiajs/react';
import {
    ArrowLeft,
    Building2,
    Calendar,
    Check,
    Clock,
    FolderKanban,
    ListChecks,
    MessageSquare,
    Pin,
    PinOff,
    UserPlus,
    X,
} from 'lucide-react';
import { useState, type FormEvent, type ReactNode } from 'react';
import FlashMessage from '@/components/common/flash-message';
import PageHeader from '@/components/common/page-header';
import { SearchableSelect } from '@/components/common/searchable-select';
import MonitoringQuestions, { type MonitoringQuestionItem } from '@/components/projects/monitoring-questions';
import { Badge } from '@/components/shadcn/badge';
import { Button } from '@/components/shadcn/button';
import { Textarea } from '@/components/shadcn/textarea';
import FormField from '@/components/ui/form-field';
import AppLayout from '@/layouts/app-layout';

type ShowItem = {
    id: number;
    escalation_number: string;
    item_type: 'project' | 'task';
    curated_title: string;
    summary: string | null;
    urgency: string;
    status: string;
    status_label: string;
    is_pinned: boolean;
    stale_days: number;
    is_stale: boolean;
    unit: string | null;
    project: {
        id: number;
        project_number: string;
        name: string;
        status: string;
        status_label: string;
        planned_end_date: string | null;
        overdue: boolean;
        progress: number | null;
        lead: string | null;
        owner: string | null;
    } | null;
    task: {
        id: number;
        task_number: string;
        title: string;
        description: string | null;
        status: string;
        status_label: string;
        priority: string;
        due_date: string | null;
        overdue: boolean;
        assignee: string | null;
    } | null;
    submitted_by: string | null;
    submitted_at: string | null;
    reviewed_by: string | null;
    reviewed_at: string | null;
};

type SuggestedCandidate = {
    id: number;
    label: string;
    sublabel?: string | null;
};

type Props = {
    item: ShowItem;
    questions: MonitoringQuestionItem[];
    suggestedCandidates: SuggestedCandidate[];
    can: {
        review: boolean;
        opsManage: boolean;
        askQuestion: boolean;
        answerQuestion: boolean;
    };
};

function initials(name: string | null): string {
    if (!name) {
        return '?';
    }
    return name
        .split(/\s+/)
        .filter(Boolean)
        .slice(0, 2)
        .map((p) => p[0]?.toUpperCase() ?? '')
        .join('');
}

export default function OperationsMonitoringShow({ item, questions, suggestedCandidates, can }: Props) {
    const [askOpen, setAskOpen] = useState(false);
    const [busyAction, setBusyAction] = useState(false);

    const askForm = useForm({
        question_type: 'info_request' as 'info_request' | 'support_suggestion',
        suggested_user_id: '',
        question: '',
    });

    const isProject = item.item_type === 'project';
    const workerName = isProject
        ? item.project?.lead ?? item.project?.owner ?? null
        : item.task?.assignee ?? null;
    const liveStatusLabel = isProject
        ? item.project?.status_label ?? '—'
        : item.task?.status_label ?? '—';
    const dueDate = isProject ? item.project?.planned_end_date : item.task?.due_date;
    const isOverdue = isProject ? Boolean(item.project?.overdue) : Boolean(item.task?.overdue);

    function submitQuestion(e: FormEvent) {
        e.preventDefault();
        askForm.post(`/projects/escalations/${item.id}/questions`, {
            preserveScroll: true,
            onSuccess: () => {
                askForm.reset();
                setAskOpen(false);
            },
        });
    }

    function sendDecision(decision: 'acknowledged' | 'resolved') {
        setBusyAction(true);
        router.post(
            `/projects/escalations/${item.id}/review`,
            { decision },
            {
                preserveScroll: true,
                onFinish: () => setBusyAction(false),
            },
        );
    }

    function togglePin() {
        setBusyAction(true);
        router.post(
            `/projects/escalations/${item.id}/pin`,
            {},
            {
                preserveScroll: true,
                onFinish: () => setBusyAction(false),
            },
        );
    }

    return (
        <>
            <Head title={`${item.curated_title} — Operations Monitoring`} />

            <div className="space-y-4">
                <PageHeader
                    title={item.curated_title}
                    description={`${item.escalation_number} · Shared by ${item.submitted_by ?? '—'}${item.submitted_at ? ` on ${item.submitted_at}` : ''}`}
                    actions={
                        <div className="flex flex-wrap items-center gap-2">
                            <Button asChild variant="outline" size="sm">
                                <Link href="/projects/escalations">
                                    <ArrowLeft className="mr-1.5 size-3.5" />
                                    Back to Board
                                </Link>
                            </Button>
                            {can.opsManage && (
                                <Button
                                    type="button"
                                    variant={item.is_pinned ? 'secondary' : 'outline'}
                                    size="sm"
                                    disabled={busyAction}
                                    onClick={togglePin}
                                >
                                    {item.is_pinned ? (
                                        <>
                                            <PinOff className="mr-1.5 size-3.5" />
                                            Unpin
                                        </>
                                    ) : (
                                        <>
                                            <Pin className="mr-1.5 size-3.5" />
                                            Pin
                                        </>
                                    )}
                                </Button>
                            )}
                            {can.askQuestion && (
                                <Button type="button" variant="outline" size="sm" onClick={() => setAskOpen(true)}>
                                    <MessageSquare className="mr-1.5 size-3.5" />
                                    Ask / Suggest
                                </Button>
                            )}
                            {can.review && item.status === 'submitted' && (
                                <Button
                                    type="button"
                                    variant="secondary"
                                    size="sm"
                                    disabled={busyAction}
                                    onClick={() => sendDecision('acknowledged')}
                                >
                                    <Check className="mr-1.5 size-3.5" />
                                    Noted
                                </Button>
                            )}
                            {can.review && (
                                <Button
                                    type="button"
                                    size="sm"
                                    disabled={busyAction}
                                    onClick={() => sendDecision('resolved')}
                                >
                                    Close Monitoring
                                </Button>
                            )}
                        </div>
                    }
                />

                <FlashMessage />

                {/* Overview & Live Status Card */}
                <div className="rounded-xl border border-border bg-card p-5 space-y-4">
                    <div className="flex flex-wrap items-center gap-2">
                        <Badge variant="secondary" className="gap-1">
                            {isProject ? <FolderKanban className="size-3.5" /> : <ListChecks className="size-3.5" />}
                            {isProject ? 'Monitored Project' : 'Monitored Task'}
                        </Badge>
                        {item.is_pinned && (
                            <span className="inline-flex items-center gap-1 rounded-full bg-indigo-100 px-2.5 py-0.5 text-xs font-semibold text-indigo-900 ring-1 ring-indigo-300">
                                <Pin className="size-3" />
                                Pinned Watchlist
                            </span>
                        )}
                        {item.is_stale && (
                            <span className="inline-flex items-center gap-1 rounded-full bg-amber-100 px-2.5 py-0.5 text-xs font-semibold text-amber-900 ring-1 ring-amber-300">
                                <Clock className="size-3" />
                                Stale · {item.stale_days}d without movement
                            </span>
                        )}
                        {item.unit && (
                            <span className="inline-flex items-center gap-1.5 rounded-full border border-border bg-muted/50 px-3 py-0.5 text-xs font-medium text-foreground">
                                <Building2 className="size-3.5 text-muted-foreground" />
                                {item.unit}
                            </span>
                        )}
                        <Badge variant="outline">Monitoring: {item.status_label}</Badge>
                    </div>

                    {item.summary && (
                        <div className="rounded-xl border border-border/80 bg-muted/30 p-4">
                            <div className="text-xs font-semibold uppercase tracking-wide text-muted-foreground">
                                Note from Project Lead
                            </div>
                            <p className="mt-1.5 whitespace-pre-line text-sm leading-relaxed text-foreground">
                                {item.summary}
                            </p>
                        </div>
                    )}

                    {/* Live Details Grid */}
                    <div className="grid gap-4 sm:grid-cols-2 lg:grid-cols-4 border-t border-border/80 pt-4">
                        <div>
                            <div className="text-xs font-medium text-muted-foreground">
                                {isProject ? 'Project Lead / Owner' : 'Working On It'}
                            </div>
                            <div className="mt-1.5 flex items-center gap-2">
                                <span className="inline-flex size-7 items-center justify-center rounded-full bg-primary/15 text-xs font-bold text-primary">
                                    {initials(workerName)}
                                </span>
                                <span className="text-sm font-semibold text-foreground">
                                    {workerName ?? 'Unassigned'}
                                </span>
                            </div>
                        </div>

                        <div>
                            <div className="text-xs font-medium text-muted-foreground">
                                Live Current Status
                            </div>
                            <div className="mt-1.5 flex items-center gap-2">
                                <Badge variant="outline" className="text-xs font-semibold">
                                    {liveStatusLabel}
                                </Badge>
                                {isProject && item.project?.progress !== null && item.project?.progress !== undefined && (
                                    <span className="text-xs font-medium text-muted-foreground">
                                        {item.project.progress}% complete
                                    </span>
                                )}
                            </div>
                        </div>

                        <div>
                            <div className="text-xs font-medium text-muted-foreground">
                                {isProject ? 'Planned End Date' : 'Task Due Date'}
                            </div>
                            <div
                                className={`mt-1.5 inline-flex items-center gap-1.5 text-sm font-medium ${
                                    isOverdue ? 'text-rose-600' : 'text-foreground'
                                }`}
                            >
                                <Calendar className="size-4 text-muted-foreground" />
                                {dueDate ?? 'Not set'}
                                {isOverdue ? ' (Overdue)' : ''}
                            </div>
                        </div>

                        <div>
                            <div className="text-xs font-medium text-muted-foreground">
                                Original Record
                            </div>
                            <div className="mt-1.5 text-sm font-medium text-foreground">
                                {isProject ? (
                                    <Link
                                        href={`/projects/${item.project?.id}`}
                                        className="hover:underline"
                                    >
                                        <span className="font-mono text-xs text-muted-foreground">
                                            {item.project?.project_number}
                                        </span>{' '}
                                        {item.project?.name}
                                    </Link>
                                ) : (
                                    <Link
                                        href={`/tasks/${item.task?.id}`}
                                        className="hover:underline"
                                    >
                                        <span className="font-mono text-xs text-muted-foreground">
                                            {item.task?.task_number}
                                        </span>{' '}
                                        {item.task?.title}
                                    </Link>
                                )}
                            </div>
                        </div>
                    </div>
                </div>

                {/* Collapsible Q&A Thread */}
                <MonitoringQuestions
                    escalationId={item.id}
                    questions={questions}
                    canAnswer={can.answerQuestion}
                    defaultExpanded
                />
            </div>

            {/* Custom Ask Question / Suggest Support Modal (z-40 so toasts at z-[60] float above) */}
            {askOpen && (
                <div
                    className="fixed inset-0 z-40 flex items-center justify-center bg-slate-950/50 p-4 backdrop-blur-[2px]"
                    role="dialog"
                    aria-modal="true"
                    onClick={(e) => {
                        if (e.target === e.currentTarget && !askForm.processing) {
                            setAskOpen(false);
                        }
                    }}
                >
                    <div className="w-full max-w-lg overflow-hidden rounded-2xl border border-border bg-card shadow-2xl">
                        <div className="flex items-start justify-between gap-3 border-b border-border/80 bg-muted/30 px-6 py-4">
                            <div>
                                <h2 className="text-base font-semibold text-foreground">
                                    Ask Project Lead or Suggest Support
                                </h2>
                                <p className="mt-0.5 text-xs text-muted-foreground">
                                    The Project Lead will be notified immediately and their answer will be locked once submitted.
                                </p>
                            </div>
                            <button
                                type="button"
                                onClick={() => setAskOpen(false)}
                                aria-label="Close"
                                className="rounded-lg p-1.5 text-muted-foreground hover:bg-muted hover:text-foreground"
                            >
                                <X className="size-4" />
                            </button>
                        </div>

                        <form onSubmit={submitQuestion} className="space-y-4 px-6 py-5">
                            {/* Mode Toggle */}
                            <div className="grid grid-cols-2 gap-2.5">
                                <button
                                    type="button"
                                    onClick={() => {
                                        askForm.setData({
                                            ...askForm.data,
                                            question_type: 'info_request',
                                            suggested_user_id: '',
                                        });
                                    }}
                                    className={`flex flex-col items-start gap-1 rounded-xl border p-3 text-left whitespace-normal break-words transition-all ${
                                        askForm.data.question_type === 'info_request'
                                            ? 'border-primary bg-primary/5 ring-2 ring-primary/20'
                                            : 'border-border bg-card hover:bg-muted/40'
                                    }`}
                                >
                                    <span className="inline-flex items-center gap-1.5 text-xs font-semibold text-foreground">
                                        <MessageSquare className="size-3.5 text-primary" />
                                        Ask for Info
                                    </span>
                                    <span className="text-[11px] leading-snug text-muted-foreground">
                                        Request a status update, ETA, or blocker clarification.
                                    </span>
                                </button>

                                <button
                                    type="button"
                                    onClick={() => askForm.setData('question_type', 'support_suggestion')}
                                    className={`flex flex-col items-start gap-1 rounded-xl border p-3 text-left whitespace-normal break-words transition-all ${
                                        askForm.data.question_type === 'support_suggestion'
                                            ? 'border-primary bg-primary/5 ring-2 ring-primary/20'
                                            : 'border-border bg-card hover:bg-muted/40'
                                    }`}
                                >
                                    <span className="inline-flex items-center gap-1.5 text-xs font-semibold text-foreground">
                                        <UserPlus className="size-3.5 text-primary" />
                                        Suggest Support
                                    </span>
                                    <span className="text-[11px] leading-snug text-muted-foreground">
                                        Recommend an available teammate without reassigning.
                                    </span>
                                </button>
                            </div>

                            {askForm.data.question_type === 'support_suggestion' && (
                                <FormField
                                    label="Suggested Teammate (optional)"
                                    htmlFor="suggested_user_id"
                                    error={askForm.errors.suggested_user_id}
                                >
                                    <SearchableSelect
                                        id="suggested_user_id"
                                        options={suggestedCandidates.map((c) => ({
                                            value: String(c.id),
                                            label: c.label,
                                            sublabel: c.sublabel,
                                        }))}
                                        value={askForm.data.suggested_user_id}
                                        onChange={(val) => askForm.setData('suggested_user_id', val)}
                                        placeholder="Pick an available teammate…"
                                        searchPlaceholder="Search teammates by name…"
                                        clearable
                                    />
                                </FormField>
                            )}

                            <FormField
                                label={
                                    askForm.data.question_type === 'support_suggestion'
                                        ? 'Support Suggestion Note'
                                        : 'Question'
                                }
                                htmlFor="show_ask_question"
                                required
                                error={askForm.errors.question}
                            >
                                <Textarea
                                    id="show_ask_question"
                                    rows={3}
                                    value={askForm.data.question}
                                    onChange={(e) => askForm.setData('question', e.target.value)}
                                    placeholder={
                                        askForm.data.question_type === 'support_suggestion'
                                            ? 'e.g. Would it help to pair this teammate to unblock delivery this week?'
                                            : 'What update or clarification do you need?'
                                    }
                                    required
                                />
                            </FormField>

                            <div className="flex justify-end gap-2 border-t border-border/80 pt-4">
                                <Button
                                    type="button"
                                    variant="outline"
                                    onClick={() => setAskOpen(false)}
                                    disabled={askForm.processing}
                                >
                                    Cancel
                                </Button>
                                <Button type="submit" disabled={askForm.processing}>
                                    {askForm.processing
                                        ? 'Sending...'
                                        : askForm.data.question_type === 'support_suggestion'
                                          ? 'Send Suggestion'
                                          : 'Send Question'}
                                </Button>
                            </div>
                        </form>
                    </div>
                </div>
            )}
        </>
    );
}

OperationsMonitoringShow.layout = (page: ReactNode) => <AppLayout>{page}</AppLayout>;
