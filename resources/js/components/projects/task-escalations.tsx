import { Link, router, useForm } from '@inertiajs/react';
import { ArrowUpRight, Calendar, Edit3, Eye, FolderKanban, ListChecks, Undo2, User } from 'lucide-react';
import { useState, type FormEvent } from 'react';
import MonitoringQuestions, { type MonitoringQuestionItem } from '@/components/projects/monitoring-questions';
import { Badge } from '@/components/shadcn/badge';
import { Button } from '@/components/shadcn/button';
import {
    Dialog,
    DialogContent,
    DialogDescription,
    DialogFooter,
    DialogHeader,
    DialogTitle,
} from '@/components/shadcn/dialog';
import { Input } from '@/components/shadcn/input';
import { Textarea } from '@/components/shadcn/textarea';
import FormField from '@/components/ui/form-field';

export type ProjectTaskEscalationRow = {
    id: number;
    escalation_number: string;
    item_type: 'project' | 'task';
    task_id: number | null;
    task_number: string | null;
    task_title: string | null;
    task_status: string | null;
    task_priority: string | null;
    task_due_date: string | null;
    task_assignee: string | null;
    curated_title: string;
    summary: string | null;
    urgency: string;
    status: string;
    status_label: string;
    submitted_by: string | null;
    submitted_at: string | null;
    reviewed_by: string | null;
    reviewed_at: string | null;
    review_note: string | null;
    editable: boolean;
    questions?: MonitoringQuestionItem[];
};

function statusVariant(status: string): 'default' | 'secondary' | 'destructive' | 'outline' {
    switch (status) {
        case 'resolved':
            return 'default';
        case 'returned':
            return 'destructive';
        case 'acknowledged':
            return 'secondary';
        default:
            return 'outline';
    }
}

export default function ProjectTaskEscalations({
    projectId,
    projectName,
    projectStatusLabel,
    projectLeadOrOwner,
    escalations,
    canEscalate,
    canReview = false,
    onShareProject,
}: {
    projectId: number;
    projectName: string;
    projectStatusLabel: string;
    projectLeadOrOwner: string | null;
    escalations: ProjectTaskEscalationRow[];
    canEscalate: boolean;
    canReview?: boolean;
    onShareProject: () => void;
}) {
    const [editing, setEditing] = useState<ProjectTaskEscalationRow | null>(null);
    const [withdrawing, setWithdrawing] = useState<ProjectTaskEscalationRow | null>(null);
    const [busyWithdraw, setBusyWithdraw] = useState(false);

    const form = useForm({
        curated_title: '',
        summary: '',
        urgency: 'normal',
    });

    const hasActiveProjectShare = escalations.some(
        (e) => e.item_type === 'project' && ['submitted', 'acknowledged', 'returned'].includes(e.status),
    );

    function openEdit(row: ProjectTaskEscalationRow) {
        setEditing(row);
        form.clearErrors();
        form.setData({
            curated_title: row.curated_title,
            summary: row.summary ?? '',
            urgency: row.urgency,
        });
    }

    function submitEdit(e: FormEvent) {
        e.preventDefault();
        if (!editing) {
            return;
        }
        form.put(`/projects/${projectId}/escalations/${editing.id}`, {
            preserveScroll: true,
            onSuccess: () => setEditing(null),
        });
    }

    function confirmWithdraw() {
        if (!withdrawing) {
            return;
        }
        setBusyWithdraw(true);
        router.post(
            `/projects/${projectId}/escalations/${withdrawing.id}/withdraw`,
            {},
            {
                preserveScroll: true,
                onFinish: () => {
                    setBusyWithdraw(false);
                    setWithdrawing(null);
                },
            },
        );
    }

    return (
        <div className="space-y-4">
            <div className="flex flex-wrap items-center justify-between gap-3 rounded-xl border border-border bg-card p-5">
                <div>
                    <h3 className="text-base font-semibold text-foreground">
                        Shared with Operations Monitoring
                    </h3>
                    <p className="mt-0.5 text-sm text-muted-foreground">
                        Items from this project currently visible to the Operations Manager. Tip: you can click{' '}
                        <strong>Share with Ops</strong> directly on any task in the <strong>Tasks</strong> tab, or share
                        the whole project.
                    </p>
                </div>
                <div className="flex flex-wrap items-center gap-2">
                    {canReview && (
                        <Button asChild variant="outline" size="sm">
                            <Link href="/projects/escalations">
                                Open Monitoring Board
                                <ArrowUpRight className="ml-1 size-3.5" />
                            </Link>
                        </Button>
                    )}
                    {canEscalate && !hasActiveProjectShare && (
                        <Button type="button" size="sm" onClick={onShareProject}>
                            <FolderKanban className="mr-1.5 size-4" />
                            Share Project with Ops
                        </Button>
                    )}
                </div>
            </div>

            {escalations.length === 0 ? (
                <div className="rounded-xl border border-dashed border-border bg-card/50 p-10 text-center text-sm text-muted-foreground">
                    Nothing from this project has been shared with Operations Monitoring yet. Use{' '}
                    <strong>Share with Ops</strong> on the project header or on any task in the{' '}
                    <strong>Tasks</strong> tab.
                </div>
            ) : (
                <div className="space-y-3">
                    {escalations.map((item) => {
                        const isProject = item.item_type === 'project';
                        return (
                            <div
                                key={item.id}
                                className="rounded-xl border border-border bg-card p-5 shadow-2xs"
                            >
                                <div className="flex flex-wrap items-start justify-between gap-3">
                                    <div className="space-y-1">
                                        <div className="flex flex-wrap items-center gap-2">
                                            <Badge variant="secondary" className="gap-1">
                                                {isProject ? (
                                                    <FolderKanban className="size-3" />
                                                ) : (
                                                    <ListChecks className="size-3" />
                                                )}
                                                {isProject ? 'Project' : 'Task'}
                                            </Badge>
                                            <span className="font-mono text-xs text-muted-foreground">
                                                {item.escalation_number}
                                            </span>
                                            <Badge variant={statusVariant(item.status)}>
                                                {item.status_label}
                                            </Badge>
                                        </div>
                                        <h4 className="text-sm font-semibold text-foreground">
                                            {item.curated_title}
                                        </h4>
                                    </div>

                                    <div className="flex items-center gap-1.5">
                                        {canReview && (
                                            <Button asChild variant="outline" size="sm">
                                                <Link href={`/projects/escalations/${item.id}`}>
                                                    <Eye className="mr-1 size-3.5" />
                                                    Details & Q&A
                                                </Link>
                                            </Button>
                                        )}
                                        {canEscalate && item.editable && (
                                            <>
                                                <Button
                                                    type="button"
                                                    variant="outline"
                                                    size="sm"
                                                    onClick={() => openEdit(item)}
                                                >
                                                    <Edit3 className="mr-1 size-3.5" />
                                                    Edit Note
                                                </Button>
                                                <Button
                                                    type="button"
                                                    variant="outline"
                                                    size="sm"
                                                    onClick={() => setWithdrawing(item)}
                                                >
                                                    <Undo2 className="mr-1 size-3.5" />
                                                    Remove
                                                </Button>
                                            </>
                                        )}
                                    </div>
                                </div>

                                {item.summary && (
                                    <p className="mt-2 whitespace-pre-line text-sm text-foreground/90">
                                        {item.summary}
                                    </p>
                                )}

                                <div className="mt-3 flex flex-wrap items-center gap-x-4 gap-y-1.5 rounded-lg border border-border/70 bg-muted/40 px-3.5 py-2.5 text-xs text-muted-foreground">
                                    <span className="inline-flex items-center gap-1">
                                        <User className="size-3.5" />
                                        {isProject ? 'Lead / Owner:' : 'Working on it:'}{' '}
                                        <strong className="text-foreground">
                                            {isProject
                                                ? projectLeadOrOwner ?? 'Not assigned'
                                                : item.task_assignee ?? 'Unassigned'}
                                        </strong>
                                    </span>
                                    <span>
                                        Live status:{' '}
                                        <strong className="text-foreground">
                                            {isProject ? projectStatusLabel : item.task_status ?? '—'}
                                        </strong>
                                    </span>
                                    {!isProject && item.task_due_date && (
                                        <span className="inline-flex items-center gap-1">
                                            <Calendar className="size-3.5" />
                                            Due: <strong className="text-foreground">{item.task_due_date}</strong>
                                        </span>
                                    )}
                                    {!isProject && item.task_number && (
                                        <span>
                                            Ref: <span className="font-mono">{item.task_number}</span>
                                            {item.task_title && item.task_title !== item.curated_title
                                                ? ` (${item.task_title})`
                                                : ''}
                                        </span>
                                    )}
                                    {isProject && item.curated_title !== projectName && (
                                        <span>Original project: {projectName}</span>
                                    )}
                                </div>

                                {(item.questions?.length ?? 0) > 0 && (
                                    <div className="mt-3">
                                        <MonitoringQuestions
                                            escalationId={item.id}
                                            questions={item.questions ?? []}
                                            canAnswer={canEscalate}
                                            defaultExpanded={
                                                (item.questions ?? []).some((q) => !q.is_answered)
                                            }
                                        />
                                    </div>
                                )}
                            </div>
                        );
                    })}
                </div>
            )}

            {/* Edit / Reply Dialog */}
            <Dialog open={editing !== null} onOpenChange={(open) => !open && setEditing(null)}>
                <DialogContent className="sm:max-w-lg">
                    <form onSubmit={submitEdit}>
                        <DialogHeader>
                            <DialogTitle>
                                {editing?.status === 'returned'
                                    ? `Reply to Operations (${editing.escalation_number})`
                                    : `Edit Shared Item (${editing?.escalation_number})`}
                            </DialogTitle>
                            <DialogDescription>
                                Update the title or note shown on the Operations Monitoring board. The original record
                                stays untouched.
                            </DialogDescription>
                        </DialogHeader>

                        {editing?.review_note && (
                            <div className="mt-3 rounded-lg border border-amber-300 bg-amber-100 p-3 text-xs text-amber-950">
                                <strong>Operations asked:</strong> {editing.review_note}
                            </div>
                        )}

                        <div className="mt-4 space-y-4">
                            <FormField label="Display Title" htmlFor="edit_ops_title" error={form.errors.curated_title}>
                                <Input
                                    id="edit_ops_title"
                                    value={form.data.curated_title}
                                    onChange={(e) => form.setData('curated_title', e.target.value)}
                                />
                            </FormField>
                            <FormField
                                label={editing?.status === 'returned' ? 'Your Reply / Updated Note' : 'Note (optional)'}
                                htmlFor="edit_ops_summary"
                                error={form.errors.summary}
                            >
                                <Textarea
                                    id="edit_ops_summary"
                                    rows={3}
                                    value={form.data.summary}
                                    onChange={(e) => form.setData('summary', e.target.value)}
                                />
                            </FormField>
                        </div>

                        <DialogFooter className="mt-5">
                            <Button type="button" variant="outline" onClick={() => setEditing(null)}>
                                Cancel
                            </Button>
                            <Button type="submit" disabled={form.processing}>
                                {form.processing
                                    ? 'Saving...'
                                    : editing?.status === 'returned'
                                      ? 'Send Reply'
                                      : 'Save Changes'}
                            </Button>
                        </DialogFooter>
                    </form>
                </DialogContent>
            </Dialog>

            {/* Remove Confirmation Dialog */}
            <Dialog open={withdrawing !== null} onOpenChange={(open) => !open && setWithdrawing(null)}>
                <DialogContent>
                    <DialogHeader>
                        <DialogTitle>Remove from Operations Monitoring?</DialogTitle>
                        <DialogDescription>
                            This will remove <strong>{withdrawing?.curated_title}</strong> from the active Operations
                            Monitoring board. The underlying project or task is not affected.
                        </DialogDescription>
                    </DialogHeader>
                    <DialogFooter>
                        <Button
                            type="button"
                            variant="outline"
                            onClick={() => setWithdrawing(null)}
                            disabled={busyWithdraw}
                        >
                            Keep
                        </Button>
                        <Button
                            type="button"
                            variant="destructive"
                            onClick={confirmWithdraw}
                            disabled={busyWithdraw}
                        >
                            {busyWithdraw ? 'Removing...' : 'Remove'}
                        </Button>
                    </DialogFooter>
                </DialogContent>
            </Dialog>
        </div>
    );
}
