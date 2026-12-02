<?php

namespace App\Services\Projects;

use App\Models\Project;
use App\Models\ProjectRisk;
use App\Models\ProjectTaskEscalation;
use App\Models\Task;
use App\Services\StatusTransitions;

final class ProjectWeeklySnapshotService
{
    public function __construct(
        private readonly ProjectProgress $progress,
        private readonly StatusTransitions $statuses,
    ) {}

    /**
     * Build a structured 1-page weekly status snapshot for a project.
     * Reusable for both the Project Show page drawer/print view and Thursday's CEO Executive Digest.
     *
     * @return array<string, mixed>
     */
    public function forProject(Project $project): array
    {
        $project->loadMissing([
            'organizationalUnit:id,name',
            'owner:id,name',
            'lead:id,name',
        ]);

        $projectLabels = $this->statuses->labels('project');
        $taskLabels = $this->statuses->labels('task');
        $closedTaskStatuses = (array) config('tasks.statuses.closed', ['completed', 'cancelled']);
        $weekAgo = now()->subDays(7);

        $progressData = $this->progress->for($project);

        $completedThisWeek = Task::query()
            ->with('assignee:id,name')
            ->where('project_id', $project->id)
            ->where('status', (string) config('tasks.statuses.completed', 'completed'))
            ->where('completed_at', '>=', $weekAgo)
            ->orderByDesc('completed_at')
            ->limit(15)
            ->get(['id', 'task_number', 'title', 'assignee_user_id', 'completed_at']);

        $blockedOrOverdue = Task::query()
            ->with('assignee:id,name')
            ->where('project_id', $project->id)
            ->whereNotIn('status', $closedTaskStatuses)
            ->where(function ($q): void {
                $q->where('status', 'blocked')
                    ->orWhere(function ($d): void {
                        $d->whereNotNull('due_date')->whereDate('due_date', '<', now()->toDateString());
                    });
            })
            ->orderBy('due_date')
            ->limit(15)
            ->get(['id', 'task_number', 'title', 'status', 'priority', 'due_date', 'assignee_user_id']);

        $highRisks = ProjectRisk::query()
            ->with('owner:id,name')
            ->where('project_id', $project->id)
            ->whereNotIn('status', ['closed', 'mitigated'])
            ->get()
            ->filter(fn (ProjectRisk $r): bool => $r->score() >= 12)
            ->sortByDesc(fn (ProjectRisk $r): int => $r->score())
            ->take(10)
            ->values();

        $monitoredItems = ProjectTaskEscalation::query()
            ->with([
                'task:id,task_number,title,status',
                'questions' => fn ($q) => $q->with(['asker:id,name', 'answerer:id,name'])->latest('id'),
            ])
            ->where('project_id', $project->id)
            ->whereIn('status', [
                ProjectTaskEscalation::STATUS_SUBMITTED,
                ProjectTaskEscalation::STATUS_ACKNOWLEDGED,
                ProjectTaskEscalation::STATUS_RETURNED,
            ])
            ->orderByDesc('is_pinned')
            ->latest('id')
            ->get();

        $daysRemaining = $project->planned_end_date !== null
            ? (int) now()->startOfDay()->diffInDays($project->planned_end_date, false)
            : null;

        return [
            'generated_at' => now()->toDateTimeString(),
            'window' => [
                'from' => $weekAgo->toDateString(),
                'to' => now()->toDateString(),
            ],
            'project' => [
                'id' => $project->id,
                'project_number' => $project->project_number,
                'name' => $project->name,
                'unit' => $project->organizationalUnit?->name,
                'owner' => $project->owner?->name,
                'lead' => $project->lead?->name,
                'status' => $project->status,
                'status_label' => $projectLabels[$project->status] ?? $project->status,
                'planned_end_date' => $project->planned_end_date?->toDateString(),
                'days_remaining' => $daysRemaining,
                'overdue' => $project->isOverdue(),
                'progress_percent' => $progressData['percent'],
                'tasks_done' => $progressData['tasks']['done'],
                'tasks_total' => $progressData['tasks']['total'],
            ],
            'completed_this_week' => $completedThisWeek->map(fn (Task $t): array => [
                'id' => $t->id,
                'task_number' => $t->task_number,
                'title' => $t->title,
                'assignee' => $t->assignee?->name ?? 'Unassigned',
                'completed_at' => $t->completed_at?->toDateString(),
            ])->values()->all(),
            'blocked_or_overdue' => $blockedOrOverdue->map(fn (Task $t): array => [
                'id' => $t->id,
                'task_number' => $t->task_number,
                'title' => $t->title,
                'status' => $t->status,
                'status_label' => $taskLabels[$t->status] ?? $t->status,
                'due_date' => $t->due_date?->toDateString(),
                'assignee' => $t->assignee?->name ?? 'Unassigned',
            ])->values()->all(),
            'high_risks' => $highRisks->map(fn (ProjectRisk $r): array => [
                'id' => $r->id,
                'title' => $r->title,
                'score' => $r->score(),
                'severity' => $r->severity(),
                'owner' => $r->owner?->name ?? 'Unassigned',
            ])->values()->all(),
            'monitored_items' => $monitoredItems->map(fn (ProjectTaskEscalation $e): array => [
                'id' => $e->id,
                'escalation_number' => $e->escalation_number,
                'item_type' => $e->isProjectLevel() ? 'project' : 'task',
                'curated_title' => $e->curated_title,
                'status_label' => ProjectTaskEscalation::STATUSES[$e->status] ?? $e->status,
                'open_questions' => $e->questions->whereNull('answered_at')->count(),
                'latest_qa' => $e->questions->first() ? [
                    'question' => $e->questions->first()->question,
                    'answer' => $e->questions->first()->answer,
                    'is_answered' => $e->questions->first()->isAnswered(),
                ] : null,
            ])->values()->all(),
        ];
    }
}
