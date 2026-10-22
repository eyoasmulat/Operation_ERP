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
        if ($permission !== 'tasks.view' && ! $this->allows($user, 'tasks.view', $task)) {
            return false;
        }

        $reach = $this->resolver->reach($user, $permission);

        if (! $reach->covers($task)) {
            return false;
        }

        if ($task->project_id === null || $reach->unrestricted) {
            return true;
        }

        if ((int) $task->assignee_user_id === (int) $user->getKey() || (int) $task->owner_user_id === (int) $user->getKey()) {
            return true;
        }

        if ($task->collaborators()->where('users.id', $user->getKey())->exists()) {
            return true;
        }

        $project = $task->project;

        if ($project === null || $project->visibility !== Project::VISIBILITY_RESTRICTED) {
            return true;
        }

        return $this->projects->isInvolved($user, $project)
            || in_array((int) $task->getKey(), $reach->sharedKeys[$task->getMorphClass()] ?? [], true);
    }

    public function canList(User $user, string $permission = 'tasks.view'): bool
    {
        // Include implied scopes (assignee, owner, collaborator, project membership) so people
        // can open the tasks list without an explicit tasks.view role — same as show/view.
        return $this->resolver->capable($user, $permission, includeImplied: true);
    }

    /**
     * @param  Builder<Task>  $query
     * @return Builder<Task>
     */
    public function constrain(Builder $query, User $user, string $permission): Builder
    {
        $reach = $this->resolver->reach($user, $permission);

        $reach->constrain($query);

        if ($reach->isDenied() || $reach->unrestricted) {
            return $query;
        }

        $shared = $reach->sharedKeys[(new Task)->getMorphClass()] ?? [];
        $id = $user->getKey();

        return $query->where(function (Builder $q) use ($id, $shared): void {
            $q->whereNull('tasks.project_id')
                ->orWhere('tasks.assignee_user_id', $id)
                ->orWhere('tasks.owner_user_id', $id)
                ->orWhereIn('tasks.id', $shared)
                ->orWhereExists(fn (QueryBuilder $c) => $c->from('task_collaborators')
                    ->whereColumn('task_collaborators.task_id', 'tasks.id')
                    ->where('task_collaborators.user_id', $id))
                ->orWhereExists(fn (QueryBuilder $p) => $p->from('projects')
                    ->whereColumn('projects.id', 'tasks.project_id')
                    ->where(fn (QueryBuilder $v) => $v
                        ->where('projects.visibility', '!=', Project::VISIBILITY_RESTRICTED)
                        ->orWhere('projects.owner_user_id', $id)
                        ->orWhere('projects.lead_user_id', $id)
                        ->orWhereExists(fn (QueryBuilder $m) => $m->from('project_members')
                            ->whereColumn('project_members.project_id', 'projects.id')
                            ->where('project_members.user_id', $id))));
        });
    }
}
