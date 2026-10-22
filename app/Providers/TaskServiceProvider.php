<?php

namespace App\Providers;

use App\Authorization\AccessResolver;
use App\Authorization\PermissionRegistry;
use App\Authorization\ProjectManagerScope;
use App\Authorization\ProjectMemberScope;
use App\Authorization\ScopeRegistry;
use App\Authorization\TaskScope;
use App\Models\Project;
use App\Models\ProjectMember;
use App\Models\Task;
use App\Models\User;
use Illuminate\Support\ServiceProvider;

/** Registers the task permissions and task scopes. Run `php artisan permissions:sync` to copy them to the database. */
class TaskServiceProvider extends ServiceProvider
{
    public function boot(PermissionRegistry $registry, ScopeRegistry $scopes, AccessResolver $resolver): void
    {
        $registry->module('tasks', [
            'view' => 'View tasks — role scope plus parent-project visibility',
            'create' => 'Create tasks — target organization or parent project must be within the role scope',
            'update' => 'Edit tasks, subtasks, checklist, attachments and dependencies — never beyond parent-project visibility',
            'assign' => 'Assign task people — never beyond parent-project visibility',
            'change_status' => 'Change task status and review decisions — never beyond parent-project visibility',
        ]);

        $scopes->register(new TaskScope(
            'task',
            ['tasks.view', 'tasks.change_status'],
            fn (User $u) => Task::query()->where('assignee_user_id', $u->getKey())->pluck('id')->all(),
        ));

        $scopes->register(new TaskScope(
            'task_owner',
            ['tasks.view', 'tasks.update', 'tasks.assign', 'tasks.change_status'],
            fn (User $u) => Task::query()->where('owner_user_id', $u->getKey())->pluck('id')->all(),
        ));

        $scopes->register(new TaskScope(
            'task_collaborator',
            ['tasks.view', 'tasks.change_status'],
            fn (User $u) => $u->belongsToMany(Task::class, 'task_collaborators')->pluck('tasks.id')->all(),
        ));

        // Reuses the project scopes so task access always follows project membership.
        $scopes->register(new TaskScope(
            'task_project',
            ['tasks.view'],
            fn (User $u) => (new ProjectMemberScope)->userScopeIds($u),
        ));

        $scopes->register(new TaskScope(
            'task_project_manager',
            ['tasks.view', 'tasks.create', 'tasks.update', 'tasks.assign', 'tasks.change_status'],
            fn (User $u) => (new ProjectManagerScope)->userScopeIds($u),
        ));

        foreach ([Task::class, Project::class, ProjectMember::class] as $model) {
            $model::saved(fn () => $resolver->flush());
            $model::deleted(fn () => $resolver->flush());
        }
    }
}
