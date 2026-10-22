<?php

namespace App\Policies;

use App\Models\Task;
use App\Models\User;
use App\Services\Tasks\TaskAccess;

/**
 * Every decision about a real task goes through TaskAccess (shared AccessResolver + project
 * visibility). Whether the task's state allows the change is checked in TaskService.
 */
class TaskPolicy
{
    public function __construct(private readonly TaskAccess $access) {}

    public function viewAny(User $actor): bool
    {
        return $this->access->canList($actor, 'tasks.view');
    }

    public function view(User $actor, Task $task): bool
    {
        return $this->access->allows($actor, 'tasks.view', $task);
    }

    public function create(User $actor): bool
    {
        return $actor->can('tasks.create');
    }

    public function update(User $actor, Task $task): bool
    {
        return $this->access->allows($actor, 'tasks.update', $task);
    }

    public function assign(User $actor, Task $task): bool
    {
        return $this->access->allows($actor, 'tasks.assign', $task);
    }

    public function changeStatus(User $actor, Task $task): bool
    {
        return $this->access->allows($actor, 'tasks.change_status', $task);
    }
}
