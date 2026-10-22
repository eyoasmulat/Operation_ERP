<?php

namespace App\Services\Projects;

use App\Models\Project;
use App\Models\ProjectDeliverable;
use App\Models\ProjectMilestone;

final class ProjectProgress
{
    /**
     * @return array{percent: int|null, milestones: array{done: int, total: int}, deliverables: array{done: int, total: int}, tasks: array{done: int, total: int}}
     */
    public function for(Project $project): array
    {
        $weighted = $this->weightedProgress($project);

        if ($weighted !== null) {
            return $weighted;
        }

        // List queries already counted everything in one go (Project::withProgressCounts()).
        if (isset($project->milestones_total, $project->deliverables_total)) {
            return $this->fromCounts(
                (int) $project->milestones_done,
                (int) $project->milestones_total,
                (int) $project->deliverables_done,
                (int) $project->deliverables_total,
                (int) ($project->tasks_done ?? 0),
                (int) ($project->tasks_total ?? 0),
            );
        }

        $milestones = $project->milestones()->where('status', '!=', ProjectMilestone::CANCELLED)->pluck('status');
        $deliverables = $project->deliverables()->pluck('status');
        $tasks = $project->tasks()->where('status', '!=', config('tasks.statuses.cancelled'))->pluck('status');

        return $this->fromCounts(
            $milestones->filter(fn ($s) => $s === ProjectMilestone::COMPLETED)->count(),
            $milestones->count(),
            $deliverables->filter(fn ($s) => $s === ProjectDeliverable::ACCEPTED)->count(),
            $deliverables->count(),
            $tasks->filter(fn ($s) => $s === config('tasks.statuses.completed'))->count(),
            $tasks->count(),
        );
    }

    /** @return array{percent: int|null, milestones: array{done: int, total: int}, deliverables: array{done: int, total: int}, tasks: array{done: int, total: int}}|null */
    private function weightedProgress(Project $project): ?array
    {
        if (! $project->relationLoaded('milestones')
            || ! $project->relationLoaded('deliverables')
            || ! $project->relationLoaded('tasks')) {
            return null;
        }

        $milestones = $project->milestones->where('status', '!=', ProjectMilestone::CANCELLED);
        $deliverables = $project->deliverables;
        $tasks = $project->tasks->where('status', '!=', config('tasks.statuses.cancelled'));
        $items = $milestones->concat($deliverables)->concat($tasks);

        if ($items->isEmpty() || $items->every(fn ($item) => (float) ($item->progress_weight ?? 1) === 1.0)) {
            return null;
        }

        $total = $items->sum(fn ($item) => max(0, (float) ($item->progress_weight ?? 1)));
        $done = $milestones->where('status', ProjectMilestone::COMPLETED)->sum('progress_weight')
            + $deliverables->where('status', ProjectDeliverable::ACCEPTED)->sum('progress_weight')
            + $tasks->where('status', config('tasks.statuses.completed'))->sum('progress_weight');

        return [
            'percent' => $total <= 0 ? null : (int) round($done / $total * 100),
            'milestones' => ['done' => $milestones->where('status', ProjectMilestone::COMPLETED)->count(), 'total' => $milestones->count()],
            'deliverables' => ['done' => $deliverables->where('status', ProjectDeliverable::ACCEPTED)->count(), 'total' => $deliverables->count()],
            'tasks' => ['done' => $tasks->where('status', config('tasks.statuses.completed'))->count(), 'total' => $tasks->count()],
        ];
    }

    /**
     * @return array{percent: int|null, milestones: array{done: int, total: int}, deliverables: array{done: int, total: int}, tasks: array{done: int, total: int}}
     */
    public function fromCounts(int $milestonesDone, int $milestonesTotal, int $deliverablesDone, int $deliverablesTotal, int $tasksDone = 0, int $tasksTotal = 0): array
    {
        $done = $milestonesDone + $deliverablesDone + $tasksDone;
        $total = $milestonesTotal + $deliverablesTotal + $tasksTotal;

        return [
            'percent' => $total === 0 ? null : (int) round($done / $total * 100),
            'milestones' => ['done' => $milestonesDone, 'total' => $milestonesTotal],
            'deliverables' => ['done' => $deliverablesDone, 'total' => $deliverablesTotal],
            'tasks' => ['done' => $tasksDone, 'total' => $tasksTotal],
        ];
    }
}
