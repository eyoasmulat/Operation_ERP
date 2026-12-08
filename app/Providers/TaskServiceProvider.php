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

class TaskServiceProvider extends ServiceProvider
{
    public function boot(PermissionRegistry $registry, ScopeRegistry $scopes, AccessResolver $resolver): void
    {
        $registry->module('tasks', [
            'view' => ['label' => 'View tasks', 'description' => 'See tasks. Ceiling for the other task permissions; project tasks also need access to the parent project.'],
            'create' => ['label' => 'Create tasks', 'description' => 'Create tasks and subtasks. The organization or parent project must be within the chosen scope.'],
            'update' => ['label' => 'Edit tasks', 'description' => 'Edit tasks, subtasks, checklist, attachments and dependencies.'],
            'assign' => ['label' => 'Assign task people', 'description' => 'Choose owner, assignee and collaborators, within the parent project.'],
            'assign_reviewer' => ['label' => 'Choose task reviewer', 'description' => 'Choose a task reviewer from eligible reviewers when creating or editing an open task.'],
            'estimate' => ['label' => 'Size tasks (weight, category & effort)', 'description' => 'Assign task category, progress weight (1–100) and optional estimated hours. Users with this permission appear in the task reviewer dropdown.'],
            'change_status' => ['label' => 'Change task status', 'description' => 'Move a task through its workflow (start, submit, block, cancel).'],
            'review' => ['label' => 'Review tasks', 'description' => 'Mark submitted work reviewed, reject it or return it. Never for a task the person is assigned to. A task’s named reviewer has this for that task.'],
            'approve' => ['label' => 'Approve tasks', 'description' => 'Give final approval (Completed). Never for a task the person is assigned to. Needs matching view scope.', 'sensitive' => true],
            'manage_settings' => ['label' => 'Manage task settings', 'description' => 'Manage task categories, priorities, deadlines and task configuration.'],
        ]);

        // Workflow rules decide who may approve what, so editing them is an administrative permission.
        $registry->module('workflow', [
            'view' => ['label' => 'View workflow rules', 'description' => 'See the configured statuses and transitions.'],
            'manage' => ['label' => 'Manage workflow rules', 'description' => 'Change which status moves are allowed and what each one requires.', 'critical' => true],
        ]);

        $registry->module('timesheets', [
            'view' => ['label' => 'View timesheets', 'description' => 'View own time entries and timesheets.'],
            'create' => ['label' => 'Log time', 'description' => 'Log work hours on tasks and projects.'],
            'update' => ['label' => 'Edit time entries', 'description' => 'Modify logged time entries.'],
            'submit' => ['label' => 'Submit timesheets', 'description' => 'Submit weekly timesheets for manager approval.'],
            'approve' => ['label' => 'Approve timesheets', 'description' => 'Approve or reject submitted team timesheets.', 'sensitive' => true],
            'view_all' => ['label' => 'View all timesheets', 'description' => 'View timesheets across all organizations and users.'],
        ]);

        $scopes->register(new TaskScope(
            'task',
            ['tasks.view', 'tasks.change_status'],
            fn (User $u) => Task::query()->where('assignee_user_id', $u->getKey())->pluck('id')->all(),
        ));

        $scopes->register(new TaskScope(
            'task_owner',
            ['tasks.view', 'tasks.update', 'tasks.assign', 'tasks.assign_reviewer', 'tasks.change_status'],
            fn (User $u) => Task::query()->where('owner_user_id', $u->getKey())->pluck('id')->all(),
        ));

        // The named reviewer decides and sizes that one task; the service still refuses it for the assignee.
        $scopes->register(new TaskScope(
            'task_reviewer',
            ['tasks.view', 'tasks.change_status', 'tasks.review', 'tasks.approve', 'tasks.estimate'],
            fn (User $u) => Task::query()->where('reviewer_user_id', $u->getKey())->pluck('id')->all(),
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
            ['tasks.view', 'tasks.create', 'tasks.update', 'tasks.assign', 'tasks.assign_reviewer', 'tasks.estimate', 'tasks.change_status'],
            fn (User $u) => (new ProjectManagerScope)->userScopeIds($u),
        ));

        foreach ([Task::class, Project::class, ProjectMember::class] as $model) {
            $model::saved(fn () => $resolver->flush());
            $model::deleted(fn () => $resolver->flush());
        }
    }
}
