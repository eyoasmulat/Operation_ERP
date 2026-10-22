<?php

namespace App\Services\Tasks;

use App\Models\Task;

final class TaskProgress
{
    /**
     * @return array{percent: int|null, done: int, total: int, subtasks_done: int, subtasks_total: int, basis: string}
     */
    public function for(Task $task): array
    {
        $items = $task->relationLoaded('checklistItems') ? $task->checklistItems : $task->checklistItems()->get(['id', 'is_done']);
        $total = $items->count();
        $done = $items->where('is_done', true)->count();

        $subtasks = $task->relationLoaded('subtasks') ? $task->subtasks : $task->subtasks()->get(['id', 'status']);
        $cancelled = (string) config('tasks.statuses.cancelled');
        $completed = (string) config('tasks.statuses.completed');
        $subTotal = $subtasks->where('status', '!=', $cancelled)->count();
        $subDone = $subtasks->where('status', $completed)->count();

        return [
            'percent' => $this->percent((string) $task->status, $done, $total, $subDone, $subTotal),
            'done' => $done,
            'total' => $total,
            'subtasks_done' => $subDone,
            'subtasks_total' => $subTotal,
            'basis' => $subTotal > 0 ? 'subtasks' : 'checklist',
        ];
    }

    public function percent(string $status, int $done, int $total, int $subtasksDone = 0, int $subtasksTotal = 0): ?int
    {
        if ($status === (string) config('tasks.statuses.completed')) {
            return 100;
        }

        if ($status === (string) config('tasks.statuses.cancelled')) {
            return null;
        }

        if ($subtasksTotal > 0) {
            return (int) round($subtasksDone / $subtasksTotal * 100);
        }

        return $total === 0 ? null : (int) round($done / $total * 100);
    }
}
