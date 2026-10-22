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
