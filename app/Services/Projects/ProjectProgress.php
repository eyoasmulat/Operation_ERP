<?php

namespace App\Services\Projects;

use App\Models\Project;

final class ProjectProgress
{
    /**
     * @return array{percent: int|null, mode: string, milestones: array, deliverables: array, tasks: array}
     */
    public function for(Project $project): array
    {
        if (! $this->hasAggregates($project)) {
            $project = Project::query()->withProgressCounts()->whereKey($project->getKey())->firstOrFail();
        }

        return $this->compose(
            [(int) $project->milestones_done, (int) $project->milestones_total, (float) ($project->milestones_weight_done ?? 0), (float) ($project->milestones_weight_total ?? 0)],
            [(int) $project->deliverables_done, (int) $project->deliverables_total, (float) ($project->deliverables_weight_done ?? 0), (float) ($project->deliverables_weight_total ?? 0)],
            [(int) $project->tasks_done, (int) $project->tasks_total, (float) ($project->tasks_weight_done ?? 0), (float) ($project->tasks_weight_total ?? 0)],
        );
    }

    /**
     * Plain counts, for callers that only have counts (every weight is 1).
     *
     * @return array{percent: int|null, mode: string, milestones: array, deliverables: array, tasks: array}
     */
    public function fromCounts(int $milestonesDone, int $milestonesTotal, int $deliverablesDone, int $deliverablesTotal, int $tasksDone = 0, int $tasksTotal = 0): array
    {
        return $this->compose(
            [$milestonesDone, $milestonesTotal, (float) $milestonesDone, (float) $milestonesTotal],
            [$deliverablesDone, $deliverablesTotal, (float) $deliverablesDone, (float) $deliverablesTotal],
            [$tasksDone, $tasksTotal, (float) $tasksDone, (float) $tasksTotal],
        );
    }

    private function hasAggregates(Project $project): bool
    {
        return isset($project->milestones_total, $project->deliverables_total, $project->tasks_total)
            && array_key_exists('milestones_weight_total', $project->getAttributes());
    }

    /**
     * @param  array{0: int, 1: int, 2: float, 3: float}  $milestones  done, total, weight done, weight total
     * @param  array{0: int, 1: int, 2: float, 3: float}  $deliverables
     * @param  array{0: int, 1: int, 2: float, 3: float}  $tasks
     * @return array{percent: int|null, mode: string, milestones: array, deliverables: array, tasks: array}
     */
    private function compose(array $milestones, array $deliverables, array $tasks): array
    {
        $weightDone = $milestones[2] + $deliverables[2] + $tasks[2];
        $weightTotal = $milestones[3] + $deliverables[3] + $tasks[3];
        $countTotal = $milestones[1] + $deliverables[1] + $tasks[1];

        // "Weighted" when the weights add up to something other than the number of items, i.e. at
        // least one item has a weight other than 1. The percentage is the same formula either way.
        $mode = abs($weightTotal - $countTotal) > 0.0001 ? 'weighted' : 'count';

        $part = fn (array $p): array => [
            'done' => $p[0],
            'total' => $p[1],
            'weight_done' => round($p[2], 2),
            'weight_total' => round($p[3], 2),
            // Share of the whole project this category stands for, so reports show who carries the percentage.
            'share' => $weightTotal > 0 ? (int) round($p[3] / $weightTotal * 100) : null,
        ];

        return [
            'percent' => $weightTotal > 0 ? (int) round($weightDone / $weightTotal * 100) : null,
            'mode' => $mode,
            'milestones' => $part($milestones),
            'deliverables' => $part($deliverables),
            'tasks' => $part($tasks),
        ];
    }
}
