<?php

namespace App\Services\Tasks;

use App\Authorization\AccessResolver;
use App\Models\Project;
use App\Models\Task;
use App\Models\User;
use App\Services\Projects\ProjectAccess;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Query\Builder as QueryBuilder;

final class TaskAccess
{
    public function __construct(
        private readonly AccessResolver $resolver,
        private readonly ProjectAccess $projects,
    ) {}

    public function allows(User $user, string $permission, Task $task): bool
    {
        if (! $this->canView($user, $task)) {
            return false;
        }

        if ($permission === 'tasks.view') {
            return true;
        }

        return $this->resolver->reach($user, $permission)->covers($task);
    }

    public function canView(User $user, Task $task): bool
    {
        $reach = $this->resolver->reach($user, 'tasks.view');

        if (! $reach->covers($task)) {
            return false;
        }

        if ($task->project_id === null) {
            return true;
        }

        if (in_array((int) $task->getKey(), $reach->sharedKeys[$task->getMorphClass()] ?? [], true) || $this->takesPart($user, $task)) {
            return true;
        }

        $project = $task->project;

        return $project === null || $this->projects->allows($user, 'projects.view', $project);
    }

    /** Assignee, owner, reviewer or collaborator of the task. */
    public function takesPart(User $user, Task $task): bool
    {
        $id = (int) $user->getKey();

        return (int) $task->assignee_user_id === $id
            || (int) $task->owner_user_id === $id
            || (int) $task->reviewer_user_id === $id
            || $task->collaborators()->where('users.id', $id)->exists();
    }

    public function canList(User $user, string $permission = 'tasks.view'): bool
    {
        // Include implied scopes (assignee, owner, reviewer, collaborator, project membership) so people
        // can open the tasks list without an explicit tasks.view role — same as show/view.
        return $this->resolver->capable($user, $permission, includeImplied: true);
    }

    /**
     * Tasks the person may use the permission on: those they can see (view scope AND parent project)
     * AND those the permission itself reaches.
     *
     * @param  Builder<Task>  $query
     * @return Builder<Task>
     */
    public function constrain(Builder $query, User $user, string $permission): Builder
    {
        $view = $this->resolver->reach($user, 'tasks.view');

        $view->constrain($query);

        if ($permission !== 'tasks.view') {
            $this->resolver->reach($user, $permission)->constrain($query);
        }

        if ($view->isDenied()) {
            return $query;
        }

        $shared = $view->sharedKeys[(new Task)->getMorphClass()] ?? [];
        $id = $user->getKey();

        // Project tasks stay within what the person may see of the project (their own part in a task
        // always counts). ProjectAccess::constrain is the same rule the project list uses.
        return $query->where(function (Builder $q) use ($id, $shared, $user): void {
            $q->whereNull('tasks.project_id')
                ->orWhere('tasks.assignee_user_id', $id)
                ->orWhere('tasks.owner_user_id', $id)
                ->orWhere('tasks.reviewer_user_id', $id)
                ->orWhereIn('tasks.id', $shared)
                ->orWhereExists(fn (QueryBuilder $c) => $c->from('task_collaborators')
                    ->whereColumn('task_collaborators.task_id', 'tasks.id')
                    ->where('task_collaborators.user_id', $id))
                ->orWhereIn('tasks.project_id', Project::query()->visibleTo($user)->select('projects.id'));
        });
    }
}
