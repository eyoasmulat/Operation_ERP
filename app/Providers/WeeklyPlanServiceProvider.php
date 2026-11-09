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
use App\Models\User;
use App\Models\WeeklyCommitment;
use App\Models\WeeklyPlan;
use Illuminate\Support\ServiceProvider;

/** Registers weekly plan permissions and scopes. Run `php artisan permissions:sync` after deploy. */
class WeeklyPlanServiceProvider extends ServiceProvider
{
    public function boot(PermissionRegistry $registry, ScopeRegistry $scopes, AccessResolver $resolver): void
    {
        $registry->module('weekly_plans', [
            'view' => 'View weekly plans (within the role\'s data scope, and always plans you own, review, or are assigned on)',
            'create' => 'Create weekly plans and define commitments',
            'update' => 'Edit draft weekly plans and their commitments',
            'approve_plan' => 'Approve or return a weekly plan before execution',
            'submit_commitment' => 'Update and submit weekly commitments',
            'review_commitment' => 'Approve or return submitted weekly commitments',
            'close' => 'Close a weekly plan, record variance, and carry work forward',
            'manage_evidence' => 'Upload and remove commitment evidence files',
            'manage_dependencies' => 'Define and maintain commitment dependencies',
            'submit_report' => 'Submit weekly performance reports to management',
            'review_report' => 'Review and approve weekly performance reports',
            'manage_settings' => 'Manage weekly commitment statuses and planning configuration',
        ]);

        $scopes->register(new TaskScope(
            'weekly_plan',
            ['weekly_plans.view', 'weekly_plans.update', 'weekly_plans.submit_commitment', 'weekly_plans.manage_evidence', 'weekly_plans.manage_dependencies', 'weekly_plans.submit_report'],
            fn (User $u) => WeeklyPlan::query()->where('owner_user_id', $u->getKey())->pluck('id')->all(),
        ));

        $scopes->register(new TaskScope(
            'weekly_plan_reviewer',
            ['weekly_plans.view', 'weekly_plans.approve_plan', 'weekly_plans.review_commitment', 'weekly_plans.close', 'weekly_plans.manage_dependencies', 'weekly_plans.review_report'],
            fn (User $u) => WeeklyPlan::query()->where('reviewer_user_id', $u->getKey())->pluck('id')->all(),
        ));

        $scopes->register(new TaskScope(
            'weekly_plan_assignee',
            ['weekly_plans.view', 'weekly_plans.submit_commitment', 'weekly_plans.manage_evidence', 'weekly_plans.manage_dependencies'],
            fn (User $u) => WeeklyCommitment::query()->where('assignee_user_id', $u->getKey())->pluck('weekly_plan_id')->unique()->values()->all(),
        ));

        $scopes->register(new TaskScope(
            'weekly_plan_project',
            ['weekly_plans.view'],
            fn (User $u) => (new ProjectMemberScope)->userScopeIds($u),
        ));

        $scopes->register(new TaskScope(
            'weekly_plan_project_manager',
            ['weekly_plans.view', 'weekly_plans.create', 'weekly_plans.update', 'weekly_plans.approve_plan', 'weekly_plans.review_commitment', 'weekly_plans.close', 'weekly_plans.manage_dependencies', 'weekly_plans.review_report'],
            fn (User $u) => (new ProjectManagerScope)->userScopeIds($u),
        ));

        foreach ([WeeklyPlan::class, WeeklyCommitment::class, Project::class, ProjectMember::class] as $model) {
            $model::saved(fn () => $resolver->flush());
            $model::deleted(fn () => $resolver->flush());
        }
    }
}
