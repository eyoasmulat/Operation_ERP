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

        if ($permission === 'tasks.estimate') {
            return $this->canEstimate($user, $task);
        }

        if ($permission === 'tasks.assign_reviewer') {
            return $this->canAssignReviewer($user, $task);
        }

        // For modifying actions (update, assign, change_status):
        // 1. Direct ownership (Assignee, Task Owner, Project Lead, Project Owner) has the upper hand.
        if (in_array($permission, ['tasks.update', 'tasks.assign', 'tasks.change_status'], true)) {
            if ($permission === 'tasks.assign' && ! $user->can('tasks.assign')) {
                return false;
            }

            if ($this->respectsOwnership($user, $permission, $task)) {
                return true;
            }

            // 2. Otherwise, only users with an overarching ownership override may proceed.
            if ($this->hasOwnershipOverride($user, $permission, $task) && $this->resolver->reach($user, $permission)->covers($task)) {
                return true;
            }

            return false;
        }

        return $this->resolver->reach($user, $permission)->covers($task);
    }

    /**
     * Users with overarching permissions that ride over ownership (e.g. Administrators,
     * operations executives, or users with unrestricted data scope).
     */
    public function hasOwnershipOverride(User $user, string $permission, Task $task): bool
    {
        if ($this->resolver->reach($user, $permission)->unrestricted) {
            return true;
        }

        if ($user->can('tasks.manage_settings')) {
            return true;
        }

        return false;
    }

    /**
     * Check if the user is the Assignee, Task Owner, Project Lead, Project Owner,
     * or active Collaborator on the task.
     */
    public function respectsOwnership(User $user, string $permission, Task $task): bool
    {
        $userId = (int) $user->getKey();
        $isAssignee = (int) $task->assignee_user_id === $userId;
        $isTaskOwner = (int) $task->owner_user_id === $userId || $task->owner_user_id === null;

        $project = $task->project;
        if ($task->project_id !== null && $project !== null && (! array_key_exists('owner_user_id', $project->getAttributes()) || ! array_key_exists('lead_user_id', $project->getAttributes()))) {
            $project = Project::query()->find($task->project_id, ['id', 'owner_user_id', 'lead_user_id']);
        }

        $isProjectLead = (int) ($project?->lead_user_id) === $userId;
        $isProjectOwner = (int) ($project?->owner_user_id) === $userId;
        $isUnitStandalone = $task->project_id === null && in_array((int) $task->organizational_unit_id, $this->resolver->reach($user, $permission)->unitIds, true);

        // Reassigning tasks requires being the Task Owner, Project Lead, Project Owner, or Unit Standalone manager
        if ($permission === 'tasks.assign') {
            return $isTaskOwner || $isProjectLead || $isProjectOwner || $isUnitStandalone;
        }

        // Updating task details or progress
        if ($permission === 'tasks.update') {
            return $isAssignee || $isTaskOwner || $isProjectLead || $isProjectOwner || $isUnitStandalone
                || $task->collaborators()->where('users.id', $userId)->exists();
        }

        // Changing status
        if ($permission === 'tasks.change_status') {
            return $isAssignee || $isTaskOwner || $isProjectLead || $isProjectOwner || $isUnitStandalone
                || (int) $task->reviewer_user_id === $userId;
        }

        return false;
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

    /**
     * Whether the actor may size the task (category, progress_weight, estimated_hours).
     * Never allowed for the task's assignee unless they hold tasks.manage_settings.
     */
    public function canEstimate(User $actor, Task $task): bool
    {
        if (! $this->canView($actor, $task)) {
            return false;
        }

        if ($actor->can('tasks.manage_settings')) {
            return true;
        }

        if ($task->assignee_user_id !== null && (int) $task->assignee_user_id === (int) $actor->getKey()) {
            return false;
        }

        if ($task->reviewer_user_id !== null && (int) $task->reviewer_user_id === (int) $actor->getKey()) {
            return true;
        }

        if ($task->project !== null && (
            (int) $task->project->owner_user_id === (int) $actor->getKey()
            || (int) $task->project->lead_user_id === (int) $actor->getKey()
        )) {
            return true;
        }

        return $this->resolver->reach($actor, 'tasks.estimate')->covers($task);
    }

    /**
     * Whether the actor may choose or change reviewer_user_id on a task.
     * Non-managers (without tasks.assign / tasks.manage_settings) are locked out once
     * the task has been sized or has entered review / closed states.
     */
    public function canAssignReviewer(User $actor, ?Task $task = null): bool
    {
        if ($actor->can('tasks.manage_settings')) {
            return true;
        }

        if ($task === null) {
            return $actor->can('tasks.assign_reviewer') || $actor->can('tasks.assign');
        }

        if (! $this->canView($actor, $task)) {
            return false;
        }

        if ($this->allows($actor, 'tasks.assign', $task)) {
            return true;
        }

        if (! $actor->can('tasks.assign_reviewer')) {
            return false;
        }

        $lockedStatuses = array_filter([
            (string) config('tasks.review.status', 'in_review'),
            (string) config('tasks.review.reviewed', 'reviewed'),
            ...(array) config('tasks.statuses.closed', ['completed', 'cancelled']),
        ]);

        if ($task->weight_source !== null || in_array((string) $task->status, $lockedStatuses, true)) {
            return false;
        }

        return (int) $task->owner_user_id === (int) $actor->getKey()
            || (int) $task->assignee_user_id === (int) $actor->getKey()
            || (int) $task->created_by === (int) $actor->getKey()
            || $this->resolver->reach($actor, 'tasks.assign_reviewer')->covers($task);
    }

    /**
     * Whether a candidate user may appear in the Reviewer dropdown and be saved as reviewer_user_id.
     */
    public function isEligibleReviewer(
        User $candidate,
        ?Project $project,
        ?int $unitId = null,
        ?int $assigneeId = null,
    ): bool {
        if ($candidate->deactivated_at !== null) {
            return false;
        }

        if ($assigneeId !== null && (int) $candidate->getKey() === $assigneeId) {
            return false;
        }

        if ($project !== null && ! $this->projects->canContribute($candidate, $project)) {
            return false;
        }

        if ($candidate->can('tasks.manage_settings')) {
            return true;
        }

        if ($project !== null) {
            if ((int) $project->owner_user_id === (int) $candidate->getKey()
                || (int) $project->lead_user_id === (int) $candidate->getKey()) {
                return true;
            }

            return $this->resolver->capable($candidate, 'tasks.estimate', includeImplied: false);
        }

        $probe = new Task([
            'organizational_unit_id' => $unitId,
        ]);

        if ($unitId === null) {
            return $this->resolver->capable($candidate, 'tasks.estimate', includeImplied: false);
        }

        return $this->resolver->reach($candidate, 'tasks.estimate')->covers($probe);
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
