import { Head, Link, router } from '@inertiajs/react';
import {
    AlertTriangle,
    Building2,
    Calendar,
    ChevronDown,
    ChevronRight,
    Clock,
    Eye,
    FileClock,
    MessageSquareWarning,
    Users,
} from 'lucide-react';
import { useState, type ReactNode } from 'react';
import FlashMessage from '../../components/common/flash-message';
import PageHeader from '../../components/common/page-header';
import { Badge } from '../../components/shadcn/badge';
import { Button } from '../../components/shadcn/button';
import {
    Select,
    SelectContent,
    SelectItem,
    SelectTrigger,
    SelectValue,
} from '../../components/shadcn/select';
import AppLayout from '../../layouts/app-layout';

type RadarSummary = {
    overdue_or_blocked_tasks: number;
    projects_at_risk: number;
    waiting_monitoring: number;
    unanswered_questions: number;
    overdue_questions: number;
    pending_weekly_plans: number;
};

type TeamTaskGroup = {
    team: string;
    total: number;
    blocked_count: number;
    overdue_count: number;
    tasks: {
        id: number;
        task_number: string;
        title: string;
        project_id: number | null;
        project_name: string | null;
        assignee: string;
        status: string;
        status_label: string;
        due_date: string | null;
        days_overdue: number;
    }[];
};

type ProjectAtRiskRow = {
    id: number;
    project_number: string;
    name: string;
    unit: string;
    lead: string;
    status: string;
    status_label: string;
    planned_end_date: string | null;
    overdue: boolean;
    progress: number | null;
};

type UnansweredQuestionRow = {
    id: number;
    escalation_id: number;
    escalation_title: string | null;
    team: string;
    question: string;
    asked_by: string | null;
    hours_open: number;
    overdue: boolean;
};

type WorkloadRow = {
    user_id: number;
    name: string;
    open_count: number;
    overdue_count: number;
    blocked_count: number;
    band: 'overloaded' | 'balanced' | 'available';
};

type Props = {
    radar: {
        summary: RadarSummary;
        tasks_by_team: TeamTaskGroup[];
        projects_at_risk: ProjectAtRiskRow[];
        unanswered_questions: UnansweredQuestionRow[];
        workload: WorkloadRow[];
        units: { id: number; name: string }[];
    };
    filters: {
        unit_id: string;
        date_from: string;
        date_to: string;
    };
};

const BAND_STYLES: Record<WorkloadRow['band'], { label: string; className: string }> = {
    overloaded: {
        label: 'Overloaded',
        className: 'bg-rose-100 text-rose-900 ring-1 ring-rose-300',
    },
    balanced: {
        label: 'Balanced',
        className: 'bg-slate-100 text-slate-800 ring-1 ring-slate-300',
    },
    available: {
        label: 'Available',
        className: 'bg-emerald-100 text-emerald-900 ring-1 ring-emerald-300',
    },
};

export default function OperationsCommandRadar({ radar, filters }: Props) {
    const [collapsedTeams, setCollapsedTeams] = useState<Record<string, boolean>>({});
    const [dateDraftOverride, setDateDraftOverride] = useState<{ from: string; to: string } | null>(null);
    const [dateError, setDateError] = useState<string | null>(null);

    const dateDraft = dateDraftOverride ?? {
        from: filters.date_from ?? '',
        to: filters.date_to ?? '',
    };

    function applyFilters(next: { unit_id?: string; date_from?: string; date_to?: string; resetWeek?: boolean }) {
        setDateError(null);
        const unit = next.unit_id !== undefined ? next.unit_id : filters.unit_id;
        const params: Record<string, string> = {};

        if (unit && unit !== 'all') {
            params.unit_id = unit;
        }

        if (!next.resetWeek) {
            params.date_from = next.date_from !== undefined ? next.date_from : filters.date_from;
            params.date_to = next.date_to !== undefined ? next.date_to : filters.date_to;
        }

        router.get('/operations/command', params, {
            preserveState: true,
            replace: true,
            onSuccess: () => setDateDraftOverride(null),
        });
    }

    function changeUnitFilter(value: string) {
        applyFilters({ unit_id: value });
    }

    function applyDateFilter() {
        if (dateDraft.from && dateDraft.to && dateDraft.from > dateDraft.to) {
            setDateError('The start date must be on or before the end date.');
            return;
        }

        applyFilters({ date_from: dateDraft.from, date_to: dateDraft.to });
    }

    function clearDateFilter() {
        setDateDraftOverride({ from: '', to: '' });
        applyFilters({ date_from: '', date_to: '' });
    }

    function resetToCurrentWeek() {
        setDateDraftOverride(null);
        applyFilters({ resetWeek: true });
    }

    function toggleTeam(team: string) {
        setCollapsedTeams((prev) => ({ ...prev, [team]: !prev[team] }));
    }

    const { summary } = radar;

    return (
        <>
            <Head title="Operations Command Radar" />

            <div className="space-y-5">
                <PageHeader
                    title="Operations Command Radar"
                    description="Live exception radar across your scoped teams: blocked or overdue tasks, at-risk projects, unanswered monitoring questions, and workload balance."
                    actions={
                        <div className="flex flex-wrap items-center gap-2">
                            <div className="flex flex-wrap items-center gap-1.5 rounded-lg border border-border bg-card px-2 py-1">
                                <Calendar className="size-3.5 text-muted-foreground" aria-hidden />
                                <input
                                    type="date"
                                    aria-label="Date from"
                                    value={dateDraft.from}
                                    onChange={(e) => setDateDraftOverride({ ...dateDraft, from: e.target.value })}
                                    className="h-7 rounded border border-border bg-background px-2 text-xs text-foreground"
                                />
                                <span className="text-xs text-muted-foreground">to</span>
                                <input
                                    type="date"
                                    aria-label="Date to"
                                    value={dateDraft.to}
                                    onChange={(e) => setDateDraftOverride({ ...dateDraft, to: e.target.value })}
                                    className="h-7 rounded border border-border bg-background px-2 text-xs text-foreground"
                                />
                                <Button type="button" variant="outline" size="sm" className="h-7 px-2 text-xs" onClick={applyDateFilter}>
                                    Apply
                                </Button>
                                <Button type="button" variant="ghost" size="sm" className="h-7 px-2 text-xs" onClick={resetToCurrentWeek}>
                                    This week
                                </Button>
                                {(dateDraft.from || dateDraft.to) && (
                                    <Button type="button" variant="ghost" size="sm" className="h-7 px-2 text-xs" onClick={clearDateFilter}>
                                        Clear
                                    </Button>
                                )}
                            </div>
                            {radar.units.length > 0 && (
                                <div className="w-[210px]">
                                    <Select
                                        value={filters.unit_id || 'all'}
                                        onValueChange={changeUnitFilter}
                                    >
                                        <SelectTrigger className="h-9 w-full overflow-hidden text-left [&>span]:truncate">
                                            <SelectValue placeholder="All Teams / Units" />
                                        </SelectTrigger>
                                        <SelectContent align="end">
                                            <SelectItem value="all">All Teams / Units</SelectItem>
                                            {radar.units.map((u) => (
                                                <SelectItem key={u.id} value={String(u.id)}>
                                                    {u.name}
                                                </SelectItem>
                                            ))}
                                        </SelectContent>
                                    </Select>
                                </div>
                            )}
                            <Button asChild variant="outline" size="sm">
                                <Link href="/projects/escalations">
                                    <Eye className="mr-1.5 size-3.5" />
                                    Operations Monitoring Board
                                </Link>
                            </Button>
                        </div>
                    }
                />

                {dateError && (
                    <p role="alert" className="rounded-lg border border-rose-200 bg-rose-50 px-3 py-2 text-sm text-rose-700">
                        {dateError}
                    </p>
                )}

                <FlashMessage />

                {/* 4-Card KPI Strip */}
                <div className="grid gap-3 sm:grid-cols-2 lg:grid-cols-4">
                    <div className="rounded-xl border border-border bg-card p-4">
                        <div className="flex items-center justify-between text-xs font-medium text-muted-foreground">
                            <span>Overdue / Blocked Tasks</span>
                            <AlertTriangle className="size-4 text-rose-500" />
                        </div>
                        <div className="mt-2 text-2xl font-bold text-foreground">
                            {summary.overdue_or_blocked_tasks}
                        </div>
                        <div className="mt-0.5 text-xs text-muted-foreground">
                            Across {radar.tasks_by_team.length} team(s)
                        </div>
                    </div>

                    <div className="rounded-xl border border-border bg-card p-4">
                        <div className="flex items-center justify-between text-xs font-medium text-muted-foreground">
                            <span>Projects At Risk</span>
                            <Building2 className="size-4 text-amber-500" />
                        </div>
                        <div className="mt-2 text-2xl font-bold text-foreground">
                            {summary.projects_at_risk}
                        </div>
                        <div className="mt-0.5 text-xs text-muted-foreground">
                            Overdue, on hold, or behind schedule
                        </div>
                    </div>

                    <div className="rounded-xl border border-border bg-card p-4">
                        <div className="flex items-center justify-between text-xs font-medium text-muted-foreground">
                            <span>Monitoring &amp; Open Q&amp;A</span>
                            <MessageSquareWarning className="size-4 text-primary" />
                        </div>
                        <div className="mt-2 flex items-baseline gap-2">
                            <span className="text-2xl font-bold text-foreground">
                                {summary.unanswered_questions}
                            </span>
                            <span className="text-xs text-muted-foreground">
                                open Qs · {summary.waiting_monitoring} new items
                            </span>
                        </div>
                        <div className="mt-0.5 text-xs text-muted-foreground">
                            {summary.overdue_questions > 0
                                ? `${summary.overdue_questions} waiting over 24h`
                                : 'All questions within 24h SLA'}
                        </div>
                    </div>

                    <div className="rounded-xl border border-border bg-card p-4">
                        <div className="flex items-center justify-between text-xs font-medium text-muted-foreground">
                            <span>Pending Weekly Plans</span>
                            <FileClock className="size-4 text-indigo-500" />
                        </div>
                        <div className="mt-2 text-2xl font-bold text-foreground">
                            {summary.pending_weekly_plans}
                        </div>
                        <div className="mt-0.5 text-xs text-muted-foreground">
                            <Link href="/weekly-plans?status=submitted" className="text-primary hover:underline">
                                Review submitted plans →
                            </Link>
                        </div>
                    </div>
                </div>

                {/* 4 Exception Panels */}
                <div className="grid gap-5 lg:grid-cols-2">
                    {/* Panel 1: Overdue & Blocked Tasks by Team */}
                    <section className="rounded-xl border border-border bg-card overflow-hidden">
                        <div className="flex items-center justify-between border-b border-border/80 px-5 py-3.5">
                            <div>
                                <h2 className="text-sm font-semibold text-foreground">
                                    Overdue &amp; Blocked Tasks by Team
                                </h2>
                                <p className="text-xs text-muted-foreground">
                                    Blocked tasks appear first, followed by earliest due date.
                                </p>
                            </div>
                            <Badge variant="outline">{summary.overdue_or_blocked_tasks}</Badge>
                        </div>

                        <div className="divide-y divide-border/70">
                            {radar.tasks_by_team.length === 0 ? (
                                <div className="px-5 py-10 text-center text-sm text-muted-foreground">
                                    No overdue or blocked tasks in your scoped teams.
                                </div>
                            ) : (
                                radar.tasks_by_team.map((group) => {
                                    const isCollapsed = Boolean(collapsedTeams[group.team]);
                                    return (
                                        <div key={group.team}>
                                            <button
                                                type="button"
                                                onClick={() => toggleTeam(group.team)}
                                                className="flex w-full items-center justify-between gap-2 bg-muted/30 px-5 py-2.5 text-left transition-colors hover:bg-muted/50"
                                            >
                                                <div className="flex items-center gap-2 min-w-0">
                                                    {isCollapsed ? (
                                                        <ChevronRight className="size-4 shrink-0 text-muted-foreground" />
                                                    ) : (
                                                        <ChevronDown className="size-4 shrink-0 text-muted-foreground" />
                                                    )}
                                                    <span className="truncate text-xs font-semibold text-foreground">
                                                        {group.team}
                                                    </span>
                                                </div>
                                                <div className="flex shrink-0 items-center gap-1.5 text-[11px]">
                                                    {group.blocked_count > 0 && (
                                                        <span className="rounded-full bg-rose-100 px-2.5 py-0.5 font-semibold text-rose-900 ring-1 ring-rose-300">
                                                            {group.blocked_count} blocked
                                                        </span>
                                                    )}
                                                    {group.overdue_count > 0 && (
                                                        <span className="rounded-full bg-amber-100 px-2.5 py-0.5 font-semibold text-amber-900 ring-1 ring-amber-300">
                                                            {group.overdue_count} overdue
                                                        </span>
                                                    )}
                                                </div>
                                            </button>

                                            {!isCollapsed && (
                                                <ul className="divide-y divide-border/60">
                                                    {group.tasks.map((task) => (
                                                        <li
                                                            key={task.id}
                                                            className="flex items-start justify-between gap-3 px-5 py-2.5 text-xs hover:bg-muted/20"
                                                        >
                                                            <div className="min-w-0 flex-1">
                                                                <Link
                                                                    href={`/tasks/${task.id}`}
                                                                    className="font-medium text-foreground hover:text-primary hover:underline"
                                                                >
                                                                    <span className="font-mono text-muted-foreground">
                                                                        {task.task_number}
                                                                    </span>{' '}
                                                                    {task.title}
                                                                </Link>
                                                                <div className="mt-0.5 truncate text-muted-foreground">
                                                                    {task.project_name ?? 'No project'} · {task.assignee}
                                                                </div>
                                                            </div>
                                                            <div className="flex shrink-0 flex-col items-end gap-1">
                                                                <Badge variant="outline" className="text-[11px]">
                                                                    {task.status_label}
                                                                </Badge>
                                                                {task.days_overdue > 0 && (
                                                                    <span className="font-medium text-rose-600">
                                                                        {task.days_overdue}d overdue
                                                                    </span>
                                                                )}
                                                            </div>
                                                        </li>
                                                    ))}
                                                </ul>
                                            )}
                                        </div>
                                    );
                                })
                            )}
                        </div>
                    </section>

                    {/* Panel 2: Projects At Risk */}
                    <section className="rounded-xl border border-border bg-card overflow-hidden">
                        <div className="flex items-center justify-between border-b border-border/80 px-5 py-3.5">
                            <div>
                                <h2 className="text-sm font-semibold text-foreground">
                                    Projects At Risk
                                </h2>
                                <p className="text-xs text-muted-foreground">
                                    Active projects that are overdue, on hold, or flagged for risk.
                                </p>
                            </div>
                            <Badge variant="outline">{radar.projects_at_risk.length}</Badge>
                        </div>

                        {radar.projects_at_risk.length === 0 ? (
                            <div className="px-5 py-10 text-center text-sm text-muted-foreground">
                                No projects currently flagged at risk.
                            </div>
                        ) : (
                            <ul className="divide-y divide-border/70">
                                {radar.projects_at_risk.map((proj) => (
                                    <li
                                        key={proj.id}
                                        className="flex items-start justify-between gap-3 px-5 py-3 text-xs hover:bg-muted/20"
                                    >
                                        <div className="min-w-0 flex-1 space-y-1">
                                            <Link
                                                href={`/projects/${proj.id}`}
                                                className="block truncate font-semibold text-foreground hover:text-primary hover:underline"
                                            >
                                                <span className="font-mono font-normal text-muted-foreground">
                                                    {proj.project_number}
                                                </span>{' '}
                                                {proj.name}
                                            </Link>
                                            <div className="flex flex-wrap items-center gap-2 text-muted-foreground">
                                                <span>{proj.unit}</span>
                                                <span>·</span>
                                                <span>Lead: {proj.lead}</span>
                                                {proj.planned_end_date && (
                                                    <>
                                                        <span>·</span>
                                                        <span
                                                            className={`inline-flex items-center gap-1 ${proj.overdue ? 'font-medium text-rose-600' : ''
                                                                }`}
                                                        >
                                                            <Calendar className="size-3" />
                                                            {proj.planned_end_date}
                                                        </span>
                                                    </>
                                                )}
                                            </div>
                                        </div>
                                        <div className="flex shrink-0 flex-col items-end gap-1">
                                            <Badge variant="outline" className="text-[11px]">
                                                {proj.status_label}
                                            </Badge>
                                            <span className="text-[11px] font-medium text-muted-foreground">
                                                {proj.progress ?? 0}% complete
                                            </span>
                                        </div>
                                    </li>
                                ))}
                            </ul>
                        )}
                    </section>

                    {/* Panel 3: Unanswered Monitoring Questions */}
                    <section className="rounded-xl border border-border bg-card overflow-hidden">
                        <div className="flex items-center justify-between border-b border-border/80 px-5 py-3.5">
                            <div>
                                <h2 className="text-sm font-semibold text-foreground">
                                    Unanswered Monitoring Questions
                                </h2>
                                <p className="text-xs text-muted-foreground">
                                    Oldest unanswered questions first; 24h+ responses are highlighted.
                                </p>
                            </div>
                            <Badge variant="outline">{radar.unanswered_questions.length}</Badge>
                        </div>

                        {radar.unanswered_questions.length === 0 ? (
                            <div className="px-5 py-10 text-center text-sm text-muted-foreground">
                                All Operations Monitoring questions have been answered.
                            </div>
                        ) : (
                            <ul className="divide-y divide-border/70">
                                {radar.unanswered_questions.map((q) => (
                                    <li key={q.id} className="px-5 py-3 text-xs hover:bg-muted/20">
                                        <div className="flex items-start justify-between gap-2">
                                            <Link
                                                href={`/projects/escalations/${q.escalation_id}`}
                                                className="font-semibold text-foreground hover:text-primary hover:underline"
                                            >
                                                {q.escalation_title ?? `Monitoring #${q.escalation_id}`}
                                            </Link>
                                            {q.overdue ? (
                                                <span className="inline-flex shrink-0 items-center gap-1 rounded-full bg-rose-100 px-2.5 py-0.5 text-[11px] font-semibold text-rose-900 ring-1 ring-rose-300">
                                                    <Clock className="size-3" />
                                                    {q.hours_open}h open
                                                </span>
                                            ) : (
                                                <span className="shrink-0 text-muted-foreground">
                                                    {q.hours_open}h ago
                                                </span>
                                            )}
                                        </div>
                                        <p className="mt-1 line-clamp-2 text-muted-foreground">
                                            {q.question}
                                        </p>
                                        <div className="mt-1.5 flex items-center justify-between text-[11px] text-muted-foreground">
                                            <span>
                                                {q.team} · Asked by {q.asked_by ?? 'Operations'}
                                            </span>
                                            <Link
                                                href={`/projects/escalations/${q.escalation_id}`}
                                                className="font-medium text-primary hover:underline"
                                            >
                                                Open thread →
                                            </Link>
                                        </div>
                                    </li>
                                ))}
                            </ul>
                        )}
                    </section>

                    {/* Panel 4: Team Workload Balance */}
                    <section className="rounded-xl border border-border bg-card overflow-hidden">
                        <div className="flex items-center justify-between border-b border-border/80 px-5 py-3.5">
                            <div>
                                <h2 className="flex items-center gap-1.5 text-sm font-semibold text-foreground">
                                    <Users className="size-4 text-muted-foreground" />
                                    Team Workload Balance
                                </h2>
                                <p className="text-xs text-muted-foreground">
                                    Active open tasks per teammate across scoped projects (sorted by overdue load).
                                </p>
                            </div>
                            <Badge variant="outline">{radar.workload.length}</Badge>
                        </div>

                        {radar.workload.length === 0 ? (
                            <div className="px-5 py-10 text-center text-sm text-muted-foreground">
                                No active task assignments found in scoped projects.
                            </div>
                        ) : (
                            <div className="overflow-x-auto">
                                <table className="w-full text-xs">
                                    <thead className="border-b border-border/80 bg-muted/40 text-left text-[11px] font-semibold uppercase tracking-wide text-muted-foreground">
                                        <tr>
                                            <th className="px-5 py-2.5">Teammate</th>
                                            <th className="px-3 py-2.5 text-right">Open</th>
                                            <th className="px-3 py-2.5 text-right">Blocked</th>
                                            <th className="px-3 py-2.5 text-right">Overdue</th>
                                            <th className="px-5 py-2.5 text-right">Load</th>
                                        </tr>
                                    </thead>
                                    <tbody className="divide-y divide-border/60">
                                        {radar.workload.map((row) => {
                                            const style = BAND_STYLES[row.band];
                                            return (
                                                <tr key={row.user_id} className="hover:bg-muted/20">
                                                    <td className="px-5 py-2.5 font-medium text-foreground">
                                                        {row.name}
                                                    </td>
                                                    <td className="px-3 py-2.5 text-right font-mono text-foreground">
                                                        {row.open_count}
                                                    </td>
                                                    <td className="px-3 py-2.5 text-right font-mono text-muted-foreground">
                                                        {row.blocked_count}
                                                    </td>
                                                    <td
                                                        className={`px-3 py-2.5 text-right font-mono ${row.overdue_count > 0
                                                                ? 'font-semibold text-rose-600'
                                                                : 'text-muted-foreground'
                                                            }`}
                                                    >
                                                        {row.overdue_count}
                                                    </td>
                                                    <td className="px-5 py-2.5 text-right">
                                                        <span
                                                            className={`inline-flex rounded-full px-2 py-0.5 text-[11px] font-semibold ${style.className}`}
                                                        >
                                                            {style.label}
                                                        </span>
                                                    </td>
                                                </tr>
                                            );
                                        })}
                                    </tbody>
                                </table>
                            </div>
                        )}
                    </section>
                </div>
            </div>
        </>
    );
}

OperationsCommandRadar.layout = (page: ReactNode) => <AppLayout>{page}</AppLayout>;
