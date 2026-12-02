import { router } from '@inertiajs/react';
import { CheckSquare, Search, Send, Square, X } from 'lucide-react';
import { useMemo, useState } from 'react';
import type { TimelineTask } from '@/components/projects/project-timeline';
import { Badge } from '@/components/shadcn/badge';
import { Button } from '@/components/shadcn/button';
import { humanize } from '@/lib/projects';

type Props = {
    open: boolean;
    onClose: () => void;
    projectId: number;
    projectName: string;
    tasks: TimelineTask[];
    alreadyMonitoredTaskIds: number[];
    onSuccess?: () => void;
};

export default function BulkShareTasksModal({
    open,
    onClose,
    projectId,
    projectName,
    tasks,
    alreadyMonitoredTaskIds,
    onSuccess,
}: Props) {
    const [selectedIds, setSelectedIds] = useState<number[]>([]);
    const [search, setSearch] = useState('');
    const [submitting, setSubmitting] = useState(false);

    const monitoredSet = useMemo(() => new Set(alreadyMonitoredTaskIds), [alreadyMonitoredTaskIds]);

    const availableTasks = useMemo(
        () => tasks.filter((t) => !monitoredSet.has(t.id)),
        [tasks, monitoredSet],
    );

    const filteredTasks = useMemo(() => {
        const q = search.trim().toLowerCase();
        if (!q) {
            return availableTasks;
        }
        return availableTasks.filter(
            (t) =>
                t.title.toLowerCase().includes(q) ||
                t.task_number.toLowerCase().includes(q) ||
                (t.assignee ?? '').toLowerCase().includes(q),
        );
    }, [availableTasks, search]);

    if (!open) {
        return null;
    }

    const allFilteredSelected =
        filteredTasks.length > 0 && filteredTasks.every((t) => selectedIds.includes(t.id));

    function toggleTask(id: number) {
        setSelectedIds((prev) =>
            prev.includes(id) ? prev.filter((item) => item !== id) : [...prev, id],
        );
    }

    function toggleSelectAll() {
        if (allFilteredSelected) {
            const visibleIds = new Set(filteredTasks.map((t) => t.id));
            setSelectedIds((prev) => prev.filter((id) => !visibleIds.has(id)));
        } else {
            const merged = new Set([...selectedIds, ...filteredTasks.map((t) => t.id)]);
            setSelectedIds(Array.from(merged));
        }
    }

    function handleSubmit() {
        if (selectedIds.length === 0 || submitting) {
            return;
        }
        setSubmitting(true);
        router.post(
            `/projects/${projectId}/escalations/bulk`,
            { task_ids: selectedIds },
            {
                preserveScroll: true,
                onSuccess: () => {
                    setSelectedIds([]);
                    setSearch('');
                    onSuccess?.();
                    onClose();
                },
                onFinish: () => setSubmitting(false),
            },
        );
    }

    return (
        <div
            className="fixed inset-0 z-40 flex items-center justify-center bg-slate-950/50 p-4 backdrop-blur-[2px]"
            role="dialog"
            aria-modal="true"
            onClick={(e) => {
                if (e.target === e.currentTarget && !submitting) {
                    onClose();
                }
            }}
        >
            <div className="flex max-h-[85vh] w-full max-w-2xl flex-col overflow-hidden rounded-2xl border border-border bg-card shadow-2xl">
                {/* Header */}
                <div className="flex items-start justify-between gap-3 border-b border-border/80 bg-muted/30 px-6 py-4">
                    <div className="min-w-0">
                        <h2 className="text-base font-semibold text-foreground">
                            Bulk Share Tasks to Operations Monitoring
                        </h2>
                        <p className="mt-0.5 text-xs text-muted-foreground">
                            Select tasks from <span className="font-medium text-foreground">{projectName}</span> to share as-is with Operations. Live status and assignees stay synced automatically.
                        </p>
                    </div>
                    <button
                        type="button"
                        onClick={onClose}
                        disabled={submitting}
                        aria-label="Close"
                        className="rounded-lg p-1.5 text-muted-foreground hover:bg-muted hover:text-foreground"
                    >
                        <X className="size-4" />
                    </button>
                </div>

                {/* Toolbar */}
                <div className="flex flex-wrap items-center justify-between gap-2 border-b border-border/80 px-6 py-3">
                    <div className="relative flex-1 min-w-[200px]">
                        <Search className="pointer-events-none absolute left-3 top-1/2 size-4 -translate-y-1/2 text-muted-foreground" />
                        <input
                            type="text"
                            value={search}
                            onChange={(e) => setSearch(e.target.value)}
                            placeholder="Filter tasks by title, number, or assignee..."
                            className="h-9 w-full rounded-lg border border-input bg-background pl-9 pr-3 text-sm focus:border-primary focus:outline-none focus:ring-2 focus:ring-primary/15"
                        />
                    </div>
                    <div className="flex items-center gap-2">
                        {alreadyMonitoredTaskIds.length > 0 && (
                            <span className="text-xs text-muted-foreground">
                                {alreadyMonitoredTaskIds.length} already monitored
                            </span>
                        )}
                        {filteredTasks.length > 0 && (
                            <Button type="button" variant="outline" size="sm" onClick={toggleSelectAll}>
                                {allFilteredSelected ? 'Deselect All' : `Select All (${filteredTasks.length})`}
                            </Button>
                        )}
                    </div>
                </div>

                {/* Task list */}
                <div className="flex-1 overflow-y-auto px-6 py-3">
                    {availableTasks.length === 0 ? (
                        <div className="py-10 text-center text-sm text-muted-foreground">
                            All tasks in this project are already shared with Operations Monitoring (or no tasks exist yet).
                        </div>
                    ) : filteredTasks.length === 0 ? (
                        <div className="py-10 text-center text-sm text-muted-foreground">
                            No unshared tasks match &ldquo;{search}&rdquo;.
                        </div>
                    ) : (
                        <ul className="divide-y divide-border/70">
                            {filteredTasks.map((task) => {
                                const checked = selectedIds.includes(task.id);
                                return (
                                    <li key={task.id}>
                                        <button
                                            type="button"
                                            onClick={() => toggleTask(task.id)}
                                            className={`flex w-full items-start gap-3 rounded-lg px-3 py-2.5 text-left transition-colors ${
                                                checked ? 'bg-primary/5' : 'hover:bg-muted/40'
                                            }`}
                                        >
                                            <span className="mt-0.5 shrink-0 text-primary">
                                                {checked ? (
                                                    <CheckSquare className="size-4" />
                                                ) : (
                                                    <Square className="size-4 text-muted-foreground" />
                                                )}
                                            </span>
                                            <div className="min-w-0 flex-1">
                                                <div className="flex flex-wrap items-center gap-2">
                                                    <span className="font-mono text-xs text-muted-foreground">
                                                        {task.task_number}
                                                    </span>
                                                    <span className="text-sm font-medium text-foreground">
                                                        {task.title}
                                                    </span>
                                                </div>
                                                <div className="mt-1 flex flex-wrap items-center gap-2 text-xs text-muted-foreground">
                                                    <Badge variant="outline" className="text-[11px] font-normal">
                                                        {humanize(task.status)}
                                                    </Badge>
                                                    <span>Assignee: {task.assignee ?? 'Unassigned'}</span>
                                                    {task.due_date && <span>· Due {task.due_date}</span>}
                                                </div>
                                            </div>
                                        </button>
                                    </li>
                                );
                            })}
                        </ul>
                    )}
                </div>

                {/* Footer */}
                <div className="flex items-center justify-between gap-3 border-t border-border/80 bg-muted/20 px-6 py-4">
                    <span className="text-xs font-medium text-muted-foreground">
                        {selectedIds.length} task(s) selected
                    </span>
                    <div className="flex items-center gap-2">
                        <Button
                            type="button"
                            variant="outline"
                            onClick={onClose}
                            disabled={submitting}
                        >
                            Cancel
                        </Button>
                        <Button
                            type="button"
                            disabled={selectedIds.length === 0 || submitting}
                            onClick={handleSubmit}
                        >
                            <Send className="mr-1.5 size-3.5" />
                            {submitting
                                ? 'Sharing...'
                                : `Share ${selectedIds.length || ''} Selected as-is`}
                        </Button>
                    </div>
                </div>
            </div>
        </div>
    );
}
