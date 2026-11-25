import { useMemo } from 'react';
import { Link } from '@inertiajs/react';
import {
    Calendar,
    Check,
    CheckCircle2,
    Clock,
    ExternalLink,
    Paperclip,
    Play,
    Sparkles,
    Target,
} from 'lucide-react';
import { Badge, Card } from '../access/ui';
import { humanize, priorityTone } from '../../lib/projects';
import { commitmentStatusTone } from '../../lib/weekly-plans';

export type PulledTaskCommitment = {
    id: number;
    title: string;
    description?: string | null;
    expected_output?: string | null;
    actual_output?: string | null;
    actual_completed_date?: string | null;
    assignee?: string | null;
    assignee_user_id?: number | null;
    priority: string;
    due_date: string | null;
    source?: string | null;
    planned_start_date?: string | null;
    planned_end_date?: string | null;
    part_number?: number | null;
    part_label?: string | null;
    estimated_hours: string | number | null;
    progress_percent?: number | null;
    check_in_notes?: string | null;
    status: string;
    evidence?: {
        id: number;
        title: string;
        original_name: string;
        size?: number;
        uploaded_by?: string | null;
    }[];
    task?: {
        id: number;
        task_number?: string | null;
        title?: string | null;
        label?: string | null;
        status?: string | null;
    } | null;
};

type DayCol = {
    key: string;
    label: string;
    short: string;
    date: string;
    dayIndex: number; // 1 (Mon) .. 6 (Sat)
};

type Props = {
    commitments: PulledTaskCommitment[];
    days: DayCol[];
    planBaseUrl?: string;
    canSubmit?: boolean;
    canReview?: boolean;
    onStart?: (id: number) => void;
    onCheckIn?: (commitment: PulledTaskCommitment) => void;
    onSubmitDeliverable?: (commitment: PulledTaskCommitment) => void;
    onApprove?: (id: number) => void;
    onRequestRevisions?: (commitment: PulledTaskCommitment) => void;
};

export default function PlannedFromTasksSection({
    commitments,
    days,
    planBaseUrl,
    canSubmit = false,
    canReview = false,
    onStart,
    onCheckIn,
    onSubmitDeliverable,
    onApprove,
    onRequestRevisions,
}: Props) {
    const pulledCommitments = useMemo(
        () => commitments.filter((c) => c.source === 'task_pull'),
        [commitments],
    );

    const taskGroups = useMemo(() => {
        const map = new Map<number, { task: PulledTaskCommitment['task']; parts: PulledTaskCommitment[] }>();

        for (const c of pulledCommitments) {
            const taskId = c.task?.id || c.id;
            if (!map.has(taskId)) {
                map.set(taskId, {
                    task: c.task || { id: taskId, title: c.title, label: c.title },
                    parts: [],
                });
            }
            map.get(taskId)!.parts.push(c);
        }

        // Sort parts by part_number or start_date
        for (const group of map.values()) {
            group.parts.sort((a, b) => (a.part_number || 0) - (b.part_number || 0));
        }

        return Array.from(map.values());
    }, [pulledCommitments]);

    if (taskGroups.length === 0) {
        return null;
    }

    return (
        <section className="space-y-4">
            <div className="flex items-center justify-between border-b border-border pb-2">
                <div className="flex items-center gap-2">
                    <Sparkles className="size-4 text-primary" />
                    <h3 className="text-sm font-bold tracking-tight text-foreground">
                        Planned from Tasks
                    </h3>
                    <span className="rounded-full bg-primary/10 px-2 py-0.5 text-xs font-semibold text-primary">
                        {taskGroups.length} {taskGroups.length === 1 ? 'task' : 'tasks'}
                    </span>
                </div>
            </div>

            <div className="space-y-4">
                {taskGroups.map((group) => {
                    const taskId = group.task?.id;
                    const taskNumber = group.task?.task_number;
                    const taskTitle = group.task?.title || group.parts[0]?.title;
                    const taskStatus = group.task?.status;

                    const completedParts = group.parts.filter((p) => p.status === 'approved').length;
                    const totalParts = group.parts.length;

                    return (
                        <Card key={taskId} className="overflow-hidden border-border bg-card p-5 shadow-xs">
                            {/* Task Card Header */}
                            <div className="flex flex-wrap items-center justify-between gap-3 border-b border-border/60 pb-3">
                                <div className="flex flex-wrap items-center gap-2">
                                    {taskNumber && (
                                        <span className="font-mono text-xs font-bold text-muted-foreground">
                                            {taskNumber}
                                        </span>
                                    )}
                                    <Link
                                        href={taskId ? `/tasks/${taskId}` : '#'}
                                        className="group inline-flex items-center gap-1 text-sm font-bold text-foreground hover:text-primary"
                                    >
                                        <span>{taskTitle}</span>
                                        <ExternalLink className="size-3 text-muted-foreground group-hover:text-primary" />
                                    </Link>
                                    {taskStatus && (
                                        <Badge tone="blue">{humanize(taskStatus)}</Badge>
                                    )}
                                </div>
                                <div className="flex items-center gap-2 text-xs">
                                    <span className="font-medium text-muted-foreground">
                                        Parts:
                                    </span>
                                    <span className="rounded-md bg-muted px-2 py-0.5 font-bold text-foreground">
                                        {completedParts} / {totalParts} completed
                                    </span>
                                </div>
                            </div>

                            {/* Timeline Bar across the week's days */}
                            <div className="mt-4 space-y-3">
                                {/* Week Days Header Columns */}
                                <div className="grid grid-cols-6 gap-1.5 text-center text-[11px] font-semibold text-muted-foreground">
                                    {days.map((d) => (
                                        <div key={d.key} className="rounded-md bg-muted/40 py-1">
                                            <span>{d.short}</span>
                                            {d.date && (
                                                <span className="block text-[10px] font-normal opacity-80">
                                                    {d.date.slice(5)}
                                                </span>
                                            )}
                                        </div>
                                    ))}
                                </div>

                                {/* Part Bars */}
                                <div className="space-y-2">
                                    {group.parts.map((part) => {
                                        const { colStart, colSpan } = calculateBarPosition(
                                            part.planned_start_date || part.due_date,
                                            part.planned_end_date || part.due_date,
                                            days,
                                        );

                                        return (
                                            <div
                                                key={part.id}
                                                className="grid grid-cols-6 gap-1.5 items-center"
                                            >
                                                <div
                                                    style={{
                                                        gridColumnStart: colStart,
                                                        gridColumnEnd: `span ${colSpan}`,
                                                    }}
                                                    className="flex flex-col sm:flex-row sm:items-center justify-between gap-2 rounded-lg border border-border/80 bg-muted/30 p-2.5 shadow-2xs hover:border-primary/40 hover:bg-muted/50 transition-colors"
                                                >
                                                    <div className="min-w-0 space-y-1.5">
                                                        <div className="flex flex-wrap items-center gap-2">
                                                            <Badge tone={commitmentStatusTone(part.status)}>
                                                                {part.part_label || `Part ${part.part_number || 1}`}
                                                            </Badge>
                                                            <Badge tone={commitmentStatusTone(part.status)}>
                                                                {humanize(part.status)}
                                                            </Badge>
                                                            {part.estimated_hours && (
                                                                <span className="inline-flex items-center gap-1 text-[11px] text-muted-foreground font-medium">
                                                                    <Clock className="size-3" /> {part.estimated_hours}h
                                                                </span>
                                                            )}
                                                            {part.progress_percent !== null && part.progress_percent !== undefined && (
                                                                <span className="text-[11px] font-bold text-muted-foreground">
                                                                    {part.progress_percent}%
                                                                </span>
                                                            )}
                                                            {part.planned_start_date && part.planned_end_date && (
                                                                <span className="text-[11px] text-muted-foreground">
                                                                    {part.planned_start_date === part.planned_end_date
                                                                        ? part.planned_start_date
                                                                        : `${part.planned_start_date} → ${part.planned_end_date}`}
                                                                </span>
                                                            )}
                                                        </div>
                                                        {part.evidence && part.evidence.length > 0 && (
                                                            <div className="flex flex-wrap items-center gap-1.5">
                                                                {part.evidence.map((ev) =>
                                                                    planBaseUrl ? (
                                                                        <a
                                                                            key={ev.id}
                                                                            href={`${planBaseUrl}/commitments/${part.id}/evidence/${ev.id}/download`}
                                                                            className="inline-flex max-w-full items-center gap-1 rounded-md border border-border bg-card px-2 py-0.5 text-[11px] font-medium text-foreground transition-colors hover:border-primary/40 hover:text-primary hover:underline"
                                                                            title={`Download ${ev.title || ev.original_name}`}
                                                                        >
                                                                            <Paperclip className="size-3 shrink-0 text-muted-foreground" />
                                                                            <span className="truncate">{ev.title || ev.original_name}</span>
                                                                        </a>
                                                                    ) : (
                                                                        <span
                                                                            key={ev.id}
                                                                            className="inline-flex max-w-full items-center gap-1 rounded-md border border-border bg-card px-2 py-0.5 text-[11px] font-medium text-foreground"
                                                                        >
                                                                            <Paperclip className="size-3 shrink-0 text-muted-foreground" />
                                                                            <span className="truncate">{ev.title || ev.original_name}</span>
                                                                        </span>
                                                                    ),
                                                                )}
                                                            </div>
                                                        )}
                                                    </div>

                                                    {/* Actions */}
                                                    <div className="flex items-center gap-1.5 shrink-0">
                                                        {canSubmit && part.status === 'planned' && onStart && (
                                                            <button
                                                                type="button"
                                                                onClick={() => onStart(part.id)}
                                                                className="inline-flex items-center gap-1 rounded-md border border-primary/20 bg-primary/10 px-2 py-1 text-[11px] font-bold text-primary hover:bg-primary/20"
                                                            >
                                                                <Play className="size-3" /> Start
                                                            </button>
                                                        )}

                                                        {canSubmit && (part.status === 'in_progress' || part.status === 'returned') && (
                                                            <>
                                                                {onCheckIn && (
                                                                    <button
                                                                        type="button"
                                                                        onClick={() => onCheckIn(part)}
                                                                        className="rounded-md border border-border bg-card px-2 py-1 text-[11px] font-medium text-foreground hover:bg-muted"
                                                                    >
                                                                        Check-in
                                                                    </button>
                                                                )}
                                                                {onSubmitDeliverable && (
                                                                    <button
                                                                        type="button"
                                                                        onClick={() => onSubmitDeliverable(part)}
                                                                        className="inline-flex items-center gap-1 rounded-md bg-primary px-2 py-1 text-[11px] font-bold text-primary-foreground hover:bg-primary/90"
                                                                    >
                                                                        <Check className="size-3" /> Complete
                                                                    </button>
                                                                )}
                                                            </>
                                                        )}

                                                        {canReview && part.status === 'submitted' && (
                                                            <>
                                                                {onApprove && (
                                                                    <button
                                                                        type="button"
                                                                        onClick={() => onApprove(part.id)}
                                                                        className="inline-flex items-center gap-1 rounded-md bg-emerald-600 px-2 py-1 text-[11px] font-bold text-white hover:bg-emerald-700"
                                                                    >
                                                                        <Check className="size-3" /> Approve
                                                                    </button>
                                                                )}
                                                                {onRequestRevisions && (
                                                                    <button
                                                                        type="button"
                                                                        onClick={() => onRequestRevisions(part)}
                                                                        className="rounded-md border border-border bg-card px-2 py-1 text-[11px] font-medium text-destructive hover:bg-destructive/10"
                                                                    >
                                                                        Revise
                                                                    </button>
                                                                )}
                                                            </>
                                                        )}

                                                        {part.status === 'approved' && (
                                                            <span className="inline-flex items-center gap-1 text-[11px] font-semibold text-emerald-600">
                                                                <CheckCircle2 className="size-3.5" /> Approved
                                                            </span>
                                                        )}
                                                    </div>
                                                </div>
                                            </div>
                                        );
                                    })}
                                </div>
                            </div>
                        </Card>
                    );
                })}
            </div>
        </section>
    );
}

function calculateBarPosition(
    start: string | null | undefined,
    end: string | null | undefined,
    days: DayCol[],
): { colStart: number; colSpan: number } {
    if (!start && !end) {
        return { colStart: 1, colSpan: 6 };
    }

    const startDate = start || end!;
    const endDate = end || start!;

    let startCol = 1;
    let endCol = 6;

    const startIndex = days.findIndex((d) => d.date === startDate);
    if (startIndex !== -1) {
        startCol = startIndex + 1;
    } else {
        const dateObj = new Date(startDate + 'T00:00:00');
        const dayOfWeek = dateObj.getDay(); // 0 is Sun, 1 is Mon...
        if (dayOfWeek >= 1 && dayOfWeek <= 6) {
            startCol = dayOfWeek;
        }
    }

    const endIndex = days.findIndex((d) => d.date === endDate);
    if (endIndex !== -1) {
        endCol = endIndex + 1;
    } else {
        const dateObj = new Date(endDate + 'T00:00:00');
        const dayOfWeek = dateObj.getDay();
        if (dayOfWeek >= 1 && dayOfWeek <= 6) {
            endCol = dayOfWeek;
        }
    }

    if (startCol > endCol) {
        endCol = startCol;
    }

    const colSpan = Math.max(1, endCol - startCol + 1);

    return { colStart: Math.min(startCol, 6), colSpan: Math.min(colSpan, 7 - startCol) };
}
