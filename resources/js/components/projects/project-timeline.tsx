import { useMemo, useState } from 'react';
import { Link } from '@inertiajs/react';
import { Calendar, ChevronRight, AlertTriangle, CheckCircle2, Clock, Eye, Layers } from 'lucide-react';
import { Badge } from '@/components/access/ui';
import { itemStatusTone, projectStatusTone } from '@/lib/projects';

export type TimelineTask = {
    id: number;
    task_number: string;
    title: string;
    status: string;
    priority: string;
    start_date: string | null;
    due_date: string;
    milestone_id: number | null;
    deliverable_id: number | null;
    assignee: string | null;
    predecessor_ids: number[];
};

export type TimelineMilestone = {
    id: number;
    title: string;
    description: string | null;
    due_date: string | null;
    status: string;
    progress_weight: number;
    completed_at: string | null;
    overdue: boolean;
};

export type TimelineDeliverable = {
    id: number;
    title: string;
    description: string | null;
    due_date: string | null;
    status: string;
    progress_weight: number;
    milestone_id: number | null;
    overdue: boolean;
};

type ProjectTimelineProps = {
    project: {
        id: number;
        name: string;
        start_date: string | null;
        planned_end_date: string | null;
    };
    milestones: TimelineMilestone[];
    deliverables: TimelineDeliverable[];
    tasks: TimelineTask[];
};

export function ProjectTimeline({ project, milestones, deliverables, tasks }: ProjectTimelineProps) {
    const [selectedMilestoneId, setSelectedMilestoneId] = useState<string>('all');
    const [hideCompleted, setHideCompleted] = useState(false);
    const [scale, setScale] = useState<'weeks' | 'months'>('weeks');

    // Build task lookup map for predecessors
    const taskMap = useMemo(() => new Map(tasks.map((t) => [t.id, t])), [tasks]);

    // Filter tasks
    const filteredTasks = useMemo(() => {
        return tasks.filter((task) => {
            if (hideCompleted && (task.status === 'completed' || task.status === 'cancelled')) {
                return false;
            }
            if (selectedMilestoneId !== 'all') {
                const mid = Number(selectedMilestoneId);
                return task.milestone_id === mid;
            }
            return true;
        });
    }, [tasks, selectedMilestoneId, hideCompleted]);

    // Calculate timeline date bounds
    const { startDate, endDate, totalDays, timeColumns } = useMemo(() => {
        const dates: Date[] = [];
        if (project.start_date) dates.push(new Date(project.start_date));
        if (project.planned_end_date) dates.push(new Date(project.planned_end_date));

        milestones.forEach((m) => {
            if (m.due_date) dates.push(new Date(m.due_date));
        });

        tasks.forEach((t) => {
            if (t.start_date) dates.push(new Date(t.start_date));
            if (t.due_date) dates.push(new Date(t.due_date));
        });

        const today = new Date();
        dates.push(today);

        const validDates = dates.filter((d) => !isNaN(d.getTime()));
        const minTime = validDates.length > 0 ? Math.min(...validDates.map((d) => d.getTime())) : today.getTime();
        const maxTime = validDates.length > 0 ? Math.max(...validDates.map((d) => d.getTime())) : today.getTime();

        // Pad by 7 days before and after
        const start = new Date(minTime);
        start.setDate(start.getDate() - 7);
        const end = new Date(maxTime);
        end.setDate(end.getDate() + 14);

        const days = Math.max(30, Math.ceil((end.getTime() - start.getTime()) / (1000 * 60 * 60 * 24)));

        // Generate columns
        const cols: { label: string; date: Date; leftPercent: number }[] = [];
        const cur = new Date(start);

        if (scale === 'months') {
            cur.setDate(1);
            while (cur <= end) {
                const offset = (cur.getTime() - start.getTime()) / (1000 * 60 * 60 * 24);
                const left = Math.max(0, Math.min(100, (offset / days) * 100));
                cols.push({
                    label: cur.toLocaleDateString(undefined, { month: 'short', year: '2-digit' }),
                    date: new Date(cur),
                    leftPercent: left,
                });
                cur.setMonth(cur.getMonth() + 1);
            }
        } else {
            // Weekly scale
            while (cur <= end) {
                const offset = (cur.getTime() - start.getTime()) / (1000 * 60 * 60 * 24);
                const left = Math.max(0, Math.min(100, (offset / days) * 100));
                cols.push({
                    label: `${cur.toLocaleDateString(undefined, { month: 'short' })} ${cur.getDate()}`,
                    date: new Date(cur),
                    leftPercent: left,
                });
                cur.setDate(cur.getDate() + 7);
            }
        }

        return {
            startDate: start,
            endDate: end,
            totalDays: days,
            timeColumns: cols,
        };
    }, [project, milestones, tasks, scale]);

    // Percentage position helper
    const getLeftPercent = (dateStr: string | null) => {
        if (!dateStr) return 0;
        const d = new Date(dateStr);
        if (isNaN(d.getTime())) return 0;
        const diff = (d.getTime() - startDate.getTime()) / (1000 * 60 * 60 * 24);
        return Math.max(0, Math.min(100, (diff / totalDays) * 100));
    };

    // Calculate today's position
    const todayPercent = useMemo(() => {
        const today = new Date();
        const diff = (today.getTime() - startDate.getTime()) / (1000 * 60 * 60 * 24);
        return Math.max(0, Math.min(100, (diff / totalDays) * 100));
    }, [startDate, totalDays]);

    // Group tasks by milestone
    const milestoneGroups = useMemo(() => {
        const groups: {
            milestone: TimelineMilestone | null;
            deliverables: TimelineDeliverable[];
            tasks: TimelineTask[];
        }[] = [];

        // Active milestones
        milestones.forEach((m) => {
            if (selectedMilestoneId === 'all' || selectedMilestoneId === String(m.id)) {
                const mDeliverables = deliverables.filter((d) => d.milestone_id === m.id);
                const mTasks = filteredTasks.filter((t) => t.milestone_id === m.id);
                groups.push({
                    milestone: m,
                    deliverables: mDeliverables,
                    tasks: mTasks,
                });
            }
        });

        // Unassigned / standalone tasks
        if (selectedMilestoneId === 'all') {
            const orphanTasks = filteredTasks.filter((t) => !t.milestone_id);
            if (orphanTasks.length > 0) {
                groups.push({
                    milestone: null,
                    deliverables: [],
                    tasks: orphanTasks,
                });
            }
        }

        return groups;
    }, [milestones, deliverables, filteredTasks, selectedMilestoneId]);

    return (
        <div className="space-y-4">
            {/* Toolbar */}
            <div className="flex flex-wrap items-center justify-between gap-3 rounded-xl border border-border bg-card p-3 shadow-2xs">
                <div className="flex flex-wrap items-center gap-3">
                    <div className="flex items-center gap-1.5 text-xs text-muted-foreground">
                        <Calendar className="h-4 w-4" />
                        <span>Filter:</span>
                    </div>

                    <select
                        value={selectedMilestoneId}
                        onChange={(e) => setSelectedMilestoneId(e.target.value)}
                        className="h-8 rounded-md border border-input bg-background px-2.5 text-xs focus:outline-none focus:ring-2 focus:ring-ring"
                    >
                        <option value="all">All Milestones ({milestones.length})</option>
                        {milestones.map((m) => (
                            <option key={m.id} value={m.id}>
                                {m.title}
                            </option>
                        ))}
                    </select>

                    <label className="flex cursor-pointer items-center gap-2 text-xs text-muted-foreground hover:text-foreground">
                        <input
                            type="checkbox"
                            checked={hideCompleted}
                            onChange={(e) => setHideCompleted(e.target.checked)}
                            className="rounded-xs border-input"
                        />
                        Hide completed
                    </label>
                </div>

                <div className="flex items-center gap-2">
                    <span className="text-xs text-muted-foreground">Scale:</span>
                    <div className="flex rounded-lg border border-border bg-muted/40 p-0.5">
                        <button
                            type="button"
                            onClick={() => setScale('weeks')}
                            className={`rounded-md px-2.5 py-1 text-xs font-medium transition-colors ${
                                scale === 'weeks'
                                    ? 'bg-card text-foreground shadow-2xs'
                                    : 'text-muted-foreground hover:text-foreground'
                            }`}
                        >
                            Weeks
                        </button>
                        <button
                            type="button"
                            onClick={() => setScale('months')}
                            className={`rounded-md px-2.5 py-1 text-xs font-medium transition-colors ${
                                scale === 'months'
                                    ? 'bg-card text-foreground shadow-2xs'
                                    : 'text-muted-foreground hover:text-foreground'
                            }`}
                        >
                            Months
                        </button>
                    </div>
                </div>
            </div>

            {/* Gantt Chart Container */}
            <div className="overflow-hidden rounded-xl border border-border bg-card shadow-xs">
                <div className="overflow-x-auto">
                    <div className="min-w-[800px]">
                        {/* Timeline Header */}
                        <div className="flex border-b border-border bg-muted/30">
                            {/* Left label column */}
                            <div className="w-80 shrink-0 border-r border-border px-4 py-2.5 text-xs font-semibold text-muted-foreground">
                                Item / Predecessor
                            </div>

                            {/* Scale header */}
                            <div className="relative flex-1 py-2.5">
                                {timeColumns.map((col, index) => (
                                    <div
                                        key={index}
                                        style={{ left: `${col.leftPercent}%` }}
                                        className="absolute top-2.5 -translate-x-1/2 text-xs font-medium text-muted-foreground"
                                    >
                                        {col.label}
                                    </div>
                                ))}
                            </div>
                        </div>

                        {/* Overall Project Span Bar */}
                        {project.start_date && project.planned_end_date && (
                            <div className="flex border-b border-border/60 bg-muted/10 py-2">
                                <div className="flex w-80 shrink-0 items-center justify-between border-r border-border px-4 text-xs font-semibold text-foreground">
                                    <span className="truncate">Overall Project Schedule</span>
                                    <span className="text-[10px] text-muted-foreground">
                                        {project.start_date} → {project.planned_end_date}
                                    </span>
                                </div>
                                <div className="relative flex-1">
                                    <div
                                        style={{
                                            left: `${getLeftPercent(project.start_date)}%`,
                                            width: `${Math.max(2, getLeftPercent(project.planned_end_date) - getLeftPercent(project.start_date))}%`,
                                        }}
                                        className="absolute top-1.5 h-3.5 rounded-full bg-primary/20 border border-primary/40"
                                        title={`Project: ${project.name} (${project.start_date} to ${project.planned_end_date})`}
                                    />
                                    {/* Today Indicator Line */}
                                    <div
                                        style={{ left: `${todayPercent}%` }}
                                        className="absolute -bottom-2 top-0 z-20 w-px border-r-2 border-dashed border-rose-500"
                                        title="Today"
                                    />
                                </div>
                            </div>
                        )}

                        {/* Milestones & Tasks Rows */}
                        <div className="relative divide-y divide-border/60">
                            {/* Today vertical line spanning whole chart */}
                            <div
                                style={{ left: `calc(320px + (100% - 320px) * ${todayPercent / 100})` }}
                                className="pointer-events-none absolute bottom-0 top-0 z-10 w-px border-r-2 border-dashed border-rose-500/70"
                            />

                            {milestoneGroups.length === 0 ? (
                                <div className="p-8 text-center text-xs text-muted-foreground">
                                    No items match the current timeline filter.
                                </div>
                            ) : (
                                milestoneGroups.map((group, gIdx) => (
                                    <div key={gIdx} className="bg-card">
                                        {/* Milestone Header Row */}
                                        {group.milestone && (
                                            <div className="flex items-center bg-muted/20 py-2.5">
                                                <div className="flex w-80 shrink-0 items-center justify-between border-r border-border px-4 text-xs font-semibold text-foreground">
                                                    <div className="flex items-center gap-1.5 truncate">
                                                        <span className="text-primary font-bold">◆</span>
                                                        <span className="truncate">{group.milestone.title}</span>
                                                    </div>
                                                    <Badge tone={itemStatusTone(group.milestone.status)}>
                                                        {group.milestone.status}
                                                    </Badge>
                                                </div>
                                                <div className="relative flex-1">
                                                    {group.milestone.due_date && (
                                                        <div
                                                            style={{ left: `${getLeftPercent(group.milestone.due_date)}%` }}
                                                            className="absolute top-1/2 -translate-x-1/2 -translate-y-1/2"
                                                            title={`Milestone due: ${group.milestone.due_date}`}
                                                        >
                                                            <div className="flex items-center gap-1">
                                                                <span className="h-4 w-4 rotate-45 rounded-xs border-2 border-primary bg-primary/30" />
                                                                <span className="text-[10px] font-semibold text-foreground">
                                                                    {group.milestone.due_date}
                                                                </span>
                                                            </div>
                                                        </div>
                                                    )}
                                                </div>
                                            </div>
                                        )}

                                        {/* Deliverables under this milestone */}
                                        {group.deliverables.map((del) => (
                                            <div key={del.id} className="flex items-center py-2 hover:bg-muted/10">
                                                <div className="flex w-80 shrink-0 items-center justify-between border-r border-border pl-8 pr-4 text-xs text-muted-foreground">
                                                    <div className="flex items-center gap-1.5 truncate">
                                                        <Layers className="h-3.5 w-3.5 text-muted-foreground" />
                                                        <span className="truncate text-foreground font-medium">
                                                            {del.title}
                                                        </span>
                                                    </div>
                                                    <Badge tone={itemStatusTone(del.status)}>
                                                        {del.status}
                                                    </Badge>
                                                </div>
                                                <div className="relative flex-1">
                                                    {del.due_date && (
                                                        <div
                                                            style={{
                                                                left: `${Math.max(0, getLeftPercent(del.due_date) - 8)}%`,
                                                                width: '8%',
                                                            }}
                                                            className="absolute top-1/2 h-3 -translate-y-1/2 rounded-xs border border-violet-500/40 bg-violet-500/20"
                                                            title={`Deliverable due: ${del.due_date}`}
                                                        />
                                                    )}
                                                </div>
                                            </div>
                                        ))}

                                        {/* Tasks under this milestone */}
                                        {group.tasks.map((task) => {
                                            const startLeft = getLeftPercent(task.start_date || task.due_date);
                                            const dueLeft = getLeftPercent(task.due_date);
                                            const barWidth = Math.max(2, dueLeft - (task.start_date ? startLeft : dueLeft - 4));
                                            const barLeft = task.start_date ? startLeft : dueLeft - barWidth;

                                            // Predecessor analysis
                                            const predecessors = task.predecessor_ids.map((id) => taskMap.get(id)).filter(Boolean) as TimelineTask[];
                                            const hasUnfinishedPredecessors = predecessors.some(
                                                (p) => p.status !== 'completed' && p.status !== 'cancelled'
                                            );

                                            return (
                                                <div
                                                    key={task.id}
                                                    className="flex items-center py-2.5 transition-colors hover:bg-muted/15"
                                                >
                                                    {/* Task Info Cell */}
                                                    <div className="flex w-80 shrink-0 items-center justify-between border-r border-border pl-8 pr-4 text-xs">
                                                        <div className="flex flex-col truncate pr-2">
                                                            <Link
                                                                href={`/tasks/${task.id}`}
                                                                className="truncate font-medium text-foreground hover:text-primary hover:underline"
                                                                title={task.title}
                                                            >
                                                                {task.task_number} · {task.title}
                                                            </Link>
                                                            <div className="mt-0.5 flex items-center gap-1.5 text-[10px] text-muted-foreground">
                                                                {task.assignee ? <span>{task.assignee}</span> : <span>Unassigned</span>}
                                                                {predecessors.length > 0 && (
                                                                    <span
                                                                        className={`flex items-center gap-0.5 font-medium ${
                                                                            hasUnfinishedPredecessors
                                                                                ? 'text-amber-500'
                                                                                : 'text-emerald-500'
                                                                        }`}
                                                                        title={
                                                                            hasUnfinishedPredecessors
                                                                                ? 'Waiting on incomplete predecessor tasks'
                                                                                : 'All predecessors completed'
                                                                        }
                                                                    >
                                                                        {hasUnfinishedPredecessors ? (
                                                                            <AlertTriangle className="h-3 w-3" />
                                                                        ) : (
                                                                            <CheckCircle2 className="h-3 w-3" />
                                                                        )}
                                                                        {predecessors.length} pred
                                                                    </span>
                                                                )}
                                                            </div>
                                                        </div>

                                                        <Badge tone={itemStatusTone(task.status)}>
                                                            {task.status}
                                                        </Badge>
                                                    </div>

                                                    {/* Timeline Bar Cell */}
                                                    <div className="relative flex-1 py-1">
                                                        <div
                                                            style={{
                                                                left: `${Math.max(0, barLeft)}%`,
                                                                width: `${barWidth}%`,
                                                            }}
                                                            className={`group absolute top-1/2 flex h-6 -translate-y-1/2 cursor-pointer items-center rounded-md border px-2 shadow-2xs transition-all hover:ring-2 hover:ring-primary ${
                                                                task.status === 'completed'
                                                                    ? 'border-emerald-500/40 bg-emerald-500/20 text-emerald-700 dark:text-emerald-300'
                                                                    : hasUnfinishedPredecessors
                                                                    ? 'border-amber-500/40 bg-amber-500/20 text-amber-700 dark:text-amber-300'
                                                                    : 'border-primary/40 bg-primary/20 text-foreground'
                                                            }`}
                                                            title={`${task.task_number}: ${task.title}\nDue: ${task.due_date}\nStatus: ${task.status}${
                                                                predecessors.length > 0
                                                                    ? `\nPredecessors: ${predecessors.map((p) => `${p.task_number} (${p.status})`).join(', ')}`
                                                                    : ''
                                                            }`}
                                                        >
                                                            <span className="truncate text-[10px] font-medium">
                                                                {task.task_number}
                                                            </span>
                                                        </div>
                                                    </div>
                                                </div>
                                            );
                                        })}
                                    </div>
                                ))
                            )}
                        </div>
                    </div>
                </div>

                {/* Legend Footer */}
                <div className="flex flex-wrap items-center justify-between gap-3 border-t border-border bg-muted/20 px-4 py-2.5 text-xs text-muted-foreground">
                    <div className="flex items-center gap-4">
                        <div className="flex items-center gap-1.5">
                            <span className="h-2.5 w-2.5 rotate-45 border border-primary bg-primary/30" />
                            <span>Milestone</span>
                        </div>
                        <div className="flex items-center gap-1.5">
                            <span className="h-2.5 w-4 rounded-xs border border-primary/40 bg-primary/20" />
                            <span>Task</span>
                        </div>
                        <div className="flex items-center gap-1.5">
                            <span className="h-2.5 w-4 rounded-xs border border-emerald-500/40 bg-emerald-500/20" />
                            <span>Completed Task</span>
                        </div>
                        <div className="flex items-center gap-1.5">
                            <span className="h-2.5 w-4 rounded-xs border border-amber-500/40 bg-amber-500/20" />
                            <span>Blocked by Predecessor</span>
                        </div>
                    </div>

                    <div className="flex items-center gap-1 text-[11px] text-rose-500">
                        <span className="inline-block h-3 w-px border-r-2 border-dashed border-rose-500" />
                        <span>Today</span>
                    </div>
                </div>
            </div>
        </div>
    );
}
