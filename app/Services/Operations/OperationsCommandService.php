<?php

namespace App\Services\Operations;

use App\Authorization\AccessResolver;
use App\Models\OrganizationalUnit;
use App\Models\Project;
use App\Models\ProjectMonitoringQuestion;
use App\Models\ProjectTaskEscalation;
use App\Models\Task;
use App\Models\User;
use App\Models\WeeklyPlan;
use App\Services\Dashboard\DashboardQueries;
use App\Services\Projects\ProjectProgress;
use App\Services\Projects\ProjectTaskEscalationService;
use App\Services\StatusTransitions;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\DB;

final class OperationsCommandService
{
    public function __construct(
        private readonly AccessResolver $resolver,
        private readonly ProjectTaskEscalationService $escalations,
        private readonly ProjectProgress $projectProgress,
        private readonly StatusTransitions $statuses,
        private readonly DashboardQueries $dashboardQueries,
    ) {}

    /**
     * Build the 1-screen Operations Command Exception Radar strictly scoped to the actor's
     * `projects.review_escalations` reach (without widening unrelated HR/Finance/CRM permissions).
     *
     * @return array<string, mixed>
     */
    public function buildRadar(
        User $actor,
        ?int $filterUnitId = null,
        ?string $dateFrom = null,
        ?string $dateTo = null,
    ): array {
        $reach = $this->resolver->reach($actor, 'projects.review_escalations');
        $today = now()->toDateString();
        $closedTaskStatuses = (array) config('tasks.statuses.closed', ['completed', 'cancelled']);
        $closedProjectStatuses = (array) config('projects.statuses.closed', ['completed', 'cancelled']);
        $projectLabels = $this->statuses->labels('project');
        $taskLabels = $this->statuses->labels('task');

        // Scoped base project query
        $scopedProjects = Project::query()->whereNull('projects.archived_at');
        if (! $reach->unrestricted) {
            $reach->constrain($scopedProjects);
        }
        if ($filterUnitId !== null) {
            $scopedProjects->where('projects.organizational_unit_id', $filterUnitId);
        }
        $scopedProjectIds = (clone $scopedProjects)->pluck('projects.id')->map(fn ($id): int => (int) $id)->all();

        // Available units for filter dropdown
        $unitQuery = Project::query()->whereNull('projects.archived_at');
        if (! $reach->unrestricted) {
            $reach->constrain($unitQuery);
        }
        $unitIds = $unitQuery->distinct()->pluck('organizational_unit_id')->filter()->values()->all();
        $units = OrganizationalUnit::query()
            ->whereIn('id', $unitIds)
            ->orderBy('name')
            ->get(['id', 'name'])
            ->map(fn (OrganizationalUnit $u): array => ['id' => $u->id, 'name' => $u->name])
            ->values()
            ->all();

        // 1. Overdue & Blocked Tasks grouped by Team/Department
        $exceptionTasksQuery = Task::query()
            ->with(['project:id,project_number,name,organizational_unit_id', 'project.organizationalUnit:id,name', 'assignee:id,name'])
            ->whereIn('project_id', $scopedProjectIds)
            ->whereNotIn('status', $closedTaskStatuses)
            ->where(function (Builder $q) use ($today): void {
                $q->where('status', 'blocked')
                    ->orWhere(function (Builder $d) use ($today): void {
                        $d->whereNotNull('due_date')->whereDate('due_date', '<', $today);
                    });
            });

        $this->applyDateFilter($exceptionTasksQuery, 'tasks.due_date', 'tasks.created_at', $dateFrom, $dateTo);

        $exceptionTasks = $scopedProjectIds === []
            ? collect()
            : $exceptionTasksQuery
                ->orderByRaw("CASE status WHEN 'blocked' THEN 1 ELSE 2 END")
                ->orderBy('due_date')
                ->limit(100)
                ->get();

        $tasksByTeam = $exceptionTasks
            ->groupBy(fn (Task $t): string => $t->project?->organizationalUnit?->name ?? 'General')
            ->map(function ($group, string $teamName) use ($taskLabels): array {
                return [
                    'team' => $teamName,
                    'total' => $group->count(),
                    'blocked_count' => $group->where('status', 'blocked')->count(),
                    'overdue_count' => $group->filter(fn (Task $t): bool => $t->due_date !== null && $t->due_date->isPast())->count(),
                    'tasks' => $group->take(6)->map(fn (Task $t): array => [
                        'id' => $t->id,
                        'task_number' => $t->task_number,
                        'title' => $t->title,
                        'project_id' => $t->project_id,
                        'project_name' => $t->project?->name,
                        'assignee' => $t->assignee?->name ?? 'Unassigned',
                        'status' => $t->status,
                        'status_label' => $taskLabels[$t->status] ?? $t->status,
                        'due_date' => $t->due_date?->toDateString(),
                        'days_overdue' => $t->due_date && $t->due_date->isPast()
                            ? (int) $t->due_date->diffInDays(now())
                            : 0,
                    ])->values()->all(),
                ];
            })
            ->sortByDesc('total')
            ->values()
            ->all();

        // 2. Projects At Risk
        $atRiskQuery = (clone $scopedProjects)
            ->withProgressCounts()
            ->with(['organizationalUnit:id,name', 'lead:id,name', 'owner:id,name'])
            ->whereNotIn('projects.status', $closedProjectStatuses);
        $this->dashboardQueries->constrainProjectsAtRisk($atRiskQuery);
        $this->applyDateFilter($atRiskQuery, 'projects.created_at', null, $dateFrom, $dateTo);

        $projectsAtRisk = $atRiskQuery
            ->orderBy('projects.planned_end_date')
            ->limit(20)
            ->get()
            ->map(fn (Project $p): array => [
                'id' => $p->id,
                'project_number' => $p->project_number,
                'name' => $p->name,
                'unit' => $p->organizationalUnit?->name ?? 'General',
                'lead' => $p->lead?->name ?? $p->owner?->name ?? 'Unassigned',
                'status' => $p->status,
                'status_label' => $projectLabels[$p->status] ?? $p->status,
                'planned_end_date' => $p->planned_end_date?->toDateString(),
                'overdue' => $p->isOverdue(),
                'progress' => $this->projectProgress->for($p)['percent'],
            ])
            ->values()
            ->all();

        // 3. Monitoring & Review Bottlenecks
        $monitoredQuery = $this->escalations->constrainForActor(ProjectTaskEscalation::query(), $actor);
        if ($filterUnitId !== null) {
            $monitoredQuery->whereHas('project', fn (Builder $p) => $p->where('organizational_unit_id', $filterUnitId));
        }
        $this->applyDateFilter($monitoredQuery, 'project_task_escalations.created_at', null, $dateFrom, $dateTo);

        $waitingMonitoringCount = (clone $monitoredQuery)
            ->where('status', ProjectTaskEscalation::STATUS_SUBMITTED)
            ->count();

        $activeMonitoredIds = (clone $monitoredQuery)
            ->whereIn('status', [
                ProjectTaskEscalation::STATUS_SUBMITTED,
                ProjectTaskEscalation::STATUS_ACKNOWLEDGED,
                ProjectTaskEscalation::STATUS_RETURNED,
            ])
            ->pluck('id')
            ->all();

        $questionsQuery = ProjectMonitoringQuestion::query()
            ->with(['escalation:id,escalation_number,curated_title,project_id', 'escalation.project:id,name,organizational_unit_id', 'escalation.project.organizationalUnit:id,name', 'asker:id,name'])
            ->whereIn('escalation_id', $activeMonitoredIds)
            ->whereNull('answered_at');
        $this->applyDateFilter($questionsQuery, 'project_monitoring_questions.created_at', null, $dateFrom, $dateTo);

        $unansweredQuestions = $activeMonitoredIds === []
            ? collect()
            : $questionsQuery
                ->orderBy('created_at')
                ->limit(15)
                ->get()
                ->map(fn (ProjectMonitoringQuestion $q): array => [
                    'id' => $q->id,
                    'escalation_id' => $q->escalation_id,
                    'escalation_title' => $q->escalation?->curated_title,
                    'team' => $q->escalation?->project?->organizationalUnit?->name ?? 'General',
                    'question' => $q->question,
                    'asked_by' => $q->asker?->name,
                    'hours_open' => $q->created_at ? (int) $q->created_at->diffInHours(now()) : 0,
                    'overdue' => $q->isResponseOverdue(),
                ])
                ->values();

        $pendingWeeklyPlansCount = $scopedProjectIds === []
            ? 0
            : WeeklyPlan::query()
                ->where('status', 'submitted')
                ->when($dateFrom !== null, fn (Builder $q) => $q->whereDate('period_end', '>=', $dateFrom))
                ->when($dateTo !== null, fn (Builder $q) => $q->whereDate('period_start', '<=', $dateTo))
                ->where(function (Builder $q) use ($scopedProjectIds, $unitIds, $filterUnitId): void {
                    $q->whereIn('project_id', $scopedProjectIds);
                    if ($filterUnitId !== null) {
                        $q->orWhere('organizational_unit_id', $filterUnitId);
                    } elseif ($unitIds !== []) {
                        $q->orWhereIn('organizational_unit_id', $unitIds);
                    }
                })
                ->count();

        // 4. Employee Workload Balance across scoped projects
        $workload = [];
        if ($scopedProjectIds !== []) {
            $loadQuery = Task::query()
                ->select([
                    'assignee_user_id',
                    DB::raw('COUNT(*) as open_count'),
                    DB::raw("SUM(CASE WHEN status = 'blocked' THEN 1 ELSE 0 END) as blocked_count"),
                    DB::raw('SUM(CASE WHEN due_date IS NOT NULL AND due_date < ? THEN 1 ELSE 0 END) as overdue_count'),
                ])
                ->addBinding($today, 'select')
                ->whereIn('project_id', $scopedProjectIds)
                ->whereNotNull('assignee_user_id')
                ->whereNotIn('status', $closedTaskStatuses);
            $this->applyDateFilter($loadQuery, 'tasks.due_date', 'tasks.created_at', $dateFrom, $dateTo);

            $loadRows = $loadQuery
                ->groupBy('assignee_user_id')
                ->orderByDesc('overdue_count')
                ->orderByDesc('open_count')
                ->limit(25)
                ->get();

            $usersById = User::query()
                ->whereIn('id', $loadRows->pluck('assignee_user_id')->all())
                ->get(['id', 'name'])
                ->keyBy('id');

            $workload = $loadRows->map(function ($row) use ($usersById): array {
                $open = (int) $row->open_count;
                $overdue = (int) $row->overdue_count;
                $blocked = (int) $row->blocked_count;

                return [
                    'user_id' => (int) $row->assignee_user_id,
                    'name' => $usersById->get((int) $row->assignee_user_id)?->name ?? 'Unknown',
                    'open_count' => $open,
                    'overdue_count' => $overdue,
                    'blocked_count' => $blocked,
                    'band' => $overdue >= 3 || $open >= 10 ? 'overloaded' : ($open <= 3 && $overdue === 0 ? 'available' : 'balanced'),
                ];
            })->values()->all();
        }

        return [
            'summary' => [
                'overdue_or_blocked_tasks' => $exceptionTasks->count(),
                'projects_at_risk' => count($projectsAtRisk),
                'waiting_monitoring' => $waitingMonitoringCount,
                'unanswered_questions' => $unansweredQuestions->count(),
                'overdue_questions' => $unansweredQuestions->where('overdue', true)->count(),
                'pending_weekly_plans' => $pendingWeeklyPlansCount,
            ],
            'tasks_by_team' => $tasksByTeam,
            'projects_at_risk' => $projectsAtRisk,
            'unanswered_questions' => $unansweredQuestions->all(),
            'workload' => $workload,
            'units' => $units,
        ];
    }

    /**
     * @template TModel of \Illuminate\Database\Eloquent\Model
     *
     * @param  Builder<TModel>  $query
     */
    private function applyDateFilter(
        Builder $query,
        string $primaryColumn,
        ?string $secondaryColumn,
        ?string $dateFrom,
        ?string $dateTo,
    ): void {
        if ($dateFrom === null && $dateTo === null) {
            return;
        }

        $constrainColumn = static function (Builder $q, string $column) use ($dateFrom, $dateTo): void {
            if ($dateFrom !== null) {
                $q->whereDate($column, '>=', $dateFrom);
            }
            if ($dateTo !== null) {
                $q->whereDate($column, '<=', $dateTo);
            }
        };

        if ($secondaryColumn === null) {
            $constrainColumn($query, $primaryColumn);

            return;
        }

        $query->where(fn (Builder $q) => $q
            ->where(fn (Builder $p) => $constrainColumn($p, $primaryColumn))
            ->orWhere(fn (Builder $s) => $constrainColumn($s, $secondaryColumn)));
    }
}
