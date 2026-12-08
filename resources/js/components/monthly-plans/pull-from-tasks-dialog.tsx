import { useState } from 'react';
import { router } from '@inertiajs/react';
import {
    Calendar,
    ChevronDown,
    ChevronRight,
    Clock,
    CornerDownRight,
    Plus,
    Trash2,
    X,
} from 'lucide-react';
import { Badge, primaryButton, linkButton } from '../access/ui';
import { humanize, priorityTone } from '../../lib/projects';

export type TaskNode = {
    id: number;
    task_number: string;
    title: string;
    label: string;
    status: string;
    priority: string;
    start_date: string | null;
    due_date: string | null;
    estimated_hours: string | number | null;
    expected_output: string | null;
    assignee_user_id?: number | null;
    parent_task_id: number | null;
    subtasks: TaskNode[];
};

export type TaskPartInput = {
    start: string;
    end: string;
    label: string;
    hours: string;
    expected_output: string;
};

export type SelectedTaskConfig = {
    task_id: number;
    parts: TaskPartInput[];
};

type Props = {
    open: boolean;
    onClose: () => void;
    planId?: number;
    periodStart: string | null;
    periodEnd: string | null;
    tasksTree: {
        assigned: TaskNode[];
        owned: TaskNode[];
        reviewing: TaskNode[];
    };
    onConfirm?: (selected: { task: TaskNode; parts: TaskPartInput[] }[]) => void;
};

export default function PullFromTasksDialog({
    open,
    onClose,
    planId,
    periodStart,
    periodEnd,
    tasksTree,
    onConfirm,
}: Props) {
    const [activeTab, setActiveTab] = useState<'assigned' | 'owned' | 'reviewing'>('assigned');
    const [selectedTasks, setSelectedTasks] = useState<Record<number, TaskPartInput[]>>({});
    const [submitting, setSubmitting] = useState(false);
    const [errorMessage, setErrorMessage] = useState<string | null>(null);

    if (!open) return null;

    const defaultStart = periodStart || new Date().toISOString().split('T')[0];
    const defaultEnd = periodEnd || periodStart || new Date().toISOString().split('T')[0];

    const currentList = tasksTree[activeTab] || [];

    function toggleTask(task: TaskNode) {
        setErrorMessage(null);
        setSelectedTasks((prev) => {
            const next = { ...prev };
            if (next[task.id]) {
                delete next[task.id];
            } else {
                // Initial dates constrained within plan and task boundaries
                let start = defaultStart;
                let end = defaultEnd;

                if (task.start_date && task.start_date > start) {
                    start = task.start_date;
                }
                if (task.due_date && task.due_date < end) {
                    end = task.due_date;
                }
                if (start > end) {
                    start = end;
                }

                next[task.id] = [
                    {
                        start,
                        end,
                        label: 'Part 1',
                        hours: task.estimated_hours ? String(task.estimated_hours) : '',
                        expected_output: task.expected_output || task.title,
                    },
                ];
            }
            return next;
        });
    }

    function addPart(taskId: number) {
        setSelectedTasks((prev) => {
            const parts = prev[taskId] || [];
            const nextNum = parts.length + 1;
            return {
                ...prev,
                [taskId]: [
                    ...parts,
                    {
                        start: defaultStart,
                        end: defaultEnd,
                        label: `Part ${nextNum}`,
                        hours: '',
                        expected_output: '',
                    },
                ],
            };
        });
    }

    function removePart(taskId: number, index: number) {
        setSelectedTasks((prev) => {
            const parts = prev[taskId] || [];
            if (parts.length <= 1) return prev;
            return {
                ...prev,
                [taskId]: parts.filter((_, i) => i !== index),
            };
        });
    }

    function updatePart(taskId: number, index: number, field: keyof TaskPartInput, value: string) {
        setSelectedTasks((prev) => {
            const parts = [...(prev[taskId] || [])];
            if (!parts[index]) return prev;
            parts[index] = { ...parts[index], [field]: value };
            return {
                ...prev,
                [taskId]: parts,
            };
        });
    }

    function handleSubmit() {
        const taskEntries = Object.entries(selectedTasks);
        if (taskEntries.length === 0) return;

        if (onConfirm) {
            const allTasks: Record<number, TaskNode> = {};
            const collect = (nodes: TaskNode[]) => {
                for (const node of nodes) {
                    allTasks[node.id] = node;
                    if (node.subtasks && node.subtasks.length > 0) {
                        collect(node.subtasks);
                    }
                }
            };
            collect(tasksTree.assigned || []);
            collect(tasksTree.owned || []);
            collect(tasksTree.reviewing || []);

            const result = taskEntries
                .filter(([_, parts]) => parts.length > 0)
                .map(([idStr, parts]) => ({
                    task: allTasks[Number(idStr)],
                    parts,
                }))
                .filter((item): item is { task: TaskNode; parts: TaskPartInput[] } => Boolean(item.task));

            onConfirm(result);
            setSelectedTasks({});
            onClose();
            return;
        }

        if (!planId) return;

        setSubmitting(true);
        setErrorMessage(null);

        const payloadTasks = taskEntries.map(([idStr, parts]) => ({
            task_id: Number(idStr),
            parts: parts.map((p, idx) => ({
                start: p.start,
                end: p.end,
                label: p.label || `Part ${idx + 1}`,
                hours: p.hours ? Number(p.hours) : null,
                expected_output: p.expected_output || null,
            })),
        }));

        router.post(
            `/monthly-plans/${planId}/pull-tasks`,
            { tasks: payloadTasks } as never,
            {
                preserveScroll: true,
                onSuccess: () => {
                    setSubmitting(false);
                    setSelectedTasks({});
                    onClose();
                },
                onError: (errors) => {
                    setSubmitting(false);
                    const firstError = Object.values(errors)[0];
                    setErrorMessage(typeof firstError === 'string' ? firstError : 'Failed to pull tasks.');
                },
            },
        );
    }

    const selectedCount = Object.keys(selectedTasks).length;

    return (
        <div className="fixed inset-0 z-50 flex items-center justify-center bg-black/60 p-4 backdrop-blur-xs">
            <div className="flex h-[88vh] w-full max-w-4xl flex-col rounded-2xl border border-border bg-card shadow-2xl animate-in fade-in zoom-in-95">
                {/* Header */}
                <div className="flex items-center justify-between border-b border-border px-6 py-4">
                    <div>
                        <h2 className="text-lg font-bold text-foreground">Pull from My Tasks</h2>
                        <p className="text-xs text-muted-foreground mt-0.5">
                            Select open tasks or subtasks to schedule across this month. Split larger tasks into parts.
                        </p>
                    </div>
                    <button
                        type="button"
                        onClick={onClose}
                        className="rounded-lg p-1.5 text-muted-foreground hover:bg-muted hover:text-foreground"
                    >
                        <X className="size-5" />
                    </button>
                </div>

                {/* Tabs */}
                <div className="flex items-center gap-2 border-b border-border bg-muted/40 px-6 py-2.5">
                    <button
                        type="button"
                        onClick={() => setActiveTab('assigned')}
                        className={`rounded-lg px-3 py-1.5 text-xs font-semibold transition-colors ${
                            activeTab === 'assigned'
                                ? 'bg-primary text-primary-foreground shadow-xs'
                                : 'text-muted-foreground hover:bg-muted hover:text-foreground'
                        }`}
                    >
                        Assigned to Me ({tasksTree.assigned?.length || 0})
                    </button>
                    <button
                        type="button"
                        onClick={() => setActiveTab('owned')}
                        className={`rounded-lg px-3 py-1.5 text-xs font-semibold transition-colors ${
                            activeTab === 'owned'
                                ? 'bg-primary text-primary-foreground shadow-xs'
                                : 'text-muted-foreground hover:bg-muted hover:text-foreground'
                        }`}
                    >
                        Owned by Me ({tasksTree.owned?.length || 0})
                    </button>
                    <button
                        type="button"
                        onClick={() => setActiveTab('reviewing')}
                        className={`rounded-lg px-3 py-1.5 text-xs font-semibold transition-colors ${
                            activeTab === 'reviewing'
                                ? 'bg-primary text-primary-foreground shadow-xs'
                                : 'text-muted-foreground hover:bg-muted hover:text-foreground'
                        }`}
                    >
                        Reviewing ({tasksTree.reviewing?.length || 0})
                    </button>
                </div>

                {/* Body Content */}
                <div className="flex-1 overflow-y-auto p-6 space-y-4">
                    {errorMessage && (
                        <div className="rounded-xl border border-destructive/30 bg-destructive/10 p-3 text-xs text-destructive">
                            {errorMessage}
                        </div>
                    )}

                    {currentList.length === 0 ? (
                        <div className="py-16 text-center text-sm text-muted-foreground">
                            No open tasks found in this category.
                        </div>
                    ) : (
                        <div className="space-y-3">
                            {currentList.map((task) => (
                                <TaskTreeNode
                                    key={task.id}
                                    task={task}
                                    depth={0}
                                    selectedTasks={selectedTasks}
                                    onToggleTask={toggleTask}
                                    onAddPart={addPart}
                                    onRemovePart={removePart}
                                    onUpdatePart={updatePart}
                                    planStart={periodStart}
                                    planEnd={periodEnd}
                                />
                            ))}
                        </div>
                    )}
                </div>

                {/* Footer */}
                <div className="flex items-center justify-between border-t border-border bg-muted/20 px-6 py-4">
                    <div className="text-xs text-muted-foreground">
                        {selectedCount === 0 ? (
                            <span>Select tasks to pull into plan.</span>
                        ) : (
                            <span className="font-semibold text-foreground">
                                {selectedCount} {selectedCount === 1 ? 'task' : 'tasks'} selected
                            </span>
                        )}
                    </div>
                    <div className="flex items-center gap-2">
                        <button type="button" onClick={onClose} className={linkButton} disabled={submitting}>
                            Cancel
                        </button>
                        <button
                            type="button"
                            onClick={handleSubmit}
                            disabled={selectedCount === 0 || submitting}
                            className={primaryButton}
                        >
                            {submitting ? 'Pulling...' : `Pull ${selectedCount > 0 ? selectedCount : ''} to Plan`}
                        </button>
                    </div>
                </div>
            </div>
        </div>
    );
}

function TaskTreeNode({
    task,
    depth,
    selectedTasks,
    onToggleTask,
    onAddPart,
    onRemovePart,
    onUpdatePart,
    planStart,
    planEnd,
}: {
    task: TaskNode;
    depth: number;
    selectedTasks: Record<number, TaskPartInput[]>;
    onToggleTask: (task: TaskNode) => void;
    onAddPart: (taskId: number) => void;
    onRemovePart: (taskId: number, index: number) => void;
    onUpdatePart: (taskId: number, index: number, field: keyof TaskPartInput, value: string) => void;
    planStart: string | null;
    planEnd: string | null;
}) {
    const isSelected = Boolean(selectedTasks[task.id]);
    const parts = selectedTasks[task.id] || [];

    return (
        <div className={`space-y-2 ${depth > 0 ? 'ml-6 border-l-2 border-border/80 pl-3' : ''}`}>
            <div
                className={`flex flex-col rounded-xl border p-3 transition-colors ${
                    isSelected
                        ? 'border-primary/50 bg-primary/5 shadow-xs'
                        : 'border-border bg-card hover:border-border/80'
                }`}
            >
                <div className="flex items-start gap-3">
                    <input
                        type="checkbox"
                        checked={isSelected}
                        onChange={() => onToggleTask(task)}
                        className="mt-1 size-4 rounded border-border text-primary focus:ring-primary"
                        id={`task_chk_${task.id}`}
                    />
                    <div className="flex-1 min-w-0">
                        <div className="flex flex-wrap items-center gap-2">
                            <span className="font-mono text-xs font-semibold text-muted-foreground">
                                {task.task_number}
                            </span>
                            <Badge tone="blue">{humanize(task.status)}</Badge>
                            <Badge tone={priorityTone(task.priority)}>{humanize(task.priority)}</Badge>
                            {task.due_date && (
                                <span className="inline-flex items-center gap-1 text-[11px] text-muted-foreground">
                                    <Calendar className="size-3" /> Due {task.due_date}
                                </span>
                            )}
                            {task.estimated_hours && (
                                <span className="inline-flex items-center gap-1 text-[11px] text-muted-foreground">
                                    <Clock className="size-3" /> {task.estimated_hours}h
                                </span>
                            )}
                        </div>
                        <label
                            htmlFor={`task_chk_${task.id}`}
                            className="mt-1 block text-sm font-semibold text-foreground cursor-pointer"
                        >
                            {task.title}
                        </label>
                    </div>
                </div>

                {/* Parts Configuration when selected */}
                {isSelected && (
                    <div className="mt-3 space-y-2.5 rounded-lg border border-border/60 bg-background/80 p-3">
                        <div className="flex items-center justify-between text-xs font-semibold text-muted-foreground">
                            <span>Plan Parts for this Task</span>
                            <button
                                type="button"
                                onClick={() => onAddPart(task.id)}
                                className="inline-flex items-center gap-1 text-primary hover:underline"
                            >
                                <Plus className="size-3" /> Add Part
                            </button>
                        </div>

                        {parts.map((part, index) => (
                            <div
                                key={index}
                                className="flex flex-wrap items-center gap-2 rounded-md border border-border/40 bg-card p-2 text-xs"
                            >
                                <div className="w-24">
                                    <input
                                        type="text"
                                        placeholder="Label (e.g. Part 1)"
                                        value={part.label}
                                        onChange={(e) => onUpdatePart(task.id, index, 'label', e.target.value)}
                                        className="h-8 w-full rounded border border-border px-2 text-xs"
                                    />
                                </div>
                                <div className="flex items-center gap-1">
                                    <input
                                        type="date"
                                        value={part.start}
                                        min={task.start_date || planStart || undefined}
                                        max={task.due_date || planEnd || undefined}
                                        onChange={(e) => onUpdatePart(task.id, index, 'start', e.target.value)}
                                        className="h-8 rounded border border-border px-2 text-xs"
                                    />
                                    <span className="text-muted-foreground">→</span>
                                    <input
                                        type="date"
                                        value={part.end}
                                        min={part.start || task.start_date || planStart || undefined}
                                        max={task.due_date || planEnd || undefined}
                                        onChange={(e) => onUpdatePart(task.id, index, 'end', e.target.value)}
                                        className="h-8 rounded border border-border px-2 text-xs"
                                    />
                                </div>
                                <div className="w-16">
                                    <input
                                        type="number"
                                        step="0.5"
                                        placeholder="Hours"
                                        value={part.hours}
                                        onChange={(e) => onUpdatePart(task.id, index, 'hours', e.target.value)}
                                        className="h-8 w-full rounded border border-border px-2 text-xs"
                                    />
                                </div>
                                <div className="flex-1 min-w-[140px]">
                                    <input
                                        type="text"
                                        placeholder="Expected deliverable output"
                                        value={part.expected_output}
                                        onChange={(e) =>
                                            onUpdatePart(task.id, index, 'expected_output', e.target.value)
                                        }
                                        className="h-8 w-full rounded border border-border px-2 text-xs"
                                    />
                                </div>
                                {parts.length > 1 && (
                                    <button
                                        type="button"
                                        onClick={() => onRemovePart(task.id, index)}
                                        className="rounded p-1 text-muted-foreground hover:bg-destructive/10 hover:text-destructive"
                                        title="Remove part"
                                    >
                                        <Trash2 className="size-3.5" />
                                    </button>
                                )}
                            </div>
                        ))}
                    </div>
                )}
            </div>

            {/* Subtasks recursion */}
            {task.subtasks && task.subtasks.length > 0 && (
                <div className="space-y-2">
                    {task.subtasks.map((sub) => (
                        <TaskTreeNode
                            key={sub.id}
                            task={sub}
                            depth={depth + 1}
                            selectedTasks={selectedTasks}
                            onToggleTask={onToggleTask}
                            onAddPart={onAddPart}
                            onRemovePart={onRemovePart}
                            onUpdatePart={onUpdatePart}
                            planStart={planStart}
                            planEnd={planEnd}
                        />
                    ))}
                </div>
            )}
        </div>
    );
}
