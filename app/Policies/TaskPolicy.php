<?php

namespace App\Policies;

use App\Models\Task;
use App\Models\User;
use App\Services\Tasks\TaskAccess;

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

    public function assignReviewer(User $actor, Task $task): bool
    {
        return $this->access->canAssignReviewer($actor, $task);
    }

    public function estimate(User $actor, Task $task): bool
    {
        return $this->access->canEstimate($actor, $task);
    }

    public function changeStatus(User $actor, Task $task): bool
    {
        return $this->access->allows($actor, 'tasks.change_status', $task);
    }

    /** Reviewing submitted work: marking it reviewed, rejecting it, returning it. */
    public function review(User $actor, Task $task): bool
    {
        return $this->access->allows($actor, 'tasks.review', $task);
    }

    /** Final approval. */
    public function approve(User $actor, Task $task): bool
    {
        return $this->access->allows($actor, 'tasks.approve', $task);
    }
}
