<?php

namespace App\Services\Tasks;

use App\Models\Task;

final class TaskProgress
{
    /** @return array{percent: int|null, done: int, total: int} */
    public function for(Task $task): array
    {
        $items = $task->relationLoaded('checklistItems') ? $task->checklistItems : $task->checklistItems()->get(['id', 'is_done']);
        $total = $items->count();
        $done = $items->where('is_done', true)->count();

        return ['percent' => $this->percent($task->status, $done, $total), 'done' => $done, 'total' => $total];
    }

    public function percent(string $status, int $done, int $total): ?int
    {
        if ($status === (string) config('tasks.statuses.completed')) {
            return 100;
        }

        if ($status === (string) config('tasks.statuses.cancelled') || $total === 0) {
            return null;
        }

        return (int) round($done / $total * 100);
    }
}
